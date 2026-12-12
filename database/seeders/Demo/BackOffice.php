<?php

namespace Database\Seeders\Demo;

use App\Domain\Identity\Models\User;
use App\Domain\Inventory\Models\BranchInventory;
use Carbon\CarbonImmutable;

/**
 * What happens behind the counter: buying stock and paying for it, moving it
 * between branches, writing off waste, counting the shelves, and the money
 * going out and coming in that is not a sale.
 */
final class BackOffice
{
    /** @var array<string, int> */
    public array $stats = [];

    public function __construct(
        private readonly ApiClient $api,
        private readonly Dice $dice,
        private readonly Clock $clock,
        private readonly World $world,
    ) {}

    /** Whoever runs the branch today: the manager, or the admin on the manager's day off. */
    public function boss(BranchCrew $crew, CarbonImmutable $day): User
    {
        return $day->dayOfWeekIso === 7 ? $this->world->admin : $crew->manager;
    }

    /** Orders whatever has fallen below half of what the branch keeps, then receives and pays for it. */
    public function restock(CarbonImmutable $day, int $dayIndex): void
    {
        if (! $this->clock->at($day, 6 * 60 + 30)) {
            return;
        }

        foreach ($this->world->crews as $crew) {
            /** @var array<string, list<array<string, mixed>>> $bySupplier */
            $bySupplier = [];

            foreach (Setup::INGREDIENTS as $key => [, $unit, $buyUnit, $price, $keep, $supplier]) {
                $id = $this->world->ingredients[$key];
                $target = $keep * $crew->scale;
                $have = (float) BranchInventory::query()->where('branch_id', $crew->branch->id)->where('ingredient_id', $id)->value('quantity');

                if ($have >= $target / 2) {
                    continue;
                }

                $gap = $target - $have;
                $quantity = match ($buyUnit) {
                    'kg', 'l' => $unit === 'g' || $unit === 'ml' ? ceil($gap / 1000 * 2) / 2 : ceil($gap),
                    default => ceil($gap),
                };
                $drift = 1 + 0.05 * sin($dayIndex / 9 + ord($key[0]));
                $rounding = $price >= 10000 ? 500 : 50;

                $bySupplier[$supplier][] = [
                    'ingredient_id' => $id, 'quantity' => (string) $quantity, 'unit' => $buyUnit,
                    'price' => (string) (int) (round($price * $drift / $rounding) * $rounding),
                ];
            }

            foreach ($bySupplier as $supplier => $items) {
                $this->purchase($crew, $day, $supplier, $items);
            }

            if ($dayIndex === 0) {
                foreach (Setup::INGREDIENTS as $key => [, , , , $keep]) {
                    $this->api->put($crew->manager, "/branches/{$crew->branch->id}/inventory/{$this->world->ingredients[$key]}", ['minimum_quantity' => (string) round($keep * $crew->scale * 0.25)]);
                }
            }
        }
    }

    /** @param  list<array<string, mixed>>  $items */
    private function purchase(BranchCrew $crew, CarbonImmutable $day, string $supplier, array $items): void
    {
        $base = "/branches/{$crew->branch->id}/purchase-orders";
        $order = $this->api->post($crew->manager, $base, [
            'supplier_id' => $this->world->suppliers[$supplier],
            'expected_date' => $day->toDateString(),
            'note' => 'Restok rutin',
            'items' => $items,
        ]);

        if (! $order->ok()) {
            return;
        }

        $id = $order->id();
        $this->api->post($crew->manager, "{$base}/{$id}/submit");

        $received = $this->api->post($crew->manager, "{$base}/{$id}/receipts", ['items' => array_map(
            fn (array $line): array => ['ingredient_id' => $line['ingredient_id'], 'quantity' => $line['quantity'], 'unit' => $line['unit']],
            $items,
        )]);

        if (! $received->ok()) {
            return;
        }

        $total = array_sum(array_map(fn (array $line): float => (float) $line['quantity'] * (float) $line['price'], $items));
        $paid = match ($this->dice->weighted(['full' => 70, 'half' => 20, 'none' => 10])) {
            'full' => $total,
            'half' => round($total / 2 / 1000) * 1000,
            default => 0.0,
        };

        if ($paid > 0) {
            $this->api->post($crew->manager, "{$base}/{$id}/payments", ['amount' => (string) (int) $paid, 'method' => 'bank_transfer', 'reference' => 'TRX-'.$this->dice->between(100000, 999999)]);
        }

        $this->stats['purchases'] = ($this->stats['purchases'] ?? 0) + 1;
    }

