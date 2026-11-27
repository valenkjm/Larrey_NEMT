<?php
declare(strict_types=1);

/**
 * Clase Usuario
 * Representa personas mayores, familiares y cuidadores autorizados.
 */
class Usuario extends Model
{
    protected string $table = 'usuarios';

    public function listarTodos(): array
    {
        return $this->fetchAll(
            "SELECT u.*, rel.nombre AS relacionado_nombre, rel.ubicacion_habitual AS relacionado_ubicacion,
                    rel.lat_habitual AS relacionado_lat, rel.lng_habitual AS relacionado_lng,
                    rel.obra_social AS relacionado_obra_social,
                    rel.usa_silla_ruedas AS relacionado_silla_ruedas,
                    rel.requiere_asistencia_caminar AS relacionado_asistencia_caminar
             FROM usuarios u
             LEFT JOIN usuarios rel ON rel.id = u.relacionado_con_id
             ORDER BY FIELD(u.tipo_usuario, 'persona_mayor', 'familiar', 'cuidador'), u.nombre ASC"
        );
    }

    public function listarPersonasMayores(): array
    {
        return $this->fetchAll(
            "SELECT * FROM usuarios WHERE tipo_usuario = 'persona_mayor' ORDER BY nombre ASC"
        );
    }

    /**
     * Actualiza preferencias no sensibles de movilidad y consentimiento explícito.
     */
    public function actualizarPreferenciasMovilidad(string $id, array $datos): array
    {
        $usuario = $this->findById($id);
        if (!$usuario) {
            throw new DomainExceptionWithCode('Usuario no encontrado.', 'USER_NOT_FOUND', 404);
        }

        $usaSilla = !empty($datos['usa_silla_ruedas']) ? 1 : 0;
        $reqAsistencia = !empty($datos['requiere_asistencia_caminar']) ? 1 : 0;
        $consentimiento = isset($datos['consentimiento_datos']) ? (!empty($datos['consentimiento_datos']) ? 1 : 0) : (int) $usuario['consentimiento_datos'];

        $partes = [];
        if ($usaSilla) {
            $partes[] = 'Usa silla de ruedas';
        }
        if ($reqAsistencia) {
            $partes[] = 'Requiere asistencia para caminar';
        }
        $condiciones = !empty($partes) ? implode('; ', $partes) : 'Movilidad asistida estándar';

        $stmt = $this->db->prepare(
            "UPDATE usuarios
             SET usa_silla_ruedas = :silla,
                 requiere_asistencia_caminar = :asist,
                 condiciones_relevantes = :cond,
                 consentimiento_datos = :consent
             WHERE id = :id"
        );
        $stmt->execute([
            ':silla' => $usaSilla,
            ':asist' => $reqAsistencia,
            ':cond' => $condiciones,
            ':consent' => $consentimiento,
            ':id' => $id,
        ]);

        return $this->findById($id) ?? $usuario;
    }
}
