@php
    $pdfSettings = [];
    foreach ($data['settings']['pdf'] ?? [] as $k => $v) {
        if ($v === '0' || $v === 0 || $v === false || $v === 'false') {
            $pdfSettings[$k] = false;
        } else {
            $pdfSettings[$k] = $v;
        }
    }
    $labels = $pdfSettings['labels'] ?? [];
    $copyType = $copy_type ?? 'ORIGINAL';

    $isPdf = $is_pdf ?? false;
    $isDownload = request()->route('action') === 'download' || $isPdf;

    // DRY Helper: Resolve Asset Path
    $resolveAssetPath = function ($path) use ($isDownload) {
        if (empty($path)) return null;
        $clean = ltrim(str_replace(['public/', 'storage/', '/storage/'], '', $path), '/');
        return !$isDownload ? asset('storage/' . $clean) : public_path('storage/' . $clean);
    };

    // DRY Helper: Format Rate (removes trailing .00 for integer percentages)
    $formatRate = function ($rate) {
        $r = (float)($rate ?? 0);
        return $r == floor($r) ? (int)$r : number_format($r, 2);
    };

    // DRY Helper: Check for meaningful non-empty value
    $hasValue = function ($val) {
        if (is_null($val)) return false;
        $trimmed = trim((string)$val);
        return $trimmed !== '' && $trimmed !== '-';
    };

    // DRY Helper: Format City & Pin
    $formatCityPin = function ($city, $pin) {
        $c = trim((string)$city);
        $p = trim((string)$pin);
        if ($c !== '' && $p !== '') return $c . ' - ' . $p;
        return $c ?: $p;
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $data['doc_title'] }} - {{ $data['doc_no'] }}</title>
    @include('pdfs.partials._common_styles')
    <style>
        @page {
            size: A4 portrait;
            margin: 6mm 6mm 6mm 6mm;
        }
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .no-print { display: none !important; }
            .inv-root { border: 2px solid #000 !important; }
        }
        body { 
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; 
            color: #000; 
            font-size: 8.5pt; 
            margin: 0; 
            padding: 0; 
            line-height: 1.2; 
            background: #fff;
        }
        .inv-root { 
            width: 100%; 
            border: 2px solid #000; 
            box-sizing: border-box; 
            background: #fff;
            page-break-inside: avoid;
        }
        

        .irn-bar { width: 100%; table-layout: fixed; border-collapse: collapse; border-bottom: 2px solid #000; page-break-inside: avoid; font-size: 8pt; }
        .irn-bar td { padding: 2mm; vertical-align: middle; line-height: 1.35; word-wrap: break-word; }
        .irn-bar .irn-qr { width: 40mm; text-align: right; line-height: 1; }
        .irn-qr img { width: 36mm; height: 36mm; vertical-align: middle; }

        .block-table { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; border-bottom: 2px solid #000; }
        .block-th { background: #fff; border-bottom: 1.5px solid #000; border-right: 1.5px solid #000; font-size: 8.5pt; font-weight: bold; padding: 4px 6px; text-align: left; }
        .block-th:last-child { border-right: none; }
        .block-td { border-right: 1.5px solid #000; padding: 4px 6px; vertical-align: top; font-size: 8pt; line-height: 1.25; }
        .block-td:last-child { border-right: none; }

        .kv-line { margin-bottom: 2px; }
        .kv-label { font-weight: normal; color: #111; }
        .kv-val { font-weight: bold; color: #000; }

        .carrier-table { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; border-bottom: 2px solid #000; }
        .carrier-th { width: 38%; border-right: 1.5px solid #000; padding: 4px 6px; font-size: 8.5pt; font-weight: bold; }
        .carrier-td { width: 62%; padding: 4px 6px; font-size: 8pt; vertical-align: middle; }

        .items-table { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; border-bottom: 2px solid #000; }
        .items-table th { border-bottom: 1.5px solid #000; border-right: 1.5px solid #000; padding: 4px 3px; font-size: 8pt; font-weight: bold; text-align: center; background: #fff; }
        .items-table th:last-child { border-right: none; }
        .items-table td { border-right: 1.5px solid #000; border-bottom: 1.5px solid #000; padding: 4px 4px; font-size: 8pt; vertical-align: middle; }
        .items-table td:last-child { border-right: none; }
        .items-table tr:last-child td { border-bottom: none; }

        .tax-subtable { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; margin: 0; }
        .tax-subtable td { border: 1px solid #000; padding: 2px 3px; font-size: 7.5pt; text-align: center; }
        .tax-subtable tr:first-child td { border-top: none; }
        .tax-subtable tr:last-child td { border-bottom: none; }
        .tax-subtable td:first-child { border-left: none; text-align: left; font-weight: bold; }
        .tax-subtable td:last-child { border-right: none; text-align: right; }

        .totals-table { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; border-bottom: 2px solid #000; }
        .totals-table td { vertical-align: top; padding: 0; }
        .totals-words { width: 60%; border-right: 1.5px solid #000; padding: 6px 8px; font-size: 8pt; line-height: 1.3; }

        .summary-subtable { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; }
        .summary-subtable td { border-bottom: 1.5px solid #000; padding: 3px 6px; font-size: 8pt; }
        .summary-subtable td.label-cell { text-align: right; border-right: 1.5px solid #000; }
        .summary-subtable td.val-cell { text-align: right; width: 85px; }
        .summary-subtable tr:last-child td { border-bottom: none; }

        .terms-block { border-right: 1.5px solid #000; width: 60%; padding: 5px 6px; vertical-align: top; font-size: 7pt; line-height: 1.25; }
        .capitalize { text-transform: capitalize; }
        .bank-block { width: 40%; padding: 5px 6px; vertical-align: top; font-size: 7.5pt; line-height: 1.3; }

        .footer-table { width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse; border-top: 2px solid #000; }
        .footer-cert { border-right: 1.5px solid #000; width: 40%; padding: 4px 6px; font-size: 7pt; color: #000; vertical-align: top; line-height: 1.2; }
        .footer-sig-cust { border-right: 1.5px solid #000; width: 25%; padding: 4px 6px; vertical-align: bottom; text-align: center; font-size: 8pt; font-weight: bold; }
        .footer-sig-auth { width: 35%; padding: 4px 6px; vertical-align: bottom; text-align: center; font-size: 8pt; }
    </style>
</head>
<body>
    @includeWhen($data['is_sales_invoice'] ?? false, 'pdfs.partials._invoice_page_footer', ['document' => $data['invoice'] ?? null])
@include('pdfs.partials._print_actions')
<div class="inv-root">
    @include('pdfs.partials._brand_header', [
        'brandInvoiceTitle' => ($pdfSettings['labels']['invoice_title'] ?? null) ?: ($data['doc_title'] ?? 'TAX INVOICE'),
        'brandInvoiceCopy' => $hasValue($copyType) ? $copyType : '',
    ])

    {{-- E-INVOICE / IRN BAR --}}
    @php
        $irnVal = $data['meta']['irn'] ?? '';
        $ackNoVal = $data['meta']['ack_no'] ?? '';
        $ackDateVal = $data['meta']['ack_date'] ?? '';
        $rawQr = $data['meta']['qr_code'] ?? '';
        $hasValidQr = !empty($rawQr) && $rawQr !== '{qr_code}' && (str_starts_with($rawQr, 'data:image') || str_starts_with($rawQr, 'http://') || str_starts_with($rawQr, 'https://') || file_exists(public_path('storage/' . ltrim(str_replace(['public/', 'storage/', '/storage/'], '', $rawQr), '/'))));
    @endphp
    @if (($pdfSettings['show_einvoice_details'] ?? true) && ($hasValue($irnVal) || $hasValue($ackNoVal) || $hasValidQr))
            <table class="irn-bar">
                <tr>
                    <td>
                        @if($hasValue($irnVal)) <div>IRN : <strong>{{ $irnVal }}</strong></div> @endif
                        @if($hasValue($ackNoVal)) <div>Ack No. : <strong>{{ $ackNoVal }}</strong></div> @endif
                        @if($hasValue($ackDateVal)) <div>Ack Date : <strong>{{ $ackDateVal }}</strong></div> @endif
                    </td>
                    @if($hasValidQr)
                        <td style="width: 82px; text-align: right !important; vertical-align: middle; white-space: nowrap; padding: 4px 10px 4px 6px;">
                            <img src="{{ $rawQr }}" style="width: 58px; height: 58px; vertical-align: middle; object-fit: contain;" />
                        </td>
                    @endif
                </tr>
            </table>
    @endif

    {{-- ADDRESS & INVOICE INFO BLOCK (3-COL) --}}
    <table class="block-table">
        <tr>
            <td class="block-th" style="width: 38%;">Reg. Address</td>
            <td class="block-th" style="width: 30%;">Plant Address</td>
            <td class="block-th" style="width: 32%;">Invoice Information</td>
        </tr>
        <tr>
            <td class="block-td">
                @if($pdfSettings['address'] ?? true)
                    @if($hasValue($data['company']['address'] ?? null)) <div class="capitalize">{{ $data['company']['address'] }}</div> @endif
                    @php $compCityPin = $formatCityPin($data['company']['city'] ?? '', $data['company']['pin'] ?? ''); @endphp
                    @if($compCityPin !== '') <div class="capitalize">{{ $compCityPin }}</div> @endif
                    @if($hasValue($data['company']['phone'] ?? null)) <div>Mobile Number : {{ $data['company']['phone'] }}</div> @endif
                @endif
                @if(($pdfSettings['gstin'] ?? true) && $hasValue($data['company']['gstin'] ?? null))
                    <div>GSTIN : <strong>{{ $data['company']['gstin'] }}</strong></div>
                @endif
                @if($pdfSettings['address'] ?? true)
                    @if($hasValue($data['company']['state'] ?? null)) <div class="capitalize">State : {{ $data['company']['state'] }}</div> @endif
                    @if($hasValue($data['company']['state_code'] ?? null)) <div>STATE CODE : {{ $data['company']['state_code'] }}</div> @endif
                    @if($hasValue($data['company']['pan'] ?? null)) <div>PAN : {{ $data['company']['pan'] }}</div> @endif
                    @if($hasValue($data['company']['msme_no'] ?? null)) <div>MSME/Udyam No : {{ $data['company']['msme_no'] }}</div> @endif
                @endif
            </td>
            <td class="block-td">
                @if($pdfSettings['address'] ?? true)
                    @php
                        $plantAddr = $data['company']['plant_address'] ?? $data['company']['address'] ?? '';
                        $plantCity = $data['company']['plant_city'] ?? $data['company']['city'] ?? '';
                        $plantPin = $data['company']['plant_pin'] ?? $data['company']['pin'] ?? '';
                        $plantState = $data['company']['plant_state'] ?? $data['company']['state'] ?? '';
                        $plantCityPin = $formatCityPin($plantCity, $plantPin);
                    @endphp
                    @if($hasValue($plantAddr)) <div class="capitalize">{{ $plantAddr }}</div> @endif
                    @if($plantCityPin !== '') <div class="capitalize">{{ $plantCityPin }}</div> @endif
                    @if($hasValue($plantState)) <div class="capitalize">{{ $plantState }}</div> @endif
                @endif
            </td>
            <td class="block-td">
                @if(($pdfSettings['invoice_number'] ?? true) && $hasValue($data['doc_no'] ?? null))
                    <div class="kv-line">Invoice No : <strong>{{ strtoupper($data['doc_no']) }}</strong></div>
                @endif
                @if(($pdfSettings['date'] ?? true) && $hasValue($data['doc_date'] ?? null))
                    <div class="kv-line">Date : <strong>{{ $data['doc_date'] }}</strong></div>
                @endif
                @foreach ($data['meta']['three_box_invoice_fields'] ?? $data['meta']['dispatch_print_fields'] ?? [] as $label => $value)
                    <div class="kv-line">{{ $label }} : <strong>{{ $value }}</strong></div>
                @endforeach
                @if($hasValue($data['meta']['so_no'] ?? null))
                    <div class="kv-line">SO No : <strong>{{ $data['meta']['so_no'] }}</strong></div>
                @endif
                @if(($pdfSettings['show_einvoice_details'] ?? true) && $hasValue($data['meta']['eway_bill_no'] ?? null))
                    <div class="kv-line">EWayBillNo : <strong>{{ $data['meta']['eway_bill_no'] }}</strong></div>
                @endif
            </td>
        </tr>
    </table>

    {{-- CUSTOMER BILLING, SHIPPING & REF BLOCK (3-COL) --}}
    <table class="block-table">
        <tr>
            <td class="block-th" style="width: 38%;">Customer Billing Address</td>
            <td class="block-th" style="width: 30%;">Customer Shipping Address</td>
            <td class="block-th" style="width: 32%;">Customer Ref</td>
        </tr>
        <tr>
            <td class="block-td">
                @if($pdfSettings['bill_to'] ?? true)
                    @if($hasValue($data['bill_to']['name'] ?? null))
                        <div class="capitalize" style="font-weight: bold;">{{ $data['bill_to']['name'] }}</div>
                    @endif
                    @if($hasValue($data['bill_to']['address'] ?? null))
                        <div class="capitalize">{{ $data['bill_to']['address'] }}</div>
                    @endif
                    @php $billCityPin = $formatCityPin($data['bill_to']['city'] ?? '', $data['bill_to']['pin'] ?? ''); @endphp
                    @if($billCityPin !== '') <div class="capitalize">{{ $billCityPin }}</div> @endif
                    @if(($pdfSettings['gstin'] ?? true) && $hasValue($data['bill_to']['gstin'] ?? null))
                        <div style="margin-top: 2px;">GSTIN : <strong>{{ $data['bill_to']['gstin'] }}</strong></div>
                    @endif
                @endif
            </td>
            <td class="block-td">
                @if($pdfSettings['ship_to'] ?? true)
                    @if($hasValue($data['ship_to']['name'] ?? null))
                        <div class="capitalize" style="font-weight: bold;">{{ $data['ship_to']['name'] }}</div>
                    @endif
                    @if($hasValue($data['ship_to']['address'] ?? null))
                        <div class="capitalize">{{ $data['ship_to']['address'] }}</div>
                    @endif
                    @php $shipCityPin = $formatCityPin($data['ship_to']['city'] ?? '', $data['ship_to']['pin'] ?? ''); @endphp
                    @if($shipCityPin !== '') <div class="capitalize">{{ $shipCityPin }}</div> @endif
                    {{-- @if($hasValue($data['ship_to']['district'] ?? null))
                        <div class="capitalize">District: {{ $data['ship_to']['district'] }}</div>
                    @endif --}}
                    @if($data['is_sales_invoice'] ?? false)
                        <div class="capitalize">{{ implode(', ', array_filter([$data['ship_to']['state'] ?? '', $data['ship_to']['country'] ?? ''])) }}</div>
                    @endif
                    {{-- @if(($pdfSettings['gstin'] ?? true) && $hasValue($data['ship_to']['gstin'] ?? null))
                        <div style="margin-top: 2px;">GSTIN : <strong>{{ $data['ship_to']['gstin'] }}</strong></div>
                    @endif --}}
                @endif
            </td>
            <td class="block-td">
                @if($pdfSettings['show_customer_ref'] ?? true)
                    <div class="kv-line">Acc No : <strong>{{ $data['meta']['acc_no'] ?? '-' }}</strong></div>
                    @if (!isset($data['meta']['three_box_invoice_fields']) || ($data['is_purchase_bill'] ?? false))
                        <div class="kv-line">PO : <strong>{{ $data['meta']['po_number'] ?? '-' }}</strong></div>
                    @endif
                    <div class="kv-line">Sales Person : <strong>{{ $data['meta']['sales_person'] ?? '-' }}</strong></div>
                    <div class="kv-line">Pump : <strong>{{ $data['meta']['pump'] ?? '-' }}</strong></div>
                    {{-- <div class="kv-line">Quality InCharge :-</div> --}}
                    <div class="kv-line">Concrete Grade : <strong>{{ $data['meta']['design_mix_ref'] ?? '-' }}</strong></div>
                @endif
            </td>
        </tr>
    </table>

    {{-- CARRIER - DRIVER BAR --}}
    @if(($pdfSettings['show_carrier_driver'] ?? true) && $hasValue($data['meta']['carrier_driver'] ?? null))
        <table class="carrier-table">
            <tr>
                <td class="carrier-th">Carrier - Driver</td>
                <td class="carrier-td">{{ $data['meta']['carrier_driver'] }}</td>
            </tr>
        </table>
    @endif

    {{-- ITEMS TABLE --}}
    @php
        $showHsn = $pdfSettings['hsn_code'] ?? true;
        $showDesc = $pdfSettings['description'] ?? true;
        $showPump = $pdfSettings['show_pump_charges'] ?? false;
        $showQty = $pdfSettings['qty'] ?? true;
        $showUnit = $pdfSettings['unit'] ?? true;
        $showDiscount = $pdfSettings['discount'] ?? false;
        $showTax = ($pdfSettings['tax_rate'] ?? true) || ($pdfSettings['tax_amount'] ?? true);
        $showAmount = $pdfSettings['amount'] ?? true;

        $boxTotalCols = 2; // Grade + Taxable Amount
        if ($showHsn) $boxTotalCols++;
        if ($showDesc) $boxTotalCols++;
        if ($showPump) $boxTotalCols += 2;
        if ($showQty) $boxTotalCols++;
        if ($showUnit) $boxTotalCols++;
        if ($showDiscount) $boxTotalCols++;
        if ($showTax) $boxTotalCols++;
        if ($showAmount) $boxTotalCols++;

        $boxRecipeColspan = min(8, $boxTotalCols - 1);
        $boxRemainingCols = max(0, $boxTotalCols - 1 - $boxRecipeColspan);
    @endphp
    <table class="items-table">
        <thead>
            <tr>
                @if($showHsn) <th style="width: 8%;">Code</th> @endif
                <th style="width: 12%;">Grade</th>
                @if($showDesc) <th style="width: 16%;">Description</th> @endif
                @if($showPump) <th style="width: 8%;">Op. Type</th> @endif
                @if($showQty) <th style="width: 9%;">QTY </br>(CBM)</th> @endif
                @if($showUnit) <th style="width: 9%;">Unit Price (CBM)</th> @endif
                @if($showDiscount) <th style="width: 8%;">Discount</th> @endif
                @if($showPump) <th style="width: 8%;">Pump Chg</th> @endif
                <th style="width: 11%;">Taxable Amount</th>
                @if($showTax) <th style="width: 20%;">Tax</th> @endif
                @if($showAmount) <th style="width: 10%;">Total</th> @endif
            </tr>
        </thead>
        <tbody>
            @foreach($data['items'] as $item)
                @php
                    $hasRecipe = ($pdfSettings['show_recipe_details'] ?? true) && !empty($item['recipe_materials']) && count($item['recipe_materials']) > 0;
                    $itemTaxRate = (float)($item['tax_rate'] ?? 18);
                    $itemTaxAmt = (float)($item['tax_amount'] ?? 0);
                    $taxGroup = strtoupper($item['tax_group'] ?? '');
                    $taxName = strtoupper($item['tax_name'] ?? '');
                    $isIgst = !empty($item['is_igst']) || $taxGroup === 'IGST' || str_contains($taxName, 'IGST');
                    $formattedTaxRate = $formatRate($itemTaxRate);
                    $halfRate = $itemTaxRate / 2;
                    $halfAmt = $itemTaxAmt / 2;
                    $formattedHalfRate = $formatRate($halfRate);
                    $displayGrade = $item['name'] ?? $item['grade'] ?? '-';
                @endphp
                <tr>
                    @if($showHsn) <td style="text-align: center; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">HSN :<br><strong>{{ (!empty($item['hsn']) && trim((string)$item['hsn']) !== '-') ? $item['hsn'] : '38245010' }}</strong></td> @endif
                    <td style="text-align: center; font-weight: bold; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ $displayGrade }}</td>
                    @if($showDesc) <td style="{{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ $hasValue($item['description'] ?? null) ? $item['description'] : '' }}</td> @endif
                    @if($showPump) <td style="text-align: center; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ $item['operation_type'] ?? 'TM' }}</td> @endif
                    @if($showQty) <td style="text-align: right; font-weight: bold; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ $item['qty_display'] ?? ((float)$item['qty'] == floor((float)$item['qty']) ? number_format($item['qty'], 2) : rtrim(rtrim(number_format($item['qty'], 3), '0'), '.')) }}</td> @endif
                    @if($showUnit) <td style="text-align: right; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ \App\Services\PrintDataFormatter::money($item['unit_price']) }}</td> @endif
                    @if($showDiscount) <td style="text-align: right; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ !empty($item['discount']) && $item['discount'] > 0 ? \App\Services\PrintDataFormatter::money($item['discount']) : '' }}</td> @endif
                    @if($showPump) <td style="text-align: right; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ \App\Services\PrintDataFormatter::money($item['pump_charge'] ?? 0) }}</td> @endif
                    <td style="text-align: right; font-weight: bold; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ \App\Services\PrintDataFormatter::money($item['taxable_amount'] ?? ($item['qty'] * $item['unit_price'])) }}</td>
                    @if($showTax)
                        <td style="padding: 1px; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">
                            <table class="tax-subtable">
                                @if($isIgst)
                                    @if(($pdfSettings['igst'] ?? true) !== false)
                                        <tr>
                                            <td style="width: 38%;">IGST@ {{ $formattedTaxRate }}%</td>
                                            <td style="width: 30%;">{{ $formattedTaxRate }}%</td>
                                            <td style="width: 32%;">{{ \App\Services\PrintDataFormatter::money($itemTaxAmt) }}</td>
                                        </tr>
                                    @endif
                                @else
                                    @if(($pdfSettings['cgst'] ?? true) !== false)
                                        <tr>
                                            <td style="width: 38%;">CGST@ {{ $formattedHalfRate }}%</td>
                                            <td style="width: 30%;">{{ $formattedHalfRate }}%</td>
                                            <td style="width: 32%;">{{ \App\Services\PrintDataFormatter::money($halfAmt) }}</td>
                                        </tr>
                                    @endif
                                    @if(($pdfSettings['sgst'] ?? true) !== false)
                                        <tr>
                                            <td style="width: 38%;">SGST@ {{ $formattedHalfRate }}%</td>
                                            <td style="width: 30%;">{{ $formattedHalfRate }}%</td>
                                            <td style="width: 32%;">{{ \App\Services\PrintDataFormatter::money($halfAmt) }}</td>
                                        </tr>
                                    @endif
                                @endif
                            </table>
                        </td>
                    @endif
                    @if($showAmount) <td style="text-align: right; font-weight: bold; {{ $hasRecipe ? 'border-bottom: none;' : '' }}">{{ \App\Services\PrintDataFormatter::money($item['total']) }}</td> @endif
                </tr>
                @if ($hasRecipe)
                    <tr>
                        <td style="border-top: none; padding-top: 0;"></td>
                        <td colspan="{{ $boxRecipeColspan }}" style="border-top: none; padding-top: 0; padding-bottom: 6px;">
                            <div style="font-size: 8.5px; font-weight: 700; color: #2563eb; margin-top: 1px; margin-bottom: 2px;">{{ !empty($pdfSettings['labels']['recipe_title']) ? $pdfSettings['labels']['recipe_title'] : 'Recipe Details:' }}</div>
                            <div style="display: block; width: 100%; background-color: #f8faff; border: 1px solid #dbeafe; border-radius: 4px; padding: 2px 6px;">
                                <table style="width: 100%; table-layout: fixed; border-collapse: collapse; border: none; margin: 0; padding: 0; font-size: 8.5px; color: #334155;">
                                    @php
                                        $allSegments = [];
                                        foreach ($item['recipe_materials'] as $rm) {
                                            $allSegments[] = ['name' => $rm['name'], 'qty' => $rm['qty'], 'uom' => $rm['uom']];
                                        }
                                        $chunkSize = count($allSegments) > 3 ? (int)ceil(count($allSegments) / 2) : count($allSegments);
                                        $chunks = array_chunk($allSegments, max(1, $chunkSize));
                                    @endphp
                                    @foreach ($chunks as $cIdx => $chunk)
                                        <tr style="{{ $cIdx > 0 ? 'border-top: 1px solid #e2e8f0;' : '' }}">
                                            @foreach ($chunk as $sIdx => $seg)
                                                @php $isLast = ($sIdx === count($chunk) - 1); @endphp
                                                <td style="padding: 1px 6px 1px 3px; {{ !$isLast ? 'border-right: 1px solid #e2e8f0;' : '' }}  vertical-align: middle;">
                                                    <span style="color: #64748b; margin-right: 2px;">&bull;</span> {{ $seg['name'] }} ({{ $seg['qty'] }} {{ $seg['uom'] }})
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </table>
                            </div>
                        </td>
                        @if ($boxRemainingCols > 0)
                            <td colspan="{{ $boxRemainingCols }}" style="border-top: none;"></td>
                        @endif
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>

    {{-- AMOUNT IN WORDS & GRAND TOTAL SUMMARY --}}
    @php
        $groupedTaxLines = [];
        if (!empty($data['totals']['tax_lines'])) {
            foreach ($data['totals']['tax_lines'] as $tl) {
                $lbl = $tl['label'] ?? '';
                if (!$lbl) continue;
                if (!isset($groupedTaxLines[$lbl])) {
                    $groupedTaxLines[$lbl] = [
                        'label' => $lbl,
                        'amount' => 0,
                    ];
                }
                $groupedTaxLines[$lbl]['amount'] += (float) ($tl['amount'] ?? 0);
            }
        }
        $rawGrandWords = !empty($data['meta']['total_words']) ? $data['meta']['total_words'] : \App\Services\PrintDataFormatter::numberToWords($data['totals']['grand_total'], 'INR');
        $amountWords = static fn ($words) => mb_strtolower(preg_replace('/^(Rupees|Rs\.?)\s*/i', '', $words));
    @endphp
    @if ($pdfSettings['show_totals'] ?? ($pdfSettings['amount'] ?? true))
    <table class="totals-table">
        <tr>
            <td class="totals-words">
                @if(($pdfSettings['total_words'] ?? true) !== false)
                    <div style="font-weight: bold; margin-bottom: 3px;">Amount in Words :</div>
                    @foreach ($groupedTaxLines as $tl)
                        @php
                            $showTaxLine = true;
                            if (str_contains($tl['label'], 'CGST') && !($pdfSettings['cgst'] ?? true)) $showTaxLine = false;
                            if (str_contains($tl['label'], 'SGST') && !($pdfSettings['sgst'] ?? true)) $showTaxLine = false;
                            if (str_contains($tl['label'], 'IGST') && !($pdfSettings['igst'] ?? true)) $showTaxLine = false;
                        @endphp
                        @if ($showTaxLine && ($tl['amount'] ?? 0) > 0)
                            @php
                                $lbl = str_contains($tl['label'], '@') ? $tl['label'] : preg_replace('/^(CGST|SGST|IGST)\s+(\d+)/i', '$1@ $2', $tl['label']);
                            @endphp
                            <div>{{ $lbl }} Rs. {{ $amountWords(\App\Services\PrintDataFormatter::numberToWords($tl['amount'], 'INR')) }}</div>
                        @endif
                    @endforeach
                    <div style="margin-top: 3px;">Grand Total <strong>Rs. {{ $amountWords($rawGrandWords) }}</strong></div>
                @endif
            </td>
            <td style="width: 40%;">
                <table class="summary-subtable">
                    @if (!empty($data['totals']['sub_total']) && $data['totals']['sub_total'] > 0)
                        <tr>
                            <td class="label-cell">Sub Total / Gross Amount</td>
                            <td class="val-cell">{{ \App\Services\PrintDataFormatter::money($data['totals']['sub_total']) }}</td>
                        </tr>
                    @endif
                    @php $pumpChg = $data['totals']['pump_charge'] ?? $data['totals']['pump_charges'] ?? $data['totals']['pump_rate'] ?? 0; @endphp
                    @if ((($pdfSettings['show_pump_charges'] ?? true) || ($pdfSettings['pump_rates'] ?? true)) && $pumpChg > 0)
                        <tr>
                            <td class="label-cell">Pump Charge</td>
                            <td class="val-cell">{{ \App\Services\PrintDataFormatter::money($pumpChg) }}</td>
                        </tr>
                    @endif
                    @if (($pdfSettings['discount'] ?? true) && !empty($data['totals']['discount']) && $data['totals']['discount'] > 0)
                        <tr>
                            <td class="label-cell" style="color: #dc2626;">Discount (-)</td>
                            <td class="val-cell" style="color: #dc2626;">-{{ \App\Services\PrintDataFormatter::money($data['totals']['discount']) }}</td>
                        </tr>
                    @endif
                    @php $hireChg = $data['totals']['hire_charge'] ?? $data['totals']['transport_expenses'] ?? 0; @endphp
                    @if (($pdfSettings['hire_charge'] ?? true) && $hireChg > 0)
                        <tr>
                            <td class="label-cell">Hire Charge</td>
                            <td class="val-cell">{{ \App\Services\PrintDataFormatter::money($hireChg) }}</td>
                        </tr>
                    @endif
                    @if (($pdfSettings['pass_amount'] ?? true) && !empty($data['totals']['pass_amount']) && $data['totals']['pass_amount'] > 0)
                        <tr>
                            <td class="label-cell">Pass Amount</td>
                            <td class="val-cell">{{ \App\Services\PrintDataFormatter::money($data['totals']['pass_amount']) }}</td>
                        </tr>
                    @endif
                    @if (!empty($groupedTaxLines))
                        @foreach ($groupedTaxLines as $tl)
                            @php
                                $showTaxLine = true;
                                if (str_contains($tl['label'], 'CGST') && !($pdfSettings['cgst'] ?? true)) $showTaxLine = false;
                                if (str_contains($tl['label'], 'SGST') && !($pdfSettings['sgst'] ?? true)) $showTaxLine = false;
                                if (str_contains($tl['label'], 'IGST') && !($pdfSettings['igst'] ?? true)) $showTaxLine = false;
                            @endphp
                            @if ($showTaxLine && ($tl['amount'] ?? 0) > 0)
                                <tr>
                                    <td class="label-cell">{{ $tl['label'] }}</td>
                                    <td class="val-cell">{{ \App\Services\PrintDataFormatter::money($tl['amount']) }}</td>
                                </tr>
                            @endif
                        @endforeach
                    @endif
                    @if (($pdfSettings['shipping'] ?? true) && !empty($data['totals']['shipping']) && $data['totals']['shipping'] > 0)
                        <tr>
                            <td class="label-cell">Shipping</td>
                            <td class="val-cell">{{ \App\Services\PrintDataFormatter::money($data['totals']['shipping']) }}</td>
                        </tr>
                    @endif
                    @if (($pdfSettings['adjustment'] ?? true) && ($data['totals']['adjustment'] ?? 0) != 0)
                        <tr>
                            <td class="label-cell">Adjustment</td>
                            <td class="val-cell">{{ $data['totals']['adjustment'] > 0 ? '+' : '' }}{{ \App\Services\PrintDataFormatter::money($data['totals']['adjustment']) }}</td>
                        </tr>
                    @endif
                    @if (($pdfSettings['round_off'] ?? true) && ($data['totals']['round_off'] ?? 0) != 0)
                        <tr>
                            <td class="label-cell">Rounding off</td>
                            <td class="val-cell">{{ $data['totals']['round_off'] > 0 ? '+' : '' }}{{ \App\Services\PrintDataFormatter::money($data['totals']['round_off']) }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="label-cell" style="font-weight: bold; font-size: 9pt;">Grand Total</td>
                        <td class="val-cell" style="font-weight: bold; font-size: 9pt;">{{ \App\Services\PrintDataFormatter::money($data['totals']['grand_total']) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    @endif

    {{-- TERMS & CONDITIONS + BANK INFORMATION --}}
    <table style="width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse;">
        <tr>
            <td class="terms-block">
                @if(($pdfSettings['terms'] ?? true) !== false)
                    @php
                        $termsText = trim(!empty($pdfSettings['terms_text']) ? $pdfSettings['terms_text'] : ($data['meta']['terms_text'] ?? ''));
                        $termsHtml = str_replace('&nbsp;', ' ', (!empty($termsText) && $termsText === strip_tags($termsText)) ? nl2br(e($termsText)) : $termsText);
                    @endphp
                    <div style="font-weight: bold; margin-bottom: 2px;">Terms &amp; Conditions :</div>
                    <div class="terms-text-content" style="font-size: 6.8pt; line-height: 1.25; white-space: normal !important; ">
                        @if(!empty($termsHtml))
                            {!! $termsHtml !!}
                        @else
                            • Goods once sold will not be taken or exchanged<br>
                            • Seller is not responsible for any loss or damaged of goods in transit<br>
                            • Buyer undertakes to submit prescribed s.t.decln. to the seller on demand or wholly unpaid after due date<br>
                            • Dispute, if any subject to coimbatore jurisdication<br>
                            • Pay us within 45 days from the date of invoice to avoid disallowance u/s.43B(h) of Income Tax Act, 1961.<br>
                            • As per MSME Act 2006, any delayed payments to MSMEs will attract interest at 3 times the bank rate notified by RBI.
                        @endif
                    </div>
                @endif
            </td>
            <td class="bank-block">
                @if (($pdfSettings['show_bank_details'] ?? true) && !empty($data['company']['bank']['bank_name']))
                    <div style="font-weight: bold; margin-bottom: 2px;">Bank Information:</div>
                    <div style="font-size: 7.5pt; line-height: 1.25;">
                        @if($hasValue($data['company']['bank']['account_name'] ?? null))
                            ACCOUNT NAME: <strong class="capitalize">{{ $data['company']['bank']['account_name'] }}</strong><br>
                        @endif
                        @if($hasValue($data['company']['bank']['account_number'] ?? null))
                            ACCOUNT NUMBER: <strong style="letter-spacing: 0.5px;">{{ $data['company']['bank']['account_number'] }}</strong><br>
                        @endif
                        @if($hasValue($data['company']['bank']['bank_name'] ?? null))
                            BANK: <strong class="capitalize">{{ $data['company']['bank']['bank_name'] }}</strong><br>
                        @endif
                        @if($hasValue($data['company']['bank']['branch'] ?? null))
                            BRANCH: <strong class="capitalize">{{ $data['company']['bank']['branch'] }}</strong><br>
                        @endif
                        @if($hasValue($data['company']['bank']['ifsc_code'] ?? null))
                            IFSC CODE: <strong>{{ strtoupper($data['company']['bank']['ifsc_code']) }}</strong>
                        @endif
                    </div>
                @endif
                @if (($pdfSettings['upi_qr'] ?? true) && !empty($data['company']['upi_qr_path']))
                    @php $qrUrl = $resolveAssetPath($data['company']['upi_qr_path']); @endphp
                    @if(!empty($qrUrl))
                        <div style="display: inline-block; text-align: left; vertical-align: top; margin-top: 4px;">
                            <div style="font-size: 7pt; color: #64748b; font-weight: bold; margin-bottom: 1px;">Scan to Pay (UPI)</div>
                            <img src="{{ $qrUrl }}" style="max-height: 55px; max-width: 55px; object-fit: contain; border: 1px solid #000; padding: 1px; background: #fff;" />
                        </div>
                    @endif
                @endif
            </td>
        </tr>
    </table>

    {{-- FOOTER SIGNATURE & CERTIFICATE SECTION --}}
    @if(($pdfSettings['signature'] ?? true) !== false)
        <table class="footer-table">
            <tr>
                <td class="footer-cert">
                    Certificate that the goods on which the GST tax has been charged have not been exempted under the GST Tax Act or the rules made thereunder and the amount charged on Account of GST Tax on these goods are not more than that what is payable under the provisions of the relevant Act or the Rules made thereunder<br>
                    <strong style="margin-top: 4px; display: inline-block;">E. & O. E.</strong>
                </td>
                @unless ($data['is_sales_invoice'] ?? false)
                <td class="footer-sig-cust">
                    Customer Signature
                </td>
                <td class="footer-sig-auth">
                    @if($hasValue($data['company']['name'] ?? null))
                        <div style="font-size: 7.5pt; margin-bottom: 4px;">For <strong class="capitalize">{{ $data['company']['name'] }}</strong></div>
                    @endif
                    @if (($pdfSettings['show_seal_signature'] ?? true) && !empty($data['company']['seal_sign_path']))
                        @php $sealUrl = $resolveAssetPath($data['company']['seal_sign_path']); @endphp
                        @if(!empty($sealUrl))
                            <div style="margin: 2px 0 4px;">
                                <img src="{{ $sealUrl }}" alt="Company seal and signature" style="max-height: 60px; max-width: 130px; vertical-align: middle;" />
                            </div>
                        @endif
                    @endif
                    <div>Authorised Signatory</div>
                </td>
                @endunless
            </tr>
        </table>
    @endif

    @include(($data['is_sales_invoice'] ?? false) ? 'pdfs.partials._invoice_closing' : 'pdfs.partials._footer', ['document' => $data['invoice'] ?? null])
</div>
</body>
</html>