    /** Stock moves between branches: asked for, approved, sent, and counted on arrival. */
    public function transfers(CarbonImmutable $day, int $dayIndex): void
    {
        $plans = [
            7 => ['kemang', [['beans', 3000, 3000], ['milk', 8000, 8000]], null],
            15 => ['dago', [['beans', 2000, 1900], ['cocoa', 1000, 1000]], 'Sebagian tumpah di perjalanan'],
        ];

        if (! isset($plans[$dayIndex]) || ! $this->clock->at($day, 9 * 60)) {
            return;
        }

        [$askKey, $lines, $shortNote] = $plans[$dayIndex];
        $asker = $this->world->crews[$askKey];
        $sender = $this->world->crews['menteng'];
        $units = fn (string $key): string => Setup::INGREDIENTS[$key][1];

        $made = $this->api->post($asker->manager, "/branches/{$asker->branch->id}/stock-transfers", [
            'from_branch_id' => $sender->branch->id,
            'note' => 'Stok cabang hampir habis sebelum akhir pekan',
            'items' => array_map(fn (array $line): array => ['ingredient_id' => $this->world->ingredients[$line[0]], 'quantity' => (string) $line[1], 'unit' => $units($line[0])], $lines),
        ]);

        if (! $made->ok()) {
            return;
        }

        $id = $made->id();
        $from = "/branches/{$sender->branch->id}/stock-transfers/{$id}";
        $this->clock->at($day, 9 * 60 + 25);
        $this->api->post($sender->manager, "{$from}/approve");
        $this->clock->at($day, 10 * 60 + 10);
        $this->api->post($sender->manager, "{$from}/ship");
        $this->clock->at($day, 14 * 60);
        $this->api->post($asker->manager, "/branches/{$asker->branch->id}/stock-transfers/{$id}/receive", [
            'items' => array_map(fn (array $line): array => ['ingredient_id' => $this->world->ingredients[$line[0]], 'quantity' => (string) $line[2], 'unit' => $units($line[0])], $lines),
            'note' => $shortNote,
        ]);
        $this->stats['transfers'] = ($this->stats['transfers'] ?? 0) + 1;
    }

    /** A count of the shelves, a little under the books, approved by someone else. */
    public function opname(BranchCrew $crew, CarbonImmutable $day): void
    {
        if (! $this->clock->at($day, 6 * 60 + 50)) {
            return;
        }

        $base = "/branches/{$crew->branch->id}/stock-opnames";
        $id = $this->api->post($crew->manager, $base, [])->id();

        if ($id === 0) {
            return;
        }

        $counts = [];

        foreach (['beans', 'milk', 'sugar', 'cups', 'cocoa', 'eggs'] as $key) {
            $book = (float) BranchInventory::query()->where('branch_id', $crew->branch->id)->where('ingredient_id', $this->world->ingredients[$key])->value('quantity');
            $counts[] = ['ingredient_id' => $this->world->ingredients[$key], 'quantity' => (string) max(0, (int) round($book * (1 - $this->dice->between(0, 4) / 100))), 'unit' => Setup::INGREDIENTS[$key][1]];
        }

        $this->api->put($crew->manager, "{$base}/{$id}/items", ['items' => $counts]);
        $this->api->post($crew->manager, "{$base}/{$id}/submit");
        $this->clock->at($day, 7 * 60 + 5);
        $this->api->post($this->world->admin, "{$base}/{$id}/approve");
        $this->stats['opnames'] = ($this->stats['opnames'] ?? 0) + 1;
    }

    /** Spilled or expired stock written off, and a correction someone else has to approve. */
    public function stockLosses(BranchCrew $crew, CarbonImmutable $day, int $dayIndex, Agenda $agenda): void
    {
        $boss = $this->boss($crew, $day);
        $branch = $crew->branch->id;
        $ing = $this->world->ingredients;

        if ($dayIndex % 3 === 1) {
            $agenda->add(16 * 60 + 40, fn () => $this->api->post($boss, "/branches/{$branch}/stock-entries", [
                'type' => 'waste', 'note' => 'Tumpah saat membuat minuman',
                'items' => [['ingredient_id' => $ing['milk'], 'quantity' => (string) $this->dice->pick([200, 300, 500]), 'unit' => 'ml', 'total_cost' => null]],
            ]));
        }

        if ($dayIndex % 7 === 3) {
            $agenda->add(17 * 60 + 5, fn () => $this->api->post($boss, "/branches/{$branch}/stock-entries", [
                'type' => 'expired', 'note' => 'Melewati tanggal kedaluwarsa',
                'items' => [['ingredient_id' => $ing['milk'], 'quantity' => '1000', 'unit' => 'ml', 'total_cost' => null]],
            ]));
        }

        if ($dayIndex % 14 === 6) {
            $agenda->add(17 * 60 + 20, function () use ($boss, $branch, $ing, $day): void {
                $made = $this->api->post($boss, "/branches/{$branch}/stock-adjustments", [
                    'reason' => 'Koreksi setelah penggilingan', 'items' => [['ingredient_id' => $ing['beans'], 'quantity' => '-150', 'unit' => 'g', 'total_cost' => null]],
                ]);

                if ($made->ok()) {
                    $this->clock->at($day, 17 * 60 + 40);
                    $this->api->post($this->approverFor($boss), "/branches/{$branch}/stock-adjustments/{$made->id()}/approve");
                }
            });
        }
    }

