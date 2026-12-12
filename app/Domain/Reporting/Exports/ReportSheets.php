<?php

namespace App\Domain\Reporting\Exports;

use App\Domain\Reporting\CashFlow;
use App\Domain\Reporting\ProfitLoss;
use App\Domain\Reporting\SalesSummary;
use App\Domain\Reporting\SalesTrend;

/**
 * Lays each report out as tables. The figures are the ones the screens show,
 * taken from the same Reporting queries, so a file can never disagree with them.
 */
class ReportSheets
{
    /** Report types an export may ask for, with the title each file carries. */
    public const TYPES = [
        'sales-summary' => 'Ringkasan penjualan',
        'sales-trend' => 'Penjualan per hari',
        'cash-flow' => 'Arus kas',
        'profit-loss' => 'Laba rugi',
    ];

    private const METHODS = [
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        'bank_transfer' => 'Transfer bank',
        'card' => 'Kartu',
        'ewallet' => 'E-wallet',
    ];

    public function __construct(
        private readonly SalesSummary $summary,
        private readonly SalesTrend $trend,
        private readonly CashFlow $cashFlow,
        private readonly ProfitLoss $profitLoss,
    ) {}

    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @param  list<string>  $meta  the lines that say whose figures these are
     */
    public function build(string $type, array $branchIds, string $from, string $to, string $timezone, array $meta): Sheet
    {
        $sheet = new Sheet(self::TYPES[$type], $meta);

        match ($type) {
            'sales-summary' => $this->salesSummary($sheet, ($this->summary)($branchIds, $from, $to)),
            'sales-trend' => $this->salesTrend($sheet, ($this->trend)($branchIds, $from, $to)),
            'cash-flow' => $this->cashFlow($sheet, ($this->cashFlow)($branchIds, $from, $to, $timezone)),
            default => $this->profitLoss($sheet, ($this->profitLoss)($branchIds, $from, $to, $timezone)),
        };

        return $sheet;
    }

    /** @param  array<string, mixed>  $d */
    private function salesSummary(Sheet $sheet, array $d): void
    {
        $sheet->section('Ringkasan', ['Keterangan', 'Nilai'], [
            ['Transaksi', Cell::int($d['orders'])],
            ['Penjualan kotor', Cell::money($d['gross_sales'])],
            ['Diskon', Cell::money($d['discounts'])],
            ['Refund', Cell::money($d['refunds'])],
            ['Jumlah refund', Cell::int($d['refund_count'])],
            ['Penjualan bersih', Cell::money($d['net_sales'])],
            ['Rata-rata per transaksi', Cell::money($d['average_order'])],
            ['Biaya layanan', Cell::money($d['service_charge'])],
            ['Pajak', Cell::money($d['tax'])],
            ['Uang diterima', Cell::money($d['collected'])],
            ['Transaksi di-void', Cell::int($d['voided'])],
            ['Pesanan dibatalkan', Cell::int($d['cancelled'])],
        ]);

        $this->methods($sheet, 'Metode pembayaran', $d['payment_methods']);

        $sheet->section(
            'Produk terlaris (sebelum refund)',
            ['Produk', 'Varian', 'Jumlah', 'Penjualan'],
            $this->rows($d['top_products'], fn (array $r): array => [$r['product'], $r['variant'], Cell::int($r['quantity']), Cell::money($r['amount'])]),
        );

        $sheet->section(
            'Per cabang',
            ['Cabang', 'Transaksi', 'Uang diterima'],
            $this->rows($d['branches'], fn (array $r): array => [$r['name'], Cell::int($r['orders']), Cell::money($r['collected'])]),
        );
    }

    /** @param  list<array{date: string, orders: int, net_sales: string}>  $days */
    private function salesTrend(Sheet $sheet, array $days): void
    {
        $sheet->section(null, ['Tanggal', 'Transaksi', 'Penjualan bersih'], array_map(
            fn (array $day): array => [$day['date'], Cell::int($day['orders']), Cell::money($day['net_sales'])],
            $days,
        ));
    }

