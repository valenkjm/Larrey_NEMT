<?php
declare(strict_types=1);

/**
 * Clase base abstracta Model
 * Encapsula el acceso PDO y operaciones CRUD genéricas para evitar duplicación.
 */
abstract class Model
{
    protected PDO $db;
    protected string $table;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Genera un UUID v4 estándar compatible con CHAR(36).
     */
    public function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findAll(string $orderBy = ''): array
    {
        $orderClause = $orderBy !== '' ? " ORDER BY {$orderBy}" : '';
        $stmt = $this->db->query("SELECT * FROM {$this->table}{$orderClause}");
        return $stmt->fetchAll();
    }

    protected function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
