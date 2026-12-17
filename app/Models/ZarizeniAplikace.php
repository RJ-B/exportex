<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Telefon s mobilní aplikací a tokenem FCM pro push (doplněk Mobilní aplikace). Patří účtu, který se
 * na telefonu přihlásil naposledy. Zapisuje jen API (POST/DELETE /api/v1/zarizeni).
 */
class ZarizeniAplikace extends Model
{
    protected $table = 'zarizeni_aplikace';

    public const PLATFORMY = ['android' => 'Android', 'ios' => 'iOS'];

    protected $fillable = ['vlastnik_type', 'vlastnik_id', 'token', 'token_otisk', 'platforma', 'verze_aplikace', 'nazev', 'naposledy_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['naposledy_at' => 'datetime'];
    }

    public static function otisk(string $token): string
    {
        return hash('sha256', $token);
    }

    public function scopeSTokenem(Builder $dotaz, string $token): Builder
    {
        return $dotaz->where('token_otisk', self::otisk($token));
    }

    public function vlastnik(): MorphTo
    {
        return $this->morphTo();
    }
}
