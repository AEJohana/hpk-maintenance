@extends('layout')
@section('title', 'Tetapkan Mesin ke Form PM')
@section('content')
<div class="heading">
    <div>
        <h1>Tetapkan Mesin — {{ $pmForm->name }}</h1>
        <p class="muted">Hubungkan unit mesin di Master Mesin ke Form PM ini secara eksplisit agar hasil Scan QR selalu membuka form yang tepat (bebas salah form seperti Bandsaw vs Bandsaw 98&quot;).</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.forms.index') }}">Kembali ke Daftar Form PM</a>
    </div>
</div>

<div class="card">
    <p style="margin-top: 0;">Total mesin terhubung saat ini: <strong>{{ count($assignedIds) }} unit</strong>.</p>

    <form method="get" action="{{ route('pm.forms.assign.form', $pmForm) }}" class="filter-bar">
        <div class="filter-group">
            <label for="pma-name">Jenis Mesin</label>
            <select id="pma-name" name="machine_name" onchange="this.form.submit()">
                <option value="">Semua Jenis Mesin</option>
                @foreach($machineNames as $mn)
                    <option value="{{ $mn }}" @selected($machineName === $mn)>{{ $mn }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pma-loc">Area / Lokasi</label>
            <select id="pma-loc" name="location_id" onchange="this.form.submit()">
                <option value="">Semua Lokasi</option>
                @foreach($locations as $l)
                    <option value="{{ $l->id }}" @selected((string) $locationId === (string) $l->id)>{{ $l->area }} / {{ $l->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="pma-q">Cari</label>
            <div class="search-input-wrap">
                <input id="pma-q" type="search" name="q" value="{{ $q }}" placeholder="Kode, nama, merek...">
                <button type="submit" class="secondary">Cari</button>
                @if($machineName !== '' || $locationId || $q !== '')
                    <a class="button secondary" href="{{ route('pm.forms.assign.form', $pmForm) }}">Reset</a>
                @endif
            </div>
        </div>
    </form>

    <form method="post" action="{{ route('pm.forms.assign', $pmForm) }}">
        @csrf
        <div class="actions" style="margin-bottom: 12px;">
            <button type="submit" name="action" value="attach" class="button">Hubungkan Mesin Terpilih</button>
            <button type="submit" name="action" value="detach" class="button secondary">Lepas Mesin Terpilih</button>
        </div>

        <div class="table-wrap">
            <table class="responsive-table">
                <thead>
                    <tr>
                        <th style="width: 36px;"><input type="checkbox" onclick="document.querySelectorAll('.js-pm-assign-cb').forEach(cb => cb.checked = this.checked)"></th>
                        <th>Kode &amp; Nama Mesin</th>
                        <th>Merek / Model</th>
                        <th>Area / Lokasi</th>
                        <th>Status Hubungan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($machines as $m)
                        @php($isLinked = isset($assignedSet[$m->id]))
                        <tr>
                            <td data-label="Pilih"><input type="checkbox" class="js-pm-assign-cb" name="machine_ids[]" value="{{ $m->id }}" @checked($isLinked)></td>
                            <td data-label="Mesin">
                                <strong>{{ $m->code }}</strong> · {{ $m->name }}
                                @if($m->form_name)
                                    <div class="muted" style="font-size: 11px;">Form Daily: {{ $m->form_name }}</div>
                                @endif
                            </td>
                            <td data-label="Merek">{{ $m->brand ?: '-' }}{{ $m->model ? ' / ' . $m->model : '' }}</td>
                            <td data-label="Lokasi">{{ $m->location?->area ?: '-' }} / {{ $m->location?->name ?: '-' }}</td>
                            <td data-label="Status">
                                @if($isLinked)
                                    <span class="badge verified">Terhubung ke Form Ini</span>
                                @elseif($m->pmForms->isNotEmpty())
                                    <span class="badge normal">{{ $m->pmForms->pluck('name')->join(', ') }}</span>
                                @else
                                    <span class="badge draft">Belum Terhubung</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-state">Tidak ada mesin yang sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    <div style="margin-top: 14px;">{{ $machines->links() }}</div>
</div>
@endsection
