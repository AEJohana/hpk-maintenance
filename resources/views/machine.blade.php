@extends('layout')
@section('title',$machine->code)
@section('content')
<div class="heading">
    <div>
        <h1>{{ $machine->code }} · {{ $machine->name }}</h1>
        <p>{{ $machine->location?->area }} / {{ $machine->location?->name }} · {{ $machine->active?'Aktif':'Nonaktif' }}</p>
    </div>
</div>

<div class="card">
    <h2>Spesifikasi Teknis & QR Code</h2>
    <div class="grid">
        <div><strong>Nilai QR:</strong> <code>{{ $machine->qr_value }}</code></div>
        <div><strong>Merk &amp; Model:</strong> {{ $machine->brand ?? '-' }} {{ $machine->model ? '('.$machine->model.')' : '' }}</div>
    </div>
    <div class="grid">
        <div><strong>Daya:</strong> {{ $machine->power_kw ? $machine->power_kw.' KW' : '-' }} / {{ $machine->power_hp ? $machine->power_hp.' HP' : '-' }}</div>
        <div><strong>Kapasitas:</strong> {{ $machine->capacity ?? '-' }}</div>
    </div>
    <div class="grid">
        <div><strong>Kondisi:</strong> {{ $machine->condition ?? 'Baik' }} ({{ $machine->condition_percentage ?? 100 }}%) · {{ $machine->machine_status ?? 'Beroperasi' }}</div>
        <div><strong>No. Seri / Aset:</strong> {{ $machine->serial_number ?? '-' }} / {{ $machine->asset_number ?? '-' }}</div>
    </div>
    @if($machine->form_name)
        <div><strong>Form Checklist:</strong> {{ $machine->form_name }}</div>
    @endif
    <div style="margin-top: 16px; display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="{{ route('machines.print-qr', $machine) }}" target="_blank" class="button">Cetak Label QR</a>
        <a href="{{ route('machines.qr-svg', $machine) }}" download class="button secondary">Unduh SVG</a>
        @if(auth()->user()->is_admin || auth()->user()->can('checklists.report') || auth()->user()->can('monitoring.view') || auth()->user()->can('inspections.verify'))
            <a href="{{ route('machines.monthly-report', $machine) }}" class="button secondary">Laporan Bulanan (MTC-Fo-001)</a>
        @endif
        @can('ppm.create')
            <a href="{{ route('ppm.create', ['machine_id' => $machine->id]) }}" class="button secondary">Buat Permohonan Perbaikan (PPM)</a>
        @endcan
        @can('pm.scan')
            <a href="{{ route('pm.scan') }}" class="button secondary">Scan Preventive Maintenance (PM)</a>
        @endcan
        @if($machine->image_url)
            <a href="{{ $machine->image_url }}" target="_blank" rel="noopener" class="button secondary">Lihat Gambar Mesin (Google Drive)</a>
        @endif
    </div>
</div>

