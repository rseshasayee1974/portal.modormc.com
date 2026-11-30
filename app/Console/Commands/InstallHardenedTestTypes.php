<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:12:28 Asia/Calcutta (UTC+05:30)
*/

namespace App\Console\Commands;

use App\Models\Plant;
use App\Services\QC\Hardened\HardenedTestTypeInstaller;
use Illuminate\Console\Command;

class InstallHardenedTestTypes extends Command
{
    protected $signature = 'qc:install-hardened-tests {--plant= : Plant ID (omit for every active plant)}';

    protected $description = 'Create the hardened concrete test types (flexural, split tensile, core, rebound, UPV, permeability, RCPT) for plants.';

    public function handle(HardenedTestTypeInstaller $installer): int
    {
        $plant = $this->option('plant');
        if ($plant !== null && (!ctype_digit((string) $plant) || (int) $plant < 1)) {
            $this->error('The plant option must be a positive plant ID.');
            return self::FAILURE;
        }

        $plants = Plant::where('is_active', 1)->when($plant, fn ($q, $id) => $q->whereKey($id))->get(['id', 'name']);
        if ($plant && $plants->isEmpty()) {
            $this->error('The selected plant is not active or available.');
            return self::FAILURE;
        }

        $rows = [];
        foreach ($plants as $row) {
            $result = $installer->install($row->id);
            $rows[] = [$row->id, $row->name, count($result['created']), count($result['skipped'])];
        }
        $this->table(['Plant', 'Name', 'Created', 'Already present'], $rows);

        return self::SUCCESS;
    }
}
