<?php

use App\Http\Controllers\Api\ChybyAplikaceController;
use App\Http\Controllers\Api\HesloController;
use App\Http\Controllers\Api\PrihlaseniController;
use App\Http\Controllers\Api\UcetController;
use App\Http\Controllers\Api\VerejneController;
use App\Http\Controllers\Api\ZarizeniController;
use Illuminate\Support\Facades\Route;

/*
 * API mobilní aplikace – /api/v1 (doplněk Mobilní aplikace, MobilServiceProvider), docs/mobilni-api.md.
 * Kontrakt jako simren-api-starter (aplikace ze šablony simren-mobil-starter). Odpovědi JSON, chyby
 * jako Laravel {message, errors}. Projekt přidá vlastní trasy do skupiny `auth:sanctum`.
 */

Route::get('/verze-aplikace', [VerejneController::class, 'verzeAplikace'])->name('api.verze-aplikace');
Route::get('/informace', [VerejneController::class, 'informace'])->name('api.informace');
Route::get('/oznameni', [VerejneController::class, 'oznameni'])->name('api.oznameni');
Route::post('/chyby-aplikace', ChybyAplikaceController::class)->middleware('throttle:30,1')->name('api.chyby-aplikace');

Route::post('/prihlaseni', [PrihlaseniController::class, 'prihlaseni'])->middleware('throttle:api-prihlaseni')->name('api.prihlaseni');
Route::post('/prihlaseni/socialni', [PrihlaseniController::class, 'socialni'])->middleware('throttle:api-prihlaseni')->name('api.prihlaseni.socialni');
Route::post('/prihlaseni/druhy-krok', [PrihlaseniController::class, 'druhyKrok'])->middleware('throttle:api-prihlaseni')->name('api.prihlaseni.druhy-krok');
Route::post('/zapomenute-heslo', [HesloController::class, 'zapomenute'])->middleware('throttle:api-heslo')->name('api.zapomenute-heslo');
Route::post('/obnova-hesla', [HesloController::class, 'obnova'])->middleware('throttle:api-heslo')->name('api.obnova-hesla');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/ja', [UcetController::class, 'ja'])->name('api.ja');
    Route::delete('/ja', [UcetController::class, 'smazat'])->name('api.ja.smazat');
    Route::post('/odhlaseni', [PrihlaseniController::class, 'odhlaseni'])->name('api.odhlaseni');
    Route::post('/zarizeni', [ZarizeniController::class, 'ulozit'])->name('api.zarizeni');
    Route::delete('/zarizeni', [ZarizeniController::class, 'odebrat'])->name('api.zarizeni.odebrat');
});
