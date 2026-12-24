<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rubriques facultatives du CV (parcours scolaire, stages, certifications…) et la liste
 * des rubriques cochées pour paraître sur le CV (null : les rubriques habituelles).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->json('rubriques')->nullable()->after('interets');
            $table->json('rubriques_actives')->nullable()->after('rubriques');
        });
    }

    public function down(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->dropColumn(['rubriques', 'rubriques_actives']);
        });
    }
};
