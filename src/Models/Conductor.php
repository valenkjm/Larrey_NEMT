<?php
declare(strict_types=1);

/**
 * Clase Conductor
 * Gestiona conductores activos, su certificación de primeros auxilios/RCP,
 * kit básico adaptado, disponibilidad y métricas de calificación.
 */
class Conductor extends Model
{
    protected string $table = 'conductores';

    public function listarTodos(): array
    {
        $rows = $this->fetchAll(
            "SELECT *,
                CASE
                    WHEN certificacion_asistencia = 1
                     AND (fecha_vencimiento_cert IS NULL OR fecha_vencimiento_cert >= CURDATE())
                     AND kit_adquirido = 1
                     AND tiene_rampa = 1
                     AND tiene_anclaje_4pts = 1
                     AND tiene_botiquin = 1
                     AND vehiculo_adaptado = 1
                    THEN 1 ELSE 0
                END AS habilitado_adaptado
             FROM conductores
             ORDER BY habilitado_adaptado DESC, calificacion_promedio DESC, nombre ASC"
        );
        return $rows;
    }

    /**
     * Devuelve únicamente conductores habilitados (certificados, vigentes, con kit y disponibles).
     */
    public function listarHabilitadosAdaptado(): array
    {
        return $this->fetchAll(
            "SELECT *, 1 AS habilitado_adaptado
             FROM conductores
             WHERE certificacion_asistencia = 1
               AND (fecha_vencimiento_cert IS NULL OR fecha_vencimiento_cert >= CURDATE())
               AND kit_adquirido = 1
               AND tiene_rampa = 1
               AND tiene_anclaje_4pts = 1
               AND tiene_botiquin = 1
               AND vehiculo_adaptado = 1
               AND disponible = 1
             ORDER BY calificacion_promedio DESC, viajes_adaptados_realizados DESC"
        );
    }

    public function estaHabilitado(array $conductor): bool
    {
        $certVigente = empty($conductor['fecha_vencimiento_cert'])
            || $conductor['fecha_vencimiento_cert'] >= date('Y-m-d');

        return !empty($conductor['certificacion_asistencia'])
            && $certVigente
            && !empty($conductor['kit_adquirido'])
            && !empty($conductor['tiene_rampa'])
            && !empty($conductor['tiene_anclaje_4pts'])
            && !empty($conductor['tiene_botiquin'])
            && !empty($conductor['vehiculo_adaptado']);
    }

    /**
     * Registra la finalización del curso básico de RCP/Primeros Auxilios y verificación del kit.
     */
    public function completarCertificacionYKit(string $id, array $datos): array
    {
        $conductor = $this->findById($id);
        if (!$conductor) {
            throw new DomainExceptionWithCode('Conductor no encontrado.', 'DRIVER_NOT_FOUND', 404);
        }

        $cursoAprobado = !empty($datos['curso_rcp_aprobado']) ? 1 : 0;
        $rampa = !empty($datos['tiene_rampa']) ? 1 : 0;
        $anclaje = !empty($datos['tiene_anclaje_4pts']) ? 1 : 0;
        $botiquin = !empty($datos['tiene_botiquin']) ? 1 : 0;
        $vehiculoAdaptado = !empty($datos['vehiculo_adaptado']) ? 1 : 0;

        if (!$cursoAprobado || !$rampa || !$anclaje || !$botiquin || !$vehiculoAdaptado) {
            throw new InvalidArgumentException(
                'Para habilitar la categoría Adaptado debés aprobar el curso básico de primeros auxilios/RCP y verificar rampa, anclaje de 4 puntos, botiquín y vehículo adaptado.'
            );
        }

        $hoy = date('Y-m-d');
        $vencimiento = date('Y-m-d', strtotime('+1 year'));

        $stmt = $this->db->prepare(
            "UPDATE conductores
             SET certificacion_asistencia = 1,
                 fecha_certificacion = :hoy,
                 fecha_vencimiento_cert = :venc,
                 kit_adquirido = 1,
                 tiene_rampa = 1,
                 tiene_anclaje_4pts = 1,
                 tiene_botiquin = 1,
                 vehiculo_adaptado = 1,
                 disponible = 1
             WHERE id = :id"
        );
        $stmt->execute([
            ':hoy' => $hoy,
            ':venc' => $vencimiento,
            ':id' => $id,
        ]);

        return $this->obtenerConEstado($id);
    }

    public function cambiarDisponibilidad(string $id, bool $disponible): array
    {
        $conductor = $this->findById($id);
        if (!$conductor) {
            throw new DomainExceptionWithCode('Conductor no encontrado.', 'DRIVER_NOT_FOUND', 404);
        }

        $stmt = $this->db->prepare("UPDATE conductores SET disponible = :disp WHERE id = :id");
        $stmt->execute([':disp' => $disponible ? 1 : 0, ':id' => $id]);

        return $this->obtenerConEstado($id);
    }

    public function obtenerConEstado(string $id): array
    {
        $row = $this->findById($id);
        if (!$row) {
            throw new DomainExceptionWithCode('Conductor no encontrado.', 'DRIVER_NOT_FOUND', 404);
        }
        $row['habilitado_adaptado'] = $this->estaHabilitado($row) ? 1 : 0;
        return $row;
    }

    public function incrementarViajesRealizados(string $id): void
    {
        $stmt = $this->db->prepare(
            "UPDATE conductores
             SET viajes_adaptados_realizados = viajes_adaptados_realizados + 1
             WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);
    }

    public function recalcularCalificacion(string $id): void
    {
        $stmt = $this->db->prepare(
            "SELECT AVG(puntuacion_general) AS promedio
             FROM calificaciones_asistencia
             WHERE id_conductor = :id"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if ($row && $row['promedio'] !== null) {
            $upd = $this->db->prepare(
                "UPDATE conductores SET calificacion_promedio = :prom WHERE id = :id"
            );
            $upd->execute([
                ':prom' => round((float) $row['promedio'], 2),
                ':id' => $id,
            ]);
        }
    }
}
