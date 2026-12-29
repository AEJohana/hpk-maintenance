@extends('layout')
@section('title','Hasil pemeriksaan')
@section('content')
@php
    $u = auth()->user();
    $machine = $inspection->machine;
    $userLocations = $userLocations ?? $u->locations()->where('mstrs_locations.active', true)->get(['mstrs_locations.id', 'mstrs_locations.name', 'mstrs_locations.area']);
    $needsTransfer = $u->hasAssignedLocations() && ! $u->hasLocation((int) $machine->location_id);
    $ownsDraft = $u->is_admin
        || (int) $inspection->user_id === (int) $u->id
        || ($inspection->location_id && $u->hasLocation((int) $inspection->location_id));
    $editable = $u->can('inspections.scan') && $ownsDraft && in_array($inspection->status, ['draft', 'revision']);
    $structuredItems = \App\Services\ChecklistSchema::structured($inspection->snapshot['items'] ?? []);
    $totalCheckable = \App\Services\ChecklistSchema::countCheckable($inspection->snapshot['items'] ?? []);
    $filledCount = 0;
    $ngInitialCount = 0;
    for ($k = 0; $k < $totalCheckable; $k++) {
        $v = old("answers.$k.value", $inspection->answers[$k]['value'] ?? '');
        if ($v !== '' && $v !== null) {
            $filledCount++;
            if ($v === 'NG') {
                $ngInitialCount++;
            }
        }
    }
    $emptyInitialCount = max(0, $totalCheckable - $filledCount);
    $hasNa = \App\Services\ChecklistSchema::hasAllowNa($inspection->snapshot['items'] ?? []);
@endphp

<div class="heading heading-compact">
    <div>
        <small class="muted">{{ $inspection->inspection_date->format('d/m/Y') }} · {{ $inspection->snapshot['name'] ?? 'Checklist Harian' }}</small>
        <h1>{{ $machine->code }} · {{ $machine->name }}</h1>
        <p class="muted">
            Pengisi: <strong>{{ $inspection->submitter?->name ?? $inspection->creator?->name }}</strong>
            · Lokasi Mesin: <strong>{{ $inspection->ownerLocation?->name ?? $machine->location?->name ?? '-' }}</strong>
            @if($inspection->location && (int) $inspection->location_id !== (int) $inspection->owner_location_id)
                · Lokasi Pengisi: {{ $inspection->location->name }}
            @endif
        </p>
    </div>
    @include('status', ['status' => $inspection->status])
</div>

@if($u->can('inspections.scan') && $needsTransfer && !$pendingTransfer)
    <div class="alert error">
        @include('partials.icon', ['name' => 'alert'])
        <div>
            Mesin ini tercatat di lokasi <strong>{{ $machine->location?->area }} / {{ $machine->location?->name ?? 'Belum diatur' }}</strong>.
            Area penugasan Anda: <strong>{{ $u->assignedLocationSummary(4) ?: 'Belum diatur' }}</strong>.
            Anda tetap dapat mengisi checklist. Saat hasil dikirim, permintaan perpindahan ke area/lokasi Anda akan dibuat untuk diverifikasi.
        </div>
    </div>
@endif

@if($pendingTransfer)
    <div class="alert" role="status">
        @include('partials.icon', ['name' => 'transfers'])
        <div>
            <strong>Dalam proses verifikasi perpindahan.</strong>
            Permintaan perpindahan dari <strong>{{ $pendingTransfer->fromLocation?->name ?? '-' }}</strong> ke <strong>{{ $pendingTransfer->toLocation?->name ?? '-' }}</strong> sedang menunggu verifikasi Maintenance.
            Penempatan lokasi mesin baru berubah setelah disetujui.
        </div>
    </div>
@endif

