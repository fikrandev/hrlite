# 📘 DOKUMENTASI SIMS
### School Information Management System — Bina Insan Palu
> **Versi Dokumen:** 1.0.0 — 18 Mei 2026  
> **Versi Aplikasi:** 1.1.0  
> **Stack:** PHP Vanilla + MySQL + Tailwind CSS (CDN) + jQuery  
> **Timezone:** Asia/Makassar (WITA)

---

## DAFTAR ISI

1. [Arsitektur Sistem](#1-arsitektur-sistem)
2. [Struktur Direktori](#2-struktur-direktori)
3. [Alur Autentikasi & Otorisasi](#3-alur-autentikasi--otorisasi)
4. [Sistem Role & Permission (RBAC)](#4-sistem-role--permission-rbac)
5. [Modul-Modul Aplikasi](#5-modul-modul-aplikasi)
6. [Alur Bisnis Utama](#6-alur-bisnis-utama)
7. [Skema Database](#7-skema-database)
8. [Sistem Migrasi & Schema Guard](#8-sistem-migrasi--schema-guard)
9. [API Endpoints](#9-api-endpoints)
10. [Keamanan](#10-keamanan)
11. [Deployment](#11-deployment)
12. [Riwayat Pengembangan](#12-riwayat-pengembangan)
13. [Catatan Pengembang](#13-catatan-pengembang)

---

## 1. ARSITEKTUR SISTEM

```
┌─────────────────────────────────────────────────────┐
│                    BROWSER / PWA                     │
├────────────┬────────────┬────────────┬───────────────┤
│  Admin Web │  Guru PWA  │Pegawai PWA │  Yayasan Web  │
├────────────┴────────────┴────────────┴───────────────┤
│              ROUTING & MIDDLEWARE LAYER               │
│  config.php → database.php → functions.php           │
│  auth.php → rbac.php → api_guard.php                 │
├──────────────────────────────────────────────────────┤
│              BUSINESS LOGIC LAYER                     │
│  leave_helpers.php │ attendance_helpers.php           │
│  teacher_helpers.php │ settings_cache.php             │
├──────────────────────────────────────────────────────┤
│              DATA LAYER (PDO + MySQL)                 │
│  migrate.php → schema_guard.php                      │
│  config/migrate.php (tabel tambahan)                 │
└──────────────────────────────────────────────────────┘
```

### Pola Arsitektur
- **MVC-lite**: Tidak menggunakan framework, tapi mengikuti pola pemisahan:
  - **Model**: Query PDO langsung + helper functions
  - **View**: File PHP di `views/` (guru, pegawai) dan inline di `admin/`
  - **Controller**: POST handler di awal file sebelum HTML output
- **Modular Includes**: Setiap domain bisnis punya helper file sendiri
- **API Guard Pattern**: Semua endpoint JSON dilindungi `api_guard()`

---

## 2. STRUKTUR DIREKTORI

```
sims/
├── config/
│   ├── config.php          # Konfigurasi global (APP_URL, DB, Session)
│   ├── database.php        # Koneksi PDO MySQL
│   └── migrate.php         # Migrasi tabel tambahan (leave_types, dll)
│
├── includes/
│   ├── functions.php       # Utility global (CSRF, redirect, sanitize, flash)
│   ├── auth.php            # Login check, remember-me token, check_role()
│   ├── rbac.php            # RBAC dinamis (role profiles, permissions, scopes)
│   ├── api_guard.php       # Middleware JSON API (auth + CSRF + rate limit)
│   ├── schema_guard.php    # Guard migrasi skema runtime (versi flag)
│   ├── attendance_helpers.php  # GPS, jadwal, Haversine distance
│   ├── leave_helpers.php       # Saldo cuti, deduction plan, restore
│   ├── teacher_helpers.php     # Izin guru, delegasi jadwal, jurnal
│   ├── settings_cache.php      # Cache pengaturan dari tabel settings
│   ├── error_handler.php       # Exception handler global + logging
│   ├── security_headers.php    # HTTP security headers
│   └── components/             # Shared UI components
│       ├── leave_balance.php
│       ├── leave_form.php
│       └── leave_history.php
│
├── layouts/
│   ├── header.php          # Layout admin (sidebar, topbar, CSS/JS)
│   └── footer.php          # Footer + custom confirm dialog + loading overlay
│
├── admin/                  # Panel Admin (web desktop)
│   ├── index.php           # Dashboard statistik
│   ├── pegawai.php         # CRUD data pegawai
│   ├── siswa.php           # CRUD data siswa
│   ├── cuti.php            # Master saldo cuti
│   ├── data_cuti.php       # Monitoring pengajuan cuti
│   ├── approval_cuti.php   # Multi-level approval cuti
│   ├── jadwal_absen.php    # Jadwal absensi + lokasi GPS
│   ├── jurnal_guru.php     # Monitoring jurnal guru + jadwal mengajar
│   ├── jurnal_staff.php    # Monitoring jurnal staff
│   ├── jadwal_staff.php    # Jadwal kerja staff
│   ├── izin_guru.php       # Monitoring izin guru
│   ├── ibadah_guru.php     # Rekap ibadah guru
│   ├── keterlambatan_siswa.php  # Rekap keterlambatan siswa
│   ├── persuratan.php      # Manajemen surat masuk/keluar
│   ├── profil.php          # Profil & ganti password admin
│   ├── import_jadwal.php   # Import jadwal via CSV
│   ├── hapus_jadwal_massal.php  # Reset massal jadwal
│   ├── print_rekap_absen.php    # Cetak rekap absensi
│   ├── print_rekap_jurnal.php   # Cetak rekap jurnal
│   └── cetak_surat_masuk.php    # Cetak laporan surat
│
├── guru/                   # PWA Guru (mobile-first)
│   ├── index.php           # Entry point + POST handlers
│   └── views/
│       ├── dashboard.php   # Dashboard guru
│       ├── absen.php       # Check-in/out GPS
│       ├── jurnal.php      # Input jurnal mengajar
│       ├── cuti.php        # Pengajuan cuti
│       ├── izin.php        # Pengajuan izin + delegasi
│       ├── jadwal.php      # Lihat jadwal mengajar
│       ├── ibadah.php      # Laporan ibadah harian
│       ├── rekap.php       # Rekap pribadi
│       ├── keterlambatan.php    # Input keterlambatan siswa
│       ├── akun.php        # Profil guru
│       └── data_jurnal.php # Riwayat jurnal
│
├── pegawai/                # PWA Pegawai/Staff (mobile-first)
│   ├── index.php           # Entry point + POST handlers
│   └── views/
│       ├── dashboard.php   # Dashboard pegawai
│       ├── absen.php       # Check-in/out GPS
│       ├── jurnal.php      # Input jurnal kerja
│       ├── cuti.php        # Pengajuan cuti
│       ├── izin.php        # Pengajuan izin
│       ├── jadwal.php      # Lihat jadwal kerja
│       ├── rekap.php       # Rekap pribadi
│       └── akun.php        # Profil pegawai
│
├── api/                    # REST-like JSON API
│   ├── attendance.php      # Check-in/out + GPS validation
│   ├── teacher_journal.php # CRUD jurnal guru
│   ├── staff_journal.php   # CRUD jurnal staff
│   ├── teacher_schedule.php # Update/delete jadwal guru
│   └── ibadah_report.php   # Laporan ibadah (tilawah/sholat/qiyamul)
│
├── superadmin/             # Panel Superadmin
│   ├── index.php           # Dashboard statistik user
│   ├── users.php           # Manajemen user & akun
│   ├── roles.php           # Manajemen role dinamis (RBAC)
│   ├── pengaturan.php      # Pengaturan sistem global
│   ├── referensi.php       # Data referensi (jenis cuti, dll)
│   └── print_accounts.php  # Cetak daftar akun
│
├── yayasan/                # Panel Yayasan
│   ├── index.php           # Dashboard yayasan (statistik)
│   └── cuti.php            # Monitoring cuti semua unit
│
├── migrate.php             # Tool migrasi database (CLI/browser)
├── login.php               # Halaman login
├── logout.php              # Logout + hapus remember token
├── redirect.php            # Router setelah login (berdasarkan role)
└── uploads/                # File upload (foto, lampiran, log)
    ├── documents/
    └── leave_attachments/
```

---

## 3. ALUR AUTENTIKASI & OTORISASI

### 3.1 Alur Login

```mermaid
flowchart TD
    A[User buka login.php] --> B{POST login?}
    B -->|Ya| C[verify_csrf]
    C --> D[Query user + password_verify]
    D -->|Cocok| E[session_regenerate_id]
    E --> F[Set session variables]
    F --> G[remember_login_issue_token]
    G --> H[redirect.php]
    H --> I{Cek role}
    I -->|Superadmin| J[/superadmin/]
    I -->|Admin/HRD/Kepsek| K[/admin/]
    I -->|Guru| L[/guru/]
    I -->|Pegawai/Staff| M[/pegawai/]
    I -->|Yayasan| N[/yayasan/]
    D -->|Gagal| O[Flash error → login.php]
```

### 3.2 Persistent Login (Remember Me)
- Setiap login sukses → generate `selector:validator` token
- Disimpan di tabel `auth_remember_tokens` (hash SHA-256)
- Cookie `sims_remember` berlaku 10 tahun
- Setiap auto-login → token dirotasi (anti-replay)
- Logout → hapus token DB + clear cookie

### 3.3 Session
- Lifetime: 10 tahun (persistent until explicit logout)
- Cookie: `HttpOnly`, `SameSite=Lax`, `Secure` (jika HTTPS)
- Sliding expiration: Diperpanjang setiap request

### 3.4 Middleware Chain
Setiap halaman yang butuh autentikasi memuat:
```
config/database.php → config/config.php → includes/functions.php
→ check_login() → check_role() → check_permission()
```

---

## 4. SISTEM ROLE & PERMISSION (RBAC)

### 4.1 Role Bawaan Sistem

| Role | Panel | Keterangan |
|------|-------|------------|
| Superadmin | `/superadmin/` | Full akses, kelola user & role |
| Admin | `/admin/` | Operasional harian, data master |
| Kepala Sekolah | `/admin/` | Approval cuti guru, monitoring |
| HRD | `/admin/` | Approval cuti tahap 1 |
| Sekretaris Yayasan | `/admin/` | Approval cuti staff tahap 2 |
| Ketua Yayasan | `/admin/` | Approval cuti final (opsional) |
| Yayasan | `/yayasan/` | Dashboard monitoring yayasan |
| Guru | `/guru/` | PWA mobile guru |
| Pegawai | `/pegawai/` | PWA mobile pegawai |
| Staff | `/pegawai/` | Alias pegawai |
| Tim Kebersihan | `/pegawai/` | PWA mobile |
| Tim Keamanan | `/pegawai/` | PWA mobile |

### 4.2 RBAC Dinamis
Superadmin bisa membuat **Role Profile** kustom di `/superadmin/roles.php`:
- Setiap profile punya `base_role` (menentukan panel akses)
- Permission per modul: `can_view`, `can_create`, `can_update`, `can_delete`, `can_approve`
- Scope filter: membatasi data berdasarkan `unit` atau `jenjang`

### 4.3 Modul Permission

| Module Key | Nama Modul |
|-----------|------------|
| `dashboard` | Dashboard |
| `master_pegawai` | Data Pegawai |
| `master_siswa` | Data Siswa |
| `journal_guru` | Jurnal Guru |
| `journal_staff` | Jurnal Staff |
| `attendance_schedule` | Jadwal Absen |
| `leave_balance` | Master Sisa Cuti |
| `leave_approval` | Approval Cuti |
| `izin_guru` | Monitoring Izin Guru |
| `ibadah_guru` | Rekap Ibadah |
| `persuratan` | Persuratan |
| `user_management` | Manajemen User |
| `system_settings` | Pengaturan Sistem |

### 4.4 Fungsi Utama
- `user_can($module, $action)` — Cek izin user (RBAC dinamis → fallback legacy)
- `check_permission($module, $action)` — Guard redirect jika tidak punya izin
- `check_role($roles)` — Cek role dasar user
- `build_employee_scope_sql()` — Filter query berdasarkan scope role

---

## 5. MODUL-MODUL APLIKASI

### 5.1 Absensi (GPS-based)
- **Check-in**: Validasi lokasi GPS via Haversine formula
- **Geofencing**: Radius 30m untuk kampus utama, bebas untuk lokasi lain
- **Status otomatis**: `Hadir` / `Terlambat` (berdasarkan jadwal)
- **Check-out**: Catat waktu pulang + koordinat GPS
- **Jadwal per pegawai**: Bisa beda lokasi tiap hari (`attendance_schedules`)

### 5.2 Jurnal Mengajar (Guru)
- Terikat jadwal mengajar (`teacher_schedules`)
- Status: `Draft`, `Submitted`, `Off`
- Mendukung delegasi (guru pengganti mengisi jurnal)
- Minimum 15 karakter keterangan

### 5.3 Jurnal Kerja (Staff)
- Terikat jadwal kerja (`staff_schedules`)
- Field: aktivitas, ruangan, tipe kerja, waktu

### 5.4 Pengajuan Cuti (Multi-type + Multi-level Approval)
- Mendukung multiple jenis cuti (Tahunan, Sakit, dll)
- Auto-deduction saldo saat submit
- Lampiran file (maks 5 file)
- Approval bertahap (lihat Bagian 6)

### 5.5 Pengajuan Izin Guru
- Tipe: Tidak Masuk, Keluar Kelas, Keluar Sekolah
- Pilih jadwal yang terdampak (chips UI)
- Delegasi guru pengganti otomatis
- Approval oleh Kepala Sekolah

### 5.6 Ibadah Harian
- 3 jenis: Tilawah, Sholat, Qiyamul Lail
- Quick submit (1 tap) atau detail input
- Rekap admin per periode

### 5.7 Keterlambatan Siswa
- Guru mencatat siswa terlambat dari PWA
- Scope validasi: guru hanya bisa catat siswa di jenjangnya
- Rekap admin per periode

### 5.8 Persuratan
- Surat masuk: no surat, pengirim, perihal, penerima, unit
- Cetak laporan surat per periode

---

## 6. ALUR BISNIS UTAMA

### 6.1 Alur Approval Cuti

```
┌─────────────────────────────────────────────────────┐
│                  ALUR CUTI GURU                      │
│                                                      │
│  Guru Submit ──► HRD Review ──► Kepala Sekolah      │
│  (auto deduct)    (approve)      (final approve)     │
│                                                      │
│  * status_sekretaris = auto-skip "Dilewati"          │
│  * Jika HRD reject → saldo di-restore               │
└─────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────┐
│                  ALUR CUTI STAFF                     │
│                                                      │
│  Staff Submit ──► HRD Review ──► Sekretaris Yayasan │
│  (auto deduct)    (approve)      (final approve)     │
│                                                      │
│  * status_kepsek = auto-skip "Dilewati"              │
│  * Jika HRD reject → saldo di-restore               │
└─────────────────────────────────────────────────────┘
```

**Status Flow:**
```
Pending → (HRD Approve) → Pending → (Final Approve) → Disetujui
Pending → (Any Stage Reject) → Ditolak (+ saldo restore)
```

**Deduksi Saldo:**
1. Saat submit: `build_leave_deduction_plan()` → `apply_leave_deduction_details(mode='deduct')`
2. Jika ditolak: `apply_leave_deduction_details(mode='restore')`
3. Prioritas: Saldo jenis terpilih → overflow ke Cuti Tahunan

### 6.2 Alur Absensi GPS

```
Pegawai buka PWA → Klik Check-in → Browser kirim GPS
→ API terima koordinat → Resolve jadwal hari ini
→ Hitung jarak Haversine ke lokasi target
→ Jika kampus utama: wajib ≤30m
→ Tentukan status (Hadir/Terlambat berdasarkan jadwal)
→ Simpan attendance_record + snapshot lokasi
```

### 6.3 Alur Izin Guru + Delegasi

```
Guru pilih tipe izin → Pilih tanggal → Pilih jadwal terdampak
→ Pilih guru pengganti → Submit
→ Sistem buat teacher_izin_requests (status=Pending)
→ Sistem buat teacher_schedule_delegations per jadwal
→ Kepala Sekolah approve → status=Approved
→ Guru pengganti bisa isi jurnal untuk jadwal tersebut
```

---

## 7. SKEMA DATABASE

### Tabel Utama

| Tabel | Fungsi |
|-------|--------|
| `users` | Akun login (username, password, role, access_role_id) |
| `employees` | Data pegawai/guru (nama, NIP, unit, jabatan) |
| `students` | Data siswa |
| `settings` | Pengaturan sistem (key-value) |
| `attendance_records` | Record absensi harian |
| `attendance_schedules` | Jadwal absen per pegawai per hari |
| `teacher_schedules` | Jadwal mengajar guru |
| `teacher_journals` | Jurnal mengajar guru |
| `staff_schedules` | Jadwal kerja staff |
| `staff_journals` | Jurnal kerja staff |
| `leave_types` | Jenis cuti (Tahunan, Sakit, dll) |
| `employee_leaves` | Saldo cuti per pegawai per tahun |
| `leave_requests` | Pengajuan cuti + multi-level status |
| `teacher_izin_requests` | Pengajuan izin guru |
| `teacher_schedule_delegations` | Delegasi jadwal ke guru pengganti |
| `ibadah_reports` | Laporan ibadah harian |
| `student_late_reports` | Keterlambatan siswa |
| `surat_masuk` | Data surat masuk |
| `access_roles` | Role profile dinamis (RBAC) |
| `access_role_permissions` | Permission per role per modul |
| `access_role_scopes` | Scope filter per role (unit/jenjang) |
| `ref_base_roles` | Referensi base role |
| `auth_remember_tokens` | Token persistent login |

### Kolom Penting leave_requests

```sql
-- Multi-level approval columns:
status              -- 'Pending' / 'Disetujui' / 'Ditolak'
current_approver_role -- Role yang sedang menunggu approval
status_hrd          -- 'Pending' / 'Approved' / 'Rejected'
status_kepsek       -- 'Pending' / 'Approved' / 'Rejected'
status_sekretaris   -- 'Pending' / 'Approved' / 'Rejected'
status_ketua_yayasan-- 'Pending' / 'Approved' / 'Rejected'
note_hrd, note_kepsek, note_sekretaris, note_ketua_yayasan
deduction_details   -- JSON snapshot deduksi saldo
```

---

## 8. SISTEM MIGRASI & SCHEMA GUARD

### 8.1 migrate.php (Full Migration)
- Jalankan via browser atau CLI: `php migrate.php`
- Idempotent — aman dijalankan berkali-kali
- Membuat semua tabel inti + kolom + index

### 8.2 Schema Guard (Runtime)
- File: `includes/schema_guard.php`
- Menggunakan file flag `uploads/.schema_version`
- Hanya jalankan `ensure_*` functions saat versi berubah
- Bump `SIMS_SCHEMA_VERSION` di schema_guard.php saat ada perubahan skema
- Force reset: `?_schema_reset=1` (Superadmin only)

### 8.3 Cara Menambah Tabel/Kolom Baru
1. Buat fungsi `ensure_xxx()` di helper yang sesuai
2. Daftarkan di `schema_guard.php` → `schema_guard_run()`
3. Bump `SIMS_SCHEMA_VERSION`
4. Deploy — skema otomatis ter-update saat request pertama

---

## 9. API ENDPOINTS

Semua API dilindungi oleh `api_guard()` (Session auth + CSRF + Rate limit).

| Endpoint | Method | Fungsi |
|----------|--------|--------|
| `api/attendance.php?action=check_in` | POST | Check-in GPS |
| `api/attendance.php?action=check_out` | POST | Check-out GPS |
| `api/attendance.php?action=status` | POST | Status absen hari ini |
| `api/teacher_journal.php?action=create` | POST | Simpan jurnal guru |
| `api/teacher_journal.php?action=list` | GET | List jurnal guru |
| `api/teacher_journal.php?action=delete` | POST | Hapus jurnal guru |
| `api/staff_journal.php?action=create` | POST | Simpan jurnal staff |
| `api/staff_journal.php?action=list` | GET | List jurnal staff |
| `api/ibadah_report.php?action=submit_tilawah` | POST | Laporan tilawah |
| `api/ibadah_report.php?action=submit_sholat` | POST | Laporan sholat |
| `api/ibadah_report.php?action=submit_qiyamul` | POST | Laporan qiyamul |
| `api/ibadah_report.php?action=quick_submit` | POST | Quick submit ibadah |
| `api/teacher_schedule.php?action=update` | POST | Update jadwal guru |
| `api/teacher_schedule.php?action=delete` | POST | Hapus jadwal guru |

---

## 10. KEAMANAN

| Layer | Implementasi |
|-------|-------------|
| **CSRF** | Token per-session, validasi via `verify_csrf()` / `csrf_field()` |
| **XSS** | `htmlspecialchars()` pada semua output user-controlled |
| **SQL Injection** | PDO Prepared Statements di semua query |
| **Auth** | Session-based + remember-me token (SHA-256) |
| **Rate Limit** | Session-based, 60 req/menit per endpoint API |
| **Headers** | X-Frame-Options, X-Content-Type-Options, Referrer-Policy |
| **Geofencing** | Validasi jarak GPS ≤30m untuk kampus utama |
| **Error Handling** | `sims_log()` untuk logging, pesan generik ke user |
| **Upload** | Validasi ekstensi, rename file, folder terproteksi |

---

## 11. DEPLOYMENT

### Lokal (XAMPP)
1. Salin folder ke `htdocs/sims/`
2. Buat database `db_sims` di phpMyAdmin
3. Akses `http://localhost/sims/migrate.php`
4. Login: akun default dari migrasi

### VPS (aaPanel + Nginx)
- Lihat file `DEPLOY_AAPANEL_NGINX.md` di root project
- Set environment variables: `APP_URL`, `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`
- Pastikan `uploads/` writable (chmod 775)

---

## 12. RIWAYAT PENGEMBANGAN

> Tambahkan catatan setiap ada perubahan signifikan.

### v1.1.0 — 18 Mei 2026
- ✅ Arsitektur modular (extract helpers dari functions.php)
- ✅ RBAC dinamis (role profiles + permissions + scopes)
- ✅ Multi-type cuti (Tahunan, Sakit, dll) dengan auto-deduction
- ✅ Multi-level approval cuti (HRD → Kepsek/Sekretaris)
- ✅ Schema Guard (migrasi runtime berbasis versi)
- ✅ Persistent login (remember-me token)
- ✅ API Guard middleware (auth + CSRF + rate limit)
- ✅ Sistem izin guru + delegasi jadwal
- ✅ Laporan ibadah harian (Tilawah, Sholat, Qiyamul)
- ✅ Keterlambatan siswa (input oleh guru)
- ✅ Persuratan (surat masuk/keluar)
- ✅ Security audit: 18 bug diperbaiki (XSS, CSRF, info disclosure)

### v1.0.0 — Rilis Awal
- Sistem absensi GPS dasar
- Jurnal mengajar guru
- Pengajuan cuti sederhana
- Dashboard admin

---

## 13. CATATAN PENGEMBANG

### Pola yang Harus Diikuti
1. **Setiap halaman admin** harus memuat chain:
   ```php
   require_once dirname(__DIR__) . '/config/database.php';
   require_once dirname(__DIR__) . '/config/config.php';
   require_once dirname(__DIR__) . '/includes/functions.php';
   check_login();
   check_role(admin_panel_roles());
   check_permission('module_key', 'action');
   ```

2. **Setiap tabel baru** → buat `ensure_xxx()` → daftarkan di `schema_guard.php`

3. **Setiap form POST** → wajib `csrf_field()` dan `verify_csrf()`

4. **Setiap output data** → wajib `htmlspecialchars()`

5. **Setiap API endpoint** → gunakan `api_guard()` + `api_handle()`

6. **Error handling** → gunakan `sims_log()`, JANGAN `file_put_contents()` ke file publik

### File Penting yang Sering Diubah
| File | Kapan Diubah |
|------|-------------|
| `includes/schema_guard.php` | Saat menambah tabel/kolom baru |
| `includes/rbac.php` | Saat menambah modul permission baru |
| `redirect.php` | Saat menambah role baru |
| `layouts/header.php` | Saat menambah menu sidebar |
| `migrate.php` | Saat menambah tabel inti baru |

### Konvensi Penamaan
- Tabel: `snake_case` (contoh: `teacher_schedules`)
- File PHP: `snake_case` (contoh: `jurnal_guru.php`)
- Fungsi: `snake_case` (contoh: `get_employee_schedule_for_date`)
- CSS: Tailwind utility classes
- Hari: Bahasa Indonesia (`Senin`, `Selasa`, dst)

---

*Dokumen ini bisa diperbarui kapan saja. Tambahkan catatan di bagian **Riwayat Pengembangan** setiap ada perubahan signifikan.*
