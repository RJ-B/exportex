<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Doplněk Mobilní aplikace (docs/mobilni-api.md) – načte ji jen MobilServiceProvider se zapnutým doplňkem:
 *
 *  - personal_access_tokens – tokeny Sanctum přihlášených v aplikaci,
 *  - zarizeni_aplikace – tokeny FCM pro push.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('zarizeni_aplikace')) {
            Schema::create('zarizeni_aplikace', function (Blueprint $table) {
                $table->id();
                $table->morphs('vlastnik');
                $table->text('token');
                $table->string('token_otisk', 64)->unique();
                $table->string('platforma', 10);
                $table->string('verze_aplikace', 30)->nullable();
                $table->string('nazev', 120)->nullable();
                $table->timestamp('naposledy_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('zarizeni_aplikace');
        Schema::dropIfExists('personal_access_tokens');
    }
};
