<?php

/*
Author: ragul-onemodo
Created: 2026-12-08 14:10:52 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_concrete_grades', function (Blueprint $table) {
            $table->decimal('density_mt_per_m3', 6, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mm_concrete_grades', function (Blueprint $table) {
            $table->dropColumn('density_mt_per_m3');
        });
    }
};
