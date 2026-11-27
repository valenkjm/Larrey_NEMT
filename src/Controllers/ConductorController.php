<?php
declare(strict_types=1);

/**
 * Controlador ConductorController
 * Administra el flujo de certificación de conductores activos,
 * verificación del kit adaptado, disponibilidad e incentivo +10%.
 */
class ConductorController extends Controller
{
    public function listar(): void
    {
        $conductorModel = new Conductor();
        $this->jsonSuccess($conductorModel->listarTodos());
    }

    public function crear(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['nombre', 'telefono']);

        $conductorModel = new Conductor();
        $id = $conductorModel->generateUuid();

        $nombre = $this->sanitizeString((string) $body['nombre'], 120);
        $telefono = $this->sanitizeString((string) $body['telefono'], 40);
        $patente = $this->sanitizeString((string) ($body['patente'] ?? $body['licencia'] ?? 'SIN-PAT'), 20);
        $vehiculo = $this->sanitizeString((string) ($body['vehiculo_modelo'] ?? $body['vehiculo'] ?? 'Vehículo Adaptado'), 100);
        $disponible = (($body['estado'] ?? 'disponible') === 'disponible') ? 1 : 0;

        $db = Database::getConnection();
        $stmt = $db->prepare(
            "INSERT INTO conductores (id, nombre, telefono, vehiculo_modelo, patente, disponible, lat_actual, lng_actual)
             VALUES (:id, :nombre, :telefono, :vehiculo, :patente, :disponible, -34.5335, -58.7819)"
        );
        $stmt->execute([
            ':id' => $id,
            ':nombre' => $nombre,
            ':telefono' => $telefono,
            ':vehiculo' => $vehiculo !== '' ? $vehiculo : 'Vehículo Adaptado',
            ':patente' => $patente !== '' ? $patente : 'SIN-PAT',
            ':disponible' => $disponible,
        ]);

        $creado = $conductorModel->findById($id);
        $this->jsonSuccess($creado, 'Conductor registrado correctamente.', 201);
    }

    public function certificar(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_conductor']);

        $conductorModel = new Conductor();
        $actualizado = $conductorModel->completarCertificacionYKit((string) $body['id_conductor'], $body);

        $this->jsonSuccess(
            $actualizado,
            '¡Certificación RCP y Kit Adaptado aprobados! Categoría Adaptado habilitada con +10% de incentivo por viaje.'
        );
    }

    public function disponibilidad(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_conductor']);

        $disponible = !empty($body['disponible']);
        $conductorModel = new Conductor();
        $actualizado = $conductorModel->cambiarDisponibilidad((string) $body['id_conductor'], $disponible);

        $this->jsonSuccess($actualizado, 'Disponibilidad del conductor actualizada.');
    }
}
