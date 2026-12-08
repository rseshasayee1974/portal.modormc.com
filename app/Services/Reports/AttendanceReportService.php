<?php

/*
Author: Cipher
Created: 2026-10-27 15:37:34 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\Reports;

use App\Models\Attendance;
use App\Models\Plant;
use App\Models\Personnel;
use App\Services\PdfLogo;
use App\Services\PlantContextService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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
            'start' => 'nullable|date', 'end' => 'nullable|date|after_or_equal:start',
            'employee_id' => 'nullable|integer|min:1', 'attendance_status' => ['nullable', Rule::in(self::STATUSES)],
        ])->validate();
        $plant = $this->ctx->requirePlantId();
        $reportPlant = Plant::find($plant);
        $logo = PdfLogo::dataUri($reportPlant?->logo_path) ?? PdfLogo::dataUri($reportPlant?->entity?->logo_file)
            ?? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('assets/modormc_logo_v1.png')));
        $generatedAt = now(Attendance::TIMEZONE)->format('d M Y, h:i A T');
        $branding = [
            'logo' => $logo,
            'footer' => 'Powered by '.($reportPlant?->name ?: 'ModoRMC').' | Generated on '.$generatedAt,
        ];
        $query = Attendance::withoutGlobalScope('plant_id')->where('plant_id', $plant)
            ->whereHas('personnel', fn ($q) => $q->withoutGlobalScope('plant_id')
                ->where(fn ($scope) => $scope->where('plant_id', $plant)->orWhereNull('plant_id'))
                ->where('employment_type', 'permanent'))
            ->with(['personnel' => fn ($q) => $q->withoutGlobalScope('plant_id')->with('department')]);
        if (!empty($filters['start'])) $query->whereDate('attendance_date', '>=', Carbon::parse($filters['start'])->toDateString());
        if (!empty($filters['end'])) $query->whereDate('attendance_date', '<=', Carbon::parse($filters['end'])->toDateString());
        if (!empty($filters['employee_id'])) $query->where('personnel_id', $filters['employee_id']);
        if (!empty($filters['attendance_status'])) $query->where('status', $filters['attendance_status']);
        $weekOffEmployees = $this->unmarkedSundays($plant, $reportPlant?->entity_id, $filters);
        if (empty($filters['employee_id'])) {
            return $branding + $this->consolidated($query, $weekOffEmployees);
        }
        $records = $query->orderBy('attendance_date')->orderBy('personnel_id')->orderBy('id')->get();
        $rows = $records->map(fn ($record) => [
            'id' => $record->id, 'date' => $record->attendance_date->format('Y-m-d'),
            ...$this->employeeFields($record->personnel),
            'status' => $record->status, 'status_label' => ucwords(str_replace('_', ' ', $record->status)),
            'check_in' => $record->check_in?->format('h:i A') ?? '—',
            'check_out' => $record->check_out?->format('h:i A') ?? '—',
            'worked_hours' => (float) ($record->worked_hours ?? 0), 'overtime_hours' => (float) ($record->overtime_hours ?? 0),
            'late_hours' => (float) ($record->late_hours ?? 0), 'source' => $record->source ?? '—', 'notes' => $record->notes ?? '',
        ])->values();
        $employee = $weekOffEmployees->get($filters['employee_id']);
        if ($employee) {
            foreach ($employee->unmarked_sunday_dates as $date) {
                $rows->push([
                    'id' => "weekoff-{$employee->id}-$date", 'date' => $date,
                    ...$this->employeeFields($employee),
                    'status' => 'weekoff', 'status_label' => 'Paid Week Off',
                    'check_in' => '', 'check_out' => '',
                    'worked_hours' => 0, 'overtime_hours' => 0, 'late_hours' => 0,
                    'source' => 'Automatic', 'notes' => '',
                ]);
            }
            $rows = $rows->sortBy('date')->values();
        }
        $counts = array_replace(array_fill_keys(self::STATUSES, 0), $rows->countBy('status')->all());
        $totals = [];
        foreach (['worked_hours', 'overtime_hours', 'late_hours'] as $field) {
            $totals[$field] = round($rows->sum($field), 2);
        }
        $summaryColumns = ['recorded_days' => 'Recorded Days'] + $this->statusColumns() + array_intersect_key(self::COLUMNS, $totals);
        return [
            'report_title' => 'Employee Attendance Report',
            ...$branding,
            'period_summary' => [
                'columns' => $summaryColumns,
                'values' => ['recorded_days' => $records->count()] + $counts + $totals,
            ],
            'transactions' => $rows, 'columns' => self::COLUMNS, 'total_records' => $records->count(),
            'total_employees' => ($records->isNotEmpty() || $weekOffEmployees->isNotEmpty()) ? 1 : 0,
            'status_counts' => $counts, 'totals' => $totals,
        ];
    }

    private function unmarkedSundays(int $plant, ?int $entity, array $filters): Collection
    {
        if (empty($filters['start']) || empty($filters['end']) || ($filters['attendance_status'] ?? 'weekoff') !== 'weekoff') {
            return collect();
        }
        $first = Carbon::parse($filters['start'])->startOfDay();
        if (!$first->isSunday()) $first->next(Carbon::SUNDAY);
        $end = Carbon::parse($filters['end'])->startOfDay();
        if ($first->gt($end)) return collect();

        $sundays = [];
        for ($day = $first->copy(); $day->lte($end); $day->addWeek()) {
            $sundays[] = $day->toDateString();
        }
        $employees = Personnel::withoutGlobalScope('plant_id')->permanent()
            ->where(fn ($q) => $q->where('plant_id', $plant)->when($entity,
                fn ($scope) => $scope->orWhere(fn ($shared) => $shared->whereNull('plant_id')->where('entity_id', $entity))))
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $end))
            ->where(fn ($q) => $q->whereDate('exit_date', '>=', $first)
                ->orWhere(fn ($active) => $active->whereNull('exit_date')->where('status', 'active')))
            ->with(['department', 'attendances' => fn ($q) => $q->where('plant_id', $plant)
                ->whereIn('attendance_date', $sundays)->select('personnel_id', 'attendance_date')])
            ->get();
        foreach ($employees as $employee) {
            $marked = $employee->attendances->mapWithKeys(fn ($row) => [$row->attendance_date->toDateString() => true]);
            $joined = $employee->joining_date?->toDateString();
            $exited = $employee->exit_date?->toDateString();
            $dates = array_filter($sundays, fn ($day) =>
                (!$joined || $joined <= $day) && (!$exited || $day <= $exited) && !$marked->has($day));
            $employee->unmarked_sundays = count($dates);
            if (!empty($filters['employee_id'])) $employee->unmarked_sunday_dates = $dates;
        }
        return $employees->filter(fn ($employee) => $employee->unmarked_sundays > 0)->keyBy('id');
    }

    private function consolidated(Builder $query, Collection $weekOffEmployees): array
    {
        $columns = array_intersect_key(self::COLUMNS, array_flip(['employee_code', 'employee_name', 'department']));
        $columns['recorded_days'] = 'Recorded Days';
        $query->select('personnel_id')->selectRaw('COUNT(*) AS recorded_days');
        $columns += $this->statusColumns();
        foreach (self::STATUSES as $status) {
            $query->selectRaw("SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS {$status}_days", [$status]);
        }
        $hours = ['worked_hours', 'overtime_hours', 'late_hours'];
        foreach ($hours as $field) {
            $columns[$field] = self::COLUMNS[$field];
            $query->selectRaw("SUM($field) AS $field");
        }

        $records = $query->groupBy('personnel_id')->get()->keyBy('personnel_id');
        $employees = $records->map(fn ($record) => $record->personnel)->toBase()->union($weekOffEmployees);
        $rows = $employees->sortKeys()->map(function ($employee) use ($records, $weekOffEmployees, $hours) {
            $record = $records->get($employee->id);
            $row = [
                'id' => $employee->id,
                ...$this->employeeFields($employee),
                'recorded_days' => (int) $record?->recorded_days,
            ];
            foreach (self::STATUSES as $status) {
                $row[$status] = (int) $record?->getAttribute($status.'_days');
            }
            $row['weekoff'] += $weekOffEmployees->get($employee->id)?->unmarked_sundays ?? 0;
            foreach ($hours as $field) {
                $row[$field] = (float) $record?->$field;
            }
            return $row;
        })->values();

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

    private function employeeFields(Personnel $employee): array
    {
        return [
            'employee_code' => $employee->employee_code ?: 'EMP-'.$employee->id,
            'employee_name' => trim($employee->first_name.' '.$employee->last_name),
            'department' => $employee->department?->name ?? '—',
        ];
    }

    private function statusColumns(): array
    {
        $columns = array_combine(self::STATUSES, array_map(fn ($status) => ucwords(str_replace('_', ' ', $status)), self::STATUSES));
        $columns['weekoff'] = 'Paid Week Off';
        return $columns;
    }

    public function targetName(array $params): string
    {
        return empty($params['employee_id']) ? 'Consolidated Attendance Report' : 'Employee Attendance Report';
    }
}
