<?php

namespace App\Mcp\Nastroje;

use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Simren\Mcp\Dopad;
use Simren\Mcp\Kontext;
use Simren\Mcp\Modely\Fotka;
use Simren\Mcp\Nastroj;
use Simren\Mcp\Opravneni;

/**
 * Smaže fotky z Fotek pro AI (i hromadně) – kritické, jen návrhem. Vratně:
 * záznam jde do Změn od AI, soubor zůstane na disku. Fotky už přiřazené
 * obsahu jsou zkopírované, na webu se nic nerozbije.
 */
class SmazFotky extends Nastroj
{
    private const MAX = 50;

    public function nazev(): string
    {
        return 'smaz_fotky';
    }

    public function titulek(): string
    {
        return __('mcp_web.smaz_fotky.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.smaz_fotky.popis');
    }

    public function opravneni(): string
    {
        return Opravneni::KRITICKE;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['fotky'],
            'additionalProperties' => false,
            'properties' => [
                'fotky' => ['type' => 'array', 'minItems' => 1, 'maxItems' => self::MAX, 'items' => ['type' => 'integer'], 'description' => __('mcp_web.smaz_fotky.fotky')],
            ],
        ];
    }

    /** @return Collection<int, Fotka> */
    private function fotky(array $argumenty)
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($argumenty['fotky'] ?? []), 'is_numeric'))));

        if ($ids === [] || count($ids) > self::MAX) {
            throw new InvalidArgumentException(__('mcp_web.obsah.ids_pocet', ['max' => self::MAX]));
        }

        $fotky = Fotka::query()->whereKey($ids)->get();

        if ($fotky->count() !== count($ids)) {
            throw new InvalidArgumentException(__('mcp.nastroje.popis_fotky.neexistuje'));
        }

        return $fotky;
    }

    public function over(array $argumenty): void
    {
        $this->fotky($argumenty);
    }

    public function shrnuti(array $argumenty): string
    {
        return __('mcp_web.smaz_fotky.shrnuti', ['pocet' => count((array) ($argumenty['fotky'] ?? []))]);
    }

    public function dopad(array $argumenty): Dopad
    {
        $fotky = $this->fotky($argumenty);

        return new Dopad($this->shrnuti($argumenty), pocet: $fotky->count(), polozky: $fotky->map(fn (Fotka $f) => '#'.$f->id.' '.($f->popis ?: basename($f->cesta)))->all());
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        foreach ($this->fotky($argumenty) as $fotka) {
            $kontext->smazModel($fotka, __('mcp_web.smaz_fotky.smazano', ['cislo' => $fotka->id, 'popis' => $fotka->popis ?: basename($fotka->cesta)]));
        }

        return __('mcp_web.smaz_obsah.hotovo', ['pocet' => $kontext->polozky]);
    }
}
