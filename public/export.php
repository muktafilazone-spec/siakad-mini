<?php
// File: public/export.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/DosenRepository.php';

Auth::requireLogin(); // Hanya memperbolehkan pengguna terotentikasi

$pdo = Database::getConnection();
$repo = new DosenRepository($pdo);

// Tangkap state filter saat ini dari kueri URL
$search = trim($_GET['search'] ?? '');
$program_studi = trim($_GET['program_studi'] ?? '');
$status = trim($_GET['status'] ?? '');

$filters = [
    'search' => $search,
    'program_studi' => $program_studi,
    'status' => $status
];

// Ambil data dosen terfilter dengan batas limit besar agar semuanya terunduh
$dosenList = $repo->all($filters, 'nidn', 'ASC', 100000, 0);

// Konfigurasi header HTTP untuk memicu pengunduhan berkas CSV di browser
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=SIAKAD_Dosen_Ekspor_' . date('Ymd_His') . '.csv');

// Matikan caching browser agar data yang diunduh selalu mutakhir
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Buka penulisan stream output PHP
$output = fopen('php://output', 'w');

// Menyematkan UTF-8 BOM untuk memastikan program Excel dapat membaca karakter Unicode (seperti gelar, spasi khusus) dengan benar
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Tulis baris header kolom
fputcsv($output, ['No', 'NIDN', 'Nama Dosen', 'Email', 'Program Studi', 'Jumlah Mata Kuliah Diampu', 'Status Keaktifan']);

// Tulis data dosen baris demi baris
$no = 1;
foreach ($dosenList as $dosen) {
    fputcsv($output, [
        $no++,
        $dosen['nidn'],
        $dosen['nama'],
        $dosen['email'],
        $dosen['program_studi'],
        $dosen['courses_count'] . ' Mata Kuliah',
        ucfirst($dosen['status'])
    ]);
}

// Tutup stream
fclose($output);
exit;
