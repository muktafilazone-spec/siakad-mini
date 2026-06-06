<?php
// File: public/login.php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';

Auth::initSession();

// Jika sudah login, langsung dialihkan ke dashboard utama
if (Auth::check()) {
    header("Location: index.php");
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Validasi token CSRF
    if (!Auth::verifyCsrfToken($csrfToken)) {
        $error = 'Token keamanan (CSRF) tidak valid. Silakan coba lagi.';
    } else {
        $pdo = Database::getConnection();
        
        // Periksa batasan percobaan login (Rate Limiting)
        if (!Auth::checkRateLimit()) {
            $error = 'Terlalu banyak percobaan masuk yang gagal. Silakan coba lagi dalam ' . Auth::getLockoutRemaining() . ' detik.';
        } else {
            if (Auth::login($username, $password, $pdo)) {
                // Catat log aktivitas login berhasil ke database (Opsional/Level 3)
                try {
                    $userId = Auth::getUserId();
                    $stmtLog = $pdo->prepare("INSERT INTO activity_log (user_id, aksi, entitas, keterangan) VALUES (?, 'login', 'users', 'Berhasil login ke sistem')");
                    $stmtLog->execute([$userId]);
                } catch (Exception $e) {
                    // Abaikan jika tabel log belum siap
                }
                
                header("Location: index.php");
                exit;
            } else {
                $error = 'Username atau password salah.';
                if (!Auth::checkRateLimit()) {
                    $error = 'Batas percobaan habis. Akses masuk diblokir sementara selama 30 detik.';
                }
            }
        }
    }
}

// Generate token CSRF untuk form
$csrfToken = Auth::generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - SIAKAD Mini</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-header">
            <h2>SIAKAD MINI</h2>
            <p>Sistem Informasi Akademik Dosen & Mata Kuliah</p>
        </div>
        
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="off">
            <!-- CSRF Token -->
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($username) ?>" required autofocus placeholder="Masukkan username">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Masukkan password">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
        </form>
        
        <div class="login-footer">
            <p>FASTIKOM UNSIQ &copy; 2026</p>
            <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 5px;">Demo - Admin: admin/password | Operator: operator/password</p>
        </div>
    </div>
</body>
</html>
