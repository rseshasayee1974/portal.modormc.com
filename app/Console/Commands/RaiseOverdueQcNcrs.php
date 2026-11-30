<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 09:01:18 Asia/Calcutta (UTC+05:30)
*/

namespace App\Console\Commands;

use App\Models\QC\QcTestSet;
use App\Services\QC\NonConformanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class RaiseOverdueQcNcrs extends Command
{
    protected $signature = 'qc:overdue-ncr
        {--plant= : Limit to one plant ID}
        {--dry-run : List overdue sets without raising NCRs}';

    protected $description = 'Raise a non-conformance report for each cube set still untested well past its due date.';

    public function handle(NonConformanceService $ncrs): int
    {
        $plant = $this->option('plant');
        if ($plant !== null && (!ctype_digit((string) $plant) || (int) $plant < 1)) {
            $this->error('The plant option must be a positive plant ID.');
            return self::FAILURE;
        }

        $graceDays = max(0, (int) config('qc_hardened.overdue_ncr_after_days', 2));
        $today = Carbon::today();
        $cutoff = $today->copy()->subDays($graceDays)->toDateString();
        $earliest = $today->copy()->subDays(max($graceDays, (int) config('qc_hardened.overdue_ncr_lookback_days', 30)))->toDateString();

        $rows = [];
        $raised = 0;
        QcTestSet::query()
            ->where('status', 'pending')
            ->whereNotNull('scheduled_testing_date')
            ->whereDate('scheduled_testing_date', '<', $cutoff)
            ->whereDate('scheduled_testing_date', '>=', $earliest)
            ->whereHas('test', fn ($q) => $q->where('overall_status', 'pending')
                ->when($plant, fn ($q, $id) => $q->where('plant_id', $id)))
            ->with(['test.sample', 'test.testType'])
            ->orderBy('id')
            ->chunkById(200, function ($sets) use ($ncrs, $today, &$rows, &$raised) {
                foreach ($sets as $set) {
                    $days = (int) Carbon::parse($set->scheduled_testing_date)->startOfDay()->diffInDays($today);
                    $ncr = $this->option('dry-run') ? null : $ncrs->raiseOverdue($set, $days);
                    $raised += $ncr ? 1 : 0;
                    $rows[] = [$set->test?->plant_id, $set->test?->test_no, Carbon::parse($set->scheduled_testing_date)->toDateString(), $days, $ncr?->ncr_no ?? ($this->option('dry-run') ? '(dry run)' : 'already raised')];
                }
            });

        $this->table(['Plant', 'Test', 'Due', 'Days overdue', 'NCR'], $rows);
        $this->info("{$raised} NCR(s) raised.");

        return self::SUCCESS;
    }
}
