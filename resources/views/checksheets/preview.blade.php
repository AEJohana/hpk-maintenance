@extends('layout')
@section('title', 'Preview Checksheet · '.$checklist->name)
@section('content')

<div class="form-back-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <a class="button secondary" href="{{ route('checksheets.index') }}">← Kembali ke Daftar Checksheet</a>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        @can('checklists.update')
            <a class="button secondary" href="{{ route('checksheets.edit', $checklist) }}">Edit Template</a>
        @endcan
        @can('checklists.assign')
            <a class="button" href="{{ route('checksheets.assign.form', $checklist) }}">Tetapkan ke Mesin</a>
        @endcan
    </div>
</div>

<div class="heading">
    <div>
        <h1>Preview: {{ $checklist->name }}</h1>
        <p class="muted">{{ $checklist->effectiveDocumentCode() }} · {{ count($structured) }} nomor pemeriksaan ({{ count($checklist->flatItems()) }} poin input)</p>
    </div>
</div>

<div class="card" style="margin-bottom: 20px;">
    <h2>1. Simulasi Tampilan Pengisian Operator (HP)</h2>
    <p class="muted">Begini tampilan butir pemeriksaan yang akan muncul saat operator memindai QR code mesin.</p>

    @foreach($structured as $entry)
        @if(!empty($entry['is_group']))
            <div class="item check-group-box">
                <h3 class="check-group-title">{{ $entry['number'] }}. {{ $entry['title'] }}</h3>
                <div class="check-sub-list">
                    @foreach($entry['children'] as $child)
                        <div class="check-sub-item">
                            <strong>{{ $entry['number'] }}.{{ $loop->iteration }} {{ $child['title'] }}</strong>
                            @if(!empty($child['standard']))
                                <div class="muted check-standard">{{ $child['standard'] }}</div>
                            @endif
                            <div class="choice-pills" style="margin-top: 8px; pointer-events: none; opacity: .9;">
                                @if(($child['type'] ?? 'condition') === 'condition')
                                    <span class="choice-pill-static choice-ok">V · OK</span>
                                    <span class="choice-pill-static choice-ng">X · NG</span>
                                    @if(!empty($child['allow_na']))
                                        <span class="choice-pill-static choice-na">NA</span>
                                    @endif
                                @else
                                    <span class="badge normal">Input Angka {{ !empty($child['unit']) ? '('.$child['unit'].')' : '' }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="item">
                <h3 style="margin: 0 0 4px;">{{ $entry['number'] }}. {{ $entry['title'] }}</h3>
                @if(!empty($entry['standard']))
                    <p class="muted check-standard">{{ $entry['standard'] }}</p>
                @endif
                <div class="choice-pills" style="margin-top: 8px; pointer-events: none; opacity: .9;">
                    @if(($entry['type'] ?? 'condition') === 'condition')
                        <span class="choice-pill-static choice-ok">V · OK</span>
                        <span class="choice-pill-static choice-ng">X · NG</span>
                        @if(!empty($entry['allow_na']))
                            <span class="choice-pill-static choice-na">NA</span>
                        @endif
                    @else
                        <span class="badge normal">Input Angka {{ !empty($entry['unit']) ? '('.$entry['unit'].')' : '' }}</span>
                    @endif
                </div>
            </div>
        @endif
    @endforeach
</div>

<div class="card">
    <h2>2. Simulasi Struktur Tabel Cetak Bulanan (MTC-Fo-001)</h2>
    <div class="table-wrap">
        <table class="mtc-preview-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 42px;">No</th>
                    <th rowspan="2" style="min-width: 240px;">Daftar Pemeriksaan</th>
                    <th colspan="7">Tanggal (contoh 1–7)</th>
                    <th rowspan="2">Keterangan</th>
                </tr>
                <tr>
                    @for($d = 1; $d <= 7; $d++)
                        <th style="width: 30px;">{{ $d }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @foreach($structured as $entry)
                    @if(!empty($entry['is_group']))
                        <tr>
                            <td rowspan="{{ count($entry['children']) + 1 }}" style="text-align: center;">{{ $entry['number'] }}</td>
                            <td style="font-weight: 600;">{{ $entry['title'] }}</td>
                            @for($d = 1; $d <= 7; $d++)<td style="background: #f8fafc;"></td>@endfor
                            <td rowspan="{{ count($entry['children']) + 1 }}"></td>
                        </tr>
                        @foreach($entry['children'] as $child)
                            <tr>
                                <td style="padding-left: 14px;">- {{ $child['title'] }}</td>
                                @for($d = 1; $d <= 7; $d++)<td style="text-align: center;"></td>@endfor
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td style="text-align: center;">{{ $entry['number'] }}</td>
                            <td>
                                <strong>{{ $entry['title'] }}</strong>
                                @if(!empty($entry['standard']))
                                    <div style="font-size: 11px; color: #475569;">{{ $entry['standard'] }}</div>
                                @endif
                            </td>
                            @for($d = 1; $d <= 7; $d++)<td style="text-align: center;"></td>@endfor
                            <td></td>
                        </tr>
                    @endif
                @endforeach
                <tr>
                    <td colspan="2"><strong>Inisial Pelaksana Preventive Maintenance Harian</strong></td>
                    @for($d = 1; $d <= 7; $d++)<td></td>@endfor
                    <td></td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="muted" style="margin-top: 10px; font-size: 12px;">
        Legenda: <strong>V</strong> = Good · <strong>X</strong> = No Good
        @if($hasAllowNa) · <strong>NA</strong> = Not Available @endif
        · Footer: <code>{{ $checklist->effectiveDocumentCode() }}</code>
    </p>
</div>
@endsection
