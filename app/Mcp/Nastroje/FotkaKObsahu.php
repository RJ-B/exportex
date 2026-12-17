<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Simren\Mcp\Kontext;
use Simren\Mcp\Modely\Fotka;

/**
 * Přiřadí záznamu fotku z Fotek pro AI (už je WebP – fotka_z_adresy nebo
 * nahrání v administraci). Zkopíruje se do složky druhu, původní fotka
 * záznamu zůstane na disku (Vrátit ji vrátí).
 */
class FotkaKObsahu extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'fotka_k_obsahu';
    }

    public function titulek(): string
    {
        return __('mcp_web.fotka_k_obsahu.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.fotka_k_obsahu.popis');
    }

    public function opravneni(): string
    {
        return 'fotky';
    }

    public function zapisuje(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['druh', 'id', 'fotka'],
            'additionalProperties' => false,
            'properties' => [
                'druh' => $this->vlastnostDruhu(),
                'id' => $this->vlastnostId(),
                'fotka' => ['type' => 'integer', 'description' => __('mcp_web.fotka_k_obsahu.fotka')],
                'alt' => ['type' => 'string', 'maxLength' => 255, 'description' => __('mcp_web.uprav_obsah.alt')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $druh = ObsahWebu::druh($argumenty['druh'] ?? null);
        $druh->najdi($argumenty['id'] ?? null);

        if (! $druh->sloupecFotky()) {
            throw new InvalidArgumentException(__('mcp_web.fotka_k_obsahu.bez_fotky', ['druh' => $druh->nazev()]));
        }

        $fotka = Fotka::query()->find((int) ($argumenty['fotka'] ?? 0));

        if (! $fotka || ! Storage::disk('public')->exists($fotka->cesta)) {
            throw new InvalidArgumentException(__('mcp.nastroje.popis_fotky.neexistuje'));
        }

        if (isset($argumenty['alt']) && (! is_string($argumenty['alt']) || mb_strlen($argumenty['alt']) > 255)) {
            throw new InvalidArgumentException(__('mcp.nastroje.prilis_dlouhe', ['pole' => 'alt', 'max' => 255]));
        }
    }

    /** Dokud návrh čeká, seznam_fotek fotku neukazuje (simren/mcp ≥ 1.9). */
    public function pouziteFotky(array $argumenty): array
    {
        return [(int) ($argumenty['fotka'] ?? 0)];
    }

    public function shrnuti(array $argumenty): string
    {
        $druh = rescue(fn () => ObsahWebu::druh($argumenty['druh'] ?? null), null, false);
        $zaznam = $druh ? rescue(fn () => $druh->najdi($argumenty['id'] ?? null), null, false) : null;

        return __('mcp_web.fotka_k_obsahu.shrnuti', ['cislo' => $argumenty['fotka'] ?? '?', 'zaznam' => $zaznam ? $druh->titulek($zaznam) : '#'.($argumenty['id'] ?? '?')]);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $druh = ObsahWebu::druh($argumenty['druh']);
        $zaznam = $druh->najdi($argumenty['id']);
        $fotka = Fotka::query()->findOrFail((int) $argumenty['fotka']);

        $cesta = $druh->slozkaFotek().'/'.Str::uuid().'.'.(pathinfo($fotka->cesta, PATHINFO_EXTENSION) ?: 'webp');
        Storage::disk('public')->copy($fotka->cesta, $cesta);

        $hodnoty = [$druh->sloupecFotky() => $cesta];
        $alt = isset($argumenty['alt']) ? ObsahWebu::text((string) $argumenty['alt']) : (string) $fotka->popis;

        if ($druh->sloupecAltu() && $alt !== '') {
            $hodnoty[$druh->sloupecAltu()] = $alt;
        }

        // Fotka je použitá – zmizí ze seznam_fotek (vrácení ji tam vrátí).
        $kontext->pouzitaFotka($fotka);

        $kontext->zapisModel($zaznam, $hodnoty, $this->shrnuti($argumenty));

        return __('mcp_web.fotka_k_obsahu.prirazeno', ['adresa' => Storage::disk('public')->url($cesta)]);
    }
}
