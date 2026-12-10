<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $target_name ?? 'Report' }}</title>
    <style>
        {!! $css ?? $report_css ?? (file_exists(public_path('css/reports/generic_report.css')) ? file_get_contents(public_path('css/reports/generic_report.css')) : (file_exists(public_path('css/reports/report_pdf.css')) ? file_get_contents(public_path('css/reports/report_pdf.css')) : '')) !!}
        @if(strtolower($type ?? '') === 'inventory_inward')
            .data-table { table-layout: fixed; }
            .data-table th, .data-table td {
                padding: 3px 2px;
                word-wrap: break-word;
            }
        @elseif(strtolower($type ?? '') === 'machine_tracker')
            .data-table th.serial-number, .data-table td.serial-number {
                width: 7px;
                padding-left: 0;
                padding-right: 0;
            }
        @endif
    </style>
</head>
<body>
@if(strtolower($type ?? '') === 'invoice_wise_aging')
    @include('pdfs.partials._brand_header', ['reportBrand' => $plant_details + [
        'logo' => 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('assets/modormc_logo_v1.png')))
    ]])
@else
    @include('pdfs.partials._brand_header')
@endif


    <!-- Subtle Diagonal Watermark -->
    <div class="watermark">{{ $plant->name ?? 'DEMO LOGIN' }}</div>

    <!-- Header section with logo and addresses -->
    <table class="header-table">
        <tr>
            <td style="width: 52%;">
                <div class="address-box" style="margin-top: 15px;">
                    <span class="address-title">Report Scope:</span>
                    <span class="address-name">{{ $target_name }}</span>
                    @if($patron)
                        <strong>Partner:</strong> {{ $patron->legal_name }}<br>
                        <strong>GSTIN:</strong> {{ $patron->gstin ?? 'N/A' }}<br>
                    @endif
                </div>
            </td>
            
            <td style="width: 48%; text-align: right;">
            </td>
        </tr>
    </table>

    <!-- Statement Title Bar -->
    <div class="statement-title-container">
        @if(!empty($outstanding_group))
            <h2 class="statement-title">{{ ucwords(str_replace('_', ' ', $outstanding_group)) }}-wise Outstanding as of {{ $as_of }}</h2>
        @elseif(strtolower($type ?? '') === 'invoice_wise_aging')
            <h2 class="statement-title">Invoice-wise Aging as of {{ $as_of }}</h2>
        @else
            <h2 class="statement-title">{{ $target_name }} (Period: {{ $start }} - {{ $end }})</h2>
        @endif
    </div>

    <!-- Statement Table -->
    <table class="data-table">
        <thead>
            <tr>
                <th class="serial-number" @if(strtolower($type ?? '') !== 'machine_tracker') width="5%" @endif>#</th>
                @foreach($headers as $header)
                    <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @if(count($transactions) > 0)
                @foreach($transactions as $index => $row)
                    <tr>
                        <td class="text-center serial-number">{{ $index + 1 }}</td>
                        @foreach($fields as $fIdx => $field)
                            @php
                                $val = $row[$field] ?? '';
                                $align = isset($alignments[$fIdx]) ? $alignments[$fIdx] : 'left';
                            @endphp
                            <td class="text-{{ $align }}">
                                @if(is_numeric($val) && (str_contains(strtolower($field), 'amt') || str_contains(strtolower($field), 'amount') || str_contains(strtolower($field), 'price') || str_contains(strtolower($field), 'credit')))
                                    ₹ {{ \App\Services\PrintDataFormatter::money((float)$val, $moneyDecimals[$field] ?? 2) }}
                                @else
                                    {{ $val }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            @else
                <tr>
                    <td colspan="{{ count($headers) + 1 }}" class="text-center text-slate-400 italic">No records found for this period.</td>
                </tr>
            @endif

            @if(isset($totals) && count($totals) > 0)
                <tr class="total-row">
                    <td class="text-center font-bold">Total</td>
                    @foreach($fields as $fIdx => $field)
                        @php
                            $align = isset($alignments[$fIdx]) ? $alignments[$fIdx] : 'left';
                            $totalVal = $totals[$field] ?? '';
                        @endphp
                        <td class="text-{{ $align }} font-bold">
                            @if($totalVal !== '')
                                @if(is_numeric($totalVal) && (str_contains(strtolower($field), 'amt') || str_contains(strtolower($field), 'amount') || str_contains(strtolower($field), 'price')))
                                    ₹ {{ \App\Services\PrintDataFormatter::money((float)$totalVal, $moneyDecimals[$field] ?? 2) }}
                                @else
                                    {{ $totalVal }}
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>

</body>
</html>
