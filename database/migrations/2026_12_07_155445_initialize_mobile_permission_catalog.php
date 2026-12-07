<?php
/*
Author: ragul-onemodo
Created: 2026-12-07 15:54:45 Asia/Calcutta (UTC+05:30)
*/

use Database\Seeders\MobilePermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            if (DB::table('mm_mobile_permissions')->doesntExist()) {
                (new MobilePermissionCatalogSeeder())->run();
            }
        });
    }

    public function down(): void
    {
        // Catalog entries may already be referenced by plant-specific grants.
    }
};
