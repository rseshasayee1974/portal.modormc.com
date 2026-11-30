<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:29:24 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the Hardened Concrete Reports menu (uses the existing QC_REPORT.VIEW permission).
 */
return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::installMenus();
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules([], ['quality-hardened-reports']);
    }
};
