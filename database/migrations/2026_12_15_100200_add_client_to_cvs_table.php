<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chaque CV appartient à une fiche client. Les CV créés avant les comptes
     * restent sans client et ne sont visibles que par le secrétariat.
     */
    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('client_id')->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('client_edits_count')->default(0)->after('template');
        });
    }

    public function down(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('client_id');
            $table->dropColumn('client_edits_count');
        });
    }
};