<div class="card check-sheet-card">
    <div class="check-sheet-top">
        <div>
            <h2 style="margin: 0 0 2px;">{{ $inspection->snapshot['name'] ?? 'Checklist Harian' }}</h2>
            <small class="muted">{{ $inspection->snapshot['document_code'] ?? \App\Services\ChecklistSchema::DEFAULT_DOCUMENT_CODE }}</small>
        </div>
        <div class="check-legend-inline">
            <span class="badge verified">V = OK</span>
            <span class="badge rejected">X = NG</span>
            @if($hasNa)
                <span class="badge draft">NA = Tidak Ada</span>
            @endif
        </div>
    </div>

    @if($editable && $totalCheckable > 0)
        <div class="check-sticky-bar" role="region" aria-label="Progres dan filter pemeriksaan">
            <div class="check-sticky-progress" role="status" aria-live="polite">
                <span>Terisi <strong id="js-filled-count">{{ $filledCount }}</strong> / <strong>{{ $totalCheckable }}</strong> poin</span>
            </div>
            <div class="check-filter-tabs" role="group" aria-label="Filter daftar pemeriksaan">
                <button type="button" class="check-filter-btn" data-filter="all" aria-pressed="true">
                    Semua (<span id="js-count-all">{{ $totalCheckable }}</span>)
                </button>
                <button type="button" class="check-filter-btn" data-filter="empty" aria-pressed="false">
                    Belum diisi (<span id="js-count-empty">{{ $emptyInitialCount }}</span>)
                </button>
                <button type="button" class="check-filter-btn" data-filter="ng" aria-pressed="false">
                    NG (<span id="js-count-ng">{{ $ngInitialCount }}</span>)
                </button>
            </div>
        </div>
    @endif

    <form id="inspection-form" method="post" action="{{ route('inspections.save', $inspection) }}" enctype="multipart/form-data">
        @csrf

        <div class="check-ledger">
            @foreach($structuredItems as $entry)
                @if(!empty($entry['is_group']))
                    <div class="check-group-section" data-check-group>
                        <div class="check-group-header">
                            <strong>{{ $entry['number'] }}. {{ $entry['title'] }}</strong>
                        </div>
                        @foreach($entry['children'] as $child)
                            @php
                                $i = $child['index'];
                                $val = old("answers.$i.value", $inspection->answers[$i]['value'] ?? '');
                                $note = old("answers.$i.note", $inspection->answers[$i]['note'] ?? '');
                                $photoRule = $child['photo_rule'] ?? 'optional';
                                $hasPhoto = isset($inspection->photos[$i]);
                                $hasDetailContent = trim((string) $note) !== '' || $hasPhoto;
                                $isOpen = $val === 'NG' || $hasDetailContent || $photoRule === 'required' || $errors->has("answers.$i.note") || $errors->has("photos.$i");
                            @endphp
                            <div class="check-row check-sub-row {{ $val === 'NG' ? 'is-ng' : '' }}" data-check-row="{{ $i }}" data-photo-rule="{{ $photoRule }}" data-has-saved-photo="{{ $hasPhoto ? '1' : '0' }}">
                                <div class="check-row-main">
                                    <div class="check-row-info">
                                        <div class="check-row-title">
                                            <span class="check-row-num">{{ $entry['number'] }}.{{ $loop->iteration }}</span>
                                            <span>{{ $child['title'] }}</span>
                                            @if(($child['type'] ?? 'condition') === 'number' && !empty($child['unit']))
                                                <small class="muted">({{ $child['unit'] }})</small>
                                            @endif
                                        </div>
                                        @if(!empty($child['standard']))
                                            <div class="check-row-std">{{ $child['standard'] }}</div>
                                        @endif
                                        @if($photoRule === 'required')
                                            <span class="badge pending" style="margin-top: 4px;">Wajib Foto</span>
                                        @endif
                                    </div>

                                    @if($editable)
                                        <div class="check-row-controls">
                                            @if(($child['type'] ?? 'condition') === 'condition')
                                                <div class="choice-pills choice-pills-compact" role="radiogroup" aria-label="{{ $child['title'] }}">
                                                    <label class="choice-pill choice-ok">
                                                        <input type="radio" class="js-answer-input" name="answers[{{ $i }}][value]" value="OK" @checked($val === 'OK')>
                                                        <span>V · OK</span>
                                                    </label>
                                                    <label class="choice-pill choice-ng">
                                                        <input type="radio" class="js-answer-input" name="answers[{{ $i }}][value]" value="NG" @checked($val === 'NG')>
                                                        <span>X · NG</span>
                                                    </label>
                                                    @if(!empty($child['allow_na']))
                                                        <label class="choice-pill choice-na">
                                                            <input type="radio" class="js-answer-input" name="answers[{{ $i }}][value]" value="NA" @checked($val === 'NA')>
                                                            <span>NA</span>
                                                        </label>
                                                    @endif
                                                </div>
                                            @else
                                                <div class="check-num-wrap">
                                                    <label class="sr-only" for="val-{{ $i }}">{{ $child['title'] }}</label>
                                                    <input id="val-{{ $i }}" type="number" class="js-answer-input" inputmode="decimal" step="any" name="answers[{{ $i }}][value]" value="{{ $val }}" placeholder="{{ !empty($child['unit']) ? $child['unit'] : 'Nilai' }}">
                                                </div>
                                            @endif
                                            <button type="button" class="secondary check-detail-toggle {{ $hasDetailContent ? 'has-content' : '' }}" data-toggle-detail="{{ $i }}" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="detail-{{ $i }}">
                                                {{ $isOpen ? 'Tutup' : ($hasDetailContent ? 'Catatan' : '+ Catatan') }}
                                            </button>
                                        </div>
                                    @else
                                        <div class="check-row-readonly">
                                            @if($val === 'OK')
                                                <span class="badge verified">V · OK</span>
                                            @elseif($val === 'NG')
                                                <span class="badge rejected">X · NG</span>
                                            @elseif($val === 'NA')
                                                <span class="badge draft">NA</span>
                                            @else
                                                <strong>{{ $val !== '' ? $val : 'Belum diisi' }}</strong> {{ $child['unit'] ?? '' }}
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                @if($editable)
                                    <div id="detail-{{ $i }}" class="check-detail-drawer" @if(!$isOpen) hidden @endif>
                                        <div class="check-detail-grid">
                                            <div>
                                                <label for="note-{{ $i }}">Catatan <span class="muted">(wajib jika X · NG)</span></label>
                                                <textarea id="note-{{ $i }}" class="js-note-input" name="answers[{{ $i }}][note]" rows="2" placeholder="Tuliskan detail temuan atau kondisi khusus">{{ $note }}</textarea>
                                            </div>
                                            <div>
                                                <label for="photo-{{ $i }}">
                                                    Foto pendukung (maks. 5 MB)
                                                    @if($photoRule === 'required')
                                                        <span class="badge rejected">Wajib Foto</span>
                                                    @elseif($photoRule === 'required_on_ng')
                                                        <span class="badge pending">Wajib jika NG</span>
                                                    @endif
                                                </label>
                                                <input id="photo-{{ $i }}" class="js-photo-input" type="file" accept="image/jpeg,image/png,image/webp" name="photos[{{ $i }}]">
                                                @if($hasPhoto)
                                                    <div style="margin-top: 8px;">
                                                        <a target="_blank" rel="noopener" href="{{ route('inspections.photo', [$inspection, $i]) }}">
                                                            <img class="photo" width="140" height="110" alt="Foto {{ $child['title'] }}" src="{{ route('inspections.photo', [$inspection, $i]) }}">
                                                        </a>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @elseif($hasDetailContent)
                                    <div class="check-readonly-extra">
                                        @if(trim((string) $note) !== '')
                                            <p class="check-readonly-note">{{ $note }}</p>
                                        @endif
                                        @if($hasPhoto)
                                            <p style="margin: 6px 0 0;"><a target="_blank" rel="noopener" href="{{ route('inspections.photo', [$inspection, $i]) }}"><img class="photo" width="140" height="110" alt="Foto {{ $child['title'] }}" src="{{ route('inspections.photo', [$inspection, $i]) }}"></a></p>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    @php
                        $i = $entry['index'];
                        $val = old("answers.$i.value", $inspection->answers[$i]['value'] ?? '');
                        $note = old("answers.$i.note", $inspection->answers[$i]['note'] ?? '');
                        $photoRule = $entry['photo_rule'] ?? 'optional';
                        $hasPhoto = isset($inspection->photos[$i]);
                        $hasDetailContent = trim((string) $note) !== '' || $hasPhoto;
                        $isOpen = $val === 'NG' || $hasDetailContent || $photoRule === 'required' || $errors->has("answers.$i.note") || $errors->has("photos.$i");
                    @endphp
                    <div class="check-row {{ $val === 'NG' ? 'is-ng' : '' }}" data-check-row="{{ $i }}" data-photo-rule="{{ $photoRule }}" data-has-saved-photo="{{ $hasPhoto ? '1' : '0' }}">
                        <div class="check-row-main">
                            <div class="check-row-info">
                                <div class="check-row-title">
                                    <span class="check-row-num">{{ $entry['number'] }}.</span>
                                    <strong>{{ $entry['title'] }}</strong>
                                    @if(($entry['type'] ?? 'condition') === 'number' && !empty($entry['unit']))
                                        <small class="muted">({{ $entry['unit'] }})</small>
                                    @endif
                                </div>
                                @if(!empty($entry['standard']))
                                    <div class="check-row-std">{{ $entry['standard'] }}</div>
                                @endif
                                @if($photoRule === 'required')
                                    <span class="badge pending" style="margin-top: 4px;">Wajib Foto</span>
                                @endif
                            </div>

                            @if($editable)
                                <div class="check-row-controls">
                                    @if(($entry['type'] ?? 'condition') === 'condition')
                                        <div class="choice-pills choice-pills-compact" role="radiogroup" aria-label="{{ $entry['title'] }}">
                                            <label class="choice-pill choice-ok">
                                                <input type="radio" class="js-answer-input" name="answers[{{ $i }}][value]" value="OK" @checked($val === 'OK')>
                                                <span>V · OK</span>
                                            </label>
                                            <label class="choice-pill choice-ng">
                                                <input type="radio" class="js-answer-input" name="answers[{{ $i }}][value]" value="NG" @checked($val === 'NG')>
                                                <span>X · NG</span>
                                            </label>
                                            @if(!empty($entry['allow_na']))
                                                <label class="choice-pill choice-na">
                                                    <input type="radio" class="js-answer-input" name="answers[{{ $i }}][value]" value="NA" @checked($val === 'NA')>
                                                    <span>NA</span>
                                                </label>
                                            @endif
                                        </div>
                                    @else
                                        <div class="check-num-wrap">
                                            <label class="sr-only" for="val-{{ $i }}">{{ $entry['title'] }}</label>
                                            <input id="val-{{ $i }}" type="number" class="js-answer-input" inputmode="decimal" step="any" name="answers[{{ $i }}][value]" value="{{ $val }}" placeholder="{{ !empty($entry['unit']) ? $entry['unit'] : 'Nilai' }}">
                                        </div>
                                    @endif
                                    <button type="button" class="secondary check-detail-toggle {{ $hasDetailContent ? 'has-content' : '' }}" data-toggle-detail="{{ $i }}" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="detail-{{ $i }}">
                                        {{ $isOpen ? 'Tutup' : ($hasDetailContent ? 'Catatan' : '+ Catatan') }}
                                    </button>
                                </div>
                            @else
                                <div class="check-row-readonly">
                                    @if($val === 'OK')
                                        <span class="badge verified">V · OK</span>
                                    @elseif($val === 'NG')
                                        <span class="badge rejected">X · NG</span>
                                    @elseif($val === 'NA')
                                        <span class="badge draft">NA</span>
                                    @else
                                        <strong>{{ $val !== '' ? $val : 'Belum diisi' }}</strong> {{ $entry['unit'] ?? '' }}
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if($editable)
                            <div id="detail-{{ $i }}" class="check-detail-drawer" @if(!$isOpen) hidden @endif>
                                <div class="check-detail-grid">
                                    <div>
                                        <label for="note-{{ $i }}">Catatan <span class="muted">(wajib jika X · NG)</span></label>
                                        <textarea id="note-{{ $i }}" class="js-note-input" name="answers[{{ $i }}][note]" rows="2" placeholder="Tuliskan detail temuan atau kondisi khusus">{{ $note }}</textarea>
                                    </div>
                                    <div>
                                        <label for="photo-{{ $i }}">
                                            Foto pendukung (maks. 5 MB)
                                            @if($photoRule === 'required')
                                                <span class="badge rejected">Wajib Foto</span>
                                            @elseif($photoRule === 'required_on_ng')
                                                <span class="badge pending">Wajib jika NG</span>
                                            @endif
                                        </label>
                                        <input id="photo-{{ $i }}" class="js-photo-input" type="file" accept="image/jpeg,image/png,image/webp" name="photos[{{ $i }}]">
                                        @if($hasPhoto)
                                            <div style="margin-top: 8px;">
                                                <a target="_blank" rel="noopener" href="{{ route('inspections.photo', [$inspection, $i]) }}">
                                                    <img class="photo" width="140" height="110" alt="Foto item {{ $entry['number'] }}" src="{{ route('inspections.photo', [$inspection, $i]) }}">
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @elseif($hasDetailContent)
                            <div class="check-readonly-extra">
                                @if(trim((string) $note) !== '')
                                    <p class="check-readonly-note">{{ $note }}</p>
                                @endif
                                @if($hasPhoto)
                                    <p style="margin: 6px 0 0;"><a target="_blank" rel="noopener" href="{{ route('inspections.photo', [$inspection, $i]) }}"><img class="photo" width="140" height="110" alt="Foto item {{ $entry['number'] }}" src="{{ route('inspections.photo', [$inspection, $i]) }}"></a></p>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>

        @if($editable)
            <div id="js-filter-empty" class="empty-state" hidden>
                <p>Tidak ada poin pemeriksaan yang cocok dengan filter ini.</p>
                <button type="button" class="secondary small-btn" id="js-reset-filter" style="margin-top: 10px;">Tampilkan semua poin</button>
            </div>

            <div class="completion-proof-box {{ $errors->has('completion_photo') ? 'is-invalid' : '' }}">
                <div class="completion-proof-head">
                    <div>
                        <label for="completion-photo-input" style="margin: 0; font-weight: 700;">
                            Foto Bukti Selesai Pemeriksaan
                        </label>
                        <small class="muted" style="display: block; margin-top: 2px;">
                            Unggah atau ambil foto kondisi mesin setelah selesai diperiksa (maks. 5 MB). Watermark timestamp (tanggal, jam WIB, kode mesin, line, dan nama pelaksana) ditambahkan otomatis saat disimpan.
                        </small>
                    </div>
                    <span class="badge {{ $inspection->completion_photo_path ? 'verified' : 'rejected' }}">
                        {{ $inspection->completion_photo_path ? 'Foto Tersimpan' : 'Wajib saat kirim' }}
                    </span>
                </div>

                <div class="completion-proof-body">
                    <input
                        id="completion-photo-input"
                        type="file"
                        name="completion_photo"
                        accept="image/jpeg,image/png,image/webp"
                        capture="environment"
                    >
                    @error('completion_photo')
                        <small style="color: var(--ng); display: block; margin-top: 6px; font-weight: 600;">{{ $message }}</small>
                    @enderror

                    <div id="js-completion-photo-preview" class="completion-proof-preview" hidden>
                        <small class="muted" style="display: block; margin-bottom: 6px;">Pratinjau foto baru (watermark timestamp akan ditempel saat disimpan):</small>
                        <img id="js-completion-photo-preview-img" class="photo" alt="Pratinjau foto bukti selesai pemeriksaan" src="">
                    </div>

                    @if($inspection->completion_photo_path)
                        <div class="completion-proof-saved">
                            <a target="_blank" rel="noopener" href="{{ route('inspections.completion-photo', $inspection) }}">
                                <img class="photo" style="max-width: 280px; width: 100%; height: auto;" alt="Foto bukti selesai pemeriksaan" src="{{ route('inspections.completion-photo', $inspection) }}">
                            </a>
                            <small class="muted" style="display: block; margin-top: 4px;">
                                Foto tersimpan dengan watermark timestamp
                                @if($inspection->completion_photo_taken_at)
                                    · {{ $inspection->completion_photo_taken_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') }} WIB
                                @endif
                            </small>
                        </div>
                    @endif
                </div>
            </div>

            @if($needsTransfer && !$pendingTransfer && $userLocations->count() > 1)
                <div style="margin-top: 14px; padding: 12px 14px; border: 1px solid var(--amber); background: var(--amber-soft); border-radius: 10px;">
                    <label for="transfer-target-loc" style="font-weight: 700; margin-bottom: 6px; display: block;">
                        Pilih Lokasi Tujuan Perpindahan Mesin (saat hasil dikirim)
                    </label>
                    <select id="transfer-target-loc" name="transfer_to_location_id">
                        @foreach($userLocations as $ul)
                            <option value="{{ $ul->id }}" @selected((int) old('transfer_to_location_id', $u->primaryLocationId()) === (int) $ul->id)>
                                {{ $ul->area }} / {{ $ul->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="check-submit-bar">
                <small class="muted">Pastikan seluruh poin terisi dan foto bukti telah diunggah sebelum dikirim ke Maintenance.</small>
                <div class="actions" style="margin-top: 0;">
                    @can('inspections.draft')
                        <button type="submit" class="secondary" name="action" value="draft">Simpan draft</button>
                    @endcan
                    @can('inspections.submit')
                        <button type="submit" name="action" value="submit">Kirim untuk verifikasi</button>
                    @endcan
                </div>
            </div>
        @elseif($inspection->completion_photo_path)
            <div class="completion-proof-box" style="margin-top: 16px;">
                <div class="completion-proof-head">
                    <div>
                        <strong>Foto Bukti Selesai Pemeriksaan</strong>
                        @if($inspection->completion_photo_taken_at)
                            <small class="muted" style="display: block; margin-top: 2px;">
                                Diambil pada {{ $inspection->completion_photo_taken_at->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i:s') }} WIB
                            </small>
                        @endif
                    </div>
                    <span class="badge verified">Timestamp Watermark</span>
                </div>
                <div class="completion-proof-saved" style="margin-top: 10px;">
                    <a target="_blank" rel="noopener" href="{{ route('inspections.completion-photo', $inspection) }}">
                        <img class="photo" style="max-width: 360px; width: 100%; height: auto;" alt="Foto bukti selesai pemeriksaan" src="{{ route('inspections.completion-photo', $inspection) }}">
                    </a>
                </div>
            </div>
        @endif
    </form>
</div>

@if($u->can('inspections.scan') && ($needsTransfer || $pendingTransfer))
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
            <h2 style="margin: 0;">Perpindahan Area / Lokasi Mesin</h2>
            @if($pendingTransfer)
                <span class="badge pending">Dalam proses verifikasi</span>
            @endif
        </div>
        @if($pendingTransfer)
            <p class="muted" style="margin-bottom: 14px;">
                Pengajuan perpindahan dari <strong>{{ $pendingTransfer->fromLocation?->name ?? '-' }}</strong> ke <strong>{{ $pendingTransfer->toLocation?->name ?? '-' }}</strong>
                @if($pendingTransfer->requester) oleh <strong>{{ $pendingTransfer->requester->name }}</strong>@endif
                pada {{ $pendingTransfer->created_at->format('d/m/Y H:i') }} sedang menunggu keputusan Maintenance.
            </p>
            <button type="button" class="secondary" disabled aria-disabled="true">Dalam proses verifikasi</button>
        @else
            <form method="post" action="{{ route('inspections.transfer', $inspection) }}" class="stack">
                @csrf
                <p style="margin: 0;">Ajukan mesin ini dipindahkan ke area/lokasi tanggung jawab Anda. Tidak mengubah hasil pemeriksaan.</p>
                @if($userLocations->count() > 1)
                    <div>
                        <label for="manual-transfer-loc">Pilih Lokasi Tujuan</label>
                        <select id="manual-transfer-loc" name="to_location_id" required>
                            @foreach($userLocations as $ul)
                                <option value="{{ $ul->id }}" @selected((int) old('to_location_id', $u->primaryLocationId()) === (int) $ul->id)>
                                    {{ $ul->area }} / {{ $ul->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @elseif($userLocations->count() === 1)
                    <input type="hidden" name="to_location_id" value="{{ $userLocations->first()->id }}">
                    <p class="muted" style="margin: 0;">Lokasi tujuan: <strong>{{ $userLocations->first()->area }} / {{ $userLocations->first()->name }}</strong></p>
                @endif
                @can('transfers.request')
                    <div><button type="submit">Ajukan perpindahan ke lokasi saya</button></div>
                @endcan
            </form>
        @endif
    </div>
@endif

@if((auth()->user()->can('inspections.verify') || auth()->user()->can('inspections.revise')) && $inspection->status === 'pending')
    <div class="card">
        <h2>Verifikasi maintenance</h2>
        <p class="muted">Verifikasi menyatakan hasil pencatatan telah diperiksa, termasuk jika terdapat NG.</p>
        <form method="post" action="{{ route('reviews.inspection', $inspection) }}" class="stack">
            @csrf
            <label for="verify-reason">Catatan / alasan pengembalian</label>
            <textarea id="verify-reason" name="reason" maxlength="2000"></textarea>
            <div class="actions">
                @can('inspections.verify')
                    <button type="submit" name="decision" value="verified">Verifikasi hasil</button>
                @endcan
                @can('inspections.revise')
                    <button type="submit" name="decision" value="revision" class="secondary">Kembalikan untuk revisi</button>
                @endcan
            </div>
        </form>
    </div>
@endif

<details class="card check-history-details" @if(!$editable) open @endif>
    <summary>Riwayat tindakan ({{ $logs->count() }})</summary>
    <div style="margin-top: 8px;">
        @forelse($logs as $log)
            <div class="item">
                <strong>{{ ['draft_created'=>'Draft dibuat','draft_saved'=>'Draft disimpan','submitted'=>'Dikirim','verified'=>'Diverifikasi','revision'=>'Dikembalikan untuk revisi'][$log->action] ?? $log->action }}</strong> · {{ $log->user->name }} <small>{{ $log->created_at->format('d/m/Y H:i') }}</small>
                @if($log->details['reason'] ?? null)
                    <p>{{ $log->details['reason'] }}</p>
                @endif
            </div>
        @empty
            <p class="muted">Belum ada catatan tindakan untuk pemeriksaan ini.</p>
        @endforelse
    </div>
</details>

@if($editable)
@push('scripts')
<script>
(function () {
    const form = document.getElementById('inspection-form');
    if (!form) return;

    const rows = Array.from(form.querySelectorAll('[data-check-row]'));
    const groups = Array.from(form.querySelectorAll('[data-check-group]'));
    const filterBtns = Array.from(document.querySelectorAll('.check-filter-btn'));
    const filledEl = document.getElementById('js-filled-count');
    const emptyCountEl = document.getElementById('js-count-empty');
    const ngCountEl = document.getElementById('js-count-ng');
    const emptyBanner = document.getElementById('js-filter-empty');
    const resetFilterBtn = document.getElementById('js-reset-filter');
    let activeFilter = 'all';

    function getRowValue(row) {
        const checkedRadio = row.querySelector('input[type="radio"]:checked');
        if (checkedRadio) return checkedRadio.value;
        const numInput = row.querySelector('input[type="number"]');
        return numInput ? numInput.value.trim() : '';
    }

    function rowHasContent(row) {
        const note = row.querySelector('.js-note-input');
        const photo = row.querySelector('.js-photo-input');
        const hasSaved = row.dataset.hasSavedPhoto === '1';
        return (note && note.value.trim() !== '') || (photo && photo.files && photo.files.length > 0) || hasSaved;
    }

    function setDrawer(row, open) {
        const idx = row.dataset.checkRow;
        const drawer = document.getElementById('detail-' + idx);
        const btn = row.querySelector('[data-toggle-detail]');
        if (!drawer || !btn) return;
        drawer.hidden = !open;
        btn.setAttribute('aria-expanded', String(open));
        const hasContent = rowHasContent(row);
        btn.classList.toggle('has-content', hasContent);
        btn.textContent = open ? 'Tutup' : (hasContent ? 'Catatan' : '+ Catatan');
    }

    function refreshStatsAndFilter() {
        let filled = 0;
        let ngCount = 0;
        let visibleRows = 0;

        rows.forEach((row) => {
            const val = getRowValue(row);
            const isFilled = val !== '';
            const isNg = val === 'NG';
            if (isFilled) filled++;
            if (isNg) ngCount++;
            row.classList.toggle('is-ng', isNg);

            const match = activeFilter === 'all'
                || (activeFilter === 'empty' && !isFilled)
                || (activeFilter === 'ng' && isNg);

            row.hidden = !match;
            if (match) visibleRows++;
        });

        groups.forEach((group) => {
            const hasVisibleChild = Array.from(group.querySelectorAll('[data-check-row]')).some((r) => !r.hidden);
            group.hidden = !hasVisibleChild;
        });

        if (filledEl) filledEl.textContent = String(filled);
        if (emptyCountEl) emptyCountEl.textContent = String(rows.length - filled);
        if (ngCountEl) ngCountEl.textContent = String(ngCount);
        if (emptyBanner) emptyBanner.hidden = visibleRows > 0;
    }

    form.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-toggle-detail]');
        if (!btn) return;
        const row = btn.closest('[data-check-row]');
        if (!row) return;
        const currentlyOpen = btn.getAttribute('aria-expanded') === 'true';
        setDrawer(row, !currentlyOpen);
    });

    form.addEventListener('change', (e) => {
        const row = e.target.closest('[data-check-row]');
        if (!row) return;
        if (e.target.matches('input[type="radio"]')) {
            const val = e.target.value;
            if (val === 'NG') {
                setDrawer(row, true);
            } else if (!rowHasContent(row) && row.dataset.photoRule !== 'required') {
                setDrawer(row, false);
            }
        } else if (e.target.matches('.js-photo-input')) {
            const btn = row.querySelector('[data-toggle-detail]');
            if (btn) btn.classList.toggle('has-content', rowHasContent(row));
        }
        refreshStatsAndFilter();
    });

    form.addEventListener('input', (e) => {
        const row = e.target.closest('[data-check-row]');
        if (!row) return;
        if (e.target.matches('.js-note-input')) {
            const btn = row.querySelector('[data-toggle-detail]');
            if (btn) btn.classList.toggle('has-content', rowHasContent(row));
        } else if (e.target.matches('input[type="number"]')) {
            refreshStatsAndFilter();
        }
    });

    function setFilter(next) {
        activeFilter = next;
        filterBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filter === next)));
        refreshStatsAndFilter();
    }

    filterBtns.forEach((btn) => {
        btn.addEventListener('click', () => setFilter(btn.dataset.filter));
    });

    resetFilterBtn?.addEventListener('click', () => setFilter('all'));

    const proofInput = document.getElementById('completion-photo-input');
    const proofPreviewWrap = document.getElementById('js-completion-photo-preview');
    const proofPreviewImg = document.getElementById('js-completion-photo-preview-img');
    if (proofInput && proofPreviewWrap && proofPreviewImg) {
        proofInput.addEventListener('change', () => {
            const file = proofInput.files && proofInput.files[0];
            if (!file) {
                proofPreviewWrap.hidden = true;
                proofPreviewImg.src = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = (ev) => {
                proofPreviewImg.src = String(ev.target?.result || '');
                proofPreviewWrap.hidden = false;
            };
            reader.readAsDataURL(file);
        });
    }

    refreshStatsAndFilter();
})();
</script>
@endpush
@endif
@endsection
