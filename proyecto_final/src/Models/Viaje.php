<?php
declare(strict_types=1);

/**
 * Clase Viaje
 * Modela traslados bajo demanda no crítica y programados/recurrentes,
 * su seguimiento por token compartible y máquina de estados.
 */
class Viaje extends Model
{
    protected string $table = 'viajes';

    private const FLUJO_ESTADOS = [
        'solicitado' => ['estado' => 'en_camino', 'progreso' => 25],
        'en_camino'  => ['estado' => 'en_curso',  'progreso' => 65],
        'en_curso'   => ['estado' => 'finalizado', 'progreso' => 100],
    ];

    public function crear(array $datos): array
    {
        $id = $this->generateUuid();
        $token = 'trk-' . bin2hex(random_bytes(6));

        $stmt = $this->db->prepare(
            "INSERT INTO viajes (
                id, id_usuario, solicitado_por_id, id_hospital, id_turno_recurrente,
                origen_direccion, origen_lat, origen_lng,
                destino_nombre, destino_direccion, destino_lat, destino_lng,
                categoria, modalidad, es_recurrente, estado, id_conductor,
                hora_solicitud, fecha_programada, hora_llegada_estimada,
                duracion_minutos, distancia_km, progreso_pct,
                metodo_pago, tarifa_base, bono_conductor, cobertura_pct, monto_final_usuario,
                sos_activado, token_seguimiento, notas_asistencia
             ) VALUES (
                :id, :id_usuario, :solicitado_por_id, :id_hospital, :id_turno_recurrente,
                :origen_dir, :origen_lat, :origen_lng,
                :destino_nombre, :destino_dir, :destino_lat, :destino_lng,
                :categoria, :modalidad, :es_recurrente, :estado, :id_conductor,
                NOW(), :fecha_programada, :hora_llegada_estimada,
                :duracion_minutos, :distancia_km, :progreso_pct,
                :metodo_pago, :tarifa_base, :bono_conductor, :cobertura_pct, :monto_final_usuario,
                0, :token, :notas_asistencia
             )"
        );

        $stmt->execute([
            ':id' => $id,
            ':id_usuario' => $datos['id_usuario'],
            ':solicitado_por_id' => $datos['solicitado_por_id'] ?? null,
            ':id_hospital' => $datos['id_hospital'] ?? null,
            ':id_turno_recurrente' => $datos['id_turno_recurrente'] ?? null,
            ':origen_dir' => $datos['origen_direccion'],
            ':origen_lat' => $datos['origen_lat'],
            ':origen_lng' => $datos['origen_lng'],
            ':destino_nombre' => $datos['destino_nombre'],
            ':destino_dir' => $datos['destino_direccion'],
            ':destino_lat' => $datos['destino_lat'],
            ':destino_lng' => $datos['destino_lng'],
            ':categoria' => $datos['categoria'] ?? 'adaptado',
            ':modalidad' => $datos['modalidad'] ?? 'bajo_demanda',
            ':es_recurrente' => !empty($datos['es_recurrente']) ? 1 : 0,
            ':estado' => $datos['estado'] ?? 'en_camino',
            ':id_conductor' => $datos['id_conductor'] ?? null,
            ':fecha_programada' => $datos['fecha_programada'] ?? null,
            ':hora_llegada_estimada' => $datos['hora_llegada_estimada'],
            ':duracion_minutos' => $datos['duracion_minutos'],
            ':distancia_km' => $datos['distancia_km'],
            ':progreso_pct' => $datos['progreso_pct'] ?? 15,
            ':metodo_pago' => $datos['metodo_pago'] ?? 'tarjeta',
            ':tarifa_base' => $datos['tarifa_base'],
            ':bono_conductor' => $datos['bono_conductor'],
            ':cobertura_pct' => $datos['cobertura_pct'],
            ':monto_final_usuario' => $datos['monto_final_usuario'],
            ':token' => $token,
            ':notas_asistencia' => $datos['notas_asistencia'] ?? null,
        ]);

