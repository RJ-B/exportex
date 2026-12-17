<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use InvalidArgumentException;
use Simren\Mcp\Kontext;

/** Úprava textů záznamu, jeho SEO a popisu fotky (alt). Publikaci nemění. */
class UpravObsah extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'uprav_obsah';
    }

    public function titulek(): string
    {
        return __('mcp_web.uprav_obsah.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.uprav_obsah.popis');
    }

    public function opravneni(): string
    {
        return 'obsah';
    }

    public function zapisuje(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['druh', 'id'],
            'additionalProperties' => false,
            'properties' => [
                'druh' => $this->vlastnostDruhu(),
                'id' => $this->vlastnostId(),
                'texty' => $this->vlastnostTextu(),
                'seo_titulek' => ['type' => 'string', 'maxLength' => 70, 'description' => __('mcp_web.uprav_obsah.seo_titulek')],
                'seo_popis' => ['type' => 'string', 'maxLength' => 200, 'description' => __('mcp_web.uprav_obsah.seo_popis')],
                'alt' => ['type' => 'string', 'maxLength' => 255, 'description' => __('mcp_web.uprav_obsah.alt')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $this->hodnoty($argumenty);
    }

    /** Sloupec => nová hodnota (zkontrolované a očištěné). */
    private function hodnoty(array $argumenty): array
    {
        $druh = ObsahWebu::druh($argumenty['druh'] ?? null);
        $druh->najdi($argumenty['id'] ?? null);

        $hodnoty = $this->texty($druh, $argumenty['texty'] ?? [], $druh->pole());

        if (array_key_exists($druh->sloupecTitulku(), $hodnoty) && $hodnoty[$druh->sloupecTitulku()] === null) {
            throw new InvalidArgumentException(__('mcp_web.zaloz_obsah.bez_titulku', ['pole' => $druh->sloupecTitulku()]));
        }
        $seo = $this->texty($druh, array_filter(['titulek' => $argumenty['seo_titulek'] ?? null, 'popis' => $argumenty['seo_popis'] ?? null], 'is_string'), $this->seoPole($druh), 'seo');

        foreach ($seo as $co => $hodnota) {
            $hodnoty[$druh->seo()[$co]] = $hodnota;
        }

        if (isset($argumenty['alt'])) {
            if (! $druh->sloupecAltu()) {
                throw new InvalidArgumentException(__('mcp_web.uprav_obsah.bez_altu', ['druh' => $druh->nazev()]));
            }

            if (! is_string($argumenty['alt']) || mb_strlen($argumenty['alt']) > 255) {
                throw new InvalidArgumentException(__('mcp.nastroje.prilis_dlouhe', ['pole' => 'alt', 'max' => 255]));
            }

            $hodnoty[$druh->sloupecAltu()] = ObsahWebu::text($argumenty['alt']) ?: null;
        }

        if ($hodnoty === []) {
            throw new InvalidArgumentException(__('mcp_web.uprav_obsah.nic'));
        }

        return $hodnoty;
    }

    public function shrnuti(array $argumenty): string
    {
        $druh = rescue(fn () => ObsahWebu::druh($argumenty['druh'] ?? null), null, false);
        $zaznam = $druh ? rescue(fn () => $druh->najdi($argumenty['id'] ?? null), null, false) : null;
        $pole = [...array_keys((array) ($argumenty['texty'] ?? [])), ...array_keys(array_intersect_key($argumenty, array_flip(['seo_titulek', 'seo_popis', 'alt'])))];

        return __('mcp_web.uprav_obsah.shrnuti', ['zaznam' => $zaznam ? $druh->titulek($zaznam) : '#'.($argumenty['id'] ?? '?'), 'druh' => $druh?->nazev() ?? '?', 'pole' => implode(', ', $pole)]);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $druh = ObsahWebu::druh($argumenty['druh']);
        $kontext->zapisModel($druh->najdi($argumenty['id']), $this->hodnoty($argumenty), $this->shrnuti($argumenty));

        return __('mcp.nastroje.ulozeno', ['pocet' => $kontext->polozky]);
    }
}
