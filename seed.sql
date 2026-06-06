-- Skema Database SIAKAD Mini
CREATE DATABASE IF NOT EXISTS siakad_mini;
USE siakad_mini;

-- 1. Tabel Pengguna (Autentikasi & Otorisasi)
DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS dosen_matakuliah;
DROP TABLE IF EXISTS mata_kuliah;
DROP TABLE IF EXISTS dosen;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,                 -- password default: password
    role          ENUM('admin','operator') NOT NULL DEFAULT 'operator',
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Dosen (dengan Soft Delete)
CREATE TABLE dosen (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nidn           CHAR(10)     NOT NULL UNIQUE,
    nama           VARCHAR(100) NOT NULL,
    email          VARCHAR(120) NOT NULL UNIQUE,
    program_studi  ENUM('Teknik Informatika','Sistem Informasi','Teknik Elektro') NOT NULL,
    foto           VARCHAR(255) NULL,
    status         ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
    created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at     TIMESTAMP    NULL,
    INDEX idx_status (status),
    INDEX idx_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Mata Kuliah
CREATE TABLE mata_kuliah (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode  VARCHAR(12)  NOT NULL UNIQUE,
    nama  VARCHAR(100) NOT NULL,
    sks   TINYINT UNSIGNED NOT NULL CHECK (sks BETWEEN 1 AND 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Pivot Many-to-Many
CREATE TABLE dosen_matakuliah (
    dosen_id       INT UNSIGNED NOT NULL,
    matakuliah_id  INT UNSIGNED NOT NULL,
    semester       ENUM('Ganjil','Genap') NOT NULL,
    PRIMARY KEY (dosen_id, matakuliah_id, semester),
    FOREIGN KEY (dosen_id)      REFERENCES dosen(id)        ON DELETE CASCADE,
    FOREIGN KEY (matakuliah_id) REFERENCES mata_kuliah(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Audit Log
CREATE TABLE activity_log (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    aksi        VARCHAR(20)  NOT NULL,   -- 'create' | 'update' | 'delete' | 'restore' | 'login'
    entitas     VARCHAR(50)  NOT NULL,   -- 'dosen' | 'mata_kuliah' | ...
    entitas_id  INT UNSIGNED NULL,
    keterangan  VARCHAR(255) NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==================== DATA BENIH (SEEDING) ====================

-- Akun demo (Kata sandi untuk kedua akun adalah: password)
-- Hash didapat menggunakan password_hash('password', PASSWORD_BCRYPT)
INSERT INTO users (username, password_hash, role) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('operator', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'operator');

-- Data Mata Kuliah
INSERT INTO mata_kuliah (kode, nama, sks) VALUES
('MK-TI-01', 'Pemrograman Web', 3),
('MK-TI-02', 'Basis Data', 4),
('MK-TI-03', 'Struktur Data', 3),
('MK-TI-04', 'Jaringan Komputer', 3),
('MK-TI-05', 'Rekayasa Perangkat Lunak', 3),
('MK-TI-06', 'Kecerdasan Buatan', 4),
('MK-SI-01', 'Analisis & Desain Sistem', 3),
('MK-TE-01', 'Elektronika Dasar', 2);

-- Data Dosen
INSERT INTO dosen (nidn, nama, email, program_studi, foto, status) VALUES
('0601018501', 'M. Alif Muwafiq Baihaqy, M.Kom', 'alif@unsiq.ac.id', 'Teknik Informatika', NULL, 'aktif'),
('0602028802', 'Dr. Bambang Susilo', 'bambang@unsiq.ac.id', 'Teknik Informatika', NULL, 'aktif'),
('0603039003', 'Cahya Indah, M.T.', 'cahya@unsiq.ac.id', 'Sistem Informasi', NULL, 'aktif'),
('0604049204', 'Dian Permana, M.Cs.', 'dian@unsiq.ac.id', 'Teknik Elektro', NULL, 'aktif'),
('0605058705', 'Eko Prasetyo, M.Kom.', 'eko@unsiq.ac.id', 'Teknik Informatika', NULL, 'nonaktif'),
('0606069106', 'Fitriani, M.Sc.', 'fitri@unsiq.ac.id', 'Sistem Informasi', NULL, 'aktif'),
('0607079207', 'Gita Permata, M.Kom.', 'gita@unsiq.ac.id', 'Teknik Elektro', NULL, 'aktif');

-- Hubungan Dosen & Mata Kuliah (Pivot Many-to-Many)
INSERT INTO dosen_matakuliah (dosen_id, matakuliah_id, semester) VALUES
(1, 1, 'Genap'), -- Alif mengampu Pemrograman Web
(1, 2, 'Genap'), -- Alif mengampu Basis Data
(2, 3, 'Ganjil'), -- Bambang mengampu Struktur Data
(2, 5, 'Genap'), -- Bambang mengampu RPL
(3, 7, 'Ganjil'), -- Cahya mengampu Analisis & Desain Sistem
(4, 8, 'Genap'), -- Dian mengampu Elektronika Dasar
(6, 7, 'Genap'); -- Fitriani mengampu Analisis & Desain Sistem
