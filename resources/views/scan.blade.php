@extends('layout')
@section('title', 'Scan Daily Check')
@section('content')
<div class="heading">
    <div>
        <h1>Scan QR Mesin</h1>
        <p class="muted">Arahkan kamera ke label QR code pada mesin fisik untuk membuka checklist hari ini.</p>
    </div>
</div>
@if(session('standby_machine'))
    @php($sbInfo = session('standby_machine'))
    <section class="card standby-scan-prompt" style="max-width: 680px; margin: 0 auto 20px; border-left: 4px solid var(--amber);">
        <h2>Mesin Sedang Dalam Status Standby (SB)</h2>
        <p style="margin: 0 0 8px;">
            <strong>{{ $sbInfo['code'] }} · {{ $sbInfo['name'] }}</strong> ditandai <strong>Standby</strong> sejak <strong>{{ $sbInfo['started_on'] }}</strong> oleh {{ $sbInfo['set_by'] }}.
        </p>
        <p class="muted" style="margin: 0 0 14px;">Alasan: {{ $sbInfo['reason'] }}</p>
        @if(!empty($sbInfo['can_resume']))
            <form method="post" action="{{ route('daily.resume-standby') }}" class="stack">
                @csrf
                <input type="hidden" name="lookup" value="qr">
                <input type="hidden" name="code" value="{{ $sbInfo['qr_code'] }}">
                <div>
                    <label for="scan-resume-note">Catatan Aktivasi Kembali (Opsional)</label>
                    <input id="scan-resume-note" type="text" name="resume_note" maxlength="1000" placeholder="Contoh: Mesin digunakan kembali untuk shift pagi">
                </div>
                <div class="actions">
                    <button type="submit" class="button">Aktifkan Kembali &amp; Mulai Pemeriksaan</button>
                    <a href="{{ route('my-assets') }}" class="button secondary">Kembali ke Aset Line</a>
                </div>
            </form>
        @else
            <p class="muted" style="margin: 0;">Hubungi PIC Line, Maintenance, atau Admin untuk mengaktifkan kembali mesin ini sebelum melakukan pemeriksaan harian.</p>
        @endif
    </section>
@endif
<section class="card" style="max-width: 680px; margin: 0 auto 24px;">
    <h2>Kamera Pemindai QR</h2>
    <p class="muted">Pemeriksaan harian wajib dilakukan langsung di depan unit mesin dengan memindai kode QR fisik.</p>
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
    <form id="qr-form" method="post" action="{{ route('daily.scan') }}">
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
