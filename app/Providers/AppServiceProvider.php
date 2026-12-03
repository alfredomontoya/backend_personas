<?php

namespace App\Providers;

use App\Models\Persona;
use App\Observers\PersonaObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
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
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        Persona::observe(PersonaObserver::class);

        // Evita N+1 silenciosos durante el desarrollo.
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
