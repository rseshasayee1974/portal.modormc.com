{{--
Author: ragul-onemodo
Created: 2026-11-30 08:08:08 Asia/Calcutta (UTC+05:30)
--}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Specimen Labels – {{ $sample->sample_no }}</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #111; margin: 0; }
        h1 { font-size: 12px; margin: 0 0 2px; }
        .meta { font-size: 8.5px; color: #444; margin-bottom: 6px; }
        table.grid { width: 100%; border-collapse: separate; border-spacing: 3mm; }
        td.label { width: 33.3%; border: 1px dashed #777; padding: 2mm; vertical-align: top; height: 36mm; }
        .inner { width: 100%; border-collapse: collapse; }
        .qr { width: 24mm; vertical-align: top; }
        .qr img { width: 24mm; height: 24mm; }
        .code { font-family: DejaVu Sans Mono, monospace; font-size: 9px; font-weight: bold; word-break: break-all; }
        .row { margin-top: 1px; }
        .muted { color: #555; }
        .age { display: inline-block; padding: 1px 4px; border: 1px solid #111; font-weight: bold; margin-top: 2px; }
    </style>
</head>
<body>
    <h1>Concrete Specimen Labels</h1>
    <div class="meta">
        Sample {{ $sample->sample_no }}
        @if ($sample->concreteGrade) · Grade {{ $sample->concreteGrade->name }} @endif
        @if ($sample->customer) · {{ $sample->customer->legal_name }} @endif
        @if ($sample->site_name) · {{ $sample->site_name }} @endif
        @if ($sample->structure_element) · {{ $sample->structure_element }} @endif
        · {{ count($labels) }} specimen(s)
    </div>

    <table class="grid">
        @foreach (array_chunk($labels, 3) as $row)
            <tr>
                @foreach ($row as $label)
                    <td class="label">
                        <table class="inner">
                            <tr>
                                <td class="qr"><img src="{{ $label['qr'] }}" alt="{{ $label['code'] }}"></td>
                                <td style="padding-left: 2mm; vertical-align: top;">
                                    <div class="code">{{ $label['code'] }}</div>
                                    <div class="row"><span class="age">{{ $label['age'] }}</span> &nbsp;{{ is_numeric($label['specimen_no']) ? 'No. '.$label['specimen_no'] : $label['specimen_no'] }}</div>
                                    <div class="row"><span class="muted">Cast:</span> {{ $label['cast_on'] }}</div>
                                    <div class="row"><span class="muted">Test due:</span> {{ $label['test_on'] }}</div>
                                    @if ($sample->concreteGrade)
                                        <div class="row"><span class="muted">Grade:</span> {{ $sample->concreteGrade->name }}</div>
                                    @endif
                                    <div class="row muted">{{ $sample->sample_no }}</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                @endforeach
                @for ($i = count($row); $i < 3; $i++)
                    <td></td>
                @endfor
            </tr>
        @endforeach
    </table>
</body>
</html>
