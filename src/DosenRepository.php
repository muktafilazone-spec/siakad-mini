<?php
// File: src/DosenRepository.php
declare(strict_types=1);

class DosenRepository {
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    /**
     * Mencatat aktivitas log audit di tabel activity_log
     */
    public function logActivity(?int $userId, string $action, string $entity, ?int $entityId, ?string $info): void {
        $stmt = $this->db->prepare(
            "INSERT INTO activity_log (user_id, aksi, entitas, entitas_id, keterangan) 
             VALUES (:user_id, :aksi, :entitas, :entitas_id, :keterangan)"
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':aksi' => $action,
            ':entitas' => $entity,
            ':entitas_id' => $entityId,
            ':keterangan' => $info
        ]);
    }

    /**
     * Mengambil daftar dosen dengan filter pencarian, status, prodi, sorting, paginasi, dan jumlah mata kuliah
     */
    public function all(
        array $filters = [],
        string $sortBy = 'dosen.id',
        string $sortDir = 'DESC',
        int $limit = 5,
        int $offset = 0
    ): array {
        // Whitelist kolom pengurutan untuk menghindari SQL Injection
        $allowedSort = ['dosen.id', 'nidn', 'nama', 'email', 'program_studi', 'status', 'created_at', 'courses_count'];
        if (!in_array($sortBy, $allowedSort, true)) {
            $sortBy = 'dosen.id';
        }
        
        $sortDir = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

        $sql = "SELECT dosen.*, COUNT(dosen_matakuliah.matakuliah_id) as courses_count 
                FROM dosen 
                LEFT JOIN dosen_matakuliah ON dosen.id = dosen_matakuliah.dosen_id";

        $where = [];
        $params = [];

        // Logika status Soft Delete
        if (isset($filters['trash']) && $filters['trash'] === true) {
            $where[] = "dosen.deleted_at IS NOT NULL";
        } else {
            $where[] = "dosen.deleted_at IS NULL";
        }

        // Pencarian Nama / NIDN
        if (!empty($filters['search'])) {
            $where[] = "(dosen.nama LIKE :search OR dosen.nidn LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        // Filter Program Studi
        if (!empty($filters['program_studi'])) {
            $where[] = "dosen.program_studi = :program_studi";
            $params[':program_studi'] = $filters['program_studi'];
        }

        // Filter Status Aktif
        if (!empty($filters['status'])) {
            $where[] = "dosen.status = :status";
            $params[':status'] = $filters['status'];
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }

        $sql .= " GROUP BY dosen.id ORDER BY $sortBy $sortDir LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Menghitung jumlah total data berdasarkan filter
     */
    public function count(array $filters = []): int {
        $sql = "SELECT COUNT(*) FROM dosen";
        $where = [];
        $params = [];

        if (isset($filters['trash']) && $filters['trash'] === true) {
            $where[] = "deleted_at IS NOT NULL";
        } else {
            $where[] = "deleted_at IS NULL";
        }

        if (!empty($filters['search'])) {
            $where[] = "(nama LIKE :search OR nidn LIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['program_studi'])) {
            $where[] = "program_studi = :program_studi";
            $params[':program_studi'] = $filters['program_studi'];
        }

        if (!empty($filters['status'])) {
            $where[] = "status = :status";
            $params[':status'] = $filters['status'];
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Mencari dosen berdasarkan ID
     */
    public function find(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM dosen WHERE id = :id AND deleted_at IS NULL LIMIT 1");
        $stmt->execute([':id' => $id]);
        $dosen = $stmt->fetch();
        return $dosen ? $dosen : null;
    }

    /**
     * Mencari dosen di tempat sampah (soft deleted)
     */
    public function findInTrash(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM dosen WHERE id = :id AND deleted_at IS NOT NULL LIMIT 1");
        $stmt->execute([':id' => $id]);
        $dosen = $stmt->fetch();
        return $dosen ? $dosen : null;
    }

    /**
     * Tambah Dosen (dengan Transaksi & Log Audit)
     */
    public function create(array $data, ?int $userId = null): int {
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "INSERT INTO dosen (nidn, nama, email, program_studi, foto, status) 
                 VALUES (:nidn, :nama, :email, :program_studi, :foto, :status)"
            );
            $stmt->execute([
                ':nidn' => $data['nidn'],
                ':nama' => $data['nama'],
                ':email' => $data['email'],
                ':program_studi' => $data['program_studi'],
                ':foto' => $data['foto'] ?? null,
                ':status' => $data['status'] ?? 'aktif'
            ]);
            $id = (int)$this->db->lastInsertId();

            // Catat log audit transaksi sukses
            $this->logActivity($userId, 'create', 'dosen', $id, "Menambahkan dosen baru: " . $data['nama']);

            $this->db->commit();
            return $id;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Update Dosen (dengan Transaksi & Log Audit)
     */
    public function update(int $id, array $data, ?int $userId = null): bool {
        try {
            $this->db->beginTransaction();

            $sql = "UPDATE dosen SET 
                    nidn = :nidn, 
                    nama = :nama, 
                    email = :email, 
                    program_studi = :program_studi, 
                    status = :status";
            
            $params = [
                ':nidn' => $data['nidn'],
                ':nama' => $data['nama'],
                ':email' => $data['email'],
                ':program_studi' => $data['program_studi'],
                ':status' => $data['status'],
                ':id' => $id
            ];

            if (array_key_exists('foto', $data)) {
                $sql .= ", foto = :foto";
                $params[':foto'] = $data['foto'];
            }

            $sql .= " WHERE id = :id AND deleted_at IS NULL";

            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute($params);

            if ($result) {
                // Catat log audit transaksi sukses
                $this->logActivity($userId, 'update', 'dosen', $id, "Mengubah dosen: " . $data['nama']);
            }

            $this->db->commit();
            return $result;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Soft Delete Dosen (dengan Transaksi & Log Audit)
     */
    public function softDelete(int $id, ?int $userId = null): bool {
        try {
            $this->db->beginTransaction();
            
            $dosen = $this->find($id);
            if (!$dosen) {
                $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare("UPDATE dosen SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL");
            $result = $stmt->execute([':id' => $id]);

            if ($result) {
                // Catat log audit transaksi sukses
                $this->logActivity($userId, 'delete', 'dosen', $id, "Menghapus (soft delete) dosen: " . $dosen['nama']);
            }

            $this->db->commit();
            return $result;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Restore Dosen (dengan Transaksi & Log Audit)
     */
    public function restore(int $id, ?int $userId = null): bool {
        try {
            $this->db->beginTransaction();

            $dosen = $this->findInTrash($id);
            if (!$dosen) {
                $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare("UPDATE dosen SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL");
            $result = $stmt->execute([':id' => $id]);

            if ($result) {
                // Catat log audit transaksi sukses
                $this->logActivity($userId, 'restore', 'dosen', $id, "Memulihkan dosen: " . $dosen['nama']);
            }

            $this->db->commit();
            return $result;
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Mendapatkan semua mata kuliah
     */
    public function getAllMataKuliah(): array {
        $stmt = $this->db->query("SELECT * FROM mata_kuliah ORDER BY kode ASC");
        return $stmt->fetchAll();
    }

    /**
     * Mendapatkan daftar ID mata kuliah yang diampu dosen
     */
    public function getDosenMataKuliah(int $dosenId): array {
        $stmt = $this->db->prepare("SELECT matakuliah_id FROM dosen_matakuliah WHERE dosen_id = :dosen_id");
        $stmt->execute([':dosen_id' => $dosenId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Memperbarui mata kuliah yang diampu dosen dalam satu transaksi atomik
     */
    public function updateDosenMataKuliah(int $dosenId, array $mataKuliahIds, string $semester = 'Genap'): bool {
        try {
            $this->db->beginTransaction();

            // Hapus relasi lama
            $stmtDel = $this->db->prepare("DELETE FROM dosen_matakuliah WHERE dosen_id = :dosen_id");
            $stmtDel->execute([':dosen_id' => $dosenId]);

            // Tambah relasi baru
            if (!empty($mataKuliahIds)) {
                $stmtIns = $this->db->prepare(
                    "INSERT INTO dosen_matakuliah (dosen_id, matakuliah_id, semester) 
                     VALUES (:dosen_id, :matakuliah_id, :semester)"
                );
                foreach ($mataKuliahIds as $mkId) {
                    $stmtIns->execute([
                        ':dosen_id' => $dosenId,
                        ':matakuliah_id' => (int)$mkId,
                        ':semester' => $semester
                    ]);
                }
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Failed to update lecturer courses: " . $e->getMessage());
            return false;
        }
    }
}
