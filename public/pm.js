(() => {
    // -------------------------------------------------------------------------
    // 1. Signature Pad Inline untuk Approval PM (Tahap 1 & 2)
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
            ctx.strokeStyle = '#0F2544';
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
                const submitterVal = event.submitter?.value;
                if (submitterVal === 'reject') {
                    return;
                }
                if (input.dataset.signatureRequired === '1' && !hasStroke && !input.value) {
                    event.preventDefault();
                    container.classList.add('is-invalid');
                    if (statusEl) statusEl.textContent = 'Tanda tangan kanvas wajib diisi sebelum meloloskan/menyetujui.';
                    canvas.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else if (hasStroke) {
                    input.value = canvas.toDataURL('image/png');
                }
            });
        }
    };

    document.querySelectorAll('[data-pm-signature-pad]').forEach(initSignaturePad);

    // -------------------------------------------------------------------------
    // 2. Batch ZIP Selection pada Daftar Laporan PM
    // -------------------------------------------------------------------------
    const batchCheckboxes = Array.from(document.querySelectorAll('[data-pm-batch-checkbox]'));
    const batchSelectAll = document.querySelector('[data-pm-batch-all]');
    const batchBar = document.querySelector('[data-pm-batch-bar]');
    const batchCountEl = document.querySelector('[data-pm-batch-count]');

    const syncBatchState = () => {
        if (!batchBar) return;
        const checked = batchCheckboxes.filter((cb) => cb.checked);
        if (batchCountEl) batchCountEl.textContent = String(checked.length);
        batchBar.hidden = checked.length === 0;
        if (batchSelectAll) {
            batchSelectAll.checked = batchCheckboxes.length > 0 && checked.length === batchCheckboxes.length;
        }
    };

    batchCheckboxes.forEach((cb) => cb.addEventListener('change', syncBatchState));
    batchSelectAll?.addEventListener('change', () => {
        batchCheckboxes.forEach((cb) => {
            cb.checked = batchSelectAll.checked;
        });
        syncBatchState();
    });
    syncBatchState();

    // -------------------------------------------------------------------------
    // 3. Dynamic PM Form Builder (Tambah/Hapus/Tipe Item & Tag Excel)
    // -------------------------------------------------------------------------
    const builderList = document.getElementById('pm-builder-items');
    const builderTpl = document.getElementById('pm-builder-row-template');
    const addItemBtn = document.getElementById('pm-add-item-btn');

    if (builderList && builderTpl && addItemBtn) {
        let nextIndex = Number(builderList.dataset.nextIndex || builderList.children.length || 0);

        const updateRowVisibility = (row) => {
            const typeSelect = row.querySelector('[data-pm-field-type]');
            const choiceWrap = row.querySelector('[data-pm-choice-wrap]');
            const unitWrap = row.querySelector('[data-pm-unit-wrap]');
            const naWrap = row.querySelector('[data-pm-na-wrap]');
            if (!typeSelect) return;

            const type = typeSelect.value;
            if (choiceWrap) choiceWrap.hidden = type !== 'choice';
            if (unitWrap) unitWrap.hidden = type !== 'number';
            if (naWrap) naWrap.hidden = type !== 'condition';
        };

        const bindRow = (row) => {
            updateRowVisibility(row);
            row.querySelector('[data-pm-field-type]')?.addEventListener('change', () => updateRowVisibility(row));
            row.querySelector('[data-pm-remove-row]')?.addEventListener('click', () => {
                if (builderList.querySelectorAll('.pm-builder-row').length <= 1) {
                    alert('Minimal harus ada 1 item pertanyaan pemeriksaan.');
                    return;
                }
                row.remove();
                renumberRows();
            });
            row.querySelector('[data-pm-move-up]')?.addEventListener('click', () => {
                const prev = row.previousElementSibling;
                if (prev) {
                    builderList.insertBefore(row, prev);
                    renumberRows();
                }
            });
            row.querySelector('[data-pm-move-down]')?.addEventListener('click', () => {
                const next = row.nextElementSibling;
                if (next) {
                    builderList.insertBefore(next, row);
                    renumberRows();
                }
            });
        };

        const renumberRows = () => {
            builderList.querySelectorAll('.pm-builder-row').forEach((row, idx) => {
                const badge = row.querySelector('[data-pm-row-num]');
                if (badge) badge.textContent = '#' + (idx + 1);
            });
        };

        builderList.querySelectorAll('.pm-builder-row').forEach(bindRow);

        addItemBtn.addEventListener('click', () => {
            const html = builderTpl.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
            const wrapper = document.createElement('div');
            wrapper.innerHTML = html.trim();
            const row = wrapper.firstElementChild;
            if (row) {
                builderList.appendChild(row);
                bindRow(row);
                renumberRows();
                row.querySelector('input[type="text"]')?.focus();
            }
        });
    }

    // -------------------------------------------------------------------------
    // 4. Copy System Tag Cepat pada Halaman Template Excel
    // -------------------------------------------------------------------------
    document.querySelectorAll('[data-copy-tag]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const tag = btn.getAttribute('data-copy-tag') || '';
            if (!tag) return;
            navigator.clipboard?.writeText(tag).then(() => {
                const old = btn.textContent;
                btn.textContent = 'Disalin!';
                setTimeout(() => { btn.textContent = old; }, 1200);
            }).catch(() => {});
        });
    });
})();
