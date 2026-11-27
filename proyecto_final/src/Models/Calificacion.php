<?php
declare(strict_types=1);

/**
 * Clase Calificacion
 * Registra evaluaciones post-viaje enfocadas en trato, paciencia y asistencia física.
 */
class Calificacion extends Model
{
    protected string $table = 'calificaciones_asistencia';

    public function crearOActualizar(array $datos): array
    {
        $existente = $this->obtenerPorViaje($datos['id_viaje']);

        if ($existente) {
            $stmt = $this->db->prepare(
                "UPDATE calificaciones_asistencia
                 SET puntuacion_general = :punt,
                     trato_cordial = :trato,
                     asistencia_subida_bajada = :asist,
                     uso_correcto_anclaje = :anclaje,
                     conduccion_suave = :suave,
                     comentario = :comentario
                 WHERE id_viaje = :id_viaje"
            );
            $stmt->execute([
                ':punt' => $datos['puntuacion_general'],
                ':trato' => $datos['trato_cordial'],
                ':asist' => $datos['asistencia_subida_bajada'],
                ':anclaje' => $datos['uso_correcto_anclaje'],
                ':suave' => $datos['conduccion_suave'],
                ':comentario' => $datos['comentario'],
                ':id_viaje' => $datos['id_viaje'],
            ]);
            return $this->obtenerPorViaje($datos['id_viaje']) ?? [];
        }

        $id = $this->generateUuid();
        $stmt = $this->db->prepare(
            "INSERT INTO calificaciones_asistencia (
                id, id_viaje, id_conductor, id_usuario,
                puntuacion_general, trato_cordial, asistencia_subida_bajada,
                uso_correcto_anclaje, conduccion_suave, comentario
             ) VALUES (
                :id, :id_viaje, :id_conductor, :id_usuario,
                :punt, :trato, :asist, :anclaje, :suave, :comentario
             )"
        );
        $stmt->execute([
            ':id' => $id,
            ':id_viaje' => $datos['id_viaje'],
            ':id_conductor' => $datos['id_conductor'],
            ':id_usuario' => $datos['id_usuario'],
            ':punt' => $datos['puntuacion_general'],
            ':trato' => $datos['trato_cordial'],
            ':asist' => $datos['asistencia_subida_bajada'],
            ':anclaje' => $datos['uso_correcto_anclaje'],
            ':suave' => $datos['conduccion_suave'],
            ':comentario' => $datos['comentario'],
        ]);

        return $this->findById($id) ?? [];
    }

    public function obtenerPorViaje(string $viajeId): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM calificaciones_asistencia WHERE id_viaje = :vid LIMIT 1",
            [':vid' => $viajeId]
        );
    }
}
