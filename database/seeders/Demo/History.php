<?php

namespace Database\Seeders\Demo;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lives out the days: staff clock in against a plan, drawers open and close,
 * customers order and pay, the kitchen makes the drinks, and now and then
 * something is refunded or cancelled. Each day is built in the order of the
 * clock, so every record is dated when it would really have happened.
 */
final class History
{
    /** The drawer that is open in the morning, and the one in the afternoon. */
    private const MORNING = 0;

    private const AFTERNOON = 1;

    /** Busier on the weekend; ISO weekday => factor. */
    private const WEEKDAY = [1 => 0.9, 2 => 0.9, 3 => 0.95, 4 => 1.0, 5 => 1.15, 6 => 1.35, 7 => 1.25];

    private const CUSTOMERS = [
        'Sari Wulandari', 'Budi Hartono', 'Ayu Lestari', 'Rama Wijaya', 'Dewi Safitri', 'Andi Firmansyah', 'Maya Anggraini', 'Fikri Ramadhan',
        'Lina Marlina', 'Yoga Pratama', 'Nia Kurniasih', 'Raka Mahendra', 'Tika Permatasari', 'Galih Saputro', 'Rani Oktaviani', 'Dito Anggara',
        'Wulan Sari', 'Hadi Santoso', 'Mira Kartika', 'Ilham Syahputra', 'Putri Amelia', 'Taufik Hidayat', 'Elsa Maharani', 'Bagas Nugraha',
        'Citra Dewanti', 'Kevin Aditya', 'Anisa Rahma', 'Reza Pahlevi', 'Salsa Billa', 'Arif Rahman',
    ];

    /** @var array<string, int> */
    public array $stats = ['orders' => 0, 'open_bills' => 0, 'cancelled' => 0, 'refunds' => 0, 'voids' => 0, 'skipped' => 0, 'clock_ins' => 0, 'sessions' => 0];

    /** @var array<string, list<array{variant_id: int, product: string, category: string, price: int, prepared: bool, mods: bool, weight: int, first: bool}>> */
    private array $products = [];

    public function __construct(
        private readonly ApiClient $api,
        private readonly Dice $dice,
        private readonly Clock $clock,
        private readonly World $world,
        private readonly BackOffice $office,
        private readonly float $scale = 1.0,
    ) {
        foreach ($world->menu as $item) {
            $this->products[$item['product']][] = $item;
        }
    }

    public function run(int $days): void
    {
        $today = $this->clock->today();

        for ($index = 0; $index < $days; $index++) {
            $day = $today->subDays($days - 1 - $index);
            $this->plan($day, $index);
            $this->office->restock($day, $index);
            $this->office->transfers($day, $index);
            $this->customers($day, $index);

            if ($days >= 7 && $index === $days - 3) {
                foreach ($this->world->crews as $crew) {
                    $this->office->opname($crew, $day);
                }
            }

            foreach ($this->world->crews as $crew) {
                $this->branchDay($crew, $day, $index, $days, (int) $today->diffInDays($day, true));
            }
        }
    }

    // People and the plan --------------------------------------------------

    /**
     * Who works on a date, and when: [user, start, end, label].
     *
     * @return list<array{0: User, 1: string, 2: string, 3: string}>
     */
    private function roster(BranchCrew $crew, CarbonImmutable $date): array
    {
        $iso = $date->dayOfWeekIso;
        $offset = array_search($crew->key, array_keys($this->world->crews), true);
        $offset = is_int($offset) ? $offset : 0;
        $rows = [];

        if ($iso !== 7) {
            $rows[] = [$crew->manager, '08:00', '17:00', 'Manajer'];
        }

        $rows[] = [$crew->cashiers[0], '07:30', '14:30', 'Kasir pagi'];
        $rows[] = [$crew->cashiers[1], '14:00', '22:00', 'Kasir siang'];

        if ($iso !== 1 + $offset) {
            $rows[] = [$crew->baristas[0], '07:30', '15:30', 'Barista pagi'];
        }

        if ($iso !== 4 + $offset) {
            $rows[] = [$crew->baristas[1], '14:00', '22:00', 'Barista siang'];
        }

        return $rows;
    }

