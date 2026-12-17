<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use InvalidArgumentException;
use Simren\Mcp\Kontext;

/** Překlad textů záznamu do dalšího jazyka webu (sloupce z config → preklady). */
class PrelozObsah extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'preloz_obsah';
    }

    public function titulek(): string
    {
        return __('mcp_web.preloz_obsah.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.preloz_obsah.popis');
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
            'required' => ['druh', 'id', 'jazyk', 'texty'],
            'additionalProperties' => false,
            'properties' => [
                'druh' => $this->vlastnostDruhu(),
                'id' => $this->vlastnostId(),
                'jazyk' => ['type' => 'string', 'description' => __('mcp_web.preloz_obsah.jazyk')],
                'texty' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => __('mcp_web.preloz_obsah.texty')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $this->hodnoty($argumenty);
    }

    private function hodnoty(array $argumenty): array
    {
        $druh = ObsahWebu::druh($argumenty['druh'] ?? null);
        $druh->najdi($argumenty['id'] ?? null);
        $jazyk = (string) ($argumenty['jazyk'] ?? '');
        $sloupce = $druh->preklady()[$jazyk] ?? null;

        if (! $sloupce) {
            throw new InvalidArgumentException(__('mcp_web.preloz_obsah.neznamy_jazyk', ['jazyk' => $jazyk, 'seznam' => implode(', ', array_keys($druh->preklady())) ?: '–']));
        }

        // Délky jako u originálu; SEO 70 / 200.
        $delky = array_intersect_key($druh->pole() + array_combine(array_keys($druh->seo()), array_map(fn ($co) => $co === 'titulek' ? 70 : 200, array_keys($druh->seo()))), $sloupce);
        $hodnoty = [];

        foreach ($this->texty($druh, $argumenty['texty'] ?? [], $delky) as $pole => $hodnota) {
            $hodnoty[$sloupce[$pole]] = $hodnota;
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

        return __('mcp_web.preloz_obsah.shrnuti', ['zaznam' => $zaznam ? $druh->titulek($zaznam) : '#'.($argumenty['id'] ?? '?'), 'jazyk' => $argumenty['jazyk'] ?? '?', 'pole' => implode(', ', array_keys((array) ($argumenty['texty'] ?? [])))]);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $druh = ObsahWebu::druh($argumenty['druh']);
        $kontext->zapisModel($druh->najdi($argumenty['id']), $this->hodnoty($argumenty), $this->shrnuti($argumenty));

        return __('mcp.nastroje.ulozeno', ['pocet' => $kontext->polozky]);
    }
}
