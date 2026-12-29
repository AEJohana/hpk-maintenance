# Prosedur Setup Git Deploy Lokal (Offline / Tanpa Internet)

Panduan standar untuk melakukan deployment kode dari **Laptop Windows** ke **Server Ubuntu Lokal (LAN / Terisolasi dari Internet)** menggunakan **Git Bare Repository + Auto-Deploy Hook via SSH**.

Metode ini:
- **100% offline** (hanya butuh jaringan LAN & SSH port 22, tanpa GitHub/GitLab/internet).
- **Sangat ringan** (tidak perlu install aplikasi tambahan di server).
- **Aman untuk `.env`, `vendor/`, dan `storage/`** (tidak tertimpa saat deploy karena masuk `.gitignore`).
- **Bisa dipakai berdampingan dengan GitHub** (`origin` ke GitHub, `production` ke server lokal).

---

## Ringkasan Variabel Per Proyek

Sebelum memulai, tentukan 4 nilai berikut untuk proyek yang akan di-setup:

| Variabel | Contoh (Proyek ini) | Contoh Proyek Lain |
| :--- | :--- | :--- |
| `<SERVER_USER>` | `user` | `user` |
| `<SERVER_IP>` | `192.168.1.71` | `192.168.1.71` |
| `<PROJECT_NAME>` | `hpk-maintenance` | `qc-inline-hpk` |
| `<WEB_PATH>` | `/var/www/hpk-maintenance` | `/var/www/qc-inline-hpk` |
| `<LOCAL_PATH>` | `C:\xampp\htdocs\hpk-maintenance` | `C:\xampp\htdocs\qc-inline-hpk` |

---

## Tahap 0 — Setup SSH Key Tanpa Password (Cukup 1 Kali Per Laptop)

Lakukan tahap ini **sekali saja di laptop Anda**. Setelah selesai, semua proyek di server `192.168.1.71` tidak lagi meminta password saat `git push`.

Jalankan di **PowerShell Windows**:
```powershell
# 1. Buat SSH key jika belum ada (tekan Enter terus saat ditanya passphrase)
if (!(Test-Path "$env:USERPROFILE\.ssh\id_ed25519.pub")) { ssh-keygen -t ed25519 }

# 2. Kirim public key ke server Ubuntu (masukkan password SSH sekali ini saja)
type "$env:USERPROFILE\.ssh\id_ed25519.pub" | ssh user@192.168.1.71 "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"

# 3. Uji login tanpa password
ssh user@192.168.1.71 "echo SSH Key Berhasil!"
```

---

## Tahap 1 — Setup Bare Repository & Hook di Server Ubuntu

Masuk ke server via SSH (`ssh user@192.168.1.71`), lalu ganti `<PROJECT_NAME>` dan `<WEB_PATH>` sesuai proyek Anda.

### 1.1 Buat Bare Repository & Set Default Branch ke `main`
```bash
sudo mkdir -p /var/repos/<PROJECT_NAME>.git
sudo chown -R user:user /var/repos/<PROJECT_NAME>.git
git init --bare /var/repos/<PROJECT_NAME>.git
git --git-dir=/var/repos/<PROJECT_NAME>.git symbolic-ref HEAD refs/heads/main
```

### 1.2 Buat Hook Auto-Deploy (`post-receive`)
Gunakan editor `nano` agar format baris tidak rusak saat copy-paste:
```bash
nano /var/repos/<PROJECT_NAME>.git/hooks/post-receive
```

**Template untuk Proyek Laravel:**
```bash
#!/bin/bash
TARGET="/var/www/<PROJECT_NAME>"
GIT_DIR="/var/repos/<PROJECT_NAME>.git"
BRANCH="main"

while read oldrev newrev ref
do
    if [ "$ref" = "refs/heads/$BRANCH" ]; then
        echo ">>> Deploying branch $BRANCH ke $TARGET ..."
        git --work-tree="$TARGET" --git-dir="$GIT_DIR" checkout -f "$BRANCH"
        cd "$TARGET" || exit 1
        php artisan view:clear
        php artisan route:clear
        php artisan config:clear
        echo ">>> Deploy selesai!"
    fi
done
```

