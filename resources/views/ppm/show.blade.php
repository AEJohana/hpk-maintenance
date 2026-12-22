@extends('layout')
@section('title', ($ppm->pp_number ?: 'PPM #'.$ppm->id).' · '.$ppm->machine_code)
@section('content')
@php
    $visibleSignedCount = collect([
        $ppm->requested_signature_path,
        $ppm->known_signature_path,
        $canViewMaintenanceSection ? $ppm->received_signature_path : null,
        $ppm->reported_signature_path,
        $ppm->approved_signature_path,
        $ppm->handover_signature_path,
    ])->filter()->count();
@endphp

<div class="form-back-bar" style="margin-bottom: 10px;">
    <a href="{{ route('ppm.index') }}">← Kembali ke Daftar PPM</a>
</div>

<div class="heading" style="margin-bottom: 14px;">
    <div>
        <small class="muted">PPM #{{ $ppm->id }}</small>
        <h1>
            @if($ppm->pp_number)
                {{ $ppm->pp_number }} ·
            @endif
            {{ $ppm->machine_name }} ({{ $ppm->machine_code }})
        </h1>
        <p class="muted" style="margin: 4px 0 0;">
            Seksi: <strong>{{ $ppm->section_name }}</strong>
            @if($ppm->sub_section_name) · Sub. Seksi: <strong>{{ $ppm->sub_section_name }}</strong>@endif
            · Rusak: {{ $ppm->broken_at->format('d/m/Y H:i') }}
        </p>
    </div>
    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
        @include('status', ['status' => $ppm->urgency])
        @include('status', ['status' => $ppm->status])
        @if($visibleSignedCount > 0)
            <button type="button" class="button secondary small-btn" data-sig-toggle-all aria-expanded="false">
                Lihat Semua TTD ({{ $visibleSignedCount }})
            </button>
        @endif
        <a class="button small-btn" href="{{ route('ppm.print-compact', $ppm) }}" target="_blank">Cetak Ringkas (1/2 A4)</a>
        <a class="button secondary small-btn" href="{{ route('ppm.print', $ppm) }}" target="_blank">Cetak Lengkap (A4)</a>
    </div>
</div>

@php
    $steps = [
        ['key' => 'created', 'label' => '1. Pemohon', 'done' => true, 'active' => false],
        ['key' => 'known', 'label' => '2. Kepala Fungsi', 'done' => $ppm->known_at !== null && $ppm->status !== \App\Models\RepairRequest::STATUS_REJECTED, 'active' => $ppm->status === \App\Models\RepairRequest::STATUS_WAITING_FUNCTION_HEAD],
        ['key' => 'received', 'label' => '3. Diterima Maint.', 'done' => $ppm->received_at !== null, 'active' => $ppm->status === \App\Models\RepairRequest::STATUS_WAITING_MAINTENANCE],
        ['key' => 'reported', 'label' => '4. Selesai Maint.', 'done' => $ppm->reported_at !== null, 'active' => $ppm->status === \App\Models\RepairRequest::STATUS_IN_PROGRESS],
        ['key' => 'approved', 'label' => '5. Kepala Maint.', 'done' => $ppm->approved_at !== null, 'active' => $ppm->status === \App\Models\RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD],
        ['key' => 'handover', 'label' => '6. Serah Terima', 'done' => $ppm->status === \App\Models\RepairRequest::STATUS_COMPLETED, 'active' => $ppm->status === \App\Models\RepairRequest::STATUS_WAITING_HANDOVER],
    ];
@endphp

<ol class="ppm-stepper is-compact" aria-label="Tahap proses PPM">
    @foreach($steps as $step)
        <li class="ppm-step {{ $step['done'] ? 'is-done' : ($step['active'] ? 'is-active' : '') }}">
            <span>{{ $step['label'] }}</span>
        </li>
    @endforeach
</ol>

@if($ppm->status === \App\Models\RepairRequest::STATUS_REJECTED)
    <div class="alert error" role="alert">
        <div>
            <strong>Permohonan ini ditolak oleh Kepala Fungsi ({{ $ppm->known_by_name }} · {{ $ppm->known_at?->format('d/m/Y H:i') }}).</strong>
            <p style="margin: 6px 0 0;">Alasan: {{ $ppm->rejection_reason }}</p>
        </div>
    </div>
