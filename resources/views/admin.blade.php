@php($tabs = $tabs ?? ['departments' => 'Bagian', 'locations' => 'Lokasi', 'machines' => 'Mesin', 'checklists' => 'Checklist', 'schedules' => 'Jadwal', 'users' => 'Akun'])
@php($targetView = ($mode === 'form') ? ($record ? "admin.{$tab}.edit" : "admin.{$tab}.create") : "admin.{$tab}.index")

@if(view()->exists($targetView))
    @include($targetView)
@else
    @extends('admin.layout')
    @section('admin_content')
        <div class="card"><p class="empty-state">Tampilan untuk modul {{ $tab }} belum tersedia.</p></div>
    @endsection
@endif
