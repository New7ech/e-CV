<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            // Jeton remis par le service de paiement à l'ouverture du paiement,
            // nécessaire pour lui demander ensuite où en est le paiement.
            $table->text('jeton')->nullable()->after('reference_externe');
        });
    }

    public function down(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropColumn('jeton');
        });
    }
};
