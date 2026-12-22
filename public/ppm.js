(() => {
    // -------------------------------------------------------------------------
    // 1. Signature Pad Inline (Pointer Events — mouse, stylus & sentuhan HP)
    // -------------------------------------------------------------------------
    const initSignaturePad = (container) => {
        const canvas = container.querySelector('.signature-canvas');
        const input = container.querySelector('[data-signature-input]');
        const clearBtn = container.querySelector('[data-signature-clear]');
        const statusEl = container.querySelector('[data-signature-status]');
        if (!canvas || !input) return;

        const ctx = canvas.getContext('2d');
        const logicalWidth = canvas.width;
        const logicalHeight = canvas.height;
        let drawing = false;
        let hasStroke = false;

        const configureContext = () => {
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#18243b';
            ctx.lineWidth = 2.4;
        };

        const fillWhite = () => {
            ctx.save();
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, logicalWidth, logicalHeight);
            ctx.restore();
            configureContext();
        };

        fillWhite();

        // Pulihkan gambar jika ada nilai old() setelah validasi gagal
        if (input.value && input.value.startsWith('data:image/png;base64,')) {
            const img = new Image();
            img.onload = () => {
                ctx.drawImage(img, 0, 0, logicalWidth, logicalHeight);
                hasStroke = true;
                if (statusEl) statusEl.textContent = 'Tanda tangan tersimpan siap dikirim.';
            };
            img.src = input.value;
        }

        const getPoint = (event) => {
            const rect = canvas.getBoundingClientRect();
            const scaleX = logicalWidth / rect.width;
            const scaleY = logicalHeight / rect.height;
            return {
                x: (event.clientX - rect.left) * scaleX,
                y: (event.clientY - rect.top) * scaleY,
            };
        };

        const startDraw = (event) => {
            event.preventDefault();
            canvas.setPointerCapture?.(event.pointerId);
            drawing = true;
            const pt = getPoint(event);
            ctx.beginPath();
            ctx.moveTo(pt.x, pt.y);
            ctx.lineTo(pt.x + 0.1, pt.y + 0.1);
            ctx.stroke();
            hasStroke = true;
            container.classList.remove('is-invalid');
        };

        const moveDraw = (event) => {
            if (!drawing) return;
            event.preventDefault();
            const pt = getPoint(event);
            ctx.lineTo(pt.x, pt.y);
            ctx.stroke();
        };

        const endDraw = () => {
            if (!drawing) return;
            drawing = false;
            ctx.closePath();
            if (hasStroke) {
                input.value = canvas.toDataURL('image/png');
                if (statusEl) statusEl.textContent = 'Tanda tangan siap disimpan.';
            }
        };

        canvas.addEventListener('pointerdown', startDraw);
        canvas.addEventListener('pointermove', moveDraw);
        canvas.addEventListener('pointerup', endDraw);
        canvas.addEventListener('pointercancel', endDraw);

        clearBtn?.addEventListener('click', () => {
            fillWhite();
            hasStroke = false;
            input.value = '';
            container.classList.remove('is-invalid');
            if (statusEl) statusEl.textContent = 'Tanda tangan dihapus. Silakan tanda tangani ulang.';
        });

        const form = container.closest('form');
        if (form) {
            form.addEventListener('submit', (event) => {
                const allowReject = container.dataset.signatureAllowReject === '1';
                const submitterVal = event.submitter?.value;
                if (allowReject && submitterVal === 'rejected') {
                    return;
                }
                if (input.dataset.signatureRequired === '1' && !hasStroke && !input.value) {
                    event.preventDefault();
                    container.classList.add('is-invalid');
                    if (statusEl) statusEl.textContent = 'Tanda tangan wajib diisi sebelum mengirim.';
                    canvas.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else if (hasStroke) {
                    input.value = canvas.toDataURL('image/png');
                }
            });
        }
    };

    document.querySelectorAll('[data-signature-pad]').forEach(initSignaturePad);

    // -------------------------------------------------------------------------
    // 1b. Toggle Lihat / Sembunyikan TTD Tersimpan (Per Item & Semua TTD)
    // -------------------------------------------------------------------------
    const sigToggleButtons = Array.from(document.querySelectorAll('[data-sig-toggle]'));
    const masterToggleBtn = document.querySelector('[data-sig-toggle-all]');

    const setSignatureVisibility = (btn, visible) => {
        const viewer = btn.closest('[data-sig-viewer]');
        const panel = viewer?.querySelector('[data-sig-panel]');
        const img = viewer?.querySelector('[data-sig-img]');
        if (!panel) return;

        if (visible && img && !img.getAttribute('src') && btn.dataset.sigSrc) {
            img.src = btn.dataset.sigSrc;
        }
        panel.hidden = !visible;
        btn.setAttribute('aria-expanded', String(visible));
        btn.textContent = visible ? 'Sembunyikan TTD' : 'Lihat TTD';
    };

    const syncMasterToggle = () => {
        if (!masterToggleBtn || sigToggleButtons.length === 0) return;
        const allOpen = sigToggleButtons.every((b) => b.getAttribute('aria-expanded') === 'true');
        const total = sigToggleButtons.length;
        masterToggleBtn.setAttribute('aria-expanded', String(allOpen));
        masterToggleBtn.textContent = allOpen
            ? `Sembunyikan Semua TTD (${total})`
            : `Lihat Semua TTD (${total})`;
    };

    sigToggleButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const isOpen = btn.getAttribute('aria-expanded') === 'true';
            setSignatureVisibility(btn, !isOpen);
            syncMasterToggle();
        });
    });

    masterToggleBtn?.addEventListener('click', () => {
        const anyClosed = sigToggleButtons.some((b) => b.getAttribute('aria-expanded') !== 'true');
        sigToggleButtons.forEach((btn) => setSignatureVisibility(btn, anyClosed));
        syncMasterToggle();
    });

    // -------------------------------------------------------------------------
    // 2. Auto-fill Master Data & Scan QR di Form Buat PPM
    // -------------------------------------------------------------------------
    const machineSelect = document.getElementById('ppm-machine-select');
    const machineQuickFilter = document.getElementById('ppm-machine-quick-filter');
    const deptSelect = document.getElementById('ppm-dept-select');
    const locSelect = document.getElementById('ppm-loc-select');
    const machineNameInput = document.getElementById('ppm-machine-name');
    const machineCodeInput = document.getElementById('ppm-machine-code');
    const sectionNameInput = document.getElementById('ppm-section-name');
    const subSectionNameInput = document.getElementById('ppm-sub-section-name');

    if (machineSelect && machineQuickFilter) {
        const allOptions = Array.from(machineSelect.options).map((opt) => ({
            option: opt,
            haystack: (opt.textContent || '').toLowerCase(),
        }));
        machineQuickFilter.addEventListener('input', () => {
            const term = machineQuickFilter.value.trim().toLowerCase();
            allOptions.forEach(({ option, haystack }, idx) => {
                if (idx === 0) return; // keep manual placeholder option visible
                option.hidden = term !== '' && !haystack.includes(term);
            });
        });
    }

    if (machineSelect) {
        machineSelect.addEventListener('change', () => {
            const opt = machineSelect.options[machineSelect.selectedIndex];
            if (!opt || !opt.value) return;

            if (machineNameInput && opt.dataset.name) machineNameInput.value = opt.dataset.name;
            if (machineCodeInput && opt.dataset.code) machineCodeInput.value = opt.dataset.code;
            if (deptSelect && opt.dataset.deptId) deptSelect.value = opt.dataset.deptId;
            if (sectionNameInput && opt.dataset.deptName) sectionNameInput.value = opt.dataset.deptName;
            if (locSelect && opt.dataset.locId) locSelect.value = opt.dataset.locId;
            if (subSectionNameInput && opt.dataset.locName) subSectionNameInput.value = opt.dataset.locName;
        });
    }

    deptSelect?.addEventListener('change', () => {
        const opt = deptSelect.options[deptSelect.selectedIndex];
        if (opt?.value && opt.dataset.name && sectionNameInput) {
            sectionNameInput.value = opt.dataset.name;
        }
    });

    locSelect?.addEventListener('change', () => {
        const opt = locSelect.options[locSelect.selectedIndex];
        if (opt?.value && opt.dataset.name && subSectionNameInput) {
            subSectionNameInput.value = opt.dataset.name;
        }
    });

    // Optional QR Scanner pada form Buat PPM
    const qrToggle = document.getElementById('ppm-toggle-qr');
    const qrBox = document.getElementById('ppm-qr-box');
    const qrVideo = document.getElementById('ppm-qr-video');
    const qrPlaceholder = document.getElementById('ppm-qr-placeholder');
    const qrStatus = document.getElementById('ppm-qr-status');
    const qrStartBtn = document.getElementById('ppm-qr-start');
    const qrStopBtn = document.getElementById('ppm-qr-stop');

    let qrStream = null;
    let qrRafId = null;

    const stopQrCamera = () => {
        if (qrRafId) cancelAnimationFrame(qrRafId);
        qrRafId = null;
        if (qrStream) {
            qrStream.getTracks().forEach((t) => t.stop());
            qrStream = null;
        }
        if (qrVideo) {
            qrVideo.srcObject = null;
            qrVideo.hidden = true;
        }
        if (qrPlaceholder) qrPlaceholder.hidden = false;
    };

    const lookupScannedCode = async (rawCode) => {
        if (!qrBox) return;
        const url = qrBox.dataset.lookupUrl;
        const csrf = qrBox.dataset.csrf;
        if (qrStatus) qrStatus.textContent = `Mencocokkan QR: ${rawCode}...`;

        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ code: rawCode }),
            });
            const payload = await res.json();
            if (!res.ok) {
                if (qrStatus) qrStatus.textContent = payload.message || 'Mesin tidak ditemukan dari QR.';
                return;
            }
            if (machineSelect) machineSelect.value = String(payload.id);
            if (machineNameInput) machineNameInput.value = payload.name || '';
            if (machineCodeInput) machineCodeInput.value = payload.code || '';
            if (deptSelect && payload.department_id) deptSelect.value = String(payload.department_id);
            if (sectionNameInput && payload.department_name) sectionNameInput.value = payload.department_name;
            if (locSelect && payload.location_id) locSelect.value = String(payload.location_id);
            if (subSectionNameInput && payload.location_name) subSectionNameInput.value = payload.location_name;

            if (qrStatus) qrStatus.textContent = `Berhasil memilih mesin: ${payload.code} · ${payload.name}`;
            stopQrCamera();
        } catch {
            if (qrStatus) qrStatus.textContent = 'Gagal mencocokkan QR mesin. Coba lagi atau pilih dari daftar.';
        }
    };

    qrToggle?.addEventListener('click', () => {
        if (!qrBox) return;
        const nextHidden = !qrBox.hidden;
        qrBox.hidden = nextHidden;
        if (nextHidden) stopQrCamera();
    });

    qrStopBtn?.addEventListener('click', () => {
        stopQrCamera();
        if (qrStatus) qrStatus.textContent = 'Kamera dihentikan.';
    });

    qrStartBtn?.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia || typeof window.jsQR !== 'function') {
            if (qrStatus) qrStatus.textContent = 'Kamera atau pemindai QR tidak tersedia di browser ini.';
            return;
        }
        stopQrCamera();
        try {
            qrStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            qrVideo.srcObject = qrStream;
            qrVideo.hidden = false;
            if (qrPlaceholder) qrPlaceholder.hidden = true;
            await qrVideo.play();
            if (qrStatus) qrStatus.textContent = 'Arahkan kamera ke label QR mesin...';

            const offscreen = document.createElement('canvas');
            const offCtx = offscreen.getContext('2d', { willReadFrequently: true });

            const tick = () => {
                if (!qrStream || qrVideo.readyState < 2) {
                    qrRafId = requestAnimationFrame(tick);
                    return;
                }
                offscreen.width = qrVideo.videoWidth;
                offscreen.height = qrVideo.videoHeight;
                offCtx.drawImage(qrVideo, 0, 0, offscreen.width, offscreen.height);
                const imgData = offCtx.getImageData(0, 0, offscreen.width, offscreen.height);
                const found = window.jsQR(imgData.data, imgData.width, imgData.height);
                if (found?.data) {
                    lookupScannedCode(found.data);
                    return;
                }
                qrRafId = requestAnimationFrame(tick);
            };
            qrRafId = requestAnimationFrame(tick);
        } catch {
            if (qrStatus) qrStatus.textContent = 'Izin kamera ditolak atau kamera tidak tersedia.';
        }
    });

    // -------------------------------------------------------------------------
    // 3. Baris Dinamis Petugas Perbaikan (1-3+ orang) & Spare Part
    // -------------------------------------------------------------------------
    const reindexRows = (listEl, prefix) => {
        listEl.querySelectorAll('[data-tech-row], [data-part-row]').forEach((row, idx) => {
            row.querySelectorAll('input, select').forEach((el) => {
                el.name = el.name.replace(new RegExp(`^${prefix}\\[\\d+\\]`), `${prefix}[${idx}]`);
            });
        });
    };

    document.querySelectorAll('[data-add-tech]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const list = document.getElementById(btn.dataset.addTech);
            if (!list) return;
            const idx = list.querySelectorAll('[data-tech-row]').length;
            const row = document.createElement('div');
            row.className = 'ppm-dynamic-row';
            row.setAttribute('data-tech-row', '');
            row.innerHTML = `
                <input name="technicians[${idx}][technician_name]" list="ppm-user-suggestions" placeholder="Nama petugas perbaikan..." maxlength="120">
                <input name="technicians[${idx}][role_note]" placeholder="Peran (opsional)" maxlength="100">
                <button type="button" class="secondary small-btn" data-remove-row>Hapus</button>
            `;
            list.appendChild(row);
            row.querySelector('input')?.focus();
        });
    });

    document.querySelectorAll('[data-add-part]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const list = document.getElementById(btn.dataset.addPart);
            if (!list) return;
            const idx = list.querySelectorAll('[data-part-row]').length;
            const row = document.createElement('div');
            row.className = 'ppm-part-row';
            row.setAttribute('data-part-row', '');
            row.innerHTML = `
                <input name="parts[${idx}][part_name]" list="ppm-component-suggestions" placeholder="Nama spare part..." maxlength="150">
                <input name="parts[${idx}][specification]" placeholder="Spesifikasi / kode" maxlength="150">
                <input type="number" step="any" min="0.01" name="parts[${idx}][quantity]" value="1" placeholder="Qty">
                <input name="parts[${idx}][unit]" value="pcs" placeholder="Satuan" maxlength="40">
                <input name="parts[${idx}][notes]" placeholder="Catatan" maxlength="255">
                <button type="button" class="secondary small-btn" data-remove-row>Hapus</button>
            `;
            list.appendChild(row);
            row.querySelector('input')?.focus();
        });
    });

    document.addEventListener('click', (event) => {
        const removeBtn = event.target.closest('[data-remove-row]');
        if (!removeBtn) return;
        const row = removeBtn.closest('[data-tech-row], [data-part-row]');
        const list = row?.parentElement;
        if (!row || !list) return;

        const isTech = row.hasAttribute('data-tech-row');
        const siblings = list.querySelectorAll(isTech ? '[data-tech-row]' : '[data-part-row]');
        if (siblings.length <= 1) {
            row.querySelectorAll('input').forEach((inp) => {
                if (inp.name.includes('[quantity]')) inp.value = '1';
                else if (inp.name.includes('[unit]')) inp.value = 'pcs';
                else inp.value = '';
            });
            return;
        }
        row.remove();
        reindexRows(list, isTech ? 'technicians' : 'parts');
    });

    // -------------------------------------------------------------------------
    // 4. Sinkronkan input Section 2 saat Maintenance langsung klik "Laporkan Selesai"
    // -------------------------------------------------------------------------
    const reportForm = document.querySelector('[data-ppm-report-form]');
    const workForm = document.getElementById('ppm-work-form');
    if (reportForm && workForm) {
        reportForm.addEventListener('submit', () => {
            reportForm.querySelectorAll('[data-synced-work]').forEach((el) => el.remove());
            const fd = new FormData(workForm);
            for (const [key, value] of fd.entries()) {
                if (key === '_token') continue;
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = key;
                hidden.value = String(value);
                hidden.setAttribute('data-synced-work', '1');
                reportForm.appendChild(hidden);
            }
        });
    }
})();
