@extends('layout')
@section('title', 'Edit Template Checksheet')
@section('content')

<div class="form-back-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <a class="button secondary" href="{{ route('checksheets.index') }}">← Kembali ke Daftar Checksheet</a>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a class="button secondary" href="{{ route('checksheets.preview', $record) }}">Preview Form &amp; Cetak</a>
        @can('checklists.assign')
            <a class="button secondary" href="{{ route('checksheets.assign.form', $record) }}">Tetapkan ke Mesin</a>
        @endcan
    </div>
</div>

<div class="card">
    <div style="margin-bottom: 20px; border-bottom: 1px solid var(--line); padding-bottom: 14px;">
        <h1 style="margin: 0 0 4px;">Edit Template: {{ $record->name }}</h1>
        <p class="muted" style="margin: 0;">Perubahan template hanya berlaku untuk pemeriksaan baru; riwayat pemeriksaan yang sudah tersimpan tetap aman dalam snapshot.</p>
    </div>

    <form method="post" action="{{ route('checksheets.update', $record) }}" class="stack">
        @csrf
        @include('admin.checklists._form')

        <div class="actions" style="margin-top: 28px; display: flex; gap: 12px; align-items: center;">
            <button type="submit" class="button">Simpan Perubahan</button>
            <a class="button secondary" href="{{ route('checksheets.index') }}">Batal</a>
        </div>
    </form>
</div>
@endsection
