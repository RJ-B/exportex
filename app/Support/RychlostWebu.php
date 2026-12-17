<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Velké obrázky v public/ – nejčastější důvod pomalého LCP (portál → Rychlost
 * webu). Fotky nahrané v administraci převádí na WebP už Fotky::uloz; tohle
 * hlídá obrázky, které přišly s kódem (úvod, logo, ilustrace).
 */
final class RychlostWebu
{
    /** Adresáře v public/, které spravují balíčky (Filament, Livewire) – ty se neřeší. */
    private const BALICKY = ['vendor', 'build', 'js', 'css', 'fonts', 'storage'];

    /**
     * PNG/JPG větší než limit, které nemají vedle sebe .webp.
     *
     * @return list<string> cesty relativní k public/
     */
    public static function velkeBezWebp(?string $koren = null): array
    {
        $koren ??= public_path();
        $limit = (int) config('sablona.rychlost.limit_obrazku_kb', 100) * 1024;

        return collect(self::obrazky($koren))
            ->filter(fn (SplFileInfo $f) => $f->getSize() > $limit && ! File::exists(self::webp($f->getPathname())))
            ->map(fn (SplFileInfo $f) => str_replace(DIRECTORY_SEPARATOR, '/', $f->getRelativePathname()))
            ->reject(fn (string $cesta) => self::jeVyjimka($cesta))
            ->sort()->values()->all();
    }

    /** Vedle obrázku vyrobí .webp (Fotky::naWebp – delší strana nejvýš 1600 px). */
    public static function prevedNaWebp(string $soubor): string
    {
        $cil = self::webp($soubor);
        File::put($cil, Fotky::naWebp((string) File::get($soubor)));

        return $cil;
    }

    public static function webp(string $soubor): string
    {
        return preg_replace('/\.(png|jpe?g)$/i', '.webp', $soubor);
    }

    /** @return list<SplFileInfo> */
    private static function obrazky(string $koren): array
    {
        if (! File::isDirectory($koren)) {
            return [];
        }

        return collect(File::allFiles($koren))
            ->filter(fn (SplFileInfo $f) => preg_match('/\.(png|jpe?g)$/i', $f->getFilename()))
            ->reject(fn (SplFileInfo $f) => in_array(Str::before(str_replace(DIRECTORY_SEPARATOR, '/', $f->getRelativePathname()), '/'), self::BALICKY, true)
                && str_contains($f->getRelativePathname(), DIRECTORY_SEPARATOR))
            ->values()->all();
    }

    private static function jeVyjimka(string $cesta): bool
    {
        return collect((array) config('sablona.rychlost.vyjimky'))
            ->contains(fn ($v) => $cesta === ltrim((string) $v, '/') || str_ends_with($cesta, '/'.ltrim((string) $v, '/')) || basename($cesta) === (string) $v);
    }
}
