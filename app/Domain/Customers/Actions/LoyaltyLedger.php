<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Customers\Enums\LoyaltyType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\LoyaltyAccount;
use App\Domain\Customers\Models\LoyaltyTransaction;
use App\Domain\Customers\Models\MembershipLevel;
use App\Domain\Identity\Models\User;
use App\Domain\Sales\Models\Order;
use App\Domain\Sales\Models\Refund;
use App\Support\Audit\Audit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a customer's points goes through here, under a lock on the
 * account, and is written once per document (the reference is unique). Rules in
 * docs/04-business-rules.md 4.7a.
 */
class LoyaltyLedger
{
    /** One point of 10.000 net spend, before the level's multiplier. */
    public const EARN_PER = 10000;

    /** Rupiah taken off the bill by one point. */
    public const POINT_VALUE = 100;

    /** Points may pay for at most this share of what is left to pay. */
    public const MAX_SHARE = 50;

    /** @var list<array{name: string, min_spend: string, points_multiplier: string}> */
    private const DEFAULT_LEVELS = [
        ['name' => 'Reguler', 'min_spend' => '0', 'points_multiplier' => '1.00'],
        ['name' => 'Silver', 'min_spend' => '2000000', 'points_multiplier' => '1.25'],
        ['name' => 'Gold', 'min_spend' => '10000000', 'points_multiplier' => '1.50'],
    ];

