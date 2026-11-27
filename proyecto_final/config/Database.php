<?php
declare(strict_types=1);

/**
 * Clase Database
 * Administra la conexión única PDO hacia MySQL / MariaDB (phpMyAdmin).
 */
class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    /**
     * Devuelve la instancia PDO reutilizable configurada en UTF-8 (utf8mb4).
     */
    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $config = require __DIR__ . '/app_config.php';
        $db = $config['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['name'],
            $db['charset']
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        self::$instance = new PDO($dsn, $db['user'], $db['pass'], $options);
        self::$instance->exec("SET NAMES 'utf8mb4'");
        self::$instance->exec("SET time_zone = '-03:00'");
        return self::$instance;
    }

    /**
     * Verifica el estado de la conexión y que las tablas principales existan.
     */
    public static function healthCheck(): array
    {
        try {
            $pdo = self::getConnection();
            $stmt = $pdo->query("SELECT COUNT(*) AS total_hospitales FROM hospitales");
            $row = $stmt->fetch();
            return [
                'connected' => true,
                'engine' => $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
                'hospitales_seed' => (int) ($row['total_hospitales'] ?? 0),
            ];
        } catch (Throwable $e) {
            return [
                'connected' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }
}
