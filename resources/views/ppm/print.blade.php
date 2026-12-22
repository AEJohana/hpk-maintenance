<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak PPM · {{ $ppm->pp_number ?: 'PPM #'.$ppm->id }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px; background: #f3f5f9; color: #111827; font: 12px/1.45 "Segoe UI", Arial, sans-serif; }
        .toolbar { max-width: 820px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 7px; border: 1px solid #cbd5e1; background: #265bdb; color: #fff; font: 600 13px/1.2 inherit; text-decoration: none; cursor: pointer; }
        .toolbar a { background: #fff; color: #1e293b; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 20px 24px; border: 1px solid #cbd5e1; }
        .doc-header { display: flex; justify-content: space-between; align-items: center; border: 1.5px solid #111827; padding: 10px 14px; margin-bottom: 12px; }
        .doc-header h1 { margin: 0; font-size: 16px; letter-spacing: .3px; }
        .doc-header small { display: block; color: #4b5563; font-size: 11px; }
        .pp-box { text-align: right; }
        .pp-box strong { display: block; font-size: 14px; }
        .section { border: 1.5px solid #111827; margin-bottom: 12px; }
        .section-title { background: #e5ecf8; border-bottom: 1px solid #111827; padding: 6px 10px; font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; }
        .section-body { padding: 10px 12px; }
        table.info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.info td { padding: 4px 6px; vertical-align: top; }
        table.info td.lbl { width: 150px; color: #374151; font-weight: 600; }
        table.grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.grid th, table.grid td { border: 1px solid #9ca3af; padding: 5px 7px; text-align: left; vertical-align: top; }
        table.grid th { background: #f3f4f6; font-size: 11px; }
        .box { border: 1px solid #9ca3af; padding: 7px 9px; min-height: 44px; white-space: pre-line; margin-top: 4px; }
        .sig-row { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 10px; }
        .sig-cell { border: 1px solid #9ca3af; padding: 8px; text-align: center; min-height: 118px; display: flex; flex-direction: column; justify-content: space-between; }
        .sig-cell img { max-height: 58px; max-width: 100%; object-fit: contain; margin: 4px auto; display: block; }
        .sig-cell .sig-title { font-size: 11px; font-weight: 600; color: #374151; }
        .sig-cell .sig-name { font-size: 11px; font-weight: 700; border-top: 1px solid #cbd5e1; padding-top: 4px; }
        .sig-cell .sig-time { font-size: 10px; color: #4b5563; }
        .handover-cols { display: grid; grid-template-columns: 1.25fr 1fr; gap: 12px; }
        .sub-box { border: 1px solid #9ca3af; padding: 9px 10px; }
        .sub-box h3 { margin: 0 0 8px; font-size: 12px; border-bottom: 1px solid #d1d5db; padding-bottom: 4px; }
        .q-block { border: 1px dashed #9ca3af; padding: 6px 8px; margin-top: 8px; }
        .tag { display: inline-block; padding: 1px 7px; border-radius: 4px; font-size: 11px; font-weight: 700; border: 1px solid #9ca3af; }
        .tag.mendesak { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        .tag.normal { background: #dbeafe; color: #1e40af; border-color: #93c5fd; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { border: 0; padding: 0; max-width: none; }
            @page { size: A4 portrait; margin: 12mm; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <a href="{{ route('ppm.show', $ppm) }}">← Kembali ke Detail PPM</a>
    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <a href="{{ route('ppm.print-compact', $ppm) }}">Format Ringkas (1/2 A4)</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF (A4)</button>
    </div>
</div>

<div class="sheet">
    <div class="doc-header">
        <div>
            <small>KAROSERI HPK · DEPARTEMEN MAINTENANCE</small>
            <h1>PERMOHONAN PERBAIKAN MESIN / ALAT (PPM)</h1>
        </div>
        <div class="pp-box">
            <small>NO. P/P</small>
            <strong>{{ $ppm->pp_number ?: 'Belum terbit (PPM #'.$ppm->id.')' }}</strong>
        </div>
    </div>

    {{-- SECTION 1: PEMOHON --}}
    <div class="section">
        <div class="section-title">1. Pemohon</div>
        <div class="section-body">
            <table class="info">
                <tr>
                    <td class="lbl">Seksi</td><td>: {{ $ppm->section_name }}</td>
                    <td class="lbl">Tanggal / Jam Rusak</td><td>: {{ $ppm->broken_at->format('d/m/Y · H:i') }}</td>
                </tr>
                <tr>
                    <td class="lbl">Sub. Seksi</td><td>: {{ $ppm->sub_section_name ?: '-' }}</td>
                    <td class="lbl">Status Urgensi</td><td>: <span class="tag {{ $ppm->urgency }}">{{ $ppm->urgencyLabel() }}</span></td>
                </tr>
                <tr>
                    <td class="lbl">Mesin / Alat</td><td>: {{ $ppm->machine_name }}</td>
                    <td class="lbl">No. Mesin / Alat</td><td>: {{ $ppm->machine_code }}</td>
                </tr>
            </table>
            <div><strong>Keterangan Kerusakan:</strong></div>
            <div class="box">{{ $ppm->damage_description }}</div>

            <div class="sig-row">
                <div class="sig-cell">
                    <div class="sig-title">Dibuat Oleh (Pemohon)</div>
                    @if($ppm->requested_signature_path)
                        <img src="{{ route('ppm.signature', [$ppm, 'requested']) }}" alt="TTD Pemohon">
                    @endif
                    <div>
                        <div class="sig-name">{{ $ppm->requested_by_name }}</div>
                        <div class="sig-time">{{ $ppm->requested_at?->format('d/m/Y H:i') }}</div>
                    </div>
                </div>
                <div class="sig-cell">
                    <div class="sig-title">Diketahui Oleh (Kepala Fungsi)</div>
                    @if($ppm->known_signature_path)
                        <img src="{{ route('ppm.signature', [$ppm, 'known']) }}" alt="TTD Kepala Fungsi">
                    @endif
                    <div>
                        <div class="sig-name">{{ $ppm->known_by_name ?: '-' }}</div>
                        <div class="sig-time">{{ $ppm->known_at?->format('d/m/Y H:i') ?: 'Menunggu persetujuan' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- SECTION 2: MAINTENANCE (Hanya tampil untuk Maintenance / Admin) --}}
    @if($canViewMaintenanceSection)
    <div class="section">
        <div class="section-title">2. Maintenance</div>
        <div class="section-body">
            <table class="info">
                <tr>
                    <td class="lbl">NO. P/P</td><td>: <strong>{{ $ppm->pp_number ?: '-' }}</strong></td>
                    <td class="lbl">Tanggal / Jam Diterima</td><td>: {{ $ppm->received_at?->format('d/m/Y · H:i') ?: '-' }}</td>
                </tr>
                <tr>
                    <td class="lbl">Petugas Perbaikan</td>
                    <td colspan="3">:
                        @if($ppm->technicians->isNotEmpty())
                            {{ $ppm->technicians->map(fn ($t) => $t->technician_name.($t->role_note ? ' ('.$t->role_note.')' : ''))->implode(', ') }}
                        @else
                            -
                        @endif
                    </td>
                </tr>
            </table>

            <div><strong>Tindakan Perbaikan:</strong></div>
            <div class="box">{{ $ppm->repair_action ?: '-' }}</div>

            <div style="margin-top: 8px;"><strong>Spare Part yang Digunakan:</strong></div>
            <table class="grid">
                <thead>
                    <tr>
                        <th style="width: 30px;">No</th>
                        <th>Nama Spare Part</th>
                        <th>Spesifikasi</th>
                        <th style="width: 90px;">Jumlah</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ppm->parts as $part)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $part->part_name }}</td>
                            <td>{{ $part->specification ?: '-' }}</td>
                            <td>{{ rtrim(rtrim(number_format((float) $part->quantity, 2, '.', ''), '0'), '.') }} {{ $part->unit }}</td>
                            <td>{{ $part->notes ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center; color:#6b7280;">Tidak ada penggantian spare part.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <div class="sig-row" style="grid-template-columns: 240px;">
                <div class="sig-cell">
                    <div class="sig-title">Diterima dari Maintenance</div>
                    @if($ppm->received_signature_path)
                        <img src="{{ route('ppm.signature', [$ppm, 'received']) }}" alt="TTD Diterima Maintenance">
                    @endif
                    <div>
                        <div class="sig-name">{{ $ppm->received_by_name ?: '-' }}</div>
                        <div class="sig-time">{{ $ppm->received_signed_at?->format('d/m/Y H:i') ?: '' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- SECTION 3: SERAH TERIMA --}}
    <div class="section">
        <div class="section-title">3. Serah Terima</div>
        <div class="section-body">
            <div class="handover-cols">
                <div class="sub-box">
                    <h3>A. Dari Maintenance</h3>
                    <table class="info">
                        <tr>
                            <td class="lbl" style="width: 115px;">Tanggal Selesai</td>
                            <td>: {{ $ppm->finished_at?->format('d/m/Y') ?: '-' }}</td>
                        </tr>
                        <tr>
                            <td class="lbl" style="width: 115px;">Jam Selesai</td>
                            <td>: {{ $ppm->finished_at?->format('H:i') ?: '-' }}</td>
                        </tr>
                    </table>

                    <div class="q-block">
                        <strong>Pertimbangan Kerusakan:</strong>
                        <p style="margin: 5px 0 4px;">
                            1. Apakah jenis kerusakan ini perlu dimasukkan ke dalam butir pemeriksaan, dengan memperhitungkan frekuensi kerusakan?<br>
                            Jawaban: <strong>{{ $ppm->add_to_checklist === null ? '-' : ($ppm->add_to_checklist ? 'Ya (Yes)' : 'Tidak (No)') }}</strong>
                            @if($ppm->add_to_checklist_note)<br><em>Catatan: {{ $ppm->add_to_checklist_note }}</em>@endif
                        </p>
                        <p style="margin: 5px 0 0;">
                            2. Apakah layak disediakan sparepart, dalam hal downtime terlalu lama dibandingkan dengan harganya?<br>
                            Jawaban: <strong>{{ $ppm->provide_sparepart === null ? '-' : ($ppm->provide_sparepart ? 'Ya (Yes)' : 'Tidak (No)') }}</strong>
                            @if($ppm->provide_sparepart_note)<br><em>Catatan: {{ $ppm->provide_sparepart_note }}</em>@endif
                        </p>
                    </div>

                    <div class="sig-row">
                        <div class="sig-cell">
                            <div class="sig-title">Dilaporkan Oleh</div>
                            @if($ppm->reported_signature_path)
                                <img src="{{ route('ppm.signature', [$ppm, 'reported']) }}" alt="TTD Dilaporkan Oleh">
                            @endif
                            <div>
                                <div class="sig-name">{{ $ppm->reported_by_name ?: '-' }}</div>
                                <div class="sig-time">{{ $ppm->reported_at?->format('d/m/Y H:i') ?: '' }}</div>
                            </div>
                        </div>
                        <div class="sig-cell">
                            <div class="sig-title">Disetujui Kepala Maintenance</div>
                            @if($ppm->approved_signature_path)
                                <img src="{{ route('ppm.signature', [$ppm, 'approved']) }}" alt="TTD Kepala Maintenance">
                            @endif
                            <div>
                                <div class="sig-name">{{ $ppm->approved_by_name ?: '-' }}</div>
                                <div class="sig-time">{{ $ppm->approved_at?->format('d/m/Y H:i') ?: '' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="sub-box">
                    <h3>B. Dari Pemohon</h3>
                    <p style="margin: 0 0 8px;">Perbaikan selesai dan diterima dengan baik pada:</p>
                    <table class="info">
                        <tr>
                            <td class="lbl" style="width: 90px;">Tanggal</td>
                            <td>: {{ $ppm->handover_received_at?->format('d/m/Y') ?: '-' }}</td>
                        </tr>
                        <tr>
                            <td class="lbl" style="width: 90px;">Jam</td>
                            <td>: {{ $ppm->handover_received_at?->format('H:i') ?: '-' }}</td>
                        </tr>
                    </table>
                    @if($ppm->handover_notes)
                        <div class="box" style="margin-bottom: 10px;">{{ $ppm->handover_notes }}</div>
                    @endif
                    <div class="sig-cell" style="margin-top: 14px;">
                        <div class="sig-title">Diterima Oleh (Pemohon)</div>
                        @if($ppm->handover_signature_path)
                            <img src="{{ route('ppm.signature', [$ppm, 'handover']) }}" alt="TTD Diterima Oleh">
                        @endif
                        <div>
                            <div class="sig-name">{{ $ppm->handover_by_name ?: '-' }}</div>
                            <div class="sig-time">{{ $ppm->handover_signed_at?->format('d/m/Y H:i') ?: '' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
