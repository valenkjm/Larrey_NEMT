<?php
declare(strict_types=1);

/**
 * Controlador ViajeController
 * Gestiona cotización previa con verificación de conductor/kit, solicitud de viajes
 * bajo demanda y programados/recurrentes, seguimiento en tiempo real y cancelación.
 */
class ViajeController extends Controller
{
    public function listar(): void
    {
        $viajeModel = new Viaje();
        $this->jsonSuccess($viajeModel->listarHistorial());
    }

    public function crearSimple(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['origen', 'destino']);

        $usuarioModel = new Usuario();
        $rawUid = (string) ($body['usuario_id'] ?? $body['id_usuario'] ?? '');
        $usuario = $rawUid !== '' ? $usuarioModel->findById($rawUid) : null;
        if (!$usuario) {
            $todos = $usuarioModel->listarPersonasMayores();
            if (empty($todos)) {
                $todos = $usuarioModel->listarTodos();
            }
            $usuario = $todos[0] ?? null;
        }
        if (!$usuario) {
            throw new DomainExceptionWithCode('No hay usuarios registrados para asociar el viaje.', 'USER_NOT_FOUND', 404);
        }

        $origenDir = $this->sanitizeString((string) $body['origen'], 200);
        $destinoDir = $this->sanitizeString((string) $body['destino'], 200);
        $origenLat = isset($body['origen_lat']) && is_numeric($body['origen_lat']) ? (float) $body['origen_lat'] : (float) $usuario['lat_habitual'];
        $origenLng = isset($body['origen_lng']) && is_numeric($body['origen_lng']) ? (float) $body['origen_lng'] : (float) $usuario['lng_habitual'];
        $destinoLat = isset($body['destino_lat']) && is_numeric($body['destino_lat']) ? (float) $body['destino_lat'] : -34.5335;
        $destinoLng = isset($body['destino_lng']) && is_numeric($body['destino_lng']) ? (float) $body['destino_lng'] : -58.7819;

        $distanciaKm = max(0.5, Hospital::calcularDistanciaKm($origenLat, $origenLng, $destinoLat, $destinoLng));
        $duracionMin = (int) max(5, round(($distanciaKm / 22.0) * 60) + 4);

        $tarifaService = new TarifaService($this->config);
        $cotizacion = $tarifaService->calcularCotizacion($distanciaKm, 'adaptado', 'tarjeta');

        $fechaHora = !empty($body['fecha_hora']) ? date('Y-m-d H:i:s', strtotime((string) $body['fecha_hora'])) : null;
        $etaTimestamp = ($fechaHora ? strtotime($fechaHora) : time()) + ($duracionMin * 60);

        $viajeModel = new Viaje();
        $viaje = $viajeModel->crear([
            'id_usuario' => $usuario['id'],
            'origen_direccion' => $origenDir,
            'origen_lat' => $origenLat,
            'origen_lng' => $origenLng,
            'destino_nombre' => mb_substr($destinoDir, 0, 160, 'UTF-8'),
            'destino_direccion' => $destinoDir,
            'destino_lat' => $destinoLat,
            'destino_lng' => $destinoLng,
            'categoria' => 'adaptado',
            'modalidad' => $fechaHora ? 'programado' : 'bajo_demanda',
            'estado' => 'solicitado',
            'fecha_programada' => $fechaHora,
            'hora_llegada_estimada' => date('Y-m-d H:i:s', $etaTimestamp),
            'duracion_minutos' => $duracionMin,
            'distancia_km' => $distanciaKm,
            'progreso_pct' => 10,
            'metodo_pago' => 'tarjeta',
            'tarifa_base' => $cotizacion['tarifa_base'],
            'bono_conductor' => $cotizacion['bono_conductor'],
            'cobertura_pct' => $cotizacion['cobertura_pct'],
            'monto_final_usuario' => $cotizacion['monto_final_usuario'],
            'notas_asistencia' => $this->sanitizeString((string) ($body['notas'] ?? ''), 255),
        ]);

