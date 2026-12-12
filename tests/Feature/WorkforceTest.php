<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Domain\Workforce\Models\EmployeeAttendance;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function crew(): array
{
    $business = business();
    ['organization' => $org, 'a' => $a, 'b' => $b] = $business;

    return [
        ...$business,
        'manager' => staff(RoleName::Manager, $org, $a),
        'cashier' => staff(RoleName::Cashier, $org, $a),
        'barista' => staff(RoleName::Barista, $org, $a),
        'elsewhere' => staff(RoleName::Manager, $org, $b),
    ];
}

function rota(Branch $branch, string $path = ''): string
{
    return "/api/v1/branches/{$branch->id}/{$path}";
}

/** 08:00 to 16:00 in Jakarta on 14 December 2026, for the given person. */
function planShift(array $c, User $who, array $overrides = [])
{
    return actingAs($c['manager'])->postJson(rota($c['a'], 'shifts'), [
        'employee_id' => $who->employee->id,
        'date' => '2026-12-14',
        'start_time' => '08:00',
        'end_time' => '16:00',
        'note' => 'Pagi',
        ...$overrides,
    ]);
}

test('a manager plans shifts in the branch clock and sees them back', function () {
    $c = crew();

    planShift($c, $c['cashier'])->assertCreated()
        ->assertJsonPath('data.date', '2026-12-14')
        ->assertJsonPath('data.start_time', '08:00')
        ->assertJsonPath('data.end_time', '16:00')
        ->assertJsonPath('data.starts_at', '2026-12-14T01:00:00+00:00')
        ->assertJsonPath('data.ends_next_day', false);

    // A shift that ends before it starts runs past midnight.
    planShift($c, $c['barista'], ['start_time' => '22:00', 'end_time' => '06:00'])->assertCreated()
        ->assertJsonPath('data.ends_next_day', true)
        ->assertJsonPath('data.ends_at', '2026-12-14T23:00:00+00:00');

    actingAs($c['manager'])->getJson(rota($c['a'], 'shifts?from=2026-12-14&to=2026-12-14'))->assertOk()->assertJsonCount(2, 'data');
    actingAs($c['manager'])->getJson(rota($c['a'], 'shifts?from=2026-12-15&to=2026-12-15'))->assertOk()->assertJsonCount(0, 'data');
    actingAs($c['manager'])->getJson(rota($c['a'], 'shifts/staff'))->assertOk()->assertJsonCount(3, 'data');
});