@endif

{{-- ===================================================================== --}}
{{-- SECTION 1: PEMOHON                                                    --}}
{{-- ===================================================================== --}}
<section class="card ppm-section-card is-compact">
    <div class="ppm-section-header">
        <div>
            <small class="muted">Section 1</small>
            <h2>Permohonan Pemohon</h2>
        </div>
        @if($canViewMaintenanceSection && ! $ppm->canUserKnow($user))
            <span class="badge">Read-Only (Info Kerusakan)</span>
        @endif
    </div>

    <div class="ppm-meta-grid">
        <div><small class="muted">Seksi</small><strong>{{ $ppm->section_name }}</strong></div>
        <div><small class="muted">Sub. Seksi</small><strong>{{ $ppm->sub_section_name ?: '-' }}</strong></div>
        <div><small class="muted">Mesin / Alat</small><strong>{{ $ppm->machine_name }}</strong></div>
        <div><small class="muted">No. Mesin / Alat</small><strong>{{ $ppm->machine_code }}</strong></div>
        <div><small class="muted">Tanggal &amp; Jam Rusak</small><strong>{{ $ppm->broken_at->format('d/m/Y · H:i') }}</strong></div>
        <div><small class="muted">Status Urgensi</small><div>@include('status', ['status' => $ppm->urgency])</div></div>
    </div>

    <div class="ppm-text-box">
        <small class="muted">Keterangan Kerusakan</small>
        <p style="margin: 4px 0 0; white-space: pre-line;">{{ $ppm->damage_description }}</p>
    </div>

    <div class="ppm-sig-grid is-compact">
        @include('ppm._signature_card', [
            'ppm' => $ppm,
            'slot' => 'requested',
            'title' => 'Dibuat Oleh (Pemohon)',
            'signaturePath' => $ppm->requested_signature_path,
            'signerName' => $ppm->requested_by_name,
            'signerPosition' => $ppm->requested_by_position ?: 'Pemohon',
            'signedAt' => $ppm->requested_at,
        ])

        @include('ppm._signature_card', [
            'ppm' => $ppm,
            'slot' => 'known',
            'title' => 'Diketahui Oleh (Kepala Fungsi)',
            'signaturePath' => $ppm->known_signature_path,
            'signerName' => $ppm->known_by_name,
            'signerPosition' => $ppm->known_by_position ?: 'Kepala Fungsi',
            'signedAt' => $ppm->known_at,
            'isRejected' => $ppm->status === \App\Models\RepairRequest::STATUS_REJECTED,
            'waitingText' => 'Menunggu persetujuan Kepala Fungsi',
        ])
    </div>

    @if($ppm->canUserKnow($user))
        <div class="ppm-action-panel">
            <h3>Persetujuan Kepala Fungsi</h3>
            <p class="muted" style="margin-top: 0;">Bubuhkan tanda tangan untuk menyetujui dan meneruskan permohonan ini ke bagian Maintenance, atau isi alasan untuk menolak.</p>
            <form method="post" action="{{ route('ppm.know', $ppm) }}" class="stack">
                @csrf
                @include('ppm._signature_pad', [
                    'name' => 'signature',
                    'id' => 'sig-known',
                    'label' => 'Tanda Tangan Diketahui Oleh (Kepala Fungsi)',
                    'signerName' => $user->name,
                    'signerPosition' => $user->position ?: 'Kepala Fungsi',
                    'required' => true,
                    'allowRejectBypass' => true,
                ])
                <div>
                    <label for="ppm-reject-reason">Alasan Penolakan (wajib diisi hanya jika menolak)</label>
                    <textarea id="ppm-reject-reason" name="rejection_reason" maxlength="2000" placeholder="Isi alasan penolakan jika permohonan ditolak...">{{ old('rejection_reason') }}</textarea>
                </div>
                <div class="actions">
                    <button type="submit" name="decision" value="approved">Ketahui &amp; Teruskan ke Maintenance</button>
                    <button type="submit" name="decision" value="rejected">Tolak Permohonan</button>
                </div>
            </form>
        </div>
    @endif
