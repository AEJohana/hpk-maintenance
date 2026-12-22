@extends('layout')
@section('title', 'Laporan Bulanan Daily Check (MTC-Fo-001)')
@section('content')

<div class="heading">
    <div>
        <h1>Laporan Bulanan Pemeriksaan Harian (MTC-Fo-001)</h1>
        <p class="muted">Pilih mesin serta bulan/tahun untuk melihat matriks tanggal 1-31 dan mencetak lembar resmi format MTC-Fo-001.</p>
    </div>
    @can('checklists.view')
        <a class="button secondary" href="{{ route('checksheets.index') }}">← Daftar Template Checksheet</a>
    @endcan
</div>

<div class="card">
    <form method="get" action="{{ route('checksheets.reports.index') }}" class="filter-bar">
        <div class="filter-group">
            <label for="mr-month">Bulan</label>
            <select id="mr-month" name="month">
                @foreach($months as $mNum => $mLabel)
                    <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mLabel }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="mr-year">Tahun</label>
            <input id="mr-year" type="number" name="year" value="{{ $year }}" min="2020" max="2099" style="width: 100px; min-height: 40px;">
        </div>
        <div class="filter-group">
            <label for="mr-dept">Bagian</label>
            <select id="mr-dept" name="department_id">
                <option value="">Semua Bagian</option>
                @foreach($departments as $d)
                    <option value="{{ $d->id }}" @selected((string) $departmentId === (string) $d->id)>{{ $d->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="mr-loc">Lokasi / Line</label>
            <select id="mr-loc" name="location_id">
                <option value="">Semua Lokasi</option>
                @foreach($locations as $l)
                    <option value="{{ $l->id }}" @selected((string) $locationId === (string) $l->id)>{{ $l->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="mr-status">Status Operasional</label>
            <select id="mr-status" name="status">
                <option value="all" @selected(($statusFilter ?? 'all') === 'all')>Semua Mesin</option>
                <option value="operating" @selected(($statusFilter ?? 'all') === 'operating')>Beroperasi</option>
                <option value="standby" @selected(($statusFilter ?? 'all') === 'standby')>Ada Standby (SB)</option>
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="mr-q">Cari Mesin</label>
            <div class="search-input-wrap">
                <input id="mr-q" type="search" name="q" value="{{ $q }}" placeholder="Kode mesin, nama mesin, atau nama form...">
                <button type="submit" class="secondary">Tampilkan</button>
                <a href="{{ route('checksheets.reports.index') }}" class="button secondary">Reset</a>
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead>
                <tr>
                    <th>Kode &amp; Nama Mesin</th>
                    <th>Seksi / Sub Seksi</th>
                    <th>Template Checksheet</th>
                    <th>Isian {{ $months[$month] }} {{ $year }}</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($machines as $m)
                    @php
                        $templateName = $m->schedules->first()?->checklist?->name ?? $m->form_name;
                    @endphp
                    <tr>
                        <td data-label="Mesin">
                            <strong>{{ $m->code }}</strong> · {{ $m->name }}
                        </td>
                        <td data-label="Seksi / Sub Seksi">
                            {{ $m->department?->name ?? '-' }} · {{ $m->location?->name ?? '-' }}
                        </td>
                        <td data-label="Template">
                            @if($templateName)
                                <span class="badge draft">{{ $templateName }}</span>
                            @else
                                <span class="muted">Belum terhubung</span>
                            @endif
                        </td>
                        <td data-label="Isian Bulan Ini">
                            @if($m->monthly_submitted_count > 0)
                                <span class="badge verified">{{ $m->monthly_submitted_count }} hari terisi</span>
                            @endif
                            @if($m->standbys->isNotEmpty())
                                <span class="badge standby">{{ $m->monthly_submitted_count === 0 ? 'Standby Bulan Ini' : 'Ada Standby (SB)' }}</span>
                            @elseif($m->monthly_submitted_count === 0)
                                <span class="badge pending">0 hari</span>
                            @endif
                        </td>
                        <td data-label="Aksi">
                            <div class="table-actions">
                                <a class="button secondary small-btn" href="{{ route('machines.monthly-report', ['machine' => $m->id, 'month' => $month, 'year' => $year]) }}">Buka Rekap</a>
                                <a class="button small-btn" target="_blank" href="{{ route('machines.monthly-report.print', ['machine' => $m->id, 'month' => $month, 'year' => $year]) }}">Cetak MTC-Fo-001</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty-state">Tidak ada mesin aktif yang ditemukan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top: 20px;">
        {{ $machines->links() }}
    </div>
</div>
@endsection
