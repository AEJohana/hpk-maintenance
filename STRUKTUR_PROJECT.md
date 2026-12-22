# Struktur File dan Fungsi HPK Maintenance

Dokumen ini menjelaskan struktur proyek dan fungsi file secara singkat berdasarkan kode yang tersedia. HPK Maintenance adalah aplikasi **Laravel 10** untuk pemeriksaan harian mesin melalui QR, monitoring kondisi, verifikasi hasil, perpindahan mesin, serta pengelolaan akun dan master data.

## 1. Gambaran struktur folder

```text
hpk-maintenance/
|-- app/                    Logika aplikasi PHP
|   |-- Console/            Perintah terminal dan pengaturan scheduler
|   |   `-- Commands/       Perintah khusus maintenance
|   |-- Exceptions/         Penanganan kesalahan aplikasi
|   |-- Http/
|   |   |-- Controllers/    Penanganan permintaan dari pengguna
|   |   |-- Middleware/     Pemeriksaan sebelum/sesudah permintaan diproses
|   |   `-- Kernel.php      Pendaftaran middleware HTTP
|   |-- Models/             Representasi tabel dan relasi database
|   |-- Policies/           Aturan akses terhadap data
|   |-- Providers/          Pendaftaran layanan, route, dan otorisasi
|   `-- Services/           Logika proses dan akses yang dipakai bersama
|-- bootstrap/              Inisialisasi Laravel dan cache bootstrap
|-- config/                 Konfigurasi aplikasi
|-- database/
|   |-- data/               Sumber data impor mesin
|   |-- factories/          Pembuat data untuk pengujian
|   |-- migrations/         Riwayat pembuatan/perubahan struktur database
|   `-- seeders/            Pengisian data awal/impor
|-- public/                 Titik masuk web dan aset yang diakses browser
|   `-- vendor/             Library JavaScript pihak ketiga untuk scanner
|-- resources/
|   |-- css/                Sumber CSS untuk Vite
|   |-- js/                 Sumber JavaScript untuk Vite
|   `-- views/              Template halaman Blade
|-- routes/                 Pemetaan URL, API, perintah, dan channel
|-- storage/
|   |-- app/                Berkas aplikasi dan backup privat
|   |-- framework/          Cache, session, hasil kompilasi view, dan data tes
|   `-- logs/               Log aplikasi
|-- tests/
|   |-- Feature/            Pengujian alur fitur aplikasi
|   `-- Unit/               Pengujian unit
|-- vendor/                 Dependency PHP yang dikelola Composer
|-- artisan                 Program terminal Laravel
|-- composer.json           Daftar dependency dan konfigurasi PHP
|-- package.json            Dependency dan perintah frontend
|-- README.md               Panduan instalasi dan penggunaan
`-- STRUKTUR_PROJECT.md     Dokumentasi struktur proyek ini
```

Isi dependency di `vendor/`, cache, log, dan berkas hasil proses tidak dirinci satu per satu karena dikelola library atau dibuat otomatis.

## 2. File pada direktori utama

| File | Fungsi singkat |
| --- | --- |
| `README.md` | Panduan instalasi, konfigurasi awal, penggunaan, upgrade, dan pengujian. |
| `GEMINI.md` | Aturan arsitektur, penamaan tabel, model, format QR, dan standar pengembangan. |
| `AGENTS.md` | Mengarahkan agen pengembang agar mengikuti `GEMINI.md`. |
| `STRUKTUR_PROJECT.md` | Peta folder dan penjelasan fungsi file proyek. |
| `artisan` | Menjalankan perintah Laravel, seperti migrasi, server lokal, dan pengujian. |
| `composer.json` | Menentukan dependency PHP, autoload namespace, dan script Composer. |
| `composer.lock` | Mengunci versi dependency PHP agar instalasi konsisten. |
| `package.json` | Mendefinisikan dependency frontend serta perintah `dev` dan `build`. |
| `vite.config.js` | Menetapkan sumber CSS/JavaScript yang diproses Vite. |
| `phpunit.xml` | Konfigurasi pengujian; database tes memakai SQLite in-memory. |
| `.env` | Konfigurasi lingkungan lokal, seperti koneksi database dan kunci aplikasi. |
| `.env.example` | Contoh variabel lingkungan untuk instalasi baru. |
| `.env.production` | Berkas konfigurasi untuk lingkungan produksi; penggunaannya mengikuti cara deployment. |
| `.editorconfig` | Menyamakan pengaturan editor, indentasi, dan format teks. |
| `.gitattributes` | Mengatur perlakuan Git terhadap file, seperti normalisasi akhir baris. |
| `.gitignore` | Menentukan file/folder yang diabaikan Git. |
| `.phpunit.result.cache` | Cache hasil PHPUnit yang dibuat otomatis. |

Folder `.git/` menyimpan metadata dan riwayat versi. Nilai konfigurasi lingkungan tidak dicantumkan dalam dokumentasi ini.

## 3. Folder `app/`: logika aplikasi

### `app/Http/Controllers/`

Controller menerima permintaan, memvalidasi data, memanggil proses aplikasi, lalu mengembalikan halaman atau respons.

| File | Fungsi singkat |
| --- | --- |
| `Controller.php` | Kelas dasar bagi controller lain. |
| `AuthController.php` | Memproses login, session pengguna, dan logout. |
| `DashboardController.php` | Menampilkan monitoring, detail/riwayat mesin, aset line pengguna, dan QR untuk dicetak atau diunduh sebagai SVG. |
| `DailyCheckController.php` | Memproses hasil scan, membuka pemeriksaan, menyimpan draft/mengirim hasil, mengajukan perpindahan, serta menyajikan foto privat. |
| `ReviewController.php` | Menampilkan antrean verifikasi, memverifikasi/mengembalikan pemeriksaan, serta menyetujui/menolak perpindahan bagian dan lokasi mesin. |
| `AdminController.php` | Mengelola bagian, lokasi, mesin, komponen, checklist, jadwal, akun, akses modul, pencarian, dan status aktif. |
| `AccessController.php` | Mengarahkan halaman akses akun ke administrasi pengguna dan menampilkan audit aktivitas. Method penyimpanan akses lama mengembalikan 404. |

### `app/Services/`

| File | Fungsi singkat |
| --- | --- |
| `DailyCheckService.php` | Membuka/menggunakan pemeriksaan harian yang sudah ada, memeriksa jadwal, menyimpan snapshot checklist, dan membuat pengajuan perpindahan. |
| `Access.php` | Menyediakan daftar izin, pemeriksaan hak akses, serta pembatasan query/objek menurut cabang. |
| `Modules.php` | Mendefinisikan modul dan izin tiap modul, termasuk pemetaan izin lama ke modul akun pribadi. |

### `app/Models/`

Model menghubungkan kode PHP dengan tabel database melalui Eloquent. Awalan **`mstrs_`** menandai data master, sedangkan **`trnks_`** menandai data transaksi dan aktivitas.

| File | Tabel | Fungsi singkat |
| --- | --- | --- |
| `User.php` | `mstrs_users` | Akun, status administrator, akses modul, bagian/lokasi, dan query aset pengguna. |
| `UserModule.php` | `mstrs_user_modules` | Pemetaan modul yang diberikan kepada akun. |
| `Branch.php` | `mstrs_branches` | Data cabang untuk pembatasan data yang dipertahankan dari sistem lama. |
| `Department.php` | `mstrs_departments` | Data bagian/departemen penanggung jawab mesin. |
| `Location.php` | `mstrs_locations` | Data lokasi fisik, area, atau line mesin. |
| `Machine.php` | `mstrs_machines` | Data mesin, relasi komponen/jadwal/hasil, format nilai QR, dan pembuatan QR SVG. |
| `Component.php` | `mstrs_components` | Data subkomponen mesin. |
| `Checklist.php` | `mstrs_checklists` | Template dan item pemeriksaan. |
| `MaintenanceSchedule.php` | `trnks_maintenance_schedules` | Jadwal mesin dan pemeriksaan apakah jadwal berlaku pada suatu tanggal. |
| `Inspection.php` | `trnks_inspections` | Draft/hasil pemeriksaan, snapshot, jawaban, relasi pelaku, dan deteksi hasil NG. |
| `TransferRequest.php` | `trnks_transfer_requests` | Pengajuan perpindahan mesin beserta bagian dan lokasi asal/tujuan. |
| `ActivityLog.php` | `trnks_activity_logs` | Pencatatan tindakan pengguna dan detail aktivitas. |
| `AccessRole.php` | `mstrs_roles` | Representasi peran lama beserta relasi izin. |
| `Permission.php` | `mstrs_permissions` | Data izin sistem otorisasi. |

Tabel penghubung `mstrs_role_permissions` digunakan dalam relasi peran dan izin tanpa file model tersendiri.

### `app/Http/Middleware/`

| File | Fungsi singkat |
| --- | --- |
| `AccountAccess.php` | Memeriksa ulang status aktif akun dan syarat akses cabang pada permintaan pengguna yang sudah login. |
| `Authenticate.php` | Memastikan pengguna telah login sebelum mengakses halaman terlindungi. |
| `RedirectIfAuthenticated.php` | Mengarahkan pengguna yang sudah login dari halaman khusus tamu. |
| `VerifyCsrfToken.php` | Melindungi permintaan berbasis session melalui pemeriksaan token CSRF. |
| `EncryptCookies.php` | Mengatur enkripsi cookie aplikasi. |
| `TrimStrings.php` | Menghapus spasi tepi input, dengan pengecualian atribut tertentu. |
| `TrustProxies.php` | Mengatur kepercayaan terhadap proxy dan header terkait. |
| `TrustHosts.php` | Menentukan host tepercaya; pendaftarannya pada middleware global saat ini masih dikomentari. |
| `ValidateSignature.php` | Menyediakan pemeriksaan tanda tangan URL ketika middleware digunakan. |
| `PreventRequestsDuringMaintenance.php` | Menangani akses saat aplikasi berada dalam maintenance mode. |

`app/Http/Kernel.php` mendaftarkan middleware global, grup `web`/`api`, dan alias middleware.

### Provider, policy, exception, dan perintah

| File | Fungsi singkat |
| --- | --- |
| `app/Providers/AppServiceProvider.php` | Tempat pendaftaran/inisialisasi layanan umum; method saat ini belum berisi kustomisasi. |
| `app/Providers/AuthServiceProvider.php` | Mendaftarkan policy dan Gate untuk pemeriksaan izin aplikasi. |
| `app/Providers/RouteServiceProvider.php` | Memuat route web/API dan mengatur pembatasan laju API. |
| `app/Providers/EventServiceProvider.php` | Mendefinisikan pemetaan event dan listener Laravel. |
| `app/Providers/BroadcastServiceProvider.php` | Menyiapkan route/channel broadcasting bila diaktifkan. |
| `app/Policies/BranchPolicy.php` | Memeriksa apakah pengguna boleh mengakses data suatu cabang. |
| `app/Exceptions/Handler.php` | Mengatur pelaporan dan penanganan exception Laravel. |
| `app/Console/Kernel.php` | Memuat perintah khusus dan definisi scheduler; belum ada jadwal aktif di method `schedule()`. |
| `app/Console/Commands/CreateMaintenanceAdmin.php` | Implementasi `php artisan maintenance:admin` untuk membuat administrator. |
| `app/Console/Commands/UpgradeAuthorization.php` | Implementasi `php artisan maintenance:upgrade-access`, termasuk maintenance mode, backup privat, dan migrasi akses lama. |

## 4. Folder `routes/`: alamat aplikasi

| File | Fungsi singkat |
| --- | --- |
| `web.php` | Route halaman login, beranda, monitoring, aset line, scan, pemeriksaan, foto, verifikasi, administrasi, audit, dan QR. |
| `api.php` | Route `/api/user` yang dilindungi autentikasi Sanctum dan pemeriksaan akun. |
| `console.php` | Definisi perintah terminal berbasis closure; saat ini berisi perintah contoh `inspire`. |
| `channels.php` | Aturan otorisasi channel broadcasting pengguna. |

Sebagian besar fitur operasional menggunakan `web.php` dengan autentikasi session.

## 5. Folder `resources/`: tampilan dan sumber frontend

### 5.1. Struktur lengkap `resources/views/`

Folder ini berisi **17 file Blade**. File `.blade.php` adalah template HTML dengan variabel dan directive Laravel. Sebagian merupakan halaman, sebagian menjadi kerangka atau potongan tampilan yang dipakai halaman lain.

```text
resources/views/
|-- layout.blade.php                 Kerangka utama halaman aplikasi
|-- login.blade.php                  Halaman masuk
|-- home.blade.php                   Beranda Modul Saya
|-- dashboard.blade.php              Monitoring pemeriksaan mesin
|-- my-assets.blade.php              Aset line/tanggung jawab pengguna
|-- machine.blade.php                Detail dan riwayat satu mesin
|-- scan.blade.php                   Pemindai QR melalui kamera
|-- reviews.blade.php                Antrean verifikasi dan perpindahan
|-- admin.blade.php                  Halaman induk administrasi
|-- audit.blade.php                  Audit aktivitas pengguna
|-- status.blade.php                 Badge status yang dipakai ulang
|-- welcome.blade.php                Halaman bawaan Laravel
|-- admin/
|   `-- partials/
|       |-- list-view.blade.php       Daftar data administrasi
|       `-- form-view.blade.php       Form tambah/edit administrasi
|-- inspections/
|   `-- show.blade.php                Form dan hasil pemeriksaan
|-- machines/
|   `-- print-qr.blade.php            Halaman cetak label QR
`-- partials/
    `-- icon.blade.php                Kumpulan ikon SVG
