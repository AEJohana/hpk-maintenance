<?php

namespace App\Services;

class Modules
{
    public static function all(): array
    {
        $master = [];
        foreach (['locations', 'machines', 'checklists', 'schedules'] as $module) {
            foreach (['view', 'create', 'update'] as $action) {
                $master[] = "$module.$action";
            }
        }

        return [
            'monitoring' => ['name' => 'Monitoring Mesin', 'description' => 'Pantau kondisi dan riwayat mesin.', 'route' => 'dashboard', 'permissions' => ['monitoring.view', 'machines.history', 'inspections.view']],
            'daily' => ['name' => 'Pemeriksaan Harian', 'description' => 'Scan mesin, isi checklist dan ajukan perpindahan antar area/lokasi.', 'route' => 'daily', 'permissions' => ['machines.history', 'inspections.view', 'inspections.scan', 'inspections.draft', 'inspections.submit', 'transfers.request']],
            'verification' => ['name' => 'Verifikasi Pemeriksaan', 'description' => 'Periksa hasil checklist dan kembalikan untuk revisi.', 'route' => 'reviews', 'permissions' => ['inspections.view', 'inspections.verify', 'inspections.revise']],
            'transfers' => ['name' => 'Verifikasi Perpindahan Mesin', 'description' => 'Setujui atau tolak perubahan penempatan area/lokasi mesin.', 'route' => 'reviews', 'permissions' => ['transfers.decide']],
            'ppm_request' => ['name' => 'PPM - Pemohon', 'description' => 'Ajukan permohonan perbaikan mesin/alat dan lakukan serah terima hasil perbaikan.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.create', 'ppm.handover']],
            'ppm_function_head' => ['name' => 'PPM - Kepala Fungsi', 'description' => 'Mengetahui dan menandatangani permohonan perbaikan dari seksi/fungsi.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.know']],
            'ppm_maintenance' => ['name' => 'PPM - Maintenance', 'description' => 'Terima PPM (generate No. P/P), catat petugas, tindakan perbaikan, sparepart, dan laporkan selesai.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.receive', 'ppm.work', 'ppm.report']],
            'ppm_maintenance_head' => ['name' => 'PPM - Kepala Maintenance', 'description' => 'Review pertimbangan kerusakan dan setujui penyelesaian perbaikan mesin.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.approve']],
            'daily_checksheets' => ['name' => 'Custom Daily Checksheet', 'description' => 'Kelola template daftar pemeriksaan harian (MTC-Fo-001), tetapkan ke mesin, dan cetak laporan bulanan.', 'route' => 'checksheets.index', 'permissions' => ['checklists.view', 'checklists.create', 'checklists.update', 'checklists.assign', 'checklists.report', 'inspections.view']],
            'pm_input' => ['name' => 'PM - Input Pemeriksaan', 'description' => 'Scan QR mesin dan isi formulir Preventive Maintenance berkala (1B/3B/6B/1T).', 'route' => 'pm.index', 'permissions' => ['pm.view', 'pm.scan', 'pm.create', 'pm.submit']],
            'pm_examine' => ['name' => 'PM - Pemeriksaan Laporan', 'description' => 'Review draft dan lakukan verifikasi Tahap 1 (Pemeriksaan) laporan Preventive Maintenance.', 'route' => 'pm.index', 'permissions' => ['pm.view', 'pm.preview', 'pm.examine']],
            'pm_approve' => ['name' => 'PM - Persetujuan Laporan', 'description' => 'Lakukan persetujuan Tahap 2 (Final) laporan Preventive Maintenance dan kunci dokumen cetak.', 'route' => 'pm.index', 'permissions' => ['pm.view', 'pm.preview', 'pm.approve']],
            'pm_export' => ['name' => 'PM - Cetak & Unduh Laporan', 'description' => 'Unduh laporan PM final (PDF/Excel), tandai status cetak, dan unduh Batch ZIP.', 'route' => 'pm.index', 'permissions' => ['pm.view', 'pm.preview', 'pm.export']],
            'pm_templates' => ['name' => 'PM - Form & Template Excel', 'description' => 'Kelola template form checklist PM, import Data Routing, pemetaan mesin, dan template cetak Excel (.xlsx).', 'route' => 'pm.forms.index', 'permissions' => ['pm.view', 'pm.forms.manage', 'pm.templates.manage', 'pm.import']],
            'master' => ['name' => 'Master Data', 'description' => 'Kelola lokasi, mesin, checklist dan jadwal.', 'route' => 'admin', 'permissions' => $master],
            'audit' => ['name' => 'Audit Aktivitas', 'description' => 'Lihat catatan tindakan pengguna.', 'route' => 'audit', 'permissions' => ['audit.view']],
        ];
    }

    public static function legacy(array $permissions): array
    {
        $modules = [];
        foreach (self::all() as $key => $module) {
            if (! array_diff($module['permissions'], $permissions)) {
                $modules[] = $key;
            }
        }

        return $modules;
    }
}
