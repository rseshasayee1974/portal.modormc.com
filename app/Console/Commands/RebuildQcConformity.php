<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 08:55:43 Asia/Calcutta (UTC+05:30)
*/

namespace App\Console\Commands;

use App\Services\QC\ConformityEvaluationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildQcConformity extends Command
{
    protected $signature = 'qc:conformity-rebuild {--plant= : Limit to one plant ID}';

    protected $description = 'Recompute IS 456 conformity groups and grade standard deviations from existing test results.';

    public function handle(ConformityEvaluationService $conformity): int
    {
        $plant = $this->option('plant');
        if ($plant !== null && (!ctype_digit((string) $plant) || (int) $plant < 1)) {
            $this->error('The plant option must be a positive plant ID.');
            return self::FAILURE;
        }

        $pairs = DB::table('mm_qc_tests as t')
            ->join('mm_qc_samples as m', 'm.id', '=', 't.sample_id')
            ->whereNull('t.deleted_at')->whereNull('m.deleted_at')
            ->whereNotNull('m.concrete_grade_id')
            ->where('t.age_days', $conformity->acceptanceAge())
            ->when($plant, fn ($q, $id) => $q->where('t.plant_id', $id))
            ->select('t.plant_id', 'm.concrete_grade_id')
            ->distinct()
            ->get();

        $rows = [];
        foreach ($pairs as $pair) {
            $conformity->rebuild((int) $pair->plant_id, (int) $pair->concrete_grade_id);
            $groups = DB::table('mm_qc_conformity_groups')->where('plant_id', $pair->plant_id)
                ->where('concrete_grade_id', $pair->concrete_grade_id)->whereNull('deleted_at')
                ->selectRaw("SUM(status = 'pass') as pass, SUM(status = 'fail') as fail, SUM(status = 'open') as open")
                ->first();
            $rows[] = [$pair->plant_id, $pair->concrete_grade_id, (int) $groups->pass, (int) $groups->fail, (int) $groups->open];
        }

        $this->table(['Plant', 'Grade ID', 'Groups passed', 'Groups failed', 'Open'], $rows);
        $this->info(count($rows).' plant / grade combination(s) rebuilt.');

        return self::SUCCESS;
    }
}