    /**
     * The three levels, made on first use with the defaults.
     *
     * @return Collection<int, MembershipLevel>
     */
    public function levels(int $organizationId): Collection
    {
        $levels = MembershipLevel::query()->where('organization_id', $organizationId)->orderBy('position')->get();

        if ($levels->count() === count(self::DEFAULT_LEVELS)) {
            return $levels;
        }

        foreach (self::DEFAULT_LEVELS as $index => $default) {
            DB::table('membership_levels')->insertOrIgnore([
                'organization_id' => $organizationId, 'position' => $index + 1, ...$default,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // A locking read sees what another transaction just committed; a plain one would keep this transaction's older snapshot.
        return MembershipLevel::query()->where('organization_id', $organizationId)->orderBy('position')->sharedLock()->get();
    }

    /** The account of a customer, locked for the rest of the transaction. */
    public function lock(Customer $customer): LoyaltyAccount
    {
        DB::table('loyalty_accounts')->insertOrIgnore([
            'organization_id' => $customer->organization_id, 'customer_id' => $customer->id,
            'points_balance' => 0, 'lifetime_spend' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $account = LoyaltyAccount::query()->where('customer_id', $customer->id)->lockForUpdate()->firstOrFail();

        if ($account->membership_level_id === null) {
            $this->setLevel($account);
            $account->save();
        }

        return $account;
    }

    /** The level a customer is in now: the first one until their spending says otherwise. */
    public function levelOf(?LoyaltyAccount $account, int $organizationId): MembershipLevel
    {
        $level = $account?->membership_level_id === null ? null : MembershipLevel::query()->find($account->membership_level_id);

        return $level ?? $this->levels($organizationId)->firstOrFail();
    }

    /** The multiplier of the level a customer is in now. */
    public function multiplier(?LoyaltyAccount $account, int $organizationId): string
    {
        return $this->levelOf($account, $organizationId)->points_multiplier;
    }

    /** What the order's goods came to, without tax, discounts taken off: the basis for points and for spend. */
    public function netBasis(Order $order): BigDecimal
    {
        return $this->basis(
            BigDecimal::of($order->gross_amount)->minus($order->item_discount)->minus($order->order_discount),
            BigDecimal::of($order->tax_amount),
            BigDecimal::of($order->service_charge),
            $order->tax_inclusive,
            $order->tax_on_service,
        );
    }

    /** The same figure for a cart that is not saved: goods after discounts, less tax that sits inside the prices. */
    public function basis(BigDecimal $afterDiscounts, BigDecimal $tax, BigDecimal $service, bool $inclusive, bool $taxOnService): BigDecimal
    {
        if (! $inclusive) {
            return $afterDiscounts;
        }

        $divisor = $afterDiscounts->plus($taxOnService ? $service : BigDecimal::of(0));
        $inside = $divisor->isZero() ? BigDecimal::of(0) : $tax->multipliedBy($afterDiscounts)->dividedBy($divisor, 0, RoundingMode::HalfUp);

        return $afterDiscounts->minus($inside);
    }

    public function pointsFor(BigDecimal $basis, string $multiplier): int
    {
        if (! $basis->isPositive()) {
            return 0;
        }

        return $basis->dividedBy(self::EARN_PER, 6, RoundingMode::Down)->multipliedBy($multiplier)->toScale(0, RoundingMode::Down)->toInt();
    }

    /**
     * How many points may pay for a bill: what the customer has, and at most
     * half of what is left to pay.
     */
    public function redeemable(int $balance, BigDecimal $leftToPay): int
    {
        $byBill = $leftToPay->multipliedBy(self::MAX_SHARE)->dividedBy(100 * self::POINT_VALUE, 0, RoundingMode::Down)->toInt();

        return max(min($balance, $byBill), 0);
    }

    /** At payment: spend the points the sale used, then earn on what it came to. Once per order. */
    public function settle(Order $order, User $user): void
    {
        if ($order->customer_id === null) {
            return;
        }

        $customer = Customer::query()->withTrashed()->findOrFail($order->customer_id);
        $account = $this->lock($customer);

        if ($order->loyalty_points_redeemed > 0) {
            if ($account->points_balance < $order->loyalty_points_redeemed) {
                throw ValidationException::withMessages(['redeem_points' => 'Poin pelanggan tidak cukup.']);
            }

            $this->post($account, LoyaltyType::Redeem, -$order->loyalty_points_redeemed, "redeem:{$order->id}", $user, $order);
        }

        $basis = $this->netBasis($order);
        $earned = $this->pointsFor($basis, $this->multiplier($account, $order->organization_id));

        if ($earned > 0) {
            $this->post($account, LoyaltyType::Earn, $earned, "earn:{$order->id}", $user, $order);
        }

        $order->loyalty_points_earned = $earned;
        $this->addSpend($account, $basis);
    }

    /** After a void or a refund: take back what the returned part had earned. */
    public function reverse(Order $order, Refund $refund, User $user): void
    {
        if ($order->customer_id === null) {
            return;
        }

        $customer = Customer::query()->withTrashed()->findOrFail($order->customer_id);
        $account = $this->lock($customer);
        $basis = $this->netBasis($order);

        if ($refund->type === Refund::VOID) {
            if ($order->loyalty_points_earned > 0) {
                $this->post($account, LoyaltyType::Reverse, -$order->loyalty_points_earned, "void:{$order->id}", $user, $order, $refund);
            }

            if ($order->loyalty_points_redeemed > 0) {
                $this->post($account, LoyaltyType::Restore, $order->loyalty_points_redeemed, "restore:{$order->id}", $user, $order, $refund);
            }

            $this->addSpend($account, $basis->negated());

            return;
        }

        $returned = BigDecimal::of((string) Refund::query()->where('order_id', $order->id)
            ->where('type', Refund::REFUND)->where('status', Refund::APPROVED)->sum('net_value'));
        $already = -1 * (int) LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', LoyaltyType::Reverse)->sum('points');
        // Cumulative, so the parts add up to exactly what the sale earned.
        $target = $basis->isPositive()
            ? min($order->loyalty_points_earned, BigDecimal::of($order->loyalty_points_earned)->multipliedBy($returned)->dividedBy($basis, 0, RoundingMode::Down)->toInt())
            : 0;

        if ($target > $already) {
            $this->post($account, LoyaltyType::Reverse, -($target - $already), "refund:{$refund->id}", $user, $order, $refund);
        }

        $this->addSpend($account, BigDecimal::of($refund->net_value)->negated());
    }

    /** A manager's correction, with a reason. The same key and amount is recorded once. */
    public function adjust(Customer $customer, int $points, string $reason, User $user, string $key): LoyaltyTransaction
    {
        $reference = "adjust:{$customer->organization_id}:{$key}";

        return DB::transaction(function () use ($customer, $points, $reason, $user, $reference): LoyaltyTransaction {
            $account = $this->lock($customer);

            if ($done = LoyaltyTransaction::query()->where('reference', $reference)->first()) {
                abort_unless($done->points === $points && $done->reason === $reason && $done->loyalty_account_id === $account->id, 409, 'Kunci ini sudah dipakai untuk penyesuaian lain.');

                return $done;
            }

            if ($account->points_balance + $points < 0) {
                throw ValidationException::withMessages(['points' => 'Saldo poin tidak boleh menjadi negatif.']);
            }

            $before = $account->points_balance;
            $transaction = $this->post($account, LoyaltyType::Adjust, $points, $reference, $user, null, null, $reason);
            Audit::record('customer.points_adjusted', $customer, ['points' => $before], ['points' => $account->points_balance, 'change' => $points, 'reason' => $reason], null, $user);

            return $transaction;
        }, attempts: 3);
    }

    private function post(LoyaltyAccount $account, LoyaltyType $type, int $points, string $reference, User $user, ?Order $order = null, ?Refund $refund = null, ?string $reason = null): LoyaltyTransaction
    {
        $account->points_balance += $points;
        $account->save();

        $transaction = new LoyaltyTransaction;
        $transaction->forceFill([
            'organization_id' => $account->organization_id,
            'loyalty_account_id' => $account->id,
            'type' => $type,
            'points' => $points,
            'balance_after' => $account->points_balance,
            'order_id' => $order?->id,
            'refund_id' => $refund?->id,
            'reference' => $reference,
            'user_id' => $user->id,
            'reason' => $reason,
        ]);
        $transaction->created_at = now();
        $transaction->save();

        return $transaction;
    }

    private function addSpend(LoyaltyAccount $account, BigDecimal $amount): void
    {
        $spend = BigDecimal::of($account->lifetime_spend)->plus($amount);
        $account->lifetime_spend = (string) ($spend->isNegative() ? BigDecimal::of(0) : $spend)->toScale(2);
        $this->setLevel($account);
        $account->save();
    }

    /** The highest level the lifetime spend reaches. */
    private function setLevel(LoyaltyAccount $account): void
    {
        $spend = BigDecimal::of($account->lifetime_spend);
        $reached = $this->levels($account->organization_id)->filter(fn (MembershipLevel $level): bool => $spend->isGreaterThanOrEqualTo($level->min_spend))->last();

        $account->membership_level_id = $reached?->id;
    }
}
