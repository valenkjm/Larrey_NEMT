<?php
declare(strict_types=1);

/**
 * Controlador HospitalController
 * Devuelve los centros de salud cercanos ordenados por distancia con cotización orientativa.
 */
class HospitalController extends Controller
{
    public function listar(): void
    {
        $hospitalModel = new Hospital();
        $this->jsonSuccess($hospitalModel->findAll('nombre ASC'));
    }

    public function crear(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['nombre', 'direccion']);

        $hospitalModel = new Hospital();
        $id = $hospitalModel->generateUuid();

        $nombre = $this->sanitizeString((string) $body['nombre'], 140);
        $direccion = $this->sanitizeString((string) $body['direccion'], 200);
        $telefono = $this->sanitizeString((string) ($body['telefono'] ?? '+54 11 0000-0000'), 40);
        $lat = isset($body['latitud']) && is_numeric($body['latitud'])
            ? (float) $body['latitud']
            : (isset($body['lat']) && is_numeric($body['lat']) ? (float) $body['lat'] : -34.5335);
        $lng = isset($body['longitud']) && is_numeric($body['longitud'])
            ? (float) $body['longitud']
            : (isset($body['lng']) && is_numeric($body['lng']) ? (float) $body['lng'] : -58.7819);

        $tipo = $this->sanitizeString((string) ($body['tipo_centro'] ?? 'hospital'), 30);
        if (!in_array($tipo, ['hospital', 'clinica', 'centro_dialisis', 'rehabilitacion'], true)) {
            $tipo = 'hospital';
        }
        $especialidades = $this->sanitizeString((string) ($body['especialidades_destacadas'] ?? 'Guardia y Atención General'), 200);

        $db = Database::getConnection();
        $stmt = $db->prepare(
            "INSERT INTO hospitales (id, nombre, tipo_centro, direccion, lat, lng, acceso_rampa, especialidades_destacadas, telefono)
             VALUES (:id, :nombre, :tipo, :direccion, :lat, :lng, 1, :esp, :tel)"
        );
        $stmt->execute([
            ':id' => $id,
            ':nombre' => $nombre,
            ':tipo' => $tipo,
            ':direccion' => $direccion,
            ':lat' => $lat,
            ':lng' => $lng,
            ':esp' => $especialidades,
            ':tel' => $telefono !== '' ? $telefono : '+54 11 0000-0000',
        ]);

        $creado = $hospitalModel->findById($id);
        $this->jsonSuccess($creado, 'Hospital agregado correctamente.', 201);
    }

    public function cercanos(): void
    {
        $lat = (float) ($this->getQueryParam('lat') ?? -34.6176500);
        $lng = (float) ($this->getQueryParam('lng') ?? -58.4316200);
        $metodoPago = (string) ($this->getQueryParam('metodo_pago') ?? 'pami');

        $hospitalModel = new Hospital();
        $tarifaService = new TarifaService($this->config);

        $lista = $hospitalModel->listarCercanos($lat, $lng);
        foreach ($lista as &$h) {
            $h['cotizacion_adaptado'] = $tarifaService->calcularCotizacion(
                (float) $h['distancia_km'],
                'adaptado',
                $metodoPago
            );
        }
        unset($h);

        $this->jsonSuccess($lista, 'Hospitales cercanos geolocalizados.');
    }
}
