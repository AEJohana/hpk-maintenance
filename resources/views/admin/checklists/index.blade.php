@extends('admin.layout')

@section('admin_content')
<div class="card">
    <div class="admin-toolbar">
        <div>
            <h2>Daftar Checklist</h2>
            <p class="muted" style="margin: 0;">Total data: {{ $records->total() }} template formulir</p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a class="button secondary" href="{{ route('checksheets.reports.index') }}">Laporan Bulanan (MTC-Fo-001)</a>
            @can('checklists.create')
                <a class="button" href="{{ route('admin', ['tab' => 'checklists', 'action' => 'create']) }}">
                    + Tambah Checklist
                </a>
            @endcan
        </div>
    </div>

    <!-- Bilah Filter & Pencarian -->
    <form method="get" action="{{ route('admin') }}" class="filter-bar">
        <input type="hidden" name="tab" value="checklists">

        <div class="filter-group">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="status" onchange="this.form.submit()">
                <option value="active" @selected($status === 'active')>Hanya Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Hanya Nonaktif</option>
                <option value="all" @selected($status === 'all')>Semua Status</option>
            </select>
        </div>

        <div class="filter-group filter-search">
            <label for="filter-q">Pencarian</label>
            <div class="search-input-wrap">
                <input id="filter-q" type="search" name="q" value="{{ $q }}" placeholder="Ketik nama template formulir...">
                <button type="submit" class="secondary">Cari</button>
                @if($q !== '' || $status !== 'active')
                    <a href="{{ route('admin', ['tab' => 'checklists']) }}" class="button secondary" title="Reset filter">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <!-- Tabel Data Master -->
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Nama Template Formulir</th>
                    <th scope="col" role="columnheader">Butir Pemeriksaan</th>
                    <th scope="col" role="columnheader">Mesin Terhubung</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($records as $r)
                    @php
                        $groupCount = count($r->normalizedItems());
                        $flatCount = count($r->flatItems());
                    @endphp
                    <tr role="row">
                        <td data-label="Nama Template" role="cell">
                            <div>
                                <strong>{{ $r->name }}</strong>
                                <div class="muted" style="font-size: 11px;">{{ $r->effectiveDocumentCode() }}</div>
                            </div>
                        </td>
                        <td data-label="Butir Pemeriksaan" role="cell">
                            <span class="badge draft">{{ $groupCount }} nomor ({{ $flatCount }} poin)</span>
                        </td>
                        <td data-label="Mesin Terhubung" role="cell">
                            <span class="badge normal">{{ $r->machines_count ?? 0 }} mesin</span>
                        </td>
                        <td data-label="Status" role="cell">
                            @if($r->active)
                                <span class="badge verified">Aktif</span>
                            @else
                                <span class="badge rejected">Nonaktif</span>
                            @endif
                        </td>
                        <td data-label="Aksi" role="cell">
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
                                    <a class="button secondary small-btn" href="{{ route('admin', ['tab' => 'checklists', 'edit' => $r->id]) }}">Edit Form</a>
                                    <form method="post" action="{{ route('admin.toggle-active', ['type' => 'checklists', 'id' => $r->id, 'status' => $status]) }}" onsubmit="return confirm('Apakah Anda yakin ingin {{ $r->active ? 'menonaktifkan' : 'mengaktifkan' }} formulir ini?')">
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
                            <p>Tidak ada data checklist yang ditemukan.</p>
                            @if($q !== '' || $status !== 'active')
                                <a href="{{ route('admin', ['tab' => 'checklists']) }}" class="button secondary small-btn" style="margin-top: 10px;">Tampilkan Semua Data Aktif</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Paginasi -->
    <div style="margin-top: 20px;">
        {{ $records->links() }}
    </div>
</div>
@endsection