```

Nama view menggunakan tanda titik sebagai pengganti folder. Contohnya, `view('inspections.show')` membaca `resources/views/inspections/show.blade.php`, sedangkan `@include('admin.partials.form-view')` menyisipkan `admin/partials/form-view.blade.php`.

### 5.2. `layout.blade.php`: kerangka utama

**Fungsi:** menyatukan struktur HTML dan navigasi agar halaman aplikasi memiliki tampilan yang konsisten. File ini diwarisi halaman melalui `@extends('layout')` dan tidak mempunyai URL tersendiri.

Bagian yang disediakan:

- Metadata halaman, judul tab browser melalui `@yield('title', 'Daily Check')`, serta pemuatan `public/maintenance.css` dan `public/maintenance.js` dengan versi berdasarkan waktu perubahan file.
- Header mobile/tablet, tombol menu, sidebar desktop, identitas akun, jabatan, bagian, dan line pengguna yang sudah login.
- Menu Modul Saya, Aset Line Saya, Monitoring, Pemeriksaan Harian, Verifikasi, Administrasi, Akun & Akses Modul, dan Audit. Kemunculannya mengikuti kondisi akun dan izin.
- Jumlah pengajuan perpindahan berstatus pending pada menu verifikasi untuk pengguna yang berhak mengambil keputusan.
- Form logout ke route `logout` melalui POST dengan token CSRF.
- Pesan sukses dari session, daftar kesalahan validasi, area isi `@yield('content')`, dan footer.
- Area `@stack('scripts')` untuk script tambahan dari halaman anak serta tautan aksesibilitas menuju konten utama.

Sumber data utamanya adalah `auth()->user()`, session, error validasi, dan status route aktif. Untuk tamu, bagian navigasi akun tidak ditampilkan.

### 5.3. `login.blade.php`: halaman masuk

**Route:** GET `/login`, nama `login`; tampilan dipanggil langsung dari `routes/web.php` untuk tamu.

Halaman memakai `layout`, menampilkan pengantar fitur, kolom email, kolom kata sandi, tombol Masuk, dan petunjuk menghubungi administrator. Email yang sebelumnya diisi dipulihkan melalui `old('email')` ketika validasi gagal.

Form mengirim POST `/login` ke `AuthController::login()`. Token CSRF disertakan; kesalahan login/validasi ditampilkan melalui layout. Tidak ada form pendaftaran mandiri dalam file ini.

### 5.4. `home.blade.php`: beranda Modul Saya

**Route:** GET `/`, nama `home`; data disiapkan oleh closure pada `routes/web.php`.

Isi halaman:

- Sapaan pengguna dan kartu modul yang dapat diakses, masing-masing berisi ikon, nama, deskripsi, serta tautan tujuan.
- Pemberitahuan jumlah perpindahan yang menunggu keputusan beserta tautan ke bagian perpindahan pada halaman verifikasi.
- Ringkasan line/tanggung jawab: total mesin, mesin yang mempunyai pemeriksaan hari ini, temuan NG, dan tombol menuju Aset Line Saya. Ringkasan muncul jika ada aset.
- Petunjuk menghubungi administrator ketika akun belum mempunyai modul.
- Kartu Akun & Akses Modul khusus administrator.

**Data dari route:** `$modules`, `$pendingTransfers`, `$myTotal`, `$myChecked`, `$myNg`, dan `$user`. Ikon berasal dari `partials/icon.blade.php`.

### 5.5. `dashboard.blade.php`: monitoring

**Route:** GET `/monitoring`, nama `dashboard`; ditangani `DashboardController::index()` dengan izin `monitoring.view`.

Halaman menampilkan filter tanggal dan, sesuai akses akun, filter bagian. Form filter memakai GET dengan parameter `date` dan `department`. Tombol Scan mesin muncul bila pengguna mempunyai izin scan.

Bagian monitoring terdiri dari:

- Statistik mesin wajib diperiksa, belum diisi, hasil menunggu verifikasi, hasil terverifikasi, dan hasil dengan NG.
- Tabel mesin/jadwal: kode dan nama mesin, lokasi, bagian penanggung jawab, serta status pemeriksaan pada tanggal yang dipilih.
- Tabel hasil: mesin, bagian pengisi, status, dan indikasi NG. Tautan mengarah ke detail mesin atau detail pemeriksaan.
- Pesan saat belum ada mesin atau hasil pemeriksaan.

**Data yang digunakan:** `$date`, `$department`, `$departments`, `$machines`, `$due`, dan `$results`. Badge hasil menggunakan `status.blade.php`.

### 5.6. `my-assets.blade.php`: aset line pengguna

**Route:** GET `/my-assets`, nama `my-assets`; ditangani `DashboardController::myAssets()`.

Halaman menampilkan identitas PIC, jabatan, bagian, dan line utama. Statistiknya mencakup total aset, kewajiban daily, jumlah pemeriksaan tanpa NG, jumlah temuan NG, serta mesin wajib yang belum mempunyai pemeriksaan.

Filter menggunakan GET dengan parameter `status`, `location_id`, dan `q`. Pilihan status pada form adalah semua, belum diperiksa, sudah diperiksa, dan ada NG. Pencarian menerima kode, nama, atau merek mesin.

Tabel memuat identitas mesin, merek/model, nama form, line/lokasi, penanggung jawab, kondisi/persentase, status operasional, daya/kapasitas bila tersedia, serta status daily hari ini. Aksi yang tersedia menurut kondisi adalah Lihat Hasil, Scan QR, Riwayat, dan cetak QR.

Halaman juga memuat petunjuk memulai pemeriksaan melalui scan QR fisik dan pesan ketika hasil pencarian kosong. Tombol Scan QR menuju halaman scanner, sedangkan Lihat Hasil menuju pemeriksaan yang sudah ada.

**Data yang digunakan:** `$user`, `$machines`, `$allMachines`, `$dueMachines`, `$checkedToday`, `$okCount`, `$ngCount`, `$pendingCount`, `$availableLocations`, `$selectedLocation`, `$statusFilter`, dan `$q`.

Angka tanpa NG dihitung dari pemeriksaan yang sudah ada dan tidak mengandung NG; angka tersebut tidak selalu berarti hasil telah diverifikasi.

### 5.7. `machine.blade.php`: detail satu mesin

**Route:** GET `/machines/{machine}`, nama `machines.show`; ditangani `DashboardController::machine()` dengan pemeriksaan izin riwayat dan akses data.

Isi halaman:

- Identitas mesin, lokasi, bagian penanggung jawab, dan status aktif.
- Spesifikasi: nilai QR, merek/model, daya KW/HP, kapasitas, kondisi/persentase, status operasional, nomor seri, nomor aset, dan nama form bila tersedia.
- Tombol Cetak Label QR, Unduh SVG, serta tautan gambar mesin bila `image_url` tersedia.
- Jadwal beserta template, periode, dan status aktif. Periode selain daily diberi keterangan pengisian belum diaktifkan.
- Riwayat pemeriksaan dengan tanggal, bagian pengisi, penanggung jawab historis, badge status, tautan hasil, dan paginasi.
- Riwayat perpindahan bagian, status, waktu perubahan, dan alasan keputusan.

**Data dari controller:** `$machine`, `$history`, dan `$transfers`. Jadwal dibaca melalui relasi mesin di view. File ini belum mempunyai bagian daftar komponen mesin.

### 5.8. `scan.blade.php`: pemindai QR

**Route:** GET `/daily-check`, nama `daily`; dipanggil langsung dari route dengan izin `inspections.scan`.

Halaman berisi petunjuk scan, elemen video `#video`, placeholder kamera `#camera-placeholder`, pesan status `#camera-status`, serta tombol `#start-camera` dan `#stop-camera`.

