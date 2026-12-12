<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/** @return list<string> the kinds of notification this user has, sorted */
function inbox(User $user): array
{
    return $user->notifications()->pluck('type')->sort()->values()->all();
}

test('approvers of the branch hear about a pending expense, and its author about the decision', function () {
    $s = spenders();
    $id = spend($s, $s['manager'])->assertCreated()->json('data.id');

    foreach (['second', 'admin', 'owner'] as $approver) {
        expect(inbox($s[$approver]))->toBe(['expense.pending']);
    }

    // Not the author, not someone who cannot approve, not another branch.
    foreach (['manager', 'cashier', 'elsewhere'] as $other) {
        expect(inbox($s[$other]))->toBe([]);
    }

    $pending = $s['second']->notifications()->firstOrFail();
    expect($pending->data['link'])->toBe("/expenses/{$id}")
        ->and($pending->getAttribute('branch_id'))->toBe($s['a']->id)
        ->and($pending->data['body'])->toContain('Rp250.000');

    actingAs($s['second'])->postJson(spendings($s['a'], "/{$id}/reject"), ['note' => 'Nota tidak jelas'])->assertOk();

    expect(inbox($s['manager']))->toBe(['expense.rejected'])
        ->and($s['manager']->notifications()->firstOrFail()->data['body'])->toContain('Nota tidak jelas')
        // The one who decided is not told about it.
        ->and(inbox($s['second']))->toBe(['expense.pending']);
});

test('spending above the manager limit is announced only to those who may approve it', function () {
    $s = spenders();
    spend($s, $s['manager'], '1000001')->assertCreated();

    expect(inbox($s['second']))->toBe([])
        ->and(inbox($s['admin']))->toBe(['expense.pending'])
        ->and(inbox($s['owner']))->toBe(['expense.pending']);
});

test('what needs no approval announces nothing', function () {
    $s = spenders();
    spend($s, $s['owner'])->assertCreated()->assertJsonPath('data.status', 'approved');

    expect(User::query()->get()->flatMap(fn (User $user) => inbox($user))->all())->toBe([]);
});

test('the inbox lists, counts and marks notifications as read', function () {
    $s = spenders();
    spend($s, $s['manager'])->assertCreated();
    spend($s, $s['manager'], '300000', 'e2')->assertCreated();

    actingAs($s['owner']);
    $first = getJson('/api/v1/notifications')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.unread_count', 2)
        ->assertJsonPath('data.0.kind', 'expense.pending')
        ->assertJsonPath('data.0.title', 'Pengeluaran menunggu persetujuan')
        ->assertJsonPath('data.0.branch_name', 'Cabang A')
        ->assertJsonPath('data.0.read_at', null)
        ->json('data.0.id');

    postJson("/api/v1/notifications/{$first}/read")->assertOk()->assertJsonPath('data.id', $first);
    getJson('/api/v1/notifications?unread=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.unread_count', 1);

    // Someone else's notification does not exist for this user.
    $theirs = $s['admin']->notifications()->firstOrFail()->id;
    postJson("/api/v1/notifications/{$theirs}/read")->assertNotFound();
    postJson('/api/v1/notifications/not-a-uuid/read')->assertNotFound();

    postJson('/api/v1/notifications/read-all')->assertNoContent();
    getJson('/api/v1/notifications')->assertJsonPath('meta.unread_count', 0);
    expect($s['admin']->unreadNotifications()->count())->toBe(2);
});

test('notifications of a branch the user no longer works at are hidden', function () {
    $s = spenders();
    spend($s, $s['manager'])->assertCreated();
    $id = $s['second']->notifications()->firstOrFail()->id;

    $s['second']->employee->branches()->sync([$s['b']->id]);

    actingAs($s['second']);
    getJson('/api/v1/notifications')->assertJsonCount(0, 'data')->assertJsonPath('meta.unread_count', 0);
    postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
});

test('a rolled back decision announces nothing', function () {
    ['organization' => $org, 'a' => $a] = business();
    $beans = ingredient($org);
    [$asker, $approver] = [staff(RoleName::Manager, $org, $a), staff(RoleName::Manager, $org, $a)];
    $url = "/api/v1/branches/{$a->id}/stock-adjustments";

    $id = actingAs($asker)->postJson($url, ['reason' => 'Koreksi', 'items' => [line($beans, '-5')]])->assertCreated()->json('data.id');
    expect(inbox($approver))->toBe(['stock_adjustment.pending']);

    // There is no stock to take, so the approval fails and is undone.
    actingAs($approver)->postJson("{$url}/{$id}/approve")->assertUnprocessable();
    expect(inbox($asker))->toBe([]);

    actingAs($approver)->postJson("{$url}/{$id}/reject", ['note' => 'Salah input'])->assertOk();
    expect(inbox($asker))->toBe(['stock_adjustment.rejected']);
});

