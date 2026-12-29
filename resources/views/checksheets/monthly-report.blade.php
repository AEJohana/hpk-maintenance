@extends('layout')
@section('title', 'Rekap Bulanan · '.$report['machine']->code)
@section('content')

@php
    $machine = $report['machine'];
    $daysInMonth = $report['days_in_month'];
@endphp

<div class="form-back-bar" style="margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <a class="button secondary" href="{{ route('checksheets.reports.index', ['month' => $report['month'], 'year' => $report['year']]) }}">← Daftar Laporan Bulanan</a>
    <a class="button secondary" href="{{ route('machines.show', $machine) }}">Detail Mesin {{ $machine->code }}</a>
</div>

<div class="heading">
    <div>
        <small class="muted">{{ $report['document_code'] }}</small>
        <h1>{{ $machine->code }} · {{ $machine->name }}</h1>
        <p class="muted">
            Area: <strong>{{ $machine->location?->area ?? '-' }}</strong> ·
            Lokasi / Line: <strong>{{ $machine->location?->name ?? '-' }}</strong> ·
            Template: <strong>{{ $report['template_name'] }}</strong>
        </p>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px;">
        <form method="get" action="{{ route('machines.monthly-report', $machine) }}" style="display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap;">
            <div class="filter-group">
                <label for="rep-month">Bulan</label>
                <select id="rep-month" name="month">
                    @foreach($months as $mNum => $mLabel)
                        <option value="{{ $mNum }}" @selected($report['month'] === $mNum)>{{ $mLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label for="rep-year">Tahun</label>
                <input id="rep-year" type="number" name="year" value="{{ $report['year'] }}" min="2020" max="2099" style="width: 100px; min-height: 40px;">
            </div>
            <button type="submit" class="secondary">Tampilkan</button>
        </form>

        <form method="get" action="{{ route('machines.monthly-report.print', $machine) }}" target="_blank" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
            <input type="hidden" name="month" value="{{ $report['month'] }}">
            <input type="hidden" name="year" value="{{ $report['year'] }}">
            <div class="filter-group">
                <label for="p-prod">Nama Kasie Produksi (opsional)</label>
                <input id="p-prod" type="text" name="kasie_produksi" placeholder="Kosongkan untuk tulis tangan" style="min-height: 40px;">
            </div>
            <div class="filter-group">
                <label for="p-mtc">Nama Kasie MTC (opsional)</label>
                <input id="p-mtc" type="text" name="kasie_mtc" placeholder="Kosongkan untuk tulis tangan" style="min-height: 40px;">
            </div>
            <button type="submit" class="button">Cetak / Simpan PDF (MTC-Fo-001)</button>
        </form>
    </div>
</div>

<div class="monthly-kpi-grid">
    <div class="card monthly-kpi">
        <span class="muted">Hari Diperiksa</span>
        <strong>{{ $report['summary']['days_checked'] }} / {{ $daysInMonth }}</strong>
    </div>
    <div class="card monthly-kpi">
        <span class="muted">Hari Terverifikasi</span>
        <strong>{{ $report['summary']['days_verified'] }}</strong>
    </div>
    <div class="card monthly-kpi">
        <span class="muted">Total Good (V)</span>
        <strong style="color: var(--green);">{{ $report['summary']['ok_count'] }}</strong>
    </div>
    <div class="card monthly-kpi">
        <span class="muted">Total No Good (X)</span>
        <strong style="color: var(--red);">{{ $report['summary']['ng_count'] }}</strong>
    </div>
    @if($report['has_na'])
        <div class="card monthly-kpi">
            <span class="muted">Total N/A</span>
            <strong>{{ $report['summary']['na_count'] }}</strong>
        </div>
    @endif
    @if($report['has_standby'])
        <div class="card monthly-kpi">
            <span class="muted">Hari Standby (SB)</span>
            <strong>{{ $report['summary']['days_standby'] }}</strong>
        </div>
    @endif
</div>

@if($report['is_full_month_standby'])
    <div class="alert" style="margin-bottom: 16px;">
        @include('partials.icon', ['name' => 'alert'])
        <div>
            <strong>Mesin Standby Penuh Bulan Ini:</strong>
            Mesin berada dalam status Standby sepanjang periode berjalan bulan {{ $report['month_name'] }} {{ $report['year'] }} sehingga pemeriksaan harian tidak dilakukan.
        </div>
    </div>
@endif

<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
        <h2 style="margin: 0;">Matriks Pemeriksaan · {{ $report['month_name'] }} {{ $report['year'] }}</h2>
        <div class="check-legend-inline">
            <span class="badge verified">V = Good</span>
            <span class="badge rejected">X = No Good</span>
            @if($report['has_na'])
                <span class="badge draft">NA = Not Available</span>
            @endif
            @if($report['has_standby'])
                <span class="badge standby">SB = Standby / Tidak Beroperasi</span>
            @endif
        </div>
    </div>

    @if(empty($report['structured']))
        <p class="muted">Mesin ini belum memiliki template checksheet atau riwayat pemeriksaan pada bulan ini.</p>
    @else
        <div class="table-wrap">
            <table class="mtc-matrix-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="mtc-sticky-no" style="width: 38px;">No</th>
                        <th rowspan="2" class="mtc-sticky-item" style="min-width: 220px;">Daftar Pemeriksaan</th>
                        <th colspan="{{ $daysInMonth }}">Tanggal</th>
                        <th rowspan="2" style="min-width: 170px;">Keterangan</th>
                    </tr>
                    <tr>
                        @for($d = 1; $d <= $daysInMonth; $d++)
                            @php $dayInsp = $report['inspections_by_day'][$d] ?? null; @endphp
                            <th style="min-width: 28px;">
                                @if($dayInsp)
                                    <a href="{{ route('inspections.show', $dayInsp) }}" title="Buka pemeriksaan tanggal {{ $d }}/{{ $report['month'] }} ({{ $dayInsp->status }})">{{ $d }}</a>
                                @else
                                    {{ $d }}
                                @endif
                            </th>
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
                            <tr class="mtc-group-row">
                                <td rowspan="{{ count($entry['children']) + 1 }}" class="mtc-center mtc-sticky-no">{{ $entry['number'] }}</td>
                                <td class="mtc-group-title mtc-sticky-item">{{ $entry['title'] }}</td>
                                @for($d = 1; $d <= $daysInMonth; $d++)
                                    <td class="mtc-blank"></td>
                                @endfor
                                <td rowspan="{{ count($entry['children']) + 1 }}" class="mtc-notes-cell">
                                    @foreach($groupNotes as $gn)
                                        <div>{{ $gn }}</div>
                                    @endforeach
                                </td>
                            </tr>
                            @foreach($entry['children'] as $child)
                                @php $idx = $child['index']; @endphp
                                <tr>
                                    <td class="mtc-sub-title mtc-sticky-item">- {{ $child['title'] }}</td>
                                    @for($d = 1; $d <= $daysInMonth; $d++)
                                        @php $cell = $report['matrix'][$idx][$d] ?? ['symbol' => '', 'value' => null, 'inspection_id' => null]; @endphp
                                        <td class="mtc-cell {{ $cell['value'] === 'OK' ? 'cell-ok' : ($cell['value'] === 'NG' ? 'cell-ng' : ($cell['value'] === 'NA' ? 'cell-na' : ($cell['value'] === 'SB' ? 'cell-sb' : ''))) }}" @if($cell['value'] === 'SB') title="{{ $cell['note'] ?: 'Standby' }}" @endif>
                                            @if($cell['symbol'] !== '' && $cell['inspection_id'])
                                                <a href="{{ route('inspections.show', $cell['inspection_id']) }}" title="{{ $cell['note'] ?: $cell['symbol'] }}">{{ $cell['symbol'] }}</a>
                                            @else
                                                {{ $cell['symbol'] }}
                                            @endif
                                        </td>
                                    @endfor
                                </tr>
                            @endforeach
                        @else
                            @php $idx = $entry['index']; @endphp
                            <tr>
                                <td class="mtc-center mtc-sticky-no">{{ $entry['number'] }}</td>
                                <td class="mtc-sticky-item">
                                    <div class="mtc-item-title">{{ $entry['title'] }}</div>
                                    @if(!empty($entry['standard']))
                                        <div class="mtc-item-std">{{ $entry['standard'] }}</div>
                                    @endif
                                </td>
                                @for($d = 1; $d <= $daysInMonth; $d++)
                                    @php $cell = $report['matrix'][$idx][$d] ?? ['symbol' => '', 'value' => null, 'inspection_id' => null]; @endphp
                                    <td class="mtc-cell {{ $cell['value'] === 'OK' ? 'cell-ok' : ($cell['value'] === 'NG' ? 'cell-ng' : ($cell['value'] === 'NA' ? 'cell-na' : ($cell['value'] === 'SB' ? 'cell-sb' : ''))) }}" @if($cell['value'] === 'SB') title="{{ $cell['note'] ?: 'Standby' }}" @endif>
                                        @if($cell['symbol'] !== '' && $cell['inspection_id'])
                                            <a href="{{ route('inspections.show', $cell['inspection_id']) }}" title="{{ $cell['note'] ?: $cell['symbol'] }}">{{ $cell['symbol'] }}</a>
                                        @else
                                            {{ $cell['symbol'] }}
                                        @endif
                                    </td>
                                @endfor
                                <td class="mtc-notes-cell">
                                    @foreach($report['row_notes'][$idx] ?? [] as $rn)
                                        <div>{{ $rn }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    <tr class="mtc-initials-row">
                        <td colspan="2"><strong>Inisial Pelaksana Preventive Maintenance Harian</strong></td>
                        @for($d = 1; $d <= $daysInMonth; $d++)
                            @php $initVal = $report['day_initials'][$d] ?? ''; @endphp
                            <td class="mtc-center {{ $initVal === 'SB' ? 'cell-sb' : '' }}">{{ $initVal }}</td>
                        @endfor
                        <td class="mtc-notes-cell">
                            @foreach($report['standby_notes'] ?? [] as $sn)
                                <div>{{ $sn }}</div>
                            @endforeach
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
