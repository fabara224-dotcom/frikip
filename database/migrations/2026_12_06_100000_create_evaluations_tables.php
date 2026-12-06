<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Évaluations publiques (joueurs, clubs, académies) et demandes d'accompagnement des structures. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('evaluations')) {
            Schema::create('evaluations', function (Blueprint $t) {
                $t->id();
                $t->string('code', 20)->unique();                 // référence publique
                $t->string('type', 12);                           // joueur | club | academie
                $t->string('subject_id', 80)->index();            // id du joueur ou slug du club
                $t->string('subject_name', 160);
                $t->string('owner_key', 80)->index();
                $t->text('answers');                              // JSON
                $t->text('evidence')->nullable();                 // JSON : photos (privées) et liens
                $t->text('context')->nullable();                  // JSON : données du site au moment de l'évaluation
                $t->text('result');                               // JSON : critères, preuves, alertes…
                $t->unsignedTinyInteger('score');
                $t->unsignedTinyInteger('confidence');
                $t->string('proof', 12);                          // declare | justifie | verifie
                $t->unsignedSmallInteger('flags')->default(0);
                $t->boolean('public')->default(false);
                $t->string('guardian_name', 120)->nullable();     // accord parental (mineur)
                $t->string('status', 12)->default('active');      // active | retiree
                $t->string('withdrawn_reason', 300)->nullable();
                $t->string('model', 30)->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamps();
                $t->index(['type', 'public', 'status', 'score']);
            });
        }
        if (! Schema::hasTable('support_requests')) {
            Schema::create('support_requests', function (Blueprint $t) {
                $t->id();
                $t->string('reference', 20)->unique();
                $t->string('user_key', 80)->nullable()->index();
                $t->string('formula', 20);                        // diagnostic | accompagnement | partenaire | devis
                $t->string('structure_name', 160);
                $t->string('structure_type', 12);
                $t->string('city', 80)->nullable();
                $t->string('contact_name', 120);
                $t->string('phone', 30);
                $t->string('email', 160)->nullable();
                $t->unsignedSmallInteger('players')->nullable();
                $t->text('needs');
                $t->string('status', 20)->default('nouvelle');    // nouvelle | contactee | en_cours | terminee
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_requests');
        Schema::dropIfExists('evaluations');
    }
};