**Template untuk Proyek PHP Native / Static / Non-Laravel:**
*(Hapus 3 baris `php artisan ...`)*
```bash
#!/bin/bash
TARGET="/var/www/<PROJECT_NAME>"
GIT_DIR="/var/repos/<PROJECT_NAME>.git"
BRANCH="main"

while read oldrev newrev ref
do
    if [ "$ref" = "refs/heads/$BRANCH" ]; then
        echo ">>> Deploying branch $BRANCH ke $TARGET ..."
        git --work-tree="$TARGET" --git-dir="$GIT_DIR" checkout -f "$BRANCH"
        echo ">>> Deploy selesai!"
    fi
done
```

Simpan di `nano`: tekan `Ctrl + O` → `Enter` → keluar dengan `Ctrl + X`.

### 1.3 Beri Izin Eksekusi pada Hook
```bash
chmod +x /var/repos/<PROJECT_NAME>.git/hooks/post-receive
```

### 1.4 Atur Kepemilikan & Hak Akses Folder Web
Agar `user` dapat melakukan deploy tanpa `sudo`, sementara web server (`www-data` / Nginx / PHP-FPM) tetap bisa membaca kode dan menulis cache/log:
```bash
sudo chown -R user:www-data /var/www/<PROJECT_NAME>

# Khusus Laravel (wajib agar Nginx/PHP-FPM bisa menulis log, session, & compiled views):
sudo chmod -R g+rwX /var/www/<PROJECT_NAME>/storage /var/www/<PROJECT_NAME>/bootstrap/cache
```

---

## Tahap 2 — Setup Remote & Push dari Laptop Windows

Jalankan di **PowerShell / Terminal** di dalam folder proyek laptop Anda (`<LOCAL_PATH>`).

### 2.1 Pastikan `.gitignore` Sudah Aman
Pastikan file/folder berikut ada di `.gitignore` agar file sensitif & dependency besar tidak ikut terkirim/menimpa konfigurasi server:
```gitignore
.env
.env.backup
.env.production
/vendor
/node_modules
/public/storage
/storage/*.key
/.phpunit.cache
/.phpunit.result.cache
*.tar.gz
```

### 2.2 Inisialisasi Git (Lewati Jika Proyek Sudah Punya `.git`)
```powershell
cd C:\xampp\htdocs\<PROJECT_NAME>
git init -b main
```
*(Jika branch saat ini masih bernama `master` dan ingin disamakan ke `main`, jalankan: `git branch -M main`)*

### 2.3 Tambahkan Remote Server Lokal (`production`)
```powershell
git remote add production user@192.168.1.71:/var/repos/<PROJECT_NAME>.git

# Cek daftar remote (bisa berdampingan dengan origin GitHub)
git remote -v
```

### 2.4 Commit & Push Pertama Kali
```powershell
git status
git add .
git commit -m "Initial deploy ke server lokal"
git push production main
```

**Indikator berhasil:** muncul pesan dari server seperti:
```text
remote: >>> Deploying branch main ke /var/www/<PROJECT_NAME> ...
remote: Compiled views cleared successfully.
remote: >>> Deploy selesai!
```

---

## Tahap 3 — Alur Kerja Harian Setelah Setup Selesai

### A. Update Kode Harian (Controller, View, CSS, JS, Route, dll.)
Cukup 3 perintah dari laptop:
```powershell
git add .
git commit -m "Jelaskan perubahan secara singkat"
git push production main
```
*(Jika ingin sekalian backup ke GitHub saat ada internet: `git push origin main`)*

### B. Jika Ada File Migrasi Database Baru
Setelah `git push production main`, jalankan sekali di server Ubuntu:
```bash
cd /var/www/<PROJECT_NAME>
php artisan migrate --force
```

