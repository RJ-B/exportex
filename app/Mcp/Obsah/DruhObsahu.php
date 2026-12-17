<?php

namespace App\Mcp\Obsah;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Simren\Mcp\Tajemstvi;

/**
 * Jeden druh obsahu webu, se kterým smí pracovat AI asistent (config/mcp.php →
 * obsah): stránky, novinky, reference… Model a sloupce určuje projekt – šablona
 * žádný druh nemá (blog ani stránky v ní nejsou), web po převzetí šablony je
 * jen zapíše do configu a nástroje obsahu se objeví samy.
 */
class DruhObsahu
{
    /** Kolik záznamů smí jeden hromadný návrh (publikace, smazání). */
    public const HROMADNE = 50;

    /** @param  array<string, mixed>  $nastaveni */
    public function __construct(public readonly string $klic, private readonly array $nastaveni)
    {
        foreach (['model', 'titulek', 'pole'] as $povinne) {
            if (blank($nastaveni[$povinne] ?? null)) {
                throw new LogicException("mcp.obsah.{$klic}: chybí '{$povinne}'.");
            }
        }

        if (! is_a($nastaveni['model'], Model::class, true)) {
            throw new LogicException("mcp.obsah.{$klic}: '{$nastaveni['model']}' není model.");
        }

        foreach ($this->vsechnySloupce() as $sloupec) {
            if (Tajemstvi::jePole($sloupec)) {
                throw new LogicException("mcp.obsah.{$klic}: sloupec '{$sloupec}' vypadá jako tajemství.");
            }
        }
    }

    public function nazev(): string
    {
        return __((string) ($this->nastaveni['nazev'] ?? $this->klic));
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return $this->nastaveni['model'];
    }

    public function dotaz(): Builder
    {
        return $this->model()::query();
    }

    public function najdi(mixed $id): Model
    {
        $zaznam = is_numeric($id) || is_string($id) ? $this->dotaz()->find($id) : null;

        if (! $zaznam) {
            throw new InvalidArgumentException(__('mcp_web.obsah.neexistuje', ['druh' => $this->nazev(), 'id' => is_scalar($id) ? $id : '?']));
        }

        return $zaznam;
    }

    /**
     * Textová pole, která AI čte a mění: sloupec => největší délka.
     *
     * @return array<string, int>
     */
    public function pole(): array
    {
        return array_map('intval', (array) $this->nastaveni['pole']);
    }

    public function jeHtml(string $pole): bool
    {
        return in_array($pole, (array) ($this->nastaveni['html'] ?? []), true);
    }

    public function sloupecTitulku(): string
    {
        return (string) $this->nastaveni['titulek'];
    }

    public function titulek(Model $zaznam): string
    {
        return '#'.$zaznam->getKey().' '.Str::limit(strip_tags((string) $zaznam->getAttribute($this->sloupecTitulku())), 80);
    }

    /** @return array{titulek?: string, popis?: string} SEO sloupce (titulek a popis pro vyhledávače) */
    public function seo(): array
    {
        return array_filter((array) ($this->nastaveni['seo'] ?? []), fn ($s, $k) => in_array($k, ['titulek', 'popis'], true) && filled($s), ARRAY_FILTER_USE_BOTH);
    }

    public function sloupecFotky(): ?string
    {
        return $this->nastaveni['fotka'] ?? null;
    }

    public function sloupecAltu(): ?string
    {
        return $this->nastaveni['alt'] ?? null;
    }

    public function slozkaFotek(): string
    {
        return trim((string) ($this->nastaveni['slozka'] ?? 'web/'.$this->klic), '/');
    }

    public function sloupecSlugu(): ?string
    {
        return $this->nastaveni['slug'] ?? null;
    }

    public function sloupecPoradi(): ?string
    {
        return $this->nastaveni['poradi'] ?? null;
    }

    /** Smí AI navrhnout smazání? (výchozí ano – vždy jen kritickým návrhem, vratně) */
    public function mazat(): bool
    {
        return (bool) ($this->nastaveni['mazat'] ?? true);
    }

