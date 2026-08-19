-- Database sims
CREATE DATABASE IF NOT EXISTS db_sims;
USE db_sims;

-- Tabel Pengaturan Sistem
CREATE TABLE settings (
    setting_key VARCHAR(50) PRIMARY KEY,
    setting_value LONGTEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Initial Settings
INSERT INTO settings (setting_key, setting_value) VALUES 
('school_name', 'SIMS Sekolah Management'),
('school_logo', 'default_logo.png'),
('school_favicon', 'default_favicon.png');

-- Tabel Users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    role ENUM('Superadmin', 'Admin', 'Yayasan', 'Kepala Sekolah', 'Wakil Kepala Sekolah', 'Guru', 'Pegawai') NOT NULL,
    foto VARCHAR(255) DEFAULT 'default.png',
    status ENUM('Aktif', 'Nonaktif') DEFAULT 'Aktif',
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert Default Superadmin (password: password123)
INSERT INTO users (username, password, nama_lengkap, role) 
VALUES ('superadmin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Super User Account', 'Superadmin');

-- Tabel Pegawai
CREATE TABLE IF NOT EXISTS employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id VARCHAR(50) NULL, -- id_pegawai
    niy VARCHAR(50) NULL,
    nik VARCHAR(20) NULL,
    full_name VARCHAR(150) NOT NULL, -- nama_lengkap
    name_with_title VARCHAR(200) NULL, -- nama_dengan_gelar
    gender ENUM('Laki-laki', 'Perempuan') NULL, -- jenis_kelamin
    birth_place VARCHAR(100) NULL, -- tempat_lahir
    birth_date DATE NULL, -- tanggal_lahir
    mother_name VARCHAR(150) NULL, -- nama_ibu_kandung
    marital_status VARCHAR(50) NULL, -- status_pernikahan
    kk_document VARCHAR(255) NULL, -- upload_kk
    ktp_regency VARCHAR(100) NULL, -- kabupaten_ktp
    ktp_district VARCHAR(100) NULL, -- kecamatan_ktp
    ktp_village VARCHAR(100) NULL, -- kelurahan_ktp
    ktp_address TEXT NULL, -- alamat_ktp
    current_regency VARCHAR(100) NULL, -- kabupaten_sekarang
    current_district VARCHAR(100) NULL, -- kecamatan_sekarang
    current_village VARCHAR(100) NULL, -- kelurahan_sekarang
    current_address TEXT NULL, -- alamat_sekarang
    hired_date DATE NULL, -- tgl_diterima
    employment_status VARCHAR(100) NULL, -- status_kepegawaian
    employment_unit VARCHAR(100) NULL, -- unit_pegawai
    employment_type VARCHAR(100) NULL, -- jenis_kepegawaian
    position VARCHAR(100) NULL, -- jabatan
    dapodik_status VARCHAR(50) NULL, -- status_dapodik
    status ENUM('Aktif', 'Nonaktif') DEFAULT 'Aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Tabel Siswa
CREATE TABLE IF NOT EXISTS students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa VARCHAR(50) NOT NULL UNIQUE,
    nama_lengkap VARCHAR(150) NOT NULL,
    tempat_lahir VARCHAR(100) NULL,
    tgl_lahir DATE NULL,
    umur INT NULL,
    jenis_kelamin ENUM('Laki-laki', 'Perempuan') NULL,
    no_nik VARCHAR(20) NULL,
    no_kk VARCHAR(20) NULL,
    no_registrasi_akta VARCHAR(50) NULL,
    kebutuhan_khusus VARCHAR(100) NULL,
    anak_ke INT NULL,
    alergi VARCHAR(100) NULL,
    nama_alergi VARCHAR(100) NULL,
    tinggi_badan INT NULL,
    berat_badan INT NULL,
    asal_sekolah VARCHAR(150) NULL,
    alamat_sekolah TEXT NULL,
    nis VARCHAR(20) NULL,
    nisn VARCHAR(20) NULL,
    nama_ayah VARCHAR(150) NULL,
    nama_ibu VARCHAR(150) NULL,
    alamat TEXT NULL,
    rt VARCHAR(10) NULL,
    rw VARCHAR(10) NULL,
    kelurahan VARCHAR(100) NULL,
    kecamatan VARCHAR(100) NULL,
    kota VARCHAR(100) NULL,
    provinsi VARCHAR(100) NULL,
    kode_pos VARCHAR(10) NULL,
    lintang VARCHAR(50) NULL,
    bujur VARCHAR(50) NULL,
    tempat_tinggal VARCHAR(100) NULL,
    moda_transportasi VARCHAR(100) NULL,
    dusun VARCHAR(100) NULL,
    no_hp VARCHAR(20) NULL,
    jenjang VARCHAR(50) NULL,
    tahun_ajaran VARCHAR(20) NULL,
    semester ENUM('Ganjil', 'Genap') NULL,
    nik_ibu VARCHAR(20) NULL,
    tahun_lahir_ibu VARCHAR(4) NULL,
    pendidikan_ibu VARCHAR(50) NULL,
    pekerjaan_ibu VARCHAR(100) NULL,
    kantor_ibu VARCHAR(150) NULL,
    jabatan_ibu VARCHAR(100) NULL,
    penghasilan_ibu VARCHAR(50) NULL,
    kebutuhan_khusus_ibu VARCHAR(100) NULL,
    nik_ayah VARCHAR(20) NULL,
    tahun_lahir_ayah VARCHAR(4) NULL,
    pendidikan_ayah VARCHAR(50) NULL,
    pekerjaan_ayah VARCHAR(100) NULL,
    kantor_ayah VARCHAR(150) NULL,
    jabatan_ayah VARCHAR(100) NULL,
    penghasilan_ayah VARCHAR(50) NULL,
    kebutuhan_khusus_ayah VARCHAR(100) NULL,
    email VARCHAR(100) NULL,
    kelas VARCHAR(50) NULL,
    dapodik VARCHAR(50) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Tabel Jadwal Absen Pegawai
CREATE TABLE IF NOT EXISTS attendance_schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    day VARCHAR(20) NOT NULL, -- Hari (Senin, Selasa, dst)
    start_time TIME NULL, -- Jam Masuk
    office_name VARCHAR(100) NOT NULL, -- Nama Kantor
    latitude DECIMAL(10, 8), -- Lintang
    longitude DECIMAL(11, 8), -- Bujur
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- Add employee_id to users table for linking
ALTER TABLE users ADD COLUMN employee_id INT NULL REFERENCES employees(id);

-- Tabel Jurnal Guru (Teacher Journals)
CREATE TABLE IF NOT EXISTS teacher_journals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    schedule_id INT NULL,
    journal_date DATE NOT NULL,
    class_name VARCHAR(50),
    subject VARCHAR(100),
    duty_role_label VARCHAR(100) NULL,
    izin_request_id INT NULL,
    leave_request_id INT NULL,
    activity TEXT,
    topic TEXT,
    student_attendance INT DEFAULT 0,
    notes TEXT,
    status ENUM('Draft', 'Submitted', 'Off') DEFAULT 'Draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- Tabel Jurnal Staff (Staff Journals)
CREATE TABLE IF NOT EXISTS staff_journals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    journal_date DATE NOT NULL,
    work_type VARCHAR(100),
    description TEXT,
    start_time TIME,
    end_time TIME,
    status ENUM('Draft', 'Submitted') DEFAULT 'Draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- Tabel Record Absensi Pegawai
CREATE TABLE IF NOT EXISTS attendance_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    schedule_day VARCHAR(20) NULL, -- Snapshot hari jadwal saat check-in
    scheduled_start_time TIME NULL, -- Snapshot jam masuk jadwal
    schedule_office_name VARCHAR(100) NULL, -- Snapshot nama titik absen
    schedule_latitude DECIMAL(10,8) NULL, -- Snapshot lintang target
    schedule_longitude DECIMAL(11,8) NULL, -- Snapshot bujur target
    schedule_radius_meters INT NULL, -- Snapshot radius validasi (meter)
    check_in_time TIME,
    check_out_time TIME,
    check_in_latitude DECIMAL(10,8),
    check_in_longitude DECIMAL(11,8),
    check_out_latitude DECIMAL(10,8),
    check_out_longitude DECIMAL(11,8),
    check_in_photo VARCHAR(255),
    check_out_photo VARCHAR(255),
    status ENUM('Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha') DEFAULT 'Hadir',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_attendance (employee_id, attendance_date),
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS teacher_schedule_delegations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    izin_request_id INT NULL,
    leave_request_id INT NULL,
    delegation_date DATE NOT NULL,
    schedule_id INT NOT NULL,
    source_employee_id INT NOT NULL,
    replacement_employee_id INT NOT NULL,
    delegation_status ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active',
    created_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tsd_delegation (delegation_date, schedule_id, replacement_employee_id)
);
