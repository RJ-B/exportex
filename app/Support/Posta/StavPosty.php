<?php

namespace App\Support\Posta;

use App\Models\MailLog;

/**
 * Stav pošty aplikace pro portál (simren:zdravi --json → `posta`) a Přehled.
 * Portál otevře incident „Neodchází pošta“, když ok = false:
 *  - aplikace není propojená s Poštou (e-maily neodcházejí) – na produkci s MAIL_MAILER
 *    `log`/`array` to hláška řekne výslovně: pojistka (PojistkaProdukce) přepnula na
 *    Poštu a e-maily bez propojení končí chybou; oprava = propojit a MAIL_MAILER=posta,
 *  - Pošta je nedostupná déle než posta.nedostupna_minut (zprávy čekají ve frontě),
 *  - nedoručených zpráv za 24 hodin je aspoň posta.prah_nedorucenych.
 * `zdroj = posta` říká portálu, že nejde o heslo schránky (starší šablona).
 */
class StavPosty
{
    /** @return array{nastavena: bool, ok: ?bool, zprava: ?string, kdy: string, domena: null, zdroj: string, mailer: string, fronta: int, nedorucene_24h: int} */
    public static function proZdravi(): array
    {
        $fronta = Odchozi::query()->count();
        $nejstarsi = Odchozi::query()->min('created_at');
        $nedorucene = MailLog::query()->failed()->whereNotNull('posta_id')->where('failed_at', '>=', now()->subDay())->count();
        $prah = max(1, (int) config('posta.prah_nedorucenych', 5));
        $nedostupna = $nejstarsi && now()->diffInMinutes(now()->parse($nejstarsi), true) >= (int) config('posta.nedostupna_minut', 30);

        $mailer = self::mailer();

        [$ok, $zprava] = match (true) {
            ! Propojeni::propojeno() && PojistkaProdukce::zasahuje() => [false, __('posta.pojistka.zdravi', ['mailer' => PojistkaProdukce::zEnv()])],
            ! Propojeni::propojeno() => [false, __('posta.stav_posty.aplikace_neni_propojena_s_postou_e')],
            $nedostupna => [false, __('posta.stav_posty.posta_neprijima_zpravy_ve_fronte_ceka', ['fronta' => $fronta, 'parse' => now()->parse($nejstarsi)->format(__('formaty.den_mesic_cas')), 'query' => Odchozi::query()->oldest()->value('chyba')])],
            $nedorucene >= $prah => [false, __('posta.stav_posty.nedoruceno_zprav_za_24_hodin_logy', ['nedorucene' => $nedorucene])],
            default => [true, null],
        };

        return [
            'nastavena' => true,
            'ok' => $ok,
            'zprava' => $zprava,
            'kdy' => now()->toIso8601String(),
            'domena' => null,   // DNS domén řeší Pošta s portálem
            'zdroj' => 'posta',
            'mailer' => $mailer,
            // MAIL_MAILER z .env – na produkci má být `posta`; `log`/`array` přepíše pojistka.
            'mailer_env' => PojistkaProdukce::zEnv(),
            'pojistka' => ! Propojeni::propojeno() && PojistkaProdukce::zasahuje(),
            'fronta' => $fronta,
            'nedorucene_24h' => $nedorucene,
            // Pojistka portálu „Produkce posílá z testovací schránky“ (jen adresy, nikdy heslo).
            'od' => self::od(),
            'smtp_uzivatel' => self::smtpUzivatel(),
        ];
    }

    /** Adresa, ze které aplikace opravdu posílá: přidělená Poštou, bez propojení MAIL_FROM_ADDRESS. */
    public static function od(): ?string
    {
        $adresa = Propojeni::propojeno() ? (Propojeni::odesilatel()['adresa'] ?? null) : config('mail.from.address');

        return filled($adresa) ? strtolower(trim((string) $adresa)) : null;
    }

    /** Přihlašovací jméno SMTP – jen bez propojení s Poštou a jen u maileru smtp. */
    public static function smtpUzivatel(): ?string
    {
        if (Propojeni::propojeno() || self::mailer() !== 'smtp') {
            return null;
        }

        $uzivatel = config('mail.mailers.smtp.username');

        return filled($uzivatel) ? strtolower(trim((string) $uzivatel)) : null;
    }

    /**
     * Mailer, kterým e-maily skutečně jdou: po propojení vždy Pošta, na produkci
     * s log/array taky (pojistka – bez propojení chybou), jinak z .env.
     */
    public static function mailer(): string
    {
        return Propojeni::propojeno() || PojistkaProdukce::zasahuje() ? 'posta' : (string) config('mail.default');
    }
}
