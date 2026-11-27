<?php
declare(strict_types=1);

/**
 * Controlador FamiliarController
 * Provee la vista remota del modo familiar/cuidador: monitoreo en vivo,
 * turnos programados y gestión de viajes para la persona mayor.
 */
class FamiliarController extends Controller
{
    public function resumen(): void
    {
        $pacienteId = (string) ($this->getQueryParam('paciente_id') ?? '');
        $usuarioModel = new Usuario();
        $viajeModel = new Viaje();
        $turnoModel = new TurnoRecurrente();
        $alertaModel = new AlertaSOS();

        if ($pacienteId === '') {
            $mayores = $usuarioModel->listarPersonasMayores();
            $pacienteId = $mayores[0]['id'] ?? '';
        }

        $paciente = $pacienteId !== '' ? $usuarioModel->findById($pacienteId) : null;
        if (!$paciente) {
            throw new DomainExceptionWithCode('Persona mayor no encontrada.', 'PATIENT_NOT_FOUND', 404);
        }

        $this->jsonSuccess([
            'paciente' => $paciente,
            'viajes_activos' => $viajeModel->listarActivos($pacienteId),
            'historial_reciente' => $viajeModel->listarHistorial($pacienteId),
            'turnos_recurrentes' => $turnoModel->listarPorUsuario($pacienteId),
            'alertas_sos' => $alertaModel->listarRecientes(),
        ]);
    }

    public function desactivarTurno(): void
    {
        $body = $this->getJsonBody();
        $this->requireFields($body, ['id_turno']);

        $turnoModel = new TurnoRecurrente();
        $ok = $turnoModel->desactivar((string) $body['id_turno']);
        if (!$ok) {
            throw new DomainExceptionWithCode('Turno recurrente no encontrado.', 'SCHEDULE_NOT_FOUND', 404);
        }

        $this->jsonSuccess(['id_turno' => $body['id_turno']], 'Turno recurrente pausado.');
    }
}