    /** Plans the shifts a week ahead; the first day plans the whole first week. */
    private function plan(CarbonImmutable $day, int $index): void
    {
        if (! $this->clock->at($day, 6 * 60)) {
            return;
        }

        $dates = $index === 0 ? range(0, 7) : [7];

        foreach ($this->world->crews as $crew) {
            foreach ($dates as $ahead) {
                $date = $day->addDays($ahead);

                foreach ($this->roster($crew, $date) as [$user, $start, $end, $label]) {
                    $this->api->post($this->office->boss($crew, $day), "/branches/{$crew->branch->id}/shifts", [
                        'employee_id' => $user->employee?->id, 'date' => $date->toDateString(), 'start_time' => $start, 'end_time' => $end, 'note' => $label,
                    ]);
                }
            }
        }
    }

    /** Registers the regulars over the first days, and rewards two of them by hand. */
    private function customers(CarbonImmutable $day, int $index): void
    {
        $crew = $this->world->crews['menteng'];

        if ($index <= 4 && $this->clock->at($day, 10 * 60)) {
            foreach (array_slice(self::CUSTOMERS, $index * 6, 6) as $i => $name) {
                $made = $this->api->post($crew->cashiers[0], '/customers', ['name' => $name, 'phone' => '08'.(1211000000 + $index * 6000 + $i * 977 + 31)]);

                if ($made->ok()) {
                    $this->world->customers[] = $made->id();
                }
            }
        }

        if ($index === 9 && $this->clock->at($day, 11 * 60) && count($this->world->customers) >= 2) {
            foreach (array_slice($this->world->customers, 0, 2) as $id) {
                $this->api->post($crew->manager, "/customers/{$id}/loyalty-adjustments", ['points' => 50, 'reason' => 'Bonus ulang tahun']);
            }
        }
    }

    // One branch, one day --------------------------------------------------

    private function branchDay(BranchCrew $crew, CarbonImmutable $day, int $index, int $days, int $age): void
    {
        $agenda = new Agenda;
        $drawers = [self::MORNING => 0, self::AFTERNOON => 0];
        $branch = $crew->branch->id;

        foreach ($this->roster($crew, $day) as [$user, $start, $end]) {
            $in = $this->minutes($start) + ($this->dice->chance(0.15) ? $this->dice->between(5, 25) : $this->dice->between(-12, 4));
            $out = $this->minutes($end) + $this->dice->between(-5, 20);
            $agenda->add($in, function () use ($user, $branch): void {
                $this->stats['clock_ins'] += $this->api->post($user, "/branches/{$branch}/attendance/clock-in")->ok() ? 1 : 0;
            });
            $agenda->add($out, fn () => $this->api->post($user, "/branches/{$branch}/attendance/clock-out"));
        }

        // The two drawers: the morning cashier closes at half past two, the afternoon one at night.
        foreach ([self::MORNING => [7 * 60 + 30, 14 * 60 + 35, '300000'], self::AFTERNOON => [13 * 60 + 55, 22 * 60 + 20, '200000']] as $slot => [$open, $close, $float]) {
            $cashier = $crew->cashiers[$slot];
            $agenda->add($open, function () use ($crew, $cashier, $slot, $float, &$drawers): void {
                $opened = $this->api->post($cashier, "/branches/{$crew->branch->id}/cash-sessions/open", ['cash_register_id' => $crew->registers[$slot], 'opening_float' => $float]);
                $drawers[$slot] = $opened->ok() ? $opened->id() : 0;
                $this->stats['sessions'] += $opened->ok() ? 1 : 0;
            });
            $agenda->add($open + 180, function () use ($crew, $cashier, $slot, &$drawers): void {
                if ($drawers[$slot] > 0 && $this->dice->chance(0.3)) {
                    $this->api->post($cashier, "/branches/{$crew->branch->id}/cash-sessions/{$drawers[$slot]}/movements", ['type' => 'pay_out', 'amount' => (string) $this->dice->pick([25000, 40000, 60000]), 'reason' => $this->dice->pick(['Beli es batu', 'Beli galon air', 'Ongkos kirim'])]);
                }
            });
            $agenda->add($close, function () use ($crew, $cashier, $slot, &$drawers): void {
                $this->closeDrawer($crew, $cashier, $drawers[$slot]);
            });
        }

        $orders = (int) round($crew->ordersPerDay * $this->scale * self::WEEKDAY[$day->dayOfWeekIso] * (0.85 + $this->dice->between(0, 30) / 100) * (1 + 0.012 * $index));

        for ($n = 0; $n < $orders; $n++) {
            $minute = $this->orderMinute();
            $agenda->add($minute, function () use ($crew, $day, $minute, $age, &$drawers, $agenda): void {
                $this->sell($crew, $day, $minute, $age, $drawers, $agenda);
            });
        }

        $this->office->stockLosses($crew, $day, $index, $agenda);
        $this->office->money($crew, $day, $index, $days, $agenda);

        while (! $agenda->isEmpty()) {
            [$minute, , $do] = $agenda->extract();

            if ($this->clock->at($day, $minute)) {
                $do();
            }
        }

        // Finished days are not left with drinks on the kitchen screen.
        if ($age > 1) {
            $this->finishKitchen($crew, $day);
        }
    }

