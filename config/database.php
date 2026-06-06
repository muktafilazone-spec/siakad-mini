<?php
// File: config/database.php
declare(strict_types=1);

class Database {
    private static ?PDO $instance = null;

    // Mencegah instansiasi langsung dari luar kelas
    private function __construct() {}
    
    // Mencegah kloning objek
    private function __clone() {}

    /**
     * Mengembalikan instansi tunggal dari koneksi PDO database
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $host = 'localhost';
            $db   = 'siakad_mini';
            $user = 'root';
            $pass = '';
            $charset = 'utf8mb4';

            $dsn = "mysql:host=$host;dbname=$db;charset=$charset";
            
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // Mengharuskan prepared statement asli (mencegah SQL Injection)
            ];

            try {
                self::$instance = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                // Log kesalahan secara aman di server, jangan tampilkan informasi sensitif kepada pengguna
                error_log("Database Connection Error: " . $e->getMessage());
                die("Koneksi database gagal. Silakan coba beberapa saat lagi.");
            }
        }

        return self::$instance;
    }
}
