<?php

/*
 * Měření výkonu pro portál Sim&Ren (App\Support\Vykon, šablona 1.2.0): doba odpovědi
 * po trasách (p50/p95 z histogramu), počet dotazů na požadavek, opakované dotazy
 * (N+1) a pomalé dotazy s místem v kódu. Portál z toho kreslí záložku Výkon
 * a hlásí jen trvalé zhoršení. Měří se jen webové požadavky, nic osobního
 * (bez parametrů dotazů, bez adres s query stringem).
 */
return [
    'mereni' => (bool) env('VYKON_MERENI', true),

    // Dotaz delší než tohle se zapíše s místem v kódu.
    'pomaly_dotaz_ms' => (int) env('VYKON_POMALY_DOTAZ_MS', 500),

    // Stejný dotaz (jiné hodnoty) tolikrát v jednom požadavku = N+1.
    'opakovany_dotaz' => (int) env('VYKON_OPAKOVANY_DOTAZ', 10),

    // Jak dlouho držet denní souhrny tras a záznamy dotazů (logs:prune).
    'drzet_dni' => 90,

    // Trasy, které se neměří (kontroly portálu a dohledu).
    'vynechat' => ['zdravi', 'up', 'livewire/livewire.js', 'livewire/livewire.min.js.map'],
];
