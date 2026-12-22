<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureGates();
        $this->configureHttpsUrls();
    }

    public function configureHttpsUrls(): void
    {
        $appUrl = (string) config('app.url');

        if (str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
            URL::forceRootUrl($appUrl);
        }
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });
    }

    private function configureGates(): void
    {
        Gate::define('manage-users', fn (User $user): bool => $user->isActive() && $user->isAdmin());
        Gate::define('manage-invites', fn (User $user): bool => $user->isActive() && $user->isAdmin());
        Gate::define('manage-settings', fn (User $user): bool => $user->isActive() && $user->isAdmin());
        Gate::define('moderate', fn (User $user): bool => $user->isActive() && $user->isAdmin());
        Gate::define('view-all-content', fn (User $user): bool => $user->isActive() && $user->isAdmin());

        Gate::define('upload-photos', fn (User $user): bool => $user->isActive() && $user->role->canUpload());
        Gate::define('edit-photos', fn (User $user): bool => $user->isActive() && $user->role->canUpload());
        Gate::define('delete-photos', fn (User $user): bool => $user->isActive() && $user->role->canUpload());
        Gate::define('create-albums', fn (User $user): bool => $user->isActive() && $user->role->canUpload());
        Gate::define('share', fn (User $user): bool => $user->isActive() && $user->role->canUpload());

        Gate::define('download-originals', function (User $user): bool {
            if (! $user->isActive()) {
                return false;
            }

            if ($user->isViewer()) {
                return (bool) config('anusavary.viewers_can_download_originals');
            }

            return true;
        });
    }
}
