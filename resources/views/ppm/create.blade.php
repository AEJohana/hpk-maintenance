@extends('layout')
@section('title', 'Buat Permohonan Perbaikan (PPM)')
@section('content')
<div class="form-back-bar" style="margin-bottom: 14px;">
    <a href="{{ route('ppm.index') }}">← Kembali ke Daftar PPM</a>
</div>

<div class="heading">
    <div>
        <h1>Buat Permohonan Perbaikan Mesin / Alat</h1>
        <p class="muted">Pilih mesin dari Master Data (atau pindai QR mesin), atau isi manual jika alat belum terdaftar. Setelah diajukan, permohonan akan diteruskan ke Kepala Fungsi.</p>
    </div>
</div>

<form method="post" action="{{ route('ppm.store') }}" class="stack" data-ppm-create-form>
    @csrf

    <fieldset class="form-section-card">
        <legend class="form-section-title">1. Identitas Mesin / Alat &amp; Lokasi</legend>

        <div style="margin-bottom: 18px;">
            <label for="ppm-machine-select">Pilih dari Master Mesin (opsional, otomatis mengisi Seksi, Sub. Seksi, &amp; No. Mesin)</label>
            <input id="ppm-machine-quick-filter" type="search" placeholder="Ketik cepat kode/nama mesin untuk menyaring daftar di bawah..." style="margin-bottom: 8px;" autocomplete="off">
            <div class="search-input-wrap" style="flex-wrap: wrap;">
                <select id="ppm-machine-select" name="machine_id" style="flex: 1 1 320px;">
                    <option value="">Input manual (mesin/alat belum terdaftar di Master)</option>
                    @foreach($machines as $m)
                        <option
                            value="{{ $m->id }}"
                            data-name="{{ $m->name }}"
                            data-code="{{ $m->code }}"
                            data-dept-id="{{ $m->department_id }}"
                            data-dept-name="{{ $m->department?->name ?? '' }}"
                            data-loc-id="{{ $m->location_id }}"
                            data-loc-name="{{ $m->location?->name ?? '' }}"
                            @selected((string) old('machine_id', $prefillMachine?->id) === (string) $m->id)
                        >
                            {{ $m->code }} · {{ $m->name }} ({{ $m->department?->name ?? '-' }} / {{ $m->location?->name ?? '-' }})
                        </option>
                    @endforeach
                </select>
                <button type="button" class="secondary" id="ppm-toggle-qr">
                    @include('partials.icon', ['name' => 'daily'])<span>Scan QR Mesin</span>
                </button>
            </div>
        </div>

        <div id="ppm-qr-box" class="ppm-qr-panel" hidden data-lookup-url="{{ route('ppm.lookup-machine') }}" data-csrf="{{ csrf_token() }}">
            <div class="scan-window" style="max-height: 280px; margin-bottom: 12px;">
                <video id="ppm-qr-video" hidden playsinline muted></video>
                <div id="ppm-qr-placeholder" class="scan-placeholder">
                    @include('partials.icon', ['name' => 'daily'])
                    <strong>Pindai QR Label Mesin</strong>
                    <small>Arahkan kamera ke label QR pada mesin untuk mengisi data secara otomatis.</small>
                </div>
            </div>
            <p id="ppm-qr-status" class="muted" role="status" style="margin: 0 0 10px;">Klik Mulai Kamera untuk memindai QR mesin.</p>
            <div class="actions" style="margin-top: 0;">
                <button type="button" id="ppm-qr-start" class="small-btn">Mulai Kamera</button>
                <button type="button" id="ppm-qr-stop" class="secondary small-btn">Hentikan</button>
            </div>
        </div>

        <div class="grid" style="margin-bottom: 16px;">
            <div>
                <label for="ppm-machine-name">Mesin / Alat <span class="required">*</span></label>
                <input id="ppm-machine-name" name="machine_name" value="{{ old('machine_name', $prefillMachine?->name) }}" required maxlength="150" placeholder="Contoh: GMAW, Bubut, Overhead Crane">
            </div>
            <div>
                <label for="ppm-machine-code">No. Mesin / Alat <span class="required">*</span></label>
                <input id="ppm-machine-code" name="machine_code" value="{{ old('machine_code', $prefillMachine?->code) }}" required maxlength="100" placeholder="Contoh: GMAW-003">
            </div>
        </div>

        @php
            $defaultDeptId = old('department_id', $prefillMachine?->department_id ?? $user->department_id);
            $defaultDeptName = old('section_name', $prefillMachine?->department?->name ?? $user->department?->name ?? '');
            $defaultLocId = old('location_id', $prefillMachine?->location_id ?? $user->location_id);
            $defaultLocName = old('sub_section_name', $prefillMachine?->location?->name ?? $user->location?->name ?? '');
        @endphp

        <div class="grid" style="margin-bottom: 16px;">
            <div>
                <label for="ppm-dept-select">Referensi Seksi / Bagian (Master)</label>
                <select id="ppm-dept-select" name="department_id">
                    <option value="">Tidak terikat Master Bagian</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}" data-name="{{ $dept->name }}" @selected((string) $defaultDeptId === (string) $dept->id)>{{ $dept->name }}</option>
                    @endforeach
                </select>
                <label for="ppm-section-name" style="margin-top: 10px;">Nama Seksi <span class="required">*</span></label>
                <input id="ppm-section-name" name="section_name" value="{{ $defaultDeptName }}" required maxlength="150" placeholder="Contoh: Produksi">
            </div>
            <div>
                <label for="ppm-loc-select">Referensi Sub. Seksi / Line (Master)</label>
                <select id="ppm-loc-select" name="location_id">
                    <option value="">Tidak terikat Master Lokasi/Line</option>
                    @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" data-name="{{ $loc->name }}" @selected((string) $defaultLocId === (string) $loc->id)>{{ $loc->area }} / {{ $loc->name }}</option>
                    @endforeach
                </select>
                <label for="ppm-sub-section-name" style="margin-top: 10px;">Nama Sub. Seksi</label>
                <input id="ppm-sub-section-name" name="sub_section_name" value="{{ $defaultLocName }}" maxlength="150" placeholder="Contoh: Line 1 Body 4">
            </div>
        </div>
    </fieldset>

    <fieldset class="form-section-card">
        <legend class="form-section-title">2. Waktu Rusak, Urgensi &amp; Keterangan Kerusakan</legend>

        <div class="grid" style="margin-bottom: 16px;">
            <div>
                <label for="ppm-broken-date">Tanggal Rusak <span class="required">*</span></label>
                <input id="ppm-broken-date" type="date" name="broken_date" value="{{ old('broken_date', now()->format('Y-m-d')) }}" required>
            </div>
            <div>
                <label for="ppm-broken-time">Jam Rusak <span class="required">*</span></label>
                <input id="ppm-broken-time" type="time" name="broken_time" value="{{ old('broken_time', now()->format('H:i')) }}" required>
            </div>
        </div>

        <div style="margin-bottom: 16px;">
            <label>Status Urgensi <span class="required">*</span></label>
            <div class="ppm-radio-cards">
                <label class="ppm-radio-card">
                    <input type="radio" name="urgency" value="normal" @checked(old('urgency', 'normal') === 'normal')>
                    <div>
                        <strong>Normal</strong>
                        <small class="muted" style="display:block;">Perbaikan dijadwalkan sesuai antrean standar Maintenance.</small>
                    </div>
                </label>
                <label class="ppm-radio-card ppm-radio-urgent">
                    <input type="radio" name="urgency" value="mendesak" @checked(old('urgency') === 'mendesak')>
                    <div>
                        <strong>Mendesak</strong>
                        <small class="muted" style="display:block;">Prioritas tinggi, mengganggu operasional produksi atau keselamatan.</small>
                    </div>
                </label>
            </div>
        </div>

        <div>
            <label for="ppm-damage-desc">Keterangan Kerusakan <span class="required">*</span></label>
            <textarea id="ppm-damage-desc" name="damage_description" required maxlength="4000" placeholder="Jelaskan gejala kerusakan, bagian mesin yang bermasalah, atau indikasi gangguan yang terjadi...">{{ old('damage_description') }}</textarea>
        </div>
    </fieldset>

    <fieldset class="form-section-card">
        <legend class="form-section-title">3. Tanda Tangan Dibuat Oleh (Pemohon)</legend>
        @include('ppm._signature_pad', [
            'name' => 'signature',
            'id' => 'sig-requested',
            'label' => 'Tanda Tangan Dibuat Oleh',
            'signerName' => $user->name,
            'signerPosition' => $user->position ?: ($user->is_admin ? 'Administrator' : 'Pemohon'),
            'required' => true,
        ])
    </fieldset>

    <div class="actions">
        <button type="submit">Ajukan Permohonan Perbaikan</button>
        <a class="button secondary" href="{{ route('ppm.index') }}">Batal</a>
    </div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('vendor/jsQR.js') }}"></script>
<script src="{{ asset('ppm.js') }}?v={{ filemtime(public_path('ppm.js')) }}" defer></script>
@endpush
