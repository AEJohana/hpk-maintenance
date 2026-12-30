@extends('layout')
@section('title', 'Pengingat & Notifikasi')
@section('content')

<div class="heading">
    <div>
        <h1>Pengingat Pemeriksaan Harian &amp; Preventive Maintenance</h1>
        <p class="muted">Atur jadwal notifikasi harian operator produksi serta pengingat jadwal &amp; approval Preventive Maintenance khusus tim Maintenance.</p>
    </div>
    <div class="actions">
        @if(auth()->user()->can('pm.view'))
            <a href="{{ route('pm.schedules.index') }}" class="btn secondary">Jadwal PM (4 Minggu)</a>
        @endif
        <button type="button" class="btn secondary js-test-browser-notification">
            @include('partials.icon', ['name' => 'bell'])
            <span>Uji Notifikasi Browser</span>
        </button>
    </div>
</div>

@if($canEditDaily)
<div class="grid stats" style="margin-bottom: 18px;">
    <div class="stat">
        <span class="label">Status Pengingat</span>
        <strong>{{ $setting->enabled ? 'Aktif' : 'Nonaktif' }}</strong>
        <span class="muted">{{ $setting->start_time }} s/d {{ $setting->end_time }} WIB · tiap {{ $setting->repeat_minutes }} menit</span>
    </div>
    <div class="stat">
        <span class="label">Target Mesin Hari Ini</span>
        <strong>{{ $dueToday->count() }}</strong>
        <span class="muted">Mesin aktif terjadwal harian</span>
    </div>
    <div class="stat">
        <span class="label">Sudah Diperiksa</span>
        <strong>{{ $completedToday }}</strong>
        <span class="muted">Hasil harian sudah dikirim</span>
    </div>
    <div class="stat">
        <span class="label">Belum Selesai</span>
        <strong>{{ $pendingToday }}</strong>
        <span class="muted">Akan diingatkan ke operator line</span>
    </div>
</div>

