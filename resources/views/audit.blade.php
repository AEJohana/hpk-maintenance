@extends('layout')
@section('title','Audit aktivitas')
@section('content')
<div class="heading">
    <div>
        <h1>Audit aktivitas</h1>
        <p class="muted">Telusuri catatan tindakan pengguna dan perubahan data sistem.</p>
    </div>
</div>

<form class="filters" method="get" action="{{ route('audit') }}">
    <div>
        <label for="audit-date">Tanggal</label>
        <input id="audit-date" type="date" name="date" value="{{ request('date') }}">
    </div>
    <div>
        <label for="audit-actor">Pelaku</label>
        <select id="audit-actor" name="actor">
            <option value="">Semua pelaku</option>
            @foreach($actors as $actor)
                <option value="{{ $actor->id }}" @selected(request('actor') == $actor->id)>{{ $actor->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="audit-action">Tindakan</label>
        <input id="audit-action" name="action" value="{{ request('action') }}" placeholder="Contoh: submitted, master_saved">
    </div>
    <button type="submit">Tampilkan</button>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Waktu</th>
                    <th scope="col" role="columnheader">Pelaku</th>
                    <th scope="col" role="columnheader">Tindakan</th>
                    <th scope="col" role="columnheader">Objek / perubahan</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($logs as $log)
                    <tr role="row">
                        <td data-label="Waktu" role="cell"><div>{{ $log->created_at }}</div></td>
                        <td data-label="Pelaku" role="cell"><div>{{ $log->user?->name ?? '-' }}</div></td>
                        <td data-label="Tindakan" role="cell"><div>{{ $log->action }}</div></td>
                        <td data-label="Objek / perubahan" role="cell">
                            <div>
                                {{ $log->subject_type }} #{{ $log->subject_id }}
                                <details>
                                    <summary>Detail perubahan</summary>
                                    <pre>{{ json_encode($log->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                </details>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td colspan="4" role="cell">Belum ada aktivitas yang cocok dengan filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links() }}
</div>
@endsection
