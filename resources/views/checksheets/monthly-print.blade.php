<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MTC-Fo-001 · {{ $report['machine']->code }} · {{ $report['month_name'] }} {{ $report['year'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px;
            background: #eef2f7;
            color: #111827;
            font: 10.5px/1.3 Arial, "Segoe UI", sans-serif;
        }
        .toolbar {
            max-width: 1120px;
            margin: 0 auto 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .toolbar a, .toolbar button {
            padding: 8px 14px;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            font: 600 13px/1.2 "Segoe UI", Arial, sans-serif;
            text-decoration: none;
            cursor: pointer;
        }
        .toolbar a { background: #fff; color: #1e293b; }
        .toolbar button { background: #265bdb; color: #fff; border-color: #265bdb; }

        .sheet {
            max-width: 1120px;
            margin: 0 auto;
            background: #fff;
            padding: 16px 20px 14px;
            border: 1px solid #cbd5e1;
        }
        .company {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .3px;
            margin-bottom: 2px;
        }
        .doc-title {
            text-align: center;
            font-size: 15px;
            font-weight: 700;
            margin: 2px 0 10px;
        }
        table.meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 10.5px;
        }
        table.meta td {
            padding: 2px 4px;
            vertical-align: bottom;
        }
        table.meta td.lbl { white-space: nowrap; }
        table.meta td.colon { width: 10px; text-align: center; }
        table.meta td.val {
            border-bottom: 1px solid #111827;
            min-width: 120px;
            font-weight: 600;
        }

        table.grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border: 1.4px solid #111827;
        }
        table.grid th, table.grid td {
            border: 1px solid #111827;
            padding: 2px 3px;
            vertical-align: middle;
            word-wrap: break-word;
        }
        table.grid th {
            text-align: center;
            font-weight: 700;
            background: #fff;
        }
        col.col-no { width: 26px; }
        col.col-item { width: 220px; }
        col.col-day { width: 21px; }
        col.col-note { width: 130px; }

        .th-day { font-size: 8.5px; padding: 2px 1px !important; }
        .td-no { text-align: center; font-weight: 600; }
        .td-item-title { font-weight: 600; font-size: 9.5px; line-height: 1.2; }
        .td-item-std { font-size: 9px; line-height: 1.2; color: #1f2937; }
        .td-sub { padding-left: 8px !important; font-size: 9px; line-height: 1.2; }
        .td-day { text-align: center; font-size: 9px; font-weight: 700; padding: 2px 1px !important; }
        .td-day.is-x { color: #b91c1c; }
        .td-day.is-na { font-size: 7.5px; color: #4b5563; }
        .td-day.is-sb { background: #e5e7eb; color: #374151; font-size: 7px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .td-day.is-blank { background: #fafafa; }
        .td-note { font-size: 8.5px; vertical-align: top !important; line-height: 1.25; }
        .td-initials-lbl { font-size: 10px; font-weight: 600; padding: 4px 5px !important; }
        .td-initial { text-align: center; font-size: 7.5px; font-weight: 700; padding: 2px 0 !important; }
        .td-initial.is-sb { background: #e5e7eb; color: #374151; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        .footer-box {
            border: 1.4px solid #111827;
            border-top: 0;
            padding: 8px 10px 10px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
        }
        .legend p { margin: 0 0 6px; font-size: 10px; }
        .legend-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 4px 0 4px 46px;
            font-size: 10px;
        }
        .legend-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 16px;
            border: 1px solid #111827;
            font-weight: 700;
            font-size: 9.5px;
        }
        .legend-first {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 4px 0;
            font-size: 10px;
        }

        table.sign {
            border-collapse: collapse;
            width: 230px;
            text-align: center;
            font-size: 10px;
            margin-top: 8px;
        }
        table.sign th, table.sign td {
            border: 1px solid #111827;
            padding: 3px 6px;
        }
        table.sign .sig-space { height: 46px; vertical-align: bottom; font-size: 9px; font-weight: 600; }

        .doc-footer {
            margin-top: 5px;
            font-size: 9.5px;
        }

        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { border: 0; padding: 0; max-width: none; }
            @page { size: A4 landscape; margin: 8mm 9mm; }
        }
    </style>
</head>
<body>
@php
    $machine = $report['machine'];
    $daysInMonth = $report['days_in_month'];
@endphp

<div class="toolbar">
    <a href="{{ route('machines.monthly-report', ['machine' => $machine->id, 'month' => $report['month'], 'year' => $report['year']]) }}">← Kembali ke Rekap</a>
    <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
</div>

<div class="sheet">
    <div class="company">PT HYDRAXLE PERKASA</div>
    <div class="doc-title">Daftar Pemeriksaan Harian Mesin dan Peralatan</div>

    <table class="meta">
        <tr>
            <td class="lbl" style="width: 18%;">Nama Mesin / Peralatan *)</td>
            <td class="colon">:</td>
            <td class="val" style="width: 22%;">{{ $machine->name }}</td>
            <td style="width: 3%;"></td>
            <td class="lbl" style="width: 8%;">Seksi</td>
            <td class="colon">:</td>
            <td class="val" style="width: 17%;">{{ $machine->department?->name ?? '' }}</td>
            <td style="width: 3%;"></td>
            <td class="lbl" style="width: 10%;">Sub Seksi</td>
            <td class="colon">:</td>
            <td class="val" style="width: 16%;">{{ $machine->location?->name ?? '' }}</td>
        </tr>
        <tr>
            <td class="lbl">No. Identitas Mesin / Peralatan</td>
            <td class="colon">:</td>
            <td class="val">{{ $machine->code }}</td>
            <td></td>
            <td class="lbl">Bulan</td>
            <td class="colon">:</td>
            <td class="val">{{ $report['month_name'] }}</td>
            <td></td>
            <td class="lbl">Tahun</td>
            <td class="colon">:</td>
            <td class="val">{{ $report['year'] }}</td>
        </tr>
    </table>

    <table class="grid">
        <colgroup>
            <col class="col-no">
            <col class="col-item">
            @for($d = 1; $d <= 31; $d++)
                <col class="col-day">
            @endfor
            <col class="col-note">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">No</th>
                <th rowspan="2">Daftar Pemeriksaan</th>
                <th colspan="31">Tanggal</th>
                <th rowspan="2">Keterangan</th>
            </tr>
            <tr>
                @for($d = 1; $d <= 31; $d++)
                    <th class="th-day">{{ $d }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @foreach($report['structured'] as $entry)
                @if(!empty($entry['is_group']))
                    @php
                        $groupNotes = [];
                        foreach ($entry['children'] as $c) {
                            foreach ($report['row_notes'][$c['index']] ?? [] as $n) {
                                $groupNotes[] = $c['title'].': '.$n;
                            }
                        }
                    @endphp
                    <tr>
                        <td rowspan="{{ count($entry['children']) + 1 }}" class="td-no">{{ $entry['number'] }}</td>
                        <td class="td-item-title">{{ $entry['title'] }}</td>
                        @for($d = 1; $d <= 31; $d++)
                            <td class="td-day is-blank"></td>
                        @endfor
                        <td rowspan="{{ count($entry['children']) + 1 }}" class="td-note">
                            @foreach($groupNotes as $gn)
                                <div>{{ $gn }}</div>
                            @endforeach
                        </td>
                    </tr>
                    @foreach($entry['children'] as $child)
                        @php $idx = $child['index']; @endphp
                        <tr>
                            <td class="td-sub">- {{ $child['title'] }}</td>
                            @for($d = 1; $d <= 31; $d++)
                                @php $cell = $d <= $daysInMonth ? ($report['matrix'][$idx][$d] ?? ['symbol' => '', 'value' => null]) : ['symbol' => '', 'value' => null]; @endphp
                                <td class="td-day {{ $cell['value'] === 'NG' ? 'is-x' : ($cell['value'] === 'NA' ? 'is-na' : ($cell['value'] === 'SB' ? 'is-sb' : '')) }} {{ $d > $daysInMonth ? 'is-blank' : '' }}">{{ $cell['symbol'] }}</td>
                            @endfor
                        </tr>
                    @endforeach
                @else
                    @php $idx = $entry['index']; @endphp
                    <tr>
                        <td class="td-no">{{ $entry['number'] }}</td>
                        <td>
                            <div class="td-item-title">{{ $entry['title'] }}</div>
                            @if(!empty($entry['standard']))
                                <div class="td-item-std">{{ $entry['standard'] }}</div>
                            @endif
                        </td>
                        @for($d = 1; $d <= 31; $d++)
                            @php $cell = $d <= $daysInMonth ? ($report['matrix'][$idx][$d] ?? ['symbol' => '', 'value' => null]) : ['symbol' => '', 'value' => null]; @endphp
                            <td class="td-day {{ $cell['value'] === 'NG' ? 'is-x' : ($cell['value'] === 'NA' ? 'is-na' : ($cell['value'] === 'SB' ? 'is-sb' : '')) }} {{ $d > $daysInMonth ? 'is-blank' : '' }}">{{ $cell['symbol'] }}</td>
                        @endfor
                        <td class="td-note">
                            @foreach($report['row_notes'][$idx] ?? [] as $rn)
                                <div>{{ $rn }}</div>
                            @endforeach
                        </td>
                    </tr>
                @endif
            @endforeach
            <tr>
                <td colspan="2" class="td-initials-lbl">Inisial Pelaksana Preventive Maintenance Harian</td>
                @for($d = 1; $d <= 31; $d++)
                    @php $initVal = $d <= $daysInMonth ? ($report['day_initials'][$d] ?? '') : ''; @endphp
                    <td class="td-initial {{ $initVal === 'SB' ? 'is-sb' : '' }} {{ $d > $daysInMonth ? 'is-blank' : '' }}">{{ $initVal }}</td>
                @endfor
                <td class="td-note">
                    @foreach($report['standby_notes'] ?? [] as $sn)
                        <div>{{ $sn }}</div>
                    @endforeach
                </td>
            </tr>
        </tbody>
    </table>

    <div class="footer-box">
        <div class="legend">
            <p>Keterangan : *) coret yang tidak perlu</p>
            <div class="legend-first">
                <span style="width: 38px;">Catatan :</span>
                <span class="legend-box">V</span>
                <span>Good</span>
            </div>
            <div class="legend-row">
                <span class="legend-box">X</span>
                <span>No Good</span>
            </div>
            @if($report['has_na'])
                <div class="legend-row">
                    <span class="legend-box">NA</span>
                    <span>Not Available</span>
                </div>
            @endif
            @if($report['has_standby'])
                <div class="legend-row">
                    <span class="legend-box" style="background: #e5e7eb; -webkit-print-color-adjust: exact; print-color-adjust: exact;">SB</span>
                    <span>Standby / Tidak Beroperasi</span>
                </div>
            @endif
            @if($report['is_full_month_standby'])
                <p style="margin-top: 6px; font-weight: 600;">Catatan: Mesin berada dalam status Standby sepanjang periode bulan {{ $report['month_name'] }} {{ $report['year'] }}.</p>
            @endif
        </div>

        <table class="sign">
            <thead>
                <tr>
                    <th colspan="2">Diperiksa oleh</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="sig-space">{{ $kasieProduksi }}</td>
                    <td class="sig-space">{{ $kasieMtc }}</td>
                </tr>
                <tr>
                    <td>Kasie Produksi</td>
                    <td>Kasie MTC</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="doc-footer">{{ $report['document_code'] }}</div>
</div>
</body>
</html>
