<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Číselná pole bez šipek (spinneru) a bez změny hodnoty kolečkem myši
 * (middleware CiselnaPole, public/css/cisla.css, public/js/cisla.js).
 */
class CiselnaPoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_css_schova_sipky_ve_vsech_prohlizecich(): void
    {
        $css = file_get_contents(public_path('css/cisla.css'));

        $this->assertStringContainsString('input[type=number]::-webkit-outer-spin-button', $css);
        $this->assertStringContainsString('input[type=number]::-webkit-inner-spin-button', $css);
        $this->assertStringContainsString('-webkit-appearance: none', $css);
        $this->assertStringContainsString('-moz-appearance: textfield', $css);
        $this->assertMatchesRegularExpression('/[^-]appearance: textfield/', $css);
    }

    public function test_js_hlida_kolecko_mysi(): void
    {
        $js = file_get_contents(public_path('js/cisla.js'));

        $this->assertStringContainsString("'wheel'", $js);
        $this->assertStringContainsString("pole.type === 'number'", $js);
    }

    public function test_html_stranka_dostane_css_i_js_pred_head(): void
    {
        Route::middleware('web')->get('/_cisla', fn () => response('<html><head><title>x</title></head><body><input type="number"></body></html>'));

        $obsah = $this->get('/_cisla')->getContent();

        $this->assertSame(1, substr_count($obsah, 'css/cisla.css'));
        $this->assertSame(1, substr_count($obsah, 'js/cisla.js'));
        $this->assertLessThan(strpos($obsah, '</head>'), strpos($obsah, 'css/cisla.css'));
    }

    public function test_json_ani_text_nemeni(): void
    {
        Route::middleware('web')->get('/_cisla-json', fn () => response()->json(['html' => '<head></head>']));

        $this->assertStringNotContainsString('cisla.css', $this->get('/_cisla-json')->getContent());
    }

    public function test_administrace_dostane_css(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('css/cisla.css', false);
    }
}
