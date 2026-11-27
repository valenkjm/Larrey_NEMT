<?php
declare(strict_types=1);

/**
 * Suite de pruebas de integración para Modelos, Servicios y Controladores de Larrey NEMT.
 * Ejecutar por CLI: c:\xampp\php\php.exe tests/ApiIntegrationTest.php
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../src/Core/Model.php';
require_once __DIR__ . '/../src/Core/Controller.php';
require_once __DIR__ . '/../src/Core/Router.php';
require_once __DIR__ . '/../src/Models/Usuario.php';
require_once __DIR__ . '/../src/Models/Conductor.php';
require_once __DIR__ . '/../src/Models/Hospital.php';
require_once __DIR__ . '/../src/Models/TurnoRecurrente.php';
require_once __DIR__ . '/../src/Models/Viaje.php';
require_once __DIR__ . '/../src/Models/AlertaSOS.php';
require_once __DIR__ . '/../src/Models/Calificacion.php';
require_once __DIR__ . '/../src/Services/AsignacionService.php';
require_once __DIR__ . '/../src/Services/TarifaService.php';

class ApiIntegrationTest
{
    private PDO $db;
    private int $passed = 0;
    private int $failed = 0;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    private function assertTrue(bool $condition, string $label): void
    {
        if ($condition) {
            $this->passed++;
            echo "[PASS] {$label}\n";
        } else {
            $this->failed++;
            echo "[FAIL] {$label}\n";
        }
    }

    public function run(): void
    {
        echo "=== Larrey NEMT Backend Integration Tests ===\n";

        // 1. Verificar DB Health
        $health = Database::healthCheck();
        $this->assertTrue(($health['connected'] ?? false) === true, 'Conexión a MariaDB activa');
        $this->assertTrue(($health['hospitales_seed'] ?? 0) >= 5, 'Seed de hospitales cargado (>=5)');

        // 2. Verificar cercanía de hospitales
        $hospitalModel = new Hospital();
        $cercanos = $hospitalModel->listarCercanos(-34.6176500, -58.4316200);
        $this->assertTrue(count($cercanos) === 5, 'Lista de 5 hospitales cercanos calculada');
        $this->assertTrue($cercanos[0]['distancia_km'] <= $cercanos[1]['distancia_km'], 'Hospitales ordenados por distancia ascendente');

        // 3. Verificar asignación de conductor certificado con kit
        $asignacion = new AsignacionService();
        $conductor = $asignacion->asignarConductorAdaptado(-34.6176500, -58.4316200, false);
        $this->assertTrue((int) $conductor['certificacion_asistencia'] === 1, 'Conductor asignado posee certificación RCP/asistencia');
        $this->assertTrue((int) $conductor['kit_adquirido'] === 1 && (int) $conductor['vehiculo_adaptado'] === 1, 'Conductor asignado posee kit y vehículo adaptado');

        // 4. Verificar manejo de error cuando no hay conductores disponibles
        $errorCapturado = false;
        try {
            $asignacion->asignarConductorAdaptado(-34.6176500, -58.4316200, true);
        } catch (DomainExceptionWithCode $e) {
            $errorCapturado = $e->getErrorCode() === 'NO_DRIVERS_AVAILABLE' && $e->getHttpStatus() === 409;
        }
        $this->assertTrue($errorCapturado, 'Error controlado NO_DRIVERS_AVAILABLE al simular sin conductores');

        // 5. Verificar cálculo tarifario (+10% bono y cobertura PAMI 100%)
        $tarifaService = new TarifaService();
        $cotPami = $tarifaService->calcularCotizacion(2.0, 'adaptado', 'pami');
        $this->assertTrue($cotPami['bono_conductor'] > 0, 'Bono +10% calculado para categoría Adaptado');
        $this->assertTrue((float) $cotPami['monto_final_usuario'] === 0.0, 'Cobertura PAMI 100% deja monto usuario en $0');

        // 6. Ciclo completo en transacción (crear viaje -> avanzar -> SOS -> finalizar -> calificar -> limpiar)
        $this->db->beginTransaction();
        try {
            $viajeModel = new Viaje($this->db);
            $viaje = $viajeModel->crear([
                'id_usuario' => '11111111-1111-4111-8111-111111111101',
                'solicitado_por_id' => '11111111-1111-4111-8111-111111111103',
                'id_hospital' => $cercanos[0]['id'],
                'origen_direccion' => 'Av. Rivadavia 4520, Caballito',
                'origen_lat' => -34.6176500,
                'origen_lng' => -58.4316200,
                'destino_nombre' => $cercanos[0]['nombre'],
                'destino_direccion' => $cercanos[0]['direccion'],
                'destino_lat' => $cercanos[0]['lat'],
                'destino_lng' => $cercanos[0]['lng'],
                'categoria' => 'adaptado',
                'modalidad' => 'bajo_demanda',
                'es_recurrente' => 0,
                'estado' => 'en_camino',
                'id_conductor' => $conductor['id'],
                'hora_llegada_estimada' => date('Y-m-d H:i:s', time() + 900),
                'duracion_minutos' => 15,
                'distancia_km' => $cercanos[0]['distancia_km'],
                'progreso_pct' => 25,
                'metodo_pago' => 'pami',
                'tarifa_base' => $cotPami['tarifa_base'],
                'bono_conductor' => $cotPami['bono_conductor'],
                'cobertura_pct' => 100,
                'monto_final_usuario' => 0.00,
            ]);
            $this->assertTrue(!empty($viaje['id']) && !empty($viaje['token_seguimiento']), 'Viaje creado con token compartible');

            $porToken = $viajeModel->obtenerPorToken($viaje['token_seguimiento']);
            $this->assertTrue($porToken !== null && $porToken['id'] === $viaje['id'], 'Seguimiento por token familiar operativo');

            // Activar SOS
            $alertaModel = new AlertaSOS($this->db);
            $alerta = $alertaModel->crear([
                'id_viaje' => $viaje['id'],
                'id_usuario' => $viaje['id_usuario'],
                'contacto_notificado' => 'Lucas Gómez (Hijo)',
                'telefono_notificado' => '+54 9 11 5555-0192',
                'lat' => -34.6190,
                'lng' => -58.4330,
                'mensaje' => 'Prueba automatizada SOS',
            ]);
            $viajeModel->marcarSOS($viaje['id']);
            $actualizadoSos = $viajeModel->obtenerDetalle($viaje['id']);
            $this->assertTrue(!empty($alerta['id']) && (int) $actualizadoSos['sos_activado'] === 1, 'Alerta SOS registrada y reflejada en viaje');

            // Avanzar estados hasta finalizar
            $enCurso = $viajeModel->avanzarEstado($viaje['id']);
            $this->assertTrue($enCurso['estado'] === 'en_curso', 'Avance de estado en_camino -> en_curso');
            $finalizado = $viajeModel->avanzarEstado($viaje['id']);
            $this->assertTrue($finalizado['estado'] === 'finalizado' && (int) $finalizado['progreso_pct'] === 100, 'Avance de estado en_curso -> finalizado');

            // Calificación de asistencia
            $califModel = new Calificacion($this->db);
            $calif = $califModel->crearOActualizar([
                'id_viaje' => $viaje['id'],
                'id_conductor' => $conductor['id'],
                'id_usuario' => $viaje['id_usuario'],
                'puntuacion_general' => 5,
                'trato_cordial' => 1,
                'asistencia_subida_bajada' => 1,
                'uso_correcto_anclaje' => 1,
                'conduccion_suave' => 1,
                'comentario' => 'Excelente trato',
            ]);
            $viajeModel->guardarCalificacionEnViaje($viaje['id'], 5);
            $this->assertTrue(!empty($calif['id']) && (int) $calif['puntuacion_general'] === 5, 'Calificación de asistencia guardada');

            // Cancelación en otro viaje programado
            $viajeProg = $viajeModel->crear([
                'id_usuario' => '11111111-1111-4111-8111-111111111101',
                'id_hospital' => $cercanos[0]['id'],
                'origen_direccion' => 'Av. Rivadavia 4520',
                'origen_lat' => -34.6176500,
                'origen_lng' => -58.4316200,
                'destino_nombre' => $cercanos[0]['nombre'],
                'destino_direccion' => $cercanos[0]['direccion'],
                'destino_lat' => $cercanos[0]['lat'],
                'destino_lng' => $cercanos[0]['lng'],
                'categoria' => 'adaptado',
                'modalidad' => 'programado',
                'es_recurrente' => 1,
                'estado' => 'solicitado',
                'id_conductor' => $conductor['id'],
                'fecha_programada' => date('Y-m-d H:i:s', strtotime('+1 day 09:00')),
                'hora_llegada_estimada' => date('Y-m-d H:i:s', strtotime('+1 day 09:15')),
                'duracion_minutos' => 15,
                'distancia_km' => 1.2,
                'progreso_pct' => 5,
                'metodo_pago' => 'pami',
                'tarifa_base' => 4100.00,
                'bono_conductor' => 410.00,
                'cobertura_pct' => 100,
                'monto_final_usuario' => 0.00,
            ]);
            $cancelado = $viajeModel->cancelar($viajeProg['id'], 'Cambio de turno');
            $this->assertTrue($cancelado['estado'] === 'cancelado', 'Cancelación segura de viaje programado');

            // Certificación de Sofía Ruiz dentro de la transacción de prueba
            $conductorModel = new Conductor($this->db);
            $sofiaCert = $conductorModel->completarCertificacionYKit('22222222-2222-4222-8222-222222222204', [
                'curso_rcp_aprobado' => true,
                'tiene_rampa' => true,
                'tiene_anclaje_4pts' => true,
                'tiene_botiquin' => true,
                'vehiculo_adaptado' => true,
            ]);
            $this->assertTrue((int) $sofiaCert['habilitado_adaptado'] === 1, 'Certificación RCP + Kit habilita a conductor nuevo');

            $this->db->rollBack();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->failed++;
            echo "[FAIL] Excepción inesperada en transacción de prueba: {$e->getMessage()}\n";
        }

        echo "\nResumen: {$this->passed} pasaron, {$this->failed} fallaron.\n";
        exit($this->failed > 0 ? 1 : 0);
    }
}

$suite = new ApiIntegrationTest();
$suite->run();
