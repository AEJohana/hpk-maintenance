<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0F2544">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="HPK MTC">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/icon.svg') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/apple-touch-icon.png') }}">
    <title>@yield('title', 'Daily Check') · HPK Maintenance</title>
    <link rel="stylesheet" href="{{ asset('maintenance.css') }}?v={{ filemtime(public_path('maintenance.css')) }}">
    <script src="{{ asset('maintenance.js') }}?v={{ filemtime(public_path('maintenance.js')) }}" defer></script>
</head>
<body>
<div id="js-page-progress" class="page-progress-bar" aria-hidden="true"></div>
<div id="js-action-toast" class="action-feedback-toast" role="status" aria-live="polite" hidden>
    <span class="action-toast-spinner" aria-hidden="true"></span>
    <span class="js-action-toast-text">Memproses...</span>
</div>
<a class="skip-link" href="#main-content">Langsung ke konten</a>

<div id="js-offline-banner" class="offline-banner" role="alert" hidden>
    @include('partials.icon', ['name' => 'alert'])
    <span>Koneksi ke server terputus. Periksa Wi-Fi / LAN pabrik sebelum menyimpan data.</span>
</div>

<div class="app-layout {{ auth()->check() ? 'has-sidebar' : 'no-sidebar' }}">
    @auth
        @php
            $authUser = auth()->user();
            $canReview = $authUser->can('inspections.verify') || $authUser->can('inspections.revise') || $authUser->can('transfers.decide');
            $canAdmin = collect(['locations', 'machines', 'schedules', 'users'])->contains(fn ($m) => $authUser->can($m.'.view'));
            $canConfigReminders = $authUser->is_admin || $authUser->can('schedules.update') || $authUser->can('pm.forms.manage') || $authUser->can('pm.approve');
            $hasMaintenanceGroup = $canReview || $authUser->can('ppm.view') || $authUser->can('pm.view') || $authUser->can('checklists.view');
            $hasAdminGroup = $canAdmin || $canConfigReminders || $authUser->is_admin || $authUser->can('audit.view');
            $canReceivePmNotifications = $authUser->can('pm.scan') || $authUser->can('pm.create') || $authUser->can('pm.examine') || $authUser->can('pm.approve');
        @endphp

        <header class="mobile-header">
            <a class="brand" href="{{ route('home') }}" aria-label="HPK Maintenance, beranda">
                <span class="logo" aria-hidden="true">H</span>
                <span class="brand-copy"><strong>HPK <span>Maintenance</span></strong></span>
            </a>
            <div class="mobile-header-actions">
                <button type="button" class="appbar-icon-btn js-pwa-install" aria-label="Pasang aplikasi" title="Pasang aplikasi" hidden>
                    @include('partials.icon', ['name' => 'install'])
                    <span class="appbar-btn-text">Pasang</span>
                </button>
                <button type="button" class="appbar-icon-btn js-fullscreen-toggle" aria-label="Mode layar penuh" title="Mode layar penuh" aria-pressed="false" hidden>
                    @include('partials.icon', ['name' => 'fullscreen'])
                </button>
                <button type="button" class="menu-toggle appbar-menu-btn" aria-controls="primary-navigation" aria-expanded="false">
                    @include('partials.icon', ['name' => 'menu'])<span>Menu</span>
                </button>
            </div>
        </header>

        <div id="mobile-nav-backdrop" class="mobile-backdrop" hidden></div>

        <aside class="site-sidebar" id="primary-navigation" aria-label="Navigasi utama">
            <div class="sheet-handle" aria-hidden="true"><span></span></div>

            <div class="sidebar-brand">
                <a class="brand" href="{{ route('home') }}" aria-label="HPK Maintenance, beranda">
                    <span class="logo" aria-hidden="true">H</span>
                    <span class="brand-copy"><strong>HPK <span>Maintenance</span></strong><small>PT Hydraxle Perkasa</small></span>
                </a>
                <button type="button" class="sidebar-collapse-btn" aria-expanded="true" aria-label="Ciutkan navigasi" title="Ciutkan navigasi">
                    @include('partials.icon', ['name' => 'collapse'])
                </button>
            </div>

            <div class="sidebar-account">
                <span class="avatar" aria-hidden="true">{{ mb_substr($authUser->name, 0, 1) }}</span>
                <div class="account-info">
                    <strong>{{ $authUser->name }}</strong>
                    @php
                        $sidebarLocSummary = $authUser->relationLoaded('locations')
                            ? $authUser->assignedLocationSummary(2)
                            : ($authUser->location?->name ?? '');
                    @endphp
                    <small>{{ $authUser->is_admin ? 'Administrator' : ($authUser->position ?: 'Pengguna') }}{{ $sidebarLocSummary !== '' ? ' · '.$sidebarLocSummary : '' }}</small>
                </div>
            </div>

            <nav class="sidebar-nav">
                <div class="sidebar-group-label">Operasional</div>
                <a href="{{ route('home') }}" title="Modul Saya" @if(request()->routeIs('home')) aria-current="page" @endif>
                    @include('partials.icon', ['name' => 'home'])<span class="nav-label">Modul Saya</span>
                </a>
                @if($authUser->location_id || $authUser->is_admin || $authUser->hasModule('daily'))
                    <a href="{{ route('my-assets') }}" title="Aset Line Saya" @if(request()->routeIs('my-assets')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'machines'])<span class="nav-label">Aset Line Saya</span>
                    </a>
                @endif
                @can('inspections.scan')
                    <a href="{{ route('daily') }}" title="Pemeriksaan Harian" @if(request()->routeIs('daily', 'inspections.*')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'daily'])<span class="nav-label">Pemeriksaan Harian</span>
                    </a>
                @endcan
                @can('monitoring.view')
                    <a href="{{ route('dashboard') }}" title="Monitoring Mesin" @if(request()->routeIs('dashboard', 'machines.show') && !request()->routeIs('my-assets')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'monitoring'])<span class="nav-label">Monitoring Mesin</span>
                    </a>
                @endcan

                @if($hasMaintenanceGroup)
                    <div class="sidebar-group-label">Maintenance</div>
                @endif
                @if($canReview)
                    <a href="{{ route('reviews') }}" title="Verifikasi" @if(request()->routeIs('reviews') || (request()->routeIs('inspections.*') && !$authUser->can('inspections.scan'))) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'verification'])<span class="nav-label">Verifikasi</span>
                        @php
                            $navReviewCount = 0;
                            if ($authUser->can('transfers.decide')) {
                                $navReviewCount += isset($pendingTransfers)
                                    ? (int) $pendingTransfers
                                    : \App\Services\Access::scope(\App\Models\TransferRequest::query())->where('status', 'pending')->count();
                            }
                            if ($authUser->can('inspections.verify')) {
                                $navReviewCount += \App\Services\Access::scope(\App\Models\MachineStandby::query())->where('verification_status', \App\Models\MachineStandby::STATUS_PENDING)->count();
                            }
                        @endphp
                        @if($navReviewCount)
                            <span class="badge nav-badge-amber" aria-label="{{ $navReviewCount }} item menunggu verifikasi">{{ $navReviewCount }}</span>
                        @endif
                    </a>
                @endif
                @can('ppm.view')
                    <a href="{{ route('ppm.index') }}" title="Permohonan Perbaikan (PPM)" @if(request()->routeIs('ppm.*')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'ppm'])<span class="nav-label">Permohonan Perbaikan</span>
                        @php $navPendingPpm = \App\Models\RepairRequest::pendingActionCountFor($authUser); @endphp
                        <span class="badge nav-badge-amber js-ppm-nav-badge" aria-label="{{ $navPendingPpm }} PPM menunggu tindakan" @if(!$navPendingPpm) hidden @endif>{{ $navPendingPpm }}</span>
                    </a>
                @endcan
                @can('pm.view')
                    <a href="{{ route('pm.index') }}" title="Preventive Maintenance (PM)" @if(request()->routeIs('pm.index', 'pm.scan', 'pm.show')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'pm'])<span class="nav-label">Preventive Maintenance</span>
                        @php
                            $navPendingPm = 0;
                            if (request()->routeIs('pm.index') && isset($stats) && is_array($stats) && array_key_exists('waiting_examination', $stats)) {
                                if ($authUser->can('pm.examine')) {
                                    $navPendingPm += (int) ($stats['waiting_examination'] ?? 0);
                                }
                                if ($authUser->can('pm.approve')) {
                                    $navPendingPm += (int) ($stats['waiting_approval'] ?? 0);
                                }
                            } elseif (request()->routeIs('home', 'pm.*')) {
                                $navPendingPm = \App\Models\PmReport::pendingActionCountFor($authUser);
                            }
                        @endphp
                        <span class="badge nav-badge-amber js-pm-nav-badge" aria-label="{{ $navPendingPm }} notifikasi PM" @if(!$navPendingPm) hidden @endif>{{ $navPendingPm }}</span>
                    </a>
                    <a href="{{ route('pm.schedules.index') }}" title="Jadwal PM (4 Minggu)" @if(request()->routeIs('pm.schedules.*')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'pm'])<span class="nav-label">Jadwal PM (4 Minggu)</span>
                    </a>
                @endcan
                @if($authUser->can('pm.forms.manage') || $authUser->can('pm.templates.manage'))
                    <a href="{{ $authUser->can('pm.forms.manage') ? route('pm.forms.index') : route('pm.templates.index') }}" title="Form &amp; Template PM" @if(request()->routeIs('pm.forms.*', 'pm.templates.*')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'pm_templates'])<span class="nav-label">Form &amp; Template PM</span>
                    </a>
                @endif
                @can('checklists.view')
                    <a href="{{ route('checksheets.index') }}" title="Custom Checksheet" @if(request()->routeIs('checksheets.*', 'machines.monthly-report*')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'daily_checksheets'])<span class="nav-label">Custom Checksheet</span>
                    </a>
                @endcan

                @if($hasAdminGroup)
                    <div class="sidebar-group-label">Pengaturan</div>
                @endif
                @if($canAdmin)
                    <a href="{{ route('admin') }}" title="Administrasi" @if(request()->routeIs('admin') && request('tab') !== 'users') aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'master'])<span class="nav-label">Administrasi</span>
                    </a>
                @endif
                @if($canConfigReminders)
                    <a href="{{ route('admin.reminders.edit') }}" title="Pengingat &amp; Notifikasi" @if(request()->routeIs('admin.reminders.*')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'bell'])<span class="nav-label">Pengingat &amp; Notifikasi</span>
                    </a>
                @endif
                @if($authUser->is_admin)
                    <a href="{{ route('access') }}" title="Akun & Akses Modul" @if(request()->routeIs('access') || (request()->routeIs('admin') && request('tab') === 'users')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'users'])<span class="nav-label">Akun &amp; Akses Modul</span>
                    </a>
                @endif
                @can('audit.view')
                    <a href="{{ route('audit') }}" title="Audit Aktivitas" @if(request()->routeIs('audit')) aria-current="page" @endif>
                        @include('partials.icon', ['name' => 'audit'])<span class="nav-label">Audit</span>
                    </a>
                @endcan
            </nav>

            <div class="sidebar-footer">
                <button type="button" class="sidebar-install-btn js-pwa-install" title="Pasang Aplikasi ke Perangkat" hidden>
                    @include('partials.icon', ['name' => 'install'])<span class="nav-label">Pasang Aplikasi</span>
                </button>
                <form method="post" action="{{ route('logout') }}" id="js-logout-form" data-confirm-logout="1">
                    @csrf
                    <button type="submit" class="logout-btn" title="Keluar">
                        @include('partials.icon', ['name' => 'logout'])<span class="nav-label">Keluar</span>
                    </button>
                </form>
            </div>
        </aside>

        <div id="js-logout-modal" class="confirm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="logout-modal-title" hidden>
            <div class="confirm-modal-card">
                <div class="confirm-modal-head">
                    <span class="confirm-modal-icon" aria-hidden="true">@include('partials.icon', ['name' => 'logout'])</span>
                    <div>
                        <h2 id="logout-modal-title">Konfirmasi Keluar</h2>
                        <p class="muted">Apakah Anda yakin ingin keluar dari akun <strong>{{ $authUser->name }}</strong>? Pastikan perubahan Anda sudah tersimpan.</p>
                    </div>
                </div>
                <div class="confirm-modal-actions">
                    <button type="button" class="button secondary js-logout-cancel">Batal</button>
                    <button type="button" class="button btn-deactivate js-logout-confirm">Ya, Keluar</button>
                </div>
            </div>
        </div>

        <nav class="mobile-bottom-nav" aria-label="Navigasi cepat">
            <a class="mobile-bottom-item" href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>
                @include('partials.icon', ['name' => 'home'])<span>Beranda</span>
            </a>
            @if($authUser->can('inspections.scan'))
                <a class="mobile-bottom-item mobile-bottom-scan" href="{{ route('daily') }}" @if(request()->routeIs('daily', 'inspections.*')) aria-current="page" @endif>
                    @include('partials.icon', ['name' => 'daily'])<span>Scan QR</span>
                </a>
            @elseif($authUser->can('monitoring.view'))
                <a class="mobile-bottom-item" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                    @include('partials.icon', ['name' => 'monitoring'])<span>Monitoring</span>
                </a>
            @endif
            @if($authUser->can('ppm.view'))
                <a class="mobile-bottom-item" href="{{ route('ppm.index') }}" @if(request()->routeIs('ppm.*')) aria-current="page" @endif>
                    @include('partials.icon', ['name' => 'ppm'])<span>PPM</span>
                </a>
            @elseif($authUser->can('checklists.view'))
                <a class="mobile-bottom-item" href="{{ route('checksheets.index') }}" @if(request()->routeIs('checksheets.*')) aria-current="page" @endif>
                    @include('partials.icon', ['name' => 'daily_checksheets'])<span>Checksheet</span>
                </a>
            @elseif($authUser->location_id || $authUser->is_admin || $authUser->hasModule('daily'))
                <a class="mobile-bottom-item" href="{{ route('my-assets') }}" @if(request()->routeIs('my-assets')) aria-current="page" @endif>
                    @include('partials.icon', ['name' => 'machines'])<span>Aset Saya</span>
                </a>
            @endif
            <button type="button" class="mobile-bottom-item js-mobile-menu-trigger" aria-controls="primary-navigation" aria-expanded="false">
                @include('partials.icon', ['name' => 'menu'])<span>Menu</span>
            </button>
        </nav>
    @endauth

    <div class="content-wrapper">
        <main id="main-content" tabindex="-1">
            @auth
                @if(auth()->user()->can('inspections.scan') && auth()->user()->hasAssignedLocations())
                    <section
                        id="js-daily-reminder-banner"
                        class="daily-reminder-banner"
                        role="region"
                        aria-label="Pengingat pemeriksaan harian"
                        aria-live="polite"
                        data-endpoint="{{ route('reminders.status') }}"
                        data-user-id="{{ auth()->id() }}"
                        hidden
                    >
                        <div class="daily-reminder-icon" aria-hidden="true">
                            @include('partials.icon', ['name' => 'bell'])
                        </div>
                        <div class="daily-reminder-body">
                            <div class="daily-reminder-head">
                                <strong class="js-reminder-title">Pengingat Pemeriksaan Harian</strong>
                                <span class="badge nav-badge-amber js-reminder-scope" hidden></span>
                            </div>
                            <p class="js-reminder-message"></p>
                            <div class="daily-reminder-actions">
                                <a href="{{ route('daily') }}" class="btn btn-sm js-reminder-scan-link">Scan QR Sekarang</a>
                                <a href="{{ route('my-assets', ['status' => 'pending']) }}" class="btn secondary btn-sm js-reminder-assets-link">Lihat Mesin Belum Dicek</a>
                                <button type="button" class="btn secondary btn-sm js-enable-browser-notification" hidden>Aktifkan Notifikasi HP/Browser</button>
                                <button type="button" class="btn secondary btn-sm js-reminder-snooze">Ingatkan 30 Menit Lagi</button>
                            </div>
                        </div>
                    </section>
                @endif
                @if(auth()->user()->can('ppm.view'))
                    <section
                        id="js-ppm-notification-banner"
                        class="ppm-notification-banner"
                        role="region"
                        aria-label="Notifikasi permohonan perbaikan mesin"
                        aria-live="polite"
                        data-endpoint="{{ route('ppm.notifications.status') }}"
                        data-user-id="{{ auth()->id() }}"
                        hidden
                    >
                        <div class="ppm-notification-icon" aria-hidden="true">
                            @include('partials.icon', ['name' => 'ppm'])
                        </div>
                        <div class="ppm-notification-body">
                            <div class="ppm-notification-head">
                                <strong class="js-ppm-notif-title">PPM Menunggu Tindakan</strong>
                                <span class="badge js-ppm-notif-urgent" hidden>Mendesak</span>
                            </div>
                            <p class="js-ppm-notif-message"></p>
                            <div class="ppm-notification-chips js-ppm-notif-chips" hidden></div>
                            <div class="daily-reminder-actions">
                                <a href="{{ route('ppm.index') }}" class="btn btn-sm js-ppm-notif-primary-link">Buka PPM</a>
                                <button type="button" class="btn secondary btn-sm js-enable-browser-notification" hidden>Aktifkan Notifikasi HP/Browser</button>
                                <button type="button" class="btn secondary btn-sm js-ppm-notif-snooze">Ingatkan Nanti</button>
                            </div>
                        </div>
                    </section>
                @endif
                @if($canReceivePmNotifications)
                    <section
                        id="js-pm-notification-banner"
                        class="pm-notification-banner"
                        role="region"
                        aria-label="Notifikasi Preventive Maintenance"
                        aria-live="polite"
                        data-endpoint="{{ route('pm.notifications.status') }}"
                        data-user-id="{{ auth()->id() }}"
                        hidden
                    >
                        <div class="pm-notification-icon" aria-hidden="true">
                            @include('partials.icon', ['name' => 'pm'])
                        </div>
                        <div class="pm-notification-body">
                            <div class="pm-notification-head">
                                <strong class="js-pm-notif-title">Pengingat Preventive Maintenance</strong>
                                <span class="badge js-pm-notif-urgent" hidden>Terlambat</span>
                            </div>
                            <p class="js-pm-notif-message"></p>
                            <div class="pm-notification-chips js-pm-notif-chips" hidden></div>
                            <div class="daily-reminder-actions">
                                <a href="{{ route('pm.schedules.index') }}" class="btn btn-sm js-pm-notif-primary-link">Buka Jadwal PM</a>
                                @if(auth()->user()->can('pm.scan'))
                                    <a href="{{ route('pm.scan') }}" class="btn secondary btn-sm js-pm-notif-scan-link" hidden>Scan QR PM</a>
                                @endif
                                <button type="button" class="btn secondary btn-sm js-enable-browser-notification" hidden>Aktifkan Notifikasi HP/Browser</button>
                                <button type="button" class="btn secondary btn-sm js-pm-notif-snooze">Ingatkan Nanti</button>
                            </div>
                        </div>
                    </section>
                @endif
            @endauth
            @if(session('success'))
                <div class="alert success alert-animated" role="status">
                    @include('partials.icon', ['name' => 'verification'])
                    <div>{{ session('success') }}</div>
                    <button type="button" class="alert-dismiss-btn js-dismiss-alert" aria-label="Tutup pemberitahuan">&times;</button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert error alert-animated" role="alert">
                    @include('partials.icon', ['name' => 'alert'])
                    <div>
                        <strong>Periksa kembali isian Anda.</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <button type="button" class="alert-dismiss-btn js-dismiss-alert" aria-label="Tutup pemberitahuan">&times;</button>
                </div>
            @endif
            @yield('content')
        </main>
        <footer class="site-footer">
            <span>HPK Maintenance · PT Hydraxle Perkasa</span>
            <span>Sistem pemeriksaan harian mesin &amp; PPM</span>
        </footer>
    </div>
</div>

@stack('scripts')
</body>
</html>
