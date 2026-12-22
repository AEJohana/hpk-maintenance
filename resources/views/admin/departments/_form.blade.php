<div>
    <label for="dept-name">Nama Bagian / Departemen <span class="required">*</span></label>
    <input id="dept-name" name="name" value="{{ old('name', $record?->name) }}" required maxlength="100" placeholder="Contoh: Produksi, Maintenance, Logistik">
</div>
<div>
    <label for="dept-active">Status Bagian</label>
    <select id="dept-active" name="active">
        <option value="1" @selected(old('active', $record?->active ?? true) == 1)>Aktif</option>
        <option value="0" @selected(old('active', $record?->active ?? true) == 0)>Nonaktif</option>
    </select>
</div>
