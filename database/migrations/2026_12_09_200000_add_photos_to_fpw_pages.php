<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Photo de profil et photo de couverture des pages FootProWorld. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fpw_pages') && ! Schema::hasColumn('fpw_pages', 'avatar')) {
            Schema::table('fpw_pages', function (Blueprint $t) {
                $t->string('avatar', 255)->nullable();
                $t->string('cover', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
    }
};