        $this->jsonSuccess($viaje, 'Viaje solicitado correctamente.', 201);
    }

    public function cotizar(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_usuario', 'id_hospital']);

        $usuarioModel = new Usuario();
        $hospitalModel = new Hospital();

        $usuario = $usuarioModel->findById((string) $body['id_usuario']);
        if (!$usuario) {
            throw new DomainExceptionWithCode('Usuario no encontrado.', 'USER_NOT_FOUND', 404);
        }

        $hospital = $hospitalModel->findById((string) $body['id_hospital']);
        if (!$hospital) {
            throw new DomainExceptionWithCode('Centro de salud no encontrado.', 'HOSPITAL_NOT_FOUND', 404);
        }

        $categoria = $this->sanitizeString($body['categoria'] ?? 'adaptado', 20);
        $metodoPago = $this->sanitizeString($body['metodo_pago'] ?? strtolower((string) $usuario['obra_social']), 20);
        if (!in_array($metodoPago, ['tarjeta', 'efectivo', 'obra_social', 'pami'], true)) {
            $metodoPago = 'tarjeta';
        }

        $origenLat = isset($body['origen_lat']) ? (float) $body['origen_lat'] : (float) $usuario['lat_habitual'];
        $origenLng = isset($body['origen_lng']) ? (float) $body['origen_lng'] : (float) $usuario['lng_habitual'];

        $distanciaKm = Hospital::calcularDistanciaKm(
            $origenLat,
            $origenLng,
            (float) $hospital['lat'],
            (float) $hospital['lng']
        );
        $duracionMin = (int) max(8, round(($distanciaKm / 22.0) * 60) + 4);

        $simularSinConductores = !empty($body['simular_sin_conductores']);
        $conductor = null;
        if ($categoria === 'adaptado') {
            $asignacion = new AsignacionService();
            $conductor = $asignacion->asignarConductorAdaptado($origenLat, $origenLng, $simularSinConductores);
        } else {
            // Simula conductor estándar de la app anfitriona (sin kit adaptado)
            $conductorModel = new Conductor();
            $todos = $conductorModel->listarTodos();
            $conductor = $todos[count($todos) - 1] ?? null;
            if ($conductor) {
                $conductor['eta_llegada_origen_min'] = 5;
            }
        }

        $tarifaService = new TarifaService($this->config);
        $cotizacion = $tarifaService->calcularCotizacion($distanciaKm, $categoria, $metodoPago);

        $this->jsonSuccess([
            'usuario' => $usuario,
            'hospital' => $hospital,
            'conductor_asignado' => $conductor,
            'categoria' => $categoria,
            'duracion_estimada_min' => $duracionMin,
            'cotizacion' => $cotizacion,
            'alcance_no_critico' => $this->config['app']['disclaimer'],
            'kit_info' => $this->config['app']['kit_disclaimer'],
        ], 'Cotización y verificación de vehículo listas.');
    }

    public function crear(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_usuario', 'id_hospital']);

        if (empty($body['consentimiento_datos'])) {
            throw new InvalidArgumentException(
                'Se requiere consentimiento explícito para compartir datos básicos de asistencia y contacto de emergencia.'
            );
        }

        $usuarioModel = new Usuario();
        $hospitalModel = new Hospital();

        $usuario = $usuarioModel->findById((string) $body['id_usuario']);
        if (!$usuario) {
            throw new DomainExceptionWithCode('Usuario no encontrado.', 'USER_NOT_FOUND', 404);
        }

        $hospital = $hospitalModel->findById((string) $body['id_hospital']);
        if (!$hospital) {
            throw new DomainExceptionWithCode('Hospital no encontrado.', 'HOSPITAL_NOT_FOUND', 404);
        }

        $categoria = $this->sanitizeString($body['categoria'] ?? 'adaptado', 20);
        $modalidad = $this->sanitizeString($body['modalidad'] ?? 'bajo_demanda', 20);
        if (!in_array($modalidad, ['bajo_demanda', 'programado'], true)) {
            $modalidad = 'bajo_demanda';
        }

        $metodoPago = $this->sanitizeString($body['metodo_pago'] ?? 'tarjeta', 20);
        if (!in_array($metodoPago, ['tarjeta', 'efectivo', 'obra_social', 'pami'], true)) {
            $metodoPago = 'tarjeta';
        }

        $origenDir = $this->sanitizeString($body['origen_direccion'] ?? $usuario['ubicacion_habitual'], 200);
        $origenLat = isset($body['origen_lat']) ? (float) $body['origen_lat'] : (float) $usuario['lat_habitual'];
        $origenLng = isset($body['origen_lng']) ? (float) $body['origen_lng'] : (float) $usuario['lng_habitual'];

        $distanciaKm = Hospital::calcularDistanciaKm(
            $origenLat,
            $origenLng,
            (float) $hospital['lat'],
            (float) $hospital['lng']
        );
        $duracionMin = (int) max(8, round(($distanciaKm / 22.0) * 60) + 4);

        $simularSinConductores = !empty($body['simular_sin_conductores']);
        $conductorId = null;
        if ($categoria === 'adaptado') {
            $asignacion = new AsignacionService();
            $conductor = $asignacion->asignarConductorAdaptado($origenLat, $origenLng, $simularSinConductores);
            $conductorId = $conductor['id'];
        }

        $tarifaService = new TarifaService($this->config);
        $cotizacion = $tarifaService->calcularCotizacion($distanciaKm, $categoria, $metodoPago);

        $esRecurrente = ($modalidad === 'programado' && !empty($body['es_recurrente'])) ? 1 : 0;
        $turnoId = null;
        $fechaProgramada = null;

        if ($modalidad === 'programado') {
            $fecha = $this->sanitizeString($body['fecha_programada'] ?? date('Y-m-d'), 20);
            $hora = $this->sanitizeString($body['hora_programada'] ?? '09:00', 10);
            $fechaProgramada = date('Y-m-d H:i:s', strtotime("{$fecha} {$hora}"));

            if ($esRecurrente) {
                $dias = $this->sanitizeString($body['dias_semana'] ?? 'Lun,Mié,Vie', 60);
                $motivo = $this->sanitizeString($body['motivo_traslado'] ?? 'Tratamiento periódico', 100);
                $turnoModel = new TurnoRecurrente();
                $turno = $turnoModel->crear([
                    'id_usuario' => $usuario['id'],
                    'id_hospital' => $hospital['id'],
                    'motivo_traslado' => $motivo,
                    'dias_semana' => $dias,
                    'hora_programada' => strlen($hora) === 5 ? $hora . ':00' : $hora,
                    'metodo_pago' => $metodoPago,
                ]);
                $turnoId = $turno['id'] ?? null;
            }
        }

        $baseTime = $fechaProgramada ? strtotime($fechaProgramada) : time();
        $etaTimestamp = $baseTime + ($duracionMin * 60);

        $estadoInicial = $modalidad === 'programado' ? 'solicitado' : 'en_camino';
        $progresoInicial = $modalidad === 'programado' ? 5 : 25;

        // Actualizar flags simples de asistencia si fueron enviados
        if (isset($body['usa_silla_ruedas']) || isset($body['requiere_asistencia_caminar'])) {
            $usuarioModel->actualizarPreferenciasMovilidad($usuario['id'], [
                'usa_silla_ruedas' => !empty($body['usa_silla_ruedas']),
                'requiere_asistencia_caminar' => !empty($body['requiere_asistencia_caminar']),
                'consentimiento_datos' => 1,
            ]);
        }

        $viajeModel = new Viaje();
        $viaje = $viajeModel->crear([
            'id_usuario' => $usuario['id'],
            'solicitado_por_id' => !empty($body['solicitado_por_id']) ? (string) $body['solicitado_por_id'] : null,
            'id_hospital' => $hospital['id'],
            'id_turno_recurrente' => $turnoId,
            'origen_direccion' => $origenDir,
            'origen_lat' => $origenLat,
            'origen_lng' => $origenLng,
            'destino_nombre' => $hospital['nombre'],
            'destino_direccion' => $hospital['direccion'],
            'destino_lat' => $hospital['lat'],
            'destino_lng' => $hospital['lng'],
            'categoria' => $categoria,
            'modalidad' => $modalidad,
            'es_recurrente' => $esRecurrente,
            'estado' => $estadoInicial,
            'id_conductor' => $conductorId,
            'fecha_programada' => $fechaProgramada,
            'hora_llegada_estimada' => date('Y-m-d H:i:s', $etaTimestamp),
            'duracion_minutos' => $duracionMin,
            'distancia_km' => $distanciaKm,
            'progreso_pct' => $progresoInicial,
            'metodo_pago' => $metodoPago,
            'tarifa_base' => $cotizacion['tarifa_base'],
            'bono_conductor' => $cotizacion['bono_conductor'],
            'cobertura_pct' => $cotizacion['cobertura_pct'],
            'monto_final_usuario' => $cotizacion['monto_final_usuario'],
            'notas_asistencia' => $this->sanitizeString($body['notas_asistencia'] ?? '', 255),
        ]);

        $this->jsonSuccess($viaje, 'Viaje confirmado con éxito.', 201);
    }

    public function avanzar(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_viaje']);

        $nuevoEstado = isset($body['estado']) ? $this->sanitizeString((string) $body['estado'], 30) : null;
        $progreso = isset($body['progreso_pct']) ? (int) $body['progreso_pct'] : null;

        $viajeModel = new Viaje();
        $viaje = $viajeModel->avanzarEstado((string) $body['id_viaje'], $nuevoEstado, $progreso);

        $this->jsonSuccess($viaje, 'Estado del viaje actualizado.');
    }

    public function cancelar(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_viaje']);

        $motivo = $this->sanitizeString($body['motivo'] ?? 'Cancelado por el usuario', 200);
        $viajeModel = new Viaje();
        $viaje = $viajeModel->cancelar((string) $body['id_viaje'], $motivo);

        $this->jsonSuccess($viaje, 'Viaje cancelado correctamente.');
    }

    public function historial(): void
    {
        $usuarioId = $this->getQueryParam('usuario_id');
        $estado = $this->getQueryParam('estado');

        $viajeModel = new Viaje();
        $turnoModel = new TurnoRecurrente();

        $this->jsonSuccess([
            'viajes' => $viajeModel->listarHistorial($usuarioId ? (string) $usuarioId : null, $estado ? (string) $estado : null),
            'turnos_recurrentes' => $turnoModel->listarPorUsuario($usuarioId ? (string) $usuarioId : null),
        ]);
    }

    public function seguimiento(): void
    {
        $id = $this->getQueryParam('id');
        $token = $this->getQueryParam('token');

        $viajeModel = new Viaje();
        $viaje = null;
        if ($token) {
            $viaje = $viajeModel->obtenerPorToken((string) $token);
        } elseif ($id) {
            $viaje = $viajeModel->obtenerDetalle((string) $id);
        } else {
            throw new InvalidArgumentException('Indicá id o token de seguimiento.');
        }

        if (!$viaje) {
            throw new DomainExceptionWithCode('No se encontró el viaje solicitado.', 'TRIP_NOT_FOUND', 404);
        }

        $this->jsonSuccess($viaje);
    }
}