Form tersembunyi `#qr-form` mengirim POST ke route `daily.scan` dengan token CSRF, `lookup=qr`, dan nilai QR pada input `code` ber-ID `qr-code`. Tidak ada kolom input kode mesin manual pada tampilan ini.

Script dimasukkan melalui `@push('scripts')`: `public/vendor/jsQR.js` membaca QR, sedangkan `public/scanner.js` mengatur kamera dan pengiriman hasil. `DailyCheckController::scan()` memproses hasil lalu mengarahkan pengguna ke `inspections.show`.

### 5.9. `inspections/show.blade.php`: form dan hasil pemeriksaan

**Route:** GET `/inspections/{inspection}`, nama `inspections.show`; ditangani `DailyCheckController::show()`.

**Data dari controller:** `$inspection`, `$logs`, dan `$pendingTransfer`. Variabel lokal seperti `$editable` dan `$needsTransfer` dihitung di view dari akun, mesin, dan status hasil.

Bagian halaman:

- Identitas pemeriksaan: tanggal, mesin, pengisi, bagian pengisi, penanggung jawab saat diperiksa, dan badge status.
- Pemberitahuan perbedaan bagian/line pengguna dengan mesin, serta informasi pengajuan perpindahan yang masih pending.
- Checklist dari snapshot pemeriksaan agar item historis mengikuti template yang disimpan pada pemeriksaan tersebut.
- Input kondisi OK/NG atau angka bersatuan, catatan tiap item, dan unggahan foto JPG/PNG/WebP dengan keterangan batas 5 MB.
- Foto yang sudah tersimpan ditampilkan melalui route foto privat `inspections.photo`.
- Tombol simpan draft dan kirim hasil sesuai izin. Ketika tidak dapat diedit, jawaban tampil sebagai teks.
- Form pengajuan perpindahan terpisah jika bagian/line berbeda, form keputusan maintenance untuk hasil pending, dan riwayat tindakan.

