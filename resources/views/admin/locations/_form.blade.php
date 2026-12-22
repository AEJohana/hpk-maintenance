<div class="grid">
    <div>
        <label for="loc-name">Nama Lokasi / Line / Ruangan <span class="required">*</span></label>
        <input id="loc-name" name="name" value="{{ old('name', $record?->name) }}" required maxlength="100" placeholder="Contoh: Line 1 Body 4, Workshop Machining">
    </div>
    <div>
        <label for="loc-area">Area / Gedung <span class="required">*</span></label>
        <input id="loc-area" name="area" value="{{ old('area', $record?->area) }}" required maxlength="100" placeholder="Contoh: Area Pabrik, Gedung A">
    </div>
</div>
<div>
    <label for="loc-active">Status Lokasi</label>
    <select id="loc-active" name="active">
        <option value="1" @selected(old('active', $record?->active ?? true) == 1)>Aktif</option>
        <option value="0" @selected(old('active', $record?->active ?? true) == 0)>Nonaktif</option>
    </select>
</div>
