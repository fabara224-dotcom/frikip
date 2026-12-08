<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pages officielles FootProWorld (actu, compétitions, fan clubs non officiels) :
 * tenues par l'équipe, elles publient dans l'Actu (à la main ou automatiquement avec API-Football).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fpw_pages')) {
            Schema::create('fpw_pages', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 80)->unique();
                $t->string('name', 120);
                $t->string('kind', 20)->index();             // actu | competition | selection | club | joueur
                $t->string('description', 400)->nullable();
                $t->string('color', 9)->default('#1F7A4A');
                $t->string('country', 60)->nullable();       // pour l'onglet « mon pays » de l'Actu
                $t->string('auto', 20)->nullable();          // null (manuel) | resume | competition | equipe
                $t->string('competition', 120)->nullable();  // nom de la compétition (RealScores::COMPETITIONS…)
                $t->string('team', 120)->nullable();         // nom de l'équipe chez API-Football
                $t->boolean('active')->default(true)->index();
                $t->unsignedInteger('followers')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('fpw_page_follows')) {
            Schema::create('fpw_page_follows', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('page_id')->index();
                $t->string('user_key', 64);
                $t->timestamps();
                $t->unique(['page_id', 'user_key']);
            });
        }
        if (! Schema::hasTable('fpw_page_autoposts')) {
            Schema::create('fpw_page_autoposts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('page_id');
                $t->string('ref', 80);                       // res:api-123 | prog:2026-12-08 | table:2026-W50 | digest:2026-12-07
                $t->unsignedBigInteger('post_id')->nullable();
                $t->timestamps();
                $t->unique(['page_id', 'ref']);
            });
        }
        if (Schema::hasTable('posts') && ! Schema::hasColumn('posts', 'page_id')) {
            Schema::table('posts', function (Blueprint $t) {
                $t->unsignedBigInteger('page_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fpw_page_autoposts');
        Schema::dropIfExists('fpw_page_follows');
        Schema::dropIfExists('fpw_pages');
    }
};
