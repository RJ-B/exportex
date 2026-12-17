<?php

use App\Mcp\Nastroje\KontrolaSeo;
use App\Mcp\Nastroje\ObrazekProSdileni;
use App\Mcp\Nastroje\SekceWebu;
use App\Mcp\Nastroje\SmazFotky;
use App\Mcp\Nastroje\TextyWebu;
use App\Mcp\Nastroje\UpravSeoStranky;
use App\Mcp\Nastroje\UpravTextyWebu;
use App\Mcp\Nastroje\ZobrazSekci;
use Simren\Mcp\Nastroje\FotkaZAdresy;
use Simren\Mcp\Nastroje\InformaceOWebu;
use Simren\Mcp\Nastroje\OdkazNaNahraniFotek;
use Simren\Mcp\Nastroje\PopisFotky;
use Simren\Mcp\Nastroje\SeznamFotek;
use Simren\Mcp\Nastroje\UkazFotky;
use Simren\Mcp\Nastroje\ZahajDavku;

/*
 * Doplněk AI asistent (MCP) – docs/mcp.md. Zapíná se v config/sablona.php
 * (doplnky.mcp). Tady je, co AI smí a kolik toho smí.
 */
return [
    /*
     * Nástroje, které aplikace AI nabízí (třídy nad Simren\Mcp\Nastroj). Projekt
     * přidává své (zboží, nabídky…) na konec. Nástroj, který tu není, neexistuje.
     * Nástroje obsahu (seznam_obsahu, uprav_obsah, publikuj_obsah…) se přidají
     * samy, když web má nějaký druh obsahu (níž → obsah; App\Mcp\Obsah\ObsahWebu).
     * Kritické (oprávnění `kriticke`) jdou vždy jen návrhem schváleným v administraci.
     */
    'nastroje' => [
        InformaceOWebu::class,
        TextyWebu::class,
        UpravTextyWebu::class,
        KontrolaSeo::class,
        UpravSeoStranky::class,
        SekceWebu::class,
        SeznamFotek::class,
        FotkaZAdresy::class,
        OdkazNaNahraniFotek::class,
        PopisFotky::class,
        UkazFotky::class,
        // Dávka: AI pojmenuje větší práci a správce schválí všechny její návrhy najednou.
        ZahajDavku::class,
        ObrazekProSdileni::class,
        // Kritické – jen návrhem, schválí člověk v administraci (dialog s dopadem).
        ZobrazSekci::class,
        SmazFotky::class,
    ],

    /*
     * Obsah webu, se kterým AI pracuje (docs/mcp.md → Obsah webu): druh => model
     * a jeho sloupce. Šablona nemá žádný (stránky ani blog v ní nejsou) – projekt
     * sem zapíše své modely a dostane nástroje seznam_obsahu, detail_obsahu,
     * uprav_obsah, zaloz_obsah (vždy nepublikované), preloz_obsah, fotka_k_obsahu
     * a kritické publikuj_obsah a smaz_obsah (vratně). Příklad:
     *
     * 'novinky' => [
     *     'model' => App\Models\Clanek::class,
     *     'nazev' => 'web.obsah.novinky',                // klíč překladu (nebo text)
     *     'titulek' => 'nadpis',                         // sloupec s názvem
     *     'pole' => ['nadpis' => 160, 'perex' => 500, 'obsah' => 20000], // co AI čte a mění: sloupec => max. délka
     *     'html' => ['obsah'],                           // pole s HTML (očistí se na bezpečné značky)
     *     'slug' => 'slug',                              // vyplní se z titulku při založení
     *     'seo' => ['titulek' => 'meta_titulek', 'popis' => 'meta_popis'],
     *     'fotka' => 'foto', 'alt' => 'foto_alt',        // cesta k fotce (WebP) a její popis
     *     'slozka' => 'clanky',                          // kam se fotky kopírují (disk public)
     *     'publikace' => ['sloupec' => 'publikovano_at', 'typ' => 'datum'], // nebo ['sloupec' => 'aktivni'] (bool)
     *     'route' => ['clanky.detail', 'slug'],          // adresa na webu: routa a sloupec parametru
     *     'poradi' => 'poradi',                          // nový záznam na konec (pořadí jen přetažením)
     *     'preklady' => ['en' => ['nadpis' => 'nadpis_en', 'perex' => 'perex_en']],
     *     'hodnoty' => ['autor' => 'Redakce'],           // výchozí hodnoty nového záznamu
     *     'mazat' => true,                               // smí AI navrhnout smazání
     * ],
     *
     * Bez 'publikace' AI nové záznamy nezakládá (byly by hned na webu).
     */
    'obsah' => [],

    /*
     * Oprávnění klíče (zaškrtávají se u klíče v administraci). Nástroj patří
     * k jednomu z nich. Projekt přidává svá (např. 'zbozi' => 'mcp.opravneni.zbozi').
     * Hodnota je klíč překladu s popisem pro člověka.
     */
    'opravneni' => [
        'cteni' => 'mcp.opravneni.cteni',
        'obsah' => 'mcp.opravneni.obsah',
        'fotky' => 'mcp.opravneni.fotky',
    ],

    /*
     * Oprávnění, jejichž zápisy jdou VŽDY přes návrh ke schválení, i když klíč
     * Jen návrhy nemá (třeba ceny – Buyshop má ['ceny']). Šablona: žádná.
     */
    'vzdy_navrh' => [],

    /*
     * Limity na jeden klíč (Shop5 má stejné výchozí hodnoty). Překročení = AI
     * dostane srozumitelnou chybu, nic se nezapíše.
     */
    'limity' => [
        'volani_za_minutu' => 60,
        'volani_za_den' => 2000,
        'zapisy_za_hodinu' => 40,
        'polozky_za_hodinu' => 25,
    ],

    /* Jak dlouho smí platit přístup udělený na stránce souhlasu (hodiny). */
    'platnosti' => [1, 24, 24 * 7, 24 * 30],

    /* Access token OAuth (minuty); obnovuje se refresh tokenem do konce platnosti. */
    'access_minut' => 60,

    /* Fotka z adresy: největší velikost a jak dlouho se čeká. */
    'fotky' => [
        'max_mb' => 10,
        'timeout' => 15,
        'adresar' => 'mcp/fotky',
    ],

    /*
     * Zaplacený doplněk (Fakturace v2 řídí předplatné, aplikace jen vynucuje).
     * Třída s metodou zaplaceno(): bool. null = bez kontroly (web na zakázku
     * s AI v ceně). SaaS sem dá svou kontrolu tarifu.
     */
    'licence' => null,

    /*
     * Prostředí (Simren\Mcp\Prostredi): kdo je správce, kde je nastavení a fotky,
     * ve kterém panelu je administrace. SaaS šablona tu má svou třídu po firmách.
     */
    'prostredi' => null,

    /* Middleware rout /mcp a OAuth (SaaS: určení firmy z adresy). */
    'middleware' => [],
];
