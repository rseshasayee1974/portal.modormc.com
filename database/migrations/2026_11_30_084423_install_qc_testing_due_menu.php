<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:44:23 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the Testing Due Board menu (uses the existing QC_TEST.VIEW permission).
 */
return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::installMenus();
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules([], ['quality-testing-due']);
    }
};
