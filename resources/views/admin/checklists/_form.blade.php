@php
    $initialItems = old('items');
    if ($initialItems === null) {
        $initialItems = $record
            ? $record->normalizedItems()
            : [[
                'key' => '',
                'is_group' => false,
                'title' => '',
                'standard' => '',
                'type' => 'condition',
                'allow_na' => false,
                'unit' => '',
                'photo_rule' => 'optional',
            ]];
    }
    $cleanlinessPreset = \App\Services\ChecklistSchema::standardCleanlinessBlock();
@endphp

<div class="grid">
    <div>
        <label for="chk-name">Nama Template Formulir Checksheet <span class="required">*</span></label>
        <input id="chk-name" name="name" value="{{ old('name', $record?->name) }}" required maxlength="150" placeholder="Contoh: PRD Maintenance - GMAW">
        <small class="muted">Nama formulir yang akan dihubungkan dengan mesin terkait.</small>
    </div>
    <div>
        <label for="chk-doc-code">Kode Dokumen ISO (Footer Cetak)</label>
        <input id="chk-doc-code" name="document_code" value="{{ old('document_code', $record?->document_code ?? \App\Services\ChecklistSchema::DEFAULT_DOCUMENT_CODE) }}" maxlength="120" placeholder="MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)">
        <small class="muted">Muncul di pojok kiri bawah saat cetak rekap bulanan.</small>
    </div>
</div>

<div class="grid" style="margin-top: 12px;">
    <div>
        <label for="chk-desc">Catatan / Peruntukan Mesin (Opsional)</label>
        <input id="chk-desc" name="description" value="{{ old('description', $record?->description) }}" maxlength="1000" placeholder="Contoh: Berlaku untuk seluruh mesin las GMAW Line 1 & Line 2">
    </div>
    <div>
        <label for="chk-active">Status Template</label>
        <select id="chk-active" name="active">
            <option value="1" @selected(old('active', $record?->active ?? true) == 1)>Aktif</option>
            <option value="0" @selected(old('active', $record?->active ?? true) == 0)>Nonaktif</option>
        </select>
    </div>
</div>

