# Deploying SIMS ke VPS dengan aaPanel (Nginx)

Panduan lengkap dan aman untuk upload SIMS ke VPS yang menggunakan aaPanel + Nginx.
Cocok untuk update kode tanpa upload ulang database.

---

## Pra-Syarat

| Kebutuhan | Minimal |
|---|---|
| PHP | 7.4+ (Disarankan 8.1+) |
| MySQL/MariaDB | 5.7+ / 10.3+ |
| aaPanel | Versi terbaru |
| Ekstensi PHP | pdo_mysql, mbstring, json, openssl, fileinfo |

---

## Langkah 1 — Buat Website di aaPanel

1. Buka dashboard aaPanel → **Website** → **Add site**
2. Isi:
   - **Domain**: `sims.domain-anda.com` (atau domain/subdomain Anda)
   - **Root Directory**: Biarkan default `/www/wwwroot/sims.domain-anda.com`
   - **PHP Version**: Pilih `PHP 8.1` (atau versi yang tersedia)
   - **Database**: Pilih **MySQL** → otomatis buat database baru
3. Catat **nama database**, **username**, dan **password** yang dibuatkan aaPanel.

---

## Langkah 2 — Upload File SIMS

### Cara 1: Via File Manager aaPanel (Paling Mudah)
1. Buka **Files** di aaPanel
2. Masuk ke folder `/www/wwwroot/sims.domain-anda.com/`
3. **Hapus** semua file bawaan aaPanel (index.html, 404.html, .htaccess bawaan)
4. Klik **Upload** → upload file ZIP project SIMS
5. Klik kanan file ZIP → **Uncompress** → extract ke folder saat ini
6. Pastikan struktur folder seperti ini:
   ```
   /www/wwwroot/sims.domain-anda.com/
   ├── admin/
   ├── api/
   ├── assets/
   ├── config/
   ├── guru/
   ├── includes/
   ├── staff/
   ├── uploads/
   ├── index.php        ← HARUS ada di root, BUKAN di subfolder
   ├── login.php
   ├── migrate_all.php
   └── ...
   ```

> **⚠️ PENTING**: File `index.php` harus berada langsung di root folder website, **BUKAN** di dalam subfolder seperti `/www/wwwroot/domain/sims/index.php`.

### Cara 2: Via Terminal/SSH
```bash
cd /www/wwwroot/sims.domain-anda.com
rm -rf *
# Upload ZIP lalu extract
unzip sims.zip -d .
```

---

## Langkah 3 — Konfigurasi Database

Edit file `config/config.php` lewat File Manager aaPanel.
Cari bagian **Database Settings** (sekitar baris 210-222) dan sesuaikan:

### Cara A: Edit langsung define() (Paling Mudah)
Cari baris:
```php
define('DB_HOST', $db_host_cfg !== '' ? $db_host_cfg : 'localhost');
define('DB_USER', $db_user_cfg !== '' ? $db_user_cfg : 'root');
define('DB_PASS', $db_pass_cfg);
define('DB_NAME', $db_name_cfg !== '' ? $db_name_cfg : 'db_sims');
```
Ganti fallback value-nya:
```php
define('DB_HOST', $db_host_cfg !== '' ? $db_host_cfg : 'localhost');
define('DB_USER', $db_user_cfg !== '' ? $db_user_cfg : 'nama_user_db_anda');
define('DB_PASS', $db_pass_cfg !== '' ? $db_pass_cfg : 'password_db_anda');
define('DB_NAME', $db_name_cfg !== '' ? $db_name_cfg : 'nama_db_anda');
```

### Cara B: Via Nginx fastcgi_param (Lebih Aman, Recommended)
Tidak perlu edit file PHP. Cukup tambahkan di konfigurasi Nginx (Langkah 4):
```nginx
fastcgi_param DB_HOST localhost;
fastcgi_param DB_NAME nama_db_anda;
fastcgi_param DB_USER user_db_anda;
fastcgi_param DB_PASS password_db_anda;
```

---

## Langkah 4 — Konfigurasi Nginx

Ini bagian **paling penting** agar tidak error path.

