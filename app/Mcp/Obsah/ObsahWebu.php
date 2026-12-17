<?php

namespace App\Mcp\Obsah;

use App\Mcp\Nastroje\DetailObsahu;
use App\Mcp\Nastroje\FotkaKObsahu;
use App\Mcp\Nastroje\PrelozObsah;
use App\Mcp\Nastroje\PublikujObsah;
use App\Mcp\Nastroje\SeznamObsahu;
use App\Mcp\Nastroje\SmazObsah;
use App\Mcp\Nastroje\UpravObsah;
use App\Mcp\Nastroje\ZalozObsah;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Obsah webu pro AI asistenta (config/mcp.php → obsah). Nástroje obsahu se
 * nabízejí, jen když web nějaký druh má (AppServiceProvider → sNastroji).
 */
class ObsahWebu
{
    /** Nástroje nad druhy obsahu – bez druhů je AI nedostane. */
    public const NASTROJE = [
        SeznamObsahu::class,
        DetailObsahu::class,
        UpravObsah::class,
        ZalozObsah::class,
        PrelozObsah::class,
        FotkaKObsahu::class,
        PublikujObsah::class,
        SmazObsah::class,
    ];

    /** Značky, které smí HTML od AI (bez atributů kromě odkazu). */
    private const ZNACKY = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'a', 'h2', 'h3', 'h4', 'blockquote'];

    /** @return array<string, DruhObsahu> */
    public static function druhy(): array
    {
        $druhy = [];

        foreach ((array) config('mcp.obsah', []) as $klic => $nastaveni) {
            $druhy[$klic] = new DruhObsahu((string) $klic, (array) $nastaveni);
        }

        return $druhy;
    }

    public static function druh(mixed $klic): DruhObsahu
    {
        $druhy = self::druhy();

        if (! is_string($klic) || ! isset($druhy[$klic])) {
            throw new InvalidArgumentException(__('mcp_web.obsah.neznamy_druh', ['druh' => is_scalar($klic) ? $klic : '?', 'seznam' => implode(', ', array_keys($druhy)) ?: '–']));
        }

        return $druhy[$klic];
    }

    /**
     * Seznam nástrojů z configu doplněný o nástroje obsahu (jen když jsou druhy).
     *
     * @param  list<class-string>  $nastroje
     * @return list<class-string>
     */
    public static function sNastroji(array $nastroje): array
    {
        $bez = array_values(array_diff($nastroje, self::NASTROJE));

        // Jen jestli nějaký druh je – kontrola definice až v nástroji (chyba configu nesmí shodit web).
        return blank(config('mcp.obsah')) ? $bez : [...$bez, ...self::NASTROJE];
    }

    /** Text od AI bez HTML (jednořádková i víceřádková pole). */
    public static function text(string $text): string
    {
        return trim(strip_tags($text));
    }

    /**
     * HTML od AI očištěné na pár bezpečných značek: žádné skripty, styly ani
     * atributy (u odkazu jen href na http(s), mailto, tel nebo adresu webu).
     */
    public static function html(string $html): string
    {
        $html = trim(strip_tags($html, self::ZNACKY));

        if ($html === '') {
            return '';
        }

        $dokument = new DOMDocument('1.0', 'UTF-8');
        @$dokument->loadHTML('<?xml encoding="UTF-8"><div id="obsah-ai">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        foreach (iterator_to_array($dokument->getElementsByTagName('*')) as $prvek) {
            if (! $prvek instanceof DOMElement || $prvek->getAttribute('id') === 'obsah-ai') {
                continue;
            }

            $href = $prvek->tagName === 'a' ? trim($prvek->getAttribute('href')) : '';

            foreach (iterator_to_array($prvek->attributes) as $atribut) {
                $prvek->removeAttribute($atribut->nodeName);
            }

            if ($href !== '' && preg_match('#^(https?://|mailto:|tel:|/(?!/)|\#)#i', $href)) {
                $prvek->setAttribute('href', $href);
            }
        }

        $koren = $dokument->getElementById('obsah-ai') ?? $dokument->documentElement;
        $vysledek = '';

        foreach ($koren->childNodes as $uzel) {
            $vysledek .= $dokument->saveHTML($uzel);
        }

        return trim($vysledek);
    }
}
