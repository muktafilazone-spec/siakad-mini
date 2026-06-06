<?php
// File: public/edit.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/DosenRepository.php';
require_once __DIR__ . '/../src/Validator.php';

Auth::requireLogin(); // Admin & Operator berhak melakukan pengubahan data

$pdo = Database::getConnection();
$repo = new DosenRepository($pdo);
$validator = new Validator();

$id = (int)($_GET['id'] ?? 0);
$dosen = $repo->find($id);

if (!$dosen) {
    Auth::initSession();
    $_SESSION['error_msg'] = 'Data dosen tidak ditemukan atau telah dihapus.';
    header("Location: index.php");
    exit;
}

$errors = [];
$old = [
    'nidn' => $dosen['nidn'],
    'nama' => $dosen['nama'],
    'email' => $dosen['email'],
    'program_studi' => $dosen['program_studi'],
    'status' => $dosen['status'],
    'courses' => $repo->getDosenMataKuliah($id)
];

// Ambil opsi semua mata kuliah untuk multi-select
$coursesList = $repo->getAllMataKuliah();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verifikasi Token CSRF
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!Auth::verifyCsrfToken($csrfToken)) {
        die('Token keamanan (CSRF) tidak valid!');
    }

    $old['nidn'] = trim($_POST['nidn'] ?? '');
    $old['nama'] = trim($_POST['nama'] ?? '');
    $old['email'] = trim($_POST['email'] ?? '');
    $old['program_studi'] = trim($_POST['program_studi'] ?? '');
    $old['status'] = trim($_POST['status'] ?? 'aktif');
    $old['courses'] = $_POST['courses'] ?? []; // Array ID mata kuliah terpilih

    // Jalankan validasi input (kecualikan ID dosen ini untuk keunikan email & NIDN)
    $validator->validateNIDN($old['nidn'], $pdo, $id);
    $validator->validateNama($old['nama']);
    $validator->validateEmail($old['email'], $pdo, $id);
    $validator->validateProgramStudi($old['program_studi']);
    $validator->validateStatus($old['status']);

    // Validasi file foto baru (opsional)
    $fotoFile = $_FILES['foto'] ?? null;
    if ($fotoFile && $fotoFile['error'] !== UPLOAD_ERR_NO_FILE) {
        $validator->validateFoto($fotoFile, false);
    }

    if (!$validator->hasErrors()) {
        $fotoName = $dosen['foto']; // Default menggunakan foto lama

        // Proses unggah foto baru jika ada berkas foto yang valid
        if ($fotoFile && $fotoFile['error'] === UPLOAD_ERR_OK) {
            $uploadsDir = __DIR__ . '/../uploads';
            if (!is_dir($uploadsDir)) {
                mkdir($uploadsDir, 0755, true);
            }

            // Hapus berkas foto lama dari sistem untuk menghemat penyimpanan
            if (!empty($dosen['foto']) && file_exists($uploadsDir . '/' . $dosen['foto'])) {
                @unlink($uploadsDir . '/' . $dosen['foto']);
            }

            $ext = strtolower(pathinfo($fotoFile['name'], PATHINFO_EXTENSION));
            // Gunakan hash acak sha256 agar nama berkas aman
            $fotoName = hash('sha256', uniqid((string)mt_rand(), true)) . '.' . $ext;
            
            if (!move_uploaded_file($fotoFile['tmp_name'], $uploadsDir . '/' . $fotoName)) {
                $validator->addError('foto', 'Gagal memindahkan berkas foto ke direktori tujuan.');
            }
        }

        if (!$validator->hasErrors()) {
            try {
                $userId = Auth::getUserId();
                $dosenData = [
                    'nidn' => $old['nidn'],
                    'nama' => $old['nama'],
                    'email' => $old['email'],
                    'program_studi' => $old['program_studi'],
                    'foto' => $fotoName,
                    'status' => $old['status']
                ];

                // Perbarui data dosen dan catat audit log dalam satu transaksi
                $repo->update($id, $dosenData, $userId);

                // Hubungkan dosen dengan mata kuliah terpilih secara atomik
                $repo->updateDosenMataKuliah($id, $old['courses']);

                $_SESSION['success_msg'] = "Data dosen '{$old['nama']}' berhasil diperbarui.";
                header("Location: index.php");
                exit;
            } catch (Exception $e) {
                $errors['global'] = 'Terjadi kegagalan sistem saat memperbarui data: ' . $e->getMessage();
            }
        }
    }

    if ($validator->hasErrors()) {
        $errors = $validator->getErrors();
    }
}

