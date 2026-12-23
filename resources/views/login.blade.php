@extends('layout')
@section('title','Masuk')
@section('content')
<div class="login-shell">
    <div class="login-navy-panel">
        <div class="login-brand-mark">
            <span class="logo" aria-hidden="true">H</span>
            <span class="brand-copy"><strong>HPK <span>Maintenance</span></strong><small>PT Hydraxle Perkasa</small></span>
        </div>
        <h1>Pemeriksaan harian mesin dan tindak lanjut perbaikan.</h1>
        <p>Catat kondisi mesin langsung di area produksi, verifikasi hasil harian, dan kelola permohonan perbaikan dalam satu aplikasi.</p>
        <ul class="login-feature-list">
            <li class="login-feature">@include('partials.icon', ['name' => 'daily'])<span>Scan QR mesin dan isi checksheet harian (MTC-Fo-001)</span></li>
            <li class="login-feature">@include('partials.icon', ['name' => 'monitoring'])<span>Pantau kesiapan mesin dan rekap bulanan per unit</span></li>
            <li class="login-feature">@include('partials.icon', ['name' => 'ppm'])<span>Ajukan dan verifikasi permohonan perbaikan (PPM)</span></li>
        </ul>
    </div>
    <section class="card login" aria-labelledby="login-title">
        <h2 id="login-title">Masuk akun</h2>
        <p class="muted">Gunakan username dan kata sandi akun kerja Anda.</p>
        <form method="post" action="{{ url('/login') }}" class="stack">
            @csrf
            <div>
                <label for="username">Username</label>
                <input id="username" type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Masukkan username" @if($errors->has('username')) aria-invalid="true" @endif>
            </div>
            <div>
                <label for="password">Kata sandi</label>
                <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi">
            </div>
            <button type="submit" class="login-submit">Masuk</button>
        </form>
        <p class="login-help">Belum memiliki akses? Hubungi administrator atau tim Maintenance.</p>
    </section>
</div>
@endsection