1. Buka dashboard aaPanel → **Website**
2. Klik nama domain → **Config** (atau **Conf**)
3. **Ganti seluruh isi** blok `server { ... }` dengan konfigurasi di bawah:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name sims.domain-anda.com;  # ← GANTI dengan domain Anda

    # Jika pakai SSL, uncomment 2 baris di bawah dan comment 2 baris listen di atas
    # listen 443 ssl http2;
    # listen [::]:443 ssl http2;

    # ─── ROOT & INDEX ────────────────────────────────────
    root /www/wwwroot/sims.domain-anda.com;  # ← GANTI path sesuai folder website Anda
    index index.php index.html;

    # ─── UPLOAD LIMIT (50MB) ─────────────────────────────
    client_max_body_size 50m;
    client_body_buffer_size 128k;

    # ─── URL REWRITE: Hilangkan .php extension ───────────
    location / {
        # Coba file langsung → coba folder → coba tambah .php → fallback index.php
        try_files $uri $uri/ @extensionless-php;
    }

    location @extensionless-php {
        # Jika URL tanpa ekstensi dan file .php-nya ada, rewrite ke sana
        rewrite ^(.*)$ $1.php last;
    }

    # ─── HANDLE SEMUA FILE PHP ───────────────────────────
    location ~ [^/]\.php(/|$) {
        try_files $uri =404;

        # Sesuaikan versi PHP. Cek di aaPanel → App Store → PHP → versi yang terinstall
        # PHP 8.1 = php-cgi-81.sock
        # PHP 8.0 = php-cgi-80.sock
        # PHP 7.4 = php-cgi-74.sock
        fastcgi_pass unix:/tmp/php-cgi-81.sock;
        fastcgi_index index.php;
        include fastcgi.conf;

        # Timeout lebih panjang untuk migrasi/import CSV besar
        fastcgi_read_timeout 300;
        fastcgi_send_timeout 300;

        # ── DATABASE CONFIG via environment (Cara B - Opsional) ──
        # Uncomment dan isi jika tidak mau edit config.php langsung
        # fastcgi_param DB_HOST localhost;
        # fastcgi_param DB_NAME nama_db_anda;
        # fastcgi_param DB_USER user_db_anda;
        # fastcgi_param DB_PASS password_db_anda;
    }

    # ─── KEAMANAN: Blokir akses folder sensitif ──────────
    location ^~ /config/ {
        deny all;
        return 404;
    }

    location ^~ /includes/ {
        deny all;
        return 404;
    }

    location ^~ /database/ {
        deny all;
        return 404;
    }

    location ^~ /migrations/ {
        deny all;
        return 404;
    }

    location ^~ /.sixth/ {
        deny all;
        return 404;
    }

    # ─── KEAMANAN: Blokir file sensitif ──────────────────
    location ~ /\.(ht|git|svn|env) {
        deny all;
        access_log off;
        log_not_found off;
    }

    location ~* \.(sql|log|bak|sh|bash|yml|yaml|ini|conf|sqlite)$ {
        deny all;
        return 404;
    }

    # ─── KEAMANAN: Blokir PHP execution di uploads ───────
    location ^~ /uploads/ {
        location ~* \.php$ {
            deny all;
            return 404;
        }
    }

    # ─── API: Izinkan akses PHP di folder api ────────────
    location ^~ /api/ {
        location ~ [^/]\.php(/|$) {
            try_files $uri =404;
            fastcgi_pass unix:/tmp/php-cgi-81.sock;
            fastcgi_index index.php;
            include fastcgi.conf;
            fastcgi_read_timeout 300;
        }
    }

    # ─── CACHE FILE STATIS ───────────────────────────────
    location ~* \.(jpg|jpeg|gif|png|webp|css|js|ico|svg|woff|woff2|ttf|eot|mp4|mp3|pdf)$ {
        expires 30d;
        access_log off;
        log_not_found off;
        add_header Cache-Control "public, immutable";
    }

    # ─── SECURITY HEADERS ────────────────────────────────
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;

    # ─── LOG (Opsional: bisa dimatikan untuk performa) ───
    access_log /www/wwwlogs/sims.domain-anda.com.log;
    error_log /www/wwwlogs/sims.domain-anda.com.error.log;
}
```

4. Klik **Save** lalu klik **Restart** Nginx.

---

## Langkah 5 — Set Permission Folder

Jalankan di **Terminal** aaPanel:

```bash
# Set kepemilikan ke user web server
chown -R www:www /www/wwwroot/sims.domain-anda.com/

# Set permission folder uploads agar bisa ditulis
chmod -R 775 /www/wwwroot/sims.domain-anda.com/uploads/

# Buat folder uploads jika belum ada
mkdir -p /www/wwwroot/sims.domain-anda.com/uploads/attendance
mkdir -p /www/wwwroot/sims.domain-anda.com/uploads/logs
mkdir -p /www/wwwroot/sims.domain-anda.com/uploads/templates

