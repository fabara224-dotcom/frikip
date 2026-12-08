<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Internationaux à l'étranger : ce que font, match après match, les joueurs des sélections suivies
 * (titulaire ou entré en jeu, buts, passes décisives, cartons), relevé par le robot des pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fpw_abroad_stats')) {
            Schema::create('fpw_abroad_stats', function (Blueprint $t) {
                $t->id();
                $t->string('nation', 2)->index();            // code du pays (GN, SN…)
                $t->unsignedBigInteger('player_id');         // identifiant API-Football
                $t->string('player_name', 120);
                $t->string('fixture_id', 20);
                $t->date('played_on')->index();
                $t->string('team', 120)->nullable();
                $t->string('competition', 120)->nullable();
                $t->boolean('started')->default(false);
                $t->boolean('came_on')->default(false);
                $t->unsignedTinyInteger('goals')->default(0);
                $t->unsignedTinyInteger('assists')->default(0);
                $t->unsignedTinyInteger('yellow')->default(0);
                $t->unsignedTinyInteger('red')->default(0);
                $t->timestamps();
                $t->unique(['player_id', 'fixture_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fpw_abroad_stats');
    }
};
