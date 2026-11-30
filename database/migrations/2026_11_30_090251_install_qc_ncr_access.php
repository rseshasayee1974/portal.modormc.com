<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:02:51 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds QC_NCR.VIEW / CREATE / UPDATE / CLOSE (grants copied from QC_TEST.VIEW / CREATE / UPDATE /
 * APPROVE) and the Non-conformance (NCR) menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::run();
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules(['QC_NCR'], ['quality-ncr']);
    }
};
