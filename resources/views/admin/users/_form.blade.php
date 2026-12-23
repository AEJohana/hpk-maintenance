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
        <label for="user-dept">Bagian Penempatan</label>
        <select id="user-dept" name="department_id">
            <option value="">Tidak terikat bagian (Admin Pusat)</option>
            @foreach($departments as $d)
                <option value="{{ $d->id }}" @selected(old('department_id', $record?->department_id) == $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="user-loc">Lokasi / Line Penugasan (PIC Line)</label>
        <select id="user-loc" name="location_id">
            <option value="">Tidak terikat line spesifik</option>
            @foreach($locations as $l)
                <option value="{{ $l->id }}" @selected(old('location_id', $record?->location_id) == $l->id)>{{ $l->area }} / {{ $l->name }}</option>
            @endforeach
        </select>
        <small class="muted">Tentukan line agar aset mesin di line ini otomatis tampil di menu PIC.</small>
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
