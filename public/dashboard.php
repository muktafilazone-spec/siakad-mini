<?php
// File: public/dashboard.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/DosenRepository.php';

Auth::requireLogin(); // Semua pengguna terotentikasi berhak melihat statistik

$pdo = Database::getConnection();

// 1. Ambil total dosen aktif (bukan soft delete)
$stmtTotal = $pdo->query("SELECT COUNT(*) FROM dosen WHERE deleted_at IS NULL");
$totalDosen = (int)$stmtTotal->fetchColumn();

// 2. Ambil statistik jumlah dosen per Program Studi
$stmtProdi = $pdo->query(
    "SELECT program_studi, COUNT(*) as jumlah 
     FROM dosen 
     WHERE deleted_at IS NULL 
     GROUP BY program_studi"
);
$dosenPerProdi = $stmtProdi->fetchAll();

// 3. Ambil statistik status aktif vs nonaktif
$stmtStatus = $pdo->query(
    "SELECT status, COUNT(*) as jumlah 
     FROM dosen 
     WHERE deleted_at IS NULL 
     GROUP BY status"
);
$dosenPerStatus = $stmtStatus->fetchAll();

// 4. Ambil statistik total Mata Kuliah dan SKS
$stmtSks = $pdo->query("SELECT COUNT(*) as total_mk, SUM(sks) as total_sks FROM mata_kuliah");
$mkStats = $stmtSks->fetch();
$totalMK = (int)($mkStats['total_mk'] ?? 0);
$totalSks = (int)($mkStats['total_sks'] ?? 0);

// 5. Total SKS yang sedang diampu (berdasarkan penugasan pivot)
$stmtAmpu = $pdo->query(
    "SELECT SUM(mk.sks) as total_sks_diampu 
     FROM dosen_matakuliah dm 
     JOIN mata_kuliah mk ON dm.matakuliah_id = mk.id
     JOIN dosen d ON dm.dosen_id = d.id
     WHERE d.deleted_at IS NULL"
);
$totalSksDiampu = (int)($stmtAmpu->fetchColumn() ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistik Dashboard - SIAKAD Mini</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="app-container">
        
        <!-- HEADER NAVIGASI -->
        <header class="app-header">
            <div class="app-logo">SIAKAD MINI</div>
            <nav>
                <ul class="nav-links">
                    <li><a href="index.php">Daftar Dosen</a></li>
                    <li class="active"><a href="dashboard.php">Statistik</a></li>
                    <?php if (Auth::isAdmin()): ?>
                        <li><a href="trash.php" style="color: var(--accent-danger);">Tempat Sampah</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
            <div class="user-info-section">
                <span class="user-badge"><?= htmlspecialchars(Auth::getRole() ?? '') ?></span>
                <span style="font-weight: 500; font-size: 0.95rem; color: var(--text-muted);">
                    Halo, <?= htmlspecialchars(Auth::getUsername() ?? '') ?>
                </span>
                <a href="logout.php" class="btn btn-secondary btn-sm">Keluar</a>
            </div>
        </header>

        <!-- CARDS RINGKASAN UTAMA -->
        <section class="stats-grid">
            <div class="stat-card">
                <span class="stat-label">Total Dosen Aktif</span>
                <span class="stat-value"><?= $totalDosen ?></span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Total Mata Kuliah</span>
                <span class="stat-value"><?= $totalMK ?></span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Total Bobot SKS Akademik</span>
                <span class="stat-value"><?= $totalSks ?> SKS</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Total SKS Diampu Dosen</span>
                <span class="stat-value"><?= $totalSksDiampu ?> SKS</span>
            </div>
        </section>

        <!-- DETAIL STATISTIK AGREGAT -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 30px;">
            
            <!-- DOSEN PER PROGRAM STUDI -->
            <main class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <h2 class="card-title">Dosen per Program Studi</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Program Studi</th>
                                <th style="text-align: right;">Jumlah Dosen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($dosenPerProdi)): ?>
                                <tr>
                                    <td colspan="2" style="text-align: center; color: var(--text-muted);">Tidak ada data dosen.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dosenPerProdi as $prodi): ?>
                                    <tr>
                                        <td style="color: var(--text-main); font-weight: 500;">
                                            <?= htmlspecialchars($prodi['program_studi']) ?>
                                        </td>
                                        <td style="text-align: right; font-family: monospace; font-size: 1.1rem; color: var(--accent-primary); font-weight: 600;">
                                            <?= (int)$prodi['jumlah'] ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </main>

            <!-- DOSEN PER STATUS -->
            <section class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <h2 class="card-title">Dosen berdasarkan Status</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Status Keaktifan</th>
                                <th style="text-align: right;">Jumlah Dosen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($dosenPerStatus)): ?>
                                <tr>
                                    <td colspan="2" style="text-align: center; color: var(--text-muted);">Tidak ada data dosen.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dosenPerStatus as $stat): ?>
                                    <tr>
                                        <td>
                                            <?php if ($stat['status'] === 'aktif'): ?>
                                                <span class="badge badge-active">Aktif</span>
                                            <?php else: ?>
                                                <span class="badge badge-inactive">Nonaktif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: right; font-family: monospace; font-size: 1.1rem; color: var(--accent-info); font-weight: 600;">
                                            <?= (int)$stat['jumlah'] ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        
        <footer style="text-align: center; margin-top: 40px; color: var(--text-muted); font-size: 0.85rem;">
            <p>FASTIKOM UNSIQ &copy; 2026 | Ujian Tengah Semester Pemrograman Web</p>
        </footer>
    </div>
</body>
</html>