        return $this->obtenerDetalle($id) ?? [];
    }

    public function obtenerDetalle(string $id): ?array
    {
        return $this->obtenerDetallePorCampo('v.id', $id);
    }

    public function obtenerPorToken(string $token): ?array
    {
        return $this->obtenerDetallePorCampo('v.token_seguimiento', $token);
    }

    private function obtenerDetallePorCampo(string $campo, string $valor): ?array
    {
        $viaje = $this->fetchOne(
            "SELECT v.*,
                    u.nombre AS pasajero_nombre,
                    u.edad AS pasajero_edad,
                    u.contacto_emergencia_nombre,
                    u.contacto_emergencia_telefono,
                    u.condiciones_relevantes,
                    u.usa_silla_ruedas,
                    u.requiere_asistencia_caminar,
                    u.obra_social AS pasajero_obra_social,
                    sol.nombre AS solicitado_por_nombre,
                    c.nombre AS conductor_nombre,
                    c.telefono AS conductor_telefono,
                    c.vehiculo_modelo,
                    c.patente AS conductor_patente,
                    c.certificacion_asistencia AS conductor_certificado,
                    c.fecha_certificacion AS conductor_fecha_cert,
                    c.fecha_vencimiento_cert AS conductor_vencimiento_cert,
                    c.kit_adquirido AS conductor_kit,
                    c.tiene_rampa,
                    c.tiene_anclaje_4pts,
                    c.tiene_botiquin,
                    c.vehiculo_adaptado,
                    c.calificacion_promedio AS conductor_rating,
                    c.viajes_adaptados_realizados AS conductor_viajes_count,
                    tr.dias_semana AS turno_dias,
                    tr.hora_programada AS turno_hora,
                    tr.motivo_traslado AS turno_motivo,
                    ca.comentario AS calificacion_comentario,
                    ca.trato_cordial,
                    ca.asistencia_subida_bajada,
                    ca.uso_correcto_anclaje,
                    ca.conduccion_suave
             FROM viajes v
             INNER JOIN usuarios u ON u.id = v.id_usuario
             LEFT JOIN usuarios sol ON sol.id = v.solicitado_por_id
             LEFT JOIN conductores c ON c.id = v.id_conductor
             LEFT JOIN turnos_recurrentes tr ON tr.id = v.id_turno_recurrente
             LEFT JOIN calificaciones_asistencia ca ON ca.id_viaje = v.id
             WHERE {$campo} = :val
             LIMIT 1",
            [':val' => $valor]
        );

        if (!$viaje) {
            return null;
        }

        $alertaModel = new AlertaSOS($this->db);
        $viaje['alertas_sos'] = $alertaModel->listarPorViaje($viaje['id']);
        return $viaje;
    }

    public function listarHistorial(?string $usuarioId = null, ?string $estado = null): array
    {
        $conditions = [];
        $params = [];

        if ($usuarioId !== null && $usuarioId !== '') {
            $conditions[] = "v.id_usuario = :uid";
            $params[':uid'] = $usuarioId;
        }
        if ($estado !== null && $estado !== '' && $estado !== 'todos') {
            $conditions[] = "v.estado = :estado";
            $params[':estado'] = $estado;
        }

        $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return $this->fetchAll(
            "SELECT v.*,
                    u.nombre AS pasajero_nombre,
                    sol.nombre AS solicitado_por_nombre,
                    c.nombre AS conductor_nombre,
                    c.vehiculo_modelo,
                    c.patente AS conductor_patente,
                    c.certificacion_asistencia AS conductor_certificado,
                    c.vehiculo_adaptado,
                    c.calificacion_promedio AS conductor_rating,
                    tr.dias_semana AS turno_dias,
                    tr.hora_programada AS turno_hora,
                    tr.motivo_traslado AS turno_motivo,
                    ca.comentario AS calificacion_comentario
             FROM viajes v
             INNER JOIN usuarios u ON u.id = v.id_usuario
             LEFT JOIN usuarios sol ON sol.id = v.solicitado_por_id
             LEFT JOIN conductores c ON c.id = v.id_conductor
             LEFT JOIN turnos_recurrentes tr ON tr.id = v.id_turno_recurrente
             LEFT JOIN calificaciones_asistencia ca ON ca.id_viaje = v.id
             {$whereSql}
             ORDER BY v.hora_solicitud DESC",
            $params
        );
    }

    public function listarActivos(?string $usuarioId = null): array
    {
        $extra = $usuarioId ? "AND v.id_usuario = :uid" : "";
        $params = $usuarioId ? [':uid' => $usuarioId] : [];

        return $this->fetchAll(
            "SELECT v.*,
                    u.nombre AS pasajero_nombre,
                    u.contacto_emergencia_nombre,
                    u.contacto_emergencia_telefono,
                    c.nombre AS conductor_nombre,
                    c.vehiculo_modelo,
                    c.patente AS conductor_patente,
                    c.certificacion_asistencia AS conductor_certificado,
                    c.vehiculo_adaptado,
                    c.calificacion_promedio AS conductor_rating
             FROM viajes v
             INNER JOIN usuarios u ON u.id = v.id_usuario
             LEFT JOIN conductores c ON c.id = v.id_conductor
             WHERE v.estado IN ('solicitado', 'en_camino', 'en_curso')
             {$extra}
             ORDER BY v.hora_solicitud DESC",
            $params
        );
    }

    public function avanzarEstado(string $id, ?string $nuevoEstado = null, ?int $progreso = null): array
    {
        $viaje = $this->findById($id);
        if (!$viaje) {
            throw new DomainExceptionWithCode('Viaje no encontrado.', 'TRIP_NOT_FOUND', 404);
        }

        if (in_array($viaje['estado'], ['finalizado', 'cancelado'], true)) {
            return $this->obtenerDetalle($id) ?? $viaje;
        }

        if ($nuevoEstado === null) {
            $siguiente = self::FLUJO_ESTADOS[$viaje['estado']] ?? ['estado' => 'finalizado', 'progreso' => 100];
            $nuevoEstado = $siguiente['estado'];
            $progreso = $progreso ?? $siguiente['progreso'];
        } else {
            $progreso = $progreso ?? match ($nuevoEstado) {
                'solicitado' => 10,
                'en_camino' => 30,
                'en_curso' => 70,
                'finalizado' => 100,
                default => (int) $viaje['progreso_pct'],
            };
        }

        $stmt = $this->db->prepare(
            "UPDATE viajes SET estado = :estado, progreso_pct = :prog WHERE id = :id"
        );
        $stmt->execute([
            ':estado' => $nuevoEstado,
            ':prog' => max(0, min(100, $progreso)),
            ':id' => $id,
        ]);

        if ($nuevoEstado === 'finalizado' && !empty($viaje['id_conductor']) && $viaje['categoria'] === 'adaptado') {
            $conductorModel = new Conductor($this->db);
            $conductorModel->incrementarViajesRealizados($viaje['id_conductor']);
        }

        return $this->obtenerDetalle($id) ?? $viaje;
    }

    public function cancelar(string $id, string $motivo = ''): array
    {
        $viaje = $this->findById($id);
        if (!$viaje) {
            throw new DomainExceptionWithCode('Viaje no encontrado.', 'TRIP_NOT_FOUND', 404);
        }
        if ($viaje['estado'] === 'finalizado') {
            throw new DomainExceptionWithCode('No se puede cancelar un viaje ya finalizado.', 'TRIP_ALREADY_FINISHED', 409);
        }

        $stmt = $this->db->prepare(
            "UPDATE viajes
             SET estado = 'cancelado',
                 motivo_cancelacion = :motivo
             WHERE id = :id"
        );
        $stmt->execute([
            ':motivo' => $motivo !== '' ? $motivo : 'Cancelado por el usuario o familiar',
            ':id' => $id,
        ]);

        return $this->obtenerDetalle($id) ?? $viaje;
    }

    public function marcarSOS(string $id): void
    {
        $stmt = $this->db->prepare("UPDATE viajes SET sos_activado = 1 WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }

    public function guardarCalificacionEnViaje(string $id, int $calificacion): void
    {
        $stmt = $this->db->prepare("UPDATE viajes SET calificacion = :calif WHERE id = :id");
        $stmt->execute([':calif' => $calificacion, ':id' => $id]);
    }
}
