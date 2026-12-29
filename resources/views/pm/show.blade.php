@extends('layout')
@section('title', 'Laporan PM ' . $pmReport->report_code)
@section('content')
@php
    $user = auth()->user();
    $mSnap = $pmReport->machine_snapshot ?? [];
    $answers = $pmReport->answers ?? [];
    $photos = $pmReport->photos ?? [];
    $canExamine = $user->can('pm.examine') && $pmReport->status === \App\Models\PmReport::STATUS_WAITING_EXAMINATION;
    $canApprove = $user->can('pm.approve') && $pmReport->status === \App\Models\PmReport::STATUS_WAITING_APPROVAL;
    $canExport = $user->can('pm.export');
    $canPreview = $user->can('pm.preview') || $user->can('pm.view');
    $statusBadge = match ($pmReport->status) {
        \App\Models\PmReport::STATUS_APPROVED => 'verified',
        \App\Models\PmReport::STATUS_REJECTED_EXAMINATION, \App\Models\PmReport::STATUS_REJECTED_APPROVAL => 'rejected',
        \App\Models\PmReport::STATUS_WAITING_EXAMINATION, \App\Models\PmReport::STATUS_WAITING_APPROVAL => 'pending',
        default => 'draft',
    };
@endphp

<div class="heading">
    <div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <h1 style="margin: 0;">{{ $pmReport->report_code }}</h1>
            <span class="badge {{ $statusBadge }}">{{ $pmReport->statusLabel() }}</span>
            <span class="badge normal">{{ $pmReport->periodLabel() }}</span>
        </div>
        <p class="muted" style="margin-top: 4px;">
            {{ $mSnap['name'] ?? $pmReport->machine?->name }} ({{ $mSnap['code'] ?? $pmReport->machine?->code }})
            · {{ $pmReport->form_snapshot['name'] ?? $pmReport->pmForm?->name }}
        </p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.index') }}">Kembali</a>
        @if($canPreview && $matchedTemplate)
            <a class="button secondary" href="{{ route('pm.preview', $pmReport) }}" target="_blank" rel="noopener">
                {{ $pdfEngineReady || $pmReport->hasFinalPdf() ? 'Preview PDF' : 'Preview Excel (.xlsx)' }}
            </a>
        @endif
        @if($canExport && $pmReport->hasFinalPdf())
            <a class="button" href="{{ route('pm.download', [$pmReport, 'pdf']) }}">Unduh PDF Final</a>
        @endif
        @if($canExport && $pmReport->hasFinalXlsx())
            <a class="button secondary" href="{{ route('pm.download', [$pmReport, 'xlsx']) }}">Unduh Excel Final</a>
        @endif
    </div>
</div>

