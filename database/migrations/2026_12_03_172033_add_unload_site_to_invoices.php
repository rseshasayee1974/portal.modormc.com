<?php
/*
Author: ragul-onemodo
Created: 2026-12-03 17:20:33 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mm_invoices', function (Blueprint $table) {
            $table->foreignId('unload_site_id')->nullable()->constrained('mm_sites')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mm_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unload_site_id');
        });
    }
};
