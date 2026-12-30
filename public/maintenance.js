(() => {
    const layout = document.querySelector('.app-layout');
    const navigation = document.getElementById('primary-navigation');
    const backdrop = document.getElementById('mobile-nav-backdrop');
    const toggles = Array.from(document.querySelectorAll('.menu-toggle, .js-mobile-menu-trigger'));
    const collapseBtn = document.querySelector('.sidebar-collapse-btn');
    const installBtns = Array.from(document.querySelectorAll('.js-pwa-install'));
    const fullscreenBtns = Array.from(document.querySelectorAll('.js-fullscreen-toggle'));
    const offlineBanner = document.getElementById('js-offline-banner');
    const progressBar = document.getElementById('js-page-progress');

    // 1. Register PWA Service Worker (auth-safe static shell + offline fallback)
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        });
    }

    // 2. Real Install App prompt handling (beforeinstallprompt)
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches
        || window.matchMedia('(display-mode: fullscreen)').matches
        || window.navigator.standalone === true;

    let deferredPrompt = null;
    if (!isStandalone && installBtns.length) {
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            deferredPrompt = event;
            installBtns.forEach((btn) => { btn.hidden = false; });
        });

        installBtns.forEach((btn) => {
            btn.addEventListener('click', async () => {
                if (!deferredPrompt) return;
                deferredPrompt.prompt();
                try { await deferredPrompt.userChoice; } catch (e) {}
                deferredPrompt = null;
                installBtns.forEach((b) => { b.hidden = true; });
            });
        });

        window.addEventListener('appinstalled', () => {
            deferredPrompt = null;
            installBtns.forEach((btn) => { btn.hidden = true; });
        });
    }

    // 3. Real Fullscreen toggle for Android/tablet browser mode (hidden when already standalone)
    const canFullscreen = !isStandalone && document.fullscreenEnabled && typeof document.documentElement.requestFullscreen === 'function';
    if (canFullscreen && fullscreenBtns.length) {
        const syncFullscreenState = () => {
            const active = Boolean(document.fullscreenElement);
            fullscreenBtns.forEach((btn) => {
                btn.hidden = false;
                btn.setAttribute('aria-pressed', String(active));
                btn.setAttribute('aria-label', active ? 'Keluar layar penuh' : 'Mode layar penuh');
                btn.setAttribute('title', active ? 'Keluar layar penuh' : 'Mode layar penuh');
            });
        };
        syncFullscreenState();
        fullscreenBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                if (document.fullscreenElement) {
                    document.exitFullscreen().catch(() => {});
                } else {
                    document.documentElement.requestFullscreen().catch(() => {});
                }
            });
        });
        document.addEventListener('fullscreenchange', syncFullscreenState);
    }

    // 4. Online / Offline status banner
    if (offlineBanner) {
        const syncNetwork = () => { offlineBanner.hidden = navigator.onLine !== false; };
        syncNetwork();
        window.addEventListener('online', syncNetwork);
        window.addEventListener('offline', syncNetwork);
    }

    // 5. Snappy Android-style top navigation progress bar & live action feedback toast
    const actionToast = document.getElementById('js-action-toast');
    const actionToastText = actionToast?.querySelector('.js-action-toast-text');
    const mainEl = document.getElementById('main-content');
    let progressTrickleTimer = null;
    let progressValue = 0;
    let toastDelayTimer = null;

    const showToast = (message, delayMs = 0) => {
        if (!actionToast) return;
        if (toastDelayTimer) clearTimeout(toastDelayTimer);
        const reveal = () => {
            if (actionToastText) actionToastText.textContent = message || 'Memproses...';
            actionToast.hidden = false;
        };
        if (delayMs > 0) {
            toastDelayTimer = setTimeout(reveal, delayMs);
        } else {
            reveal();
        }
    };

    const hideToast = () => {
        if (toastDelayTimer) clearTimeout(toastDelayTimer);
        toastDelayTimer = null;
        if (actionToast) actionToast.hidden = true;
    };

    const startProgress = (toastMsg = null, toastDelayMs = 260) => {
        if (progressBar) {
            if (progressTrickleTimer) clearInterval(progressTrickleTimer);
            progressBar.classList.remove('is-done');
            progressValue = 28;
            progressBar.style.width = `${progressValue}%`;
            progressBar.classList.add('is-active');
            progressTrickleTimer = setInterval(() => {
                if (progressValue < 92) {
                    const step = progressValue < 65 ? 9 : (progressValue < 82 ? 4 : 1.5);
                    progressValue = Math.min(92, progressValue + step);
                    progressBar.style.width = `${progressValue}%`;
                }
            }, 220);
        }
        if (toastMsg) {
            showToast(toastMsg, toastDelayMs);
        }
    };

    const resetFeedbackState = () => {
        if (progressTrickleTimer) {
            clearInterval(progressTrickleTimer);
            progressTrickleTimer = null;
        }
        if (progressBar) {
            progressBar.classList.remove('is-active', 'is-done');
            progressBar.style.width = '0%';
        }
        hideToast();
        mainEl?.classList.remove('is-busy-filter');
        document.querySelectorAll('.is-navigating').forEach((el) => el.classList.remove('is-navigating'));
        document.querySelectorAll('[data-loading="true"]').forEach((el) => {
            delete el.dataset.loading;
            el.removeAttribute('aria-busy');
            if (el.dataset.originalLabel) {
                el.textContent = el.dataset.originalLabel;
            }
        });
        document.querySelectorAll('form[data-submitting="1"]').forEach((f) => {
            delete f.dataset.submitting;
            f.querySelectorAll('input[data-preserved-submitter="1"]').forEach((inp) => inp.remove());
        });
    };

    if (progressBar) {
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            if (link.target === '_blank' || link.hasAttribute('download')) return;
            const href = link.getAttribute('href') || '';
            if (href === '' || href.startsWith('#') || href.startsWith('javascript:')) return;
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            if (event.defaultPrevented) return;
            link.classList.add('is-navigating');
            startProgress('Membuka halaman...', 280);
        });
        window.addEventListener('pageshow', resetFeedbackState);
    }

    // Dismissible flash alert buttons
    document.addEventListener('click', (event) => {
        const closeBtn = event.target.closest('.js-dismiss-alert');
        if (!closeBtn) return;
        const alertBox = closeBtn.closest('.alert');
        if (alertBox) alertBox.remove();
    });

    // Instant visual feedback when filter dropdowns auto-submit (onchange="this.form.submit()")
    document.addEventListener('change', (event) => {
        const el = event.target;
        if (el instanceof HTMLSelectElement) {
            const onChangeAttr = el.getAttribute('onchange') || '';
            if (onChangeAttr.includes('submit')) {
                mainEl?.classList.add('is-busy-filter');
                startProgress('Memuat data filter...', 80);
            }
        }
        if (el instanceof HTMLInputElement && el.type === 'file') {
            const parent = el.parentElement;
            if (!parent) return;
            parent.querySelectorAll('.js-file-selected-badge').forEach((b) => b.remove());
            const file = el.files && el.files[0];
            if (file) {
                const kb = Math.max(1, Math.round(file.size / 1024));
                const sizeText = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
                const badge = document.createElement('div');
                badge.className = 'file-selected-badge js-file-selected-badge';
                badge.textContent = `Foto dipilih: ${file.name} (${sizeText})`;
                el.insertAdjacentElement('afterend', badge);
            }
        }
    });

    // 6. Desktop sidebar collapse (with persistence & accessible state)
    if (layout && collapseBtn) {
        const storageKey = 'hpk_sidebar_collapsed';
        const applyCollapsed = (collapsed) => {
            layout.classList.toggle('is-sidebar-collapsed', collapsed);
            collapseBtn.setAttribute('aria-expanded', String(!collapsed));
            collapseBtn.setAttribute('aria-label', collapsed ? 'Perluas navigasi' : 'Ciutkan navigasi');
            collapseBtn.setAttribute('title', collapsed ? 'Perluas navigasi' : 'Ciutkan navigasi');
        };
        try {
            applyCollapsed(localStorage.getItem(storageKey) === '1');
        } catch (e) {
            applyCollapsed(false);
        }
        collapseBtn.addEventListener('click', () => {
            const next = !layout.classList.contains('is-sidebar-collapsed');
            applyCollapsed(next);
            try { localStorage.setItem(storageKey, next ? '1' : '0'); } catch (e) {}
        });
    }

    // 7. Tablet & Mobile Android bottom-sheet navigation (Escape & focus restoration)
    if (toggles.length && navigation) {
        const mobile = window.matchMedia('(max-width: 1100px)');
        let lastTrigger = toggles[0];

        const setOpen = (open) => {
            toggles.forEach((btn) => btn.setAttribute('aria-expanded', String(open)));
            navigation.hidden = mobile.matches && !open;
            if (backdrop) backdrop.hidden = !mobile.matches || !open;
        };

        setOpen(false);
        toggles.forEach((btn) => {
            btn.classList.add('is-ready');
            btn.addEventListener('click', () => {
                lastTrigger = btn;
                const isOpen = btn.getAttribute('aria-expanded') === 'true';
                setOpen(!isOpen);
            });
        });

        backdrop?.addEventListener('click', () => {
            setOpen(false);
            lastTrigger?.focus();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && toggles.some((b) => b.getAttribute('aria-expanded') === 'true')) {
                setOpen(false);
                lastTrigger?.focus();
            }
        });

        mobile.addEventListener('change', () => {
            const focusWasInMenu = navigation.contains(document.activeElement);
            setOpen(false);
            if (mobile.matches && focusWasInMenu) lastTrigger?.focus();
        });
    }

    // 8. Ensure every form label is programmatically associated with its control
    let fieldIndex = 0;
    document.querySelectorAll('label:not([for])').forEach((label) => {
        if (label.querySelector('input, select, textarea')) return;
        const control = label.nextElementSibling;
        if (!control?.matches('input:not([type="hidden"]), select, textarea')) return;
        if (!control.id) {
            let id;
            do { id = 'field-' + ++fieldIndex; } while (document.getElementById(id));
            control.id = id;
        }
        label.htmlFor = control.id;
    });

    // 9. Accessible scrollable table regions
    document.querySelectorAll('.table-wrap').forEach((wrapper) => {
        wrapper.tabIndex = 0;
        wrapper.setAttribute('role', 'region');
        const title = wrapper.closest('.card')?.querySelector('h2');
        wrapper.setAttribute('aria-label', title?.textContent.trim() || 'Tabel data');
    });

    // 9b. Accessible logout confirmation modal (must run before global POST spinner handler)
    const logoutForm = document.getElementById('js-logout-form');
    const logoutModal = document.getElementById('js-logout-modal');
    if (logoutForm && logoutModal) {
        const logoutCancelBtn = logoutModal.querySelector('.js-logout-cancel');
        const logoutConfirmBtn = logoutModal.querySelector('.js-logout-confirm');
        const logoutTriggerBtn = logoutForm.querySelector('.logout-btn');

        const closeLogoutModal = () => {
            logoutModal.hidden = true;
            logoutTriggerBtn?.focus();
        };

        logoutForm.addEventListener('submit', (event) => {
            if (logoutForm.dataset.confirmed === '1') return;
            event.preventDefault();
            event.stopImmediatePropagation();
            logoutModal.hidden = false;
            logoutCancelBtn?.focus();
        }, true);

        logoutCancelBtn?.addEventListener('click', closeLogoutModal);
        logoutModal.addEventListener('click', (event) => {
            if (event.target === logoutModal) closeLogoutModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !logoutModal.hidden) {
                closeLogoutModal();
            }
        });
        logoutConfirmBtn?.addEventListener('click', () => {
            if (logoutForm.dataset.confirmed === '1') return;
            logoutForm.dataset.confirmed = '1';
            logoutConfirmBtn.dataset.loading = 'true';
            logoutConfirmBtn.setAttribute('aria-busy', 'true');
            logoutConfirmBtn.textContent = 'Keluar...';
            startProgress('Mengakhiri sesi...', 0);
            logoutForm.submit();
        });
    }

    // 10. Progressive loading feedback on POST & GET form submission (with double-submit guard & spinner)
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (event.defaultPrevented) return;
        if (form.target === '_blank') return;

        const method = (form.method || 'get').toLowerCase();

        if (method === 'post') {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = '1';

            const submitter = event.submitter || form.querySelector('button[type="submit"], button:not([type])');
            if (submitter && submitter.name) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = submitter.name;
                hidden.value = submitter.value;
                hidden.dataset.preservedSubmitter = '1';
                form.appendChild(hidden);
            }

            if (submitter && !submitter.dataset.loading) {
                submitter.dataset.loading = 'true';
                submitter.setAttribute('aria-busy', 'true');
                const label = submitter.textContent.trim();
                if (label && !label.endsWith('...')) {
                    submitter.dataset.originalLabel = label;
                    submitter.textContent = 'Memproses...';
                }
            }

            const hasFileUpload = Array.from(form.querySelectorAll('input[type="file"]'))
                .some((inp) => inp.files && inp.files.length > 0);
            const toastMsg = hasFileUpload
                ? 'Mengunggah foto & menambahkan watermark...'
                : 'Menyimpan perubahan...';
            startProgress(toastMsg, hasFileUpload ? 0 : 220);
        } else {
            const submitter = event.submitter || form.querySelector('button[type="submit"]');
            if (submitter && !submitter.dataset.loading) {
                submitter.dataset.loading = 'true';
                submitter.setAttribute('aria-busy', 'true');
            }
            mainEl?.classList.add('is-busy-filter');
            startProgress('Memuat data...', 140);
        }
    });

    // 11. Keep focused fields visible above mobile keyboards
    if (window.matchMedia('(max-width: 640px)').matches) {
        document.addEventListener('focusin', (event) => {
            const el = event.target;
            if (el instanceof HTMLElement && el.matches('input, select, textarea')) {
                setTimeout(() => el.scrollIntoView({ block: 'center', behavior: 'smooth' }), 180);
            }
        });
    }

    // 12. Daily Inspection Morning & Repeat Reminder Engine (In-App + Browser/PWA Notification)
    const reminderBanner = document.getElementById('js-daily-reminder-banner');
    const enableNotifBtns = Array.from(document.querySelectorAll('.js-enable-browser-notification'));
    const testNotifBtns = Array.from(document.querySelectorAll('.js-test-browser-notification'));
    const permStatusEl = document.getElementById('js-reminder-permission-status');
    const repeatPresetBtns = Array.from(document.querySelectorAll('.js-repeat-preset'));

    const playReminderChime = () => {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            [587.33, 880].forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.16);
                gain.gain.setValueAtTime(0.0001, now + idx * 0.16);
                gain.gain.exponentialRampToValueAtTime(0.08, now + idx * 0.16 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.16 + 0.22);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.16);
                osc.stop(now + idx * 0.16 + 0.24);
            });
            setTimeout(() => ctx.close().catch(() => {}), 700);
        } catch (e) {}
    };

    const showBrowserNotification = async (title, body, targetUrl) => {
        if (!('Notification' in window) || Notification.permission !== 'granted') {
            return false;
        }
        const options = {
            body,
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-192.png',
            tag: 'hpk-daily-inspection-reminder',
            renotify: true,
            vibrate: [200, 100, 200],
            data: { url: targetUrl || '/daily-check' },
        };
        try {
            if ('serviceWorker' in navigator) {
                const reg = await navigator.serviceWorker.ready;
                if (reg && typeof reg.showNotification === 'function') {
                    await reg.showNotification(title, options);
                    return true;
                }
            }
        } catch (e) {}
        try {
            const notif = new Notification(title, options);
            notif.onclick = () => {
                window.focus();
                if (targetUrl) window.location.href = targetUrl;
                notif.close();
            };
            return true;
        } catch (e) {
            return false;
        }
    };

    const syncPermissionUi = () => {
        const supported = 'Notification' in window;
        const perm = supported ? Notification.permission : 'unsupported';

        if (permStatusEl) {
            if (!supported) {
                permStatusEl.textContent = 'Browser perangkat ini tidak mendukung notifikasi sistem; pengingat tetap tampil di dalam aplikasi (banner).';
            } else if (perm === 'granted') {
                permStatusEl.textContent = 'Notifikasi browser / HP sudah AKTIF untuk perangkat ini.';
            } else if (perm === 'denied') {
                permStatusEl.textContent = 'Izin notifikasi sedang diblokir di browser. Aktifkan kembali dari pengaturan situs browser agar notifikasi OS dapat tampil.';
            } else {
                permStatusEl.textContent = 'Notifikasi browser belum diaktifkan. Klik tombol di bawah agar pengingat juga muncul di bar notifikasi HP / desktop.';
            }
        }

        enableNotifBtns.forEach((btn) => {
            btn.hidden = !supported || perm !== 'default';
        });
    };

    syncPermissionUi();

    enableNotifBtns.forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!('Notification' in window)) return;
            try {
                const result = await Notification.requestPermission();
                syncPermissionUi();
                if (result === 'granted') {
                    await showBrowserNotification(
                        'Notifikasi Pemeriksaan Harian Aktif',
                        'Pengingat otomatis akan muncul setiap pagi selama mesin belum selesai diperiksa.',
                        '/daily-check'
                    );
                }
            } catch (e) {}
        });
    });

    testNotifBtns.forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                alert('Browser ini tidak mendukung notifikasi sistem.');
                return;
            }
            let perm = Notification.permission;
            if (perm === 'default') {
                try { perm = await Notification.requestPermission(); } catch (e) {}
                syncPermissionUi();
            }
            if (perm !== 'granted') {
                alert('Izin notifikasi browser belum diaktifkan. Mohon izinkan notifikasi pada pengaturan browser.');
                return;
            }
            playReminderChime();
            await showBrowserNotification(
                'Uji Pengingat Pemeriksaan Harian',
                'Notifikasi HPK Maintenance berfungsi normal. Klik untuk membuka halaman Scan QR.',
                '/daily-check'
            );
        });
    });

    repeatPresetBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById('reminder-repeat-minutes');
            if (input && btn.dataset.minutes) {
                input.value = btn.dataset.minutes;
            }
        });
    });

    if (reminderBanner && reminderBanner.dataset.endpoint) {
        const endpoint = reminderBanner.dataset.endpoint;
        const userId = reminderBanner.dataset.userId || '0';
        const titleEl = reminderBanner.querySelector('.js-reminder-title');
        const scopeEl = reminderBanner.querySelector('.js-reminder-scope');
        const messageEl = reminderBanner.querySelector('.js-reminder-message');
        const scanLinkEl = reminderBanner.querySelector('.js-reminder-scan-link');
        const assetsLinkEl = reminderBanner.querySelector('.js-reminder-assets-link');
        const snoozeBtn = reminderBanner.querySelector('.js-reminder-snooze');

        let latestData = null;
        let nextCheckTimer = null;
        let lastFetchAt = 0;

        const storageKeys = (dateStr) => ({
            lastNotified: `hpk_rem_last_${userId}_${dateStr}`,
            snoozeUntil: `hpk_rem_snooze_${userId}_${dateStr}`,
        });

        const readTs = (key) => {
            try { return parseInt(localStorage.getItem(key) || '0', 10) || 0; } catch (e) { return 0; }
        };

        const writeTs = (key, val) => {
            try { localStorage.setItem(key, String(val)); } catch (e) {}
        };

        const formatMinutesLabel = (mins) => {
            if (mins === 60) return '1 Jam';
            if (mins === 120) return '2 Jam';
            return `${mins} Menit`;
        };

        const scheduleExactCheck = (delayMs) => {
            if (nextCheckTimer) clearTimeout(nextCheckTimer);
            const bounded = Math.max(5000, Math.min(delayMs, 3600000));
            nextCheckTimer = setTimeout(() => pollReminder(true), bounded);
        };

        const renderReminder = (data) => {
            latestData = data;
            if (!data || !data.should_remind) {
                reminderBanner.hidden = true;
                return;
            }

            const nowMs = Date.now();
            const repeatMins = Math.max(5, Number(data.config?.repeat_minutes || 30));
            const repeatMs = repeatMins * 60 * 1000;
            const keys = storageKeys(data.today || new Date().toISOString().slice(0, 10));
            const snoozeUntil = readTs(keys.snoozeUntil);
            const lastNotified = readTs(keys.lastNotified);

            if (titleEl) titleEl.textContent = data.title || 'Pengingat Pemeriksaan Harian';
            if (scopeEl) {
                if (data.scope_label) {
                    scopeEl.textContent = data.scope_label;
                    scopeEl.hidden = false;
                } else {
                    scopeEl.hidden = true;
                }
            }
            if (messageEl) messageEl.textContent = data.body || '';
            if (scanLinkEl && data.urls?.scan) scanLinkEl.href = data.urls.scan;
            if (assetsLinkEl && data.urls?.my_assets) assetsLinkEl.href = data.urls.my_assets;
            if (snoozeBtn) snoozeBtn.textContent = `Ingatkan ${formatMinutesLabel(repeatMins)} Lagi`;
            syncPermissionUi();

            if (snoozeUntil > nowMs) {
                reminderBanner.hidden = true;
                scheduleExactCheck(snoozeUntil - nowMs + 1000);
                return;
            }

            reminderBanner.hidden = false;

            const dueForAlert = lastNotified === 0 || (nowMs - lastNotified) >= repeatMs;
            if (dueForAlert) {
                writeTs(keys.lastNotified, nowMs);
                if (data.config?.sound_enabled) {
                    playReminderChime();
                }
                showBrowserNotification(
                    data.title || 'Pengingat Pemeriksaan Harian',
                    data.body || 'Masih ada mesin yang belum selesai diperiksa hari ini.',
                    data.urls?.scan || '/daily-check'
                );
                scheduleExactCheck(repeatMs + 1000);
            } else {
                scheduleExactCheck((lastNotified + repeatMs) - nowMs + 1000);
            }
        };

        const pollReminder = async (force = false) => {
            const nowMs = Date.now();
            if (!force && (nowMs - lastFetchAt) < 15000) return;
            if (navigator.onLine === false) return;
            lastFetchAt = nowMs;

            try {
                const res = await fetch(endpoint, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                renderReminder(data);
            } catch (e) {}
        };

        snoozeBtn?.addEventListener('click', () => {
            if (!latestData) {
                reminderBanner.hidden = true;
                return;
            }
            const repeatMins = Math.max(5, Number(latestData.config?.repeat_minutes || 30));
            const repeatMs = repeatMins * 60 * 1000;
            const keys = storageKeys(latestData.today || new Date().toISOString().slice(0, 10));
            const until = Date.now() + repeatMs;
            writeTs(keys.snoozeUntil, until);
            writeTs(keys.lastNotified, Date.now());
            reminderBanner.hidden = true;
            scheduleExactCheck(repeatMs + 1000);
        });

        pollReminder(true);
        setInterval(() => pollReminder(false), 60000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                pollReminder(false);
            }
        });
    }

    // 13. Role-Scoped Real-Time PPM Notification Engine (In-App + Browser/PWA + Live Sidebar Badge)
    const ppmBanner = document.getElementById('js-ppm-notification-banner');
    if (ppmBanner && ppmBanner.dataset.endpoint) {
        const ppmEndpoint = ppmBanner.dataset.endpoint;
        const ppmUserId = ppmBanner.dataset.userId || '0';
        const ppmTitleEl = ppmBanner.querySelector('.js-ppm-notif-title');
        const ppmUrgentEl = ppmBanner.querySelector('.js-ppm-notif-urgent');
        const ppmMessageEl = ppmBanner.querySelector('.js-ppm-notif-message');
        const ppmChipsEl = ppmBanner.querySelector('.js-ppm-notif-chips');
        const ppmPrimaryLink = ppmBanner.querySelector('.js-ppm-notif-primary-link');
        const ppmSnoozeBtn = ppmBanner.querySelector('.js-ppm-notif-snooze');
        const ppmNavBadges = Array.from(document.querySelectorAll('.js-ppm-nav-badge'));

        let latestPpm = null;
        let ppmLastFetchAt = 0;
        let ppmNextTimer = null;

        const ppmKeys = {
            fingerprint: `hpk_ppm_fp_${ppmUserId}`,
            lastNotified: `hpk_ppm_last_${ppmUserId}`,
            snoozeUntil: `hpk_ppm_snooze_${ppmUserId}`,
        };

        const readStr = (key) => {
            try { return localStorage.getItem(key) || ''; } catch (e) { return ''; }
        };
        const readNum = (key) => {
            try { return parseInt(localStorage.getItem(key) || '0', 10) || 0; } catch (e) { return 0; }
        };
        const writeVal = (key, val) => {
            try { localStorage.setItem(key, String(val)); } catch (e) {}
        };

        const syncPpmNavBadges = (count) => {
            ppmNavBadges.forEach((badge) => {
                badge.textContent = String(count);
                badge.setAttribute('aria-label', `${count} PPM menunggu tindakan`);
                badge.hidden = count <= 0;
            });
        };

        const showPpmBrowserNotification = async (title, body, targetUrl, isUrgent) => {
            if (!('Notification' in window) || Notification.permission !== 'granted') {
                return false;
            }
            const options = {
                body,
                icon: '/icons/icon-192.png',
                badge: '/icons/icon-192.png',
                tag: 'hpk-ppm-action-notification',
                renotify: true,
                requireInteraction: Boolean(isUrgent),
                vibrate: isUrgent ? [250, 100, 250, 100, 250] : [200, 100, 200],
                data: { url: targetUrl || '/ppm' },
            };
            try {
                if ('serviceWorker' in navigator) {
                    const reg = await navigator.serviceWorker.ready;
                    if (reg && typeof reg.showNotification === 'function') {
                        await reg.showNotification(title, options);
                        return true;
                    }
                }
            } catch (e) {}
            try {
                const notif = new Notification(title, options);
                notif.onclick = () => {
                    window.focus();
                    if (targetUrl) window.location.href = targetUrl;
                    notif.close();
                };
                return true;
            } catch (e) {
                return false;
            }
        };

        const schedulePpmCheck = (delayMs) => {
            if (ppmNextTimer) clearTimeout(ppmNextTimer);
            const bounded = Math.max(5000, Math.min(delayMs, 3600000));
            ppmNextTimer = setTimeout(() => pollPpm(true), bounded);
        };

        const renderPpm = (data) => {
            latestPpm = data;
            if (!data) return;

            syncPpmNavBadges(Number(data.badge_count || 0));

            if (!data.has_notifications || Number(data.action_count || 0) <= 0) {
                ppmBanner.hidden = true;
                ppmBanner.classList.remove('is-urgent');
                return;
            }

            const nowMs = Date.now();
            const repeatMins = Math.max(5, Number(data.config?.repeat_minutes || 30));
            const repeatMs = repeatMins * 60 * 1000;
            const prevFp = readStr(ppmKeys.fingerprint);
            const curFp = String(data.fingerprint || '');
            const hasNewOrChanged = curFp !== '' && curFp !== prevFp;
            const snoozeUntil = hasNewOrChanged ? 0 : readNum(ppmKeys.snoozeUntil);
            const lastNotified = hasNewOrChanged ? 0 : readNum(ppmKeys.lastNotified);
            const isUrgent = Number(data.urgent_count || 0) > 0;

            ppmBanner.classList.toggle('is-urgent', isUrgent);
            if (ppmTitleEl) ppmTitleEl.textContent = data.title || 'PPM Menunggu Tindakan';
            if (ppmUrgentEl) {
                if (isUrgent) {
                    ppmUrgentEl.textContent = `${data.urgent_count} Mendesak`;
                    ppmUrgentEl.className = 'badge rejected js-ppm-notif-urgent';
                    ppmUrgentEl.hidden = false;
                } else {
                    ppmUrgentEl.hidden = true;
                }
            }
            if (ppmMessageEl) ppmMessageEl.textContent = data.body || '';
            if (ppmPrimaryLink) {
                ppmPrimaryLink.href = data.urls?.target || '/ppm';
                ppmPrimaryLink.textContent = Number(data.action_count) === 1 ? 'Tindak Lanjuti Sekarang' : 'Buka Daftar PPM';
            }
            if (ppmSnoozeBtn) {
                ppmSnoozeBtn.textContent = `Ingatkan ${repeatMins === 60 ? '1 Jam' : repeatMins + ' Menit'} Lagi`;
            }

            if (ppmChipsEl) {
                ppmChipsEl.innerHTML = '';
                const items = Array.isArray(data.items) ? data.items.slice(0, 3) : [];
                items.forEach((item) => {
                    const a = document.createElement('a');
                    a.href = item.url || '/ppm';
                    a.className = 'ppm-notif-chip' + (item.urgency === 'mendesak' ? ' is-urgent' : '');
                    const ref = item.pp_number || (`PPM #${item.id}`);
                    a.textContent = `${ref} · ${item.machine_code} (${item.status_label})`;
                    ppmChipsEl.appendChild(a);
                });
                ppmChipsEl.hidden = items.length === 0;
            }

            syncPermissionUi();

            if (snoozeUntil > nowMs) {
                ppmBanner.hidden = true;
                schedulePpmCheck(snoozeUntil - nowMs + 1000);
                return;
            }

            ppmBanner.hidden = false;

            const dueForAlert = hasNewOrChanged || lastNotified === 0 || (nowMs - lastNotified) >= repeatMs;
            if (dueForAlert) {
                writeVal(ppmKeys.fingerprint, curFp);
                writeVal(ppmKeys.lastNotified, nowMs);
                if (hasNewOrChanged) writeVal(ppmKeys.snoozeUntil, 0);
                if (data.config?.sound_enabled) {
                    playReminderChime();
                }
                showPpmBrowserNotification(
                    data.title || 'PPM Menunggu Tindakan',
                    data.body || 'Ada permohonan perbaikan mesin yang menunggu tindakan Anda.',
                    data.urls?.target || '/ppm',
                    isUrgent
                );
                schedulePpmCheck(repeatMs + 1000);
            } else {
                schedulePpmCheck((lastNotified + repeatMs) - nowMs + 1000);
            }
        };

        const pollPpm = async (force = false) => {
            const nowMs = Date.now();
            if (!force && (nowMs - ppmLastFetchAt) < 10000) return;
            if (navigator.onLine === false) return;
            ppmLastFetchAt = nowMs;

            try {
                const res = await fetch(ppmEndpoint, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                renderPpm(data);
            } catch (e) {}
        };

        ppmSnoozeBtn?.addEventListener('click', () => {
            if (!latestPpm) {
                ppmBanner.hidden = true;
                return;
            }
            const repeatMins = Math.max(5, Number(latestPpm.config?.repeat_minutes || 30));
            const repeatMs = repeatMins * 60 * 1000;
            writeVal(ppmKeys.fingerprint, String(latestPpm.fingerprint || ''));
            writeVal(ppmKeys.snoozeUntil, Date.now() + repeatMs);
            writeVal(ppmKeys.lastNotified, Date.now());
            ppmBanner.hidden = true;
            schedulePpmCheck(repeatMs + 1000);
        });

        pollPpm(true);
        setInterval(() => pollPpm(false), 30000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                pollPpm(false);
            }
        });
    }

    // 14. PM Reminder Presets, Bulk Schedule Form Controls & Role-Scoped PM Notification Engine
    Array.from(document.querySelectorAll('.js-pm-lead-preset')).forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById('pm-lead-days');
            if (input && btn.dataset.days) {
                input.value = btn.dataset.days;
            }
        });
    });

    Array.from(document.querySelectorAll('.js-pm-repeat-preset')).forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById('pm-repeat-minutes');
            if (input && btn.dataset.minutes) {
                input.value = btn.dataset.minutes;
            }
        });
    });

    const bulkModeSelect = document.getElementById('pm-bulk-mode');
    if (bulkModeSelect) {
        const syncBulkModeFields = () => {
            const mode = bulkModeSelect.value;
            const monthWrap = document.querySelector('.js-bulk-month-wrap');
            const weekWrap = document.querySelector('.js-bulk-week-wrap');
            const dateWrap = document.querySelector('.js-bulk-date-wrap');
            const spreadWrap = document.querySelector('.js-bulk-spread-wrap');
            if (monthWrap) monthWrap.hidden = mode === 'exact_date';
            if (weekWrap) weekWrap.hidden = mode !== 'week_slot';
            if (dateWrap) dateWrap.hidden = mode !== 'exact_date';
            if (spreadWrap) spreadWrap.hidden = mode !== 'distribute_4_weeks';
        };
        bulkModeSelect.addEventListener('change', syncBulkModeFields);
        syncBulkModeFields();
    }

    const pmBanner = document.getElementById('js-pm-notification-banner');
    if (pmBanner && pmBanner.dataset.endpoint) {
        const pmEndpoint = pmBanner.dataset.endpoint;
        const pmUserId = pmBanner.dataset.userId || '0';
        const pmTitleEl = pmBanner.querySelector('.js-pm-notif-title');
        const pmUrgentEl = pmBanner.querySelector('.js-pm-notif-urgent');
        const pmMessageEl = pmBanner.querySelector('.js-pm-notif-message');
        const pmChipsEl = pmBanner.querySelector('.js-pm-notif-chips');
        const pmPrimaryLink = pmBanner.querySelector('.js-pm-notif-primary-link');
        const pmScanLink = pmBanner.querySelector('.js-pm-notif-scan-link');
        const pmSnoozeBtn = pmBanner.querySelector('.js-pm-notif-snooze');
        const pmNavBadges = Array.from(document.querySelectorAll('.js-pm-nav-badge'));

        let latestPm = null;
        let pmLastFetchAt = 0;
        let pmNextTimer = null;

        const pmKeys = {
            fingerprint: `hpk_pm_fp_${pmUserId}`,
            lastNotified: `hpk_pm_last_${pmUserId}`,
            snoozeUntil: `hpk_pm_snooze_${pmUserId}`,
        };

        const pmReadStr = (key) => {
            try { return localStorage.getItem(key) || ''; } catch (e) { return ''; }
        };
        const pmReadNum = (key) => {
            try { return parseInt(localStorage.getItem(key) || '0', 10) || 0; } catch (e) { return 0; }
        };
        const pmWriteVal = (key, val) => {
            try { localStorage.setItem(key, String(val)); } catch (e) {}
        };

        const syncPmNavBadges = (count) => {
            pmNavBadges.forEach((badge) => {
                badge.textContent = String(count);
                badge.setAttribute('aria-label', `${count} notifikasi PM menunggu tindakan`);
                badge.hidden = count <= 0;
            });
        };

        const showPmBrowserNotification = async (title, body, targetUrl, isUrgent) => {
            if (!('Notification' in window) || Notification.permission !== 'granted') {
                return false;
            }
            const options = {
                body,
                icon: '/icons/icon-192.png',
                badge: '/icons/icon-192.png',
                tag: 'hpk-pm-notification',
                renotify: true,
                requireInteraction: Boolean(isUrgent),
                vibrate: isUrgent ? [250, 100, 250] : [200, 100, 200],
                data: { url: targetUrl || '/pm/schedules' },
            };
            try {
                if ('serviceWorker' in navigator) {
                    const reg = await navigator.serviceWorker.ready;
                    if (reg && typeof reg.showNotification === 'function') {
                        await reg.showNotification(title, options);
                        return true;
                    }
                }
            } catch (e) {}
            try {
                const notif = new Notification(title, options);
                notif.onclick = () => {
                    window.focus();
                    if (targetUrl) window.location.href = targetUrl;
                    notif.close();
                };
                return true;
            } catch (e) {
                return false;
            }
        };

        const schedulePmCheck = (delayMs) => {
            if (pmNextTimer) clearTimeout(pmNextTimer);
            const bounded = Math.max(5000, Math.min(delayMs, 3600000));
            pmNextTimer = setTimeout(() => pollPm(true), bounded);
        };

        const renderPm = (data) => {
            latestPm = data;
            if (!data || !data.eligible) {
                pmBanner.hidden = true;
                return;
            }

            syncPmNavBadges(Number(data.badge_count || 0));

            if (!data.has_notifications) {
                pmBanner.hidden = true;
                pmBanner.classList.remove('is-urgent');
                return;
            }

            const nowMs = Date.now();
            const repeatMins = Math.max(5, Number(data.config?.repeat_minutes || 60));
            const repeatMs = repeatMins * 60 * 1000;
            const prevFp = pmReadStr(pmKeys.fingerprint);
            const curFp = String(data.fingerprint || '');
            const hasNewOrChanged = curFp !== '' && curFp !== prevFp;
            const snoozeUntil = hasNewOrChanged ? 0 : pmReadNum(pmKeys.snoozeUntil);
            const lastNotified = hasNewOrChanged ? 0 : pmReadNum(pmKeys.lastNotified);
            const isUrgent = Boolean(data.is_urgent);
            const overdueCount = Number(data.schedule_summary?.overdue_count || 0);
            const dueTodayCount = Number(data.schedule_summary?.due_today_count || 0);
            const schedAlerts = Number(data.schedule_summary?.total_alerts || 0);

            pmBanner.classList.toggle('is-urgent', isUrgent);
            if (pmTitleEl) pmTitleEl.textContent = data.title || 'Pengingat Preventive Maintenance';
            if (pmUrgentEl) {
                if (overdueCount > 0) {
                    pmUrgentEl.textContent = `${overdueCount} Terlambat`;
                    pmUrgentEl.className = 'badge rejected js-pm-notif-urgent';
                    pmUrgentEl.hidden = false;
                } else if (dueTodayCount > 0) {
                    pmUrgentEl.textContent = `${dueTodayCount} Jatuh Tempo Hari Ini`;
                    pmUrgentEl.className = 'badge nav-badge-amber js-pm-notif-urgent';
                    pmUrgentEl.hidden = false;
                } else {
                    pmUrgentEl.hidden = true;
                }
            }
            if (pmMessageEl) pmMessageEl.textContent = data.body || '';
            if (pmPrimaryLink) {
                pmPrimaryLink.href = data.urls?.target || '/pm/schedules';
                pmPrimaryLink.textContent = data.urls?.primary_label || 'Buka Jadwal PM';
            }
            if (pmScanLink) {
                pmScanLink.href = data.urls?.scan || '/pm/scan';
                pmScanLink.hidden = schedAlerts <= 0;
            }
            if (pmSnoozeBtn) {
                const label = repeatMins === 60 ? '1 Jam' : (repeatMins === 120 ? '2 Jam' : `${repeatMins} Menit`);
                pmSnoozeBtn.textContent = `Ingatkan ${label} Lagi`;
            }

            if (pmChipsEl) {
                pmChipsEl.innerHTML = '';
                const items = Array.isArray(data.items) ? data.items.slice(0, 4) : [];
                items.forEach((item) => {
                    const a = document.createElement('a');
                    a.href = item.url || '/pm/schedules';
                    const urgentChip = item.status === 'overdue';
                    a.className = 'pm-notif-chip' + (urgentChip ? ' is-urgent' : '');
                    if (item.kind === 'approval') {
                        a.textContent = `${item.report_code} · ${item.machine_code} (${item.status_label})`;
                    } else {
                        a.textContent = `${item.machine_code} · ${item.period_label} · M${item.week_of_month} (${item.status_label})`;
                    }
                    pmChipsEl.appendChild(a);
                });
                pmChipsEl.hidden = items.length === 0;
            }

            syncPermissionUi();

            if (snoozeUntil > nowMs) {
                pmBanner.hidden = true;
                schedulePmCheck(snoozeUntil - nowMs + 1000);
                return;
            }

            pmBanner.hidden = false;

            const dueForAlert = hasNewOrChanged || lastNotified === 0 || (nowMs - lastNotified) >= repeatMs;
            if (dueForAlert) {
                pmWriteVal(pmKeys.fingerprint, curFp);
                pmWriteVal(pmKeys.lastNotified, nowMs);
                if (hasNewOrChanged) pmWriteVal(pmKeys.snoozeUntil, 0);
                if (data.config?.sound_enabled) {
                    playReminderChime();
                }
                showPmBrowserNotification(
                    data.title || 'Pengingat Preventive Maintenance',
                    data.body || 'Ada jadwal atau approval Preventive Maintenance yang perlu ditindaklanjuti.',
                    data.urls?.target || '/pm/schedules',
                    isUrgent
                );
                schedulePmCheck(repeatMs + 1000);
            } else {
                schedulePmCheck((lastNotified + repeatMs) - nowMs + 1000);
            }
        };

        const pollPm = async (force = false) => {
            const nowMs = Date.now();
            if (!force && (nowMs - pmLastFetchAt) < 15000) return;
            if (navigator.onLine === false) return;
            pmLastFetchAt = nowMs;

            try {
                const res = await fetch(pmEndpoint, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                renderPm(data);
            } catch (e) {}
        };

        pmSnoozeBtn?.addEventListener('click', () => {
            if (!latestPm) {
                pmBanner.hidden = true;
                return;
            }
            const repeatMins = Math.max(5, Number(latestPm.config?.repeat_minutes || 60));
            const repeatMs = repeatMins * 60 * 1000;
            pmWriteVal(pmKeys.fingerprint, String(latestPm.fingerprint || ''));
            pmWriteVal(pmKeys.snoozeUntil, Date.now() + repeatMs);
            pmWriteVal(pmKeys.lastNotified, Date.now());
            pmBanner.hidden = true;
            schedulePmCheck(repeatMs + 1000);
        });

        pollPm(true);
        setInterval(() => pollPm(false), 60000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                pollPm(false);
            }
        });
    }
})();
