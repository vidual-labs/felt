<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->trustProxies();

        RateLimiter::for('api', static fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }

    /**
     * Trust the X-Forwarded-* headers of the proxies in FELT_TRUSTED_PROXIES, so that behind a TLS
     * terminating proxy the scheme, host and client address are those the visitor used.
     */
    private function trustProxies(): void
    {
        $setting = config('felt.trusted_proxies');
        $proxies = is_string($setting) ? trim($setting) : '';

        if ($proxies === '') {
            return;
        }

        TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map(trim(...), explode(',', $proxies)))));
    }
}
