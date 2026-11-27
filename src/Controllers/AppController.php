<?php
declare(strict_types=1);

/**
 * Controlador AppController
 * Provee estado inicial del prototipo, perfiles de usuario y verificación de conectividad.
 */
class AppController extends Controller
{
    public function health(): void
    {
        $health = Database::healthCheck();
        $this->jsonSuccess([
            'app' => $this->config['app'],
            'database' => $health,
            'timestamp' => date('c'),
        ]);
    }

    public function bootstrap(): void
    {
        $usuarioModel = new Usuario();
        $hospitalModel = new Hospital();
        $conductorModel = new Conductor();
        $viajeModel = new Viaje();
        $turnoModel = new TurnoRecurrente();
        $alertaModel = new AlertaSOS();

        $usuarios = $usuarioModel->listarTodos();
        $usuarioActivoId = (string) ($this->getQueryParam('usuario_id') ?? ($usuarios[0]['id'] ?? ''));

        $usuarioActivo = null;
        foreach ($usuarios as $u) {
            if ($u['id'] === $usuarioActivoId) {
                $usuarioActivo = $u;
                break;
            }
        }
        $usuarioActivo = $usuarioActivo ?? ($usuarios[0] ?? null);

        $origenLat = $usuarioActivo ? (float) $usuarioActivo['lat_habitual'] : -34.6176500;
        $origenLng = $usuarioActivo ? (float) $usuarioActivo['lng_habitual'] : -58.4316200;

        $this->jsonSuccess([
            'app' => $this->config['app'],
            'tarifas' => $this->config['tarifas'],
            'usuarios' => $usuarios,
            'hospitales' => $hospitalModel->listarCercanos($origenLat, $origenLng),
            'conductores' => $conductorModel->listarTodos(),
            'viajes_activos' => $viajeModel->listarActivos(),
            'historial' => $viajeModel->listarHistorial(),
            'turnos_recurrentes' => $turnoModel->listarPorUsuario(),
            'alertas_sos' => $alertaModel->listarRecientes(),
            'database' => Database::healthCheck(),
        ]);
    }

    public function actualizarPreferencias(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_usuario']);

        $usuarioModel = new Usuario();
        $actualizado = $usuarioModel->actualizarPreferenciasMovilidad((string) $body['id_usuario'], $body);

        $this->jsonSuccess($actualizado, 'Preferencias de asistencia actualizadas.');
    }
}
