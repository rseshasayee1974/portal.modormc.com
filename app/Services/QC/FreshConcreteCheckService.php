<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 12:44:02 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use App\Models\QC\QcSample;

/**
 * Checks the fresh concrete readings recorded at sampling against the limits in
 * config('qc_hardened.fresh_concrete'). Readings that were not entered are "not_checked",
 * never "pass", so an empty field is not mistaken for an acceptable one.
 */
class FreshConcreteCheckService
{
    /**
     * @return array{status: string, checks: list<array{key: string, label: string, value: ?float, unit: string, limit: string, status: string}>}
     */
    public function evaluate(QcSample|array $sample): array
    {
        $get = fn (string $key) => is_array($sample) ? ($sample[$key] ?? null) : $sample->{$key};
        $num = fn ($v) => $v === null || $v === '' ? null : (float) $v;
        $limits = $get('criteria_snapshot')['fresh_concrete'] ?? config('qc_hardened.fresh_concrete');

        $slump = $num($get('slump_mm'));
        $specified = $num($get('specified_slump_mm'));
        $tolerance = (float) $limits['slump_tolerance_mm'];
        $temperature = $num($get('concrete_temp_c'));
        $density = $num($get('fresh_density_kg_m3'));
        $air = $num($get('air_content_pct'));
        $entrained = (bool) $get('air_entrained');

        $checks = [
            [
                'key' => 'slump', 'label' => 'Slump', 'value' => $slump, 'unit' => 'mm',
                'limit' => $specified !== null ? sprintf('%s ± %s mm', $this->n($specified), $this->n($tolerance)) : 'Enter the specified slump to check',
                'status' => $slump === null || $specified === null ? 'not_checked'
                    : (abs($slump - $specified) <= $tolerance + 1e-9 ? 'pass' : 'fail'),
            ],
            [
                'key' => 'temperature', 'label' => 'Concrete temperature', 'value' => $temperature, 'unit' => '°C',
                'limit' => '≤ '.$this->n($limits['max_concrete_temp_c']).' °C',
                'status' => $temperature === null ? 'not_checked'
                    : ($temperature <= (float) $limits['max_concrete_temp_c'] + 1e-9 ? 'pass' : 'fail'),
            ],
            [
                'key' => 'density', 'label' => 'Wet density', 'value' => $density, 'unit' => 'kg/m³',
                'limit' => $this->n($limits['density_kg_m3']['min']).'–'.$this->n($limits['density_kg_m3']['max']).' kg/m³',
                'status' => $density === null ? 'not_checked'
                    : ($density >= (float) $limits['density_kg_m3']['min'] - 1e-9 && $density <= (float) $limits['density_kg_m3']['max'] + 1e-9 ? 'pass' : 'fail'),
            ],
            [
                'key' => 'air', 'label' => $entrained ? 'Air content (air-entrained)' : 'Air content', 'value' => $air, 'unit' => '%',
                'limit' => $entrained
                    ? $this->n($limits['air_entrained_pct']['min']).'–'.$this->n($limits['air_entrained_pct']['max']).' %'
                    : '≤ '.$this->n($limits['max_air_pct']).' %',
                'status' => $air === null ? 'not_checked'
                    : ($entrained
                        ? ($air >= (float) $limits['air_entrained_pct']['min'] - 1e-9 && $air <= (float) $limits['air_entrained_pct']['max'] + 1e-9 ? 'pass' : 'fail')
                        : ($air <= (float) $limits['max_air_pct'] + 1e-9 ? 'pass' : 'fail')),
            ],
        ];

        $statuses = array_column($checks, 'status');
        $overall = in_array('fail', $statuses, true) ? 'fail'
            : (in_array('pass', $statuses, true) ? (in_array('not_checked', $statuses, true) ? 'partial' : 'pass') : 'not_checked');

        return ['status' => $overall, 'checks' => $checks];
    }

    private function n($value): string
    {
        $value = (float) $value;

        return floor($value) === $value ? (string) (int) $value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
