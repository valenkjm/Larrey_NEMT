<?php
declare(strict_types=1);

/**
 * Clase AlertaSOS
 * Registra activaciones del botón de emergencia durante el viaje
 * y notifica al contacto de confianza con coordenadas en tiempo real.
 */
class AlertaSOS extends Model
{
    protected string $table = 'alertas_sos';

    public function crear(array $datos): array
    {
        $id = $this->generateUuid();
        $stmt = $this->db->prepare(
            "INSERT INTO alertas_sos (
                id, id_viaje, id_usuario, contacto_notificado, telefono_notificado,
                lat, lng, mensaje, estado
             ) VALUES (
                :id, :id_viaje, :id_usuario, :contacto, :telefono,
                :lat, :lng, :mensaje, 'activa'
             )"
        );
        $stmt->execute([
            ':id' => $id,
            ':id_viaje' => $datos['id_viaje'],
            ':id_usuario' => $datos['id_usuario'],
            ':contacto' => $datos['contacto_notificado'],
            ':telefono' => $datos['telefono_notificado'],
            ':lat' => $datos['lat'],
            ':lng' => $datos['lng'],
            ':mensaje' => $datos['mensaje'],
        ]);

        return $this->findById($id) ?? [];
    }

    public function listarPorViaje(string $viajeId): array
    {
        return $this->fetchAll(
            "SELECT * FROM alertas_sos WHERE id_viaje = :vid ORDER BY creada_en DESC",
            [':vid' => $viajeId]
        );
    }

    public function listarRecientes(): array
    {
        return $this->fetchAll(
            "SELECT a.*, u.nombre AS pasajero_nombre, v.destino_nombre, v.token_seguimiento
             FROM alertas_sos a
             INNER JOIN usuarios u ON u.id = a.id_usuario
             INNER JOIN viajes v ON v.id = a.id_viaje
             ORDER BY a.creada_en DESC
             LIMIT 10"
        );
    }

    public function marcarAtendida(string $id): array
    {
        $stmt = $this->db->prepare("UPDATE alertas_sos SET estado = 'atendida' WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $this->findById($id) ?? [];
    }
}