<div class="card">
    <h2>Konfigurasi Jadwal Pengingat</h2>
    <p class="muted" style="margin-top: 0;">
        Notifikasi akan dikirim ke akun yang memiliki modul <strong>Pemeriksaan Harian</strong> apabila masih ada mesin pada area/lokasi tanggung jawabnya yang belum disubmit pada hari tersebut. Pengingat berhenti otomatis begitu seluruh mesin selesai diperiksa.
    </p>

    <form method="post" action="{{ route('admin.reminders.update') }}">
        @csrf

        <div class="field" style="margin-bottom: 16px;">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $setting->enabled))>
                <span>Aktifkan pengingat pemeriksaan harian otomatis</span>
            </label>
        </div>

        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 16px;">
            <div class="field">
                <label for="reminder-start-time">Jam Mulai Pagi (WIB)</label>
                <input id="reminder-start-time" type="time" name="start_time" value="{{ old('start_time', $setting->start_time) }}" required>
            </div>
            <div class="field">
                <label for="reminder-end-time">Jam Berakhir (WIB)</label>
                <input id="reminder-end-time" type="time" name="end_time" value="{{ old('end_time', $setting->end_time) }}" required>
            </div>
            <div class="field">
                <label for="reminder-repeat-minutes">Ulang Setiap (Menit)</label>
                <input id="reminder-repeat-minutes" type="number" name="repeat_minutes" min="5" max="240" step="5" value="{{ old('repeat_minutes', $setting->repeat_minutes) }}" required>
                <div class="reminder-preset-row" style="margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px;">
                    @foreach($repeatPresets as $preset)
                        <button type="button" class="btn secondary btn-xs js-repeat-preset" data-minutes="{{ $preset }}">
                            {{ $preset === 60 ? '1 jam (60m)' : ($preset === 120 ? '2 jam (120m)' : $preset.' menit') }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="field" style="margin-bottom: 16px;">
            <label>Hari Aktif Pengingat</label>
            @php($selectedDays = array_map('intval', (array) old('weekdays', $setting->activeWeekdays())))
            <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 6px;">
                @foreach($weekdayLabels as $dayNum => $dayName)
                    <label style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid var(--line); border-radius: var(--radius-md); background: var(--surface);">
                        <input type="checkbox" name="weekdays[]" value="{{ $dayNum }}" @checked(in_array($dayNum, $selectedDays, true))>
                        <span>{{ $dayName }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="field" style="margin-bottom: 16px;">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <input type="checkbox" name="sound_enabled" value="1" @checked(old('sound_enabled', $setting->sound_enabled))>
                <span>Putar bunyi pengingat ringan saat notifikasi muncul di aplikasi</span>
            </label>
        </div>

        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-bottom: 16px;">
            <div class="field">
                <label for="reminder-title">Judul Notifikasi</label>
                <input id="reminder-title" type="text" name="title" maxlength="120" value="{{ old('title', $setting->title) }}" required>
            </div>
            <div class="field">
                <label for="reminder-message">Pesan Tambahan (Opsional)</label>
                <input id="reminder-message" type="text" name="message" maxlength="500" value="{{ old('message', $setting->message) }}" placeholder="Contoh: Harap lakukan pemeriksaan sebelum mesin beroperasi.">
            </div>
        </div>

        <div class="actions">
            <button type="submit" class="btn">Simpan Pengaturan Pengingat</button>
        </div>
    </form>
</div>
@endif

@if($canEditPm)
<div class="card" style="margin-top: 16px;">
    <div class="admin-toolbar" style="margin-bottom: 10px;">
        <div>
            <h2>Pengingat &amp; Notifikasi Preventive Maintenance (PM)</h2>
            <p class="muted" style="margin: 0; font-size: 13px;">
                Khusus tim Maintenance: teknisi (<code>pm_input</code>) menerima pengingat jadwal jatuh tempo (H-{{ $setting->pm_lead_days ?? 7 }}), sedangkan Pemeriksa &amp; Penyetuju menerima notifikasi antrean Approval PM. Operator produksi tidak menerima notifikasi PM.
            </p>
        </div>
        @if(auth()->user()->can('pm.view'))
            <a href="{{ route('pm.schedules.index') }}" class="btn secondary btn-sm">Buka Jadwal PM (4 Minggu)</a>
        @endif
    </div>

    <div class="grid stats" style="margin-bottom: 16px;">
        <div class="stat">
            <span class="label">PM Terlambat</span>
            <strong @if($pmStats['overdue'] > 0) style="color: var(--ng);" @endif>{{ $pmStats['overdue'] }}</strong>
            <span class="muted">Melewati jadwal jatuh tempo</span>
        </div>
        <div class="stat">
            <span class="label">Jatuh Tempo Hari Ini</span>
            <strong>{{ $pmStats['due_today'] }}</strong>
            <span class="muted">Target dikerjakan hari ini</span>
        </div>
        <div class="stat">
            <span class="label">Akan Datang (H-{{ $setting->pm_lead_days ?? 7 }})</span>
            <strong>{{ $pmStats['upcoming'] }}</strong>
            <span class="muted">Dalam jendela pengingat</span>
        </div>
        <div class="stat">
            <span class="label">Antrean Approval PM</span>
            <strong>{{ $pmStats['waiting_examination'] + $pmStats['waiting_approval'] }}</strong>
            <span class="muted">{{ $pmStats['waiting_examination'] }} Pemeriksaan · {{ $pmStats['waiting_approval'] }} Persetujuan</span>
        </div>
    </div>

    <form method="post" action="{{ route('admin.reminders.pm.update') }}">
        @csrf

        <div class="field" style="margin-bottom: 14px;">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <input type="checkbox" name="pm_enabled" value="1" @checked(old('pm_enabled', $setting->pm_enabled ?? true))>
                <span>Aktifkan pengingat jadwal Preventive Maintenance otomatis</span>
            </label>
        </div>

        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 16px;">
            <div class="field">
                <label for="pm-lead-days">Ingatkan Mulai H-N Sebelum Jatuh Tempo (Hari)</label>
                <input id="pm-lead-days" type="number" name="pm_lead_days" min="1" max="30" value="{{ old('pm_lead_days', $setting->pm_lead_days ?? 7) }}" required>
                <div class="reminder-preset-row" style="margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px;">
                    @foreach($pmLeadPresets as $presetDay)
                        <button type="button" class="btn secondary btn-xs js-pm-lead-preset" data-days="{{ $presetDay }}">
                            H-{{ $presetDay }} ({{ $presetDay }} hari)
                        </button>
                    @endforeach
                </div>
            </div>
            <div class="field">
                <label for="pm-repeat-minutes">Ulang Notifikasi PM Setiap (Menit)</label>
                <input id="pm-repeat-minutes" type="number" name="pm_repeat_minutes" min="5" max="240" step="5" value="{{ old('pm_repeat_minutes', $setting->pm_repeat_minutes ?? 60) }}" required>
                <div class="reminder-preset-row" style="margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px;">
                    @foreach($pmRepeatPresets as $presetMin)
                        <button type="button" class="btn secondary btn-xs js-pm-repeat-preset" data-minutes="{{ $presetMin }}">
                            {{ $presetMin === 60 ? '1 jam (60m)' : ($presetMin === 120 ? '2 jam (120m)' : $presetMin.' menit') }}
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="field" style="margin-bottom: 12px;">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <input type="checkbox" name="pm_notify_approval" value="1" @checked(old('pm_notify_approval', $setting->pm_notify_approval ?? true))>
                <span>Aktifkan notifikasi antrean Approval PM (Tahap 1 Pemeriksaan &amp; Tahap 2 Persetujuan)</span>
            </label>
        </div>

        <div class="field" style="margin-bottom: 16px;">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <input type="checkbox" name="pm_sound_enabled" value="1" @checked(old('pm_sound_enabled', $setting->pm_sound_enabled ?? true))>
                <span>Putar bunyi pengingat ringan saat notifikasi PM muncul di aplikasi</span>
            </label>
        </div>

        <div class="actions">
            <button type="submit" class="btn">Simpan Pengaturan Notifikasi PM</button>
        </div>
    </form>
</div>
@endif

<div class="card" style="margin-top: 16px;">
    <h2>Status Izin Notifikasi Perangkat Ini</h2>
    <p class="muted" id="js-reminder-permission-status" style="margin-top: 0;">Memeriksa status izin notifikasi browser...</p>
    <div class="actions">
        <button type="button" class="btn secondary js-enable-browser-notification">Aktifkan Notifikasi Browser / HP</button>
    </div>
</div>

@endsection
