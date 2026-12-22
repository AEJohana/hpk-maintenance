@extends('admin.layout')

@section('admin_content')
<div class="form-back-bar" style="margin-bottom: 20px;">
    <a class="button secondary" href="{{ route('admin', ['tab' => 'machines']) }}">
        ← Kembali ke Daftar Mesin
    </a>
</div>

<div class="card">
    <div style="margin-bottom: 20px; border-bottom: 1px solid var(--line); padding-bottom: 14px;">
        <h2 style="margin: 0 0 6px;">Edit Data: {{ $record->name ?? $record->code ?? 'ID #'.$record->id }}</h2>
        <p class="muted" style="margin: 0;">Lengkapi formulir di bawah ini dengan teliti. Klik simpan setelah selesai.</p>
    </div>

    <form method="post" action="{{ route('admin.save', 'machines') }}" class="stack">
        @csrf
        <input type="hidden" name="id" value="{{ $record->id }}">
        @include('admin.machines._form')

        <div class="actions" style="margin-top: 30px; display: flex; gap: 12px; align-items: center;">
            <button type="submit" class="button">
                Simpan Mesin
            </button>
            <a class="button secondary" href="{{ route('admin', ['tab' => 'machines']) }}">
                Batal
            </a>
        </div>
    </form>
</div>
@endsection
