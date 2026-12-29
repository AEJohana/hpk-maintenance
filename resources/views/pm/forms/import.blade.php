@extends('layout')
@section('title', 'Import Data Routing Google')
@section('content')
<div class="heading">
    <div>
        <h1>Import Massal Form PM dari Excel Data Routing</h1>
        <p class="muted">Unggah file export <code>.xlsx</code> dari sheet <strong>Data Routing</strong> (Spreadsheet Google <em>Form Input Preventive Maintenance</em>) untuk membuat 33+ Form PM beserta item &amp; cakupan periodenya secara otomatis.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.forms.index') }}">Kembali ke Form PM</a>
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <h2>Langkah 1 — Unggah &amp; Preview File Excel</h2>
    <p class="muted" style="margin-top: 0;">Sistem akan membaca Kolom <strong>Item Pemeriksaan</strong>, <strong>Nama Sheet (Form Responses ...)</strong>, <strong>Kolom Form</strong> (mengabaikan baris terhapus <code>(-)</code> &amp; kolom metadata), serta header kolom <strong>Lembar / 1 Bulan / 3 Bulan / 6 Bulan</strong>.</p>
    <form method="post" action="{{ route('pm.forms.import.preview') }}" enctype="multipart/form-data" class="stack">
        @csrf
        <div>
            <label for="routing-file">File Excel Data Routing (<code>.xlsx</code> / <code>.xls</code>)</label>
            <input id="routing-file" type="file" name="routing_file" accept=".xlsx,.xls" required>
        </div>
        <div class="actions">
            <button type="submit" class="button">Baca &amp; Preview Import (Dry-Run)</button>
        </div>
    </form>
</section>

@if(is_array($preview) && !empty($preview['forms']))
    <section class="card">
        <h2>Langkah 2 — Tinjau &amp; Simpan ke Database</h2>
        <p class="muted" style="margin-top: 0;">
            Sheet terbaca: <strong>{{ $preview['sheet_name'] }}</strong> ·
            Ditemukan <strong>{{ $preview['total_forms'] }} form</strong> dengan total <strong>{{ $preview['total_items'] }} item pemeriksaan</strong>.
        </p>

        <form method="post" action="{{ route('pm.forms.import.commit') }}" class="stack">
            @csrf
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                <input type="hidden" name="auto_link_machines" value="0">
                <input type="checkbox" name="auto_link_machines" value="1" checked>
                <span>Otomatis hubungkan ke unit mesin yang cocok pada <code>mstrs_machines</code></span>
            </label>

            <div class="table-wrap">
                <table class="responsive-table">
                    <thead>
                        <tr>
                            <th style="width: 36px;"><input type="checkbox" checked onclick="document.querySelectorAll('.js-imp-cb').forEach(cb => cb.checked = this.checked)"></th>
                            <th>Nama Form PM</th>
                            <th>Sheet Sumber</th>
                            <th>Periode Terdeteksi</th>
                            <th>Jumlah Item</th>
                            <th>Kandidat Mesin</th>
                            <th>Aksi DB</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($preview['forms'] as $idx => $f)
                            <tr>
                                <td data-label="Pilih"><input type="checkbox" class="js-imp-cb" name="selected_indices[]" value="{{ $idx }}" checked></td>
                                <td data-label="Form"><strong>{{ $f['name'] }}</strong></td>
                                <td data-label="Sumber" class="muted">{{ $f['source_sheet_name'] }}</td>
                                <td data-label="Periode">
                                    @foreach($f['supported_periods'] as $pk)
                                        <span class="badge normal">{{ $periods[$pk] ?? $pk }}</span>
                                    @endforeach
                                </td>
                                <td data-label="Item"><span class="badge draft">{{ $f['item_count'] }} item</span></td>
                                <td data-label="Mesin"><span class="badge normal">{{ $f['matched_machine_count'] }} mesin</span></td>
                                <td data-label="Aksi">
                                    <span class="badge {{ $f['exists'] ? 'pending' : 'verified' }}">{{ $f['exists'] ? 'Perbarui' : 'Buat Baru' }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="actions">
                <button type="submit" class="button">Simpan Form Terpilih ke Database</button>
            </div>
        </form>
    </section>
@endif
@endsection
