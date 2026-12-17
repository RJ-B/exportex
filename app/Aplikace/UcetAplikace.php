<?php

namespace App\Aplikace;

use App\Models\ZarizeniAplikace;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Laravel\Sanctum\HasApiTokens;

/**
 * Účet, který se přihlašuje do mobilní aplikace (doplněk Mobilní aplikace): tokeny Sanctum
 * a telefony pro push (ZarizeniAplikace).
 */
trait UcetAplikace
{
    use HasApiTokens;

    public function zarizeniAplikace(): MorphMany
    {
        return $this->morphMany(ZarizeniAplikace::class, 'vlastnik');
    }
}
