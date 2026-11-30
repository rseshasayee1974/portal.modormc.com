<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:59:03 Asia/Calcutta (UTC+05:30)
*/

namespace App\Console\Commands;

use App\Models\Plant;
use App\Services\QC\CalibrationReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendQcCalibrationReminders extends Command
{
    protected $signature = 'qc:calibration-reminders
        {--plant= : Limit to an active plant ID}
        {--dry-run : List due equipment without creating dashboard alerts}';

    protected $description = 'Raise dashboard alerts for QC lab equipment whose calibration is expiring, expired or missing.';

    public function handle(CalibrationReminderService $service): int
    {
        $plantOption = $this->option('plant');
        if ($plantOption !== null && (!ctype_digit((string) $plantOption) || (int) $plantOption < 1)) {
            $this->error('The plant option must be a positive plant ID.');
            return self::FAILURE;
        }

        $plants = Plant::where('is_active', 1)
            ->when($plantOption, fn ($query, $id) => $query->whereKey($id))
            ->get();
        if ($plantOption && $plants->isEmpty()) {
            $this->error('The selected plant is not active or available.');
            return self::FAILURE;
        }

        $rows = [];
        $failed = false;
        foreach ($plants as $plant) {
            try {
                $result = $service->scanPlant($plant, (bool) $this->option('dry-run'));
                foreach ($result['items'] as $item) {
                    $rows[] = [$plant->id, $item['code'], $item['status'], $item['message']];
                }
            } catch (\Throwable $exception) {
                $failed = true;
                Log::error('QC calibration reminder scan failed.', ['plant_id' => $plant->id, 'exception' => $exception]);
                $this->error('Calibration scan failed for plant '.$plant->id.'. Check the application log.');
            }
        }

        $this->table(['Plant ID', 'Code', 'Status', 'Alert'], $rows);
        if ($this->option('dry-run')) {
            $this->info('Dry run only: no dashboard alerts created.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
