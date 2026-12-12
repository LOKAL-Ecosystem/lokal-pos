<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

/**
 * Every API route, tried by people who must not get through. A route that
 * answers one of them with a success is missing a check, however it is wired.
 */

/** Routes that are open on purpose or belong to the login framework. */
const SWEEP_SKIP = '#^api/v1/(auth/|webhooks/)#';

/** What anyone signed in may reach, whatever their role: their own profile and inbox, and reference data. */
const SWEEP_OPEN_TO_ANY_USER = [
    'GET api/v1/me', 'PATCH api/v1/me', 'PUT api/v1/me/password',
    'GET api/v1/notifications', 'POST api/v1/notifications/{notification}/read', 'POST api/v1/notifications/read-all',
    'GET api/v1/units', 'GET api/v1/membership-levels', 'GET api/v1/expense-categories', 'GET api/v1/branches',
    // Meant for everyone who works at the branch: its details, and the menu the till loads (no costs in it).
    'GET api/v1/branches/{branch}', 'GET api/v1/branches/{branch}/catalog', 'GET api/v1/settings',
];

/** Roles are shared by the whole installation, so a second business is not a supported setup for them. */
const SWEEP_PER_INSTALLATION = ['PUT api/v1/roles/{role}/permissions'];

/**
 * The URL of a route filled with real rows, so a request gets as far as the
 * check being tested instead of failing on a missing record.
 */
function sweepUrl(LaravelRoute $route, ?Branch $branch = null): string
{
    $models = [];

    foreach ($route->signatureParameters() as $parameter) {
        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Model::class)) {
            $models[$parameter->getName()] = $type->getName();
        }
    }

    $uri = (string) preg_replace_callback('/\{(\w+)\??\}/', function (array $match) use ($models, $branch): string {
        $name = $match[1];

        if ($name === 'branch' && $branch !== null) {
            return (string) $branch->id;
        }

        if (isset($models[$name])) {
            $row = $models[$name]::query()->withoutGlobalScopes()->orderBy('id')->first();

            return (string) ($row?->getKey() ?? 999999);
        }

        return match ($name) {
            'type' => 'sales-summary',
            'provider' => 'x',
            'notification' => '00000000-0000-0000-0000-000000000000',
            default => '1',
        };
    }, $route->uri());

    return '/'.$uri;
}

/** @return list<LaravelRoute> */
function sweepRoutes(): array
{
    return array_values(array_filter(
        iterator_to_array(Route::getRoutes()),
        fn (LaravelRoute $route): bool => str_starts_with($route->uri(), 'api/v1/') && preg_match(SWEEP_SKIP, $route->uri()) !== 1,
    ));
}

function sweepKey(LaravelRoute $route): string
{
    return ($route->methods()[0] === 'GET' ? 'GET' : $route->methods()[0]).' '.$route->uri();
}

function sweepCall(string $method, string $url): int
{
    return test()->json($method, $url, in_array($method, ['POST', 'PUT', 'PATCH'], true) ? [] : [])->getStatusCode();
}

test('every API route turns away guests, people outside the business and people with no permissions', function () {
    seedDemo();

    $menteng = Branch::query()->where('code', 'JKT01')->firstOrFail();
    $dago = Branch::query()->where('code', 'BDG01')->firstOrFail();
    $organization = $menteng->organization;

    // A second business, with every permission, that must see nothing of the first.
    $other = Organization::factory()->create();
    $outsider = staff(RoleName::Owner, $other);
    Branch::factory()->for($other)->create(['code' => 'X1', 'name' => 'Warung Sebelah']);

    // Someone in the business with a role that grants nothing.
    $role = Role::query()->create(['name' => 'sweep-none', 'guard_name' => 'web']);
    $bare = User::factory()->for($organization)->create();
    $bare->assignRole($role);
    $employee = Employee::factory()->make(['organization_id' => $organization->id, 'name' => $bare->name]);
    $employee->user_id = $bare->id;
    $employee->save();
    $employee->branches()->sync([$menteng->id]);

    // A manager who has been switched off, and a manager of another branch.
    $inactive = staff(RoleName::Manager, $organization, $menteng);
    $inactive->forceFill(['is_active' => false])->save();
    $elsewhere = staff(RoleName::Manager, $organization, $dago);

    $leaks = ['lokalpos.test', 'Lokal Coffee', 'Cabang Menteng', 'Cabang Kemang', 'Cabang Dago', 'Biji kopi house', 'Es Kopi Susu', 'PT Kopi Nusantara', 'Sari Wulandari'];
    $offenders = [];

    foreach (sweepRoutes() as $route) {
        $url = sweepUrl($route, $menteng);
        $method = $route->methods()[0];
        $key = sweepKey($route);
        $hasModel = preg_match('/\{(?!type)(?!provider)\w+/', $route->uri()) === 1;

        // Guests.
        Auth::forgetGuards();
        $status = sweepCall($method, $url);
        $status === 401 || $offenders[] = "guest {$key} -> {$status}";

        // A switched-off account.
        actingAs($inactive);
        $status = sweepCall($method, $url);
        in_array($status, [401, 403], true) || $offenders[] = "inactive {$key} -> {$status}";

        // The other business: nothing of ours, and no way in to our records.
        actingAs($outsider);
        $response = test()->json($method, $url, []);
        $body = $response->getContent();

        foreach ($leaks as $leak) {
            if (str_contains((string) $body, $leak)) {
                $offenders[] = "outsider {$key} shows \"{$leak}\"";
            }
        }

        if ($hasModel && ! in_array($key, SWEEP_PER_INSTALLATION, true) && ! in_array($response->getStatusCode(), [403, 404], true)) {
            $offenders[] = "outsider {$key} -> {$response->getStatusCode()}";
        }

        // A colleague who may do nothing.
        if (! in_array($key, SWEEP_OPEN_TO_ANY_USER, true)) {
            actingAs($bare);
            $status = sweepCall($method, $url);
            in_array($status, [403, 404], true) || $offenders[] = "no-permission {$key} -> {$status}";
        }

        // A manager of another branch cannot reach this branch's routes.
        if (str_contains($route->uri(), '{branch}')) {
            actingAs($elsewhere);
            $status = sweepCall($method, $url);
            $status === 404 || $offenders[] = "other-branch {$key} -> {$status}";
        }
    }

    expect($offenders)->toBe([]);
});