Di view, mode edit memerlukan izin scan, bagian pengguna sama dengan bagian pengisi, serta status `draft` atau `revision`. Validasi akhir dan aturan penyimpanan tetap dijalankan controller.

| Form/aksi | Route tujuan | Data utama |
| --- | --- | --- |
| Simpan draft / kirim hasil | POST `inspections.save` | `answers[index][value]`, `answers[index][note]`, `photos[index]`, dan `action=draft/submit`. |
| Ajukan perpindahan | POST `inspections.transfer` | Pemeriksaan pada URL; bagian/line tujuan mengikuti akun melalui proses backend. |
| Verifikasi / kembalikan | POST `reviews.inspection` | `decision=verified/revision` dan `reason`. |

Form jawaban memakai `multipart/form-data` untuk unggahan foto. Keputusan hasil pemeriksaan dan keputusan perpindahan merupakan proses terpisah.

### 5.10. `reviews.blade.php`: antrean verifikasi

**Route:** GET `/reviews`, nama `reviews`; ditangani `ReviewController::index()` untuk pengguna dengan izin verifikasi, revisi, atau keputusan perpindahan.

**Data dari controller:** `$inspections`, `$transfers`, dan `$locations`.

Halaman mempunyai dua bagian:

- **Hasil menunggu verifikasi:** tabel tanggal, mesin, nama pengisi/bagian, indikasi NG, dan tautan Periksa hasil. Keputusan checklist dilakukan pada `inspections/show.blade.php` setelah membuka hasil.
- **Permintaan perpindahan:** identitas mesin, pengaju/jabatan, bagian asal/tujuan, line asal/tujuan, dan waktu pengajuan. Elemen ini memakai ID `transfers` agar dapat dituju dari pemberitahuan beranda.

