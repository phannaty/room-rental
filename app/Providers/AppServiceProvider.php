<?php

namespace App\Providers;

use App\Support\CurrentAccount;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentAccount::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Buildings and rooms: owners and managers.
        Gate::define('manage-property', fn ($user) => (bool) app(CurrentAccount::class)->membership()?->canManageProperty());

        // Staff, business settings and the activity log: owners only.
        Gate::define('manage-account', fn ($user) => (bool) app(CurrentAccount::class)->membership()?->isOwner());

        // The people who run Serei Rooms. Inside a business they work through ResolveAccount.
        Gate::define('admin', fn ($user) => $user->is_admin);

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));
        RateLimiter::for('forgot', fn (Request $request) => Limit::perHour(20)->by('forgot|'.$request->ip()));
        RateLimiter::for('forgot-code', fn (Request $request) => Limit::perHour(60)->by('forgot-code|'.$request->ip()));
        RateLimiter::for('staff', fn (Request $request) => Limit::perHour(30)->by($request->user()->id));
    }
}