    /** @param  array<string, mixed>  $d */
    private function cashFlow(Sheet $sheet, array $d): void
    {
        $sheet->section('Ringkasan', ['Keterangan', 'Nilai'], [
            ['Penjualan', Cell::money($d['inflows']['sales'])],
            ['Pemasukan lain', Cell::money($d['inflows']['other_income'])],
            ['Uang masuk', Cell::money($d['inflows']['total'])],
            ['Refund', Cell::money($d['outflows']['refunds'])],
            ['Pembayaran ke pemasok', Cell::money($d['outflows']['supplier_payments'])],
            ['Pengeluaran disetujui', Cell::money($d['outflows']['expenses'])],
            ['Uang keluar', Cell::money($d['outflows']['total'])],
            ['Arus kas bersih', Cell::money($d['net'])],
        ]);

        $this->methods($sheet, 'Penjualan per metode pembayaran', $d['inflows']['payment_methods']);

        $sheet->section('Per hari', ['Tanggal', 'Masuk', 'Keluar', 'Bersih'], $this->rows($d['daily'], fn (array $r): array => [$r['date'], Cell::money($r['inflow']), Cell::money($r['outflow']), Cell::money($r['net'])]));

        $sheet->section('Per cabang', ['Cabang', 'Masuk', 'Keluar', 'Bersih'], $this->rows($d['branches'], fn (array $r): array => [$r['name'], Cell::money($r['inflow']), Cell::money($r['outflow']), Cell::money($r['net'])]));
    }

    /** @param  array<string, mixed>  $d */
    private function profitLoss(Sheet $sheet, array $d): void
    {
        $loss = $d['inventory_losses'];

        $sheet->section('Laporan laba rugi', ['Keterangan', 'Nilai'], [
            ['Penjualan bersih', Cell::money($d['net_sales'])],
            ['HPP (biaya bahan terjual)', Cell::money($d['cogs'])],
            ['Laba kotor', Cell::money($d['gross_profit'])],
            ['Margin kotor', $d['gross_margin'] === null ? '' : Cell::percent($d['gross_margin'])],
            ['Biaya layanan', Cell::money($d['service_charge'])],
            ['Pemasukan lain', Cell::money($d['other_income'])],
            ['Kerugian stok', Cell::money($loss['total'])],
            ['Pengeluaran disetujui', Cell::money($d['expenses']['total'])],
            ['Laba operasional', Cell::money($d['operating_profit'])],
        ]);

        $sheet->section('Kerugian stok', ['Jenis', 'Nilai'], [
            ['Terbuang', Cell::money($loss['waste'])],
            ['Kedaluwarsa', Cell::money($loss['expired'])],
            ['Penyesuaian stok (kurang)', Cell::money($loss['adjustments'])],
            ['Stok opname (kurang)', Cell::money($loss['opname'])],
            ['Hilang di perjalanan transfer', Cell::money($loss['transfers'])],
        ]);

        $sheet->section('Pengeluaran per kategori', ['Kategori', 'Nilai'], $this->rows($d['expenses']['categories'], fn (array $r): array => [$r['name'], Cell::money($r['amount'])]));

        $sheet->section('Per cabang', ['Cabang', 'Penjualan bersih', 'Laba kotor', 'Laba operasional'], $this->rows($d['branches'], fn (array $r): array => [$r['name'], Cell::money($r['net_sales']), Cell::money($r['gross_profit']), Cell::money($r['operating_profit'])]));
    }

    /**
     * One table row for each item, as a list.
     *
     * @param  iterable<array<string, mixed>>  $items
     * @param  \Closure(array<string, mixed>): list<Cell|string|int>  $row
     * @return list<list<Cell|string|int>>
     */
    private function rows(iterable $items, \Closure $row): array
    {
        $rows = [];

        foreach ($items as $item) {
            $rows[] = $row($item);
        }

        return $rows;
    }

    /** @param  iterable<array{method: string, amount: string}>  $methods */
    private function methods(Sheet $sheet, string $heading, iterable $methods): void
    {
        $rows = [];

        foreach ($methods as $row) {
            $rows[] = [self::METHODS[$row['method']] ?? $row['method'], Cell::money($row['amount'])];
        }

        $sheet->section($heading, ['Metode', 'Jumlah'], $rows);
    }
}
