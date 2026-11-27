<?php
declare(strict_types=1);

/**
 * Controlador UsuarioController
 * Gestiona listado y alta de usuarios (personas mayores, familiares y cuidadores).
 */
class UsuarioController extends Controller
{
    public function listar(): void
    {
        $usuarioModel = new Usuario();
        $this->jsonSuccess($usuarioModel->listarTodos());
    }

    public function crear(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['nombre']);

        $usuarioModel = new Usuario();
        $id = $usuarioModel->generateUuid();

        $nombre = $this->sanitizeString((string) $body['nombre'], 120);
        $telefono = $this->sanitizeString((string) ($body['telefono'] ?? '+54 11 0000-0000'), 40);
        $correo = $this->sanitizeString((string) ($body['correo'] ?? ''), 120);
        $direccion = $this->sanitizeString((string) ($body['direccion'] ?? 'José C. Paz, Buenos Aires'), 200);
        $edad = isset($body['edad']) && is_numeric($body['edad']) ? max(18, min(120, (int) $body['edad'])) : 68;

        $tipo = $this->sanitizeString((string) ($body['tipo_usuario'] ?? 'persona_mayor'), 30);
        if (!in_array($tipo, ['persona_mayor', 'familiar', 'cuidador'], true)) {
            $tipo = 'persona_mayor';
        }

        $obraSocial = $this->sanitizeString((string) ($body['obra_social'] ?? 'PAMI'), 80);
        $contactoNombre = $this->sanitizeString(
            (string) ($body['contacto_emergencia_nombre'] ?? ($correo !== '' ? $correo : 'Familiar de contacto')),
            120
        );

        $lat = isset($body['lat_habitual']) && is_numeric($body['lat_habitual']) ? (float) $body['lat_habitual'] : -34.5335;
        $lng = isset($body['lng_habitual']) && is_numeric($body['lng_habitual']) ? (float) $body['lng_habitual'] : -58.7819;

        $db = Database::getConnection();
        $stmt = $db->prepare(
            "INSERT INTO usuarios (
                id, nombre, edad, tipo_usuario,
                contacto_emergencia_nombre, contacto_emergencia_telefono,
                condiciones_relevantes, usa_silla_ruedas, requiere_asistencia_caminar,
                ubicacion_habitual, lat_habitual, lng_habitual,
                obra_social, consentimiento_datos
            ) VALUES (
                :id, :nombre, :edad, :tipo,
                :contacto_nombre, :contacto_tel,
                :condiciones, :silla, :asistencia,
                :ubicacion, :lat, :lng,
                :obra_social, 1
            )"
        );
        $stmt->execute([
            ':id' => $id,
            ':nombre' => $nombre,
            ':edad' => $edad,
            ':tipo' => $tipo,
            ':contacto_nombre' => $contactoNombre,
            ':contacto_tel' => $telefono !== '' ? $telefono : '+54 11 0000-0000',
            ':condiciones' => $this->sanitizeString((string) ($body['condiciones_relevantes'] ?? 'Movilidad asistida estándar'), 255),
            ':silla' => !empty($body['usa_silla_ruedas']) ? 1 : 0,
            ':asistencia' => !empty($body['requiere_asistencia_caminar']) ? 1 : 0,
            ':ubicacion' => $direccion !== '' ? $direccion : 'José C. Paz, Buenos Aires',
            ':lat' => $lat,
            ':lng' => $lng,
            ':obra_social' => $obraSocial !== '' ? $obraSocial : 'PAMI',
        ]);

        $creado = $usuarioModel->findById($id);
        $this->jsonSuccess($creado, 'Usuario creado correctamente.', 201);
    }
}
