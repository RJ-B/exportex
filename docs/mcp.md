# Doplněk AI asistent (MCP)

**Jádro je balíček `simren/mcp`** (privátní repo `SimRen-sro/simren-mcp`). Celá dokumentace:
`vendor/simren/mcp/docs/mcp.md`. Změny jádra (server, OAuth, návrhy, změny, limity, administrace,
návod, texty `mcp.*`, migrace) se dělají **jen v balíčku** – nikdy ve `vendor/` ani kopií do projektu.
Nová verze do projektu: `composer update simren/mcp`, testy, PR.

Zapíná se v `config/sablona.php` → `doplnky.mcp`, pak v administraci **AI asistent → Připojení → Zapnout**.

## V tomto projektu

- `config/mcp.php` – nástroje, oprávnění, `vzdy_navrh`, limity, `licence`, `prostredi`, `middleware`.
- `app/Mcp/Nastroje` – nástroje webu (texty `lang/cs/mcp_web.php`), testy `tests/Feature/Mcp` (`NastrojeWebuTest`, `ObsahWebuTest`).
- Filament: `AdminPanelProvider` přidá administraci `McpServiceProvider::panel($panel)` (= `McpPlugin` z balíčku).

## Nástroje webu

| Nástroj | Oprávnění | Co dělá |
|---|---|---|
| `texty_webu`, `kontrola_seo`, `sekce_webu` | cteni | texty a SEO stránek, kontrola SEO (i obsahu a alt textů), sekce webu |
| `uprav_texty_webu`, `uprav_seo_stranky` | obsah | podtitulek, patička, výchozí popis; titulek a popis stránky |
| `obrazek_pro_sdileni` | fotky | og:image stránky / celého webu z Fotek pro AI – **JPEG 1200 × 630** (výjimka z WebP) |
| `zobraz_sekci` | **kriticke** | zapne / vypne sekci webu (jádro webu ne) |
| `smaz_fotky` | **kriticke** | smaže Fotky pro AI (i hromadně), soubor zůstane |

Z balíčku: `informace_o_webu`, `seznam_fotek`, `fotka_z_adresy` (stažení → WebP), `odkaz_na_nahrani_fotek`, `popis_fotky`.

**Kritické** (oprávnění `kriticke`, balíček ≥ 1.2): vždy jen návrh, schválí ho člověk v administraci
(AI asistent → Návrhy) v dialogu s dopadem (počet, výčet), s oprávněními schvalujícího. Všechno jde vrátit
(Změny od AI → Vrátit). AI nikdy nečte tajemství, nemění hesla, uživatele, role ani superadminy.

## Obsah webu (stránky, novinky… projektu)

Šablona stránky ani blog nemá. Web, který je má, je zapíše do `config/mcp.php` → `obsah` (druh => model
a sloupce, příklad v configu; `App\Mcp\Obsah\DruhObsahu`) a AI dostane nástroje (bez druhu je nevidí –
`ObsahWebu::sNastroji` v `AppServiceProvider`):

| Nástroj | Oprávnění | Co dělá |
|---|---|---|
| `seznam_obsahu`, `detail_obsahu` | cteni | druhy s počty, záznamy (hledání, stav), všechny texty záznamu |
| `uprav_obsah` | obsah | texty (`pole`), SEO titulek a popis, alt fotky; HTML (`html`) se očistí na bezpečné značky |
| `zaloz_obsah` | obsah | nový záznam **vždy nepublikovaný** (slug z názvu, pořadí na konec); druh bez `publikace` nejde |
| `preloz_obsah` | obsah | překlad do jazyka webu – sloupce z `preklady` (`en` => pole => sloupec) |
| `fotka_k_obsahu` | fotky | fotka z Fotek pro AI (WebP) zkopírovaná do `slozka`, alt z popisu fotky |
| `publikuj_obsah` | **kriticke** | zveřejní / skryje záznamy (i hromadně, max. 50) – `publikace` bool nebo datum |
| `smaz_obsah` | **kriticke** | smaže záznamy (i hromadně) vratně: SoftDeletes, jinak kopie řádku ve Změnách od AI; události modelu se nespouští, ať soubory fotek zůstanou (`'mazat' => false` zakáže) |

Druh nesmí obsahovat sloupce, které vypadají jako tajemství (`Tajemstvi`) – nástroj pak skončí chybou.
Projekt s vlastními nástroji obsahu (Buyshop `app/Obchod/Mcp`) je přidává do `nastroje` normálně.

## Testy

`php artisan test tests/Feature/Mcp vendor/simren/mcp/tests` (testy balíčku běží proti projektu,
testsuite `Mcp` v `phpunit.xml`).

## Servery a lokálně

Balíček je privátní: portál před nasazením pošle serveru hodinový token jen pro čtení
(`portal-sprava composer-pristup`). Lokálně jednou `composer config --global github-oauth.github.com "$(gh auth token)"`.
