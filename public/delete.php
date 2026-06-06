<?php
// File: public/delete.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/DosenRepository.php';

Auth::requireRole('admin'); // Hanya admin yang diperbolehkan menghapus data (RBAC server-side)

$id = (int)($_GET['id'] ?? 0);
$pdo = Database::getConnection();
$repo = new DosenRepository($pdo);

Auth::initSession();

if ($id > 0) {
    try {
        $userId = Auth::getUserId();
        if ($repo->softDelete($id, $userId)) {
            $_SESSION['success_msg'] = 'Data dosen berhasil dipindahkan ke Tempat Sampah (Soft Delete).';
        } else {
            $_SESSION['error_msg'] = 'Gagal menghapus dosen atau data tidak ditemukan.';
        }
    } catch (Exception $e) {
        $_SESSION['error_msg'] = 'Terjadi kesalahan sistem: ' . $e->getMessage();
    }
} else {
    $_SESSION['error_msg'] = 'Parameter ID dosen tidak valid.';
}

header("Location: index.php");
exit;
