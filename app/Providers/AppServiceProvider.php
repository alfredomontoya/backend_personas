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
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('telegram', function (Request $request): array {
            $telegramId = (string) $request->header((string) config('telegram.user_id_header', 'X-Telegram-User-Id'));
            $tokenId = $request->user()?->currentAccessToken()?->getKey();
            $key = $telegramId.'|'.$tokenId;

            return [
                Limit::perMinute(60)->by($key),
                Limit::perHour(300)->by($key),
            ];
        });

        RateLimiter::for('admin', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('normal', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('import', fn (Request $request): Limit => Limit::perMinute(5)
            ->by((string) ($request->user()?->getKey() ?? $request->ip())));

        Persona::observe(PersonaObserver::class);

        // Evita N+1 silenciosos durante el desarrollo.
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