@if($activeStandby || ($canManageStandby ?? false))
<div class="card">
    <h2>Status Operasional &amp; Standby</h2>
    @if($activeStandby)
        <div class="alert" style="margin-bottom: 12px;">
            @include('partials.icon', ['name' => 'alert'])
            <div>
                <strong>Mesin berstatus STANDBY (SB)</strong>
                @if($activeStandby->isPendingVerification())
                    <span class="badge pending" style="margin-left: 6px;">Menunggu Verifikasi</span>
                @else
                    <span class="badge verified" style="margin-left: 6px;">Terverifikasi</span>
                @endif
                <div style="margin-top: 4px;">
                    Mulai: <strong>{{ $activeStandby->started_on->format('d/m/Y') }}</strong> ·
                    Ditetapkan oleh: <strong>{{ $activeStandby->setter?->name ?? 'Master Data / Sistem' }}</strong>
                </div>
                <div style="margin-top: 4px;">Alasan: {{ $activeStandby->reason }}</div>
            </div>
        </div>
        @if($canManageStandby ?? false)
            <form method="post" action="{{ route('machines.standby.resume', $machine) }}" class="stack">
                @csrf
                <div>
                    <label for="machine-resume-note">Catatan Aktivasi Kembali (Opsional)</label>
                    <input id="machine-resume-note" type="text" name="resume_note" maxlength="1000" placeholder="Contoh: Mesin mulai beroperasi untuk order produksi baru">
                </div>
                <div class="actions">
                    <button type="submit" class="button">Aktifkan Kembali ke Beroperasi</button>
                </div>
            </form>
        @endif
    @elseif(($canManageStandby ?? false) && $machine->active)
        <p class="muted" style="margin-top: 0;">Tandai mesin ini sebagai <strong>Standby (SB)</strong> jika sedang tidak digunakan agar tidak masuk target pemeriksaan harian dan notifikasi pagi.</p>
        <form method="post" action="{{ route('machines.standby.store', $machine) }}" class="stack">
            @csrf
            <div>
                <label for="machine-standby-reason">Alasan Standby <span class="required">*</span></label>
                <textarea id="machine-standby-reason" name="reason" required maxlength="1000" placeholder="Contoh: Tidak ada jadwal produksi / unit cadangan di gudang"></textarea>
            </div>
            <div class="actions">
                <button type="submit" class="button secondary">Tandai Mesin Standby</button>
            </div>
        </form>
    @endif
</div>
@endif

<div class="card">
    <h2>Riwayat Status Standby</h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Periode</th>
                    <th scope="col" role="columnheader">Alasan</th>
                    <th scope="col" role="columnheader">Pelaksana</th>
                    <th scope="col" role="columnheader">Status</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($standbys ?? [] as $sb)
                    <tr role="row">
                        <td data-label="Periode" role="cell"><div>{{ $sb->started_on->format('d/m/Y') }} s/d {{ $sb->ended_on ? $sb->ended_on->format('d/m/Y') : 'Sekarang' }}</div></td>
                        <td data-label="Alasan" role="cell"><div>{{ $sb->reason }}@if($sb->resume_note)<br><small class="muted">Aktif kembali: {{ $sb->resume_note }}</small>@endif</div></td>
                        <td data-label="Pelaksana" role="cell"><div>{{ $sb->setter?->name ?? 'Master Data / Sistem' }}@if($sb->resumer)<br><small class="muted">Diaktifkan oleh: {{ $sb->resumer->name }}</small>@endif</div></td>
                        <td data-label="Status" role="cell"><div><span class="badge {{ $sb->verification_status === 'verified' ? 'verified' : ($sb->verification_status === 'cancelled' ? 'rejected' : 'pending') }}">{{ $sb->statusLabel() }}</span></div></td>
                    </tr>
                @empty
                    <tr role="row"><td colspan="4" role="cell">Belum ada riwayat status standby.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Jadwal pemeriksaan</h2>
    @forelse($machine->schedules()->with('checklist')->get() as $s)
        <p><strong>{{ ['daily'=>'Daily','monthly'=>'Monthly','quarterly'=>'Setiap 3 bulan','semiannual'=>'Setiap 6 bulan'][$s->period] }}</strong> · {{ $s->checklist->name }} · {{ $s->active?'Aktif':'Nonaktif' }} @if($s->period!=='daily')<span class="badge">Pengisian belum diaktifkan</span>@endif</p>
    @empty
        <p>Belum ada jadwal.</p>
    @endforelse
</div>