Untuk pengguna dengan izin `transfers.decide`, setiap permintaan mempunyai pilihan line tujuan, kolom alasan wajib, tombol Setujui perpindahan, dan tombol Tolak. Form mengirim POST `reviews.transfer` dengan `to_location_id`, `reason`, serta `decision=approved/rejected`. Pesan kosong disediakan untuk kedua antrean.

### 5.11. `admin.blade.php`: halaman induk administrasi

**Route:** GET `/admin`, nama `admin`; ditangani `AdminController::index()`.

File ini memakai `layout`, menampilkan judul, tab master berdasarkan izin, serta pesan sukses/gagal dan kesalahan validasi. Tab yang didefinisikan adalah Bagian, Lokasi, Mesin, Checklist, Jadwal, dan Akun.

Nilai `$mode` menentukan isi utama: `form` memuat `admin.partials.form-view`; mode daftar memuat `admin.partials.list-view`. Variabel `$tabs` didefinisikan di file ini dan ikut digunakan partial.

| Contoh URL | Tampilan yang dibuka |
| --- | --- |
| `/admin?tab=machines` | Daftar mesin. |
| `/admin?tab=machines&action=create` | Form tambah mesin. |
| `/admin?tab=machines&edit=1` | Form edit mesin ID 1 jika data dan akses tersedia. |
| `/admin?tab=users` | Pengelolaan akun dan modul. Route `/access` mengarahkan administrator ke sini. |

**Data utama dari controller:** `$tab`, `$mode`, `$record`, `$records`, `$status`, `$q`, `$departments`, `$locations`, `$machines`, `$checklists`, dan `$moduleCatalog`.

File ini juga menyisipkan JavaScript melalui `@push('scripts')` saat form checklist dibuka. Script menambah baris item pemeriksaan ke `#checklist-items` ketika tombol `#add-item` ditekan.

### 5.12. `admin/partials/list-view.blade.php`: daftar administrasi

**Pemanggil:** `admin.blade.php` ketika mode daftar. Partial tidak mempunyai route halaman sendiri dan menggunakan data dari halaman induknya.

Bagian umum meliputi jumlah data, tombol Tambah sesuai izin, filter status aktif/nonaktif/semua, pencarian, reset filter, tabel, pesan kosong, dan paginasi `$records->links()`.

| Tab | Isi tabel khusus |
| --- | --- |
| `machines` | Kode/nama, merek/model, penempatan, nama form, kondisi/daya/kapasitas, status, edit, cetak QR, dan aktif/nonaktif. |
| `locations` | Nama lokasi, area/gedung, status, edit, dan aktif/nonaktif. |
| `checklists` | Nama template, jumlah item, status, edit form, dan aktif/nonaktif. |
| `departments` | Nama bagian, status, edit, dan aktif/nonaktif. |
| `schedules` | Mesin, template checklist, periode, tanggal mulai, status, edit, dan aktif/nonaktif. |
| `users` | Nama/email, jabatan, bagian/line, tipe akun, status, edit, dan aktif/nonaktif. |

Filter memakai GET `admin` dengan `tab`, `status`, dan `q`. Tombol tambah/edit membuka route `admin` dengan `action=create` atau `edit={id}`. Tombol aktif/nonaktif memakai POST `admin.toggle-active`, token CSRF, dan dialog konfirmasi browser. Aksi tersebut mengubah status data.

### 5.13. `admin/partials/form-view.blade.php`: form administrasi

**Pemanggil:** `admin.blade.php` ketika `$mode === 'form'`. `$record` kosong untuk tambah dan berisi model untuk edit. `old()` memulihkan isian setelah validasi gagal; bila tidak ada isian lama, nilai diambil dari record/default.

Form mengirim POST `admin.save` dengan jenis data dari `$tab`, token CSRF, dan input tersembunyi `id` untuk edit. Tombol Kembali dan Batal mengarah ke daftar tab yang sama.