test('a submitted opname is announced to approvers, and its approval to whoever submitted it', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $beans = ingredient($org);
    enter($owner, $a, 'manual_in', [line($beans, '1000')]);
    [$counter, $approver] = [staff(RoleName::Manager, $org, $a), staff(RoleName::Manager, $org, $a)];
    $url = "/api/v1/branches/{$a->id}/stock-opnames";

    $id = actingAs($counter)->postJson($url, [])->assertCreated()->json('data.id');
    expect(inbox($approver))->toBe([]);

    actingAs($counter)->putJson("{$url}/{$id}/items", ['items' => [
        ['ingredient_id' => $beans->id, 'quantity' => '990', 'unit' => 'g'],
    ]])->assertOk();
    actingAs($counter)->postJson("{$url}/{$id}/submit")->assertOk();

    expect(inbox($approver))->toBe(['stock_opname.submitted'])
        ->and(inbox($owner))->toBe(['stock_opname.submitted'])
        ->and(inbox($counter))->toBe([]);

    actingAs($approver)->postJson("{$url}/{$id}/approve")->assertOk();
    expect(inbox($counter))->toBe(['stock_opname.approved']);
});

test('a transfer is announced to the sender, and its progress to the branch that asked', function () {
    $t = twoBranches();
    $id = askFor($t)->assertCreated()->json('data.id');

    expect(inbox($t['senders']))->toBe(['stock_transfer.pending'])
        ->and(inbox($t['owner']))->toBe(['stock_transfer.pending'])
        ->and(inbox($t['askers']))->toBe([])
        ->and($t['senders']->notifications()->firstOrFail()->getAttribute('branch_id'))->toBe($t['b']->id);

    actingAs($t['senders'])->postJson(transfers($t['b'], "/{$id}/approve"))->assertOk();
    sendOut($t, $id)->assertOk();

    expect(inbox($t['askers']))->toBe(['stock_transfer.approved', 'stock_transfer.shipped'])
        ->and($t['askers']->notifications()->firstOrFail()->getAttribute('branch_id'))->toBe($t['a']->id)
        ->and(inbox($t['senders']))->toBe(['stock_transfer.pending']);
});

test('low stock is announced once, when the minimum is reached', function () {
    $shop = shop();
    $manager = staff(RoleName::Manager, $shop['organization'], $shop['a']);
    actingAs($shop['owner'])->putJson("/api/v1/branches/{$shop['a']->id}/inventory/{$shop['beans']->id}", ['minimum_quantity' => '980'])->assertNoContent();

    actingAs($shop['cashier']);
    checkout($shop, sale($shop))->assertCreated();
    expect(balance($shop['a'], $shop['beans'])->quantity)->toBe('964.000');

    expect(inbox($manager))->toBe(['stock.low'])
        ->and(inbox($shop['owner']))->toBe(['stock.low'])
        ->and(inbox($shop['cashier']))->toBe([])
        ->and($manager->notifications()->firstOrFail()->data['body'])->toContain('Biji kopi')->not->toContain('Susu');

    // Already low: the next sale says nothing new.
    actingAs($shop['cashier']);
    checkout($shop, sale($shop, ['uuid' => (string) Str::uuid()]))->assertCreated();
    expect(inbox($manager))->toBe(['stock.low']);
});

test('a drawer closed with a difference is announced to cash managers', function () {
    ['organization' => $org, 'a' => $a, 'owner' => $owner] = business();
    $cashier = staff(RoleName::Cashier, $org, $a);
    $manager = staff(RoleName::Manager, $org, $a);
    $till = register($a);

    $even = openCash($cashier, $till, '200000');
    postJson(cashUrl($a, $even, '/close'), ['counted_cash' => '200000'])->assertOk();
    expect(inbox($manager))->toBe([]);

    $short = openCash($cashier, $till, '200000');
    postJson(cashUrl($a, $short, '/close'), ['counted_cash' => '180000', 'closing_note' => 'Kurang'])->assertOk();

    expect(inbox($manager))->toBe(['cash.difference'])
        ->and(inbox($owner))->toBe(['cash.difference'])
        ->and(inbox($cashier))->toBe([])
        ->and($manager->notifications()->firstOrFail()->data['body'])->toContain('kurang Rp20.000');
});

test('a refund request reaches the managers, and their answer the cashier', function () {
    $shop = sold();

    actingAs($shop['cashier']);
    $id = reverse($shop, cashBack($shop, 1))->assertCreated()->json('data.id');

    expect(inbox($shop['manager']))->toBe(['refund.pending'])
        ->and(inbox($shop['owner']))->toBe(['refund.pending'])
        ->and(inbox($shop['cashier']))->toBe([]);

    actingAs($shop['manager']);
    decide($shop, $id, 'reject', ['note' => 'Sudah diminum'])->assertOk();

    expect(inbox($shop['cashier']))->toBe(['refund.rejected'])
        ->and($shop['cashier']->notifications()->firstOrFail()->data['link'])->toBe('/pos/receipts');
});
