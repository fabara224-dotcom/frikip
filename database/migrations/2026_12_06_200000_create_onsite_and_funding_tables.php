<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Évaluations sur place (évaluateurs agréés, missions) et collectes de fonds pour les terrains.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('evaluators')) {
            Schema::create('evaluators', function (Blueprint $t) {
                $t->id();
                $t->string('user_key', 80)->unique();         // compte membre de l'évaluateur
                $t->string('name', 120);
                $t->string('title', 160)->nullable();         // ex. « Licence CAF B – préparateur physique »
                $t->string('country', 60)->nullable();
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('evaluation_missions')) {
            Schema::create('evaluation_missions', function (Blueprint $t) {
                $t->id();
                $t->string('reference', 20)->unique();
                $t->string('requester_key', 80)->nullable()->index();
                $t->string('structure_name', 160);
                $t->string('structure_type', 12);
                $t->string('country', 60);
                $t->string('city', 80);
                $t->unsignedSmallInteger('players');
                $t->string('dates', 120)->nullable();         // période souhaitée
                $t->string('contact_name', 120);
                $t->string('phone', 30);
                $t->string('email', 160)->nullable();
                $t->text('needs')->nullable();
                $t->string('status', 20)->default('demande'); // demande | devis | confirmee | realisee | annulee
                $t->unsignedBigInteger('quote')->nullable();  // montant du devis (service, hors voyage)
                $t->string('evaluator_ids', 200)->nullable(); // évaluateurs affectés (ids séparés par des virgules)
                $t->text('admin_notes')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('evaluations') && ! Schema::hasColumn('evaluations', 'evaluator_id')) {
            Schema::table('evaluations', function (Blueprint $t) {
                $t->unsignedBigInteger('evaluator_id')->nullable()->index();
                $t->unsignedBigInteger('mission_id')->nullable()->index();
            });
        }

        if (! Schema::hasTable('fund_projects')) {
            Schema::create('fund_projects', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 100)->unique();
                $t->string('title', 160);
                $t->string('kind', 30);                       // terrain_synthetique | stade | eclairage | vestiaires | autre
                $t->string('country', 60);
                $t->string('city', 100);
                $t->string('partner', 160)->nullable();       // club, mairie, école… qui gère le terrain
                $t->string('summary', 300);
                $t->text('description');                      // Markdown
                $t->text('budget')->nullable();               // JSON : [[poste, montant], …]
                $t->unsignedBigInteger('goal');
                $t->string('currency', 3)->default('GNF');
                $t->unsignedInteger('beneficiaries')->nullable(); // jeunes concernés
                $t->string('cover', 300)->nullable();
                $t->string('verified_note', 300)->nullable(); // ce que l'équipe a vérifié (visite, documents…)
                $t->string('status', 20)->default('brouillon'); // brouillon | collecte | finance | travaux | livre
                $t->date('deadline')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('fund_donations')) {
            Schema::create('fund_donations', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('project_id')->index();
                $t->string('payment_ref', 40)->nullable()->index();
                $t->string('donor_key', 80)->nullable()->index();
                $t->string('donor_name', 120)->nullable();
                $t->boolean('anonymous')->default(false);
                $t->string('message', 300)->nullable();
                $t->unsignedBigInteger('amount');
                $t->string('currency', 3)->default('GNF');
                $t->string('status', 12)->default('pending'); // pending | accepted
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('fund_updates')) {
            Schema::create('fund_updates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('project_id')->index();
                $t->string('title', 160);
                $t->text('body');
                $t->unsignedBigInteger('spent')->nullable();  // dépense justifiée par cette nouvelle
                $t->string('image', 300)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('fund_proposals')) {
            Schema::create('fund_proposals', function (Blueprint $t) {
                $t->id();
                $t->string('reference', 20)->unique();
                $t->string('user_key', 80)->nullable();
                $t->string('kind', 30);
                $t->string('country', 60);
                $t->string('city', 100);
                $t->string('site_name', 160);                 // nom du terrain / quartier
                $t->string('owner', 160);                     // propriétaire ou gestionnaire du terrain
                $t->unsignedInteger('youths')->nullable();
                $t->string('contact_name', 120);
                $t->string('phone', 30);
                $t->string('email', 160)->nullable();
                $t->text('description');
                $t->string('status', 20)->default('nouvelle'); // nouvelle | etude | retenue | refusee
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['fund_proposals', 'fund_updates', 'fund_donations', 'fund_projects', 'evaluation_missions', 'evaluators'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('evaluations', 'evaluator_id')) {
            Schema::table('evaluations', fn (Blueprint $t) => $t->dropColumn(['evaluator_id', 'mission_id']));
        }
    }
};
