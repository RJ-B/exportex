<?php

namespace Tests\Feature;

use App\Support\RychlostWebu;
use App\Support\Seo\Seo;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Rychlost webu (LCP): velké obrázky jen s WebP, přednačtení písem a hlavního obrázku. */
class RychlostWebuTest extends TestCase
{
    public function test_v_public_neni_velky_obrazek_bez_webp(): void
    {
        $this->assertSame([], RychlostWebu::velkeBezWebp(),
            'Velké PNG/JPG bez WebP zpomalují web – pusť php artisan simren:obrazky-webp a odkazy přepiš na .webp (nebo soubor dej do sablona.rychlost.vyjimky).');
    }

    public function test_najde_velky_obrazek_a_prevede_ho(): void
    {
        $koren = storage_path('framework/testing/rychlost');
        File::deleteDirectory($koren);
        File::ensureDirectoryExists($koren.'/images');
        config(['sablona.rychlost.limit_obrazku_kb' => 1]);

        $obrazek = imagecreatetruecolor(400, 300);
        for ($i = 0; $i < 3000; $i++) {
            imagesetpixel($obrazek, random_int(0, 399), random_int(0, 299), random_int(0, 0xFFFFFF));
        }
        imagepng($obrazek, $koren.'/images/uvod.png');
        copy($koren.'/images/uvod.png', $koren.'/images/og.png');

        $this->assertSame(['images/uvod.png'], RychlostWebu::velkeBezWebp($koren));

        RychlostWebu::prevedNaWebp($koren.'/images/uvod.png');
        $this->assertFileExists($koren.'/images/uvod.webp');
        $this->assertSame([], RychlostWebu::velkeBezWebp($koren));

        File::deleteDirectory($koren);
    }

    public function test_hlavicka_prednacte_pisma_a_hlavni_obrazek(): void
    {
        config(['sablona.rychlost.pisma' => ['fonts/nadpis.woff2', 'fonts/stare.ttf']]);

        $html = (string) Seo::stranka('Úvod')->hlavniObrazek('https://web.cz/images/uvod.webp')->html();

        $this->assertStringContainsString('<link rel="preload" href="'.asset('fonts/nadpis.woff2').'" as="font" type="font/woff2" crossorigin>', $html);
        $this->assertStringNotContainsString('stare.ttf', $html);
        $this->assertStringContainsString('<link rel="preload" href="https://web.cz/images/uvod.webp" as="image" fetchpriority="high">', $html);
    }

    public function test_hlavni_obrazek_je_prednostni_s_rozmery(): void
    {
        $html = Blade::render('<x-hlavni-obrazek src="/images/uvod.webp" alt="Úvod" width="1200" height="600" class="hero" />');

        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringContainsString('width="1200"', $html);
        $this->assertStringContainsString('height="600"', $html);
        $this->assertStringContainsString('class="hero"', $html);
        $this->assertStringNotContainsString('loading="lazy"', $html);
    }
}
