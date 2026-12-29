@extends('layout')
@section('title', $record ? 'Edit Form PM' : 'Buat Form PM Baru')
@section('content')
@php
    $isEdit = $record !== null;
    $selectedPeriods = old('supported_periods', $isEdit ? $record->supportedPeriodsList() : ['1_bulan', '3_bulan', '6_bulan']);
    $items = old('items', $isEdit ? $record->normalizedSchema() : [[
        'section' => 'Pemeriksaan Umum',
        'label' => '',
        'excel_tag' => '',
        'type' => 'condition',
        'options' => 'OK, NG, NA',
        'unit' => '',
        'allow_na' => true,
        'required' => true,
        'photo_rule' => 'optional',
        'period_scopes' => [],
    ]]);
@endphp

<div class="heading">
    <div>
        <h1>{{ $isEdit ? 'Edit Form PM: ' . $record->name : 'Buat Form PM Baru' }}</h1>
        <p class="muted">Atur daftar pertanyaan pemeriksaan, tipe input, cakupan periode, dan tag placeholder <code>[...]</code> untuk template Excel.</p>
    </div>
    <div class="heading-actions">
        <a class="button secondary" href="{{ route('pm.forms.index') }}">Kembali</a>
    </div>
</div>

<form method="post" action="{{ $isEdit ? route('pm.forms.update', $record) : route('pm.forms.store') }}" class="stack">
    @csrf
    <section class="card stack">
        <h2>Informasi Dasar Form</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px;">
            <div>
                <label for="pmf-name">Nama Form PM <span style="color: var(--ng);">*</span></label>
                <input id="pmf-name" type="text" name="name" value="{{ old('name', $record->name ?? '') }}" required placeholder="Contoh: Maintenance - Bandsaw 98&quot;">
            </div>
            <div>
                <label for="pmf-code">Kode Form (Opsional)</label>
                <input id="pmf-code" type="text" name="code" value="{{ old('code', $record->code ?? '') }}" placeholder="Contoh: PM-BANDSAW-98">
            </div>
        </div>
        <div>
            <label for="pmf-desc">Deskripsi / Catatan</label>
            <textarea id="pmf-desc" name="description" rows="2" placeholder="Keterangan singkat ruang lingkup mesin...">{{ old('description', $record->description ?? '') }}</textarea>
        </div>
        <div>
            <label>Periode yang Didukung <span style="color: var(--ng);">*</span></label>
            <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-top: 6px;">
                @foreach($periods as $pk => $pl)
                    <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                        <input type="checkbox" name="supported_periods[]" value="{{ $pk }}" @checked(in_array($pk, (array) $selectedPeriods, true))>
                        <span>{{ $pl }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div>
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" @checked(old('active', $record->active ?? true))>
                <span>Form Aktif</span>
            </label>
        </div>
    </section>

    <section class="card stack">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div>
                <h2 style="margin: 0;">Daftar Item Pemeriksaan</h2>
                <p class="muted" style="margin: 4px 0 0; font-size: 13px;">Kosongkan <em>Tag Excel</em> untuk otomatis memakai teks Label sebagai placeholder <code>[Label]</code>. Kosongkan centang periode item agar tampil di semua periode.</p>
            </div>
            <button type="button" id="pm-add-item-btn" class="button">+ Tambah Item</button>
        </div>

        <div id="pm-builder-items" class="stack" data-next-index="{{ count($items) }}">
            @foreach($items as $idx => $item)
                @php
                    $optText = is_array($item['options'] ?? null) ? implode(', ', $item['options']) : (string) ($item['options'] ?? '');
                    $itemScopes = (array) ($item['period_scopes'] ?? []);
                @endphp
                <div class="pm-builder-row" style="padding: 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--ground);">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; gap: 8px;">
                        <strong data-pm-row-num>#{{ $loop->iteration }}</strong>
                        <div style="display: flex; gap: 6px;">
                            <button type="button" class="button secondary small-btn" data-pm-move-up title="Naikkan">↑</button>
                            <button type="button" class="button secondary small-btn" data-pm-move-down title="Turunkan">↓</button>
                            <button type="button" class="button btn-deactivate small-btn" data-pm-remove-row>Hapus</button>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
                        <div>
                            <label>Bagian / Seksi</label>
                            <input type="text" name="items[{{ $idx }}][section]" value="{{ $item['section'] ?? '' }}" placeholder="Contoh: Sistem Hidrolik">
                        </div>
                        <div>
                            <label>Pertanyaan / Item <span style="color: var(--ng);">*</span></label>
                            <input type="text" name="items[{{ $idx }}][label]" value="{{ $item['label'] ?? '' }}" required placeholder="Contoh: Cek tekanan oli">
                        </div>
                        <div>
                            <label>Tag Excel <code>[...]</code> (Opsional)</label>
                            <input type="text" name="items[{{ $idx }}][excel_tag]" value="{{ $item['excel_tag'] ?? '' }}" placeholder="Default sama dengan Pertanyaan">
                        </div>
                        <div>
                            <label>Tipe Input</label>
                            <select name="items[{{ $idx }}][type]" data-pm-field-type>
                                @foreach($fieldTypes as $tk => $tl)
                                    <option value="{{ $tk }}" @selected(($item['type'] ?? 'condition') === $tk)>{{ $tl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div data-pm-choice-wrap>
                            <label>Opsi Pilihan (pisahkan koma)</label>
                            <input type="text" name="items[{{ $idx }}][options]" value="{{ $optText }}" placeholder="Baik, Cukup, Kurang">
                        </div>
                        <div data-pm-unit-wrap>
                            <label>Satuan Angka</label>
                            <input type="text" name="items[{{ $idx }}][unit]" value="{{ $item['unit'] ?? '' }}" placeholder="bar / °C / mm / A">
                        </div>
                        <div>
                            <label>Aturan Foto</label>
                            <select name="items[{{ $idx }}][photo_rule]">
                                @foreach($photoRules as $prk => $prl)
                                    <option value="{{ $prk }}" @selected(($item['photo_rule'] ?? 'optional') === $prk)>{{ $prl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center; margin-top: 10px; font-size: 13px;">
                        <label style="display: inline-flex; align-items: center; gap: 6px;">
                            <input type="hidden" name="items[{{ $idx }}][required]" value="0">
                            <input type="checkbox" name="items[{{ $idx }}][required]" value="1" @checked($item['required'] ?? true)>
                            <span>Wajib diisi</span>
                        </label>
                        <label data-pm-na-wrap style="display: inline-flex; align-items: center; gap: 6px;">
                            <input type="hidden" name="items[{{ $idx }}][allow_na]" value="0">
                            <input type="checkbox" name="items[{{ $idx }}][allow_na]" value="1" @checked($item['allow_na'] ?? true)>
                            <span>Izinkan N/A</span>
                        </label>
                        <span class="muted">Khusus Periode:</span>
                        @foreach($periods as $pk => $pl)
                            <label style="display: inline-flex; align-items: center; gap: 4px;">
                                <input type="checkbox" name="items[{{ $idx }}][period_scopes][]" value="{{ $pk }}" @checked(in_array($pk, $itemScopes, true))>
                                <span>{{ $pl }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div class="actions">
            <button type="submit" class="button">{{ $isEdit ? 'Simpan Perubahan Form' : 'Simpan Form PM' }}</button>
            <a class="button secondary" href="{{ route('pm.forms.index') }}">Batal</a>
        </div>
    </section>
</form>

<template id="pm-builder-row-template">
    <div class="pm-builder-row" style="padding: 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--ground);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; gap: 8px;">
            <strong data-pm-row-num>#</strong>
            <div style="display: flex; gap: 6px;">
                <button type="button" class="button secondary small-btn" data-pm-move-up title="Naikkan">↑</button>
                <button type="button" class="button secondary small-btn" data-pm-move-down title="Turunkan">↓</button>
                <button type="button" class="button btn-deactivate small-btn" data-pm-remove-row>Hapus</button>
            </div>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
            <div>
                <label>Bagian / Seksi</label>
                <input type="text" name="items[__INDEX__][section]" placeholder="Contoh: Sistem Kelistrikan">
            </div>
            <div>
                <label>Pertanyaan / Item <span style="color: var(--ng);">*</span></label>
                <input type="text" name="items[__INDEX__][label]" required placeholder="Masukkan pertanyaan checklist">
            </div>
            <div>
                <label>Tag Excel <code>[...]</code> (Opsional)</label>
                <input type="text" name="items[__INDEX__][excel_tag]" placeholder="Default sama dengan Pertanyaan">
            </div>
            <div>
                <label>Tipe Input</label>
                <select name="items[__INDEX__][type]" data-pm-field-type>
                    @foreach($fieldTypes as $tk => $tl)
                        <option value="{{ $tk }}">{{ $tl }}</option>
                    @endforeach
                </select>
            </div>
            <div data-pm-choice-wrap>
                <label>Opsi Pilihan (pisahkan koma)</label>
                <input type="text" name="items[__INDEX__][options]" placeholder="Baik, Cukup, Kurang">
            </div>
            <div data-pm-unit-wrap>
                <label>Satuan Angka</label>
                <input type="text" name="items[__INDEX__][unit]" placeholder="bar / °C / mm / A">
            </div>
            <div>
                <label>Aturan Foto</label>
                <select name="items[__INDEX__][photo_rule]">
                    @foreach($photoRules as $prk => $prl)
                        <option value="{{ $prk }}">{{ $prl }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center; margin-top: 10px; font-size: 13px;">
            <label style="display: inline-flex; align-items: center; gap: 6px;">
                <input type="hidden" name="items[__INDEX__][required]" value="0">
                <input type="checkbox" name="items[__INDEX__][required]" value="1" checked>
                <span>Wajib diisi</span>
            </label>
            <label data-pm-na-wrap style="display: inline-flex; align-items: center; gap: 6px;">
                <input type="hidden" name="items[__INDEX__][allow_na]" value="0">
                <input type="checkbox" name="items[__INDEX__][allow_na]" value="1" checked>
                <span>Izinkan N/A</span>
            </label>
            <span class="muted">Khusus Periode:</span>
            @foreach($periods as $pk => $pl)
                <label style="display: inline-flex; align-items: center; gap: 4px;">
                    <input type="checkbox" name="items[__INDEX__][period_scopes][]" value="{{ $pk }}">
                    <span>{{ $pl }}</span>
                </label>
            @endforeach
        </div>
    </div>
</template>
@endsection
@push('scripts')
<script src="{{ asset('pm.js') }}?v={{ filemtime(public_path('pm.js')) }}" defer></script>
@endpush
