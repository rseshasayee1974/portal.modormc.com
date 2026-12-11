<?php
/*
Author: ragul-onemodo
Created: 2026-12-11 11:07:41 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_plants', function (Blueprint $table) {
            $table->string('bank_name')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number', 64)->nullable();
            $table->string('bank_branch')->nullable();
            $table->string('ifsc_code', 11)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mm_plants', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'ifsc_code']);
        });
    }
};
