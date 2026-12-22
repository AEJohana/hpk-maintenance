<div class="grid">
    <div>
        <label for="sched-machine">Pilih Mesin <span class="required">*</span></label>
        <select id="sched-machine" name="machine_id" required>
            <option value="">Pilih mesin</option>
            @foreach($machines as $m)
                <option value="{{ $m->id }}" @selected(old('machine_id', $record?->machine_id) == $m->id)>{{ $m->code }} · {{ $m->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="sched-checklist">Pilih Template Checklist <span class="required">*</span></label>
        <select id="sched-checklist" name="checklist_id" required>
            <option value="">Pilih template checklist</option>
            @foreach($checklists as $c)
                <option value="{{ $c->id }}" @selected(old('checklist_id', $record?->checklist_id) == $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="grid">
    <div>
        <label for="sched-period">Periode Pemeriksaan <span class="required">*</span></label>
        <select id="sched-period" name="period">
            @foreach(['daily' => 'Daily (Harian)', 'monthly' => 'Monthly (Bulanan)', 'quarterly' => '3 Bulanan', 'semiannual' => '6 Bulanan'] as $p => $plabel)
                <option value="{{ $p }}" @selected(old('period', $record?->period) === $p)>{{ $plabel }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="sched-starts">Tanggal Mulai Berlaku <span class="required">*</span></label>
        <input id="sched-starts" type="date" name="starts_on" value="{{ old('starts_on', $record?->starts_on?->toDateString() ?? today()->toDateString()) }}" required>
    </div>
</div>

<label>Hari Kerja Aktif Pemeriksaan (Senin – Minggu)</label>
<div class="row" style="margin-bottom: 16px;">
    @foreach([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'] as $n => $day)
        <label style="min-height: auto; cursor: pointer;">
            <input type="checkbox" name="weekdays[]" value="{{ $n }}" @checked(in_array($n, old('weekdays', $record?->weekdays ?? [1, 2, 3, 4, 5, 6, 7])))> {{ $day }}
        </label>
    @endforeach
</div>

<div>
    <label for="sched-active">Status Jadwal</label>
    <select id="sched-active" name="active">
        <option value="1" @selected(old('active', $record?->active ?? true) == 1)>Aktif</option>
        <option value="0" @selected(old('active', $record?->active ?? true) == 0)>Nonaktif</option>
    </select>
</div>
