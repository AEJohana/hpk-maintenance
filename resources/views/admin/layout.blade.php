@php($tabs = $tabs ?? ['departments' => 'Bagian', 'locations' => 'Lokasi', 'machines' => 'Mesin', 'checklists' => 'Checklist', 'schedules' => 'Jadwal', 'users' => 'Akun'])
@extends('layout')
@section('title', 'Administrasi · '.($tabs[$tab] ?? 'Master'))
@section('content')

<div class="heading">
    <div>
        <h1>Administrasi Sistem</h1>
        <p class="muted">Kelola master data mesin, penempatan lokasi, template formulir checklist, jadwal pemeriksaan, dan akun.</p>
    </div>
</div>

<!-- Navigasi Tab Master Data -->
<nav class="tabs" aria-label="Master data">
    @foreach($tabs as $key => $label)
        @continue(!auth()->user()->can($key.'.view'))
        <a @if($key === $tab) aria-current="page" @endif class="{{ $key === $tab ? 'active' : '' }}" href="{{ route('admin', ['tab' => $key]) }}">
            {{ $label }}
        </a>
    @endforeach
</nav>

@if(session('error'))
    <div class="alert error" role="alert">
        @include('partials.icon', ['name' => 'alert'])
        <span>{{ session('error') }}</span>
    </div>
@endif

@yield('admin_content')

@endsection
