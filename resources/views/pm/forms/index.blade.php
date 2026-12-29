@extends('layout')
@section('title', 'Kelola Form Preventive Maintenance')
@section('content')
<div class="heading">
    <div>
        <h1>Form Checklist Preventive Maintenance</h1>
        <p class="muted">Kelola formulir PM berkala (1B / 3B / 6B / 1T), import massal dari Excel Data Routing Google, dan tetapkan ke unit mesin.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.index') }}">Daftar Laporan PM</a>
        @can('pm.templates.manage')
            <a class="button secondary" href="{{ route('pm.templates.index') }}">Template Excel (.xlsx)</a>
        @endcan
        @can('pm.import')
            <a class="button secondary" href="{{ route('pm.forms.import.form') }}">Import Data Routing</a>
        @endcan
        <a class="button" href="{{ route('pm.forms.create') }}">+ Buat Form PM</a>
    </div>
</div>

<div class="card">
    <div class="admin-toolbar">
        <div>
            <h2>Daftar Form PM</h2>
            <p class="muted" style="margin: 0;">Total: {{ $forms->total() }} formulir</p>
        </div>
    </div>

    <form method="get" action="{{ route('pm.forms.index') }}" class="filter-bar">
        <div class="filter-group">
            <label for="pmf-status">Status</label>
            <select id="pmf-status" name="status" onchange="this.form.submit()">
                <option value="active" @selected($status === 'active')>Hanya Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Hanya Nonaktif</option>
                <option value="all" @selected($status === 'all')>Semua Status</option>
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="pmf-q">Pencarian</label>
            <div class="search-input-wrap">
                <input id="pmf-q" type="search" name="q" value="{{ $q }}" placeholder="Cari nama form, kode, atau sheet asal...">
                <button type="submit" class="secondary">Cari</button>
                @if($q !== '' || $status !== 'active')
                    <a href="{{ route('pm.forms.index') }}" class="button secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <div class="table-wrap">
        <table class="responsive-table">
            <thead>
                <tr>
                    <th>Nama Form &amp; Kode</th>
                    <th>Periode Didukung</th>
                    <th>Item</th>
                    <th>Mesin</th>
                    <th>Template Excel</th>
                    <th>Status</th>
                    <th class="col-actions">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($forms as $f)
                    <tr>
                        <td data-label="Nama Form">
                            <strong>{{ $f->name }}</strong>
                            <div class="muted" style="font-size: 12px;">
                                {{ $f->code ?: '-' }}
                                @if($f->source_sheet_name)
                                    · Sumber: {{ $f->source_sheet_name }}
                                @endif
                            </div>
                        </td>
                        <td data-label="Periode">
                            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                @foreach($f->supportedPeriodsList() as $pKey)
                                    <span class="badge normal">{{ $periods[$pKey] ?? $pKey }}</span>
                                @endforeach
                            </div>
                        </td>
                        <td data-label="Item"><span class="badge draft">{{ count($f->normalizedSchema()) }} item</span></td>
                        <td data-label="Mesin"><span class="badge normal">{{ $f->machines_count }} mesin</span></td>
                        <td data-label="Template">
                            <span class="badge {{ $f->active_templates_count > 0 ? 'verified' : 'pending' }}">
                                {{ $f->active_templates_count }} aktif
                            </span>
                        </td>
                        <td data-label="Status">
                            <span class="badge {{ $f->active ? 'verified' : 'rejected' }}">{{ $f->active ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td data-label="Aksi" class="col-actions">
                            <div class="table-actions">
                                <a class="button secondary small-btn" href="{{ route('pm.forms.assign.form', $f) }}">Tetapkan Mesin</a>
                                @can('pm.templates.manage')
                                    <a class="button secondary small-btn" href="{{ route('pm.templates.index', ['pm_form_id' => $f->id]) }}">Template Excel</a>
                                @endcan
                                <a class="button secondary small-btn" href="{{ route('pm.forms.edit', $f) }}">Edit</a>
                                <form method="post" action="{{ route('pm.forms.toggle-active', ['pmForm' => $f->id, 'status' => $status]) }}" onsubmit="return confirm('Ubah status aktif form ini?')">
                                    @csrf
                                    <button type="submit" class="button small-btn {{ $f->active ? 'btn-deactivate' : 'btn-activate' }}">
                                        {{ $f->active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty-state">
                            <p>Belum ada Form PM. Buat baru atau gunakan fitur <strong>Import Data Routing</strong> untuk migrasi cepat dari Google Sheets.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top: 14px;">{{ $forms->links() }}</div>
</div>
@endsection
