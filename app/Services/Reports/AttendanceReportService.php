<?php

/*
Author: Cipher
Created: 2026-10-27 15:37:34 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\Reports;

use App\Models\Attendance;
use App\Services\PlantContextService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AttendanceReportService implements ReportServiceInterface
{
    public const STATUSES = ['present', 'absent', 'half_day', 'leave', 'holiday', 'weekoff', 'on_duty'];

    public const COLUMNS = [
        'date' => 'Date', 'employee_code' => 'Employee Code', 'employee_name' => 'Employee',
        'department' => 'Department', 'status_label' => 'Status',
        'check_in' => 'Check In', 'check_out' => 'Check Out', 'worked_hours' => 'Worked Hours',
        'overtime_hours' => 'Overtime Hours', 'late_hours' => 'Late Hours', 'source' => 'Source', 'notes' => 'Notes',
    ];

    public function __construct(private readonly PlantContextService $ctx) {}

    public function generate(array $params): array
    {
        $filters = Validator::make($params, [
            'attendance_view' => 'nullable|in:daily,consolidated',
            'start' => 'nullable|date', 'end' => 'nullable|date|after_or_equal:start',
            'employee_id' => 'nullable|integer|min:1', 'attendance_status' => ['nullable', Rule::in(self::STATUSES)],
        ])->validate();
        $plant = $this->ctx->requirePlantId();
        $query = Attendance::withoutGlobalScope('plant_id')->where('plant_id', $plant)
            ->whereHas('personnel', fn ($q) => $q->withoutGlobalScope('plant_id')
                ->where(fn ($scope) => $scope->where('plant_id', $plant)->orWhereNull('plant_id'))
                ->where('employment_type', 'permanent'))
            ->with(['personnel' => fn ($q) => $q->withoutGlobalScope('plant_id')->with('department')]);
        if (!empty($filters['start'])) $query->whereDate('attendance_date', '>=', Carbon::parse($filters['start'])->toDateString());
        if (!empty($filters['end'])) $query->whereDate('attendance_date', '<=', Carbon::parse($filters['end'])->toDateString());
        if (!empty($filters['employee_id'])) $query->where('personnel_id', $filters['employee_id']);
        if (!empty($filters['attendance_status'])) $query->where('status', $filters['attendance_status']);
        if (($filters['attendance_view'] ?? 'daily') === 'consolidated') {
            return $this->consolidated($query);
        }
        $records = $query->orderBy('attendance_date')->orderBy('personnel_id')->orderBy('id')->get();
        $rows = $records->map(fn ($record) => [
            'id' => $record->id, 'date' => $record->attendance_date->format('Y-m-d'),
            'employee_code' => $record->personnel->employee_code ?: 'EMP-'.$record->personnel_id,
            'employee_name' => trim($record->personnel->first_name.' '.$record->personnel->last_name),
            'department' => $record->personnel->department?->name ?? '—',
            'status' => $record->status, 'status_label' => ucwords(str_replace('_', ' ', $record->status)),
            'check_in' => $record->check_in?->format('h:i A') ?? '—',
            'check_out' => $record->check_out?->format('h:i A') ?? '—',
            'worked_hours' => (float) ($record->worked_hours ?? 0), 'overtime_hours' => (float) ($record->overtime_hours ?? 0),
            'late_hours' => (float) ($record->late_hours ?? 0), 'source' => $record->source ?? '—', 'notes' => $record->notes ?? '',
        ])->values();
        return [
            'transactions' => $rows, 'columns' => self::COLUMNS, 'total_records' => $rows->count(),
            'total_employees' => $records->pluck('personnel_id')->unique()->count(),
            'status_counts' => array_replace(array_fill_keys(self::STATUSES, 0), $records->countBy('status')->all()),
            'totals' => [
                'worked_hours' => round($rows->sum('worked_hours'), 2),
                'overtime_hours' => round($rows->sum('overtime_hours'), 2), 'late_hours' => round($rows->sum('late_hours'), 2),
            ],
        ];
    }

    private function consolidated(Builder $query): array
    {
        $columns = array_intersect_key(self::COLUMNS, array_flip(['employee_code', 'employee_name', 'department']));
        $columns['recorded_days'] = 'Recorded Days';
        $query->select('personnel_id')->selectRaw('COUNT(*) AS recorded_days');
        foreach (self::STATUSES as $status) {
            $columns[$status] = ucwords(str_replace('_', ' ', $status));
            $query->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS {$status}_days", [$status]);
        }
        $hours = ['worked_hours', 'overtime_hours', 'late_hours'];
        foreach ($hours as $field) {
            $columns[$field] = self::COLUMNS[$field];
            $query->selectRaw("SUM($field) AS $field");
        }

        $rows = $query->groupBy('personnel_id')->orderBy('personnel_id')->get()->map(function ($record) use ($hours) {
            $employee = $record->personnel;
            $row = [
                'id' => $record->personnel_id,
                'employee_code' => $employee->employee_code ?: 'EMP-'.$record->personnel_id,
                'employee_name' => trim($employee->first_name.' '.$employee->last_name),
                'department' => $employee->department?->name ?? '—',
                'recorded_days' => (int) $record->recorded_days,
            ];
            foreach (self::STATUSES as $status) {
                $row[$status] = (int) $record->getAttribute($status.'_days');
            }
            foreach ($hours as $field) {
                $row[$field] = (float) $record->$field;
            }
            return $row;
        });

        $counts = [];
        foreach (self::STATUSES as $status) {
            $counts[$status] = $rows->sum($status);
        }
        $totals = ['recorded_days' => $rows->sum('recorded_days')] + $counts;
        foreach ($hours as $field) {
            $totals[$field] = round($rows->sum($field), 2);
        }
        return [
            'report_title' => 'Consolidated Attendance Report',
            'transactions' => $rows, 'columns' => $columns, 'total_employees' => $rows->count(),
            'total_records' => $totals['recorded_days'], 'status_counts' => $counts, 'totals' => $totals,
        ];
    }

    public function targetName(array $params): string
    {
        return ($params['attendance_view'] ?? 'daily') === 'consolidated' ? 'Consolidated Attendance Report' : 'Attendance Report';
    }
}