    private function closeDrawer(BranchCrew $crew, User $cashier, int $session): void
    {
        if ($session === 0) {
            return;
        }

        $base = "/branches/{$crew->branch->id}/cash-sessions/{$session}";
        $expected = (float) $this->api->get($cashier, $base)->get('data.expected_cash', 0);
        $off = $this->dice->chance(0.3) ? $this->dice->pick([-5000, -2000, -500, 1000, 2000]) : 0;

        $this->api->post($cashier, "{$base}/close", array_filter([
            'counted_cash' => (string) max(0, (int) round($expected + $off)),
            'closing_note' => $off === 0 ? null : 'Selisih kembalian, sudah dicek ulang',
        ], fn (mixed $value): bool => $value !== null));
    }

    private function finishKitchen(BranchCrew $crew, CarbonImmutable $day): void
    {
        DB::table('orders')->where('branch_id', $crew->branch->id)->where('business_date', $day->toDateString())
            ->whereIn('status', ['confirmed', 'preparing', 'ready'])
            ->update([
                'status' => 'completed',
                'preparing_at' => DB::raw('COALESCE(preparing_at, DATE_ADD(confirmed_at, INTERVAL 2 MINUTE))'),
                'ready_at' => DB::raw('COALESCE(ready_at, DATE_ADD(confirmed_at, INTERVAL 7 MINUTE))'),
                'completed_at' => DB::raw('DATE_ADD(confirmed_at, INTERVAL 11 MINUTE)'),
            ]);
    }

    // Selling --------------------------------------------------------------

