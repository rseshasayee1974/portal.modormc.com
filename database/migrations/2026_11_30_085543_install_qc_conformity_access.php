<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:55:43 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds QC_CONFORMITY.VIEW (granted to roles holding QC_TEST.VIEW) and the IS 456 Conformity menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::run();
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules(['QC_CONFORMITY'], ['quality-conformity']);
    }
};
