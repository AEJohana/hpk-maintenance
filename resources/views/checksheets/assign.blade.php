@extends('layout')
@section('title', 'Tetapkan Template ke Mesin')
@section('content')

<div class="form-back-bar" style="margin-bottom: 20px;">
    <a class="button secondary" href="{{ route('checksheets.index') }}">← Kembali ke Daftar Checksheet</a>
</div>

<div class="heading">
    <div>
        <h1>Tetapkan ke Mesin: {{ $checklist->name }}</h1>
        <p class="muted">Pilih mesin yang akan menggunakan template ini. Jadwal pemeriksaan harian (daily) akan otomatis disinkronkan tanpa mengubah stiker QR yang sudah tercetak.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <form method="get" action="{{ route('checksheets.assign.form', $checklist) }}" class="filter-bar" style="margin-bottom: 0;">
        <div class="filter-group">
            <label for="as-mname">Jenis Mesin</label>
            <select id="as-mname" name="machine_name">
                <option value="">Semua Jenis Mesin</option>
                @foreach($machineNames as $mn)
                    <option value="{{ $mn }}" @selected($machineName === $mn)>{{ $mn }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="as-dept">Bagian</label>
            <select id="as-dept" name="department_id">
                <option value="">Semua Bagian</option>
                @foreach($departments as $d)
                    <option value="{{ $d->id }}" @selected((string) $departmentId === (string) $d->id)>{{ $d->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="as-loc">Lokasi / Line</label>
            <select id="as-loc" name="location_id">
                <option value="">Semua Lokasi</option>
                @foreach($locations as $l)
                    <option value="{{ $l->id }}" @selected((string) $locationId === (string) $l->id)>{{ $l->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="as-q">Cari Kode / Nama</label>
            <div class="search-input-wrap">
                <input id="as-q" type="search" name="q" value="{{ $q }}" placeholder="Contoh: GMAW-003, RBW...">
                <button type="submit" class="secondary">Filter</button>
                <a href="{{ route('checksheets.assign.form', $checklist) }}" class="button secondary">Reset</a>
            </div>
        </div>
    </form>
</div>

<form method="post" action="{{ route('checksheets.assign', $checklist) }}" class="card">
    @csrf
    <div class="admin-toolbar">
        <div>
            <h2 style="margin: 0 0 4px;">Daftar Mesin Aktif ({{ method_exists($machines, 'total') ? $machines->total() : $machines->count() }} ditemukan)</h2>
            <small class="muted">Saat ini {{ count($assignedIds) }} mesin sudah terhubung ke template ini.</small>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="button" class="button secondary small-btn" id="js-check-all">Pilih Semua yang Tampil</button>
            <button type="button" class="button secondary small-btn" id="js-uncheck-all">Batal Pilih Semua</button>
            <button type="submit" class="button">Terapkan Template ke Mesin Terpilih</button>
        </div>
    </div>

    <div style="margin-bottom: 16px; padding: 12px 14px; background: #f8fafc; border: 1px solid var(--line); border-radius: 10px;">
        <label style="margin: 0 0 8px; font-weight: 600;">Hari Kerja Aktif Jadwal Daily:</label>
        <div class="row">
            @foreach([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'] as $n => $day)
                <label style="min-height: auto; cursor: pointer;">
                    <input type="checkbox" name="weekdays[]" value="{{ $n }}" checked> {{ $day }}
                </label>
            @endforeach
        </div>
    </div>

    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead>
                <tr>
                    <th style="width: 44px;">Pilih</th>
                    <th>Kode &amp; Nama Mesin</th>
                    <th>Bagian / Line</th>
                    <th>Template Saat Ini</th>
                </tr>
            </thead>
            <tbody>
                @forelse($machines as $m)
                    @php
                        $isAssigned = isset($assignedSet[$m->id]);
                        $currentTemplate = $m->schedules->first()?->checklist?->name ?? $m->form_name;
                    @endphp
                    <tr>
                        <td data-label="Pilih">
                            <input type="checkbox" class="js-machine-cb" name="machine_ids[]" value="{{ $m->id }}" @checked($isAssigned)>
                        </td>
                        <td data-label="Mesin">
                            <strong>{{ $m->code }}</strong> · {{ $m->name }}
                        </td>
                        <td data-label="Bagian / Line">
                            {{ $m->department?->name ?? '-' }} · {{ $m->location?->name ?? '-' }}
                        </td>
                        <td data-label="Template Saat Ini">
                            @if($isAssigned)
                                <span class="badge verified">Terhubung: {{ $checklist->name }}</span>
                            @elseif($currentTemplate)
                                <span class="badge draft">{{ $currentTemplate }}</span>
                            @else
                                <span class="muted">Belum terhubung</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty-state">Tidak ada mesin yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($machines->isNotEmpty())
        <div class="actions" style="margin-top: 20px;">
            <button type="submit" class="button">Terapkan Template ke Mesin Terpilih</button>
        </div>
    @endif

    @if(method_exists($machines, 'links'))
        <div style="margin-top: 18px;">
            {{ $machines->links() }}
        </div>
    @endif
</form>

@push('scripts')
<script>
document.getElementById('js-check-all')?.addEventListener('click', () => {
    document.querySelectorAll('.js-machine-cb').forEach(cb => cb.checked = true);
});
document.getElementById('js-uncheck-all')?.addEventListener('click', () => {
    document.querySelectorAll('.js-machine-cb').forEach(cb => cb.checked = false);
});
</script>
@endpush
@endsection
