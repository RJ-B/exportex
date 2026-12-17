<?php

// Vyhledávače (App\Support\Vyhledavace\*). Hodnoty zapisuje portál do .env při
// předání do produkce (shim `<projekt> env`) – ručně do .env nepatří.
return [
    // Ověření vlastnictví webu meta značkou – jen obsah atributu content.
    // Google Search Console (portál přes Site Verification API, metoda META).
    'google' => env('GOOGLE_SITE_VERIFICATION'),
    // Seznam Webmaster (API na ověření nemá – kód vloží člověk v portálu, záložka Vyhledávače).
    'seznam' => env('SEZNAM_WMT'),

    // Měřicí ID Google Analytics 4 (G-…) z účtu Sim&Ren – portál ho najde a zapíše sám.
    // Platí, jen když v Obsahu webu není vlastní GA4 ID; spustí se až po souhlasu s cookies.
    'ga4' => env('GA4_MEASUREMENT_ID'),

    // IndexNow (Bing, Seznam, Yandex…): klíč, soubor /<klíč>.txt ho vrací.
    'indexnow' => [
        'klic' => env('INDEXNOW_KEY'),
        'adresa' => env('INDEXNOW_URL', 'https://api.indexnow.org/indexnow'),
    ],
];
