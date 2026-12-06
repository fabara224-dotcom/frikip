<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Formations certifiantes : inscriptions (progression, quiz) et certificats vérifiables. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_enrollments')) {
            Schema::create('course_enrollments', function (Blueprint $t) {
                $t->id();
                $t->string('user_key', 80)->index();
                $t->string('course', 80)->index();
                $t->string('status', 20)->default('actif');        // actif | attente_paiement
                $t->string('payment_ref', 40)->nullable()->index();
                $t->text('done')->nullable();                       // leçons terminées (JSON)
                $t->unsignedTinyInteger('best_score')->nullable();  // meilleur score au quiz (%)
                $t->unsignedSmallInteger('attempts')->default(0);   // essais du jour (quiz_day)
                $t->date('quiz_day')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->timestamps();
                $t->unique(['user_key', 'course']);
            });
        }
        if (! Schema::hasTable('course_certificates')) {
            Schema::create('course_certificates', function (Blueprint $t) {
                $t->id();
                $t->string('code', 20)->unique();
                $t->string('user_key', 80)->index();
                $t->string('course', 80);
                $t->string('course_title', 200);
                $t->string('holder_name', 120);
                $t->unsignedTinyInteger('score');
                $t->timestamp('issued_at');
                $t->timestamps();
                $t->unique(['user_key', 'course']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_certificates');
        Schema::dropIfExists('course_enrollments');
    }
};