{{-- Identitas & Status Dokumen --}}
<section class="card" style="margin-bottom: 18px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px;">
        <div><small class="muted">Mesin</small><div><strong>{{ $mSnap['name'] ?? '-' }}</strong></div></div>
        <div><small class="muted">No. Mesin</small><div><strong>{{ $mSnap['code'] ?? '-' }}</strong></div></div>
        <div><small class="muted">Merek / Model</small><div>{{ ($mSnap['brand'] ?? '-') . (!empty($mSnap['model']) ? ' / ' . $mSnap['model'] : '') }}</div></div>
        <div><small class="muted">Lokasi</small><div>{{ $pmReport->location_snapshot ?: ($mSnap['location'] ?? '-') }}</div></div>
        <div>
            <small class="muted">Tanggal Pelaksanaan</small>
            <div><strong>{{ ($pmReport->submitted_at ?? $pmReport->created_at)?->format('d/m/Y') ?? $pmReport->inspection_date?->format('d/m/Y') }}</strong></div>
        </div>
        <div>
            <small class="muted">Waktu Pelaksanaan (WIB)</small>
            <div>
                Mulai <strong>{{ $pmReport->created_at?->format('H:i') ?? '-' }}</strong>
                · Selesai <strong>{{ $pmReport->submitted_at?->format('H:i') ?? 'Belum dikirim' }}</strong>
            </div>
        </div>
        <div><small class="muted">Teknisi Pengisi</small><div>{{ $pmReport->created_by_name }}</div></div>
        <div>
            <small class="muted">Template Cetak Excel</small>
            <div>
                @if($matchedTemplate)
                    <strong>{{ $matchedTemplate->name }}</strong> (v{{ $matchedTemplate->version }})
                @else
                    <span class="badge rejected">Belum ada template aktif</span>
                @endif
            </div>
        </div>
        <div>
            <small class="muted">Status Dokumen &amp; Print</small>
            <div>
                <span class="badge {{ $pmReport->hasPrintableDocument() ? 'verified' : 'draft' }}">{{ $pmReport->outputStatusLabel() }}</span>
                @if($pmReport->isFinal())
                    <small class="muted">· {{ $pmReport->isPrinted() ? "Sudah Print ({$pmReport->print_count}x)" : 'Belum Print' }}</small>
                @endif
            </div>
        </div>
    </div>

    @if($pmReport->output_error)
        <div style="margin-top: 12px; padding: 10px 12px; background: var(--warn-soft); border: 1px solid var(--warn-border); border-radius: 8px; color: var(--warn); font-size: 13px;">
            <strong>Catatan Generate Dokumen:</strong> {{ $pmReport->output_error }}
            @if($pmReport->isFinal() && ($user->can('pm.approve') || $user->can('pm.export') || $user->can('pm.templates.manage')))
                <form method="post" action="{{ route('pm.regenerate', $pmReport) }}" style="margin-top: 8px;">
                    @csrf
                    <button type="submit" class="button small-btn">Generate Ulang Dokumen Final</button>
                </form>
            @endif
        </div>
    @elseif($pmReport->isFinal() && !$pmReport->hasFinalPdf() && $pdfEngineReady && ($user->can('pm.approve') || $user->can('pm.export')))
        <form method="post" action="{{ route('pm.regenerate', $pmReport) }}" style="margin-top: 12px;">
            @csrf
            <button type="submit" class="button secondary small-btn">Konversi Ulang ke PDF Final</button>
        </form>
    @endif

    @if($pmReport->isRejected())
        <div style="margin-top: 12px; padding: 10px 12px; background: var(--ng-soft); border: 1px solid var(--ng-border); border-radius: 8px; color: var(--ng); font-size: 13px;">
            <strong>Laporan Ditolak (Proses Berhenti):</strong>
            {{ $pmReport->status === \App\Models\PmReport::STATUS_REJECTED_EXAMINATION ? ($pmReport->examination_note ?: '-') : ($pmReport->approval_note ?: '-') }}.
            Untuk mengulang pemeriksaan, silakan pindai ulang QR mesin dan buat laporan PM baru.
        </div>
    @endif
</section>