<div class="card">
    <h2>Riwayat pemeriksaan</h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Tanggal</th>
                    <th scope="col" role="columnheader">Pengisi</th>
                    <th scope="col" role="columnheader">Lokasi saat diperiksa</th>
                    <th scope="col" role="columnheader">Status</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($history as $i)
                    <tr role="row">
                        <td data-label="Tanggal" role="cell"><div><a href="{{ route('inspections.show',$i) }}">{{ $i->inspection_date->format('d/m/Y') }}</a></div></td>
                        <td data-label="Pengisi" role="cell"><div>{{ $i->submitter?->name ?? $i->creator?->name ?? '-' }}</div></td>
                        <td data-label="Lokasi saat diperiksa" role="cell"><div>{{ $i->ownerLocation?->name ?? $i->location?->name ?? $machine->location?->name ?? '-' }}</div></td>
                        <td data-label="Status" role="cell"><div>@include('status',['status'=>$i->status])</div></td>
                    </tr>
                @empty
                    <tr role="row"><td colspan="4" role="cell">Belum ada pemeriksaan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $history->links() }}
</div>

<div class="card">
    <h2>Riwayat perpindahan</h2>
    @forelse($transfers as $t)
        <div class="item">{{ $t->fromLocation?->name ?? '-' }} ke {{ $t->toLocation?->name ?? '-' }} · @include('status',['status'=>$t->status]) <small>{{ $t->updated_at->format('d/m/Y H:i') }}</small><p>{{ $t->reason }}</p></div>
    @empty
        <p>Belum ada perpindahan.</p>
    @endforelse
</div>

@can('ppm.view')
<div class="card">
    <h2>Riwayat Permohonan Perbaikan (PPM)</h2>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">NO. P/P</th>
                    <th scope="col" role="columnheader">Tanggal Rusak</th>
                    <th scope="col" role="columnheader">Urgensi</th>
                    <th scope="col" role="columnheader">Status</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($repairRequests ?? [] as $ppm)
                    <tr role="row">
                        <td data-label="NO. P/P" role="cell"><div><a href="{{ route('ppm.show', $ppm) }}">{{ $ppm->pp_number ?: 'PPM #'.$ppm->id }}</a></div></td>
                        <td data-label="Tanggal Rusak" role="cell"><div>{{ $ppm->broken_at->format('d/m/Y H:i') }}</div></td>
                        <td data-label="Urgensi" role="cell"><div>@include('status', ['status' => $ppm->urgency])</div></td>
                        <td data-label="Status" role="cell"><div>@include('status', ['status' => $ppm->status])</div></td>
                    </tr>
                @empty
                    <tr role="row"><td colspan="4" role="cell">Belum ada riwayat permohonan perbaikan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endcan

@can('pm.view')
@php
    $pmFormsLinked = $machine->pmForms()->where('mstrs_pm_forms.active', true)->orderBy('mstrs_pm_forms.name')->get();
    $pmReportsRecent = $machine->pmReports()->with('pmForm:id,name')->latest('id')->limit(10)->get();
@endphp
<div class="card">
    <h2>Preventive Maintenance (PM Berkala)</h2>
    <p class="muted" style="margin-top: 0;">
        Form PM Terhubung:
        @forelse($pmFormsLinked as $pf)
            <span class="badge normal">{{ $pf->name }}</span>
        @empty
            <span class="badge draft">Belum terhubung</span>
        @endforelse
    </p>
    <div class="table-wrap">
        <table class="responsive-table" role="table">
            <thead>
                <tr>
                    <th>ID Laporan</th>
                    <th>Tanggal</th>
                    <th>Periode</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pmReportsRecent as $pmr)
                    <tr>
                        <td data-label="ID Laporan"><a href="{{ route('pm.show', $pmr) }}"><strong>{{ $pmr->report_code }}</strong></a></td>
                        <td data-label="Tanggal">{{ $pmr->inspection_date?->format('d/m/Y') }}</td>
                        <td data-label="Periode"><span class="badge normal">{{ $pmr->periodLabel() }}</span></td>
                        <td data-label="Status"><span class="badge {{ $pmr->isFinal() ? 'verified' : ($pmr->isRejected() ? 'rejected' : 'pending') }}">{{ $pmr->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4">Belum ada riwayat Preventive Maintenance.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endcan
@endsection
