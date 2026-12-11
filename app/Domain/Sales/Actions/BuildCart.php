<?php

namespace App\Domain\Sales\Actions;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\ProductVariant;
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

        return new Cart(
            type: $type,
            lines: $lines,
            totals: $totals,
            serviceRate: $serviceRate,
            needsPreparation: collect($lines)->contains(fn (CartLine $line): bool => $line->variant->product->needs_preparation),
        );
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
