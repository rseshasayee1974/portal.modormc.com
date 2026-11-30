<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:30:47 Asia/Calcutta (UTC+05:30)
*/

namespace App\Console\Commands;

use App\Models\Plant;
use App\Services\QC\Hardened\HardenedSummaryService;
use Illuminate\Console\Command;

class SendQcHardenedDigest extends Command
{
    protected $signature = 'qc:hardened-digest
        {--plant= : Limit to an active plant ID}
        {--dry-run : Show the digest without creating dashboard alerts}';

    protected $description = 'Raise one daily dashboard alert per plant for due / overdue cube sets, demoulding, curing tanks and open NCRs.';

    public function handle(HardenedSummaryService $summary): int
    {
        $plant = $this->option('plant');
        if ($plant !== null && (!ctype_digit((string) $plant) || (int) $plant < 1)) {
            $this->error('The plant option must be a positive plant ID.');
            return self::FAILURE;
        }

        $rows = [];
        foreach (Plant::where('is_active', 1)->when($plant, fn ($q, $id) => $q->whereKey($id))->get() as $row) {
            $rows[] = [$row->id, $summary->digest($row, (bool) $this->option('dry-run')) ?? 'Nothing needs attention.'];
        }
        $this->table(['Plant', 'Digest'], $rows);

        return self::SUCCESS;
    }
}
