<?php

namespace App\Services;

class Modules
{
    public static function all(): array
    {
        $master = [];
        foreach (['departments', 'locations', 'machines', 'checklists', 'schedules'] as $module) {
            foreach (['view', 'create', 'update'] as $action) {
                $master[] = "$module.$action";
            }
        }

        return [
            'monitoring' => ['name' => 'Monitoring Mesin', 'description' => 'Pantau kondisi dan riwayat mesin.', 'route' => 'dashboard', 'permissions' => ['monitoring.view', 'machines.history', 'inspections.view']],
            'daily' => ['name' => 'Pemeriksaan Harian', 'description' => 'Scan mesin, isi checklist dan ajukan perpindahan antarbagian.', 'route' => 'daily', 'permissions' => ['machines.history', 'inspections.view', 'inspections.scan', 'inspections.draft', 'inspections.submit', 'transfers.request']],
            'verification' => ['name' => 'Verifikasi Pemeriksaan', 'description' => 'Periksa hasil checklist dan kembalikan untuk revisi.', 'route' => 'reviews', 'permissions' => ['inspections.view', 'inspections.verify', 'inspections.revise']],
            'transfers' => ['name' => 'Verifikasi Perpindahan Mesin', 'description' => 'Setujui atau tolak perubahan bagian penanggung jawab.', 'route' => 'reviews', 'permissions' => ['transfers.decide']],
            'ppm_request' => ['name' => 'PPM - Pemohon', 'description' => 'Ajukan permohonan perbaikan mesin/alat dan lakukan serah terima hasil perbaikan.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.create', 'ppm.handover']],
            'ppm_function_head' => ['name' => 'PPM - Kepala Fungsi', 'description' => 'Mengetahui dan menandatangani permohonan perbaikan dari seksi/fungsi.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.know']],
            'ppm_maintenance' => ['name' => 'PPM - Maintenance', 'description' => 'Terima PPM (generate No. P/P), catat petugas, tindakan perbaikan, sparepart, dan laporkan selesai.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.receive', 'ppm.work', 'ppm.report']],
            'ppm_maintenance_head' => ['name' => 'PPM - Kepala Maintenance', 'description' => 'Review pertimbangan kerusakan dan setujui penyelesaian perbaikan mesin.', 'route' => 'ppm.index', 'permissions' => ['ppm.view', 'ppm.approve']],
            'daily_checksheets' => ['name' => 'Custom Daily Checksheet', 'description' => 'Kelola template daftar pemeriksaan harian (MTC-Fo-001), tetapkan ke mesin, dan cetak laporan bulanan.', 'route' => 'checksheets.index', 'permissions' => ['checklists.view', 'checklists.create', 'checklists.update', 'checklists.assign', 'checklists.report', 'inspections.view']],
            'master' => ['name' => 'Master Data', 'description' => 'Kelola bagian, lokasi, mesin, checklist dan jadwal.', 'route' => 'admin', 'permissions' => $master],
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
