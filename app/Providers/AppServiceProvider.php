<?php

namespace App\Providers;

use App\Models\User;
use App\Support\AdminCapability;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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

        Gate::define('manage-personal-settings', fn (User $user): bool => ! $user->isSuspended() && ($user->hasVerifiedEmail() || app()->isLocal()));
        Gate::define('access-fitness', fn (User $user): bool => $user->hasCompletedOnboarding() && $user->can('manage-personal-settings'));
        Gate::define('access-journal', fn (User $user): bool => $user->hasCompletedOnboarding() && $user->can('manage-personal-settings'));

        Gate::define('access-admin', fn (User $user): Response => ! $user->isSuspended() && $user->hasVerifiedEmail() && $user->adminCapabilities() !== []
            ? Response::allow()
            : Response::deny(__('You do not have access to the administration workspace.')));
        Gate::define('manage-users', fn (User $user): bool => ! $user->isSuspended() && $user->hasVerifiedEmail() && $user->hasAdminCapability(AdminCapability::ManageUsers));
        Gate::define('manage-shared-catalogs', fn (User $user): bool => ! $user->isSuspended() && $user->hasVerifiedEmail() && $user->hasAdminCapability(AdminCapability::ManageSharedCatalogs));

        RateLimiter::for('account-data-export', fn (Request $request): Limit => Limit::perMinute(2)
            ->by((string) $request->user()?->getAuthIdentifier())
            ->response(fn (Request $request, array $headers) => redirect()->route('account-data.edit', status: 303)
                ->withHeaders($headers)->withErrors(['export' => __('You have requested several exports. Wait a minute before trying again.')])));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Paginator::defaultView('pagination.navigation');
        Paginator::defaultSimpleView('pagination.navigation');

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
}
