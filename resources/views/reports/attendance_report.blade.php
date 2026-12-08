<!--
Author: Cipher
Created: 2026-10-27 15:37:34 Asia/Calcutta (UTC+05:30)
-->
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report_title ?? 'Attendance Report' }}</title>
    <style>
        {!! $css ?? $report_css ?? file_get_contents(public_path('css/reports/report_pdf.css')) !!}
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { overflow-wrap: break-word; }
    </style>
</head>
<body>
@php
    $reportBrand ??= \App\Services\PrintBrandHeader::resolve(get_defined_vars());
    $reportBrand['logo'] = $logo ?? $reportBrand['logo'];
@endphp
@include('pdfs.partials._brand_header', ['reportBrand' => $reportBrand])
<div class="statement-title-container">
    <h2 class="statement-title">{{ $report_title ?? 'Attendance Report' }}</h2>
    <p class="statement-period">Period: {{ $start ?? '' }} to {{ $end ?? '' }}</p>
</div>
@isset($period_summary)
<h3>Consolidated attendance</h3>
<table class="data-table">
    <thead><tr>@foreach($period_summary['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
    <tbody><tr>@foreach($period_summary['columns'] as $field => $label)<td>{{ $period_summary['values'][$field] }}</td>@endforeach</tr></tbody>
</table>
<h3>Daily attendance</h3>
@endisset
<table class="data-table">
    <thead><tr><th>#</th>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse($transactions as $row)
        <tr><td>{{ $loop->iteration }}</td>
        @foreach($columns as $field => $label)
            <td class="{{ str_ends_with($field, '_hours') ? 'text-right' : '' }}">{{ $row[$field] ?? '—' }}</td>
        @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($columns) + 1 }}">No attendance records match the selected filters.</td></tr>
    @endforelse
    <tr class="total-row"><td>Total</td>@foreach($columns as $field => $label)<td class="text-right">{{ isset($totals[$field]) ? number_format($totals[$field], str_ends_with($field, '_hours') ? 2 : 0) : '' }}</td>@endforeach</tr>
    </tbody>
</table>
<div style="margin-top:8px; padding:6px; background-color:#f1f5f9; color:#334155; font-size:10px; text-align:center;">{{ $footer }}</div>
</body>
</html>
