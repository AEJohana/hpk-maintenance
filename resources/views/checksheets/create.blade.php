@extends('layout')
@section('title', 'Buat Template Checksheet')
@section('content')

<div class="form-back-bar" style="margin-bottom: 20px;">
    <a class="button secondary" href="{{ route('checksheets.index') }}">← Kembali ke Daftar Checksheet</a>
</div>

<div class="card">
    <div style="margin-bottom: 20px; border-bottom: 1px solid var(--line); padding-bottom: 14px;">
        <h1 style="margin: 0 0 4px;">Buat Template Checksheet Baru</h1>
        <p class="muted" style="margin: 0;">Susun daftar pemeriksaan harian khusus untuk jenis mesin tertentu sesuai format MTC-Fo-001.</p>
    </div>

    <form method="post" action="{{ route('checksheets.store') }}" class="stack">
        @csrf
        @include('admin.checklists._form')

        <div class="actions" style="margin-top: 28px; display: flex; gap: 12px; align-items: center;">
            <button type="submit" class="button">Simpan Template Checksheet</button>
            <a class="button secondary" href="{{ route('checksheets.index') }}">Batal</a>
        </div>
    </form>
</div>
@endsection
