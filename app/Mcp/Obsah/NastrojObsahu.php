<?php

namespace App\Mcp\Obsah;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Simren\Mcp\Nastroj;

/** Společné pro nástroje nad druhy obsahu webu (config/mcp.php → obsah). */
abstract class NastrojObsahu extends Nastroj
{
    protected function vlastnostDruhu(): array
    {
        return ['type' => 'string', 'enum' => array_keys(ObsahWebu::druhy()) ?: ['–'], 'description' => __('mcp_web.obsah.druh_pole')];
    }

    protected function vlastnostId(): array
    {
        return ['type' => ['integer', 'string'], 'description' => __('mcp_web.obsah.id_pole')];
    }

    protected function vlastnostIds(): array
    {
        return ['type' => 'array', 'minItems' => 1, 'maxItems' => DruhObsahu::HROMADNE, 'items' => ['type' => ['integer', 'string']], 'description' => __('mcp_web.obsah.ids_pole', ['max' => DruhObsahu::HROMADNE])];
    }

    protected function vlastnostTextu(): array
    {
        return ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => __('mcp_web.obsah.texty_pole')];
    }

    /**
     * Zkontroluje texty od AI proti polím druhu (název, délka) a vrátí je očištěné.
     *
     * @param  array<string, int>  $povolena  pole => největší délka
     * @return array<string, ?string> pole => hodnota (null = vymazat)
     */
    protected function texty(DruhObsahu $druh, mixed $texty, array $povolena, string $nazevArgumentu = 'texty'): array
    {
        if (! is_array($texty)) {
            return [];
        }

        $vysledek = [];

        foreach ($texty as $pole => $text) {
            if (! is_string($pole) || ! array_key_exists($pole, $povolena)) {
                throw new InvalidArgumentException(__('mcp_web.obsah.nezname_pole', ['pole' => $pole, 'argument' => $nazevArgumentu, 'seznam' => implode(', ', array_keys($povolena))]));
            }

            if (! is_string($text) || mb_strlen($text) > $povolena[$pole]) {
                throw new InvalidArgumentException(__('mcp.nastroje.prilis_dlouhe', ['pole' => $pole, 'max' => $povolena[$pole]]));
            }

            $cisty = $druh->jeHtml($pole) ? ObsahWebu::html($text) : ObsahWebu::text($text);
            $vysledek[$pole] = $cisty === '' ? null : $cisty;
        }

        return $vysledek;
    }

    /** SEO pole druhu jako pole => délka (titulek 70, popis 200 – stejně jako SEO a měření). */
    protected function seoPole(DruhObsahu $druh): array
    {
        return array_intersect_key(['titulek' => 70, 'popis' => 200], $druh->seo());
    }

    /**
     * Záznamy podle seznamu id (hromadné kritické nástroje).
     *
     * @return Collection<int, Model>
     */
    protected function zaznamy(DruhObsahu $druh, mixed $ids): Collection
    {
        $ids = array_values(array_unique(array_filter((array) $ids, 'is_scalar')));

        if ($ids === [] || count($ids) > DruhObsahu::HROMADNE) {
            throw new InvalidArgumentException(__('mcp_web.obsah.ids_pocet', ['max' => DruhObsahu::HROMADNE]));
        }

        $zaznamy = $druh->dotaz()->whereKey($ids)->get();

        if ($zaznamy->count() !== count($ids)) {
            $chybi = array_diff(array_map('strval', $ids), $zaznamy->map(fn ($z) => (string) $z->getKey())->all());

            throw new InvalidArgumentException(__('mcp_web.obsah.neexistuje', ['druh' => $druh->nazev(), 'id' => implode(', ', $chybi)]));
        }

        return $zaznamy;
    }
}
