<?php
// File: public/logout.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';

Auth::initSession();

$userId = Auth::getUserId();
if ($userId !== null) {
    try {
        $pdo = Database::getConnection();
        $stmtLog = $pdo->prepare("INSERT INTO activity_log (user_id, aksi, entitas, keterangan) VALUES (?, 'logout', 'users', 'Keluar dari sistem')");
        $stmtLog->execute([$userId]);
    } catch (Exception $e) {
        // Abaikan jika tabel log belum siap
    }
}

Auth::logout();

// Alihkan pengguna kembali ke halaman login
header("Location: login.php");
exit;