### C. Jika Menambah Library Composer Baru (Server Offline)
Karena folder `vendor/` di-ignore oleh Git dan server tidak memiliki akses internet:
1. Di laptop (terhubung internet), pastikan `composer.json` sudah menargetkan versi PHP server (misal `"platform": { "php": "8.1.2" }`), lalu build `vendor` produksi & bungkus menjadi `.tar.gz`.
2. Kirim ke server dengan `scp`:
   ```powershell
   scp vendor-prod.tar.gz user@192.168.1.71:/var/www/<PROJECT_NAME>/
   ```
3. Di server Ubuntu:
   ```bash
   cd /var/www/<PROJECT_NAME>
   rm -rf vendor
   tar -xzf vendor-prod.tar.gz
   rm -f vendor-prod.tar.gz
   php artisan package:discover --ansi
   ```

### C.1 Khusus Modul Preventive Maintenance (PhpSpreadsheet & LibreOffice PDF Offline)
- Modul Preventive Maintenance menggunakan **`phpoffice/phpspreadsheet`** (kompatibel PHP 8.1.2). Pastikan membungkus ulang `vendor-php81-prod.tar.gz` dan memastikan ekstensi `php8.1-zip`, `php8.1-gd`, `php8.1-xml`, serta `php8.1-mbstring` aktif di server Ubuntu.
- **Konversi Excel (`.xlsx`) → PDF Otomatis (Opsional / Mode Hybrid):**
  - Jika LibreOffice belum terpasang di server Ubuntu, modul PM tetap berjalan 100% normal menggunakan output **Excel (`.xlsx`)** final & Batch ZIP.
  - Untuk mengaktifkan konversi otomatis ke **PDF Final**, unduh paket `.deb` `libreoffice-calc-nogui` beserta dependensinya (`fonts-dejavu-core`, `fonts-liberation`) di mesin Ubuntu yang memiliki internet (`apt-get download ...` atau `apt-offline`), pindahkan ke server via `scp`, lalu pasang dengan `sudo dpkg -i *.deb`.
  - Setelah terpasang di `/usr/bin/soffice`, sistem akan mendeteksi otomatis (atau set `PM_SOFFICE_PATH=/usr/bin/soffice` di `.env` server lalu jalankan `php artisan config:clear`).

### D. Rollback Cepat Jika Ada Bug Setelah Deploy
Di laptop Windows:
```powershell
# Lihat daftar commit terakhir
git log --oneline -n 5

# Batalkan commit terakhir dengan aman (membuat commit balik baru)
git revert HEAD --no-edit
git push production main
```

---

## Bonus — Skrip Cepat di Server Untuk Setup Proyek Baru (1 Perintah)

Karena Anda memiliki banyak proyek di server yang sama, Anda dapat membuat 1 skrip helper di server sekali saja agar setup proyek berikutnya cukup **1 perintah**.