</section>

{{-- ===================================================================== --}}
{{-- SECTION 2: MAINTENANCE (Hanya tampil untuk Maintenance / Admin)       --}}
{{-- ===================================================================== --}}
@if($canViewMaintenanceSection)
<section class="card ppm-section-card is-compact">
    <div class="ppm-section-header">
        <div>
            <small class="muted">Section 2 · Internal Maintenance</small>
            <h2>Penanganan Maintenance</h2>
        </div>
        @if($ppm->pp_number)
            <span class="badge verified">NO. P/P: {{ $ppm->pp_number }}</span>
        @endif
    </div>

    @if($ppm->status === \App\Models\RepairRequest::STATUS_WAITING_FUNCTION_HEAD)
        <p class="muted" style="margin: 4px 0 0;">Menunggu persetujuan Kepala Fungsi sebelum Maintenance dapat menerima dan menerbitkan NO. P/P.</p>
    @elseif($ppm->status === \App\Models\RepairRequest::STATUS_REJECTED)
        <p class="muted" style="margin: 4px 0 0;">Permohonan ini ditolak oleh Kepala Fungsi dan tidak diproses Maintenance.</p>
    @elseif($ppm->status === \App\Models\RepairRequest::STATUS_WAITING_MAINTENANCE)
        @can('ppm.receive')
            <div class="ppm-action-panel" style="margin-top: 0;">
                <h3>Terima Permohonan &amp; Generate NO. P/P</h3>
                <p class="muted" style="margin-top: 0;">Saat form diterima, sistem akan men-generate <strong>NO. P/P</strong> secara otomatis (format: <code>{{ config('ppm.number_format') }}</code>).</p>
                <form method="post" action="{{ route('ppm.receive', $ppm) }}" class="stack">
                    @csrf
                    <div class="grid">
                        <div>
                            <label for="ppm-received-date">Tanggal Diterima <span class="required">*</span></label>
                            <input id="ppm-received-date" type="date" name="received_date" value="{{ old('received_date', now()->format('Y-m-d')) }}" required>
                        </div>
                        <div>
                            <label for="ppm-received-time">Jam Diterima <span class="required">*</span></label>
                            <input id="ppm-received-time" type="time" name="received_time" value="{{ old('received_time', now()->format('H:i')) }}" required>
                        </div>
                    </div>

                    <div>
                        <div class="ppm-dynamic-header">
                            <label style="margin:0;">Petugas Perbaikan Awal (opsional, dapat ditambah atau diubah nanti)</label>
                            <button type="button" class="secondary small-btn" data-add-tech="receive-tech-list">+ Tambah Petugas</button>
                        </div>
                        <div id="receive-tech-list" class="ppm-dynamic-list">
                            <div class="ppm-dynamic-row" data-tech-row>
                                <input name="technicians[0][technician_name]" list="ppm-user-suggestions" placeholder="Nama petugas perbaikan..." maxlength="120">
                                <input name="technicians[0][role_note]" placeholder="Peran (opsional, misal: Lead)" maxlength="100">
                                <button type="button" class="secondary small-btn" data-remove-row>Hapus</button>
                            </div>
                        </div>
                    </div>

                    @include('ppm._signature_pad', [
                        'name' => 'signature',
                        'id' => 'sig-received',
                        'label' => 'Tanda Tangan Diterima dari Maintenance',
                        'signerName' => $user->name,
                        'signerPosition' => $user->position ?: 'Maintenance',
                        'required' => true,
                    ])

                    <div class="actions">
                        <button type="submit">Terima Form &amp; Generate NO. P/P</button>
                    </div>
                </form>
            </div>
        @else
            <p class="muted" style="margin: 4px 0 0;">Menunggu petugas Maintenance menerima permohonan ini dan menerbitkan NO. P/P.</p>
        @endcan
    @else
        {{-- Sudah diterima Maintenance --}}
        <div class="ppm-meta-grid">
            <div><small class="muted">NO. P/P</small><strong>{{ $ppm->pp_number }}</strong></div>
            <div><small class="muted">Tanggal &amp; Jam Diterima</small><strong>{{ $ppm->received_at?->format('d/m/Y · H:i') }}</strong></div>
            <div>
                @include('ppm._signature_card', [
                    'ppm' => $ppm,
                    'slot' => 'received',
                    'title' => 'Diterima dari Maintenance',
                    'signaturePath' => $ppm->received_signature_path,
                    'signerName' => $ppm->received_by_name,
                    'signerPosition' => $ppm->received_by_position ?: 'Maintenance',
                    'signedAt' => $ppm->received_signed_at,
                ])
            </div>
        </div>

        @if($ppm->status === \App\Models\RepairRequest::STATUS_IN_PROGRESS && $user->can('ppm.work'))
            <form id="ppm-work-form" method="post" action="{{ route('ppm.work', $ppm) }}" class="stack ppm-action-panel">
                @csrf
                <h3 style="margin-bottom: 4px;">Catatan Pelaksanaan Perbaikan</h3>

                <div>
                    <div class="ppm-dynamic-header">
                        <label style="margin:0;">Petugas Perbaikan (1-3 orang atau lebih) <span class="required">*</span></label>
                        <button type="button" class="secondary small-btn" data-add-tech="work-tech-list">+ Tambah Petugas</button>
                    </div>
                    <div id="work-tech-list" class="ppm-dynamic-list">
                        @php
                            $techRows = old('technicians', $ppm->technicians->map(fn ($t) => ['technician_name' => $t->technician_name, 'role_note' => $t->role_note])->all());
                            if (empty($techRows)) {
                                $techRows = [['technician_name' => '', 'role_note' => '']];
                            }
                        @endphp
                        @foreach($techRows as $idx => $row)
                            <div class="ppm-dynamic-row" data-tech-row>
                                <input name="technicians[{{ $idx }}][technician_name]" value="{{ $row['technician_name'] ?? '' }}" list="ppm-user-suggestions" placeholder="Nama petugas perbaikan..." maxlength="120">
                                <input name="technicians[{{ $idx }}][role_note]" value="{{ $row['role_note'] ?? '' }}" placeholder="Peran (opsional)" maxlength="100">
                                <button type="button" class="secondary small-btn" data-remove-row>Hapus</button>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label for="ppm-repair-action">Tindakan Perbaikan <span class="required">*</span></label>
                    <textarea id="ppm-repair-action" name="repair_action" maxlength="5000" placeholder="Uraikan langkah analisa dan tindakan perbaikan yang dilakukan...">{{ old('repair_action', $ppm->repair_action) }}</textarea>
                </div>

                <div>
                    <div class="ppm-dynamic-header">
                        <label style="margin:0;">Spare Part yang Digunakan</label>
                        <button type="button" class="secondary small-btn" data-add-part="work-part-list">+ Tambah Spare Part</button>
                    </div>
                    <div id="work-part-list" class="ppm-dynamic-list">
                        @php
                            $partRows = old('parts', $ppm->parts->map(fn ($p) => [
                                'part_name' => $p->part_name,
                                'specification' => $p->specification,
                                'quantity' => rtrim(rtrim(number_format((float) $p->quantity, 2, '.', ''), '0'), '.'),
                                'unit' => $p->unit,
                                'notes' => $p->notes,
                            ])->all());
                            if (empty($partRows)) {
                                $partRows = [['part_name' => '', 'specification' => '', 'quantity' => '1', 'unit' => 'pcs', 'notes' => '']];
                            }
                        @endphp
                        @foreach($partRows as $idx => $pRow)
                            <div class="ppm-part-row" data-part-row>
                                <input name="parts[{{ $idx }}][part_name]" value="{{ $pRow['part_name'] ?? '' }}" list="ppm-component-suggestions" placeholder="Nama spare part..." maxlength="150">
                                <input name="parts[{{ $idx }}][specification]" value="{{ $pRow['specification'] ?? '' }}" placeholder="Spesifikasi / kode" maxlength="150">
                                <input type="number" step="any" min="0.01" name="parts[{{ $idx }}][quantity]" value="{{ $pRow['quantity'] ?? '1' }}" placeholder="Qty">
                                <input name="parts[{{ $idx }}][unit]" value="{{ $pRow['unit'] ?? 'pcs' }}" placeholder="Satuan" maxlength="40">
                                <input name="parts[{{ $idx }}][notes]" value="{{ $pRow['notes'] ?? '' }}" placeholder="Catatan" maxlength="255">
                                <button type="button" class="secondary small-btn" data-remove-row>Hapus</button>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="actions">
                    <button type="submit" class="secondary">Simpan Progres Perbaikan</button>
                </div>
            </form>
        @else
            <div style="margin-bottom: 10px;">
                <small class="muted" style="display:block; margin-bottom: 4px;">Petugas Perbaikan</small>
                @if($ppm->technicians->isNotEmpty())
                    <p style="margin: 0;">
                        @foreach($ppm->technicians as $tech)
                            <strong>{{ $tech->technician_name }}</strong>@if($tech->role_note) <span class="muted">({{ $tech->role_note }})</span>@endif{{ !$loop->last ? ', ' : '' }}
                        @endforeach
                    </p>
                @else
                    <p class="muted" style="margin:0;">-</p>
                @endif
            </div>

            <div class="ppm-text-box">
                <small class="muted">Tindakan Perbaikan</small>
                <p style="margin: 4px 0 0; white-space: pre-line;">{{ $ppm->repair_action ?: '-' }}</p>
            </div>

            <div>
                <small class="muted" style="display:block; margin-bottom: 6px;">Spare Part yang Digunakan</small>
                <div class="table-wrap">
                    <table class="responsive-table" role="table">
                        <thead role="rowgroup">
                            <tr role="row">
                                <th scope="col" role="columnheader">Nama Spare Part</th>
                                <th scope="col" role="columnheader">Spesifikasi</th>
                                <th scope="col" role="columnheader">Jumlah</th>
                                <th scope="col" role="columnheader">Catatan</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @forelse($ppm->parts as $part)
                                <tr role="row">
                                    <td data-label="Nama Spare Part" role="cell"><div><strong>{{ $part->part_name }}</strong></div></td>
                                    <td data-label="Spesifikasi" role="cell"><div>{{ $part->specification ?: '-' }}</div></td>
                                    <td data-label="Jumlah" role="cell"><div>{{ rtrim(rtrim(number_format((float) $part->quantity, 2, '.', ''), '0'), '.') }} {{ $part->unit }}</div></td>
                                    <td data-label="Catatan" role="cell"><div>{{ $part->notes ?: '-' }}</div></td>
                                </tr>
                            @empty
                                <tr role="row"><td colspan="4" role="cell">Tidak ada penggantian spare part.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif

    <datalist id="ppm-user-suggestions">
        @foreach($technicianSuggestions as $u)
            <option value="{{ $u->name }}">{{ $u->position }}</option>
        @endforeach
    </datalist>
    <datalist id="ppm-component-suggestions">
        @foreach($componentSuggestions as $comp)
            <option value="{{ $comp->name }}">{{ $comp->specification }}</option>
        @endforeach
    </datalist>