    /** Spending that waits for someone else to approve, and income that is not a sale. */
    public function money(BranchCrew $crew, CarbonImmutable $day, int $dayIndex, int $days, Agenda $agenda): void
    {
        $boss = $this->boss($crew, $day);
        $branch = $crew->branch->id;
        $rent = ['menteng' => 18000000, 'kemang' => 14000000, 'dago' => 10000000][$crew->key];

        /** @var list<array{0: string, 1: int, 2: string, 3: string, 4: string}> $spend a category, amount, what, payee and what happens to it: approve, reject or wait */
        $spend = [];

        if ($dayIndex % 30 === 0) {
            $spend[] = ['Sewa tempat', $rent, 'Sewa tempat bulanan', 'Pengelola gedung', 'approve'];
        }

        if ($dayIndex % 30 === 9) {
            $spend[] = ['Listrik dan air', $this->dice->between(12, 24) * 100000, 'Tagihan listrik', 'PLN', 'approve'];
        }

        if ($dayIndex % 30 === 11) {
            $spend[] = ['Listrik dan air', $this->dice->between(30, 45) * 10000, 'Tagihan air', 'PDAM', 'approve'];
        }

        if ($dayIndex % 7 === 2) {
            $spend[] = ['Perlengkapan', $this->dice->between(6, 16) * 50000, $this->dice->pick(['Sedotan, tisu dan kantong', 'Bahan pembersih', 'Struk dan kertas thermal']), 'Toko Serba Ada', 'approve'];
        }

        if ($dayIndex % 14 === 5) {
            $spend[] = ['Perawatan alat', $this->dice->between(5, 18) * 50000, 'Servis mesin espresso', 'Teknik Kopi Jaya', 'approve'];
        }

        if ($dayIndex === 12 && $crew->key === 'kemang') {
            $spend[] = ['Pemasaran', 1500000, 'Cetak spanduk dan voucher', 'Percetakan Warna', 'approve'];
        }

        if ($dayIndex === 17 && $crew->key === 'menteng') {
            $spend[] = ['Transportasi', 2500000, 'Taksi online untuk antar bahan', 'Aplikasi taksi', 'reject'];
        }

        // The last day leaves one waiting, so the approval queue is not empty.
        if ($dayIndex === $days - 1 && $crew->key === 'dago') {
            $spend[] = ['Perlengkapan', 650000, 'Gelas dan tutup cadangan', 'UD Kemasan Mandiri', 'wait'];
        }

        foreach ($spend as $i => [$category, $amount, $what, $payee, $decision]) {
            $agenda->add(11 * 60 + $i * 7, function () use ($boss, $branch, $category, $amount, $what, $payee, $decision, $day, $agenda): void {
                $made = $this->api->post($boss, "/branches/{$branch}/expenses", [
                    'expense_category_id' => $this->world->expenseCategories[$category],
                    'expense_date' => $day->toDateString(), 'amount' => (string) $amount, 'description' => $what, 'payee' => $payee,
                ]);

                if (! $made->ok() || $decision === 'wait' || $made->get('data.status') !== 'pending') {
                    return;
                }

                $id = $made->id();
                $agenda->add(17 * 60 + 30, fn () => $this->api->post(
                    $this->approverFor($boss),
                    "/branches/{$branch}/expenses/{$id}/{$decision}",
                    $decision === 'reject' ? ['note' => 'Pakai kurir langganan, bukan taksi online'] : [],
                ));
            });
        }

        if ($dayIndex % 11 === 4 || $dayIndex % 17 === 8) {
            [$what, $amount, $payer] = $dayIndex % 11 === 4 ? ['Sewa area bazar akhir pekan', 750000, 'Panitia bazar'] : ['Penjualan kardus bekas', 120000, 'Pengepul'];
            $agenda->add(15 * 60, fn () => $this->api->post($boss, "/branches/{$branch}/incomes", [
                'income_date' => $day->toDateString(), 'amount' => (string) $amount, 'description' => $what, 'payer' => $payer,
            ]));
        }
    }

    /** The one who may decide on what the given person recorded: never themselves. */
    private function approverFor(User $recorder): User
    {
        return $recorder->is($this->world->admin) ? $this->world->owner : $this->world->admin;
    }
}
