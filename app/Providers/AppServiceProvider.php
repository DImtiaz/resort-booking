<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
    }

    /**
     * Owner-only areas. Use in routes (->can('view-money')), code (Gate::allows) and Blade (@can).
     * Model permissions (bookings, payments, rooms, users) live in app/Policies.
     */
    protected function configureGates(): void
    {
        foreach (['view-money', 'manage-users', 'manage-rooms', 'manage-settings', 'view-activity-log', 'manage-backups'] as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->isOwner());
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // No ->uncompromised(): it calls an online API and the hotel is often offline.
        Password::defaults(fn (): Password => Password::min(8));
    }
}
