<?php
// File: public/index.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/DosenRepository.php';

Auth::requireLogin();

$pdo = Database::getConnection();
$repo = new DosenRepository($pdo);

// State filter & pencarian dari kueri URL
$search = trim($_GET['search'] ?? '');
$program_studi = trim($_GET['program_studi'] ?? '');
$status = trim($_GET['status'] ?? '');

// State sorting
$sortBy = trim($_GET['sort_by'] ?? 'dosen.id');
$sortDir = strtoupper($_GET['sort_dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

// State paginasi
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 5;
$offset = ($page - 1) * $limit;

$filters = [
    'search' => $search,
    'program_studi' => $program_studi,
    'status' => $status
];

// Ambil data dosen terfilter & paginasi
$dosenList = $repo->all($filters, $sortBy, $sortDir, $limit, $offset);
$totalDosen = $repo->count($filters);
$totalPages = (int)ceil($totalDosen / $limit);

// Fungsi pembantu untuk membuat URL yang mempertahankan state parameter filter saat ini
$buildUrl = function(array $params) {
    $currentParams = $_GET;
    return 'index.php?' . http_build_query(array_merge($currentParams, $params));
};

// Flash messages dari session
Auth::initSession();
$successMsg = $_SESSION['success_msg'] ?? '';
$errorMsg = $_SESSION['error_msg'] ?? '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Dosen - SIAKAD Mini</title>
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
                    <li class="active"><a href="index.php">Daftar Dosen</a></li>
                    <li><a href="dashboard.php">Statistik</a></li>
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
                <a href="logout.php" class="btn btn-secondary btn-sm" id="btn-logout">Keluar</a>
            </div>
        </header>

        <!-- PESAN FEEDBACK FLASH -->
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

        <!-- KONTEN UTAMA -->
        <main class="card">
            <div class="card-header">
                <h1 class="card-title">Daftar Dosen Aktif</h1>
                <div style="display: flex; gap: 10px;">
                    <!-- Tautan Ekspor CSV dengan filter aktif -->
                    <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-secondary" id="btn-export">
                        Ekspor CSV
                    </a>
                    <?php if (Auth::isAdmin()): ?>
                        <a href="create.php" class="btn btn-primary" id="btn-add-dosen">
                            + Tambah Dosen
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- FILTER & PENCARIAN -->
            <section class="filter-bar">
                <form action="index.php" method="GET" class="filter-grid">
                    <!-- Pertahankan parameter sort agar tidak hilang saat memfilter -->
                    <input type="hidden" name="sort_by" value="<?= htmlspecialchars($sortBy) ?>">
                    <input type="hidden" name="sort_dir" value="<?= htmlspecialchars($sortDir) ?>">

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="search">Cari Nama / NIDN</label>
                        <input type="text" id="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Kata kunci...">
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="program_studi">Program Studi</label>
                        <select id="program_studi" name="program_studi">
                            <option value="">Semua Prodi</option>
                            <option value="Teknik Informatika" <?= $program_studi === 'Teknik Informatika' ? 'selected' : '' ?>>Teknik Informatika</option>
                            <option value="Sistem Informasi" <?= $program_studi === 'Sistem Informasi' ? 'selected' : '' ?>>Sistem Informasi</option>
                            <option value="Teknik Elektro" <?= $program_studi === 'Teknik Elektro' ? 'selected' : '' ?>>Teknik Elektro</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="">Semua Status</option>
                            <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>

                    <div class="filter-action-group">
                        <button type="submit" class="btn btn-primary" style="height: 45px;">Filter</button>
                        <a href="index.php" class="btn btn-secondary" style="height: 45px; display: flex; align-items: center;">Reset</a>
                    </div>
                </form>
            </section>

            <!-- TABEL DATA DOSEN -->
            <div class="table-responsive">
                <table class="data-table" id="table-dosen">
                    <thead>
                        <tr>
                            <th>Foto</th>
                            <th>
                                <a href="<?= $buildUrl(['sort_by' => 'nidn', 'sort_dir' => ($sortBy === 'nidn' && $sortDir === 'ASC') ? 'DESC' : 'ASC']) ?>">
                                    NIDN <?= $sortBy === 'nidn' ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= $buildUrl(['sort_by' => 'nama', 'sort_dir' => ($sortBy === 'nama' && $sortDir === 'ASC') ? 'DESC' : 'ASC']) ?>">
                                    Nama Lengkap <?= $sortBy === 'nama' ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= $buildUrl(['sort_by' => 'email', 'sort_dir' => ($sortBy === 'email' && $sortDir === 'ASC') ? 'DESC' : 'ASC']) ?>">
                                    Email <?= $sortBy === 'email' ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= $buildUrl(['sort_by' => 'program_studi', 'sort_dir' => ($sortBy === 'program_studi' && $sortDir === 'ASC') ? 'DESC' : 'ASC']) ?>">
                                    Program Studi <?= $sortBy === 'program_studi' ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= $buildUrl(['sort_by' => 'courses_count', 'sort_dir' => ($sortBy === 'courses_count' && $sortDir === 'ASC') ? 'DESC' : 'ASC']) ?>">
                                    Mata Kuliah <?= $sortBy === 'courses_count' ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= $buildUrl(['sort_by' => 'status', 'sort_dir' => ($sortBy === 'status' && $sortDir === 'ASC') ? 'DESC' : 'ASC']) ?>">
                                    Status <?= $sortBy === 'status' ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dosenList)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                    Tidak ada data dosen yang sesuai dengan kriteria filter.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($dosenList as $dosen): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($dosen['foto']) && file_exists(__DIR__ . '/../uploads/' . $dosen['foto'])): ?>
                                            <img src="../uploads/<?= htmlspecialchars($dosen['foto']) ?>" alt="Foto <?= htmlspecialchars($dosen['nama']) ?>" class="avatar-thumb">
                                        <?php else: ?>
                                            <div class="avatar-placeholder">
                                                <?= strtoupper(mb_substr($dosen['nama'], 0, 1)) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-family: monospace; font-size: 0.95rem; color: var(--text-main); font-weight: 500;">
                                        <?= htmlspecialchars($dosen['nidn']) ?>
                                    </td>
                                    <td style="color: var(--text-main); font-weight: 600;">
                                        <?= htmlspecialchars($dosen['nama']) ?>
                                    </td>
                                    <td><?= htmlspecialchars($dosen['email']) ?></td>
                                    <td>
                                        <span class="badge badge-prodi"><?= htmlspecialchars($dosen['program_studi']) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge badge-count"><?= (int)$dosen['courses_count'] ?> MK</span>
                                    </td>
                                    <td>
                                        <?php if ($dosen['status'] === 'aktif'): ?>
                                            <span class="badge badge-active">Aktif</span>
                                        <?php else: ?>
                                            <span class="badge badge-inactive">Nonaktif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div class="actions-cell" style="justify-content: flex-end;">
                                            <a href="edit.php?id=<?= (int)$dosen['id'] ?>" class="btn btn-secondary btn-sm" style="padding: 6px 12px; font-size: 0.85rem;">
                                                Ubah
                                            </a>
                                            <?php if (Auth::isAdmin()): ?>
                                                <a href="delete.php?id=<?= (int)$dosen['id'] ?>" class="btn btn-danger btn-sm" style="padding: 6px 12px; font-size: 0.85rem;" onclick="return confirm('Apakah Anda yakin ingin menghapus data dosen ini (Soft Delete)?')">
                                                    Hapus
                                                </a>
                                            <?php endif; ?>
                                        </div>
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
                        Menampilkan data ke-<?= $offset + 1 ?> sampai ke-<?= min($offset + $limit, $totalDosen) ?> dari total <strong><?= $totalDosen ?></strong> dosen
                    </div>
                    <div class="pagination-links">
                        <!-- Tombol Sebelumnya -->
                        <a href="<?= $buildUrl(['page' => $page - 1]) ?>" class="pagination-btn <?= $page === 1 ? 'disabled' : '' ?>">
                            &laquo;
                        </a>
                        
                        <!-- Angka Halaman -->
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="<?= $buildUrl(['page' => $i]) ?>" class="pagination-btn <?= $page === $i ? 'active' : '' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <!-- Tombol Selanjutnya -->
                        <a href="<?= $buildUrl(['page' => $page + 1]) ?>" class="pagination-btn <?= $page === $totalPages ? 'disabled' : '' ?>">
                            &raquo;
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div class="pagination-wrapper" style="border: none; padding-top: 10px;">
                    <div class="pagination-info">
                        Total <strong><?= $totalDosen ?></strong> dosen terdaftar
                    </div>
                </div>
            <?php endif; ?>
        </main>
        
        <footer style="text-align: center; margin-top: 40px; color: var(--text-muted); font-size: 0.85rem;">
            <p>FASTIKOM UNSIQ &copy; 2026 | Ujian Tengah Semester Pemrograman Web</p>
        </footer>
    </div>
</body>
</html>
