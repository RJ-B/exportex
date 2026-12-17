<?php

/*
 * Mobilní aplikace projektu (doplněk Mobilní aplikace – config/sablona.php → doplnky.mobil; repo
 * aplikace <název>-app ze šablony simren-mobil-starter) nad API /api/v1 – docs/mobilni-api.md.
 */
return [
    // Nejstarší build aplikace (X-App-Build, 1.0.4 (1) = 1000401), který API podporuje.
    // Starší dostane 426 s výzvou k aktualizaci (ApiVerzeAplikace). Zvýšit jen se změnou API,
    // kterou starší aplikace neumí – a až když je nová aplikace v obou obchodech.
    'min_build' => (int) env('APLIKACE_MIN_BUILD', 0),

    // Verze aplikace podle platformy (GET /verze-aplikace): pod minimální povinná aktualizace,
    // pod nejnovější doporučená. Odkazy do obchodů.
    'platformy' => [
        'android' => ['minimalni' => '1.0.0', 'nejnovejsi' => '1.0.0', 'odkaz' => env('APLIKACE_ODKAZ_ANDROID')],
        'ios' => ['minimalni' => '1.0.0', 'nejnovejsi' => '1.0.0', 'odkaz' => env('APLIKACE_ODKAZ_IOS')],
    ],

    // Odkazy v Nastavení aplikace (GET /informace). Ochrana osobních údajů je stránka webu;
    // podmínky jen když je projekt má (null = aplikace odkaz neukáže).
    'podminky_url' => env('APLIKACE_PODMINKY_URL'),
    'podpora_email' => env('APLIKACE_PODPORA_EMAIL'),

    // Odkazy do aplikace (iOS Universal Links, Android App Links) – soubory /.well-known/ skládá
    // App\Support\OdkazyAplikace (bez nastavení platný JSON, nic neslibuje). Hodnoty APLIKACE_*
    // zapisuje portál (krok Odkazy do aplikace), ručně do .env nepatří.
    // - schema: vlastní schéma aplikace (bundle ID)
    // - android_otisky: SHA-256 podpisových klíčů čárkou (upload klíč + podpis Google Play)
    'odkazy' => [
        'package' => env('APLIKACE_PACKAGE') ?: env('APLIKACE_SCHEMA'),
        'apple_team' => env('APLIKACE_APPLE_TEAM'),
        'apple_bundle' => env('APLIKACE_APPLE_BUNDLE') ?: env('APLIKACE_SCHEMA') ?: env('APLIKACE_PACKAGE'),
        'schema' => env('APLIKACE_SCHEMA') ?: env('APLIKACE_PACKAGE'),
        'android_otisky' => env('APLIKACE_ANDROID_SHA256'),
        'ios_app_id' => env('APLIKACE_IOS_APP_ID'),
        // Cesty, které otevírá aplikace (ostatní zůstávají na webu). Projekt přidá své.
        'cesty' => ['/obnova-hesla/*'],
    ],
];
