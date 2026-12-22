@extends('admin.layout')

@section('admin_content')
<div class="card">
    <div class="admin-toolbar">
        <div>
            <h2>Daftar Mesin</h2>
            <p class="muted" style="margin: 0;">Total data: {{ $records->total() }} entri</p>
        </div>
        <div>
            @can('machines.create')
                <a class="button" href="{{ route('admin', ['tab' => 'machines', 'action' => 'create']) }}">
                    + Tambah Mesin
                </a>
            @endcan
        </div>
    </div>

    <!-- Bilah Filter & Pencarian -->
    <form method="get" action="{{ route('admin') }}" class="filter-bar">
        <input type="hidden" name="tab" value="machines">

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
                    <a href="{{ route('admin', ['tab' => 'machines']) }}" class="button secondary" title="Reset filter">Reset</a>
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
                    <th scope="col" role="columnheader">Penempatan</th>
                    <th scope="col" role="columnheader">Formulir Ceklist</th>
                    <th scope="col" role="columnheader">Spesifikasi</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($records as $r)
                    <tr role="row">
                        <td data-label="Mesin" role="cell">
                            <strong>{{ $r->code }}</strong>
                            <div class="muted">{{ $r->name }}</div>
                            @if($r->brand || $r->model)
                                <small class="muted">{{ $r->brand }} {{ $r->model ? '('.$r->model.')' : '' }}</small>
                            @endif
                        </td>
                        <td data-label="Penempatan" role="cell">
                            <div>{{ $r->department->name ?? '-' }}</div>
                            <small class="muted">{{ $r->location?->area }} · {{ $r->location?->name ?? '-' }}</small>
                        </td>
                        <td data-label="Formulir Ceklist" role="cell">
                            @if($r->form_name)
                                <span class="badge" title="Template Ceklist Terhubung">{{ $r->form_name }}</span>
                            @else
                                <span class="muted"><small>Belum diatur</small></span>
                            @endif
                        </td>
                        <td data-label="Spesifikasi" role="cell">
                            <div><small>Kondisi: <strong>{{ $r->condition ?? 'Baik' }}</strong> ({{ $r->condition_percentage ?? 100 }}%)</small></div>
                            @if($r->power_kw || $r->power_hp)
                                <div><small class="muted">Daya: {{ $r->power_kw ? $r->power_kw.' KW' : '' }} {{ $r->power_hp ? $r->power_hp.' HP' : '' }}</small></div>
                            @endif
                            @if($r->capacity)
                                <div><small class="muted">Kapasitas: {{ $r->capacity }}</small></div>
                            @endif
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
                                @can('machines.update')
                                    <a class="button secondary small-btn" href="{{ route('admin', ['tab' => 'machines', 'edit' => $r->id]) }}">Edit</a>
                                @endcan
                                <a class="button secondary small-btn" href="{{ route('machines.print-qr', $r) }}" target="_blank">Cetak QR</a>
                                @can('machines.update')
                                    <form method="post" action="{{ route('admin.toggle-active', ['type' => 'machines', 'id' => $r->id, 'status' => $status]) }}" onsubmit="return confirm('Apakah Anda yakin ingin {{ $r->active ? 'menonaktifkan' : 'mengaktifkan' }} mesin {{ $r->code }}?')">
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
                        <td colspan="6" role="cell" class="empty-state">
                            <p>Tidak ada data mesin yang ditemukan.</p>
                            @if($q !== '' || $status !== 'active')
                                <a href="{{ route('admin', ['tab' => 'machines']) }}" class="button secondary small-btn" style="margin-top: 10px;">Tampilkan Semua Data Aktif</a>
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
