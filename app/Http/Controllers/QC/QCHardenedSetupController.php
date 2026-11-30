<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:13:08 Asia/Calcutta (UTC+05:30)
*/

namespace App\Http\Controllers\QC;

use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Http\Controllers\Controller;
use App\Services\PlantContextService;
use App\Services\QC\Hardened\HardenedTestTypeInstaller;

/**
 * Hardened concrete testing – one-click setup of the additional hardened test types.
 */
class QCHardenedSetupController extends Controller
{
    use AuthorizesModule;

    protected string $module = 'QC_CONFIG';

    public function installTestTypes(HardenedTestTypeInstaller $installer)
    {
        $this->authorizeModule('create');
        $plantId = app(PlantContextService::class)->requirePlantId();

        $result = $installer->install($plantId);
        $created = count($result['created']);

        return redirect()->back()->with('success', $created
            ? "{$created} hardened concrete test type(s) added".($result['skipped'] ? '; '.count($result['skipped']).' already present.' : '.')
            : 'All hardened concrete test types are already set up for this plant.');
    }
}
