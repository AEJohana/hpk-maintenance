@extends('layout')
@section('title', 'Preventive Maintenance')
@section('content')
@php
    $canScan = auth()->user()->can('pm.scan');
    $canExport = auth()->user()->can('pm.export');
    $canManageForms = auth()->user()->can('pm.forms.manage');
    $canManageTemplates = auth()->user()->can('pm.templates.manage');
@endphp

<div class="heading">
    <div>
        <h1>Preventive Maintenance (PM)</h1>
        <p class="muted">Daftar laporan pemeriksaan berkala (1B / 3B / 6B / 1T), antrean Approval 2 Tahap, dan arsip cetak Excel/PDF.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.schedules.index') }}">Jadwal PM (4 Minggu)</a>
        @if($canManageForms)
            <a class="button secondary" href="{{ route('pm.forms.index') }}">Kelola Form PM</a>
        @endif
        @if($canManageTemplates)
            <a class="button secondary" href="{{ route('pm.templates.index') }}">Template Excel</a>
        @endif
        @if($canScan)
            <a class="button" href="{{ route('pm.scan') }}">+ Scan QR PM Baru</a>
        @endif
    </div>
</div>

<div class="stats" style="margin-bottom: 18px;">
    <div class="stat">
        <span class="muted">Total Laporan</span>
        <strong>{{ $stats['total'] }}</strong>
    </div>
    <div class="stat">
        <span class="muted">Menunggu Pemeriksaan</span>
        <strong>{{ $stats['waiting_examination'] }}</strong>
    </div>
    <div class="stat">
        <span class="muted">Menunggu Persetujuan</span>
        <strong>{{ $stats['waiting_approval'] }}</strong>
    </div>
    <div class="stat">
        <span class="muted">Ditolak</span>
        <strong>{{ $stats['rejected'] }}</strong>
    </div>
    <div class="stat">
        <span class="muted">Disetujui (Belum / Sudah Print)</span>
        <strong>{{ $stats['approved_unprinted'] }} / {{ $stats['approved_printed'] }}</strong>
    </div>
</div>

