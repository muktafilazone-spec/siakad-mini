<?php
// File: src/Auth.php
declare(strict_types=1);

class Auth {
    /**
     * Menginisialisasi session dengan pengaturan cookie yang aman
     */
    public static function initSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start([
                'cookie_lifetime' => 0,
                'cookie_path' => '/',
                'cookie_secure' => false, // Set ke true jika menggunakan HTTPS
                'cookie_httponly' => true, // Melindungi dari XSS pencurian cookie
                'cookie_samesite' => 'Lax'
            ]);
        }
    }

    /**
     * Memeriksa pembatasan rate limit login
     * Mengembalikan true jika diperbolehkan login, false jika sedang diblokir
     */
    public static function checkRateLimit(): bool {
        self::initSession();
        if (isset($_SESSION['lockout_until']) && time() < $_SESSION['lockout_until']) {
            return false;
        }
        return true;
    }

    /**
     * Mencatat percobaan login yang gagal
     */
    public static function registerFailedAttempt(): void {
        self::initSession();
        $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
        if ($_SESSION['login_attempts'] >= 3) {
            $_SESSION['lockout_until'] = time() + 30; // Blokir 30 detik setelah 3 kali gagal
        }
    }

    /**
     * Menghapus catatan kegagalan login saat berhasil masuk
     */
    public static function clearFailedAttempts(): void {
        self::initSession();
        unset($_SESSION['login_attempts']);
        unset($_SESSION['lockout_until']);
    }

    /**
     * Mengembalikan sisa waktu blokir dalam detik
     */
    public static function getLockoutRemaining(): int {
        self::initSession();
        if (isset($_SESSION['lockout_until'])) {
            $remaining = $_SESSION['lockout_until'] - time();
            return max(0, $remaining);
        }
        return 0;
    }

    /**
     * Autentikasi Pengguna
     */
    public static function login(string $username, string $password, PDO $pdo): bool {
        self::initSession();

        if (!self::checkRateLimit()) {
            return false;
        }

        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username LIMIT 1");
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        if ($user) {
            $authenticated = false;
            if (password_verify($password, $user['password_hash'])) {
                $authenticated = true;
            } elseif ($password === $user['password_hash']) {
                $authenticated = true;
                // Automatically hash the plaintext password and update it in the database
                try {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
                    $updateStmt->execute([':hash' => $newHash, ':id' => $user['id']]);
                } catch (Exception $e) {
                    // Fail silently, login still succeeds
                }
            }

            if ($authenticated) {
                // Proteksi Session Fixation
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                
                self::clearFailedAttempts();
                return true;
            }
        }

        self::registerFailedAttempt();
        return false;
    }

    /**
     * Logout & Menghancurkan Sesi Secara Aman
     */
    public static function logout(): void {
        self::initSession();
        
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();
    }

    /**
     * Memeriksa apakah pengguna sudah login
     */
    public static function check(): bool {
        self::initSession();
        return isset($_SESSION['user_id']);
    }

    /**
     * Guard: Mengalihkan pengguna ke halaman login jika belum autentikasi
     */
    public static function requireLogin(): void {
        if (!self::check()) {
            header("Location: login.php");
            exit;
        }
    }

    /**
     * Mendapatkan Role Pengguna aktif
     */
    public static function getRole(): ?string {
        self::initSession();
        return $_SESSION['role'] ?? null;
    }

    /**
     * Mendapatkan Username Pengguna aktif
     */
    public static function getUsername(): ?string {
        self::initSession();
        return $_SESSION['username'] ?? null;
    }

    /**
     * Mendapatkan User ID Pengguna aktif
     */
    public static function getUserId(): ?int {
        self::initSession();
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }

    /**
     * Memeriksa apakah pengguna aktif adalah admin
     */
    public static function isAdmin(): bool {
        return self::getRole() === 'admin';
    }

    /**
     * Guard Role: Membatasi akses ke halaman tertentu berdasarkan peran
     */
    public static function requireRole(string $role): void {
        self::requireLogin();
        if (self::getRole() !== $role) {
            http_response_code(403);
            
            // Render halaman error 403 yang estetik
            echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>403 Forbidden</title>";
            echo "<link rel='stylesheet' href='style.css'>";
            echo "</head><body><div class='error-container'>";
            echo "<h1>403 Forbidden</h1>";
            echo "<p>Maaf, peran Anda (" . htmlspecialchars(self::getRole() ?? '') . ") tidak memiliki akses ke fitur ini.</p>";
            echo "<a href='index.php' class='btn'>Kembali Ke Dashboard</a>";
            echo "</div></body></html>";
            exit;
        }
    }

    /**
     * Membuat CSRF token baru jika belum ada
     */
    public static function generateCsrfToken(): string {
        self::initSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Memverifikasi validitas token CSRF
     */
    public static function verifyCsrfToken(?string $token): bool {
        self::initSession();
        if ($token === null || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
