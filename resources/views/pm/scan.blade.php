@extends('layout')
@section('title', 'Scan QR Preventive Maintenance')
@section('content')
<div class="heading">
    <div>
        <h1>Scan QR Preventive Maintenance</h1>
        <p class="muted">Pindai kode QR fisik pada unit mesin untuk membuka formulir Preventive Maintenance (1B / 3B / 6B / 1T).</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.index') }}">Kembali ke Daftar PM</a>
    </div>
</div>

@if($scannedMachine && $availableForms->isNotEmpty())
    <section class="card" style="max-width: 720px; margin: 0 auto 20px; border-top: 4px solid var(--ok);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
            <div>
                <span class="badge verified">QR Mesin Terverifikasi</span>
                <h2 style="margin: 8px 0 4px;">{{ $scannedMachine->name }} — {{ $scannedMachine->code }}</h2>
                <p class="muted" style="margin: 0;">
                    Area / Lokasi: <strong>{{ $scannedMachine->location?->area ?? '-' }} / {{ $scannedMachine->location?->name ?? '-' }}</strong>
                    @if($scannedMachine->brand)
                        · Merek: <strong>{{ $scannedMachine->brand }}</strong>
                    @endif
                </p>
            </div>
            <form method="post" action="{{ route('pm.scan.clear') }}">
                @csrf
                <button type="submit" class="button secondary small-btn">Scan Ulang Mesin Lain</button>
            </form>
        </div>

        <hr style="border: 0; border-top: 1px solid var(--line); margin: 16px 0;">

        <form method="post" action="{{ route('pm.store') }}" class="stack">
            @csrf
            <input type="hidden" name="machine_id" value="{{ $scannedMachine->id }}">

            <div>
                <label for="pm-form-id">Form Preventive Maintenance</label>
                <select id="pm-form-id" name="pm_form_id" required>
                    @foreach($availableForms as $f)
                        <option value="{{ $f->id }}" @selected((string) old('pm_form_id', $availableForms->first()->id) === (string) $f->id)>
                            {{ $f->name }} ({{ count($f->normalizedSchema()) }} item)
                        </option>
                    @endforeach
                </select>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                <div>
                    <label for="pm-period-select">Periode Pemeriksaan</label>
                    <select id="pm-period-select" name="period" required>
                        @foreach($periods as $pKey => $pLabel)
                            <option value="{{ $pKey }}" @selected(old('period', $availableForms->first()->supportedPeriodsList()[0] ?? '1_bulan') === $pKey)>
                                {{ $pLabel }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Tanggal &amp; Waktu Pelaksanaan</label>
                    <div style="padding: 9px 12px; border: 1px solid var(--line); border-radius: 8px; background: var(--surface-subtle); font-size: 13px;">
                        <strong>{{ now()->format('d/m/Y · H:i') }} WIB</strong>
                        <div class="muted" style="font-size: 11.5px;">Tercatat otomatis dari waktu mulai &amp; selesai pengisian.</div>
                    </div>
                </div>
            </div>

            <div class="actions">
                <button type="submit" class="button">Mulai Isi Checklist PM</button>
            </div>
        </form>
    </section>
@endif

<section class="card" style="max-width: 720px; margin: 0 auto 24px;">
    <h2>Kamera Pemindai QR</h2>
    <p class="muted">Pemeriksaan Preventive Maintenance wajib diawali dengan memindai stiker QR code fisik pada mesin.</p>
    <div class="scan-window">
        <video id="video" hidden playsinline muted></video>
        <div id="camera-placeholder" class="scan-placeholder">
            @include('partials.icon', ['name' => 'daily'])
            <strong>Siap memindai QR mesin</strong>
            <small>Aktifkan kamera, lalu posisikan QR code mesin di dalam area ini.</small>
        </div>
    </div>
    <p id="camera-status" role="status" class="muted">Izinkan akses kamera saat diminta.</p>
    <div class="actions">
        <button type="button" id="start-camera">Aktifkan kamera</button>
        <button type="button" class="secondary" id="stop-camera">Hentikan</button>
    </div>
    <form id="qr-form" method="post" action="{{ route('pm.scan.resolve') }}">
        @csrf
        <input type="hidden" name="lookup" value="qr">
        <input type="hidden" name="code" id="qr-code">
    </form>
</section>
@endsection
@push('scripts')
<script src="{{ asset('vendor/jsQR.js') }}"></script>
<script src="{{ asset('scanner.js') }}" defer></script>
@endpush
