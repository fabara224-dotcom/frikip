<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Brouillons préparés par l'IA pour les pages FootProWorld : validés par l'équipe, puis publiés au fil des heures. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fpw_page_drafts')) {
            Schema::create('fpw_page_drafts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('page_id')->index();
                $t->string('kind', 20)->default('debat');          // quiz | sondage | debat | savais | conseil | defi
                $t->text('body');
                $t->string('status', 12)->default('brouillon')->index(); // brouillon | valide | publie | rejete
                $t->unsignedBigInteger('post_id')->nullable();
                $t->timestamp('validated_at')->nullable();
                $t->timestamp('published_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fpw_page_drafts');
    }
};
