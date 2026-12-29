@extends('layout')
@section('title', 'Template Cetak Excel PM')
@section('content')
<div class="heading">
    <div>
        <h1>Template Cetak Excel (`.xlsx`) Fleksibel</h1>
        <p class="muted">Unggah format cetak Lembar Pemeriksaan Excel per Form PM &amp; Periode. Sistem memindai seluruh tag <code>[...]</code> otomatis saat unggah.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.index') }}">Daftar Laporan PM</a>
        @can('pm.forms.manage')
            <a class="button secondary" href="{{ route('pm.forms.index') }}">Kelola Form PM</a>
        @endcan
    </div>
</div>

<section class="card" style="margin-bottom: 18px;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
        <h2 style="margin: 0;">Unggah Template Excel Baru / Versi Revisi</h2>
        @if($pdfEngineReady)
            <span class="badge verified">LibreOffice Aktif ({{ basename($sofficeBinary) }}) — PDF Otomatis Siap</span>
        @else
            <span class="badge normal">LibreOffice Belum Terpasang — Fallback Excel (.xlsx) Aktif</span>
        @endif
    </div>

    <form method="post" action="{{ route('pm.templates.store') }}" enctype="multipart/form-data" class="stack">
        @csrf
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px;">
            <div>
                <label for="tpl-form">Form PM <span style="color: var(--ng);">*</span></label>
                <select id="tpl-form" name="pm_form_id" required>
                    <option value="">-- Pilih Form PM --</option>
                    @foreach($forms as $f)
                        <option value="{{ $f->id }}" @selected((string) old('pm_form_id', $filters['pm_form_id'] ?? '') === (string) $f->id)>{{ $f->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tpl-period">Periode <span style="color: var(--ng);">*</span></label>
                <select id="tpl-period" name="period" required>
                    @foreach($periods as $pk => $pl)
                        <option value="{{ $pk }}" @selected(old('period', $filters['period'] ?? '1_bulan') === $pk)>{{ $pl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tpl-brand">Filter Merek / Sub-Unit (Opsional)</label>
                <input id="tpl-brand" type="text" name="brand_filter" value="{{ old('brand_filter') }}" placeholder="Contoh: Okuma / WS 37 / Liouy Hsing">
            </div>
            <div>
                <label for="tpl-name">Nama Template <span style="color: var(--ng);">*</span></label>
                <input id="tpl-name" type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Lembar / 1 Bulan / Bandsaw 98&quot;">
            </div>
            <div>
                <label for="tpl-doc-code">No. Dokumen ISO (Opsional)</label>
                <input id="tpl-doc-code" type="text" name="document_code" value="{{ old('document_code') }}" placeholder="Contoh: MTC-Fo-012 Rev.02">
            </div>
            <div>
                <label for="tpl-file">File Excel (`.xlsx`) <span style="color: var(--ng);">*</span></label>
                <input id="tpl-file" type="file" name="template_file" accept=".xlsx" required>
            </div>
        </div>
        <div class="actions">
            <button type="submit" class="button">Unggah &amp; Validasi Tag Otomatis</button>
        </div>
    </form>

    <details style="margin-top: 14px;">
        <summary style="cursor: pointer; font-weight: 600;">Daftar System Tag Siap Pakai untuk Desain Excel (Klik untuk Salin)</summary>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 8px; margin-top: 10px; font-size: 12.5px;">
            @foreach($systemTags as $tag => $desc)
                <div style="padding: 6px 8px; background: var(--ground); border: 1px solid var(--line); border-radius: 6px; display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                    <div><code>{{ $tag }}</code><div class="muted" style="font-size: 11px;">{{ $desc }}</div></div>
                    <button type="button" class="button secondary small-btn" data-copy-tag="{{ $tag }}">Salin</button>
                </div>
            @endforeach
        </div>
    </details>
</section>

<section class="card">
    <h2>Daftar Template Excel Terunggah</h2>
    <form method="get" action="{{ route('pm.templates.index') }}" class="filter-bar">
        <div class="filter-group">
            <label for="ft-form">Form PM</label>
            <select id="ft-form" name="pm_form_id" onchange="this.form.submit()">
                <option value="">Semua Form</option>
                @foreach($forms as $f)
                    <option value="{{ $f->id }}" @selected((string) ($filters['pm_form_id'] ?? '') === (string) $f->id)>{{ $f->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="ft-period">Periode</label>
            <select id="ft-period" name="period" onchange="this.form.submit()">
                <option value="">Semua Periode</option>
                @foreach($periods as $pk => $pl)
                    <option value="{{ $pk }}" @selected(($filters['period'] ?? '') === $pk)>{{ $pl }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="ft-status">Status</label>
            <select id="ft-status" name="status" onchange="this.form.submit()">
                <option value="active" @selected($status === 'active')>Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Arsip / Versi Lama</option>
                <option value="all" @selected($status === 'all')>Semua</option>
            </select>
        </div>
    </form>

    <div class="table-wrap">
        <table class="responsive-table">
            <thead>
                <tr>
                    <th>Template &amp; Versi</th>
                    <th>Form &amp; Periode</th>
                    <th>Validasi Tag <code>[...]</code></th>
                    <th>Status</th>
                    <th class="col-actions">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($templates as $tpl)
                    @php
                        $val = $tpl->tag_validation ?? [];
                        $sysCount = count($val['system_tags'] ?? []);
                        $fieldCount = count($val['matched_fields'] ?? []);
                        $unmatched = $val['unmatched'] ?? [];
                    @endphp
                    <tr>
                        <td data-label="Template">
                            <strong>{{ $tpl->name }}</strong> <span class="badge normal">v{{ $tpl->version }}</span>
                            <div class="muted" style="font-size: 12px;">
                                {{ $tpl->original_filename }}
                                @if($tpl->document_code) · {{ $tpl->document_code }} @endif
                                @if($tpl->brand_filter) · Merek: <strong>{{ $tpl->brand_filter }}</strong> @endif
                            </div>
                        </td>
                        <td data-label="Form & Periode">
                            <div>{{ $tpl->pmForm?->name ?? '-' }}</div>
                            <span class="badge normal">{{ $tpl->periodLabel() }}</span>
                        </td>
                        <td data-label="Validasi Tag">
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <span class="badge verified">{{ $fieldCount }} item · {{ $sysCount }} sistem</span>
                                @if(count($unmatched) > 0)
                                    <span class="badge pending">{{ count($unmatched) }} belum cocok</span>
                                @endif
                            </div>
                            @if(count($unmatched) > 0)
                                <details style="margin-top: 4px; font-size: 11.5px;">
                                    <summary style="cursor: pointer; color: var(--warn);">Lihat tag tidak cocok</summary>
                                    <div style="margin-top: 4px;">
                                        @foreach($unmatched as $ut)
                                            <code style="display: inline-block; margin: 2px;">[{{ $ut }}]</code>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </td>
                        <td data-label="Status">
                            <span class="badge {{ $tpl->active ? 'verified' : 'draft' }}">{{ $tpl->active ? 'Aktif' : 'Arsip' }}</span>
                        </td>
                        <td data-label="Aksi" class="col-actions">
                            <div class="table-actions">
                                <a class="button secondary small-btn" href="{{ route('pm.templates.download', $tpl) }}">Unduh .xlsx</a>
                                <form method="post" action="{{ route('pm.templates.revalidate', $tpl) }}">
                                    @csrf
                                    <button type="submit" class="button secondary small-btn">Validasi Ulang</button>
                                </form>
                                <form method="post" action="{{ route('pm.templates.toggle-active', $tpl) }}">
                                    @csrf
                                    <button type="submit" class="button small-btn {{ $tpl->active ? 'btn-deactivate' : 'btn-activate' }}">
                                        {{ $tpl->active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty-state">Belum ada template Excel yang diunggah.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top: 14px;">{{ $templates->links() }}</div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('pm.js') }}?v={{ filemtime(public_path('pm.js')) }}" defer></script>
@endpush
