<?php

namespace App\Providers;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->scopeRouteBindings();
        $this->auditAuthentication();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Branch isolation: a record outside the caller's scope does not exist
     * for them, whichever endpoint asks for it.
     */
    private function scopeRouteBindings(): void
    {
        $scoped = [
            'branch' => Branch::class,
            'employee' => Employee::class,
            'user' => User::class,
            'category' => Category::class,
            'product' => Product::class,
            'variant' => ProductVariant::class,
            'modifierGroup' => ModifierGroup::class,
        ];

        foreach ($scoped as $parameter => $model) {
            Route::bind($parameter, function (string $value) use ($model) {
                $actor = request()->user();
                abort_unless($actor instanceof User, 401);
                abort_unless(ctype_digit($value), 404);

                return $model::query()->visibleTo($actor)->findOrFail((int) $value);
            });
        }
    }

    private function auditAuthentication(): void
    {
        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                Audit::record('auth.login', $event->user, actor: $event->user);
            }
        });

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                Audit::record('auth.logout', $event->user, actor: $event->user);
            }
        });
    }
}
