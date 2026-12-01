<?php

/*
Author: ragul-onemodo
Created: 2026-12-01 15:58:46 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::installMenus(['quality-raw-material-sample']);
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules([], ['quality-raw-material-sample']);
    }
};
