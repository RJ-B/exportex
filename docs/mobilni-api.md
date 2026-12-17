# Doplněk Mobilní aplikace – API /api/v1

Volitelný doplněk šablony pro projekt, ke kterému patří mobilní aplikace (iOS a Android). Zapíná ho
CRM v okně Realizace (krok „Mobilní aplikace“ → `config/sablona.php` → `doplnky.mobil` na `true`)
a k projektu založí i repo aplikace `<název>-app` ze šablony `simren-mobil-starter` (`.simren/sablona.yml`
→ `druhe_repo` s `doplnek: mobil`). Portál obě repa ukazuje jako jeden projekt.

Bez doplňku žádné trasy `/api/v1`, `/.well-known/…` ani `/obnova-hesla/…` neexistují, tabulky
`personal_access_tokens` a `zarizeni_aplikace` nevzniknou a v `/zdravi` je `odkazy_aplikace: null`.
Všechno načítá `App\Aplikace\MobilServiceProvider` (trasy `routes/api.php`, migrace
`database/migrations/mobil`, limity `api-prihlaseni` a `api-heslo`).

## Kontrakt

Stejný jako šablona `simren-api-starter` (na ten je napsaná aplikace `simren-mobil-starter`) – jen bez
registrace, passkeyů, profilové fotky a kategorií notifikací, které si projekt přidá, když je potřebuje.

| Trasa | Co dělá |
|---|---|
| `GET /verze-aplikace?platforma=&verze=` | povinná / doporučená aktualizace (`config/aplikace.php` → `platformy`) |
| `GET /informace`, `GET /oznameni` | odkazy do Nastavení aplikace; oznámení (zatím prázdný seznam) |
| `POST /prihlaseni` | e-mail, heslo, zařízení → `{token, uzivatel}` |
| `POST /prihlaseni/socialni` | Google / Apple ID token (ověřený e-mail existujícího účtu) |
| `POST /prihlaseni/druhy-krok` | kód z Authenticatoru nebo obnovovací kód k výzvě `{druhy_krok: true, vyzva}` |
| `POST /zapomenute-heslo`, `POST /obnova-hesla` | odkaz na nové heslo e-mailem; nové heslo z aplikace (odhlásí všechna zařízení) |
| `GET /ja`, `DELETE /ja` | účet `{uzivatel: {id, jmeno, prijmeni, email, ma_heslo, fotka, tester}}`; smazání s heslem / slovem SMAZAT (správce ne – 403) |
| `POST /odhlaseni`, `POST/DELETE /zarizeni` | odhlášení, token FCM pro push |
| `POST /chyby-aplikace` | souhrn pádů aplikace do `error_logs` (portál je čte jako chyby webu) |

Projekt přidává vlastní trasy do skupiny `auth:sanctum` v `routes/api.php`.

**Druhý krok**: účet s Authenticatorem dostane po heslu (i po Googlu / Applu) místo tokenu výzvu;
účet jen s passkeyem se v aplikaci nepřihlásí (druhý krok se nesmí obejít – CLAUDE.md).

**Nový účet** API nezakládá – účty zakládá správce v administraci (nebo si projekt přidá registraci
podle `simren-api-starter`).

## Zapomenuté heslo

E-mail (`App\Aplikace\ObnovaHeslaAplikace`, účel `ucty`) nese odkaz `/obnova-hesla/{token}?email=…`.
Telefon s aplikací ho otevře v ní (Universal Links / App Links – cesta je v `aplikace.odkazy.cesty`)
a aplikace pošle nové heslo na `POST /obnova-hesla`. Bez aplikace odkaz přesměruje na obnovu hesla
na webu (stránka administrace, stejný token).

## Odkazy do aplikace

Soubory `/.well-known/apple-app-site-association` a `/.well-known/assetlinks.json` skládá
`App\Support\OdkazyAplikace` z `config/aplikace.php` → `odkazy`; hodnoty `APLIKACE_*` zapisuje portál
(krok Odkazy do aplikace), ručně do `.env` nepatří. Jdou i v údržbě. Blok `odkazy_aplikace` v `/zdravi`
říká portálu, jestli je doplněk zapnutý a co je nastavené. Client ID pro Google / Apple
(`GOOGLE_CLIENT_IDS`, `APPLE_CLIENT_IDS`) zapisuje taky portál.

## Verze aplikace

Každý požadavek nese `X-App-Build` (1.0.4 (1) = 1000401); starší než `aplikace.min_build`
(`APLIKACE_MIN_BUILD`) dostane 426 dřív, než se ověří token (`ApiVerzeAplikace`).

## Ochrana osobních údajů

S doplňkem web zpracovává i údaje z aplikace (přihlášení z telefonu, token pro push, souhrny pádů).
Projekt s aplikací doplní tuhle část do Ochrany osobních údajů.

Testy: `tests/Feature/Aplikace` (zapnutý i vypnutý doplněk).