    /** @param  array<int, int>  $drawers */
    private function sell(BranchCrew $crew, CarbonImmutable $day, int $minute, int $age, array $drawers, Agenda $agenda): void
    {
        $slot = $this->slotAt($minute);
        $cashier = $crew->cashiers[$slot];

        if (($drawers[$slot] ?? 0) === 0) {
            $this->stats['skipped']++;

            return;
        }

        $branch = $crew->branch->id;
        $lines = $this->lines($crew);
        $type = $this->dice->chance(0.6) ? 'dine_in' : 'takeaway';
        // Points can only be spent when paying on the spot, so a bill left open earns them later.
        $openBill = $type === 'dine_in' && $minute <= 20 * 60 + 45 && $this->dice->chance(0.45);
        $body = ['type' => $type, 'items' => $lines];

        if ($this->dice->chance(0.07)) {
            $body['discount'] = ['type' => 'percent', 'value' => '10'];
        }

        if ($this->world->customers !== [] && $this->dice->chance(0.35)) {
            $body['customer_id'] = $this->regular();
        }

        $quote = $this->api->post($cashier, "/branches/{$branch}/orders/quote", $body);

        if (! $quote->ok()) {
            $this->stats['skipped']++;

            return;
        }

        $redeemable = (int) $quote->get('data.loyalty.max_redeemable', 0);

        if (! $openBill && isset($body['customer_id']) && $redeemable >= 20 && $this->dice->chance(0.4)) {
            $body['redeem_points'] = min($redeemable, $this->dice->pick([20, 40, 60]));
            $quote = $this->api->post($cashier, "/branches/{$branch}/orders/quote", $body);

            if (! $quote->ok()) {
                $this->stats['skipped']++;

                return;
            }
        }

        $total = $quote->text('data.total');
        $order = $this->api->post($cashier, "/branches/{$branch}/orders", [
            ...$body,
            'uuid' => (string) Str::uuid(),
            'expected_total' => $total,
            ...($openBill ? ['dining_table_id' => $this->dice->pick($crew->tables), 'customer_name' => $this->dice->pick(self::CUSTOMERS)] : ['payments' => [$this->payment($total)]]),
        ]);

        if (! $order->ok()) {
            $this->stats['skipped']++;

            return;
        }

        $id = $order->id();
        $this->stats['orders']++;

        if ($this->prepared($lines)) {
            $this->kitchen($crew, $day, $minute, $age, $id, $agenda);
        }

        if ($openBill) {
            $this->stats['open_bills']++;
            $agenda->add($minute + $this->dice->between(25, 70), fn () => $this->settleBill($crew, $id, $order->text('data.total'), $agenda));

            return;
        }

        if ($this->dice->chance(0.5)) {
            $agenda->add($minute, fn () => $this->api->post($cashier, "/branches/{$branch}/orders/{$id}/receipt"));
        }

        $this->maybeReverse($crew, $cashier, $slot, $day, $minute, $id, $order);
    }

    /** The bill is paid after the guests finish, sometimes with something more, and now and then it is cancelled. */
    private function settleBill(BranchCrew $crew, int $id, string $total, Agenda $agenda): void
    {
        $minute = (int) round((int) now(Clock::ZONE)->format('G') * 60 + (int) now(Clock::ZONE)->format('i'));
        $cashier = $crew->cashiers[$this->slotAt($minute)];
        $base = "/branches/{$crew->branch->id}/orders/{$id}";

        if ($this->dice->chance(0.04)) {
            $this->api->post($crew->manager, "{$base}/cancel", ['reason' => 'Tamu pergi sebelum membayar', 'wasted' => true]);
            $this->stats['cancelled']++;

            return;
        }

        if ($this->dice->chance(0.3)) {
            $more = $this->api->post($cashier, "{$base}/items", ['items' => $this->lines($crew, 1)]);
            $total = $more->ok() ? $more->text('data.total') : $total;
        }

        $this->api->post($cashier, "{$base}/payments", ['payments' => [$this->payment($total)], 'expected_total' => $total]);
    }

    /** A request to refund or void, which the manager then decides. */
    private function maybeReverse(BranchCrew $crew, User $cashier, int $slot, CarbonImmutable $day, int $minute, int $id, Reply $order): void
    {
        $roll = $this->dice->between(1, 1000);

        if ($roll > 35 || $minute > ($slot === self::MORNING ? 14 * 60 : 21 * 60 + 30)) {
            return;
        }

        $void = $roll <= 10;
        $items = (array) $order->get('data.items', []);
        $first = (int) ($items[0]['id'] ?? 0);

        if ($first === 0) {
            return;
        }

        $request = $this->api->post($cashier, "/branches/{$crew->branch->id}/orders/{$id}/refunds", $void
            ? ['type' => 'void', 'reason' => 'Salah input pesanan', 'items' => array_map(fn (array $item): array => ['order_item_id' => $item['id'], 'restock' => false], $items)]
            : ['type' => 'refund', 'reason' => $this->dice->pick(['Minuman salah dibuat', 'Pelanggan komplain rasa']), 'method' => 'cash', 'items' => [['order_item_id' => $first, 'quantity' => 1, 'restock' => false]]]);

        if (! $request->ok() || $request->get('data.status') !== 'pending') {
            return;
        }

        $this->clock->at($day, min($minute + 12, 22 * 60));
        $this->api->post($this->office->boss($crew, $day), "/branches/{$crew->branch->id}/refunds/{$request->id()}/approve", ['restock' => []]);
        $this->stats[$void ? 'voids' : 'refunds']++;
    }

