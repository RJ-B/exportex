<?php

namespace App\Support\Posta;

use Illuminate\Support\Facades\Log;

/**
 * Pojistka produkce: nikdy mailer `log` ani `array`.
 *
 * E-mail zapsaný jen do logu se tváří jako odeslaný a nikomu nedojde. Když po
 * napojení na Poštu (Propojeni::pouzij, při vytvoření správce pošty) zůstane
 * na produkci výchozí mailer `log`/`array` (typicky .env z šablony
 * s MAIL_MAILER=log a aplikace bez propojení), přepne se výchozí mailer na
 * `posta`: propojená aplikace pošle přes Poštu, nepropojená skončí při
 * odeslání chybou (PostaTransport), ne tichým „odesláno“. Zdraví to hlásí
 * portálu jako problém (StavPosty::proZdravi → blok `posta`, ok = false).
 *
 * Lokálně a v testech beze změny – log/array je tam záměr.
 */
final class PojistkaProdukce
{
    /** Transporty, které nic neodešlou. */
    public const JEN_ZAPISUJI = ['log', 'array'];

    /** Klíč v configu: mailer z .env, který pojistka přepsala. */
    private const PREPSANY = 'posta.pojistka.prepsany_mailer';

    /** Volá Propojeni::pouzij – po napojení na Poštu. */
    public static function uplatni(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $mailer = (string) config('mail.default');

        if (! self::jenZapisuje($mailer)) {
            return;
        }

        config([
            self::PREPSANY => $mailer,
            'mail.default' => 'posta',
            'mail.mailers.posta' => ['transport' => 'posta'],
        ]);

        Log::warning('Pojistka pošty: na produkci byl výchozí mailer „'.$mailer.'“ – přepnuto na Poštu. V .env nastav MAIL_MAILER=posta.');
    }

    /** Mailer, který e-maily jen zapisuje (log, array – i pod vlastním jménem). */
    public static function jenZapisuje(string $mailer): bool
    {
        return in_array((string) config('mail.mailers.'.$mailer.'.transport', $mailer), self::JEN_ZAPISUJI, true);
    }

    /** Mailer z .env (MAIL_MAILER) – i když ho pojistka přepsala na `posta`. */
    public static function zEnv(): string
    {
        return (string) (config(self::PREPSANY) ?? config('mail.default'));
    }

    /**
     * Zasahuje pojistka? Produkce, jejíž .env by e-maily jen zapisoval (bez
     * propojení s Poštou). Nezávisí na tom, jestli už v procesu vznikl správce
     * pošty – simren:zdravi ho většinou nevytvoří.
     */
    public static function zasahuje(): bool
    {
        return app()->isProduction() && self::jenZapisuje(self::zEnv());
    }
}
