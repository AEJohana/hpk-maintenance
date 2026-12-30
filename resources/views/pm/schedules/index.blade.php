@extends('layout')
@section('title', 'Jadwal Preventive Maintenance (4 Minggu)')
@section('content')

<div class="heading">
    <div>
        <h1>Jadwal Preventive Maintenance (4 Minggu)</h1>
        <p class="muted">Pengelompokan jadwal PM per Minggu 1-4 dalam 1 bulan. Jadwal bergeser otomatis (floating) saat laporan PM disubmit oleh teknisi.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.index') }}">Laporan &amp; Approval PM</a>
        @if($canConfigReminder)
            <a class="button secondary" href="{{ route('admin.reminders.edit') }}">Pengaturan Notifikasi</a>
        @endif
        @if($canScan)
            <a class="button" href="{{ route('pm.scan') }}">+ Scan QR PM</a>
        @endif
    </div>
</div>

<div class="stats" style="margin-bottom: 18px;">
    <a class="stat stat-link" href="{{ route('pm.schedules.index', ['month' => $monthStr, 'status' => 'overdue']) }}" @if($stats['overdue'] > 0) style="border-color: var(--ng-border); background: var(--ng-soft);" @endif>
        <span class="muted">Terlambat</span>
        <strong @if($stats['overdue'] > 0) style="color: var(--ng);" @endif>{{ $stats['overdue'] }}</strong>
        <span class="muted">Lewat jatuh tempo</span>
    </a>
    <a class="stat stat-link" href="{{ route('pm.schedules.index', ['month' => $monthStr, 'status' => 'due_today']) }}">
        <span class="muted">Jatuh Tempo Hari Ini</span>
        <strong>{{ $stats['due_today'] }}</strong>
        <span class="muted">{{ $today->format('d/m/Y') }}</span>
    </a>
    <a class="stat stat-link" href="{{ route('pm.schedules.index', ['month' => $monthStr, 'status' => 'upcoming']) }}">
        <span class="muted">Akan Datang (H-{{ $leadDays }})</span>
        <strong>{{ $stats['upcoming'] }}</strong>
        <span class="muted">Dalam {{ $leadDays }} hari ke depan</span>
    </a>
    <a class="stat stat-link" href="{{ route('pm.schedules.index', ['month' => $monthStr]) }}">
        <span class="muted">Jadwal {{ $monthLabel }}</span>
        <strong>{{ $stats['month_total'] }}</strong>
        <span class="muted">Total di 4 minggu bulan ini</span>
    </a>
    <div class="stat">
        <span class="muted">Belum Terjadwal</span>
        <strong>{{ $stats['unscheduled'] }}</strong>
        <span class="muted">Relasi mesin-form belum diatur</span>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <div class="pm-month-nav">
        <div class="pm-month-nav-controls">
            <a class="button secondary btn-sm" href="{{ route('pm.schedules.index', array_filter(array_merge($filters, ['month' => $prevMonth]))) }}">&larr; Bulan Sebelumnya</a>
            <strong class="pm-month-title">{{ $monthLabel }}</strong>
            <a class="button secondary btn-sm" href="{{ route('pm.schedules.index', array_filter(array_merge($filters, ['month' => $nextMonth]))) }}">Bulan Berikutnya &rarr;</a>
            @if(!$isCurrentMonth)
                <a class="button secondary btn-sm" href="{{ route('pm.schedules.index', array_filter(array_merge($filters, ['month' => $currentMonthStr]))) }}">Bulan Ini</a>
            @endif
        </div>
        <div class="muted" style="font-size: 13px;">
            Pengingat H-{{ $leadDays }} {{ $setting->pm_enabled ? 'Aktif' : 'Nonaktif' }}
            @if($currentWeekOfMonth)
                · Saat ini: <strong>Minggu {{ $currentWeekOfMonth }}</strong>
            @endif
        </div>
    </div>

    <form method="get" action="{{ route('pm.schedules.index') }}" class="filter-bar" style="margin-top: 12px;">
        <div class="filter-group">
            <label for="pms-month">Bulan</label>
            <input id="pms-month" type="month" name="month" value="{{ $monthStr }}" onchange="this.form.submit()">
        </div>
        <div class="filter-group">
            <label for="pms-form">Form PM</label>
            <select id="pms-form" name="pm_form_id" onchange="this.form.submit()">
                <option value="">Semua Form PM</option>
                @foreach($forms as $f)
                    <option value="{{ $f->id }}" @selected((string) ($filters['pm_form_id'] ?? '') === (string) $f->id)>{{ $f->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pms-period">Periode</label>
            <select id="pms-period" name="period" onchange="this.form.submit()">
                <option value="">Semua Periode</option>
                @foreach($periods as $pk => $pl)
                    <option value="{{ $pk }}" @selected(($filters['period'] ?? '') === $pk)>{{ $pl }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pms-location">Lokasi</label>
            <select id="pms-location" name="location_id" onchange="this.form.submit()">
                <option value="">Semua Lokasi</option>
                @foreach($locations as $loc)
                    <option value="{{ $loc->id }}" @selected((string) ($filters['location_id'] ?? '') === (string) $loc->id)>{{ $loc->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group">
            <label for="pms-status">Status</label>
            <select id="pms-status" name="status" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                @foreach($statusLabels as $sk => $sl)
                    <option value="{{ $sk }}" @selected(($filters['status'] ?? '') === $sk)>{{ $sl }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-group filter-search">
            <label for="pms-q">Pencarian</label>
            <div class="search-input-wrap">
                <input id="pms-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari kode/nama mesin, lokasi, form, catatan...">
                <button type="submit" class="secondary">Cari</button>
                @if(array_filter(collect($filters)->except('month')->all()))
                    <a href="{{ route('pm.schedules.index', ['month' => $monthStr]) }}" class="button secondary">Reset</a>
                @endif
            </div>
        </div>
        @if($canManage)
            <div class="filter-group" style="justify-content: flex-end;">
                <label style="display: inline-flex; align-items: center; gap: 6px; font-weight: 500; margin-top: 22px;">
                    <input type="checkbox" name="show_inactive" value="1" @checked(!empty($filters['show_inactive'])) onchange="this.form.submit()">
                    <span>Tampilkan nonaktif</span>
                </label>
            </div>
        @endif
    </form>

    <div class="pm-week-grid" aria-label="Ringkasan 4 minggu bulan {{ $monthLabel }}">
        @foreach($weeks as $wNum => $w)
            @php
                $wCount = $w['items']->count();
                $wOverdue = $w['items']->filter(fn ($s) => $s->active && $s->statusFor($today, $leadDays) === \App\Models\PmSchedule::STATUS_OVERDUE)->count();
                $wDueToday = $w['items']->filter(fn ($s) => $s->active && $s->statusFor($today, $leadDays) === \App\Models\PmSchedule::STATUS_DUE_TODAY)->count();
                $wUpcoming = $w['items']->filter(fn ($s) => $s->active && $s->statusFor($today, $leadDays) === \App\Models\PmSchedule::STATUS_UPCOMING)->count();
            @endphp
            <a href="#week-{{ $wNum }}" class="pm-week-card {{ $w['is_current'] ? 'is-current' : '' }}">
                <div class="pm-week-card-head">
                    <strong>Minggu {{ $wNum }}</strong>
                    @if($w['is_current'])
                        <span class="badge verified">Minggu Ini</span>
                    @endif
                </div>
                <div class="muted" style="font-size: 12px;">Tgl {{ $w['start_day'] }}-{{ $w['end_day'] }} {{ $monthLabel }}</div>
                <div class="pm-week-card-count">{{ $wCount }} <span>mesin</span></div>
                <div class="pm-week-card-tags">
                    @if($wOverdue > 0)
                        <span class="badge rejected">{{ $wOverdue }} terlambat</span>
                    @endif
                    @if($wDueToday > 0)
                        <span class="badge nav-badge-amber">{{ $wDueToday }} hari ini</span>
                    @endif
                    @if($wUpcoming > 0)
                        <span class="badge normal">{{ $wUpcoming }} H-{{ $leadDays }}</span>
                    @endif
                    @if($wOverdue === 0 && $wDueToday === 0 && $wUpcoming === 0)
                        <span class="muted" style="font-size: 12px;">{{ $wCount > 0 ? 'Terjadwal aman' : 'Belum ada jadwal' }}</span>
                    @endif
                </div>
            </a>
        @endforeach
    </div>
</div>

@if($canManage)
    <div class="pm-manage-grid" style="margin-bottom: 18px;">
        <details class="card pm-tool-details">
            <summary class="pm-tool-summary">
                <strong>Atur Jadwal Massal &amp; Distribusi 4 Minggu</strong>
                <span class="muted">Bagi rata mesin pada 1 Form PM ke Minggu 1-4 atau tetapkan tanggal/minggu tertentu</span>
            </summary>
            <form method="post" action="{{ route('pm.schedules.bulk') }}" style="margin-top: 14px;">
                @csrf
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px;">
                    <div class="field">
                        <label for="bulk-form">Form PM</label>
                        <select id="bulk-form" name="pm_form_id" required>
                            <option value="">-- Pilih Form PM --</option>
                            @foreach($forms as $f)
                                <option value="{{ $f->id }}" @selected(old('pm_form_id') == $f->id)>
                                    {{ $f->name }} ({{ $f->active_machines_count }} mesin · {{ implode('/', array_map(fn ($p) => config('pm.period_short')[$p] ?? $p, $f->supportedPeriodsList())) }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk-period">Periode PM</label>
                        <select id="bulk-period" name="period" required>
                            @foreach($periods as $pk => $pl)
                                <option value="{{ $pk }}" @selected(old('period', '3_bulan') === $pk)>{{ $pl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk-location">Filter Lokasi (Opsional)</label>
                        <select id="bulk-location" name="location_id">
                            <option value="">Semua Lokasi</option>
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}" @selected(old('location_id') == $loc->id)>{{ $loc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="pm-bulk-mode">Mode Penjadwalan</label>
                        <select id="pm-bulk-mode" name="mode" required>
                            <option value="distribute_4_weeks" @selected(old('mode', 'distribute_4_weeks') === 'distribute_4_weeks')>Bagi Rata ke Minggu 1-4</option>
                            <option value="week_slot" @selected(old('mode') === 'week_slot')>Tetapkan ke 1 Minggu Tertentu</option>
                            <option value="exact_date" @selected(old('mode') === 'exact_date')>Tetapkan ke 1 Tanggal Spesifik</option>
                        </select>
                    </div>
                    <div class="field js-bulk-month-wrap">
                        <label for="bulk-month">Bulan Awal Target</label>
                        <input id="bulk-month" type="month" name="month" value="{{ old('month', $monthStr) }}">
                    </div>
                    <div class="field js-bulk-week-wrap" hidden>
                        <label for="bulk-week">Slot Minggu</label>
                        <select id="bulk-week" name="week">
                            <option value="1" @selected((int) old('week', 1) === 1)>Minggu 1 (Tgl 1-7)</option>
                            <option value="2" @selected((int) old('week') === 2)>Minggu 2 (Tgl 8-14)</option>
                            <option value="3" @selected((int) old('week') === 3)>Minggu 3 (Tgl 15-21)</option>
                            <option value="4" @selected((int) old('week') === 4)>Minggu 4 (Tgl 22-akhir)</option>
                        </select>
                    </div>
                    <div class="field js-bulk-date-wrap" hidden>
                        <label for="bulk-due-date">Tanggal Jatuh Tempo</label>
                        <input id="bulk-due-date" type="date" name="due_date" value="{{ old('due_date', $today->toDateString()) }}">
                    </div>
                    <div class="field">
                        <label for="bulk-notes">Catatan (Opsional)</label>
                        <input id="bulk-notes" type="text" name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="Contoh: Gelombang Q1">
                    </div>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 16px; margin: 12px 0;">
                    <label class="js-bulk-spread-wrap" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 500;">
                        <input type="checkbox" name="spread_across_period" value="1" @checked(old('spread_across_period'))>
                        <span>Sebar rata ke seluruh bulan dalam 1 periode (contoh: 3B dibagi 3 bulan x 4 minggu)</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 500;">
                        <input type="checkbox" name="only_unscheduled" value="1" @checked(old('only_unscheduled'))>
                        <span>Hanya mesin yang belum terjadwal (jangan timpa jadwal eksisting)</span>
                    </label>
                </div>
                <div class="actions">
                    <button type="submit" class="btn">Terapkan Jadwal Massal</button>
                </div>
            </form>
        </details>

        <details class="card pm-tool-details" @if($stats['unscheduled'] > 0 && $stats['month_total'] === 0 && $stats['overdue'] === 0) open @endif>
            <summary class="pm-tool-summary">
                <strong>Auto-Generate Jadwal Awal ({{ $stats['unscheduled'] }} Belum Terjadwal)</strong>
                <span class="muted">Buat otomatis jadwal Minggu 1-4 untuk seluruh relasi mesin &amp; form PM yang belum memiliki jadwal</span>
            </summary>
            <form method="post" action="{{ route('pm.schedules.auto-generate') }}" style="margin-top: 14px;">
                @csrf
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; align-items: end;">
                    <div class="field">
                        <label for="autogen-month">Mulai dari Bulan</label>
                        <input id="autogen-month" type="month" name="month" value="{{ $monthStr }}" required>
                    </div>
                    <div class="field">
                        <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 500;">
                            <input type="checkbox" name="spread_across_period" value="1" checked>
                            <span>Sebar merata sepanjang siklus periode (3B/6B/1T tidak menumpuk di bulan pertama)</span>
                        </label>
                    </div>
                    <div class="actions">
                        <button type="submit" class="btn">Generate Jadwal Awal Sekarang</button>
                    </div>
                </div>
                <p class="muted" style="margin: 8px 0 0; font-size: 12px;">Aman dijalankan berulang kali: jadwal yang sudah ada tidak akan ditimpa.</p>
            </form>
        </details>

        <details class="card pm-tool-details">
            <summary class="pm-tool-summary">
                <strong>Tambah / Ubah 1 Jadwal Mesin</strong>
                <span class="muted">Atur tanggal jatuh tempo untuk satu mesin, form PM, dan periode spesifik</span>
            </summary>
            <form method="post" action="{{ route('pm.schedules.store') }}" style="margin-top: 14px;">
                @csrf
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                    <div class="field">
                        <label for="single-machine">Mesin</label>
                        <select id="single-machine" name="machine_id" required>
                            <option value="">-- Pilih Mesin --</option>
                            @foreach($machines as $m)
                                <option value="{{ $m->id }}" @selected(old('machine_id') == $m->id)>
                                    {{ $m->code }} - {{ $m->name }}{{ $m->location ? ' ('.$m->location->name.')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="single-form">Form PM</label>
                        <select id="single-form" name="pm_form_id" required>
                            <option value="">-- Pilih Form PM --</option>
                            @foreach($forms as $f)
                                <option value="{{ $f->id }}" @selected(old('pm_form_id') == $f->id)>{{ $f->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="single-period">Periode</label>
                        <select id="single-period" name="period" required>
                            @foreach($periods as $pk => $pl)
                                <option value="{{ $pk }}" @selected(old('period', '3_bulan') === $pk)>{{ $pl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="single-due">Tanggal Jatuh Tempo</label>
                        <input id="single-due" type="date" name="next_due_date" value="{{ old('next_due_date', $today->toDateString()) }}" required>
                    </div>
                    <div class="field">
                        <label for="single-notes">Catatan (Opsional)</label>
                        <input id="single-notes" type="text" name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="Catatan penjadwalan">
                    </div>
                </div>
                <div class="actions" style="margin-top: 12px;">
                    <button type="submit" class="btn">Simpan Jadwal Mesin</button>
                </div>
            </form>
        </details>
    </div>
@endif

@if($overdueOutsideMonth->isNotEmpty())
    <div class="card" style="margin-bottom: 18px; border-color: var(--ng-border); border-left: 4px solid var(--ng);">
        <div class="pm-week-section-head">
            <div>
                <h2 style="color: var(--ng); margin: 0;">Jadwal PM Terlambat dari Bulan Lain</h2>
                <p class="muted" style="margin: 2px 0 0; font-size: 13px;">Mesin berikut sudah melewati tanggal jatuh tempo di luar bulan {{ $monthLabel }} dan perlu segera diperiksa.</p>
            </div>
            <span class="badge rejected">{{ $overdueOutsideMonth->count() }} terlambat</span>
        </div>
        <div class="responsive-table" style="margin-top: 12px;">
            <table>
                <thead>
                    <tr>
                        <th>Mesin</th>
                        <th>Lokasi</th>
                        <th>Form PM &amp; Periode</th>
                        <th>Jatuh Tempo</th>
                        <th>PM Terakhir</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($overdueOutsideMonth as $s)
                        @php
                            $daysDiff = $s->daysUntilDue($today);
                            $isStandby = $s->machine ? $s->machine->isStandbyOn($today) : false;
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $s->machine?->code ?? '-' }}</strong>
                                <div class="muted" style="font-size: 12px;">{{ $s->machine?->name ?? '-' }}</div>
                                @if($isStandby)
                                    <span class="badge standby">Standby</span>
                                @endif
                            </td>
                            <td>{{ $s->machine?->location?->name ?? '-' }}</td>
                            <td>
                                <div>{{ $s->pmForm?->name ?? '-' }}</div>
                                <span class="badge normal">{{ config('pm.period_short')[$s->period] ?? $s->period }} · {{ $s->periodLabel() }}</span>
                            </td>
                            <td>
                                <strong>{{ $s->next_due_date?->format('d/m/Y') ?? '-' }}</strong>
                                <div class="muted" style="font-size: 12px;">Minggu {{ $s->weekNumber() }}</div>
                                @if($s->notes)
                                    <div class="muted" style="font-size: 12px;">{{ $s->notes }}</div>
                                @endif
                            </td>
                            <td>
                                @if($s->lastReport)
                                    <a href="{{ route('pm.show', $s->lastReport) }}">{{ $s->lastReport->report_code }}</a>
                                    <div class="muted" style="font-size: 12px;">{{ $s->last_completed_date?->format('d/m/Y') }}</div>
                                @elseif($s->last_completed_date)
                                    {{ $s->last_completed_date->format('d/m/Y') }}
                                @else
                                    <span class="muted">Belum pernah</span>
                                @endif
                            </td>
                            <td><span class="badge rejected">Terlambat {{ abs($daysDiff) }} hari</span></td>
                            <td>
                                <div class="pm-row-actions">
                                    @if($canScan)
                                        <a class="btn btn-xs" href="{{ route('pm.scan') }}">Scan QR</a>
                                    @endif
                                    @if($canManage)
                                        <details class="pm-inline-edit">
                                            <summary class="btn secondary btn-xs">Ubah</summary>
                                            <form method="post" action="{{ route('pm.schedules.update', $s) }}" class="pm-inline-form">
                                                @csrf
                                                <input type="date" name="next_due_date" value="{{ $s->next_due_date?->toDateString() }}" required>
                                                <input type="text" name="notes" value="{{ $s->notes }}" maxlength="500" placeholder="Catatan">
                                                <button type="submit" class="btn btn-xs">Simpan</button>
                                            </form>
                                            <form method="post" action="{{ route('pm.schedules.toggle-active', $s) }}" style="margin-top: 6px;">
                                                @csrf
                                                <button type="submit" class="btn secondary btn-xs">Nonaktifkan</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@foreach($weeks as $wNum => $w)
    <section id="week-{{ $wNum }}" class="card" style="margin-bottom: 16px; @if($w['is_current']) border-color: var(--accent-border); border-left: 4px solid var(--accent); @endif">
        <div class="pm-week-section-head">
            <div>
                <h2 style="margin: 0;">
                    Minggu {{ $wNum }}
                    <span class="muted" style="font-weight: 500; font-size: 14px;">(Tgl {{ $w['start_day'] }}-{{ $w['end_day'] }} {{ $monthLabel }})</span>
                </h2>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                @if($w['is_current'])
                    <span class="badge verified">Minggu Berjalan</span>
                @endif
                <span class="badge normal">{{ $w['items']->count() }} jadwal</span>
            </div>
        </div>

        @if($w['items']->isEmpty())
            <p class="muted" style="margin: 12px 0 0; font-size: 13px;">Tidak ada mesin terjadwal PM pada Minggu {{ $wNum }} bulan {{ $monthLabel }}.</p>
        @else
            <div class="responsive-table" style="margin-top: 12px;">
                <table>
                    <thead>
                        <tr>
                            <th>Mesin</th>
                            <th>Lokasi</th>
                            <th>Form PM &amp; Periode</th>
                            <th>Tanggal Jadwal</th>
                            <th>PM Terakhir</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($w['items'] as $s)
                            @php
                                $st = $s->statusFor($today, $leadDays);
                                $daysDiff = $s->daysUntilDue($today);
                                $isStandby = $s->machine ? $s->machine->isStandbyOn($today) : false;
                            @endphp
                            <tr @if(!$s->active) style="opacity: 0.6;" @endif>
                                <td>
                                    <strong>{{ $s->machine?->code ?? '-' }}</strong>
                                    <div class="muted" style="font-size: 12px;">{{ $s->machine?->name ?? '-' }}</div>
                                    @if($isStandby)
                                        <span class="badge standby">Standby</span>
                                    @endif
                                    @if(!$s->active)
                                        <span class="badge standby">Nonaktif</span>
                                    @endif
                                </td>
                                <td>{{ $s->machine?->location?->name ?? '-' }}</td>
                                <td>
                                    <div>{{ $s->pmForm?->name ?? '-' }}</div>
                                    <span class="badge normal">{{ config('pm.period_short')[$s->period] ?? $s->period }} · {{ $s->periodLabel() }}</span>
                                </td>
                                <td>
                                    <strong>{{ $s->next_due_date?->format('d/m/Y') ?? '-' }}</strong>
                                    @if($s->notes)
                                        <div class="muted" style="font-size: 12px;">{{ $s->notes }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if($s->lastReport)
                                        <a href="{{ route('pm.show', $s->lastReport) }}">{{ $s->lastReport->report_code }}</a>
                                        <div class="muted" style="font-size: 12px;">{{ $s->last_completed_date?->format('d/m/Y') }}</div>
                                    @elseif($s->last_completed_date)
                                        {{ $s->last_completed_date->format('d/m/Y') }}
                                    @else
                                        <span class="muted">Belum pernah</span>
                                    @endif
                                </td>
                                <td>
                                    @if(!$s->active)
                                        <span class="badge standby">Nonaktif</span>
                                    @elseif($st === \App\Models\PmSchedule::STATUS_OVERDUE)
                                        <span class="badge rejected">Terlambat {{ abs($daysDiff) }} hari</span>
                                    @elseif($st === \App\Models\PmSchedule::STATUS_DUE_TODAY)
                                        <span class="badge nav-badge-amber">Jatuh Tempo Hari Ini</span>
                                    @elseif($st === \App\Models\PmSchedule::STATUS_UPCOMING)
                                        <span class="badge verified">H-{{ $daysDiff }}</span>
                                    @else
                                        <span class="badge normal">Terjadwal</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="pm-row-actions">
                                        @if($canScan && $s->active)
                                            <a class="btn btn-xs" href="{{ route('pm.scan') }}">Scan QR</a>
                                        @endif
                                        @if($canManage)
                                            <details class="pm-inline-edit">
                                                <summary class="btn secondary btn-xs">Ubah</summary>
                                                <form method="post" action="{{ route('pm.schedules.update', $s) }}" class="pm-inline-form">
                                                    @csrf
                                                    <input type="date" name="next_due_date" value="{{ $s->next_due_date?->toDateString() }}" required>
                                                    <input type="text" name="notes" value="{{ $s->notes }}" maxlength="500" placeholder="Catatan">
                                                    <button type="submit" class="btn btn-xs">Simpan</button>
                                                </form>
                                                <form method="post" action="{{ route('pm.schedules.toggle-active', $s) }}" style="margin-top: 6px;">
                                                    @csrf
                                                    <button type="submit" class="btn secondary btn-xs">{{ $s->active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                                </form>
                                            </details>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endforeach

@endsection
