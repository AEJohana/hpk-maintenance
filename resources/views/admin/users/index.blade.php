@extends('admin.layout')

@section('admin_content')
<div class="card">
    <div class="admin-toolbar">
        <div>
            <h2>Daftar Akun</h2>
            <p class="muted" style="margin: 0;">Total data: {{ $records->total() }} entri · Akses modul pengguna</p>
        </div>
        <div>
            @can('users.create')
                <a class="button" href="{{ route('admin', ['tab' => 'users', 'action' => 'create']) }}">
                    + Tambah Akun
                </a>
            @endcan
        </div>
    </div>

    <!-- Bilah Filter & Pencarian -->
    <form method="get" action="{{ route('admin') }}" class="filter-bar">
        <input type="hidden" name="tab" value="users">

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
                    <a href="{{ route('admin', ['tab' => 'users']) }}" class="button secondary" title="Reset filter">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <!-- Tabel Data Master -->
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Nama & Username</th>
                    <th scope="col" role="columnheader">Jabatan & Area/Lokasi</th>
                    <th scope="col" role="columnheader">Tipe Akun</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($records as $r)
                    <tr role="row">
                        <td data-label="Nama & Username" role="cell">
                            <strong>{{ $r->name }}</strong>
                            <div class="muted">{{ $r->username }}@if($r->email) · {{ $r->email }}@endif</div>
                        </td>
                        <td data-label="Jabatan & Area/Lokasi" role="cell">
                            <div>{{ $r->position ?? '-' }}</div>
                            @php($locNames = $r->assignedLocationNames())
                            <div style="display: flex; gap: 4px; flex-wrap: wrap; margin-top: 4px;">
                                @if($r->is_admin && empty($locNames))
                                    <small class="muted">Semua Area (Admin)</small>
                                @elseif(empty($locNames))
                                    <small class="muted">Belum terikat area</small>
                                @else
                                    @foreach(array_slice($locNames, 0, 3) as $ln)
                                        <span class="badge normal">{{ $ln }}</span>
                                    @endforeach
                                    @if(count($locNames) > 3)
                                        <span class="badge draft">+{{ count($locNames) - 3 }} lainnya</span>
                                    @endif
                                @endif
                            </div>
                        </td>
                        <td data-label="Tipe Akun" role="cell">
                            @if($r->is_admin)
                                <span class="badge" style="background:#f3f0ff;color:#7054b1;">Administrator</span>
                            @else
                                <span class="badge draft">Pengguna Modul</span>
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
                                @can('users.update')
                                    <a class="button secondary small-btn" href="{{ route('admin', ['tab' => 'users', 'edit' => $r->id]) }}">Edit</a>
                                    <form method="post" action="{{ route('admin.toggle-active', ['type' => 'users', 'id' => $r->id, 'status' => $status]) }}" onsubmit="return confirm('Apakah Anda yakin ingin {{ $r->active ? 'menonaktifkan' : 'mengaktifkan' }} akun ini?')">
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
                            <p>Tidak ada data akun yang ditemukan.</p>
                            @if($q !== '' || $status !== 'active')
                                <a href="{{ route('admin', ['tab' => 'users']) }}" class="button secondary small-btn" style="margin-top: 10px;">Tampilkan Semua Data Aktif</a>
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
