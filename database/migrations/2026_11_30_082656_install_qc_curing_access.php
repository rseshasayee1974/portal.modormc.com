<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:26:56 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the QC_CURING permissions (grants copied from QC_SAMPLE) and the Curing Board /
 * Curing Logs menus. InstallHardenedQcAccess is idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::run();
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules(['QC_CURING'], ['quality-curing-board', 'quality-curing-logs']);
    }
};
