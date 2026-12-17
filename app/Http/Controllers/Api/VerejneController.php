<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ZarizeniAplikace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Trasy bez přihlášení: verze aplikace, odkazy pro Nastavení aplikace a oznámení. */
class VerejneController extends Controller
{
    public function verzeAplikace(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platforma' => ['required', Rule::in(array_keys(ZarizeniAplikace::PLATFORMY))],
            'verze' => ['required', 'string', 'max:30', 'regex:/^\d+(\.\d+){0,2}$/'],
        ]);
        $nastaveni = (array) config('aplikace.platformy.'.$data['platforma']);

        $aktualizace = match (true) {
            version_compare($data['verze'], (string) $nastaveni['minimalni'], '<') => 'povinna',
            version_compare($data['verze'], (string) $nastaveni['nejnovejsi'], '<') => 'doporucena',
            default => 'zadna',
        };

        return response()->json([
            'aktualizace' => $aktualizace,
            'minimalni' => $nastaveni['minimalni'],
            'nejnovejsi' => $nastaveni['nejnovejsi'],
            'odkaz' => $nastaveni['odkaz'] ?? null,
        ]);
    }

    /** Odkazy v Nastavení aplikace – z API, ne natvrdo v aplikaci (změní se bez nové verze). */
    public function informace(): JsonResponse
    {
        return response()->json([
            'ochrana_udaju' => route('ochrana-udaju'),
            'podminky' => config('aplikace.podminky_url') ?: null,
            'smazani_uctu' => null,
            'podpora_email' => config('aplikace.podpora_email') ?: null,
        ]);
    }

    /** Oznámení v aplikaci (pruh / okno) – šablona je zatím do aplikace neposílá, prázdný seznam. */
    public function oznameni(): JsonResponse
    {
        return response()->json(['oznameni' => []]);
    }
}
