<?php
// admin/download_template_siswa.php
// Script to download CSV template for Student Data Import

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles());
check_permission('master_siswa', 'view');

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="template_import_siswa.csv"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');

// Output UTF-8 BOM for Excel compatibility
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Header columns matching the student import parser in admin/siswa.php
$headers = [
    'id_siswa',
    'nama_lengkap',
    'tempat_lahir',
    'tgl_lahir',
    'umur',
    'jenis_kelamin',
    'no_nik',
    'no_kk',
    'no_registrasi_akta',
    'kebutuhan_khusus',
    'anak_ke',
    'alergi',
    'nama_alergi',
    'tinggi_badan',
    'berat_badan',
    'asal_sekolah',
    'alamat_sekolah',
    'nis',
    'nisn',
    'nama_ayah',
    'nama_ibu',
    'alamat',
    'rt',
    'rw',
    'kelurahan',
    'kecamatan',
    'kota',
    'provinsi',
    'kode_pos',
    'lintang',
    'bujur',
    'tempat_tinggal',
    'moda_transportasi',
    'dusun',
    'no_hp',
    'jenjang',
    'tahun_ajaran',
    'semester',
    'nik_ibu',
    'tahun_lahir_ibu',
    'pendidikan_ibu',
    'pekerjaan_ibu',
    'kantor_ibu',
    'jabatan_ibu',
    'penghasilan_ibu',
    'kebutuhan_khusus_ibu',
    'nik_ayah',
    'tahun_lahir_ayah',
    'pendidikan_ayah',
    'pekerjaan_ayah',
    'kantor_ayah',
    'jabatan_ayah',
    'penghasilan_ayah',
    'kebutuhan_khusus_ayah',
    'email',
    'kelas',
    'dapodik'
];

fputcsv($output, $headers);

// Sample Row 1
fputcsv($output, [
    'SIS-2024-001',
    'Ahmad Fauzi',
    'Palu',
    '2012-05-14',
    '12',
    'Laki-laki',
    '7271011405120001',
    '7271012301090001',
    '12345/DIS/2012',
    'Tidak Ada',
    '1',
    'Tidak',
    '',
    '145',
    '40',
    'TK Al-Azhar',
    'Jl. Melati No. 12',
    '1001',
    '0123456789',
    'Bambang Santoso',
    'Nur Hasanah',
    'Jl. Tadulako No. 45',
    '01',
    '02',
    'Besusu Barat',
    'Palu Timur',
    'Kota Palu',
    'Sulawesi Tengah',
    '94118',
    '-0.891234',
    '119.871234',
    'Bersama Orang Tua',
    'Sepeda Motor',
    '',
    '081234567890',
    'SD',
    '2024/2025',
    'Ganjil',
    '7271015508850002',
    '1985',
    'S1',
    'Guru',
    'SMP Negeri 1',
    'Guru',
    '3.000.000 - 5.000.000',
    'Tidak Ada',
    '7271011002800001',
    '1980',
    'S1',
    'PNS',
    'Dinas Pendidikan',
    'Staf',
    '5.000.000 - 10.000.000',
    'Tidak Ada',
    'ahmad.fauzi@example.com',
    '1 Ali',
    'Sudah'
]);

// Sample Row 2
fputcsv($output, [
    'SIS-2024-002',
    'Aisyah Putri',
    'Palu',
    '2012-08-20',
    '12',
    'Perempuan',
    '7271016008120002',
    '7271012301090002',
    '12346/DIS/2012',
    'Tidak Ada',
    '2',
    'Ya',
    'Kacang',
    '140',
    '38',
    'TK Pertiwi',
    'Jl. Mawar No. 5',
    '1002',
    '0123456790',
    'Hendro Prasetyo',
    'Dewi Lestari',
    'Jl. Diponegoro No. 10',
    '03',
    '01',
    'Lere',
    'Palu Barat',
    'Kota Palu',
    'Sulawesi Tengah',
    '94221',
    '-0.895432',
    '119.865432',
    'Bersama Orang Tua',
    'Mobil Pribadi',
    '',
    '082198765432',
    'SD',
    '2024/2025',
    'Ganjil',
    '7271016511870001',
    '1987',
    'D3',
    'Wiraswasta',
    'Toko Lestari',
    'Pemilik',
    '3.000.000 - 5.000.000',
    'Tidak Ada',
    '7271011504820003',
    '1982',
    'S1',
    'Karyawan Swasta',
    'PT Maju Bersama',
    'Supervisor',
    '5.000.000 - 10.000.000',
    'Tidak Ada',
    'aisyah.putri@example.com',
    '1 Fatimah',
    'Sudah'
]);

fclose($output);
exit();
