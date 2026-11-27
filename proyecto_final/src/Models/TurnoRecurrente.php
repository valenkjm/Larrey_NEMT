<?php
declare(strict_types=1);

/**
 * Clase TurnoRecurrente
 * Gestiona series de turnos médicos periódicos (diálisis, quimioterapia, controles).
 */
class TurnoRecurrente extends Model
{
    protected string $table = 'turnos_recurrentes';

    public function crear(array $datos): array
    {
        $id = $this->generateUuid();
        $stmt = $this->db->prepare(
            "INSERT INTO turnos_recurrentes (
                id, id_usuario, id_hospital, motivo_traslado, dias_semana, hora_programada, metodo_pago, activo
             ) VALUES (
                :id, :id_usuario, :id_hospital, :motivo, :dias, :hora, :pago, 1
             )"
        );
        $stmt->execute([
            ':id' => $id,
            ':id_usuario' => $datos['id_usuario'],
            ':id_hospital' => $datos['id_hospital'],
            ':motivo' => $datos['motivo_traslado'] ?? 'Tratamiento programado',
            ':dias' => $datos['dias_semana'],
            ':hora' => $datos['hora_programada'],
            ':pago' => $datos['metodo_pago'] ?? 'pami',
        ]);

        return $this->findById($id) ?? [];
    }

    public function listarPorUsuario(?string $usuarioId = null): array
    {
        $where = $usuarioId ? "WHERE t.id_usuario = :uid AND t.activo = 1" : "WHERE t.activo = 1";
        $params = $usuarioId ? [':uid' => $usuarioId] : [];

        return $this->fetchAll(
            "SELECT t.*, h.nombre AS hospital_nombre, h.direccion AS hospital_direccion,
                    u.nombre AS pasajero_nombre
             FROM turnos_recurrentes t
             INNER JOIN hospitales h ON h.id = t.id_hospital
             INNER JOIN usuarios u ON u.id = t.id_usuario
             {$where}
             ORDER BY t.creado_en DESC",
            $params
        );
    }

    public function desactivar(string $id): bool
    {
        $stmt = $this->db->prepare("UPDATE turnos_recurrentes SET activo = 0 WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