    private function kitchen(BranchCrew $crew, CarbonImmutable $day, int $minute, int $age, int $id, Agenda $agenda): void
    {
        if ($age > 1) {
            return;
        }

        $barista = $crew->baristas[$this->slotAt($minute)];
        $at = $minute;

        foreach ([['confirmed', 'preparing', 1, 3], ['preparing', 'ready', 4, 8], ['ready', 'completed', 2, 6]] as [$from, $to, $low, $high]) {
            $at += $this->dice->between($low, $high);
            $agenda->add($at, fn () => $this->api->send($barista, 'PATCH', "/branches/{$crew->branch->id}/kitchen/orders/{$id}/status", ['from' => $from, 'status' => $to]));
        }
    }

    /** A few regulars come in all the time and most only now and then, so the loyalty levels are not all the same. */
    private function regular(): int
    {
        $weights = [];

        foreach ($this->world->customers as $i => $id) {
            $weights[$id] = max(1, intdiv(1000, $i + 1));
        }

        return (int) $this->dice->weighted($weights);
    }

    // Choosing what is ordered --------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(BranchCrew $crew, ?int $count = null): array
    {
        $count ??= (int) $this->dice->weighted([1 => 30, 2 => 40, 3 => 22, 4 => 8]);
        $weights = [];

        foreach ($this->products as $name => $variants) {
            if ($crew->key === 'dago' && in_array($name, ['Nasi Goreng Kampung', 'Mie Goreng Telur'], true)) {
                continue;
            }

            $weights[$name] = $variants[0]['weight'];
        }

        $lines = [];

        for ($i = 0; $i < $count; $i++) {
            $variants = $this->products[(string) $this->dice->weighted($weights)];
            $item = count($variants) === 1 || $this->dice->chance(0.65) ? $variants[0] : $this->dice->pick(array_slice($variants, 1));
            $line = ['variant_id' => $item['variant_id'], 'quantity' => $this->dice->chance(0.2) ? 2 : 1];

            if ($item['mods'] && $this->dice->chance(0.28)) {
                $line['modifier_ids'] = [$this->world->modifiers[(string) $this->dice->weighted(['shot' => 50, 'oat' => 30, 'vanilla' => 20])]];
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function prepared(array $lines): bool
    {
        foreach ($lines as $line) {
            foreach ($this->world->menu as $item) {
                if ($item['variant_id'] === $line['variant_id'] && $item['prepared']) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, string> */
    private function payment(string $total): array
    {
        $method = (string) $this->dice->weighted(['cash' => 40, 'qris' => 35, 'card' => 10, 'ewallet' => 10, 'bank_transfer' => 5]);

        if ($method === 'cash') {
            $step = $this->dice->pick([5000, 10000, 50000, 100000]);

            return ['method' => 'cash', 'tendered' => (string) (int) (ceil((float) $total / $step) * $step)];
        }

        return ['method' => $method, 'amount' => $total, 'reference' => strtoupper(substr($method, 0, 3)).'-'.$this->dice->between(100000, 999999)];
    }

    // Time -----------------------------------------------------------------

    private function slotAt(int $minute): int
    {
        return $minute < 14 * 60 + 25 ? self::MORNING : self::AFTERNOON;
    }

    private function minutes(string $time): int
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time));

        return $hour * 60 + $minute;
    }

    /** Mornings, lunch and the evening are busy; the rest of the day is quiet. */
    private function orderMinute(): int
    {
        $minute = match ($this->dice->weighted(['morning' => 38, 'noon' => 30, 'evening' => 32])) {
            'morning' => $this->dice->around(8 * 60 + 50, 60),
            'noon' => $this->dice->around(12 * 60 + 50, 50),
            default => $this->dice->around(18 * 60, 90),
        };

        return (int) max(7 * 60 + 45, min(21 * 60 + 15, round($minute)));
    }
}
