@extends('layout')
@section('title','Verifikasi')
@section('content')
<div class="heading">
    <div>
        <h1>Verifikasi pemeriksaan & perpindahan</h1>
        <p class="muted">Periksa hasil daily check dan perpindahan penanggung jawab atau line fisik secara terpisah.</p>
    </div>
</div>

<div class="card">
    <h2>Hasil menunggu verifikasi <span class="badge">{{ $inspections->count() }}</span></h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Tanggal</th>
                    <th scope="col" role="columnheader">Mesin</th>
                    <th scope="col" role="columnheader">Pengisi</th>
                    <th scope="col" role="columnheader">Temuan</th>
                    <th scope="col" role="columnheader">Aksi</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($inspections as $i)
                <tr role="row">
                    <td data-label="Tanggal" role="cell"><div>{{ $i->inspection_date->format('d/m/Y') }}</div></td>
                    <td data-label="Mesin" role="cell"><div>{{ $i->machine->code }} · {{ $i->machine->name }}</div></td>
                    <td data-label="Pengisi" role="cell"><div>{{ $i->submitter?->name ?? $i->creator?->name }}<br><small>{{ $i->department->name }}</small></div></td>
                    <td data-label="Temuan" role="cell"><div>@if($i->hasNg())<span class="badge ng">Ada NG</span>@else<span class="muted">Normal</span>@endif</div></td>
                    <td data-label="Aksi" role="cell"><div><a href="{{ route('inspections.show',$i) }}">Periksa hasil</a></div></td>
                </tr>
                @empty
                <tr role="row"><td colspan="5" role="cell">Tidak ada hasil yang menunggu verifikasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card" id="transfers">
    <h2>Permintaan perpindahan <span class="badge">{{ $transfers->count() }}</span></h2>
    @forelse($transfers as $t)
    <div class="item">
        <h3>{{ $t->machine->code }} · {{ $t->machine->name }}</h3>
        <p>Diajukan oleh <strong>{{ $t->requester?->name }}</strong> ({{ $t->requester?->position ?? 'PIC' }})</p>
        <p>
            Bagian: <strong>{{ $t->fromDepartment->name }}</strong> ke <strong>{{ $t->toDepartment->name }}</strong><br>
            Line / Lokasi: <strong>{{ $t->fromLocation?->name ?? '-' }}</strong> ke <strong>{{ $t->toLocation?->name ?? 'Tetap' }}</strong>
            <small class="muted">· Diajukan pada {{ $t->created_at->format('d/m/Y H:i') }}</small>
        </p>
        @can('transfers.decide')
        <form method="post" action="{{ route('reviews.transfer',$t) }}" class="stack">
            @csrf
            <div>
                <label for="to_loc_{{ $t->id }}">Konfirmasi Line Tujuan Mesin</label>
                <select id="to_loc_{{ $t->id }}" name="to_location_id">
                    @foreach($locations ?? [] as $loc)
                        <option value="{{ $loc->id }}" @selected(old('to_location_id', $t->to_location_id ?? $t->machine->location_id) == $loc->id)>
                            {{ $loc->area }} / {{ $loc->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Alasan keputusan</label>
                <textarea name="reason" required maxlength="2000"></textarea>
            </div>
            <div class="actions">
                <button name="decision" value="approved">Setujui perpindahan</button>
                <button class="secondary" name="decision" value="rejected">Tolak</button>
            </div>
        </form>
        @endcan
    </div>
    @empty
    <p class="muted">Tidak ada permintaan perpindahan.</p>
    @endforelse
</div>

@can('inspections.verify')
<div class="card" id="standbys">
    <h2>Status standby menunggu verifikasi <span class="badge">{{ ($standbys ?? collect())->count() }}</span></h2>
    @forelse($standbys ?? [] as $sb)
    <div class="item">
        <h3><a href="{{ route('machines.show', $sb->machine) }}">{{ $sb->machine->code }} · {{ $sb->machine->name }}</a></h3>
        <p>
            Ditandai Standby oleh <strong>{{ $sb->setter?->name ?? '-' }}</strong> ·
            Bagian: <strong>{{ $sb->machine->department?->name ?? '-' }}</strong> ·
            Line: <strong>{{ $sb->machine->location?->name ?? '-' }}</strong>
        </p>
        <p>
            Mulai: <strong>{{ $sb->started_on->format('d/m/Y') }}</strong> ·
            Alasan: <strong>{{ $sb->reason }}</strong>
        </p>
        <form method="post" action="{{ route('reviews.standby', $sb) }}" class="stack">
            @csrf
            <div>
                <label for="sb_note_{{ $sb->id }}">Catatan verifikasi (wajib diisi jika membatalkan standby)</label>
                <textarea id="sb_note_{{ $sb->id }}" name="reason" maxlength="2000" placeholder="Opsional untuk persetujuan, wajib jika dibatalkan..."></textarea>
            </div>
            <div class="actions">
                <button name="decision" value="verified">Setujui standby</button>
                <button class="secondary" name="decision" value="cancelled">Batalkan &amp; kembalikan Beroperasi</button>
            </div>
        </form>
    </div>
    @empty
    <p class="muted">Tidak ada status standby yang menunggu verifikasi.</p>
    @endforelse
</div>
@endcan
@endsection