| Tab | Field/form yang disediakan |
| --- | --- |
| `machines` | Identitas dan penempatan; spesifikasi teknis; kondisi dan status operasional. Rincian field ada di bawah. |
| `locations` | Nama lokasi/line/ruangan (`name`), area/gedung (`area`), dan status (`active`). |
| `checklists` | Nama template, status, serta item dinamis dengan label (`items[index][label]`), jenis kondisi/angka (`type`), dan satuan (`unit`). Item dapat ditambah/dihapus. |
| `departments` | Nama bagian (`name`) dan status (`active`). |
| `schedules` | Mesin, template, periode daily/monthly/quarterly/semiannual, tanggal mulai, checkbox hari aktif Senin–Minggu, dan status. |
| `users` | Nama, email, bagian, line penugasan, jabatan, tipe administrator/pengguna modul, kata sandi, status, serta checkbox akses modul dari `$moduleCatalog`. |

Form mesin dibagi menjadi tiga kelompok:

1. **Identitas dan penempatan:** `code`, `name`, `department_id`, `location_id`, `form_name`, dan `qr_value`. View memberi keterangan sinkronisasi jadwal daily saat form dipilih dan format QR otomatis ketika kosong; pemrosesannya dilakukan backend.
2. **Spesifikasi teknis:** `brand`, `model`, `power_kw`, `power_hp`, `capacity`, `serial_number`, `asset_number`, dan `po_number`.
3. **Kondisi dan status:** `condition`, `condition_percentage`, `machine_status`, `received_date`, `operational_date`, dan `active`.

Pada form akun, kata sandi wajib untuk akun baru dan dapat dikosongkan ketika edit untuk mempertahankan kata sandi lama. Pilihan modul dikirim sebagai `modules[]`; hari jadwal sebagai `weekdays[]`.

Walaupun backend mempunyai model/penanganan `components`, tab, form khusus, dan tabel khusus komponen belum didefinisikan pada tiga view administrasi ini.

### 5.14. `audit.blade.php`: audit aktivitas

**Route:** GET `/audit`, nama `audit`; ditangani `AccessController::audit()` dengan izin `audit.view`.

**Data dari controller:** `$logs` dan `$actors`. Filter memakai GET dengan `date`, `actor`, dan `action`.

Tabel menampilkan waktu, nama pelaku, tindakan, tipe objek beserta ID, dan detail perubahan. Detail JSON dibuka melalui elemen HTML `<details>`/`<summary>`. Halaman juga menyediakan paginasi dan pesan ketika belum ada aktivitas.

### 5.15. `machines/print-qr.blade.php`: cetak label mesin

**Route:** GET `/machines/{machine}/print-qr`, nama `machines.print-qr`; ditangani `DashboardController::printQr()`.

**Data dari controller:** `$machine` dan `$qrSvg`. File merupakan dokumen HTML tersendiri dan tidak memakai `@extends('layout')` agar tata letak cetak dapat diatur khusus.

Isi label mencakup identitas perusahaan, judul label pemeriksaan, gambar QR SVG, teks nilai QR, kode/nama mesin, merek/model, lokasi, bagian, nama form dan nomor aset bila ada, serta daya/kapasitas bila tersedia.

Tombol Kembali menuju detail mesin, Unduh SVG menuju route `machines.qr-svg`, dan Cetak Label menjalankan `window.print()`. CSS `@media print` menyembunyikan tombol, menyesuaikan warna/bayangan, mencegah label terpotong, dan mengatur margin halaman.

### 5.16. `status.blade.php`: badge status bersama

**Pemanggil:** `dashboard.blade.php`, `machine.blade.php`, dan `inspections/show.blade.php` melalui `@include('status', ['status' => ...])`.

Partial menerima variabel `$status`, menggunakannya sebagai class CSS, lalu memetakan teks berikut:

| Nilai | Teks tampilan |
| --- | --- |
| `draft` | Draft |
| `pending` | Menunggu verifikasi |
| `revision` | Perlu revisi |
| `verified` | Terverifikasi |
| `approved` | Disetujui |
| `rejected` | Ditolak |

Nilai yang tidak tercantum ditampilkan sebagai teks aslinya. `my-assets.blade.php` dan daftar administrasi juga mempunyai badge khusus yang ditulis langsung pada file masing-masing.

### 5.17. `partials/icon.blade.php`: ikon SVG bersama

**Pemanggil:** layout dan berbagai halaman melalui `@include('partials.icon', ['name' => 'daily'])`.

Partial menerima `$name` lalu memilih bentuk SVG dari daftar ikon lokal. Nama yang tersedia adalah `home`, `monitoring`, `daily`, `verification`, `transfers`, `master`, `users`, `audit`, `logout`, `menu`, `arrow`, `lock`, dan `camera`.

SVG berukuran dasar 20 × 20 dengan class `icon` dan warna mengikuti `currentColor`. Bila nama tidak ditemukan, ikon `home` digunakan. Pemanggilan seperti `machines`, `check`, atau `alert` saat ini memakai fallback tersebut karena belum ada pada daftar ikon.

### 5.18. `welcome.blade.php`: template bawaan Laravel

File ini merupakan halaman HTML mandiri bawaan Laravel, dengan tautan dokumentasi, Laracasts, Laravel News, ekosistem Laravel, serta versi Laravel/PHP. Tautan login/register ditampilkan berdasarkan ketersediaan route.

Pada konfigurasi route proyek saat ini, beranda menggunakan `home.blade.php`; tidak ada route yang memanggil `welcome.blade.php`. File ini tidak terlibat dalam alur operasional maintenance saat ini.

### 5.19. Hubungan antar-view dan panduan lokasi perubahan

```text
layout.blade.php
|-- mewarisi kerangka: login, home, dashboard, my-assets, machine,
|                     scan, reviews, admin, audit, inspections/show
|-- menyisipkan: partials/icon.blade.php
`-- menampung script tambahan melalui @stack('scripts')

admin.blade.php
|-- mode daftar -> admin/partials/list-view.blade.php
`-- mode form   -> admin/partials/form-view.blade.php

dashboard / machine / inspections/show
`-- menyisipkan badge dari status.blade.php