<div class="card">
    <div class="admin-toolbar" style="margin-bottom: 12px;">
        <div>
            <h2>Antrean &amp; Arsip Laporan PM</h2>
            <p class="muted" style="margin: 0; font-size: 13px;">
                Engine Cetak:
                @if($pdfEngineReady)
                    <span class="badge verified">Excel + PDF Otomatis (LibreOffice Aktif)</span>
                @else
                    <span class="badge normal">Mode Hybrid Excel (.xlsx) — LibreOffice belum terpasang</span>
                @endif
            </p>
        </div>
    </div>

    <form method="get" action="{{ route('pm.index') }}" class="filter-bar">
        <div class="filter-group">
            <label for="pm-status">Status</label>
            <select id="pm-status" name="status" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="waiting_all" @selected(($filters['status'] ?? '') === 'waiting_all')>Semua Menunggu Approval</option>
                <option value="rejected_all" @selected(($filters['status'] ?? '') === 'rejected_all')>Semua Ditolak</option>
                @foreach(\App\Models\PmReport::statusLabels() as $k => $lbl)
                    <option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pm-period">Periode</label>
            <select id="pm-period" name="period" onchange="this.form.submit()">
                <option value="">Semua Periode</option>
                @foreach($periods as $pk => $pl)
                    <option value="{{ $pk }}" @selected(($filters['period'] ?? '') === $pk)>{{ $pl }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pm-form">Form PM</label>
            <select id="pm-form" name="pm_form_id" onchange="this.form.submit()">
                <option value="">Semua Form</option>
                @foreach($forms as $f)
                    <option value="{{ $f->id }}" @selected((string) ($filters['pm_form_id'] ?? '') === (string) $f->id)>{{ $f->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pm-print">Status Print</label>
            <select id="pm-print" name="print_status" onchange="this.form.submit()">
                <option value="">Semua</option>
                <option value="unprinted" @selected(($filters['print_status'] ?? '') === 'unprinted')>Final · Belum Print</option>
                <option value="printed" @selected(($filters['print_status'] ?? '') === 'printed')>Final · Sudah Print</option>
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="pm-q">Pencarian</label>
            <div class="search-input-wrap">
                <input id="pm-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari kode laporan, kode/nama mesin, lokasi, teknisi...">
                <button type="submit" class="secondary">Cari</button>
                @if(array_filter($filters))
                    <a href="{{ route('pm.index') }}" class="button secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    @if($canExport)
        <form id="pm-batch-zip-form" method="post" action="{{ route('pm.batch-zip') }}">
            @csrf
            <div data-pm-batch-bar hidden style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 14px; margin-bottom: 12px; background: var(--accent-soft); border: 1px solid var(--accent-border); border-radius: 8px; flex-wrap: wrap;">
                <span><strong data-pm-batch-count>0</strong> laporan final dipilih untuk unduh massal.</span>
                <button type="submit" class="button small-btn">Unduh Batch ZIP &amp; Tandai Sudah Print</button>
            </div>
    @endif

    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead>
                <tr>
                    @if($canExport)
                        <th style="width: 36px;"><input type="checkbox" data-pm-batch-all title="Pilih semua laporan final"></th>
                    @endif
                    <th>ID Laporan &amp; Tanggal</th>
                    <th>Mesin &amp; Lokasi</th>
                    <th>Form &amp; Periode</th>
                    <th>Status Approval</th>
                    <th>Dokumen &amp; Print</th>
                    <th class="col-actions">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($reports as $r)
                    @php
                        $badgeClass = match ($r->status) {
                            \App\Models\PmReport::STATUS_APPROVED => 'verified',
                            \App\Models\PmReport::STATUS_REJECTED_EXAMINATION, \App\Models\PmReport::STATUS_REJECTED_APPROVAL => 'rejected',
                            \App\Models\PmReport::STATUS_WAITING_EXAMINATION, \App\Models\PmReport::STATUS_WAITING_APPROVAL => 'pending',
                            default => 'draft',
                        };
                    @endphp
                    <tr>
                        @if($canExport)
                            <td data-label="Pilih">
                                @if($r->hasPrintableDocument())
                                    <input type="checkbox" name="report_ids[]" value="{{ $r->id }}" data-pm-batch-checkbox>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endif
                        <td data-label="ID Laporan">
                            <strong>{{ $r->report_code }}</strong>
                            <div class="muted" style="font-size: 12px;">{{ $r->inspection_date?->format('d/m/Y') }} · {{ $r->created_by_name }}</div>
                        </td>
                        <td data-label="Mesin">
                            <strong>{{ $r->machine_snapshot['name'] ?? $r->machine?->name }}</strong>
                            <div class="muted" style="font-size: 12px;">{{ $r->machine_snapshot['code'] ?? $r->machine?->code }} · {{ $r->location_snapshot ?: '-' }}</div>
                        </td>
                        <td data-label="Form & Periode">
                            <div>{{ $r->pmForm?->name ?? ($r->form_snapshot['name'] ?? '-') }}</div>
                            <div style="display: flex; gap: 6px; margin-top: 4px; flex-wrap: wrap;">
                                <span class="badge normal">{{ $r->periodLabel() }}</span>
                                @if($r->hasNg())
                                    <span class="badge rejected">Ada NG</span>
                                @endif
                            </div>
                        </td>
                        <td data-label="Status">
                            <span class="badge {{ $badgeClass }}">{{ $r->statusLabel() }}</span>
                            @if($r->examined_by_name)
                                <div class="muted" style="font-size: 11px; margin-top: 3px;">Periksa: {{ $r->examined_by_name }}</div>
                            @endif
                            @if($r->approved_by_name)
                                <div class="muted" style="font-size: 11px;">Setuju: {{ $r->approved_by_name }}</div>
                            @endif
                        </td>
                        <td data-label="Dokumen">
                            <span class="badge {{ $r->hasPrintableDocument() ? 'verified' : 'draft' }}">{{ $r->outputStatusLabel() }}</span>
                            @if($r->isFinal())
                                <div class="muted" style="font-size: 11px; margin-top: 3px;">
                                    {{ $r->isPrinted() ? "Sudah Print ({$r->print_count}x)" : 'Belum Print' }}
                                </div>
                            @endif
                        </td>
                        <td data-label="Aksi" class="col-actions">
                            <div class="table-actions">
                                <a class="button secondary small-btn" href="{{ route('pm.show', $r) }}">Detail</a>
                                @if($canExport && $r->hasFinalPdf())
                                    <a class="button small-btn" href="{{ route('pm.download', [$r, 'pdf']) }}">PDF</a>
                                @elseif($canExport && $r->hasFinalXlsx())
                                    <a class="button small-btn" href="{{ route('pm.download', [$r, 'xlsx']) }}">Excel</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canExport ? 7 : 6 }}" class="empty-state">
                            <p>Belum ada laporan Preventive Maintenance yang sesuai filter.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($canExport)
        </form>
    @endif

    <div style="margin-top: 14px;">{{ $reports->links() }}</div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('pm.js') }}?v={{ filemtime(public_path('pm.js')) }}" defer></script>
@endpush
