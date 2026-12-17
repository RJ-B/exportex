<?php

namespace App\Aplikace;

use App\Http\Controllers\OdkazyAplikaceController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Doplněk Mobilní aplikace (docs/mobilni-api.md). Se zapnutým `sablona.doplnky.mobil` načte
 * API /api/v1 pro mobilní aplikaci (repo <název>-app ze šablony simren-mobil-starter), odkazy
 * do aplikace (/.well-known/) a jejich migrace. Vypnutý doplněk = žádná z těch tras ani tabulek.
 */
class MobilServiceProvider extends ServiceProvider
{
    public static function zapnuto(): bool
    {
        return (bool) config('sablona.doplnky.mobil');
    }

    public function boot(): void
    {
        if (! self::zapnuto()) {
            return;
        }

        $this->loadMigrationsFrom(database_path('migrations/mobil'));

        // Přihlášení z aplikace: 5/min na e-mail a IP, 30/min z IP; zapomenuté heslo 5/min z IP.
        RateLimiter::for('api-prihlaseni', fn (Request $request) => [
            Limit::perMinute(5)->by('api-prihlaseni:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by('api-prihlaseni-ip:'.$request->ip()),
        ]);
        RateLimiter::for('api-heslo', fn (Request $request) => Limit::perMinute(5)->by('api-heslo:'.$request->ip()));

        if ($this->app->routesAreCached()) {
            return;
        }

        // API bez session a cookies (skupina api: verze aplikace, jazyk, bezpečnostní hlavičky – bootstrap/app.php).
        Route::middleware('api')->prefix('api/v1')->group(base_path('routes/api.php'));
        // Odkazy do aplikace: soubory musí jít přímo, bez session a přesměrování, i v údržbě.
        Route::get('/.well-known/assetlinks.json', [OdkazyAplikaceController::class, 'assetlinks'])->name('aplikace.assetlinks');
        Route::get('/.well-known/apple-app-site-association', [OdkazyAplikaceController::class, 'appleAppSiteAssociation'])->name('aplikace.aasa');
        // Odkaz na nové heslo z e-mailu (POST /api/v1/zapomenute-heslo): s aplikací ho otevře ona
        // (Universal Links / App Links), bez ní vede na obnovu hesla na webu.
        Route::get('/obnova-hesla/{token}', [OdkazyAplikaceController::class, 'obnovaHesla'])->middleware('throttle:20,1')->name('obnova-hesla');
    }
}
