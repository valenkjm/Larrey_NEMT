<?php
declare(strict_types=1);

/**
 * Excepción de negocio controlada para comunicar estados HTTP claros (ej: sin conductores).
 */
class DomainExceptionWithCode extends RuntimeException
{
    private string $errorCode;
    private int $httpStatus;

    public function __construct(string $message, string $errorCode = 'DOMAIN_ERROR', int $httpStatus = 422)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}

/**
 * Clase Router
 * Despacha solicitudes REST (?route=...) hacia la clase Controller y método correspondiente.
 */
class Router
{
    /** @var array<int, array{method: string, path: string, controller: string, action: string}> */
    private array $routes = [];

    public function add(string $method, string $path, string $controller, string $action): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => '/' . trim($path, '/'),
            'controller' => $controller,
            'action' => $action,
        ];
    }

    public function dispatch(string $method, string $route): void
    {
        $method = strtoupper($method);
        $normalizedRoute = '/' . trim($route, '/');

        foreach ($this->routes as $entry) {
            if ($entry['method'] === $method && $entry['path'] === $normalizedRoute) {
                $controllerClass = $entry['controller'];
                $action = $entry['action'];
                $controller = new $controllerClass();
                try {
                    $controller->{$action}();
                } catch (InvalidArgumentException $e) {
                    $controller->jsonError($e->getMessage(), 400, 'VALIDATION_ERROR');
                } catch (DomainExceptionWithCode $e) {
                    $controller->jsonError($e->getMessage(), $e->getHttpStatus(), $e->getErrorCode());
                } catch (Throwable $e) {
                    $controller->jsonError(
                        'Error interno del servidor: ' . $e->getMessage(),
                        500,
                        'INTERNAL_ERROR'
                    );
                }
                return;
            }
        }

        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'code' => 'ROUTE_NOT_FOUND',
            'message' => "Ruta no encontrada: {$method} {$normalizedRoute}",
        ], JSON_UNESCAPED_UNICODE);
    }
}
