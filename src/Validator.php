<?php
// File: src/Validator.php
declare(strict_types=1);

class Validator {
    private array $errors = [];

    /**
     * Mendapatkan semua pesan error
     */
    public function getErrors(): array {
        return $this->errors;
    }

    /**
     * Menambahkan pesan error baru
     */
    public function addError(string $field, string $message): void {
        $this->errors[$field] = $message;
    }

    /**
     * Memeriksa apakah terdapat error
     */
    public function hasErrors(): bool {
        return !empty($this->errors);
    }

    /**
     * Validasi NIDN (10 digit angka dan unik)
     */
    public function validateNIDN(string $nidn, ?PDO $pdo = null, ?int $excludeId = null): void {
        $nidn = trim($nidn);
        if ($nidn === '') {
            $this->addError('nidn', 'NIDN wajib diisi.');
            return;
        }

        if (!preg_match('/^[0-9]{10}$/', $nidn)) {
            $this->addError('nidn', 'NIDN harus berupa 10 digit angka.');
            return;
        }

        // Pengecekan keunikan NIDN
        if ($pdo !== null) {
            $sql = "SELECT id FROM dosen WHERE nidn = :nidn AND deleted_at IS NULL";
            if ($excludeId !== null) {
                $sql .= " AND id != :exclude_id";
            }
            $stmt = $pdo->prepare($sql);
            $params = [':nidn' => $nidn];
            if ($excludeId !== null) {
                $params[':exclude_id'] = $excludeId;
            }
            
            $stmt->execute($params);
            if ($stmt->fetch()) {
                $this->addError('nidn', 'NIDN sudah terdaftar di sistem.');
            }
        }
    }

    /**
     * Validasi Nama (3-100 karakter)
     */
    public function validateNama(string $nama): void {
        $nama = trim($nama);
        if ($nama === '') {
            $this->addError('nama', 'Nama dosen wajib diisi.');
            return;
        }

        $length = mb_strlen($nama);
        if ($length < 3 || $length > 100) {
            $this->addError('nama', 'Nama dosen harus terdiri dari 3 hingga 100 karakter.');
        }
    }

    /**
     * Validasi Email (format valid dan unik)
     */
    public function validateEmail(string $email, ?PDO $pdo = null, ?int $excludeId = null): void {
        $email = trim($email);
        if ($email === '') {
            $this->addError('email', 'Email wajib diisi.');
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->addError('email', 'Format email tidak valid.');
            return;
        }

        // Pengecekan keunikan Email
        if ($pdo !== null) {
            $sql = "SELECT id FROM dosen WHERE email = :email AND deleted_at IS NULL";
            if ($excludeId !== null) {
                $sql .= " AND id != :exclude_id";
            }
            $stmt = $pdo->prepare($sql);
            $params = [':email' => $email];
            if ($excludeId !== null) {
                $params[':exclude_id'] = $excludeId;
            }
            
            $stmt->execute($params);
            if ($stmt->fetch()) {
                $this->addError('email', 'Email sudah terdaftar di sistem.');
            }
        }
    }

    /**
     * Validasi Program Studi
     */
    public function validateProgramStudi(string $prodi): void {
        $prodi = trim($prodi);
        $allowed = ['Teknik Informatika', 'Sistem Informasi', 'Teknik Elektro'];
        if ($prodi === '') {
            $this->addError('program_studi', 'Program studi wajib dipilih.');
            return;
        }

        if (!in_array($prodi, $allowed, true)) {
            $this->addError('program_studi', 'Pilihan program studi tidak valid.');
        }
    }

    /**
     * Validasi Status Aktif
     */
    public function validateStatus(string $status): void {
        $status = trim($status);
        $allowed = ['aktif', 'nonaktif'];
        if ($status === '') {
            $this->addError('status', 'Status wajib dipilih.');
            return;
        }

        if (!in_array($status, $allowed, true)) {
            $this->addError('status', 'Status tidak valid.');
        }
    }

    /**
     * Validasi Foto (Format MIME & Batas Ukuran 2MB)
     */
    public function validateFoto(array $file, bool $required = false): void {
        // Jika tidak ada berkas yang diunggah
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) {
                $this->addError('foto', 'Foto wajib diunggah.');
            }
            return;
        }

        // Jika terjadi kesalahan unggah
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $this->addError('foto', 'Terjadi kesalahan sistem saat mengunggah foto.');
            return;
        }

        // Batasi ukuran berkas maksimal 2MB
        if ($file['size'] > 2 * 1024 * 1024) {
            $this->addError('foto', 'Ukuran foto maksimal 2MB.');
            return;
        }

        // Periksa tipe MIME asli dengan finfo (bukan hanya ekstensi)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

        if (!in_array($mime, $allowedMimes, true)) {
            $this->addError('foto', 'Hanya diperbolehkan format berkas gambar (JPG, PNG, WebP).');
        }
    }
}
