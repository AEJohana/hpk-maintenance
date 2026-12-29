@php
    $selectedLocIds = collect(old('location_ids', $record ? $record->assignedLocationIds() : []))
        ->map(fn ($id) => (int) $id)
        ->all();
    $locationsByArea = ($locations ?? collect())->groupBy(fn ($l) => trim((string) ($l->area ?? '')) !== '' ? $l->area : 'Area Umum');
@endphp

<div class="grid">
    <div>
        <label for="user-name">Nama Lengkap <span class="required">*</span></label>
        <input id="user-name" name="name" value="{{ old('name', $record?->name) }}" required maxlength="100">
    </div>
    <div>
        <label for="user-username">Username Login <span class="required">*</span></label>
        <input id="user-username" type="text" name="username" value="{{ old('username', $record?->username) }}" required maxlength="100" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="Contoh: budi.santoso">
        <small class="muted">Gunakan huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).</small>
    </div>
</div>

<div class="grid">
    <div>
        <label for="user-pos">Jabatan</label>
        <input id="user-pos" name="position" value="{{ old('position', $record?->position) }}" placeholder="Contoh: Kepala Regu Aksesoris, Operator Las" maxlength="100">
    </div>
    <div>
        <label for="user-email">Email (Opsional)</label>
        <input id="user-email" type="email" name="email" value="{{ old('email', $record?->email) }}" maxlength="150" placeholder="Opsional, contoh: nama@perusahaan.co.id">
    </div>
</div>

<div class="grid">
    <div>
        <label for="user-type">Tipe Hak Akses</label>
        <select id="user-type" name="is_admin">
            <option value="0" @selected(!old('is_admin', $record?->is_admin))>Pengguna Modul Operasional</option>
            <option value="1" @selected(old('is_admin', $record?->is_admin))>Administrator Sistem</option>
        </select>
    </div>
    <div>
        <label for="user-pass">Kata Sandi {{ $record ? '(Kosongkan jika tidak diubah)' : '*' }}</label>
        <input id="user-pass" type="password" name="password" minlength="10" maxlength="100" autocomplete="new-password" @required(!$record)>
    </div>
</div>

<div>
    <label for="user-active">Status Akun</label>
    <select id="user-active" name="active">
        <option value="1" @selected(old('active', $record?->active ?? true) == 1)>Aktif</option>
        <option value="0" @selected(old('active', $record?->active ?? true) == 0)>Nonaktif</option>
    </select>
</div>

<fieldset class="form-section-card" style="margin-top: 18px;">
    <legend class="form-section-title">Area / Lokasi Penugasan (Multi-Lokasi)</legend>
    <p class="muted" style="margin-top: 0;">
        Satu akun dapat memegang <strong>beberapa area/lokasi sekaligus</strong>. Centang seluruh area/line yang menjadi tanggung jawab pengguna ini.
        Wajib minimal 1 lokasi untuk akun dengan modul <em>Pemeriksaan Harian</em>.
    </p>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 12px;">
        <input type="search" id="js-user-loc-search" placeholder="Cari nama area atau line..." style="flex: 1 1 220px; margin: 0;" autocomplete="off">
        <button type="button" class="button secondary small-btn" id="js-user-loc-all">Pilih Semua</button>
        <button type="button" class="button secondary small-btn" id="js-user-loc-none">Kosongkan</button>
        <span class="badge normal" id="js-user-loc-count">{{ count($selectedLocIds) }} lokasi dipilih</span>
    </div>

    @if($locationsByArea->isEmpty())
        <p class="muted">Belum ada data lokasi aktif. Tambahkan lokasi pada tab <strong>Lokasi</strong> terlebih dahulu.</p>
    @else
        <div id="js-user-loc-list" style="display: flex; flex-direction: column; gap: 12px; max-height: 320px; overflow-y: auto; padding: 2px;">
            @foreach($locationsByArea as $areaName => $areaLocations)
                <div class="js-loc-area-group">
                    <div style="font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); margin-bottom: 6px;">
                        {{ $areaName }}
                    </div>
                    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 8px;">
                        @foreach($areaLocations as $l)
                            <label class="js-user-loc-item" data-search="{{ mb_strtolower($areaName.' '.$l->name) }}" style="border: 1px solid var(--line); padding: 9px 11px; border-radius: 8px; background: #fafbfc; min-height: auto; display: flex; align-items: center; gap: 8px; cursor: pointer;">
                                <input type="checkbox" class="js-user-loc-cb" name="location_ids[]" value="{{ $l->id }}" @checked(in_array((int) $l->id, $selectedLocIds, true))>
                                <span><strong>{{ $l->name }}</strong></span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    @error('location_ids')
        <small style="color: var(--ng); display: block; margin-top: 8px; font-weight: 600;">{{ $message }}</small>
    @enderror
</fieldset>

<fieldset class="form-section-card" style="margin-top: 18px;">
    <legend class="form-section-title">Akses Modul Pengguna</legend>
    <p class="muted">Centang modul yang dapat diakses oleh akun ini. Administrator secara default memiliki izin mengelola seluruh modul.</p>
    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));">
        @foreach($moduleCatalog as $key => $module)
            <label style="border: 1px solid var(--line); padding: 12px; border-radius: 8px; background: #fafbfc; min-height: auto;">
                <input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, old('modules', $record?->modules()->pluck('module')->all() ?? [])))>
                <div>
                    <strong>{{ $module['name'] }}</strong>
                    <small class="muted" style="display:block;">{{ $module['description'] }}</small>
                </div>
            </label>
        @endforeach
    </div>
</fieldset>

<script>
(function () {
    const searchInput = document.getElementById('js-user-loc-search');
    const items = Array.from(document.querySelectorAll('.js-user-loc-item'));
    const groups = Array.from(document.querySelectorAll('.js-loc-area-group'));
    const cbs = Array.from(document.querySelectorAll('.js-user-loc-cb'));
    const countEl = document.getElementById('js-user-loc-count');

    const syncCount = () => {
        if (countEl) {
            countEl.textContent = cbs.filter((cb) => cb.checked).length + ' lokasi dipilih';
        }
    };

    cbs.forEach((cb) => cb.addEventListener('change', syncCount));

    document.getElementById('js-user-loc-all')?.addEventListener('click', () => {
        items.forEach((el) => {
            if (!el.hidden) {
                const cb = el.querySelector('.js-user-loc-cb');
                if (cb) cb.checked = true;
            }
        });
        syncCount();
    });

    document.getElementById('js-user-loc-none')?.addEventListener('click', () => {
        cbs.forEach((cb) => { cb.checked = false; });
        syncCount();
    });

    searchInput?.addEventListener('input', () => {
        const q = searchInput.value.trim().toLowerCase();
        items.forEach((el) => {
            el.hidden = q !== '' && !(el.dataset.search || '').includes(q);
        });
        groups.forEach((g) => {
            const anyVisible = Array.from(g.querySelectorAll('.js-user-loc-item')).some((el) => !el.hidden);
            g.hidden = !anyVisible;
        });
    });

    syncCount();
})();
</script>
