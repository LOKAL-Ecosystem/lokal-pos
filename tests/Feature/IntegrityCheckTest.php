<?php

use App\Support\Integrity\IntegrityCheck;
use Illuminate\Support\Facades\DB;

it('passes on the demo books and catches a balance that drifts from its ledger', function () {
    seedDemo();

    expect(Artisan::call('integrity:check'))->toBe(0);

    $checks = app(IntegrityCheck::class)();
    expect($checks)->toHaveCount(5)
        ->and(array_column($checks, 'ok'))->each->toBeTrue()
        ->and($checks['paid orders are paid in full, once']['checked'])->toBeGreaterThan(0);

    // Stock: a balance changed without a ledger entry.
    $inventory = DB::table('branch_inventories')->orderBy('id')->first();
    DB::table('branch_inventories')->where('id', $inventory->id)->update(['quantity' => DB::raw('quantity + 5')]);

    $broken = app(IntegrityCheck::class)();
    expect($broken['stock balance equals its ledger']['ok'])->toBeFalse()
        ->and($broken['stock balance equals its ledger']['problems'])->toBe(1)
        ->and($broken['stock ledger chain ends at the balance']['ok'])->toBeFalse()
        ->and(Artisan::call('integrity:check'))->toBe(1);

    DB::table('branch_inventories')->where('id', $inventory->id)->update(['quantity' => -3]);
    expect(app(IntegrityCheck::class)()['no stock below zero']['problems'])->toBe(1);
    DB::table('branch_inventories')->where('id', $inventory->id)->update(['quantity' => $inventory->quantity]);

    // Points: a balance changed without a ledger entry.
    DB::table('loyalty_accounts')->orderBy('id')->limit(1)->increment('points_balance', 10);
    expect(app(IntegrityCheck::class)()['loyalty points equal their ledger']['problems'])->toBe(1);
    DB::table('loyalty_accounts')->orderBy('id')->limit(1)->decrement('points_balance', 10);

    // Money: a payment removed from a paid order.
    $payment = DB::table('payments')->orderBy('id')->first();
    DB::table('payments')->where('id', $payment->id)->update(['amount' => DB::raw('amount + 1000')]);
    expect(app(IntegrityCheck::class)()['paid orders are paid in full, once']['problems'])->toBe(1);
    DB::table('payments')->where('id', $payment->id)->update(['amount' => $payment->amount]);

    expect(Artisan::call('integrity:check'))->toBe(0);
});
