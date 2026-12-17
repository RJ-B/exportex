<?php

namespace App\Mcp\Nastroje;

use App\Support\Fotky;
use App\Support\Seo\NastaveniSeo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Simren\Mcp\Kontext;
use Simren\Mcp\Modely\Fotka;
use Simren\Mcp\Nastroj;

/**
 * Obrázek pro sdílení (og:image) stránky nebo výchozí pro celý web z Fotek pro
 * AI. Výjimka z „fotky vždy WebP“: JPEG 1200 × 630 (Fotky::naJpegSdileni) –
 * LinkedIn a další sítě WebP nečtou.
 */
class ObrazekProSdileni extends Nastroj
{
    public const VYCHOZI = 'vychozi';

    public function nazev(): string
    {
        return 'obrazek_pro_sdileni';
    }

    public function titulek(): string
    {
        return __('mcp_web.obrazek_pro_sdileni.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.obrazek_pro_sdileni.popis');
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
            'required' => ['stranka', 'fotka'],
            'additionalProperties' => false,
            'properties' => [
                'stranka' => ['type' => 'string', 'description' => __('mcp_web.obrazek_pro_sdileni.stranka')],
                'fotka' => ['type' => 'integer', 'description' => __('mcp_web.fotka_k_obsahu.fotka')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $stranka = (string) ($argumenty['stranka'] ?? '');

        if ($stranka !== self::VYCHOZI && ! array_key_exists($stranka, NastaveniSeo::stranky())) {
            throw new InvalidArgumentException(__('mcp.nastroje.uprav_seo_stranky.neznama', ['stranka' => $stranka, 'seznam' => implode(', ', [self::VYCHOZI, ...array_keys(NastaveniSeo::stranky())])]));
        }

        $fotka = Fotka::query()->find((int) ($argumenty['fotka'] ?? 0));

        if (! $fotka || ! Storage::disk('public')->exists($fotka->cesta)) {
            throw new InvalidArgumentException(__('mcp.nastroje.popis_fotky.neexistuje'));
        }
    }

    /** Dokud návrh čeká, seznam_fotek fotku neukazuje (simren/mcp ≥ 1.9). */
    public function pouziteFotky(array $argumenty): array
    {
        return [(int) ($argumenty['fotka'] ?? 0)];
    }

    public function shrnuti(array $argumenty): string
    {
        return __('mcp_web.obrazek_pro_sdileni.shrnuti', ['cislo' => $argumenty['fotka'] ?? '?', 'stranka' => $argumenty['stranka'] ?? '?']);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $fotka = Fotka::query()->findOrFail((int) $argumenty['fotka']);

        try {
            $jpeg = Fotky::naJpegSdileni((string) Storage::disk('public')->get($fotka->cesta));
        } catch (\Throwable $e) {
            throw new InvalidArgumentException($e->getMessage());
        }

        $cesta = 'web/sdileni/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($cesta, $jpeg);

        // Fotka je použitá – zmizí ze seznam_fotek (vrácení ji tam vrátí).
        $kontext->pouzitaFotka($fotka);

        if ($argumenty['stranka'] === self::VYCHOZI) {
            $kontext->zapisNastaveni('seo.obrazek', $cesta, $this->shrnuti($argumenty));
        } else {
            $stranky = (array) NastaveniSeo::get('stranky');
            $stranky[$argumenty['stranka']] = [...(array) ($stranky[$argumenty['stranka']] ?? []), 'obrazek' => $cesta];
            $kontext->zapisNastaveni('seo.stranky', json_encode($stranky, JSON_UNESCAPED_UNICODE), $this->shrnuti($argumenty));
        }

        return __('mcp_web.obrazek_pro_sdileni.ulozeno', ['adresa' => Storage::disk('public')->url($cesta)]);
    }
}
