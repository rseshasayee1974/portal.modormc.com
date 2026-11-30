<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:56:24 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        InstallHardenedQcAccess::run();
    }

    public function down(): void
    {
        InstallHardenedQcAccess::uninstallModules(['QC_EQUIPMENT'], ['quality-lab-equipment']);
    }
};
