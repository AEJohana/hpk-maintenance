<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Ringkas 1/2 A4 · {{ $ppm->pp_number ?: 'PPM #'.$ppm->id }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px;
            background: #eef2f7;
            color: #0f172a;
            font: 10.5px/1.35 "Segoe UI", Arial, sans-serif;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .toolbar-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .toolbar button,
        .toolbar a {
            padding: 7px 12px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #1d4ed8;
            color: #fff;
            font: 600 12px/1.2 inherit;
            text-decoration: none;
            cursor: pointer;
        }
        .toolbar a {
            background: #fff;
            color: #0f2544;
        }
        .toolbar a:hover { background: #f8fafc; }
        .slip-stage {
            max-width: 210mm;
            margin: 0 auto;
        }
        .slip {
            width: 196mm;
            max-width: 100%;
            min-height: 132mm;
            margin: 0 auto;
            background: #fff;
            border: 1.5px solid #0f2544;
            padding: 6mm 7mm 5mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 5px;
        }
        .cut-guide {
            max-width: 196mm;
            margin: 8px auto 0;
            border-top: 1px dashed #94a3b8;
            padding-top: 3px;
            text-align: center;
            font-size: 9.5px;
            color: #64748b;
        }
        .slip-header {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto auto;
            align-items: center;
            gap: 8px;
            border-bottom: 1.5px solid #0f2544;
            padding-bottom: 5px;
        }
        .slip-brand {
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .5px;
            color: #475569;
            text-transform: uppercase;
        }
        .slip-header h1 {
            margin: 1px 0 3px;
            font-size: 13px;
            color: #0f2544;
            letter-spacing: .2px;
        }
        .tag-row {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
        }
        .tag {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 3px;
            font-size: 9.5px;
            font-weight: 700;
            border: 1px solid #94a3b8;
            background: #f1f5f9;
            color: #1e293b;
        }
        .tag.mendesak { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        .tag.normal { background: #dbeafe; color: #1e40af; border-color: #93c5fd; }
        .tag.completed { background: #dcfce7; color: #166534; border-color: #86efac; }
        .pp-pill {
            border: 1.2px solid #0f2544;
            background: #f8fafc;
            padding: 4px 8px;
            text-align: right;
            min-width: 112px;
        }
        .pp-pill small {
            display: block;
            font-size: 8.5px;
            color: #475569;
            text-transform: uppercase;
        }
        .pp-pill strong {
            display: block;
            font-size: 12px;
            color: #0f2544;
        }
        .qr-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border: 1px solid #cbd5e1;
            padding: 3px 4px;
            background: #fff;
            width: 84px;
        }
        .qr-box svg {
            display: block;
            width: 68px;
            height: 68px;
        }
        .qr-caption {
            margin-top: 2px;
            font-size: 7.5px;
            font-weight: 700;
            color: #0f2544;
            text-align: center;
            line-height: 1.15;
        }
        table.meta {
            width: 100%;
            border-collapse: collapse;
        }
        table.meta td {
            border: 1px solid #cbd5e1;
            padding: 3px 5px;
            vertical-align: top;
        }
        table.meta td.lbl {
            width: 15%;
            background: #f1f5f9;
            font-weight: 700;
            color: #334155;
            white-space: nowrap;
        }
        .body-grid {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 6px;
        }
        .panel {
            border: 1px solid #94a3b8;
            padding: 4px 6px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .panel-title {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
            color: #0f2544;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 2px;
        }
        .panel-text {
            margin: 0;
            white-space: pre-line;
            word-break: break-word;
            font-size: 10px;
        }
        .parts-mini {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5px;
        }
        .parts-mini th,
        .parts-mini td {
            border: 1px solid #cbd5e1;
            padding: 2px 4px;
            text-align: left;
        }
        .parts-mini th {
            background: #f1f5f9;
            font-size: 8.5px;
        }
        .consider-row {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            font-size: 9.5px;
        }
        .sig-strip {
            display: grid;
            grid-template-columns: repeat({{ $canViewMaintenanceSection ? 6 : 5 }}, minmax(0, 1fr));
            gap: 4px;
        }
        .sig-mini {
            border: 1px solid #94a3b8;
            padding: 3px 4px;
            text-align: center;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 46px;
        }
        .sig-mini .role {
            font-size: 8px;
            font-weight: 700;
            color: #334155;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 2px;
        }
        .sig-mini .status {
            font-size: 8.5px;
            font-weight: 700;
            margin: 2px 0;
        }
        .sig-mini .status.ok { color: #166534; }
        .sig-mini .status.reject { color: #991b1b; }
        .sig-mini .status.wait { color: #64748b; }
        .sig-mini .name {
            font-size: 8.5px;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sig-mini .time {
            font-size: 7.5px;
            color: #475569;
        }
        .slip-foot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            font-size: 8px;
            color: #475569;
            border-top: 1px solid #cbd5e1;
            padding-top: 3px;
        }
        .slip-foot code {
            font-family: Consolas, monospace;
            font-size: 7.5px;
            color: #0f2544;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .slip-stage { max-width: none; }
            .slip { width: 100%; border-width: 1.2px; }
            @page { size: A5 landscape; margin: 6mm; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <a href="{{ route('ppm.show', $ppm) }}">← Kembali ke Detail PPM</a>
    <div class="toolbar-group">
        <a href="{{ route('ppm.print', $ppm) }}">Buka Format Lengkap (A4)</a>
        <button type="button" onclick="window.print()">Cetak Arsip 1/2 A4</button>
    </div>
</div>

<div class="slip-stage">
    <div class="slip">
        {{-- Header + NO. P/P + QR Code --}}
        <div class="slip-header">
            <div>
                <div class="slip-brand">KAROSERI HPK · ARSIP RAK MAINTENANCE (1/2 A4)</div>
                <h1>PERMOHONAN PERBAIKAN MESIN / ALAT (PPM)</h1>
                <div class="tag-row">
                    <span class="tag {{ $ppm->urgency }}">{{ $ppm->urgencyLabel() }}</span>
                    <span class="tag {{ $ppm->status }}">{{ $ppm->statusLabel() }}</span>
                </div>
            </div>
            <div class="pp-pill">
                <small>NO. P/P</small>
                <strong>{{ $ppm->pp_number ?: 'Belum Terbit' }}</strong>
                <small>PPM #{{ $ppm->id }}</small>
            </div>
            <div class="qr-box" title="Scan QR untuk preview cetak lengkap A4">
                {!! $qrSvg !!}
                <div class="qr-caption">Scan QR:<br>Preview A4</div>
            </div>
        </div>

        {{-- Identitas Ringkas --}}
        <table class="meta">
            <tr>
                <td class="lbl">Mesin / Alat</td>
                <td><strong>{{ $ppm->machine_name }}</strong> ({{ $ppm->machine_code }})</td>
                <td class="lbl">Tgl / Jam Rusak</td>
                <td>{{ $ppm->broken_at->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td class="lbl">Seksi / Sub</td>
                <td>{{ $ppm->section_name }}@if($ppm->sub_section_name) / {{ $ppm->sub_section_name }}@endif</td>
                <td class="lbl">Tgl Selesai</td>
                <td>{{ $ppm->finished_at?->format('d/m/Y H:i') ?: '-' }}</td>
            </tr>
            <tr>
                <td class="lbl">Pemohon</td>
                <td>{{ $ppm->requested_by_name }}</td>
                <td class="lbl">{{ $canViewMaintenanceSection ? 'Diterima / Serah' : 'Serah Terima' }}</td>
                <td>
                    @if($canViewMaintenanceSection)
                        {{ $ppm->received_at?->format('d/m/y H:i') ?: '-' }} · {{ $ppm->handover_received_at?->format('d/m/y H:i') ?: '-' }}
                    @else
                        {{ $ppm->handover_received_at?->format('d/m/Y H:i') ?: '-' }}
                    @endif
                </td>
            </tr>
        </table>

        {{-- Isi Utama 2 Kolom --}}
        <div class="body-grid">
            <div class="panel">
                <div class="panel-title">Keterangan Kerusakan</div>
                <p class="panel-text">{{ $ppm->damage_description }}</p>

                @if($canViewMaintenanceSection)
                    <div class="panel-title" style="margin-top: 3px;">Tindakan Perbaikan</div>
                    <p class="panel-text">{{ $ppm->repair_action ?: '-' }}</p>
                @endif

                @if($ppm->handover_notes)
                    <div class="panel-title" style="margin-top: 3px;">Catatan Serah Terima</div>
                    <p class="panel-text">{{ $ppm->handover_notes }}</p>
                @endif
            </div>

            <div class="panel">
                @if($canViewMaintenanceSection)
                    <div class="panel-title">Petugas Perbaikan</div>
                    <p class="panel-text">
                        @if($ppm->technicians->isNotEmpty())
                            {{ $ppm->technicians->map(fn ($t) => $t->technician_name.($t->role_note ? ' ('.$t->role_note.')' : ''))->implode(', ') }}
                        @else
                            -
                        @endif
                    </p>

                    <div class="panel-title" style="margin-top: 3px;">Spare Part Digunakan</div>
                    @if($ppm->parts->isNotEmpty())
                        <table class="parts-mini">
                            <thead>
                                <tr>
                                    <th>Spare Part</th>
                                    <th style="width: 54px;">Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ppm->parts->take(4) as $part)
                                    <tr>
                                        <td>{{ $part->part_name }}@if($part->specification) ({{ $part->specification }})@endif</td>
                                        <td>{{ rtrim(rtrim(number_format((float) $part->quantity, 2, '.', ''), '0'), '.') }} {{ $part->unit }}</td>
                                    </tr>
                                @endforeach
                                @if($ppm->parts->count() > 4)
                                    <tr>
                                        <td colspan="2">+{{ $ppm->parts->count() - 4 }} item lainnya (scan QR untuk daftar lengkap)</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    @else
                        <p class="panel-text">Tidak ada penggantian spare part.</p>
                    @endif
                @endif

                <div class="panel-title" style="margin-top: 3px;">Pertimbangan Kerusakan</div>
                <div class="consider-row">
                    <span>1. Masuk Checklist: <strong>{{ $ppm->add_to_checklist === null ? '-' : ($ppm->add_to_checklist ? 'Ya' : 'Tidak') }}</strong></span>
                    <span>2. Sediakan Sparepart: <strong>{{ $ppm->provide_sparepart === null ? '-' : ($ppm->provide_sparepart ? 'Ya' : 'Tidak') }}</strong></span>
                </div>
                @if($ppm->add_to_checklist_note || $ppm->provide_sparepart_note)
                    <p class="panel-text" style="font-size: 9px; color: #334155;">
                        @if($ppm->add_to_checklist_note)• {{ $ppm->add_to_checklist_note }}@endif
                        @if($ppm->add_to_checklist_note && $ppm->provide_sparepart_note)<br>@endif
                        @if($ppm->provide_sparepart_note)• {{ $ppm->provide_sparepart_note }}@endif
                    </p>
                @endif
            </div>
        </div>

        {{-- Ringkasan Status Persetujuan & TTD --}}
        <div class="sig-strip">
            <div class="sig-mini">
                <div class="role">1. Pemohon</div>
                <div class="status {{ $ppm->requested_signature_path ? 'ok' : 'wait' }}">{{ $ppm->requested_signature_path ? 'TTD Sah' : 'Menunggu' }}</div>
                <div class="name">{{ $ppm->requested_by_name ?: '-' }}</div>
                <div class="time">{{ $ppm->requested_at?->format('d/m/y H:i') ?: '-' }}</div>
            </div>
            <div class="sig-mini">
                <div class="role">2. Ka. Fungsi</div>
                @if($ppm->known_signature_path)
                    <div class="status ok">TTD Sah</div>
                @elseif($ppm->status === \App\Models\RepairRequest::STATUS_REJECTED)
                    <div class="status reject">Ditolak</div>
                @else
                    <div class="status wait">Menunggu</div>
                @endif
                <div class="name">{{ $ppm->known_by_name ?: '-' }}</div>
                <div class="time">{{ $ppm->known_at?->format('d/m/y H:i') ?: '-' }}</div>
            </div>
            @if($canViewMaintenanceSection)
                <div class="sig-mini">
                    <div class="role">3. Diterima MTC</div>
                    <div class="status {{ $ppm->received_signature_path ? 'ok' : 'wait' }}">{{ $ppm->received_signature_path ? 'TTD Sah' : 'Menunggu' }}</div>
                    <div class="name">{{ $ppm->received_by_name ?: '-' }}</div>
                    <div class="time">{{ $ppm->received_signed_at?->format('d/m/y H:i') ?: '-' }}</div>
                </div>
            @endif
            <div class="sig-mini">
                <div class="role">4. Lapor MTC</div>
                <div class="status {{ $ppm->reported_signature_path ? 'ok' : 'wait' }}">{{ $ppm->reported_signature_path ? 'TTD Sah' : 'Menunggu' }}</div>
                <div class="name">{{ $ppm->reported_by_name ?: '-' }}</div>
                <div class="time">{{ $ppm->reported_at?->format('d/m/y H:i') ?: '-' }}</div>
            </div>
            <div class="sig-mini">
                <div class="role">5. Ka. MTC</div>
                <div class="status {{ $ppm->approved_signature_path ? 'ok' : 'wait' }}">{{ $ppm->approved_signature_path ? 'TTD Sah' : 'Menunggu' }}</div>
                <div class="name">{{ $ppm->approved_by_name ?: '-' }}</div>
                <div class="time">{{ $ppm->approved_at?->format('d/m/y H:i') ?: '-' }}</div>
            </div>
            <div class="sig-mini">
                <div class="role">6. Serah Terima</div>
                <div class="status {{ $ppm->handover_signature_path ? 'ok' : 'wait' }}">{{ $ppm->handover_signature_path ? 'TTD Sah' : 'Menunggu' }}</div>
                <div class="name">{{ $ppm->handover_by_name ?: '-' }}</div>
                <div class="time">{{ $ppm->handover_signed_at?->format('d/m/y H:i') ?: '-' }}</div>
            </div>
        </div>

        {{-- Footer URL Preview A4 --}}
        <div class="slip-foot">
            <span>Tanda tangan digital &amp; detail penuh tersedia melalui Scan QR ke Format Lengkap (A4).</span>
            <code>{{ $fullPrintUrl }}</code>
        </div>
    </div>

    <div class="cut-guide">Garis potong arsip fisik 1/2 A4 (A5 Landscape · 210mm x 148mm)</div>
</div>
</body>
</html>
