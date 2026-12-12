<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\Actions\LoyaltyLedger;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\LoyaltyAccount;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Recipes\Actions\Consumption;
use App\Domain\Recipes\Models\Recipe;
use App\Domain\Sales\Enums\OrderType;
use App\Domain\Sales\Pricing\Cart;
use App\Domain\Sales\Pricing\CartLine;
use App\Domain\Sales\Pricing\PriceCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Turns what the POS asks for into priced lines. Prices, names and recipes come
 * from the database: nothing the client says about them is used.
 */
class BuildCart
{
    public function __construct(private LoyaltyLedger $loyalty) {}

    /**
     * @param  array<string, mixed>  $input  validated by CartRequest
     *
     * @throws ValidationException
     */
    public function __invoke(Branch $branch, User $user, array $input): Cart
    {
        abort_unless($branch->is_active, 409, 'Cabang ini sudah nonaktif.');

        /** @var list<array<string, mixed>> $items */
        $items = array_values($input['items']);

        $variants = ProductVariant::query()
            ->visibleTo($user)
            ->whereKey(array_column($items, 'variant_id'))
            ->where('is_active', true)
            ->with([
                'product.category',
                'product.modifierGroups.modifiers' => fn ($query) => $query->where('is_active', true),
                'branchSettings' => fn ($query) => $query->where('branch_id', $branch->id),
            ])
            ->get()
            ->keyBy('id');

        $recipes = Recipe::query()->whereIn('product_variant_id', $variants->keys())->with('items')->get()->keyBy('product_variant_id');
        $extras = Recipe::query()
            ->whereIn('modifier_id', array_merge([], ...array_map(fn (array $item): array => $item['modifier_ids'] ?? [], $items)))
            ->with('items')->get()->keyBy('modifier_id');

        $lines = [];
        $errors = [];

        foreach ($items as $index => $item) {
            $variant = $variants->get((int) $item['variant_id']);
            $setting = $variant?->branchSettings->first();

            // A deleted product leaves its variants behind with no product.
            if ($variant === null || $variant->getRelationValue('product') === null
                || ! $variant->product->is_active || ($setting !== null && ! $setting->is_available)) {
                $errors["items.{$index}.variant_id"] = 'Menu ini tidak tersedia di cabang ini.';

                continue;
            }

            $chosen = $this->modifiers($variant, array_values(array_map(intval(...), $item['modifier_ids'] ?? [])), "items.{$index}.modifier_ids", $errors);
            $quantity = (int) $item['quantity'];
            $recipe = $recipes->get($variant->id);

            $used = Consumption::of(
                $recipe->items ?? [],
                array_map(fn (array $c) => $extras->get($c['modifier']->id)->items ?? new Collection, $chosen),
            );

            $lines[] = new CartLine(
                variant: $variant,
                quantity: $quantity,
                unitPrice: BigDecimal::of($setting->price ?? $variant->price),
                modifiers: $chosen,
                consumption: array_map(fn (BigDecimal $q): BigDecimal => $q->multipliedBy($quantity), $used),
                baseCost: BigDecimal::of($recipe === null ? ($variant->manual_cost ?? '0') : '0'),
                discount: $this->discount($item['discount'] ?? null),
                notes: $item['notes'] ?? null,
            );
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $type = OrderType::from($input['type']);
        // Table service is what the charge pays for.
        $serviceRate = $type === OrderType::DineIn ? $branch->service_charge_rate : '0';

        $totals = PriceCalculator::calculate(
            array_map(fn (CartLine $line): array => [
                'unit_price' => $line->sellingPrice(),
                'quantity' => $line->quantity,
                'discount' => $line->discount,
            ], $lines),
            $this->discount($input['discount'] ?? null),
            $serviceRate,
            $branch->tax_rate,
            $branch->tax_inclusive,
            $branch->tax_on_service,
        );

        $this->checkDiscountLimit($branch, $user, $totals['gross'], $totals['item_discount']->plus($totals['order_discount']));

        [$customer, $points, $value] = $this->redemption($user, $input, $totals);

        if ($value->isPositive()) {
            // Points come off last, and are no business of the cashier's discount limit.
            $totals = PriceCalculator::calculate(
                array_map(fn (CartLine $line): array => [
                    'unit_price' => $line->sellingPrice(),
                    'quantity' => $line->quantity,
                    'discount' => $line->discount,
                ], $lines),
                $this->discount($input['discount'] ?? null),
                $serviceRate,
                $branch->tax_rate,
                $branch->tax_inclusive,
                $branch->tax_on_service,
                pointsOff: (string) $value,
            );
        }

        return new Cart(
            type: $type,
            lines: $lines,
            totals: $totals,
            serviceRate: $serviceRate,
            needsPreparation: collect($lines)->contains(fn (CartLine $line): bool => $line->variant->product->needs_preparation),
            customer: $customer,
            pointsRedeemed: $points,
            pointsValue: $value,
        );
    }

    /**
     * The customer on the sale, and the points they pay with.
     *
     * @param  array<string, mixed>  $input
     * @param  array{gross: BigDecimal, item_discount: BigDecimal, order_discount: BigDecimal}  $totals  before points
     * @return array{0: Customer|null, 1: int, 2: BigDecimal}
     */
    private function redemption(User $user, array $input, array $totals): array
    {
        $points = (int) ($input['redeem_points'] ?? 0);
        $none = BigDecimal::of(0);

        if (($input['customer_id'] ?? null) === null) {
            if ($points > 0) {
                throw ValidationException::withMessages(['customer_id' => 'Pilih pelanggan untuk menukar poin.']);
            }

            return [null, 0, $none];
        }

        $customer = Customer::query()->visibleTo($user)->where('is_active', true)->find((int) $input['customer_id']);

        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => 'Pelanggan tidak ditemukan atau sudah nonaktif.']);
        }

        if ($points === 0) {
            return [$customer, 0, $none];
        }

        // Read without a lock; settling checks again under the lock.
        $balance = (int) LoyaltyAccount::query()->where('customer_id', $customer->id)->value('points_balance');
        $left = $totals['gross']->minus($totals['item_discount'])->minus($totals['order_discount']);
        $most = $this->loyalty->redeemable($balance, $left);

        if ($points > $most) {
            throw ValidationException::withMessages(['redeem_points' => $most === 0
                ? 'Pelanggan belum bisa menukar poin pada tagihan ini.'
                : "Poin yang bisa ditukar paling banyak {$most}."]);
        }

        return [$customer, $points, BigDecimal::of($points * LoyaltyLedger::POINT_VALUE)];
    }

    /**
     * The chosen modifiers in menu order, checked against each group's limits.
     *
     * @param  list<int>  $ids
     * @param  array<string, string>  $errors
     * @return list<array{modifier: Modifier, group: string}>
     */
    private function modifiers(ProductVariant $variant, array $ids, string $field, array &$errors): array
    {
        $chosen = [];

        /** @var ModifierGroup $group */
        foreach ($variant->product->modifierGroups as $group) {
            $picked = $group->modifiers->whereIn('id', $ids);

            if ($picked->count() < $group->min_select) {
                $errors[$field] = "Pilih minimal {$group->min_select} pada {$group->name}.";
            } elseif ($picked->count() > $group->max_select) {
                $errors[$field] = "Maksimal {$group->max_select} pada {$group->name}.";
            }

            foreach ($picked as $modifier) {
                $chosen[] = ['modifier' => $modifier, 'group' => $group->name];
            }
        }

        if (count($chosen) !== count($ids)) {
            $errors[$field] = 'Ada pilihan tambahan yang tidak tersedia untuk menu ini.';
        }

        return $chosen;
    }

    /** @return array{type: string, value: string}|null */
    private function discount(mixed $discount): ?array
    {
        return is_array($discount)
            ? ['type' => (string) $discount['type'], 'value' => (string) $discount['value']]
            : null;
    }

    private function checkDiscountLimit(Branch $branch, User $user, BigDecimal $gross, BigDecimal $discount): void
    {
        if ($discount->isZero() || $user->can(Permission::SalesDiscount->value)) {
            return;
        }

        $allowed = $gross->multipliedBy($branch->cashier_discount_limit)->dividedBy(100, 0, RoundingMode::HalfUp);

        if ($discount->isGreaterThan($allowed)) {
            $limit = (float) $branch->cashier_discount_limit;

            throw ValidationException::withMessages([
                'discount' => 'Diskon melebihi batas kasir ('.str_replace('.', ',', (string) $limit).'%, Rp'
                    .number_format($allowed->toFloat(), 0, ',', '.').'). Minta manajer.',
            ]);
        }
    }
}
