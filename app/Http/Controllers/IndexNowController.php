<?php

namespace App\Http\Controllers;

use App\Support\Vyhledavace\IndexNow;
use Illuminate\Http\Response;

/** /<klíč>.txt – IndexNow si jím ověří, že klíč patří webu (App\Support\Vyhledavace\IndexNow). */
class IndexNowController extends Controller
{
    public function klic(string $klic): Response
    {
        abort_unless(IndexNow::klic() !== null && hash_equals(IndexNow::klic(), $klic), 404);

        return response($klic, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