test('one person cannot hold two overlapping shifts, nor work at a branch they are not in', function () {
    $c = crew();
    $id = planShift($c, $c['cashier'])->assertCreated()->json('data.id');

    planShift($c, $c['cashier'], ['start_time' => '15:00', 'end_time' => '20:00'])->assertUnprocessable()->assertJsonValidationErrors('start_time');
    // Back to back is fine.
    planShift($c, $c['cashier'], ['start_time' => '16:00', 'end_time' => '20:00'])->assertCreated();
    // Moving a shift does not clash with itself.
    actingAs($c['manager'])->putJson(rota($c['a'], "shifts/{$id}"), [
        'employee_id' => $c['cashier']->employee->id, 'date' => '2026-12-14', 'start_time' => '07:00', 'end_time' => '15:00',
    ])->assertOk()->assertJsonPath('data.start_time', '07:00');

    planShift($c, $c['elsewhere'])->assertUnprocessable()->assertJsonValidationErrors('employee_id');
    planShift($c, $c['cashier'], ['end_time' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors('end_time');
});

test('only managers plan, and staff see only their own shifts', function () {
    $c = crew();
    planShift($c, $c['cashier'])->assertCreated();
    $id = planShift($c, $c['barista'], ['start_time' => '17:00', 'end_time' => '21:00'])->assertCreated()->json('data.id');

    actingAs($c['cashier'])->postJson(rota($c['a'], 'shifts'), [])->assertForbidden();
    actingAs($c['cashier'])->deleteJson(rota($c['a'], "shifts/{$id}"))->assertForbidden();
    actingAs($c['cashier'])->getJson(rota($c['a'], 'shifts/staff'))->assertForbidden();

    $own = actingAs($c['cashier'])->getJson(rota($c['a'], 'shifts?from=2026-12-14&to=2026-12-14'))->assertOk();
    expect($own->json('data'))->toHaveCount(1)->and($own->json('data.0.employee'))->toBe($c['cashier']->employee->name);

    // Another branch's manager reaches neither the branch nor its shifts.
    actingAs($c['elsewhere'])->getJson(rota($c['a'], 'shifts'))->assertNotFound();
    actingAs($c['elsewhere'])->deleteJson(rota($c['b'], "shifts/{$id}"))->assertNotFound();

    actingAs($c['manager'])->deleteJson(rota($c['a'], "shifts/{$id}"))->assertNoContent();
    assertDatabaseCount('shifts', 1);
});

test('clocking in late and out after the shift is measured against the plan', function () {
    $c = crew();
    planShift($c, $c['cashier'])->assertCreated();

    // 08:12 in Jakarta, twelve minutes after the shift began.
    Carbon::setTestNow('2026-12-14 01:12:30');
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated()
        ->assertJsonPath('data.clock_in', '08:12')
        ->assertJsonPath('data.late_minutes', 12)
        ->assertJsonPath('data.shift.start_time', '08:00');

    // A second tap, or another device, cannot open a second record.
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertStatus(409);
    actingAs($c['cashier'])->getJson(rota($c['a'], 'attendance/mine'))->assertOk()
        ->assertJsonPath('open.here', true)->assertJsonCount(1, 'shifts');

    // 16:45, forty-five minutes past the end.
    Carbon::setTestNow('2026-12-14 09:45:00');
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-out'))->assertOk()
        ->assertJsonPath('data.clock_out', '16:45')
        ->assertJsonPath('data.overtime_minutes', 45)
        ->assertJsonPath('data.worked_minutes', 512);
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-out'))->assertStatus(409);

    assertDatabaseCount('employee_attendances', 1);
});

test('working without a plan is still recorded, and early arrival is not late', function () {
    $c = crew();

    Carbon::setTestNow('2026-12-14 03:00:00');
    actingAs($c['barista'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated()
        ->assertJsonPath('data.late_minutes', 0)->assertJsonPath('data.shift', null);
    Carbon::setTestNow('2026-12-14 04:00:00');
    actingAs($c['barista'])->postJson(rota($c['a'], 'attendance/clock-out'))->assertOk()
        ->assertJsonPath('data.overtime_minutes', 0)->assertJsonPath('data.worked_minutes', 60);

    planShift($c, $c['cashier'], ['date' => '2026-12-15'])->assertCreated();
    // 07:30 on the 15th, half an hour early.
    Carbon::setTestNow('2026-12-15 00:30:00');
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated()->assertJsonPath('data.late_minutes', 0);
});

test('only people with an employee record at the branch can clock', function () {
    $c = crew();

    actingAs($c['owner'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertForbidden();
    actingAs($c['elsewhere'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertNotFound();
});

test('a manager corrects a forgotten clock-out and the original is kept', function () {
    $c = crew();
    planShift($c, $c['cashier'])->assertCreated();
    Carbon::setTestNow('2026-12-14 01:00:00');
    $id = actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated()->json('data.id');

    // Left without clocking out: nothing else can start until it is closed.
    Carbon::setTestNow('2026-12-15 01:00:00');
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertStatus(409);

    actingAs($c['cashier'])->putJson(rota($c['a'], "attendance/{$id}"), ['clock_in' => '2026-12-14T08:00', 'clock_out' => '2026-12-14T16:00', 'reason' => 'x'])->assertForbidden();
    actingAs($c['manager'])->putJson(rota($c['a'], "attendance/{$id}"), ['clock_in' => '2026-12-14T08:00', 'clock_out' => '2026-12-14T16:00'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    actingAs($c['manager'])->putJson(rota($c['a'], "attendance/{$id}"), ['clock_in' => '2026-12-14T08:00', 'clock_out' => '2026-12-14T07:00', 'reason' => 'Lupa pulang'])
        ->assertUnprocessable()->assertJsonValidationErrors('clock_out');

    actingAs($c['manager'])->putJson(rota($c['a'], "attendance/{$id}"), ['clock_in' => '2026-12-14T08:00', 'clock_out' => '2026-12-14T17:30', 'reason' => 'Lupa pulang'])
        ->assertOk()
        ->assertJsonPath('data.clock_out', '17:30')
        ->assertJsonPath('data.overtime_minutes', 90)
        ->assertJsonPath('data.late_minutes', 0)
        ->assertJsonPath('data.corrected', true)
        ->assertJsonPath('data.correction_reason', 'Lupa pulang');

    $record = EmployeeAttendance::query()->findOrFail($id);
    expect($record->original_clock_in_at->toIso8601String())->toBe('2026-12-14T01:00:00+00:00')
        ->and($record->original_clock_out_at)->toBeNull();
    $this->assertDatabaseHas('activity_logs', ['action' => 'attendance.corrected']);

    // Once closed, the cashier can clock in again.
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated();
});

test('attendance records are listed per range, staff seeing only their own', function () {
    $c = crew();
    Carbon::setTestNow('2026-12-14 01:00:00');
    actingAs($c['cashier'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated();
    actingAs($c['barista'])->postJson(rota($c['a'], 'attendance/clock-in'))->assertCreated();

    actingAs($c['manager'])->getJson(rota($c['a'], 'attendance?from=2026-12-14&to=2026-12-14'))->assertOk()->assertJsonCount(2, 'data');
    actingAs($c['manager'])->getJson(rota($c['a'], 'attendance?from=2026-12-14&to=2026-12-14&employee_id='.$c['barista']->employee->id))->assertOk()->assertJsonCount(1, 'data');
    actingAs($c['cashier'])->getJson(rota($c['a'], 'attendance?from=2026-12-14&to=2026-12-14'))->assertOk()->assertJsonCount(1, 'data');
    actingAs($c['manager'])->getJson(rota($c['a'], 'attendance?from=2026-12-15&to=2026-12-15'))->assertOk()->assertJsonCount(0, 'data');
    actingAs($c['manager'])->getJson(rota($c['a'], 'attendance?from=2026-01-01&to=2026-12-31'))->assertUnprocessable();
});
