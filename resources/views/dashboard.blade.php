@extends('layout')
@section('title','Monitoring')
@section('content')
<div class="heading">
    <div>
        <h1>Monitoring kondisi mesin</h1>
        <p class="muted">Pantau jadwal pemeriksaan harian dan hasil dari masing-masing bagian.</p>
    </div>
    @if(auth()->user()->can('inspections.scan'))
        <a class="button" href="{{ route('daily') }}">@include('partials.icon', ['name' => 'daily'])<span>Scan QR Mesin</span></a>
    @endif
</div>

<form class="filters" method="get" action="{{ route('dashboard') }}">
    <div>
        <label for="mon-date">Tanggal</label>
        <input id="mon-date" type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}">
    </div>
    @if(!auth()->user()->hasModule('daily') || auth()->user()->is_admin || auth()->user()->hasModule('verification'))
        <div>
            <label for="mon-dept">Bagian</label>
            <select id="mon-dept" name="department">
                <option value="">Semua bagian</option>
                @foreach($departments as $d)
                    <option value="{{ $d->id }}" @selected($department == $d->id)>{{ $d->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div>
        <label for="mon-status">Status</label>
        <select id="mon-status" name="status">
            <option value="all" @selected(($statusFilter ?? 'all') === 'all')>Semua</option>
            <option value="pending" @selected(($statusFilter ?? 'all') === 'pending')>Belum diisi</option>
            <option value="checked" @selected(($statusFilter ?? 'all') === 'checked')>Sudah diisi</option>
            <option value="standby" @selected(($statusFilter ?? 'all') === 'standby')>Standby (SB)</option>
        </select>
    </div>
    <div>
        <label for="mon-q">Cari Mesin</label>
        <input id="mon-q" type="search" name="q" value="{{ $q ?? '' }}" placeholder="Kode atau nama mesin...">
    </div>
    <button type="submit">Tampilkan</button>
</form>

<div class="stats">
    <div class="stat"><small>Wajib diperiksa</small><strong>{{ $due->count() }}</strong></div>
    <div class="stat"><small>Belum diisi</small><strong>{{ $uncheckedDueCount ?? $due->filter(fn($m)=>$m->inspections->isEmpty())->count() }}</strong></div>
    <div class="stat"><small>Standby (SB)</small><strong>{{ isset($standbyMachines) ? $standbyMachines->count() : 0 }}</strong></div>
    <div class="stat stat-warn"><small>Menunggu verifikasi</small><strong>{{ $results->where('status','pending')->count() }}</strong></div>
    <div class="stat stat-ok"><small>Terverifikasi</small><strong>{{ $results->where('status','verified')->count() }}</strong></div>
    <div class="stat stat-ng"><small>Hasil dengan NG</small><strong>{{ $results->filter(fn($r)=>$r->hasNg())->count() }}</strong></div>
</div>

<div class="card">
    <h2>Mesin &amp; jadwal daily</h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Mesin</th>
                    <th scope="col" role="columnheader">Lokasi</th>
                    <th scope="col" role="columnheader">Penanggung jawab</th>
                    <th scope="col" role="columnheader">Status hari ini</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($machines as $m)
                    @php $result = $m->inspections->first(); @endphp
                    <tr role="row">
                        <td data-label="Mesin" role="cell"><div><a href="{{ route('machines.show',$m) }}"><strong>{{ $m->code }}</strong></a><br>{{ $m->name }}</div></td>
                        <td data-label="Lokasi" role="cell"><div>{{ $m->location->area }} / {{ $m->location->name }}</div></td>
                        <td data-label="Penanggung jawab" role="cell"><div>{{ $m->department->name }}</div></td>
                        <td data-label="Status hari ini" role="cell"><div>@if($result)<a href="{{ route('inspections.show',$result) }}">@include('status',['status'=>$result->status])</a>@elseif(!$m->active)<span class="badge draft">Nonaktif</span>@elseif(isset($standbyIdSet[$m->id]))<span class="badge standby">Standby (SB)</span>@elseif(isset($dueIdSet[$m->id]))<span class="badge pending">Belum diisi</span>@else<span class="muted">Tidak dijadwalkan</span>@endif</div></td>
                    </tr>
                @empty
                    <tr role="row"><td colspan="4" role="cell">Belum ada mesin terdaftar untuk filter ini. Admin dapat menambahkan mesin melalui Administrasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if(method_exists($machines, 'links'))
        <div style="margin-top: 18px;">
            {{ $machines->links() }}
        </div>
    @endif
</div>

<div class="card">
    <h2>Hasil pemeriksaan · {{ $date->format('d/m/Y') }}</h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Mesin</th>
                    <th scope="col" role="columnheader">Bagian pengisi</th>
                    <th scope="col" role="columnheader">Status</th>
                    <th scope="col" role="columnheader">Temuan</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($results as $r)
                    <tr role="row">
                        <td data-label="Mesin" role="cell"><div><a href="{{ route('inspections.show',$r) }}">{{ $r->machine->code }} · {{ $r->machine->name }}</a></div></td>
                        <td data-label="Bagian pengisi" role="cell"><div>{{ $r->department->name }}</div></td>
                        <td data-label="Status" role="cell"><div>@include('status',['status'=>$r->status])</div></td>
                        <td data-label="Temuan" role="cell"><div>@if($r->hasNg())<span class="badge ng">Ada NG</span>@else<span class="muted">Normal</span>@endif</div></td>
                    </tr>
                @empty
                    <tr role="row"><td colspan="4" role="cell">Belum ada hasil pemeriksaan pada tanggal {{ $date->format('d/m/Y') }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
