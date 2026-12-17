<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Simren\Mcp\Kontext;

/** Nový záznam (stránka, novinka…) – vždy NEpublikovaný, zveřejní ho až člověk. */
class ZalozObsah extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'zaloz_obsah';
    }

    public function titulek(): string
    {
        return __('mcp_web.zaloz_obsah.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.zaloz_obsah.popis');
    }

    public function opravneni(): string
    {
        return 'obsah';
    }

    public function zapisuje(): bool
    {
        return true;
    }

    /** Na záznam z čekajícího návrhu odkazují další návrhy jako navrh:N (texty, fotka). */
    public function zaklada(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['druh', 'texty'],
            'additionalProperties' => false,
            'properties' => [
                'druh' => $this->vlastnostDruhu(),
                'texty' => $this->vlastnostTextu(),
                'seo_titulek' => ['type' => 'string', 'maxLength' => 70, 'description' => __('mcp_web.uprav_obsah.seo_titulek')],
                'seo_popis' => ['type' => 'string', 'maxLength' => 200, 'description' => __('mcp_web.uprav_obsah.seo_popis')],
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

        if (! $druh->maPublikaci()) {
            throw new InvalidArgumentException(__('mcp_web.zaloz_obsah.bez_publikace', ['druh' => $druh->nazev()]));
        }

        $hodnoty = array_filter($this->texty($druh, $argumenty['texty'] ?? [], $druh->pole()), 'filled');

        if (blank($hodnoty[$druh->sloupecTitulku()] ?? null)) {
            throw new InvalidArgumentException(__('mcp_web.zaloz_obsah.bez_titulku', ['pole' => $druh->sloupecTitulku()]));
        }

        $seo = $this->texty($druh, array_filter(['titulek' => $argumenty['seo_titulek'] ?? null, 'popis' => $argumenty['seo_popis'] ?? null], 'is_string'), $this->seoPole($druh), 'seo');

        foreach (array_filter($seo, 'filled') as $co => $hodnota) {
            $hodnoty[$druh->seo()[$co]] = $hodnota;
        }

        return $hodnoty;
    }

    public function shrnuti(array $argumenty): string
    {
        $druh = rescue(fn () => ObsahWebu::druh($argumenty['druh'] ?? null), null, false);
        $titulek = $druh ? (string) ($argumenty['texty'][$druh->sloupecTitulku()] ?? '') : '';

        return __('mcp_web.zaloz_obsah.shrnuti', ['druh' => $druh?->nazev() ?? '?', 'titulek' => Str::limit(strip_tags($titulek), 80)]);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $druh = ObsahWebu::druh($argumenty['druh']);
        $model = $druh->model();
        $zaznam = (new $model)->forceFill([...$druh->hodnoty(), ...$this->hodnoty($argumenty), ...$druh->hodnotyPublikace(false)]);

        if (($slug = $druh->sloupecSlugu()) && blank($zaznam->getAttribute($slug))) {
            $zaklad = Str::slug((string) $zaznam->getAttribute($druh->sloupecTitulku())) ?: 'obsah';
            $kandidat = $zaklad;

            for ($i = 2; $druh->dotaz()->where($slug, $kandidat)->exists(); $i++) {
                $kandidat = $zaklad.'-'.$i;
            }

            $zaznam->setAttribute($slug, $kandidat);
        }

        // Pořadí se nezadává – nový záznam jde na konec (pravidlo šablony).
        if ($poradi = $druh->sloupecPoradi()) {
            $zaznam->setAttribute($poradi, (int) $druh->dotaz()->max($poradi) + 1);
        }

        $kontext->zalozModel($zaznam, $this->shrnuti($argumenty));
        $kontext->zalozeno($zaznam->getKey());

        return __('mcp_web.zaloz_obsah.zalozeno', ['druh' => $druh->nazev(), 'id' => $zaznam->getKey()]);
    }
}
