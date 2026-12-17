<?php

namespace Tests\Feature\Mcp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Zkušební druh obsahu pro testy nástrojů obsahu webu (šablona sama žádný nemá). */
class ZkusebniClanek extends Model
{
    protected $table = 'zkusebni_clanky';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['aktivni' => 'boolean', 'publikovano_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Jako galerie ve webech: smazaný záznam maže soubor – AI mazání to nesmí spustit.
        static::deleted(fn (self $clanek) => $clanek->foto && Storage::disk('public')->delete($clanek->foto));
    }

    public static function tabulka(): void
    {
        Schema::create('zkusebni_clanky', function (Blueprint $t) {
            $t->id();
            $t->string('nadpis');
            $t->string('slug')->nullable();
            $t->text('perex')->nullable();
            $t->text('obsah')->nullable();
            $t->string('nadpis_en')->nullable();
            $t->text('perex_en')->nullable();
            $t->string('meta_titulek')->nullable();
            $t->string('meta_popis')->nullable();
            $t->string('foto')->nullable();
            $t->string('foto_alt')->nullable();
            $t->boolean('aktivni')->default(false);
            $t->dateTime('publikovano_at')->nullable();
            $t->unsignedInteger('poradi')->default(0);
            $t->string('autor');
            $t->timestamps();
        });
    }

    /** Definice druhu pro config/mcp.php → obsah. */
    public static function druh(array $zmeny = []): array
    {
        return [
            'model' => self::class,
            'nazev' => 'Novinky',
            'titulek' => 'nadpis',
            'pole' => ['nadpis' => 160, 'perex' => 500, 'obsah' => 20000],
            'html' => ['obsah'],
            'slug' => 'slug',
            'seo' => ['titulek' => 'meta_titulek', 'popis' => 'meta_popis'],
            'fotka' => 'foto',
            'alt' => 'foto_alt',
            'slozka' => 'clanky',
            'publikace' => ['sloupec' => 'aktivni'],
            'poradi' => 'poradi',
            'preklady' => ['en' => ['nadpis' => 'nadpis_en', 'perex' => 'perex_en']],
            'hodnoty' => ['autor' => 'Redakce'],
            ...$zmeny,
        ];
    }
}
