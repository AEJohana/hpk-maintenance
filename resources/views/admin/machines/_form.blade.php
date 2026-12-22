<!-- SECTION 1: IDENTITAS & PENEMPATAN MESIN -->
<fieldset class="form-section-card">
    <legend class="form-section-title">1. Identitas & Penempatan Mesin</legend>
    <div class="grid">
        <div>
            <label for="machine-code">Kode Mesin <span class="required">*</span></label>
            <input id="machine-code" name="code" value="{{ old('code', $record?->code) }}" required maxlength="100" placeholder="Contoh: GMAW-003">
        </div>
        <div>
            <label for="machine-name">Nama Jenis Mesin <span class="required">*</span></label>
            <input id="machine-name" name="name" value="{{ old('name', $record?->name) }}" required maxlength="150" placeholder="Contoh: MESIN LAS GMAW">
        </div>
    </div>

    <div class="grid">
        <div>
            <label for="machine-dept">Bagian Penanggung Jawab <span class="required">*</span></label>
            <select id="machine-dept" name="department_id" required>
                <option value="">Pilih bagian</option>
                @foreach($departments as $d)
                    <option value="{{ $d->id }}" @selected(old('department_id', $record?->department_id) == $d->id)>{{ $d->name }}</option>
                @endforeach
            </select>
            @if($record)
                <small class="muted">Perubahan bagian dilakukan via modul permintaan perpindahan mesin.</small>
            @endif
        </div>
        <div>
            <label for="machine-loc">Lokasi Penempatan Fisik <span class="required">*</span></label>
            <select id="machine-loc" name="location_id" required>
                <option value="">Pilih lokasi</option>
                @foreach($locations as $l)
                    <option value="{{ $l->id }}" @selected(old('location_id', $record?->location_id) == $l->id)>{{ $l->area }} / {{ $l->name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="grid">
        <div>
            <label for="machine-form">Template Formulir Ceklist Terkait</label>
            <select id="machine-form" name="form_name">
                <option value="">Tidak terhubung ke formulir</option>
                @foreach($checklists as $c)
                    <option value="{{ $c->name }}" @selected(old('form_name', $record?->form_name) === $c->name)>{{ $c->name }}</option>
                @endforeach
            </select>
            <small class="muted">Saat diisi, jadwal daily harian mesin akan disinkronkan otomatis.</small>
        </div>
        <div>
            <label for="machine-qr">Format Nilai QR Code (Otomatis bila dikosongkan)</label>
            <input id="machine-qr" name="qr_value" value="{{ old('qr_value', $record?->qr_value) }}" placeholder="Contoh: GMAW / GMAW-003 / PRD Maintenance - GMAW" maxlength="255">
            <small class="muted">Standar format: [Nama Mesin] / [Nomor Mesin] / [Nama Form Pemeriksaan]</small>
        </div>
    </div>
</fieldset>

<!-- SECTION 2: SPESIFIKASI TEKNIS -->
<fieldset class="form-section-card">
    <legend class="form-section-title">2. Spesifikasi Teknis Mesin</legend>
    <div class="grid">
        <div>
            <label for="machine-brand">Merk / Pabrikan</label>
            <input id="machine-brand" name="brand" value="{{ old('brand', $record?->brand) }}" maxlength="100" placeholder="Contoh: Miller, Panasonic, Taichuan">
        </div>
        <div>
            <label for="machine-model">Model / Tipe</label>
            <input id="machine-model" name="model" value="{{ old('model', $record?->model) }}" maxlength="100" placeholder="Contoh: CP-302, YD-350GR4">
        </div>
    </div>

    <div class="grid">
        <div>
            <label for="machine-kw">Daya Listrik (KW)</label>
            <input id="machine-kw" type="number" step="0.01" name="power_kw" value="{{ old('power_kw', $record?->power_kw) }}" placeholder="Contoh: 18.5">
        </div>
        <div>
            <label for="machine-hp">Daya Listrik (HP)</label>
            <input id="machine-hp" type="number" step="0.01" name="power_hp" value="{{ old('power_hp', $record?->power_hp) }}" placeholder="Contoh: 25">
        </div>
        <div>
            <label for="machine-cap">Kapasitas Kerja</label>
            <input id="machine-cap" name="capacity" value="{{ old('capacity', $record?->capacity) }}" placeholder="Contoh: 350A, 5 Ton, 3000 RPM" maxlength="100">
        </div>
    </div>

    <div class="grid">
        <div>
            <label for="machine-sn">Nomor Seri (Serial Number)</label>
            <input id="machine-sn" name="serial_number" value="{{ old('serial_number', $record?->serial_number) }}" maxlength="100">
        </div>
        <div>
            <label for="machine-asset">Nomor Aset</label>
            <input id="machine-asset" name="asset_number" value="{{ old('asset_number', $record?->asset_number) }}" maxlength="100">
        </div>
        <div>
            <label for="machine-po">Nomor Purchase Order (PO)</label>
            <input id="machine-po" name="po_number" value="{{ old('po_number', $record?->po_number) }}" maxlength="100">
        </div>
    </div>
</fieldset>

<!-- SECTION 3: STATUS & KONDISI OPERASIONAL -->
<fieldset class="form-section-card">
    <legend class="form-section-title">3. Status & Kondisi Operasional</legend>
    <div class="grid">
        <div>
            <label for="machine-condition">Kondisi Fisik</label>
            <input id="machine-condition" name="condition" value="{{ old('condition', $record?->condition ?? 'Baik') }}" maxlength="50" placeholder="Baik / Rusak / Perbaikan">
        </div>
        <div>
            <label for="machine-percent">Persentase Kondisi (%)</label>
            <input id="machine-percent" type="number" min="0" max="100" name="condition_percentage" value="{{ old('condition_percentage', $record?->condition_percentage ?? 100) }}">
        </div>
        <div>
            <label for="machine-opstatus">Status Operasional</label>
            @php($currentStatus = old('machine_status', $record?->machine_status ?? 'Beroperasi'))
            <select id="machine-opstatus" name="machine_status">
                @foreach(['Beroperasi', 'Stand by', 'Dalam perbaikan', 'Trial', 'Nonaktif'] as $stOpt)
                    <option value="{{ $stOpt }}" @selected(strtolower(trim((string) $currentStatus)) === strtolower($stOpt))>{{ $stOpt }}</option>
                @endforeach
            </select>
            <small class="muted">Mengubah ke Stand by atau Beroperasi otomatis tercatat di riwayat standby.</small>
        </div>
    </div>

    <div class="grid">
        <div>
            <label for="machine-received">Tanggal Diterima</label>
            <input id="machine-received" type="date" name="received_date" value="{{ old('received_date', $record?->received_date?->toDateString()) }}">
        </div>
        <div>
            <label for="machine-opdate">Tanggal Mulai Beroperasi</label>
            <input id="machine-opdate" type="date" name="operational_date" value="{{ old('operational_date', $record?->operational_date?->toDateString()) }}">
        </div>
        <div>
            <label for="machine-active">Status Master Mesin <span class="required">*</span></label>
            <select id="machine-active" name="active">
                <option value="1" @selected(old('active', $record?->active ?? true) == 1)>Aktif (Dapat dipindai & dijadwalkan)</option>
                <option value="0" @selected(old('active', $record?->active ?? true) == 0)>Nonaktif (Dinonaktifkan / Tidak muncul)</option>
            </select>
        </div>
    </div>
</fieldset>