<fieldset class="form-section-card" style="margin-top: 20px;">
    <legend class="form-section-title">Daftar Butir Pemeriksaan (Format MTC-Fo-001)</legend>
        <p class="muted">Tentukan butir pemeriksaan sesuai karakteristik mesin. Gunakan <strong>Butir Tunggal</strong> untuk 1 objek &amp; standar (mis. <em>Contact tip: Kondisi baik tanpa cacat</em>), atau <strong>Butir Beranak (Grup)</strong> untuk 1 nomor dengan beberapa sub-kriteria (mis. <em>Tampilan dari hasil las</em> atau <em>Kebersihan Mesin dan Area sekitarnya</em>).</p>

    <div id="checklist-items" class="builder-list">
        @foreach($initialItems as $i => $item)
            @php
                $isGroup = filter_var($item['is_group'] ?? false, FILTER_VALIDATE_BOOLEAN) || (!empty($item['children']) && is_array($item['children']));
                $titleVal = $item['title'] ?? $item['label'] ?? '';
            @endphp
            @if($isGroup)
                <div class="builder-card builder-card-group" data-kind="group" data-idx="{{ $i }}">
                    <div class="builder-card-head">
                        <div class="builder-head-left">
                            <span class="builder-no-badge">No. {{ $loop->iteration }}</span>
                            <span class="badge draft">Grup / Beranak</span>
                        </div>
                        <div class="builder-head-actions">
                            <button type="button" class="button secondary small-btn js-move-up" title="Pindah ke atas">↑</button>
                            <button type="button" class="button secondary small-btn js-move-down" title="Pindah ke bawah">↓</button>
                            <button type="button" class="button secondary small-btn btn-deactivate js-remove-card" title="Hapus nomor ini">Hapus</button>
                        </div>
                    </div>
                    <input type="hidden" name="items[{{ $i }}][is_group]" value="1">
                    <input type="hidden" name="items[{{ $i }}][key]" value="{{ $item['key'] ?? '' }}">
                    <div style="margin-bottom: 12px;">
                        <label>Judul Kelompok Pemeriksaan <span class="required">*</span></label>
                        <input name="items[{{ $i }}][title]" value="{{ $titleVal }}" placeholder="Contoh: Kebersihan Mesin dan Area sekitarnya" required>
                    </div>
                    <div class="builder-children-wrap">
                        <div class="builder-children-list">
                            @foreach(($item['children'] ?? []) as $j => $child)
                                @php
                                    $cTitle = $child['title'] ?? $child['label'] ?? $child['standard'] ?? '';
                                    $cType = ($child['type'] ?? 'condition') === 'number' ? 'number' : 'condition';
                                    $cAllowNa = filter_var($child['allow_na'] ?? false, FILTER_VALIDATE_BOOLEAN);
                                    $cPhoto = $child['photo_rule'] ?? 'optional';
                                @endphp
                                <div class="builder-child-row">
                                    <input type="hidden" name="items[{{ $i }}][children][{{ $j }}][key]" value="{{ $child['key'] ?? '' }}">
                                    <div class="builder-child-grid">
                                        <div>
                                            <label>Sub-Kriteria Pemeriksaan <span class="required">*</span></label>
                                            <input name="items[{{ $i }}][children][{{ $j }}][title]" value="{{ $cTitle }}" placeholder="Contoh: Bersih dari chip, debu, beram" required>
                                        </div>
                                        <div>
                                            <label>Tipe Nilai</label>
                                            <select name="items[{{ $i }}][children][{{ $j }}][type]" class="js-type-select">
                                                <option value="condition" @selected($cType === 'condition')>Kondisi (V / X)</option>
                                                <option value="number" @selected($cType === 'number')>Angka</option>
                                            </select>
                                        </div>
                                        <div class="js-unit-wrap" style="{{ $cType === 'number' ? '' : 'display:none;' }}">
                                            <label>Satuan</label>
                                            <input name="items[{{ $i }}][children][{{ $j }}][unit]" value="{{ $child['unit'] ?? '' }}" placeholder="A / V / Bar">
                                        </div>
                                        <div>
                                            <label>Aturan Foto</label>
                                            <select name="items[{{ $i }}][children][{{ $j }}][photo_rule]">
                                                <option value="optional" @selected($cPhoto === 'optional')>Opsional</option>
                                                <option value="required_on_ng" @selected($cPhoto === 'required_on_ng')>Wajib jika NG (X)</option>
                                                <option value="required" @selected($cPhoto === 'required')>Selalu Wajib</option>
                                            </select>
                                        </div>
                                        <div class="builder-inline-checks">
                                            <label class="builder-check-label">
                                                <input type="checkbox" name="items[{{ $i }}][children][{{ $j }}][allow_na]" value="1" @checked($cAllowNa)>
                                                <span>Izinkan NA</span>
                                            </label>
                                            <button type="button" class="button secondary small-btn btn-deactivate js-remove-child">Hapus</button>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <button type="button" class="button secondary small-btn js-add-child" style="margin-top: 8px;">+ Tambah Sub-Kriteria</button>
                    </div>
                </div>
            @else
                @php
                    $sType = ($item['type'] ?? 'condition') === 'number' ? 'number' : 'condition';
                    $sAllowNa = filter_var($item['allow_na'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $sPhoto = $item['photo_rule'] ?? 'optional';
                @endphp
                <div class="builder-card" data-kind="single" data-idx="{{ $i }}">
                    <div class="builder-card-head">
                        <div class="builder-head-left">
                            <span class="builder-no-badge">No. {{ $loop->iteration }}</span>
                            <span class="badge normal">Butir Tunggal</span>
                        </div>
                        <div class="builder-head-actions">
                            <button type="button" class="button secondary small-btn js-move-up" title="Pindah ke atas">↑</button>
                            <button type="button" class="button secondary small-btn js-move-down" title="Pindah ke bawah">↓</button>
                            <button type="button" class="button secondary small-btn btn-deactivate js-remove-card" title="Hapus nomor ini">Hapus</button>
                        </div>
                    </div>
                    <input type="hidden" name="items[{{ $i }}][is_group]" value="0">
                    <input type="hidden" name="items[{{ $i }}][key]" value="{{ $item['key'] ?? '' }}">
                    <div class="grid">
                        <div>
                            <label>Objek / Nama Pemeriksaan <span class="required">*</span></label>
                            <input name="items[{{ $i }}][title]" value="{{ $titleVal }}" placeholder="Contoh: Gas Argon Mix / Cooling fan (Ada / NA)" required>
                        </div>
                        <div>
                            <label>Standar / Kriteria Pemeriksaan</label>
                            <input name="items[{{ $i }}][standard]" value="{{ $item['standard'] ?? '' }}" placeholder="Contoh: Tidak ada suara asing pada selang / 180A - 210A">
                        </div>
                    </div>
                    <div class="builder-meta-grid">
                        <div>
                            <label>Jenis Penilaian</label>
                            <select name="items[{{ $i }}][type]" class="js-type-select">
                                <option value="condition" @selected($sType === 'condition')>Kondisi (V / X)</option>
                                <option value="number" @selected($sType === 'number')>Angka (Pengukuran)</option>
                            </select>
                        </div>
                        <div class="js-unit-wrap" style="{{ $sType === 'number' ? '' : 'display:none;' }}">
                            <label>Satuan</label>
                            <input name="items[{{ $i }}][unit]" value="{{ $item['unit'] ?? '' }}" placeholder="Bar / Volt / Ampere / °C">
                        </div>
                        <div>
                            <label>Kebijakan Foto</label>
                            <select name="items[{{ $i }}][photo_rule]">
                                <option value="optional" @selected($sPhoto === 'optional')>Opsional</option>
                                <option value="required_on_ng" @selected($sPhoto === 'required_on_ng')>Wajib jika NG (X)</option>
                                <option value="required" @selected($sPhoto === 'required')>Selalu Wajib</option>
                            </select>
                        </div>
                        <div class="builder-inline-checks">
                            <label class="builder-check-label">
                                <input type="checkbox" name="items[{{ $i }}][allow_na]" value="1" @checked($sAllowNa)>
                                <span>Izinkan NA (Not Available)</span>
                            </label>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    <div class="builder-toolbar">
        <button type="button" class="button secondary" id="add-single-item">+ Tambah Butir Tunggal</button>
        <button type="button" class="button secondary" id="add-group-item">+ Tambah Butir Beranak (Grup)</button>
        <button type="button" class="button secondary" id="add-cleanliness-block">+ Sisipkan Blok Kebersihan Standar (5S)</button>
    </div>
</fieldset>

@push('scripts')
<script>
(function () {
    const list = document.getElementById('checklist-items');
    if (!list) return;

    let nextIndex = {{ max(count($initialItems), 1) + 5 }};
    const cleanlinessPreset = @json($cleanlinessPreset);

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function renumberCards() {
        const cards = list.querySelectorAll(':scope > .builder-card');
        cards.forEach((card, idx) => {
            const badge = card.querySelector('.builder-no-badge');
            if (badge) badge.textContent = 'No. ' + (idx + 1);
            const upBtn = card.querySelector('.js-move-up');
            const downBtn = card.querySelector('.js-move-down');
            if (upBtn) upBtn.disabled = idx === 0;
            if (downBtn) downBtn.disabled = idx === cards.length - 1;
        });
    }

    function childRowHtml(parentIdx, childIdx, child = {}) {
        const type = child.type === 'number' ? 'number' : 'condition';
        const allowNa = child.allow_na ? 'checked' : '';
        const photoRule = child.photo_rule || 'optional';
        return `
            <div class="builder-child-row">
                <input type="hidden" name="items[${parentIdx}][children][${childIdx}][key]" value="${esc(child.key || '')}">
                <div class="builder-child-grid">
                    <div>
                        <label>Sub-Kriteria Pemeriksaan <span class="required">*</span></label>
                        <input name="items[${parentIdx}][children][${childIdx}][title]" value="${esc(child.title || '')}" placeholder="Contoh: Tanpa defect" required>
                    </div>
                    <div>
                        <label>Tipe Nilai</label>
                        <select name="items[${parentIdx}][children][${childIdx}][type]" class="js-type-select">
                            <option value="condition" ${type === 'condition' ? 'selected' : ''}>Kondisi (V / X)</option>
                            <option value="number" ${type === 'number' ? 'selected' : ''}>Angka</option>
                        </select>
                    </div>
                    <div class="js-unit-wrap" style="${type === 'number' ? '' : 'display:none;'}">
                        <label>Satuan</label>
                        <input name="items[${parentIdx}][children][${childIdx}][unit]" value="${esc(child.unit || '')}" placeholder="A / V / Bar">
                    </div>
                    <div>
                        <label>Aturan Foto</label>
                        <select name="items[${parentIdx}][children][${childIdx}][photo_rule]">
                            <option value="optional" ${photoRule === 'optional' ? 'selected' : ''}>Opsional</option>
                            <option value="required_on_ng" ${photoRule === 'required_on_ng' ? 'selected' : ''}>Wajib jika NG (X)</option>
                            <option value="required" ${photoRule === 'required' ? 'selected' : ''}>Selalu Wajib</option>
                        </select>
                    </div>
                    <div class="builder-inline-checks">
                        <label class="builder-check-label">
                            <input type="checkbox" name="items[${parentIdx}][children][${childIdx}][allow_na]" value="1" ${allowNa}>
                            <span>Izinkan NA</span>
                        </label>
                        <button type="button" class="button secondary small-btn btn-deactivate js-remove-child">Hapus</button>
                    </div>
                </div>
            </div>
        `;
    }

    function createSingleCard(data = {}) {
        const i = nextIndex++;
        const div = document.createElement('div');
        div.className = 'builder-card';
        div.dataset.kind = 'single';
        div.dataset.idx = i;
        div.innerHTML = `
            <div class="builder-card-head">
                <div class="builder-head-left">
                    <span class="builder-no-badge">No.</span>
                    <span class="badge normal">Butir Tunggal</span>
                </div>
                <div class="builder-head-actions">
                    <button type="button" class="button secondary small-btn js-move-up" title="Pindah ke atas">↑</button>
                    <button type="button" class="button secondary small-btn js-move-down" title="Pindah ke bawah">↓</button>
                    <button type="button" class="button secondary small-btn btn-deactivate js-remove-card" title="Hapus nomor ini">Hapus</button>
                </div>
            </div>
            <input type="hidden" name="items[${i}][is_group]" value="0">
            <input type="hidden" name="items[${i}][key]" value="${esc(data.key || '')}">
            <div class="grid">
                <div>
                    <label>Objek / Nama Pemeriksaan <span class="required">*</span></label>
                    <input name="items[${i}][title]" value="${esc(data.title || '')}" placeholder="Contoh: Gas Argon Mix / Contact tip" required>
                </div>
                <div>
                    <label>Standar / Kriteria Pemeriksaan</label>
                    <input name="items[${i}][standard]" value="${esc(data.standard || '')}" placeholder="Contoh: Kondisi baik tanpa cacat / 180A - 210A">
                </div>
            </div>
            <div class="builder-meta-grid">
                <div>
                    <label>Jenis Penilaian</label>
                    <select name="items[${i}][type]" class="js-type-select">
                        <option value="condition">Kondisi (V / X)</option>
                        <option value="number">Angka (Pengukuran)</option>
                    </select>
                </div>
                <div class="js-unit-wrap" style="display:none;">
                    <label>Satuan</label>
                    <input name="items[${i}][unit]" value="" placeholder="Bar / Volt / Ampere / °C">
                </div>
                <div>
                    <label>Kebijakan Foto</label>
                    <select name="items[${i}][photo_rule]">
                        <option value="optional">Opsional</option>
                        <option value="required_on_ng">Wajib jika NG (X)</option>
                        <option value="required">Selalu Wajib</option>
                    </select>
                </div>
                <div class="builder-inline-checks">
                    <label class="builder-check-label">
                        <input type="checkbox" name="items[${i}][allow_na]" value="1">
                        <span>Izinkan NA (Not Available)</span>
                    </label>
                </div>
            </div>
        `;
        return div;
    }

    function createGroupCard(data = {}) {
        const i = nextIndex++;
        const children = Array.isArray(data.children) && data.children.length
            ? data.children
            : [{ title: '' }, { title: '' }];
        const div = document.createElement('div');
        div.className = 'builder-card builder-card-group';
        div.dataset.kind = 'group';
        div.dataset.idx = i;
        div.dataset.childNext = children.length + 2;
        div.innerHTML = `
            <div class="builder-card-head">
                <div class="builder-head-left">
                    <span class="builder-no-badge">No.</span>
                    <span class="badge draft">Grup / Beranak</span>
                </div>
                <div class="builder-head-actions">
                    <button type="button" class="button secondary small-btn js-move-up" title="Pindah ke atas">↑</button>
                    <button type="button" class="button secondary small-btn js-move-down" title="Pindah ke bawah">↓</button>
                    <button type="button" class="button secondary small-btn btn-deactivate js-remove-card" title="Hapus nomor ini">Hapus</button>
                </div>
            </div>
            <input type="hidden" name="items[${i}][is_group]" value="1">
            <input type="hidden" name="items[${i}][key]" value="${esc(data.key || '')}">
            <div style="margin-bottom: 12px;">
                <label>Judul Kelompok Pemeriksaan <span class="required">*</span></label>
                <input name="items[${i}][title]" value="${esc(data.title || '')}" placeholder="Contoh: Tampilan dari hasil las" required>
            </div>
            <div class="builder-children-wrap">
                <div class="builder-children-list">
                    ${children.map((c, j) => childRowHtml(i, j, c)).join('')}
                </div>
                <button type="button" class="button secondary small-btn js-add-child" style="margin-top: 8px;">+ Tambah Sub-Kriteria</button>
            </div>
        `;
        return div;
    }

    document.getElementById('add-single-item')?.addEventListener('click', () => {
        list.appendChild(createSingleCard());
        renumberCards();
    });

    document.getElementById('add-group-item')?.addEventListener('click', () => {
        list.appendChild(createGroupCard());
        renumberCards();
    });

    document.getElementById('add-cleanliness-block')?.addEventListener('click', () => {
        list.appendChild(createGroupCard(cleanlinessPreset));
        renumberCards();
    });

    list.addEventListener('click', (e) => {
        const target = e.target;
        const card = target.closest('.builder-card');
        if (!card) return;

        if (target.classList.contains('js-remove-card')) {
            card.remove();
            renumberCards();
            return;
        }
        if (target.classList.contains('js-move-up')) {
            const prev = card.previousElementSibling;
            if (prev) list.insertBefore(card, prev);
            renumberCards();
            return;
        }
        if (target.classList.contains('js-move-down')) {
            const next = card.nextElementSibling;
            if (next) list.insertBefore(next, card);
            renumberCards();
            return;
        }
        if (target.classList.contains('js-add-child')) {
            const parentIdx = card.dataset.idx;
            const childList = card.querySelector('.builder-children-list');
            const nextChild = parseInt(card.dataset.childNext || (childList.children.length + 10), 10);
            card.dataset.childNext = nextChild + 1;
            childList.insertAdjacentHTML('beforeend', childRowHtml(parentIdx, nextChild, {}));
            return;
        }
        if (target.classList.contains('js-remove-child')) {
            const row = target.closest('.builder-child-row');
            const childList = card.querySelector('.builder-children-list');
            if (row && childList.children.length > 1) {
                row.remove();
            } else {
                alert('Grup pemeriksaan harus memiliki minimal 1 sub-kriteria.');
            }
        }
    });

    list.addEventListener('change', (e) => {
        if (e.target.classList.contains('js-type-select')) {
            const container = e.target.closest('.builder-meta-grid, .builder-child-grid');
            const unitWrap = container?.querySelector('.js-unit-wrap');
            if (unitWrap) {
                unitWrap.style.display = e.target.value === 'number' ? '' : 'none';
            }
        }
    });

    renumberCards();
})();
</script>
@endpush