### Buat Skrip Helper (Sekali Saja di Server Ubuntu):
```bash
sudo nano /usr/local/bin/setup-git-deploy
```
Tempel isi berikut:
```bash
#!/bin/bash
set -e

PROJECT_NAME="$1"
WEB_PATH="$2"
TYPE="${3:-laravel}" # "laravel" atau "plain"

if [ -z "$PROJECT_NAME" ] || [ -z "$WEB_PATH" ]; then
    echo "Pemakaian: setup-git-deploy <nama-project> <path-web> [laravel|plain]"
    echo "Contoh   : setup-git-deploy qc-inline-hpk /var/www/qc-inline-hpk laravel"
    exit 1
fi

REPO_DIR="/var/repos/${PROJECT_NAME}.git"

echo "1. Membuat bare repo di $REPO_DIR ..."
sudo mkdir -p "$REPO_DIR"
sudo chown -R "$USER:$USER" "$REPO_DIR"
git init --bare "$REPO_DIR"
git --git-dir="$REPO_DIR" symbolic-ref HEAD refs/heads/main

echo "2. Memasang hook post-receive ($TYPE) ..."
if [ "$TYPE" = "laravel" ]; then
cat <<EOF > "$REPO_DIR/hooks/post-receive"
#!/bin/bash
TARGET="$WEB_PATH"
GIT_DIR="$REPO_DIR"
BRANCH="main"

while read oldrev newrev ref
do
    if [ "\$ref" = "refs/heads/\$BRANCH" ]; then
        echo ">>> Deploying \$BRANCH ke \$TARGET ..."
        git --work-tree="\$TARGET" --git-dir="\$GIT_DIR" checkout -f "\$BRANCH"
        cd "\$TARGET" || exit 1
        php artisan view:clear
        php artisan route:clear
        php artisan config:clear
        echo ">>> Deploy selesai!"
    fi
done
EOF
else
cat <<EOF > "$REPO_DIR/hooks/post-receive"
#!/bin/bash
TARGET="$WEB_PATH"
GIT_DIR="$REPO_DIR"
BRANCH="main"

while read oldrev newrev ref
do
    if [ "\$ref" = "refs/heads/\$BRANCH" ]; then
        echo ">>> Deploying \$BRANCH ke \$TARGET ..."
        git --work-tree="\$TARGET" --git-dir="\$GIT_DIR" checkout -f "\$BRANCH"
        echo ">>> Deploy selesai!"
    fi
done
EOF
fi

chmod +x "$REPO_DIR/hooks/post-receive"

echo "3. Mengatur kepemilikan folder web $WEB_PATH ..."
sudo mkdir -p "$WEB_PATH"
sudo chown -R "$USER:www-data" "$WEB_PATH"
if [ "$TYPE" = "laravel" ] && [ -d "$WEB_PATH/storage" ]; then
    sudo chmod -R g+rwX "$WEB_PATH/storage" "$WEB_PATH/bootstrap/cache"
fi

echo ""
echo "=== SELESAI! Jalankan perintah berikut di laptop Windows Anda: ==="
echo "git remote add production ${USER}@192.168.1.71:${REPO_DIR}"
echo "git push production main"
```

Aktifkan izin eksekusi skrip:
```bash
sudo chmod +x /usr/local/bin/setup-git-deploy
```

### Cara Pakai untuk Proyek Berikutnya (Cukup 1 Baris di Server):
```bash
setup-git-deploy qc-inline-hpk /var/www/qc-inline-hpk laravel
setup-git-deploy hpk-gudang-inhouse /var/www/hpk-gudang-inhouse laravel
```

---

## Troubleshooting Umum

| Masalah | Penyebab | Solusi |
| :--- | :--- | :--- |
| `Permission denied` saat `git push` (checkout) | Folder `/var/www/<PROJECT_NAME>` masih dimiliki `root` atau `www-data` | Jalankan `sudo chown -R user:www-data /var/www/<PROJECT_NAME>` di server |
| Aplikasi Laravel error *Permission denied* menulis log/session | Folder `storage` / `bootstrap/cache` tidak bisa ditulis group `www-data` | Jalankan `sudo chmod -R g+rwX /var/www/<PROJECT_NAME>/storage /var/www/<PROJECT_NAME>/bootstrap/cache` |
| `git push production main` berhasil tapi file di `/var/www` tidak berubah | Nama branch di laptop `master` (bukan `main`), atau `post-receive` belum `chmod +x` | Pastikan branch di laptop `main` (`git branch -M main`) dan jalankan `chmod +x /var/repos/<PROJECT_NAME>.git/hooks/post-receive` |
| Copy-paste `cat << 'EOF'` macet / error `!/bin/bash: event not found` | Terminal menggabungkan baris atau menambahkan spasi di depan `EOF` | Gunakan `nano` untuk mengedit file hook, atau gunakan skrip helper `setup-git-deploy` di atas |
| File `.env` atau `vendor/` apakah akan hilang saat `git push`? | Tidak, selama `.env` dan `/vendor` tercatat di `.gitignore` dan tidak pernah di-commit ke Git | Cek dengan `git ls-files .env` di laptop (harus kosong) |
