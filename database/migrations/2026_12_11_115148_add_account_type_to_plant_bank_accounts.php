<?php
/*
Author: ragul-onemodo
Created: 2026-12-11 11:51:48 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_plant_bank_accounts', function (Blueprint $table) {
            $table->foreignId('account_type')->nullable()->constrained('mm_bank_account_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mm_plant_bank_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_type');
        });
    }
};
