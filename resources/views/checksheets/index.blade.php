@extends('layout')
@section('title', 'Custom Daily Checksheet')
@section('content')

<div class="heading">
    <div>
        <h1>Custom Daily Checksheet (MTC-Fo-001)</h1>
        <p class="muted">Kelola template pemeriksaan harian per jenis mesin, atur butir beranak dan opsi NA, tetapkan ke mesin, serta cetak rekap bulanan.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('checksheets.reports.index') }}">Laporan Bulanan (MTC-Fo-001)</a>
        @can('checklists.create')
            <a class="button" href="{{ route('checksheets.create') }}">+ Buat Template Checksheet</a>
        @endcan
    </div>
</div>

<div class="card">
    <div class="admin-toolbar">
        <div>
            <h2>Daftar Template Checksheet</h2>
            <p class="muted" style="margin: 0;">Total template: {{ $records->total() }} formulir</p>
        </div>
    </div>

    <form method="get" action="{{ route('checksheets.index') }}" class="filter-bar">
        <div class="filter-group">
            <label for="cs-status">Status</label>
            <select id="cs-status" name="status" onchange="this.form.submit()">
                <option value="active" @selected($status === 'active')>Hanya Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Hanya Nonaktif</option>
                <option value="all" @selected($status === 'all')>Semua Status</option>
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="cs-q">Pencarian</label>
            <div class="search-input-wrap">
                <input id="cs-q" type="search" name="q" value="{{ $q }}" placeholder="Cari nama template, kode dokumen, atau catatan...">
                <button type="submit" class="secondary">Cari</button>
                @if($q !== '' || $status !== 'active')
                    <a href="{{ route('checksheets.index') }}" class="button secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Nama Template &amp; Kode Dokumen</th>
                    <th scope="col" role="columnheader" class="col-nowrap">Struktur Pemeriksaan</th>
                    <th scope="col" role="columnheader" class="col-nowrap">Mesin Terhubung</th>
                    <th scope="col" role="columnheader" class="col-nowrap">Status</th>
                    <th scope="col" role="columnheader" class="col-actions">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($records as $r)
                    @php
                        $groupCount = count($r->normalizedItems());
                        $flatCount = count($r->flatItems());
                        $hasNa = \App\Services\ChecklistSchema::hasAllowNa($r->items ?? []);
                    @endphp
                    <tr role="row">
                        <td data-label="Nama Template" role="cell">
                            <div>
                                <strong>{{ $r->name }}</strong>
                                <div class="muted" style="font-size: 11px;">{{ $r->effectiveDocumentCode() }}</div>
                                @if($r->description)
                                    <div class="muted" style="font-size: 12px; margin-top: 2px;">{{ $r->description }}</div>
                                @endif
                            </div>
                        </td>
                        <td data-label="Struktur" role="cell" class="col-nowrap">
                            <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                                <span class="badge draft">{{ $groupCount }} nomor · {{ $flatCount }} poin</span>
                                @if($hasNa)
                                    <span class="badge normal">Ada NA</span>
                                @endif
                            </div>
                        </td>
                        <td data-label="Mesin Terhubung" role="cell" class="col-nowrap">
                            <span class="badge normal">{{ $r->machines_count ?? 0 }} mesin</span>
                        </td>
                        <td data-label="Status" role="cell" class="col-nowrap">
                            @if($r->active)
                                <span class="badge verified">Aktif</span>
                            @else
                                <span class="badge rejected">Nonaktif</span>
                            @endif
                        </td>
                        <td data-label="Aksi" role="cell" class="col-actions">
                            <div class="table-actions">
                                <a class="button secondary small-btn" href="{{ route('checksheets.preview', $r) }}">Preview</a>
                                @can('checklists.assign')
                                    <a class="button secondary small-btn" href="{{ route('checksheets.assign.form', $r) }}">Tetapkan Mesin</a>
                                @endcan
                                @can('checklists.create')
                                    <form method="post" action="{{ route('checksheets.clone', $r) }}">
                                        @csrf
                                        <button type="submit" class="button secondary small-btn">Duplikat</button>
                                    </form>
                                @endcan
                                @can('checklists.update')
                                    <a class="button secondary small-btn" href="{{ route('checksheets.edit', $r) }}">Edit Form</a>
                                    <form method="post" action="{{ route('checksheets.toggle-active', ['checklist' => $r->id, 'status' => $status]) }}" onsubmit="return confirm('Apakah Anda yakin ingin {{ $r->active ? 'menonaktifkan' : 'mengaktifkan' }} template ini?')">
                                        @csrf
                                        <button type="submit" class="button small-btn {{ $r->active ? 'btn-deactivate' : 'btn-activate' }}">
                                            {{ $r->active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row">
                        <td colspan="5" role="cell" class="empty-state">
                            <p>Belum ada template checksheet yang sesuai filter.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top: 20px;">
        {{ $records->links() }}
    </div>
</div>
@endsection