{{-- Form / Hasil Checklist --}}
<section class="card" style="margin-bottom: 18px;">
    <h2>Item Pemeriksaan Preventive Maintenance</h2>
    @if($canEditDraft)
        <form method="post" action="{{ route('pm.save', $pmReport) }}" enctype="multipart/form-data" class="stack">
            @csrf
            @foreach($groupedFields as $sectionName => $sectionFields)
                <h3 style="margin: 14px 0 6px; padding-bottom: 6px; border-bottom: 1px solid var(--line);">{{ $sectionName }}</h3>
                @foreach($sectionFields as $field)
                    @php
                        $fKey = $field['key'];
                        $fType = $field['type'] ?? 'condition';
                        $savedVal = old("answers.{$fKey}.value", $answers[$fKey]['value'] ?? '');
                        $savedNote = old("answers.{$fKey}.note", $answers[$fKey]['note'] ?? '');
                        $hasExistingPhoto = !empty($photos[$fKey]);
                    @endphp
                    <div style="padding: 12px; border: 1px solid var(--line); border-radius: 10px; background: #fff;">
                        <div style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                            <strong>
                                {{ $field['label'] }}
                                @if(!empty($field['required']))
                                    <span style="color: var(--ng);">*</span>
                                @endif
                            </strong>
                            <small class="muted">Tag Excel: <code>[{{ $field['excel_tag'] ?? $field['label'] }}]</code></small>
                        </div>

                        @if($fType === 'condition')
                            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 8px;">
                                @foreach(($field['options'] ?? ['OK', 'NG', 'NA']) as $opt)
                                    <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600;">
                                        <input type="radio" name="answers[{{ $fKey }}][value]" value="{{ $opt }}" @checked(strtoupper((string) $savedVal) === strtoupper($opt))>
                                        <span>{{ $opt }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @elseif($fType === 'choice')
                            <select name="answers[{{ $fKey }}][value]">
                                <option value="">-- Pilih jawaban --</option>
                                @foreach(($field['options'] ?? []) as $opt)
                                    <option value="{{ $opt }}" @selected((string) $savedVal === (string) $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        @elseif($fType === 'number')
                            <div style="display: flex; align-items: center; gap: 8px; max-width: 280px;">
                                <input type="number" step="any" name="answers[{{ $fKey }}][value]" value="{{ $savedVal }}" placeholder="Masukkan angka">
                                @if(!empty($field['unit']))
                                    <span class="muted">{{ $field['unit'] }}</span>
                                @endif
                            </div>
                        @elseif($fType === 'date')
                            <input type="date" name="answers[{{ $fKey }}][value]" value="{{ $savedVal }}" style="max-width: 240px;">
                        @elseif($fType === 'textarea')
                            <textarea name="answers[{{ $fKey }}][value]" rows="2" placeholder="Isi catatan / hasil pemeriksaan">{{ $savedVal }}</textarea>
                        @else
                            <input type="text" name="answers[{{ $fKey }}][value]" value="{{ $savedVal }}" placeholder="Isi hasil pemeriksaan">
                        @endif

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin-top: 8px;">
                            <div>
                                <label style="font-size: 12px;" class="muted">Catatan / Tindakan Perbaikan {{ $fType === 'condition' ? '(wajib jika NG)' : '(opsional)' }}</label>
                                <input type="text" name="answers[{{ $fKey }}][note]" value="{{ $savedNote }}" placeholder="Isi tindakan perbaikan atau catatan bila ada (opsional)">
                            </div>
                            <div>
                                <label style="font-size: 12px;" class="muted">
                                    Foto Bukti ({{ \App\Services\PmFormSchema::PHOTO_RULES[$field['photo_rule'] ?? 'optional'] ?? 'Opsional' }})
                                </label>
                                <input type="file" name="photos[{{ $fKey }}]" accept="image/jpeg,image/png,image/webp">
                                @if($hasExistingPhoto)
                                    <div style="margin-top: 4px;">
                                        <a href="{{ route('pm.photo', [$pmReport, $fKey]) }}" target="_blank" rel="noopener" style="font-size: 12px;">Lihat foto tersimpan ↗</a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            @endforeach

            <div>
                <label for="pm-notes">Catatan Umum Laporan (Opsional)</label>
                <textarea id="pm-notes" name="notes" rows="3" placeholder="Ringkasan temuan, sparepart yang diganti, atau rekomendasi lanjutan...">{{ old('notes', $pmReport->notes) }}</textarea>
            </div>

            <div class="actions">
                <button type="submit" name="action" value="draft" class="button secondary">Simpan Draft</button>
                @can('pm.submit')
                    <button type="submit" name="action" value="submit" class="button" onclick="return confirm('Kirim laporan PM ini ke tahap Pemeriksaan? Setelah dikirim, jawaban tidak dapat diubah lagi.')">Kirim ke Pemeriksaan (Tahap 1)</button>
                @endcan
            </div>
        </form>
    @else
        @foreach($groupedFields as $sectionName => $sectionFields)
            <h3 style="margin: 14px 0 8px;">{{ $sectionName }}</h3>
            <div class="table-wrap" style="margin-bottom: 12px;">
                <table class="responsive-table">
                    <thead>
                        <tr>
                            <th>Item Pemeriksaan</th>
                            <th style="width: 180px;">Hasil</th>
                            <th>Catatan</th>
                            <th style="width: 110px;">Foto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sectionFields as $field)
                            @php
                                $fKey = $field['key'];
                                $val = $answers[$fKey]['value'] ?? '-';
                                $note = $answers[$fKey]['note'] ?? '';
                                $unit = $field['unit'] ?? '';
                                $valBadge = strtoupper((string) $val) === 'OK' ? 'verified' : (strtoupper((string) $val) === 'NG' ? 'rejected' : 'normal');
                            @endphp
                            <tr>
                                <td data-label="Item">{{ $field['label'] }}</td>
                                <td data-label="Hasil">
                                    @if(($field['type'] ?? '') === 'condition')
                                        <span class="badge {{ $valBadge }}">{{ $val ?: '-' }}</span>
                                    @else
                                        <strong>{{ $val !== '' ? $val : '-' }}</strong>{{ $unit && $val !== '' ? ' ' . $unit : '' }}
                                    @endif
                                </td>
                                <td data-label="Catatan">{{ $note !== '' ? $note : '-' }}</td>
                                <td data-label="Foto">
                                    @if(!empty($photos[$fKey]))
                                        <a class="button secondary small-btn" href="{{ route('pm.photo', [$pmReport, $fKey]) }}" target="_blank" rel="noopener">Lihat</a>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach

        @if($pmReport->notes)
            <div style="padding: 10px 12px; background: var(--surface-subtle); border-radius: 8px;">
                <strong>Catatan Umum:</strong> {{ $pmReport->notes }}
            </div>
        @endif
    @endif
</section>

{{-- Panel Status & Aksi Approval 2 Tahap --}}
<section class="card" style="margin-bottom: 18px;">
    <h2>Approval 2 Tahap &amp; Tanda Tangan</h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px;">
        <div style="padding: 12px; border: 1px solid var(--line); border-radius: 10px;">
            <strong>Tahap 1 — Pemeriksaan</strong>
            <div class="muted" style="font-size: 13px; margin-top: 4px;">
                Oleh: <strong>{{ $pmReport->examined_by_name ?: 'Belum diperiksa' }}</strong><br>
                Waktu: {{ $pmReport->examined_at?->format('d/m/Y H:i') ?: '-' }}<br>
                Catatan: {{ $pmReport->examination_note ?: '-' }}
            </div>
            @if($pmReport->examination_signature_path)
                <div style="margin-top: 8px; padding: 6px; border: 1px dashed var(--line); border-radius: 6px; background: #fff; display: inline-block;">
                    <img src="{{ route('pm.signature', [$pmReport, 'examination']) }}" alt="TTD Pemeriksa" style="max-height: 70px; display: block;">
                </div>
            @endif
        </div>

        <div style="padding: 12px; border: 1px solid var(--line); border-radius: 10px;">
            <strong>Tahap 2 — Persetujuan Final</strong>
            <div class="muted" style="font-size: 13px; margin-top: 4px;">
                Oleh: <strong>{{ $pmReport->approved_by_name ?: 'Belum disetujui' }}</strong><br>
                Waktu: {{ $pmReport->approved_at?->format('d/m/Y H:i') ?: '-' }}<br>
                Catatan: {{ $pmReport->approval_note ?: '-' }}
            </div>
            @if($pmReport->approval_signature_path)
                <div style="margin-top: 8px; padding: 6px; border: 1px dashed var(--line); border-radius: 6px; background: #fff; display: inline-block;">
                    <img src="{{ route('pm.signature', [$pmReport, 'approval']) }}" alt="TTD Penyetuju" style="max-height: 70px; display: block;">
                </div>
            @endif
        </div>
    </div>

    @if($canExamine)
        <form method="post" action="{{ route('pm.examine', $pmReport) }}" class="stack" style="padding: 14px; border: 1px solid var(--accent-border); background: var(--accent-soft); border-radius: 10px;">
            @csrf
            <h3 style="margin: 0;">Keputusan Pemeriksaan (Tahap 1)</h3>
            <div>
                <label for="pm-exam-note">Catatan / Alasan Penolakan (wajib jika Ditolak)</label>
                <textarea id="pm-exam-note" name="note" rows="2" placeholder="Isi catatan pemeriksaan atau alasan penolakan...">{{ old('note') }}</textarea>
            </div>
            <div data-pm-signature-pad class="signature-pad-box">
                <label>Tanda Tangan Pemeriksa (Wajib saat Meloloskan)</label>
                <div style="border: 1.5px dashed var(--border-control); border-radius: 8px; background: #fff; max-width: 420px; overflow: hidden;">
                    <canvas class="signature-canvas" width="420" height="150" style="width: 100%; height: 150px; touch-action: none; display: block; cursor: crosshair;"></canvas>
                </div>
                <input type="hidden" name="signature" value="{{ old('signature') }}" data-signature-input data-signature-required="1">
                <div style="display: flex; align-items: center; gap: 10px; margin-top: 6px;">
                    <button type="button" class="button secondary small-btn" data-signature-clear>Hapus TTD</button>
                    <small class="muted" data-signature-status>Goreskan tanda tangan di kotak putih di atas.</small>
                </div>
            </div>
            <div class="actions">
                <button type="submit" name="decision" value="pass" class="button">Lolos Pemeriksaan → Lanjut Persetujuan</button>
                <button type="submit" name="decision" value="reject" class="button btn-deactivate" onclick="return confirm('Tolak laporan ini? Proses akan berhenti permanen.')">Tolak pada Pemeriksaan</button>
            </div>
        </form>
    @endif

    @if($canApprove)
        <form method="post" action="{{ route('pm.approve', $pmReport) }}" class="stack" style="padding: 14px; border: 1px solid var(--ok-border); background: var(--ok-soft); border-radius: 10px;">
            @csrf
            <h3 style="margin: 0;">Keputusan Persetujuan Final (Tahap 2)</h3>
            <div>
                <label for="pm-app-note">Catatan / Alasan Penolakan (wajib jika Ditolak)</label>
                <textarea id="pm-app-note" name="note" rows="2" placeholder="Isi catatan persetujuan atau alasan penolakan...">{{ old('note') }}</textarea>
            </div>
            <div data-pm-signature-pad class="signature-pad-box">
                <label>Tanda Tangan Penyetuju (Wajib saat Menyetujui)</label>
                <div style="border: 1.5px dashed var(--border-control); border-radius: 8px; background: #fff; max-width: 420px; overflow: hidden;">
                    <canvas class="signature-canvas" width="420" height="150" style="width: 100%; height: 150px; touch-action: none; display: block; cursor: crosshair;"></canvas>
                </div>
                <input type="hidden" name="signature" value="{{ old('signature') }}" data-signature-input data-signature-required="1">
                <div style="display: flex; align-items: center; gap: 10px; margin-top: 6px;">
                    <button type="button" class="button secondary small-btn" data-signature-clear>Hapus TTD</button>
                    <small class="muted" data-signature-status>Goreskan tanda tangan di kotak putih di atas.</small>
                </div>
            </div>
            <div class="actions">
                <button type="submit" name="decision" value="approve" class="button">Setujui &amp; Kunci Dokumen Final</button>
                <button type="submit" name="decision" value="reject" class="button btn-deactivate" onclick="return confirm('Tolak laporan ini pada Persetujuan? Proses akan berhenti permanen.')">Tolak pada Persetujuan</button>
            </div>
        </form>
    @endif
</section>

{{-- Jejak Audit --}}
<section class="card">
    <h2>Riwayat Aktivitas Laporan</h2>
    <div class="table-wrap">
        <table class="responsive-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pelaku</th>
                    <th>Aksi</th>
                    <th>Detail</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td data-label="Waktu">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                        <td data-label="Pelaku">{{ $log->user?->name ?? 'Sistem' }}</td>
                        <td data-label="Aksi"><code>{{ $log->action }}</code></td>
                        <td data-label="Detail" class="muted" style="font-size: 12px;">{{ json_encode($log->details ?? [], JSON_UNESCAPED_UNICODE) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Belum ada catatan aktivitas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('pm.js') }}?v={{ filemtime(public_path('pm.js')) }}" defer></script>
@endpush