Dokumen HTML mandiri:
|-- machines/print-qr.blade.php
`-- welcome.blade.php
```

| Kebutuhan perubahan tampilan | File utama yang diperiksa |
| --- | --- |
| Menu, sidebar, identitas akun, notifikasi umum, footer | `layout.blade.php`. |
| Form login | `login.blade.php`. |
| Kartu modul dan ringkasan beranda | `home.blade.php`. |
| Statistik dan tabel monitoring | `dashboard.blade.php`. |
| Daftar aset PIC/line | `my-assets.blade.php`. |
| Detail dan riwayat satu mesin | `machine.blade.php`. |
| Area kamera dan tombol scan | `scan.blade.php`; perilaku kamera di `public/scanner.js`. |
| Input jawaban, foto, dan keputusan hasil pemeriksaan | `inspections/show.blade.php`. |
| Antrean hasil dan keputusan perpindahan | `reviews.blade.php`. |
| Tab dan pemilihan mode administrasi | `admin.blade.php`. |
| Kolom tabel/filter administrasi | `admin/partials/list-view.blade.php`. |
| Field tambah/edit master data atau akun | `admin/partials/form-view.blade.php`. |
| Daftar audit dan detail perubahan | `audit.blade.php`. |
| Tata letak label cetak | `machines/print-qr.blade.php`. |
| Teks badge status bersama | `status.blade.php`. |
| Bentuk dan pilihan ikon bersama | `partials/icon.blade.php`. |
| Warna, ukuran, jarak, dan responsivitas umum | `public/maintenance.css`; beberapa view juga memiliki style inline/khusus. |

Directive yang sering dijumpai adalah `@extends` untuk mewarisi layout, `@section` untuk mengisi area halaman, `@include` untuk menyisipkan partial, `@can` untuk menyesuaikan tampilan menurut izin, `@csrf` untuk token form, dan `@push` untuk menambahkan script. Penyembunyian tombol di view didampingi pemeriksaan akses pada backend.

### Sumber aset Vite

| File | Fungsi singkat |
| --- | --- |
| `resources/css/app.css` | Titik masuk CSS Vite; saat ini masih kosong. |
| `resources/js/app.js` | Titik masuk JavaScript Vite yang mengimpor `bootstrap.js`. |
| `resources/js/bootstrap.js` | Menyiapkan Axios dan header permintaan AJAX. |

Halaman maintenance saat ini memuat aset langsung dari `public/`, sehingga tidak memerlukan build Vite untuk digunakan.

## 6. Folder `public/`: file yang diakses browser

| File | Fungsi singkat |
| --- | --- |
| `index.php` | Titik masuk permintaan web untuk menjalankan Laravel. |
| `.htaccess` | Aturan Apache agar permintaan aplikasi diarahkan ke `index.php`. |
| `maintenance.css` | Gaya utama aplikasi, termasuk tampilan responsif. |
| `maintenance.js` | Interaksi navigasi, penautan label form, dan aksesibilitas tabel. |
| `scanner.js` | Mengakses kamera, membaca QR dari video, dan meneruskan hasil scan melalui form. |
| `vendor/jsQR.js` | Library pembaca QR yang disimpan lokal. |
| `vendor/jsQR-LICENSE.txt` | Lisensi library jsQR. |
| `favicon.ico` | Ikon situs pada tab browser. |
| `robots.txt` | Petunjuk akses untuk crawler mesin pencari. |

Document root web server diarahkan ke `public/`. Folder `public/vendor/` berisi library frontend, sedangkan `vendor/` pada direktori utama berisi dependency PHP.

## 7. Folder `database/`: struktur dan data awal

### Data, factory, dan seeder

| File | Fungsi singkat |
| --- | --- |
| `data/machines.csv` | Sumber data mesin yang dibaca seeder. |
| `factories/UserFactory.php` | Membuat data pengguna untuk pengujian. |
| `seeders/DatabaseSeeder.php` | Seeder utama yang memanggil `MachineSpreadsheetSeeder`. |
| `seeders/MachineSpreadsheetSeeder.php` | Mengimpor CSV dan menyiapkan data terkait seperti cabang, bagian, lokasi, dan checklist. |
| `.gitignore` | Aturan Git untuk berkas database lokal. |

### `database/migrations/`

Awalan tanggal dan nomor pada nama migration menentukan urutan eksekusi perubahan database. Beberapa migration awal memakai nama tabel lama; migration berikutnya menerapkan awalan `mstrs_` dan `trnks_`.

| File | Fungsi singkat |
| --- | --- |
| `2014_10_12_000000_create_users_table.php` | Membuat tabel pengguna awal. |
| `2014_10_12_100000_create_password_reset_tokens_table.php` | Membuat tabel token reset kata sandi. |
| `2019_08_19_000000_create_failed_jobs_table.php` | Membuat tabel pencatatan job gagal. |
| `2019_12_14_000001_create_personal_access_tokens_table.php` | Membuat tabel token akses Sanctum. |
| `2026_11_13_000001_create_maintenance_tables.php` | Membuat struktur awal master dan transaksi maintenance. |
| `2026_11_14_000001_add_authorization.php` | Menambahkan cabang, peran, izin, dan kolom pembatasan akses. |
| `2026_11_14_000002_use_personal_modules.php` | Menambahkan akun pribadi/akses modul dan data pelaku pemeriksaan serta memetakan akses lama. |
| `2026_11_17_000001_apply_mstrs_trnks_table_prefixes.php` | Mengganti nama tabel aplikasi dengan awalan master/transaksi. |
| `2026_11_17_000002_expand_mstrs_machines_table.php` | Menambahkan atribut detail master mesin. |
| `2026_11_17_000003_create_mstrs_components_table.php` | Membuat tabel komponen dan relasinya dengan mesin. |
| `2026_11_17_000004_add_active_column_to_remaining_master_tables.php` | Menambahkan status aktif pada tabel master yang terkait. |
| `2026_11_17_000005_add_location_id_to_mstrs_users_table.php` | Menambahkan lokasi/line pada akun pengguna. |
| `2026_11_18_000001_sync_mstrs_machines_qr_values_with_form_name.php` | Menyelaraskan nilai QR mesin dengan nama form pemeriksaan. |
| `2026_11_18_000002_add_location_columns_to_trnks_transfer_requests_table.php` | Menambahkan lokasi asal/tujuan pada pengajuan perpindahan. |

