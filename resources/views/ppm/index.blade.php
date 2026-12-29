@extends('layout')
@section('title', 'Permohonan Perbaikan Mesin / Alat (PPM)')
@section('content')
<div class="heading">
    <div>
        <h1>Permohonan Perbaikan Mesin / Alat (PPM)</h1>
        <p class="muted">
            @if($canViewMaintenanceSection)
                Kelola permohonan perbaikan, penomoran NO. P/P, tindakan perbaikan, spare part, dan serah terima.
            @else
                Ajukan permohonan perbaikan mesin/alat, pantau penyelesaian, dan lakukan serah terima hasil perbaikan.
            @endif
        </p>
    </div>
    @can('ppm.create')
        <a class="button" href="{{ route('ppm.create') }}">+ Buat Permohonan (PPM)</a>
    @endcan
</div>

<div class="stats">
    <div class="stat">
        <small>Total PPM</small>
        <strong>{{ $stats['total'] }}</strong>
    </div>
    <div class="stat">
        <small>Menunggu Diproses</small>
        <strong>{{ $stats['waiting_function_head'] + $stats['waiting_maintenance'] }}</strong>
    </div>
    <div class="stat">
        <small>Dalam Perbaikan / Closing</small>
        <strong>{{ $stats['in_progress'] + $stats['waiting_closing'] }}</strong>
    </div>
    <div class="stat">
        <small>Selesai &amp; Diterima</small>
        <strong>{{ $stats['completed'] }}</strong>
    </div>
    <div class="stat">
        <small>Mendesak Aktif</small>
        <strong>{{ $stats['urgent_open'] }}</strong>
    </div>
</div>

<form method="get" action="{{ route('ppm.index') }}" class="filter-bar">
    <div class="filter-group">
        <label for="filter-status">Status</label>
        <select id="filter-status" name="status">
            <option value="">Semua Status</option>
            @foreach(\App\Models\RepairRequest::statusLabels() as $key => $label)
                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="filter-group">
        <label for="filter-urgency">Urgensi</label>
        <select id="filter-urgency" name="urgency">
            <option value="">Semua Urgensi</option>
            @foreach(\App\Models\RepairRequest::urgencyLabels() as $key => $label)
                <option value="{{ $key }}" @selected(($filters['urgency'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @if($locations->isNotEmpty())
        <div class="filter-group">
            <label for="filter-loc">Area / Lokasi</label>
            <select id="filter-loc" name="location_id">
                <option value="">Semua Lokasi</option>
                @foreach($locations as $loc)
                    <option value="{{ $loc->id }}" @selected((string) ($filters['location_id'] ?? '') === (string) $loc->id)>{{ $loc->area }} / {{ $loc->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="filter-group filter-search">
        <label for="filter-q">Cari</label>
        <div class="search-input-wrap">
            <input id="filter-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="No. P/P, nama/kode mesin, seksi, kerusakan...">
            <button type="submit">Filter</button>
            @if(!empty(array_filter($filters)))
                <a class="button secondary" href="{{ route('ppm.index') }}">Reset</a>
            @endif
        </div>
    </div>
</form>

<div class="card">
    <h2>Daftar Permohonan Perbaikan</h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">NO. P/P</th>
                    <th scope="col" role="columnheader">Tanggal Rusak</th>
                    <th scope="col" role="columnheader">Mesin / Alat</th>
                    <th scope="col" role="columnheader">Seksi / Sub. Seksi</th>
                    <th scope="col" role="columnheader">Urgensi</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($repairRequests as $item)
                    <tr role="row">
                        <td data-label="NO. P/P" role="cell">
                            <div>
                                @if($item->pp_number)
                                    <strong>{{ $item->pp_number }}</strong>
                                @else
                                    <span class="muted">Belum terbit</span>
                                @endif
                                <small style="display:block;">PPM #{{ $item->id }}</small>
                            </div>
                        </td>
                        <td data-label="Tanggal Rusak" role="cell">
                            <div>
                                {{ $item->broken_at->format('d/m/Y H:i') }}
                                <small style="display:block;">Pemohon: {{ $item->requested_by_name }}</small>
                            </div>
                        </td>
                        <td data-label="Mesin / Alat" role="cell">
                            <div>
                                <strong>{{ $item->machine_name }}</strong>
                                <small style="display:block;">No: {{ $item->machine_code }}</small>
                            </div>
                        </td>
                        <td data-label="Seksi / Sub. Seksi" role="cell">
                            <div>
                                {{ $item->section_name }}
                                @if($item->sub_section_name)
                                    <small style="display:block;">{{ $item->sub_section_name }}</small>
                                @endif
                            </div>
                        </td>
                        <td data-label="Urgensi" role="cell">
                            <div>@include('status', ['status' => $item->urgency])</div>
                        </td>
                        <td data-label="Status" role="cell">
                            <div>@include('status', ['status' => $item->status])</div>
                        </td>
                        <td data-label="Aksi" role="cell">
                            <div class="table-actions">
                                <a class="button small-btn" href="{{ route('ppm.show', $item) }}">Detail</a>
                                <a class="button secondary small-btn" href="{{ route('ppm.print-compact', $item) }}" target="_blank" title="Cetak Arsip Ringkas 1/2 A4 dengan QR">1/2 A4</a>
                                <a class="button secondary small-btn" href="{{ route('ppm.print', $item) }}" target="_blank" title="Cetak Format Lengkap A4">A4</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row">
                        <td colspan="7" role="cell">Belum ada data Permohonan Perbaikan Mesin / Alat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $repairRequests->links() }}
</div>
@endsection