</section>
@endif

{{-- ===================================================================== --}}
{{-- SECTION 3: SERAH TERIMA (Terlihat oleh Maintenance & Pemohon)         --}}
{{-- ===================================================================== --}}
<section class="card ppm-section-card is-compact">
    <div class="ppm-section-header">
        <div>
            <small class="muted">Section 3 · Serah Terima</small>
            <h2>Serah Terima Hasil Perbaikan</h2>
        </div>
    </div>

    <div class="ppm-handover-grid">
        {{-- Sub-section 3A: Dari Maintenance --}}
        <div class="ppm-subsection">
            <h3>A. Dari Maintenance</h3>

            @if($ppm->status === \App\Models\RepairRequest::STATUS_IN_PROGRESS && $user->can('ppm.report'))
                <form method="post" action="{{ route('ppm.report', $ppm) }}" class="stack" data-ppm-report-form>
                    @csrf
                    <div class="grid">
                        <div>
                            <label for="ppm-finished-date">Tanggal Selesai <span class="required">*</span></label>
                            <input id="ppm-finished-date" type="date" name="finished_date" value="{{ old('finished_date', now()->format('Y-m-d')) }}" required>
                        </div>
                        <div>
                            <label for="ppm-finished-time">Jam Selesai <span class="required">*</span></label>
                            <input id="ppm-finished-time" type="time" name="finished_time" value="{{ old('finished_time', now()->format('H:i')) }}" required>
                        </div>
                    </div>

                    <div class="ppm-consideration-box">
                        <strong style="display:block; margin-bottom: 8px;">Pertimbangan Kerusakan</strong>

                        <div class="ppm-question-item">
                            <p style="margin: 0 0 6px;"><strong>1.</strong> Apakah jenis kerusakan ini perlu dimasukkan ke dalam butir pemeriksaan, dengan memperhitungkan frekuensi kerusakan? <span class="required">*</span></p>
                            <div class="row" style="margin-bottom: 6px;">
                                <label><input type="radio" name="add_to_checklist" value="1" @checked(old('add_to_checklist') === '1') required> Ya (Yes)</label>
                                <label><input type="radio" name="add_to_checklist" value="0" @checked(old('add_to_checklist') === '0') required> Tidak (No)</label>
                            </div>
                            <textarea name="add_to_checklist_note" maxlength="2000" placeholder="Penjelasan pertimbangan butir pemeriksaan (opsional)...">{{ old('add_to_checklist_note') }}</textarea>
                        </div>

                        <div class="ppm-question-item">
                            <p style="margin: 0 0 6px;"><strong>2.</strong> Apakah layak disediakan sparepart, dalam hal downtime terlalu lama dibandingkan dengan harganya? <span class="required">*</span></p>
                            <div class="row" style="margin-bottom: 6px;">
                                <label><input type="radio" name="provide_sparepart" value="1" @checked(old('provide_sparepart') === '1') required> Ya (Yes)</label>
                                <label><input type="radio" name="provide_sparepart" value="0" @checked(old('provide_sparepart') === '0') required> Tidak (No)</label>
                            </div>
                            <textarea name="provide_sparepart_note" maxlength="2000" placeholder="Penjelasan pertimbangan penyediaan sparepart (opsional)...">{{ old('provide_sparepart_note') }}</textarea>
                        </div>
                    </div>

                    @include('ppm._signature_pad', [
                        'name' => 'signature',
                        'id' => 'sig-reported',
                        'label' => 'Tanda Tangan Dilaporkan Oleh (Maintenance)',
                        'signerName' => $user->name,
                        'signerPosition' => $user->position ?: 'Maintenance',
                        'required' => true,
                    ])

                    <div class="actions">
                        <button type="submit">Laporkan Perbaikan Selesai</button>
                    </div>
                </form>
            @elseif($ppm->finished_at)
                <div class="ppm-meta-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                    <div><small class="muted">Tanggal Selesai</small><strong>{{ $ppm->finished_at->format('d/m/Y') }}</strong></div>
                    <div><small class="muted">Jam Selesai</small><strong>{{ $ppm->finished_at->format('H:i') }}</strong></div>
                </div>

                <div class="ppm-consideration-box">
                    <strong style="display:block; margin-bottom: 8px;">Pertimbangan Kerusakan</strong>
                    <div class="ppm-question-item">
                        <p style="margin: 0 0 4px;"><strong>1.</strong> Apakah jenis kerusakan ini perlu dimasukkan ke dalam butir pemeriksaan, dengan memperhitungkan frekuensi kerusakan?</p>
                        <span class="badge {{ $ppm->add_to_checklist ? 'verified' : 'draft' }}">{{ $ppm->add_to_checklist ? 'Ya (Yes)' : 'Tidak (No)' }}</span>
                        @if($ppm->add_to_checklist_note)
                            <p class="muted" style="margin: 4px 0 0; white-space: pre-line;">{{ $ppm->add_to_checklist_note }}</p>
                        @endif
                    </div>
                    <div class="ppm-question-item">
                        <p style="margin: 0 0 4px;"><strong>2.</strong> Apakah layak disediakan sparepart, dalam hal downtime terlalu lama dibandingkan dengan harganya?</p>
                        <span class="badge {{ $ppm->provide_sparepart ? 'verified' : 'draft' }}">{{ $ppm->provide_sparepart ? 'Ya (Yes)' : 'Tidak (No)' }}</span>
                        @if($ppm->provide_sparepart_note)
                            <p class="muted" style="margin: 4px 0 0; white-space: pre-line;">{{ $ppm->provide_sparepart_note }}</p>
                        @endif
                    </div>
                </div>

                <div class="stack" style="gap: 8px;">
                    @include('ppm._signature_card', [
                        'ppm' => $ppm,
                        'slot' => 'reported',
                        'title' => 'Dilaporkan Oleh (Maintenance)',
                        'signaturePath' => $ppm->reported_signature_path,
                        'signerName' => $ppm->reported_by_name,
                        'signerPosition' => $ppm->reported_by_position ?: 'Maintenance',
                        'signedAt' => $ppm->reported_at,
                    ])

                    @include('ppm._signature_card', [
                        'ppm' => $ppm,
                        'slot' => 'approved',
                        'title' => 'Disetujui Oleh (Kepala Maintenance)',
                        'signaturePath' => $ppm->approved_signature_path,
                        'signerName' => $ppm->approved_by_name,
                        'signerPosition' => $ppm->approved_by_position ?: 'Kepala Maintenance',
                        'signedAt' => $ppm->approved_at,
                        'waitingText' => 'Menunggu persetujuan Kepala Maintenance',
                    ])
                </div>

                @if($ppm->status === \App\Models\RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD && $user->can('ppm.approve'))
                    <div class="ppm-action-panel">
                        <h4>Persetujuan Kepala Maintenance</h4>
                        <form method="post" action="{{ route('ppm.approve', $ppm) }}" class="stack">
                            @csrf
                            @include('ppm._signature_pad', [
                                'name' => 'signature',
                                'id' => 'sig-approved',
                                'label' => 'Tanda Tangan Disetujui Oleh (Kepala Maintenance)',
                                'signerName' => $user->name,
                                'signerPosition' => $user->position ?: 'Kepala Maintenance',
                                'required' => true,
                            ])
                            <div class="actions">
                                <button type="submit">Setujui Penyelesaian Perbaikan</button>
                            </div>
                        </form>
                    </div>
                @endif
            @else
                <p class="muted" style="margin: 4px 0 0;">Menunggu penyelesaian dan laporan dari bagian Maintenance.</p>
            @endif
        </div>

        {{-- Sub-section 3B: Dari Pemohon --}}
        <div class="ppm-subsection">
            <h3>B. Dari Pemohon</h3>

            @if($ppm->canUserHandover($user))
                <p class="muted" style="margin-top: 0;">Perbaikan telah disetujui Kepala Maintenance. Konfirmasi bahwa perbaikan telah selesai dan diterima dengan baik.</p>
                <form method="post" action="{{ route('ppm.handover', $ppm) }}" class="stack">
                    @csrf
                    <div class="grid">
                        <div>
                            <label for="ppm-handover-date">Tanggal Diterima <span class="required">*</span></label>
                            <input id="ppm-handover-date" type="date" name="handover_date" value="{{ old('handover_date', now()->format('Y-m-d')) }}" required>
                        </div>
                        <div>
                            <label for="ppm-handover-time">Jam Diterima <span class="required">*</span></label>
                            <input id="ppm-handover-time" type="time" name="handover_time" value="{{ old('handover_time', now()->format('H:i')) }}" required>
                        </div>
                    </div>

                    <div>
                        <label for="ppm-handover-notes">Catatan Serah Terima (opsional)</label>
                        <textarea id="ppm-handover-notes" name="handover_notes" maxlength="2000" placeholder="Misal: Mesin sudah diuji coba dan berjalan normal...">{{ old('handover_notes') }}</textarea>
                    </div>

                    @include('ppm._signature_pad', [
                        'name' => 'signature',
                        'id' => 'sig-handover',
                        'label' => 'Tanda Tangan Diterima Oleh (Pemohon)',
                        'signerName' => $user->name,
                        'signerPosition' => $user->position ?: 'Pemohon',
                        'required' => true,
                    ])

                    <div class="actions">
                        <button type="submit">Konfirmasi Selesai &amp; Diterima Dengan Baik</button>
                    </div>
                </form>
            @elseif($ppm->handover_received_at)
                <div class="ppm-meta-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                    <div><small class="muted">Tanggal Diterima</small><strong>{{ $ppm->handover_received_at->format('d/m/Y') }}</strong></div>
                    <div><small class="muted">Jam Diterima</small><strong>{{ $ppm->handover_received_at->format('H:i') }}</strong></div>
                </div>
                <p style="margin: 0 0 10px;"><span class="badge verified">Perbaikan Selesai dan Diterima Dengan Baik</span></p>
                @if($ppm->handover_notes)
                    <div class="ppm-text-box">
                        <small class="muted">Catatan Pemohon</small>
                        <p style="margin: 4px 0 0; white-space: pre-line;">{{ $ppm->handover_notes }}</p>
                    </div>
                @endif
                @include('ppm._signature_card', [
                    'ppm' => $ppm,
                    'slot' => 'handover',
                    'title' => 'Diterima Oleh (Pemohon)',
                    'signaturePath' => $ppm->handover_signature_path,
                    'signerName' => $ppm->handover_by_name,
                    'signerPosition' => $ppm->handover_by_position ?: 'Pemohon',
                    'signedAt' => $ppm->handover_signed_at,
                ])
            @else
                <p class="muted" style="margin: 4px 0 0;">
                    @if($ppm->status === \App\Models\RepairRequest::STATUS_WAITING_HANDOVER)
                        Menunggu konfirmasi serah terima &amp; tanda tangan dari pihak Pemohon.
                    @else
                        Serah terima Pemohon dapat diisi setelah perbaikan disetujui oleh Kepala Maintenance.
                    @endif
                </p>
            @endif
        </div>
    </div>