## 8. Folder `config/`: pengaturan Laravel

| File | Fungsi singkat |
| --- | --- |
| `app.php` | Identitas aplikasi, zona waktu, bahasa, dan provider. |
| `auth.php` | Guard, penyedia pengguna, dan konfigurasi autentikasi. |
| `database.php` | Koneksi database dan Redis. |
| `filesystems.php` | Disk dan lokasi penyimpanan file. |
| `session.php` | Driver, durasi, dan cookie session. |
| `cache.php` | Driver dan penyimpanan cache. |
| `logging.php` | Channel dan tujuan pencatatan log. |
| `mail.php` | Konfigurasi pengiriman email. |
| `queue.php` | Koneksi antrean pekerjaan dan pencatatan job gagal. |
| `services.php` | Konfigurasi integrasi layanan eksternal. |
| `sanctum.php` | Konfigurasi autentikasi Sanctum. |
| `cors.php` | Aturan permintaan lintas origin. |
| `hashing.php` | Pengaturan hashing kata sandi. |
| `broadcasting.php` | Koneksi broadcasting event. |
| `view.php` | Lokasi template dan hasil kompilasi Blade. |

Keberadaan konfigurasi layanan tidak berarti layanan tersebut sudah digunakan oleh fitur aplikasi.

## 9. Folder `bootstrap/` dan `storage/`

| File/folder | Fungsi singkat |
| --- | --- |
| `bootstrap/app.php` | Membuat instance aplikasi dan menghubungkan kernel HTTP, console, serta exception handler. |
| `bootstrap/cache/` | Cache bootstrap Laravel, seperti manifest package dan layanan. |
| `storage/app/` | Penyimpanan berkas aplikasi. |
| `storage/app/public/` | Lokasi disk publik Laravel. |
| `storage/app/inspection-photos/` | Lokasi foto pemeriksaan privat yang dibuat ketika ada unggahan; akses melalui route berizin. |
| `storage/app/backups/` | Lokasi backup privat yang dipakai proses upgrade akses. |
| `storage/framework/cache/` | Data cache framework. |
| `storage/framework/sessions/` | Berkas session ketika memakai driver file. |
| `storage/framework/views/` | Hasil kompilasi template Blade. |
| `storage/framework/testing/` | Berkas sementara pengujian. |
| `storage/logs/` | Log kesalahan dan aktivitas teknis aplikasi. |
| `.gitignore` di folder penyimpanan/cache | Mempertahankan struktur folder tanpa menyertakan isi hasil proses ke Git. |

## 10. Folder `tests/`: pengujian

| File | Fungsi singkat |
| --- | --- |
| `TestCase.php` | Kelas dasar pengujian aplikasi. |
| `CreatesApplication.php` | Menyiapkan instance Laravel untuk tes. |
| `Feature/DailyCheckTest.php` | Menguji alur scan, draft, pengiriman, revisi, verifikasi, foto privat, dan perpindahan. |
| `Feature/AuthorizationTest.php` | Menguji akses modul, batas akses data, akun nonaktif, dan perlindungan administrator terakhir. |
| `Feature/AuthorizationMigrationTest.php` | Menguji pemetaan akses lama dan pemeliharaan data saat upgrade. |
| `Feature/AdminManagementTest.php` | Menguji daftar/form administrasi, pencarian, status aktif, dan sinkronisasi jadwal mesin. |
| `Feature/MachineMasterTest.php` | Menguji prefix tabel, QR, komponen, impor CSV, cetak QR, dan navigasi. |
| `Feature/MyAssetsTest.php` | Menguji aset line pengguna, status harian, kewajiban scan QR, lokasi akun, dan perpindahan line. |
| `Feature/ExampleTest.php` | Memastikan pengunjung yang belum login diarahkan dari beranda ke login. |
| `Unit/ExampleTest.php` | Contoh pengujian unit bawaan. |

Perintah pengujian adalah `php artisan test`. Konfigurasi `phpunit.xml` menggunakan SQLite `:memory:` agar database pengujian terpisah dari database operasional.

## 11. Hubungan antarfile dalam satu alur

Contoh ketika pengguna melakukan pemeriksaan harian:

1. `resources/views/scan.blade.php` menampilkan kamera dan memuat `public/scanner.js` serta `public/vendor/jsQR.js`.
2. Hasil scan dikirim ke route pada `routes/web.php` lalu ditangani `DailyCheckController.php`.
3. `DailyCheckService.php` memeriksa mesin/jadwal dan membuka hasil yang sudah ada atau membuat draft melalui model.
4. `resources/views/inspections/show.blade.php` menampilkan checklist untuk diisi atau hasil untuk dibaca sesuai hak akses.
5. Saat hasil dikirim, controller menyimpan data pemeriksaan dan dapat meminta service membuat pengajuan perpindahan; `ActivityLog.php` mencatat tindakan terkait.
6. `ReviewController.php` memproses keputusan pemeriksaan dan perpindahan melalui `reviews.blade.php`.
7. `DashboardController.php` membaca data terbaru untuk monitoring, detail mesin, dan aset line pengguna.

Secara umum: **route menentukan tujuan, middleware memeriksa permintaan, controller mengatur proses, service menjalankan logika bersama, model mengakses database, dan view menampilkan hasil**.