# Set permission config agar tidak bisa ditulis dari web
chmod 644 /www/wwwroot/sims.domain-anda.com/config/config.php
chmod 644 /www/wwwroot/sims.domain-anda.com/config/database.php
```

Atau lewat **File Manager** aaPanel:
1. Klik kanan folder `uploads` → **Permission** → Set `775` → Centang **Apply to sub-directories**

---

## Langkah 6 — Jalankan Migrasi Database

> **INI WAJIB!** Terutama jika database di hosting sudah ada tapi strukturnya belum lengkap.

1. Buka browser: `https://sims.domain-anda.com/migrate_all.php`
2. Tunggu sampai muncul:
   ```
   === MIGRATION COMPLETED SUCCESSFULLY ===
   ```
3. Script ini AMAN dijalankan berkali-kali. Data lama TIDAK akan hilang.
4. **Setelah sukses**, hapus atau rename file migration:
   ```bash
   mv /www/wwwroot/sims.domain-anda.com/migrate_all.php /www/wwwroot/sims.domain-anda.com/migrate_all.php.bak
   ```

---

## Langkah 7 — Login & Verifikasi

1. Buka `https://sims.domain-anda.com/login`
2. Login dengan:
   - **Username**: `superadmin`
   - **Password**: `password123`
3. **Segera ganti password** di menu pengaturan akun!

---

## Langkah 8 — Setup SSL (HTTPS)

1. Di aaPanel → **Website** → Klik domain → **SSL**
2. Pilih **Let's Encrypt** → Klik **Apply**
3. Aktifkan **Force HTTPS**
4. aaPanel akan otomatis menambahkan redirect dan konfigurasi SSL

---

## Troubleshooting

### ❌ Error 404 pada semua halaman
**Penyebab**: Nginx belum direstart atau konfigurasi belum di-save.
**Solusi**:
```bash
# Cek konfigurasi nginx valid
nginx -t
# Restart nginx
/etc/init.d/nginx restart
```

### ❌ Error 403 Forbidden
**Penyebab**: Permission folder salah.
**Solusi**:
```bash
chown -R www:www /www/wwwroot/sims.domain-anda.com/
chmod -R 755 /www/wwwroot/sims.domain-anda.com/
chmod -R 775 /www/wwwroot/sims.domain-anda.com/uploads/
```

### ❌ Error 502 Bad Gateway
**Penyebab**: PHP-FPM belum berjalan atau versi socket salah.
**Solusi**:
1. Cek PHP berjalan: aaPanel → **App Store** → **PHP** → klik **Status**
2. Pastikan versi socket di nginx config sesuai. Cek socket yang tersedia:
   ```bash
   ls -la /tmp/php-cgi-*.sock
   ```
3. Sesuaikan baris `fastcgi_pass` di config nginx.

### ❌ Error "No input file specified"
**Penyebab**: `root` path di nginx salah atau file tidak ada di lokasi tersebut.
**Solusi**:
1. Pastikan `root` di nginx config mengarah ke folder yang benar
2. Cek file benar-benar ada:
   ```bash
   ls -la /www/wwwroot/sims.domain-anda.com/index.php
   ```

### ❌ Upload foto/CSV gagal
**Penyebab**: Batas upload PHP terlalu kecil.
**Solusi**: Di aaPanel → **App Store** → **PHP** → **Config** → ubah:
```ini
upload_max_filesize = 50M
post_max_size = 55M
max_execution_time = 300
memory_limit = 256M
```

### ❌ Login redirect loop / session hilang
**Penyebab**: Folder session PHP tidak writable.
**Solusi**:
```bash
mkdir -p /tmp
chmod 1777 /tmp
```

### ❌ Halaman admin/guru blank putih
**Penyebab**: Ekstensi PHP belum diaktifkan.
**Solusi**: Di aaPanel → PHP → **Extensions** → Install:
- `pdo_mysql`
- `mbstring`
- `json`
- `fileinfo`
- `openssl`

---

## Update Kode di Hosting (Tanpa Upload Ulang Database)

Untuk update berikutnya, cukup:

1. Upload file-file yang berubah via File Manager aaPanel
2. **JANGAN** upload ulang `config/config.php` (karena sudah diset untuk hosting)
3. Jika ada perubahan struktur database, upload `migrate_all.php` baru lalu jalankan:
   ```
   https://sims.domain-anda.com/migrate_all.php
   ```
4. Hapus/rename `migrate_all.php` setelah selesai

---

## Checklist Final

- [ ] File `index.php` ada di root folder website
- [ ] Database sudah terkoneksi (cek di `config/config.php`)
- [ ] Nginx config sudah di-save dan direstart
- [ ] `migrate_all.php` sudah dijalankan dan hasilnya SUCCESS
- [ ] `migrate_all.php` sudah dihapus/di-rename
- [ ] Folder `uploads/` writable (775)
- [ ] SSL sudah aktif (HTTPS)
- [ ] Password superadmin sudah diganti