</section>

{{-- Riwayat Tindakan (Collapsible agar halaman tetap ringkas) --}}
<section class="card ppm-section-card is-compact">
    <details class="ppm-history-details">
        <summary>Riwayat Tindakan ({{ $logs->count() }} catatan)</summary>
        @php
            $actionLabels = [
                'ppm_created' => 'PPM dibuat oleh Pemohon',
                'ppm_known' => 'Diketahui oleh Kepala Fungsi',
                'ppm_rejected' => 'Ditolak oleh Kepala Fungsi',
                'ppm_received' => 'Diterima oleh Maintenance (NO. P/P terbit)',
                'ppm_work_updated' => 'Progres perbaikan Maintenance diperbarui',
                'ppm_reported' => 'Perbaikan dilaporkan selesai oleh Maintenance',
                'ppm_approved' => 'Penyelesaian disetujui oleh Kepala Maintenance',
                'ppm_completed' => 'Serah terima dikonfirmasi oleh Pemohon (Selesai)',
            ];
        @endphp
        @forelse($logs as $log)
            <div class="item" style="padding: 10px 0;">
                <strong>{{ $actionLabels[$log->action] ?? $log->action }}</strong> · {{ $log->user?->name ?? 'Sistem' }}
                <small>{{ $log->created_at->format('d/m/Y H:i') }}</small>
                @if($log->action === 'ppm_rejected' && !empty($log->details['reason']))
                    <p style="margin: 4px 0 0;">Alasan: {{ $log->details['reason'] }}</p>
                @elseif($log->action === 'ppm_received' && !empty($log->details['pp_number']))
                    <p style="margin: 4px 0 0;">NO. P/P: <strong>{{ $log->details['pp_number'] }}</strong></p>
                @endif
            </div>
        @empty
            <p class="muted" style="margin: 6px 0 0;">Belum ada catatan riwayat.</p>
        @endforelse
    </details>
</section>
@endsection

@push('scripts')
<script src="{{ asset('ppm.js') }}?v={{ filemtime(public_path('ppm.js')) }}" defer></script>
@endpush