// Generate token CSRF untuk formulir
$csrfToken = Auth::generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ubah Dosen - SIAKAD Mini</title>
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

        <!-- KONTEN FORM -->
        <main class="card">
            <div class="card-header">
                <h1 class="card-title">Ubah Data Dosen: <?= htmlspecialchars($dosen['nama']) ?></h1>
                <a href="index.php" class="btn btn-secondary">Kembali</a>
            </div>

            <?php if (isset($errors['global'])): ?>
                <div class="alert alert-danger">
                    <?= htmlspecialchars($errors['global']) ?>
                </div>
            <?php endif; ?>

            <form action="edit.php?id=<?= (int)$id ?>" method="POST" enctype="multipart/form-data" novalidate autocomplete="off">
                <!-- CSRF Token -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <!-- SISI KIRI -->
                    <div>
                        <div class="form-group">
                            <label for="nidn">NIDN (10 Digit Angka)</label>
                            <input type="text" id="nidn" name="nidn" value="<?= htmlspecialchars($old['nidn']) ?>" required maxlength="10" placeholder="Masukkan 10 digit NIDN">
                            <?php if (isset($errors['nidn'])): ?>
                                <span style="color: var(--accent-danger); font-size: 0.85rem; display: block; margin-top: 4px;">
                                    <?= htmlspecialchars($errors['nidn']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="nama">Nama Lengkap beserta Gelar</label>
                            <input type="text" id="nama" name="nama" value="<?= htmlspecialchars($old['nama']) ?>" required placeholder="Contoh: M. Alif Muwafiq Baihaqy, M.Kom">
                            <?php if (isset($errors['nama'])): ?>
                                <span style="color: var(--accent-danger); font-size: 0.85rem; display: block; margin-top: 4px;">
                                    <?= htmlspecialchars($errors['nama']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="email">Alamat Email Resmi</label>
                            <input type="email" id="email" name="email" value="<?= htmlspecialchars($old['email']) ?>" required placeholder="Contoh: nama@unsiq.ac.id">
                            <?php if (isset($errors['email'])): ?>
                                <span style="color: var(--accent-danger); font-size: 0.85rem; display: block; margin-top: 4px;">
                                    <?= htmlspecialchars($errors['email']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="program_studi">Program Studi</label>
                            <select id="program_studi" name="program_studi" required>
                                <option value="">-- Pilih Program Studi --</option>
                                <option value="Teknik Informatika" <?= $old['program_studi'] === 'Teknik Informatika' ? 'selected' : '' ?>>Teknik Informatika</option>
                                <option value="Sistem Informasi" <?= $old['program_studi'] === 'Sistem Informasi' ? 'selected' : '' ?>>Sistem Informasi</option>
                                <option value="Teknik Elektro" <?= $old['program_studi'] === 'Teknik Elektro' ? 'selected' : '' ?>>Teknik Elektro</option>
                            </select>
                            <?php if (isset($errors['program_studi'])): ?>
                                <span style="color: var(--accent-danger); font-size: 0.85rem; display: block; margin-top: 4px;">
                                    <?= htmlspecialchars($errors['program_studi']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="status">Status Dosen</label>
                            <select id="status" name="status" required>
                                <option value="aktif" <?= $old['status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                <option value="nonaktif" <?= $old['status'] === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                            </select>
                            <?php if (isset($errors['status'])): ?>
                                <span style="color: var(--accent-danger); font-size: 0.85rem; display: block; margin-top: 4px;">
                                    <?= htmlspecialchars($errors['status']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- SISI KANAN -->
                    <div>
                        <!-- File Upload Foto & Preview Foto Lama -->
                        <div class="form-group">
                            <label>Foto Profil (Maks 2MB, biarkan kosong jika tidak ingin diubah)</label>
                            <div style="display: flex; gap: 15px; align-items: center; margin-bottom: 12px;">
                                <?php if (!empty($dosen['foto']) && file_exists(__DIR__ . '/../uploads/' . $dosen['foto'])): ?>
                                    <img src="../uploads/<?= htmlspecialchars($dosen['foto']) ?>" alt="Foto Sekarang" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 2px solid var(--accent-primary);">
                                <?php else: ?>
                                    <div style="width: 80px; height: 80px; border-radius: 50%; background-color: rgba(255,255,255,0.05); display: flex; align-items: center; justify-content: center; color: var(--accent-primary); font-size: 1.8rem; font-weight: bold; border: 2px solid var(--border-color);">
                                        <?= strtoupper(mb_substr($dosen['nama'], 0, 1)) ?>
                                    </div>
                                <?php endif; ?>
                                <div style="font-size: 0.85rem; color: var(--text-muted);">
                                    Foto saat ini. Pilih berkas baru di bawah jika ingin mengganti.
                                </div>
                            </div>
                            <div class="file-upload-wrapper">
                                <span class="file-upload-icon">📷</span>
                                <p style="font-size: 0.9rem; font-weight: 500;">Pilih gambar foto baru</p>
                                <p style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">JPG / PNG / WebP</p>
                                <input type="file" name="foto" id="foto" accept="image/*">
                            </div>
                            <?php if (isset($errors['foto'])): ?>
                                <span style="color: var(--accent-danger); font-size: 0.85rem; display: block; margin-top: 4px;">
                                    <?= htmlspecialchars($errors['foto']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Mata Kuliah Multi-select (Many-to-Many) -->
                        <div class="form-group">
                            <label>Mata Kuliah yang Diampu (Pilihan Banyak)</label>
                            <div class="course-selector">
                                <?php foreach ($coursesList as $mk): ?>
                                    <label class="course-option">
                                        <input type="checkbox" name="courses[]" value="<?= (int)$mk['id'] ?>" <?= in_array((int)$mk['id'], $old['courses'], true) ? 'checked' : '' ?>>
                                        <div class="course-info">
                                            <span class="course-name"><?= htmlspecialchars($mk['nama']) ?></span>
                                            <span class="course-meta"><?= htmlspecialchars($mk['kode']) ?> | <?= (int)$mk['sks'] ?> SKS</span>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="border-top: 1px solid var(--border-color); padding-top: 20px; margin-top: 20px; display: flex; justify-content: flex-end; gap: 12px;">
                    <a href="index.php" class="btn btn-secondary">Batalkan</a>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </main>
    </div>

    <!-- Menampilkan nama file yang dipilih saat upload -->
    <script>
        document.getElementById('foto').addEventListener('change', function(e) {
            const fileName = e.target.files[0]?.name || 'Pilih gambar foto baru';
            e.target.parentElement.querySelector('p').textContent = fileName;
        });
    </script>
</body>
</html>
