@extends('admin.layout')

@section('admin_content')
<div class="card">
    <div class="admin-toolbar">
        <div>
            <h2>Daftar Jadwal</h2>
            <p class="muted" style="margin: 0;">Total data: {{ $records->total() }} entri</p>
        </div>
        <div>
            @can('schedules.create')
                <a class="button" href="{{ route('admin', ['tab' => 'schedules', 'action' => 'create']) }}">
                    + Tambah Jadwal
                </a>
            @endcan
        </div>
    </div>

    <!-- Bilah Filter & Pencarian -->
    <form method="get" action="{{ route('admin') }}" class="filter-bar">
        <input type="hidden" name="tab" value="schedules">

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
                <input id="filter-q" type="search" name="q" value="{{ $q }}" placeholder="Ketik kata kunci pencarian...">
                <button type="submit" class="secondary">Cari</button>
                @if($q !== '' || $status !== 'active')
                    <a href="{{ route('admin', ['tab' => 'schedules']) }}" class="button secondary" title="Reset filter">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <!-- Tabel Data Master -->
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Mesin</th>
                    <th scope="col" role="columnheader">Template Checklist</th>
                    <th scope="col" role="columnheader">Periode</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($records as $r)
                    <tr role="row">
                        <td data-label="Mesin" role="cell">
                            <strong>{{ $r->machine?->code }}</strong>
                            <div class="muted">{{ $r->machine?->name }}</div>
                        </td>
                        <td data-label="Template Checklist" role="cell">
                            {{ $r->checklist?->name ?? '-' }}
                        </td>
                        <td data-label="Periode" role="cell">
                            <span class="badge">{{ strtoupper($r->period) }}</span>
                            <small class="muted">Mulai: {{ $r->starts_on?->format('d/m/Y') }}</small>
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
                                @can('schedules.update')
                                    <a class="button secondary small-btn" href="{{ route('admin', ['tab' => 'schedules', 'edit' => $r->id]) }}">Edit</a>
                                    <form method="post" action="{{ route('admin.toggle-active', ['type' => 'schedules', 'id' => $r->id, 'status' => $status]) }}" onsubmit="return confirm('Apakah Anda yakin ingin {{ $r->active ? 'menonaktifkan' : 'mengaktifkan' }} jadwal ini?')">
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
                            <p>Tidak ada data jadwal yang ditemukan.</p>
                            @if($q !== '' || $status !== 'active')
                                <a href="{{ route('admin', ['tab' => 'schedules']) }}" class="button secondary small-btn" style="margin-top: 10px;">Tampilkan Semua Data Aktif</a>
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
