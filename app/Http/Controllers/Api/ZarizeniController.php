<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ZarizeniAplikace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Telefon pro push: aplikace po přihlášení (a po obnově tokenu FCM) pošle token, při odhlášení
 * ho odebere. Token patří poslednímu, kdo se na telefonu přihlásil.
 */
class ZarizeniController extends Controller
{
    public function ulozit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platforma' => ['required', Rule::in(array_keys(ZarizeniAplikace::PLATFORMY))],
            'verze_aplikace' => ['nullable', 'string', 'max:30'],
            'nazev' => ['nullable', 'string', 'max:120'],
        ]);
        $ucet = $request->user();

        $zarizeni = ZarizeniAplikace::query()->updateOrCreate(['token_otisk' => ZarizeniAplikace::otisk($data['token'])], [
            'vlastnik_type' => $ucet->getMorphClass(),
            'vlastnik_id' => $ucet->getKey(),
            'token' => $data['token'],
            'platforma' => $data['platforma'],
            'verze_aplikace' => $data['verze_aplikace'] ?? null,
            'nazev' => $data['nazev'] ?? null,
            'naposledy_at' => now(),
        ]);

        return response()->json(['id' => $zarizeni->id]);
    }

    public function odebrat(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:512']]);

        // Jen vlastní telefon – cizí token tím nejde odebrat.
        $request->user()->zarizeniAplikace()->sTokenem($data['token'])->delete();

        return response()->noContent();
    }
}
