<?php
// File: public/trash.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/DosenRepository.php';

Auth::requireRole('admin'); // Hanya admin yang diperbolehkan mengakses halaman Sampah (RBAC)

$pdo = Database::getConnection();
$repo = new DosenRepository($pdo);

Auth::initSession();

// Tangani aksi pemulihan data (Restore)
$action = $_GET['action'] ?? '';
$actionId = (int)($_GET['id'] ?? 0);

if ($action === 'restore' && $actionId > 0) {
    try {
        $userId = Auth::getUserId();
        if ($repo->restore($actionId, $userId)) {
            $_SESSION['success_msg'] = 'Data dosen berhasil dipulihkan ke daftar aktif.';
        } else {
            $_SESSION['error_msg'] = 'Gagal memulihkan dosen atau data tidak ditemukan.';
        }
    } catch (Exception $e) {
        $_SESSION['error_msg'] = 'Terjadi kesalahan sistem: ' . $e->getMessage();
    }
    header("Location: trash.php");
    exit;
}

// Pencarian dan Paginasi di Tempat Sampah
$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 5;
$offset = ($page - 1) * $limit;

$filters = [
    'trash' => true,
    'search' => $search
];

$dosenList = $repo->all($filters, 'dosen.id', 'DESC', $limit, $offset);
$totalDosen = $repo->count($filters);
$totalPages = (int)ceil($totalDosen / $limit);

$buildUrl = function(array $params) {
    $currentParams = $_GET;
    return 'trash.php?' . http_build_query(array_merge($currentParams, $params));
};

$successMsg = $_SESSION['success_msg'] ?? '';
$errorMsg = $_SESSION['error_msg'] ?? '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tempat Sampah - SIAKAD Mini</title>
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
                    <li><a href="dashboard.php">Statistik</a></li>
                    <li class="active"><a href="trash.php" style="color: var(--accent-danger);">Tempat Sampah</a></li>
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

        <!-- FLASH MESSAGE -->
        <?php if ($successMsg !== ''): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($successMsg) ?>
            </div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <!-- KONTEN -->
        <main class="card">
            <div class="card-header">
                <h1 class="card-title" style="color: var(--accent-danger);">Tempat Sampah (Dosen Terhapus)</h1>
                <a href="index.php" class="btn btn-secondary">Kembali ke Daftar Aktif</a>
            </div>

            <!-- SEARCH BAR -->
            <section class="filter-bar">
                <form action="trash.php" method="GET" style="display: flex; gap: 15px; align-items: flex-end;">
                    <div class="form-group" style="margin-bottom: 0; flex-grow: 1;">
                        <label for="search">Cari Nama / NIDN Terhapus</label>
                        <input type="text" id="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Kata kunci...">
                    </div>
                    <button type="submit" class="btn btn-primary" style="height: 45px;">Cari</button>
                    <a href="trash.php" class="btn btn-secondary" style="height: 45px; display: flex; align-items: center;">Reset</a>
                </form>
            </section>

            <!-- TABEL DATA -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Foto</th>
                            <th>NIDN</th>
                            <th>Nama Lengkap</th>
                            <th>Email</th>
                            <th>Program Studi</th>
                            <th>Tanggal Dihapus</th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dosenList)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                    Tempat sampah kosong.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($dosenList as $dosen): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($dosen['foto']) && file_exists(__DIR__ . '/../uploads/' . $dosen['foto'])): ?>
                                            <img src="../uploads/<?= htmlspecialchars($dosen['foto']) ?>" alt="Foto" class="avatar-thumb">
                                        <?php else: ?>
                                            <div class="avatar-placeholder" style="color: var(--accent-danger); border-color: rgba(244,63,94,0.2);">
                                                <?= strtoupper(mb_substr($dosen['nama'], 0, 1)) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-family: monospace;"><?= htmlspecialchars($dosen['nidn']) ?></td>
                                    <td style="color: var(--text-main); font-weight: 500;"><?= htmlspecialchars($dosen['nama']) ?></td>
                                    <td><?= htmlspecialchars($dosen['email']) ?></td>
                                    <td>
                                        <span class="badge badge-prodi"><?= htmlspecialchars($dosen['program_studi']) ?></span>
                                    </td>
                                    <td style="font-size: 0.9rem;">
                                        <?= htmlspecialchars(date('d M Y H:i', strtotime($dosen['deleted_at']))) ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <a href="trash.php?action=restore&id=<?= (int)$dosen['id'] ?>" class="btn btn-success btn-sm" onclick="return confirm('Apakah Anda yakin ingin memulihkan data dosen ini?')">
                                            Pulihkan
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- PAGINASI -->
            <?php if ($totalPages > 1): ?>
                <div class="pagination-wrapper">
                    <div class="pagination-info">
                        Menampilkan data ke-<?= $offset + 1 ?> sampai ke-<?= min($offset + $limit, $totalDosen) ?> dari total <strong><?= $totalDosen ?></strong> dosen terhapus
                    </div>
                    <div class="pagination-links">
                        <a href="<?= $buildUrl(['page' => $page - 1]) ?>" class="pagination-btn <?= $page === 1 ? 'disabled' : '' ?>">
                            &laquo;
                        </a>
                        
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="<?= $buildUrl(['page' => $i]) ?>" class="pagination-btn <?= $page === $i ? 'active' : '' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <a href="<?= $buildUrl(['page' => $page + 1]) ?>" class="pagination-btn <?= $page === $totalPages ? 'disabled' : '' ?>">
                            &raquo;
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div class="pagination-wrapper" style="border: none; padding-top: 10px;">
                    <div class="pagination-info">
                        Total <strong><?= $totalDosen ?></strong> dosen terhapus
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
