    {{--
Author: Cipher
Created: 2026-10-15 16:44:52 Asia/Calcutta (UTC+05:30)
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Concrete Strength - {{ $test->test_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 13mm 10mm; }
        body { margin: 0; color: #111; font: 10pt DejaVu Sans, sans-serif; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .brand, .metadata, .signature { border: 1pt solid #222; }
        .brand td { text-align: center; padding: 12px; }
        .brand img { max-width: 100px; max-height: 76px; }
        .name { font-size: 17pt; font-weight: bold; text-transform: uppercase; }
        .address { margin-top: 4px; font-size: 9pt; }
        .title, .date { background: #dedede; border: 1pt solid #222; border-top: 0; padding: 6px 9px; font-weight: bold; }
        .title { text-align: center; font-size: 11pt; }
        .metadata td { padding: 6px 9px; vertical-align: top; }
        .label { width: 25%; font-size: 8pt; font-weight: bold; }
        .date { text-align: right; font-size: 9pt; }
        .notes, .intro { border: 1pt solid #222; border-top: 0; padding: 8px 10px; }
        .intro { font-style: italic; }
        .summary th, .summary td { border: 1pt solid #222; text-align: center; overflow-wrap: break-word; }
        .summary th { background: #dedede; padding: 8px 2px; font-size: 7pt; }
        .summary td { padding: 6px 2px; font-size: 7.5pt; }
        .average { font-weight: bold; }
        .muted { color: #444; font-size: 7pt; }
        .notes { font-size: 8pt; line-height: 1.5; }
        .notes p { margin: 4px 0; }
        .signature td { width: 50%; text-align: center; vertical-align: bottom; padding: 8px; font-weight: bold; font-size: 9pt; }
        .signature .space td { height: 40px; vertical-align: top; }
        .reference { text-align: right; margin-top: 4px; }
    </style>
</head>
<body>
@php
    $number = fn ($value, $precision = 2) => $value !== null ? number_format((float) $value, $precision, '.', '') : '-';
    $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d/m/Y') : '-';
    $brand = $reportBrand ?? \App\Services\PrintBrandHeader::resolve(get_defined_vars());
    $pages = collect();
    foreach ($reportSets as $set) {
        foreach ($set->specimens->sortBy('specimen_index')->chunk(8) as $specimens) {
            $pages->push(['set' => $set, 'specimens' => $specimens->values()]);
        }
    }
@endphp
@foreach ($pages as $pageIndex => $page)
@php $set = $page['set']; $specimens = $page['specimens']; $dimensions = $set->dimensions; @endphp
<div class="page">
    <table class="brand"><tr>
        @if ($brand['logo'])
            <td style="width:18%"><img src="{{ $brand['logo'] }}" alt="Plant logo"></td>
        @endif
        <td><div class="name">{{ $companyName }}</div>
            <div class="address">{{ $brand['address'] ?: $companyAddress }}</div>
            @if ($brand['gstin'])<div class="muted">GSTIN {{ $brand['gstin'] }}</div>@endif
        </td>
    </tr></table>
    <div class="title">TEST REPORT ON COMPRESSIVE STRENGTH OF CONCRETE CUBES</div>
    <table class="metadata">
        <tr><td class="label">NAME OF CUSTOMER</td><td>{{ $clientName }}</td></tr>
        <tr><td class="label">PROJECT / LOCATION</td><td>{{ $projectName }}
            @if ($siteAddress && $siteAddress !== $projectName && $siteAddress !== 'N/A')<br>{{ $siteAddress }}@endif
        </td></tr>
    </table>
    <div class="date">REPORT DATE &nbsp; {{ $reportDate }}</div>
    <div class="intro">Compressive strength test results for the concrete cube specimens identified below.</div>
    <table class="summary">
        <thead><tr>
            <th style="width:12%">Cube ID</th><th>Concrete grade</th>
            <th style="width:10%">Casting date</th><th style="width:10%">Testing date</th>
            <th>Age at test (days)</th><th>Weight (kg)</th><th>Density (kg/m³)</th>
            <th>Failure load (kN)</th><th>Strength (MPa)</th><th>Average (MPa)</th><th>Required strength (MPa)</th>
        </tr></thead>
        <tbody>
        @foreach ($specimens as $index => $specimen)
            <tr>
                <td>{{ $specimen->identification_mark ?: $specimen->specimen_index }}@if (!empty($specimen->specimen_code))<br><span class="muted">{{ $specimen->specimen_code }}</span>@endif</td>
                <td>{{ $gradeName ?: '-' }}</td><td>{{ $date($set->casting_date) }}</td><td>{{ $date($set->testing_date) }}</td><td>{{ $set->age_days }}</td>
                <td>{{ $number($specimen->weight_kg, 3) }}</td>
                <td>{{ $number($specimen->density_kg_m3 ?? ((float) $specimen->weight_kg / $dimensions['volume_m3']), 0) }}</td>
                <td>{{ rtrim(rtrim($number($specimen->load_kn, 3), '0'), '.') }}</td><td>{{ $number($specimen->strength_mpa) }}</td>
                @if ($index === 0)
                    <td rowspan="{{ $specimens->count() }}" class="average">{{ $number($set->average_strength) }}</td>
                    <td rowspan="{{ $specimens->count() }}" class="average">{{ $number($set->required_strength_mpa) }}</td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="notes">
        <p>Results apply to the specimens listed above. Specimen size: {{ $number($dimensions['length_mm'], 0) }} x {{ $number($dimensions['width_mm'], 0) }} x {{ $number($dimensions['height_mm'], 0) }} mm.</p>
        <p>Test method: {{ $test->configuration_snapshot['standard_code'] ?? $test->testType?->standard_reference ?: 'As configured for this test' }}</p>
        <p>Place of casting: {{ $set->place_of_casting ?: $plant?->name }} &nbsp; | &nbsp; Slump: {{ $number($test->sample?->slump_mm, 0) }} mm</p>
        @if ($set->report_remarks || $test->remarks)<p><strong>Remarks:</strong> {{ $set->report_remarks }} {{ $test->remarks }}</p>@endif
    @php $excludedCubes = $set->excluded_specimens ?? collect(); @endphp
    @if ($excludedCubes->isNotEmpty() || !empty($set->ctm_calibration_ref) || !empty($set->conformity_status))
        <p class="muted calculation-note">
            @if ($excludedCubes->isNotEmpty())
                <strong>Excluded specimens:</strong>
                @foreach ($excludedCubes as $cube){{ $cube->specimen_code ?: $cube->identification_mark }} ({{ $cube->exclusion_reason ?: 'damaged / discarded' }})@if (!$loop->last), @endif @endforeach.
            @endif
            @if (!empty($set->ctm_calibration_ref))
                <strong>Testing machine:</strong> {{ $set->ctm_name ? $set->ctm_name.', ' : '' }}calibration {{ $set->ctm_calibration_ref }}.
            @endif
            @if (in_array($set->conformity_status ?? null, ['pass', 'fail', 'pending'], true))
                <strong>IS 456 conformity:</strong> {{ ['pass' => 'group conforms', 'fail' => 'group does not conform', 'pending' => 'group still collecting results'][$set->conformity_status] }}.
            @endif
        </p>
    @endif
    <p class="muted calculation-note">Average = sum of all {{ $set->specimens->count() }} specimen strengths / {{ $set->specimens->count() }}.
        Target achieved = average / required strength x 100.
        Required strength uses the configured benchmark, or grade strength x age reference when no benchmark is configured (7 days: 67%, 14 days: 90%, 28 days: 100%).</p>
        <p>Prepared by: {{ $test->tester?->username ?: '-' }} &nbsp; | &nbsp; Verified by: {{ $test->reviewer?->username ?: 'Awaiting review' }}</p>
    </div>
    <table class="signature">
        <tr class="space"><td></td><td>For {{ $companyName }}</td></tr>
        <tr><td>CLIENT / CUSTOMER SIGNATURE</td><td>QA / QC IN CHARGE</td></tr>
    </table>
    <div class="reference muted">Sample {{ $test->sample?->sample_no }} &nbsp; | &nbsp; Test {{ $set->source_test_no }} &nbsp; | &nbsp; Page {{ $pageIndex + 1 }} of {{ $pages->count() }}</div>
</div>
@endforeach
</body>
</html>
