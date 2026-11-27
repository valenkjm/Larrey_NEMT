<?php
declare(strict_types=1);

/**
 * Controlador CalificacionController
 * Registra calificaciones enfocadas en el trato, paciencia y asistencia segura.
 */
class CalificacionController extends Controller
{
    public function enviar(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_viaje', 'puntuacion_general']);

        $puntuacion = (int) $body['puntuacion_general'];
        if ($puntuacion < 1 || $puntuacion > 5) {
            throw new InvalidArgumentException('La calificación debe estar entre 1 y 5 estrellas.');
        }

        $viajeModel = new Viaje();
        $viaje = $viajeModel->findById((string) $body['id_viaje']);
        if (!$viaje) {
            throw new DomainExceptionWithCode('Viaje no encontrado.', 'TRIP_NOT_FOUND', 404);
        }
        if (empty($viaje['id_conductor'])) {
            throw new DomainExceptionWithCode('El viaje no tiene un conductor asignado para calificar.', 'NO_DRIVER_TO_RATE', 409);
        }

        $califModel = new Calificacion();
        $calificacion = $califModel->crearOActualizar([
            'id_viaje' => $viaje['id'],
            'id_conductor' => $viaje['id_conductor'],
            'id_usuario' => $viaje['id_usuario'],
            'puntuacion_general' => $puntuacion,
            'trato_cordial' => !empty($body['trato_cordial']) ? 1 : 0,
            'asistencia_subida_bajada' => !empty($body['asistencia_subida_bajada']) ? 1 : 0,
            'uso_correcto_anclaje' => !empty($body['uso_correcto_anclaje']) ? 1 : 0,
            'conduccion_suave' => !empty($body['conduccion_suave']) ? 1 : 0,
            'comentario' => $this->sanitizeString($body['comentario'] ?? '', 500),
        ]);

        $viajeModel->guardarCalificacionEnViaje($viaje['id'], $puntuacion);

        $conductorModel = new Conductor();
        $conductorModel->recalcularCalificacion($viaje['id_conductor']);

        $this->jsonSuccess([
            'calificacion' => $calificacion,
            'viaje' => $viajeModel->obtenerDetalle($viaje['id']),
        ], '¡Gracias! Tu valoración de trato y asistencia fue guardada.');
    }
}
