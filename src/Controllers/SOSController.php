<?php
declare(strict_types=1);

/**
 * Controlador SOSController
 * Atiende el botón de emergencia / SOS durante el viaje, notifica al contacto familiar
 * y guarda coordenadas en tiempo real.
 */
class SOSController extends Controller
{
    public function listar(): void
    {
        $alertaModel = new AlertaSOS();
        $this->jsonSuccess($alertaModel->listarRecientes());
    }

    public function crearSimple(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['descripcion']);

        $usuarioModel = new Usuario();
        $rawUid = (string) ($body['usuario_id'] ?? $body['id_usuario'] ?? '');
        $usuario = $rawUid !== '' ? $usuarioModel->findById($rawUid) : null;
        if (!$usuario) {
            $todos = $usuarioModel->listarPersonasMayores();
            $usuario = $todos[0] ?? ($usuarioModel->listarTodos()[0] ?? null);
        }
        if (!$usuario) {
            throw new DomainExceptionWithCode('No hay usuarios registrados.', 'USER_NOT_FOUND', 404);
        }

        $viajeModel = new Viaje();
        $viajes = $viajeModel->listarHistorial($usuario['id']);
        if (empty($viajes)) {
            $viajes = $viajeModel->listarHistorial();
        }
        $viaje = $viajes[0] ?? null;
        if (!$viaje) {
            throw new DomainExceptionWithCode('No hay un viaje asociado para registrar la alerta SOS.', 'TRIP_NOT_FOUND', 404);
        }

        $tipo = $this->sanitizeString((string) ($body['tipo'] ?? 'medica'), 30);
        $desc = $this->sanitizeString((string) $body['descripcion'], 220);

        $alertaModel = new AlertaSOS();
        $alerta = $alertaModel->crear([
            'id_viaje' => $viaje['id'],
            'id_usuario' => $usuario['id'],
            'contacto_notificado' => $usuario['contacto_emergencia_nombre'],
            'telefono_notificado' => $usuario['contacto_emergencia_telefono'],
            'lat' => (float) ($viaje['origen_lat'] ?? $usuario['lat_habitual']),
            'lng' => (float) ($viaje['origen_lng'] ?? $usuario['lng_habitual']),
            'mensaje' => "[{$tipo}] {$desc}",
        ]);

        $this->jsonSuccess($alerta, 'Alerta SOS enviada y contacto notificado.', 201);
    }

    public function activar(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_viaje']);

        $viajeModel = new Viaje();
        $viaje = $viajeModel->obtenerDetalle((string) $body['id_viaje']);
        if (!$viaje) {
            throw new DomainExceptionWithCode('Viaje no encontrado.', 'TRIP_NOT_FOUND', 404);
        }

        // Calcula posición interpolada actual si no fue enviada explícitamente
        $progreso = ((int) $viaje['progreso_pct']) / 100;
        $latDefault = (float) $viaje['origen_lat'] + (((float) $viaje['destino_lat'] - (float) $viaje['origen_lat']) * $progreso);
        $lngDefault = (float) $viaje['origen_lng'] + (((float) $viaje['destino_lng'] - (float) $viaje['origen_lng']) * $progreso);

        $lat = isset($body['lat']) ? (float) $body['lat'] : round($latDefault, 7);
        $lng = isset($body['lng']) ? (float) $body['lng'] : round($lngDefault, 7);

        $mensaje = $this->sanitizeString(
            $body['mensaje'] ?? "Alerta SOS activada durante el viaje hacia {$viaje['destino_nombre']}. Ubicación en tiempo real compartida.",
            255
        );

        $alertaModel = new AlertaSOS();
        $alerta = $alertaModel->crear([
            'id_viaje' => $viaje['id'],
            'id_usuario' => $viaje['id_usuario'],
            'contacto_notificado' => $viaje['contacto_emergencia_nombre'],
            'telefono_notificado' => $viaje['contacto_emergencia_telefono'],
            'lat' => $lat,
            'lng' => $lng,
            'mensaje' => $mensaje,
        ]);

        $viajeModel->marcarSOS($viaje['id']);
        $viajeActualizado = $viajeModel->obtenerDetalle($viaje['id']);

        $this->jsonSuccess([
            'alerta' => $alerta,
            'viaje' => $viajeActualizado,
            'aviso_emergencias' => $this->config['app']['disclaimer'],
        ], 'Contacto de emergencia notificado con ubicación en tiempo real.', 201);
    }

    public function atender(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_alerta']);

        $alertaModel = new AlertaSOS();
        $alerta = $alertaModel->marcarAtendida((string) $body['id_alerta']);

        $this->jsonSuccess($alerta, 'Alerta SOS marcada como atendida.');
    }
}
