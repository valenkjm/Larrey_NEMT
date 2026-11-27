<?php
declare(strict_types=1);

/**
 * Clase base abstracta Controller
 * Estandariza lectura de peticiones JSON, validación y respuestas HTTP JSON.
 */
abstract class Controller
{
    protected array $config;

    public function __construct()
    {
        $this->config = require __DIR__ . '/../../config/app_config.php';
    }

    protected function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('El cuerpo de la petición debe ser JSON válido.');
        }
        return $decoded;
    }

    protected function getQueryParam(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    /**
     * Valida que los campos obligatorios estén presentes y no vacíos.
     */
    protected function requireFields(array $data, array $required): void
    {
        $missing = [];
        foreach ($required as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
                $missing[] = $field;
            }
        }
        if (!empty($missing)) {
            throw new InvalidArgumentException(
                'Faltan campos obligatorios: ' . implode(', ', $missing)
            );
        }
    }

    protected function sanitizeString(?string $value, int $maxLength = 255): string
    {
        $clean = trim(strip_tags((string) $value));
        return mb_substr($clean, 0, $maxLength, 'UTF-8');
    }

    public function jsonSuccess($data, string $message = 'OK', int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'message' => $message,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function jsonError(string $message, int $status = 400, string $code = 'BAD_REQUEST', array $extra = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'ok' => false,
            'code' => $code,
            'message' => $message,
        ], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
