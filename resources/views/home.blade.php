@extends('layout')
@section('title','Modul Saya')
@section('content')

<section class="home-hero-panel" aria-label="Ringkasan ruang kerja">
    <div class="home-hero-main">
        <div>
            <h1>Modul saya</h1>
            <p class="home-hero-sub">Selamat datang, <strong>{{ auth()->user()->name }}</strong>. Pilih modul kerja atau mulai pindai mesin hari ini.</p>
        </div>
        <div class="home-hero-actions">
            @can('inspections.scan')
                <a class="button btn-amber" href="{{ route('daily') }}">
                    @include('partials.icon', ['name' => 'daily'])
                    <span>Scan QR Mesin</span>
                </a>
            @endcan
            @if($myTotal > 0 || ($myStandby ?? 0) > 0)
                <a class="button btn-navy-outline" href="{{ route('my-assets') }}">Buka Aset Line Saya</a>
            @endif
        </div>
    </div>

    @if($myTotal > 0 || ($myStandby ?? 0) > 0)
        <div class="home-hero-metrics">
            <div class="home-metric">
                <small>Line Tanggung Jawab Saya</small>
                <strong>{{ $user->location?->name ?? $user->department?->name ?? 'Aset Mesin Saya' }}</strong>
            </div>
            <div class="home-metric">
                <small>Mesin Beroperasi</small>
                <strong>{{ $myTotal }} unit @if(($myStandby ?? 0) > 0)<small style="font-weight: 500; opacity: .85;">(+{{ $myStandby }} standby)</small>@endif</strong>
            </div>
            <div class="home-metric">
                <small>Diperiksa Hari Ini</small>
                <strong>{{ $myChecked }} / {{ $myTotal }}</strong>
            </div>
            <div class="home-metric {{ $myNg > 0 ? 'is-ng' : '' }}">
                <small>Temuan NG</small>
                <strong>{{ $myNg }}</strong>
            </div>
        </div>
    @endif
</section>

@if($pendingTransfers)
    <div class="alert alert-amber" role="status">
        @include('partials.icon', ['name' => 'transfers'])
        <div>
            <strong>{{ $pendingTransfers }} permintaan perpindahan mesin menunggu keputusan.</strong>
            <a href="{{ route('reviews') }}#transfers">Buka verifikasi perpindahan</a>
        </div>
    </div>
@endif

<div class="module-grid">
    @forelse($modules as $key => $module)
        <a class="module-card" href="{{ route($module['route']) }}">
            <div class="module-card-head">
                <span class="module-icon">@include('partials.icon', ['name' => $key])</span>
                <h2>{{ $module['name'] }}</h2>
            </div>
            <p>{{ $module['description'] }}</p>
            <span class="module-action">Buka modul</span>
        </a>
    @empty
        <div class="card empty-state">
            @include('partials.icon', ['name' => 'home'])
            <h2>Modul belum tersedia</h2>
            <p>Belum ada modul yang diberikan. Hubungi administrator untuk mendapatkan akses.</p>
        </div>
    @endforelse
    @if(auth()->user()->is_admin)
        <a class="module-card" href="{{ route('access') }}">
            <div class="module-card-head">
                <span class="module-icon">@include('partials.icon', ['name' => 'users'])</span>
                <h2>Akun &amp; Akses Modul</h2>
            </div>
            <p>Kelola akun pribadi, jabatan, bagian, dan modul yang boleh digunakan.</p>
            <span class="module-action">Kelola akun</span>
        </a>
    @endif
</div>
@endsection