    /**
     * Překlady: jazyk => [pole => sloupec s překladem].
     *
     * @return array<string, array<string, string>>
     */
    public function preklady(): array
    {
        return array_map(fn ($sloupce) => array_intersect_key((array) $sloupce, $this->pole() + $this->seo()), (array) ($this->nastaveni['preklady'] ?? []));
    }

    /** Výchozí hodnoty nového záznamu (sloupce, které musí mít hodnotu). */
    public function hodnoty(): array
    {
        return (array) ($this->nastaveni['hodnoty'] ?? []);
    }

    // ---- Publikace ----

    /** Má druh publikaci? Bez ní AI nové záznamy nezakládá (byly by hned na webu). */
    public function maPublikaci(): bool
    {
        return filled($this->nastaveni['publikace']['sloupec'] ?? null);
    }

    private function sloupecPublikace(): string
    {
        return (string) $this->nastaveni['publikace']['sloupec'];
    }

    /** bool (aktivni, is_published) nebo datum (published_at – vyplněné = na webu). */
    private function datumovaPublikace(): bool
    {
        return ($this->nastaveni['publikace']['typ'] ?? 'bool') === 'datum';
    }

    public function publikovano(Model $zaznam): ?bool
    {
        if (! $this->maPublikaci()) {
            return null;
        }

        $hodnota = $zaznam->getAttribute($this->sloupecPublikace());

        return $this->datumovaPublikace() ? $hodnota !== null && now()->greaterThanOrEqualTo($hodnota) : (bool) $hodnota;
    }

    /** Hodnoty pro zveřejnění / skrytí. */
    public function hodnotyPublikace(bool $publikovat): array
    {
        $hodnota = $this->datumovaPublikace() ? ($publikovat ? now()->startOfMinute()->format('Y-m-d H:i:s') : null) : $publikovat;

        return [$this->sloupecPublikace() => $hodnota];
    }

    public function stav(Model $zaznam): string
    {
        return match ($this->publikovano($zaznam)) {
            true => __('mcp_web.obsah.publikovano'),
            false => __('mcp_web.obsah.nepublikovano'),
            null => __('mcp_web.obsah.bez_publikace'),
        };
    }

    public function filtrujStav(Builder $dotaz, string $stav): Builder
    {
        if (! $this->maPublikaci() || ! in_array($stav, ['publikovano', 'nepublikovano'], true)) {
            return $dotaz;
        }

        $sloupec = $this->sloupecPublikace();

        if ($this->datumovaPublikace()) {
            return $stav === 'publikovano'
                ? $dotaz->whereNotNull($sloupec)->where($sloupec, '<=', now())
                : $dotaz->where(fn ($d) => $d->whereNull($sloupec)->orWhere($sloupec, '>', now()));
        }

        return $dotaz->where($sloupec, $stav === 'publikovano');
    }

    // ---- Adresa na webu ----

    /** Adresa záznamu na webu (config 'route' => ['jmeno.routy', 'sloupec parametru']). */
    public function adresa(Model $zaznam): ?string
    {
        [$routa, $parametr] = array_pad((array) ($this->nastaveni['route'] ?? []), 2, null);

        if (! $routa || ! Route::has($routa)) {
            return null;
        }

        return rescue(fn () => route($routa, $parametr ? $zaznam->getAttribute($parametr) : $zaznam), null, false);
    }

    public function razeni(): string
    {
        return (string) ($this->nastaveni['razeni'] ?? $this->sloupecPoradi() ?? (new ($this->model()))->getKeyName());
    }

    /** @return list<string> */
    private function vsechnySloupce(): array
    {
        $sloupce = [...array_keys((array) $this->nastaveni['pole']), ...array_values((array) ($this->nastaveni['seo'] ?? [])),
            $this->nastaveni['fotka'] ?? null, $this->nastaveni['alt'] ?? null, $this->nastaveni['slug'] ?? null];

        foreach ((array) ($this->nastaveni['preklady'] ?? []) as $preklad) {
            $sloupce = [...$sloupce, ...array_values((array) $preklad)];
        }

        return array_values(array_filter($sloupce, 'is_string'));
    }
}
