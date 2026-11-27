<?php
declare(strict_types=1);

/**
 * Front Controller de la API REST de Larrey NEMT.
 * Despacha ?route=... hacia los controladores y métodos OOP.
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

require_once __DIR__ . '/../src/Controllers/AppController.php';
require_once __DIR__ . '/../src/Controllers/HospitalController.php';
require_once __DIR__ . '/../src/Controllers/ViajeController.php';
require_once __DIR__ . '/../src/Controllers/SOSController.php';
require_once __DIR__ . '/../src/Controllers/FamiliarController.php';
require_once __DIR__ . '/../src/Controllers/ConductorController.php';
require_once __DIR__ . '/../src/Controllers/CalificacionController.php';
require_once __DIR__ . '/../src/Controllers/UsuarioController.php';

$router = new Router();

// Rutas generales y perfil
$router->add('GET', '/health', AppController::class, 'health');
$router->add('GET', '/bootstrap', AppController::class, 'bootstrap');
$router->add('POST', '/usuarios/preferencias', AppController::class, 'actualizarPreferencias');

// CRUD Usuarios
$router->add('GET', '/usuarios', UsuarioController::class, 'listar');
$router->add('POST', '/usuarios', UsuarioController::class, 'crear');

// Hospitales
$router->add('GET', '/hospitales', HospitalController::class, 'listar');
$router->add('POST', '/hospitales', HospitalController::class, 'crear');
$router->add('GET', '/hospitales/cercanos', HospitalController::class, 'cercanos');

// Flujo de viajes
$router->add('GET', '/viajes', ViajeController::class, 'listar');
$router->add('POST', '/viajes', ViajeController::class, 'crearSimple');
$router->add('POST', '/viajes/cotizar', ViajeController::class, 'cotizar');
$router->add('POST', '/viajes/crear', ViajeController::class, 'crear');
$router->add('POST', '/viajes/avanzar', ViajeController::class, 'avanzar');
$router->add('POST', '/viajes/cancelar', ViajeController::class, 'cancelar');
$router->add('GET', '/viajes/historial', ViajeController::class, 'historial');
$router->add('GET', '/viajes/seguimiento', ViajeController::class, 'seguimiento');

// Botón SOS
$router->add('GET', '/sos', SOSController::class, 'listar');
$router->add('POST', '/sos', SOSController::class, 'crearSimple');
$router->add('POST', '/sos/activar', SOSController::class, 'activar');
$router->add('POST', '/sos/atender', SOSController::class, 'atender');

// Modo Familiar
$router->add('GET', '/familiar/resumen', FamiliarController::class, 'resumen');
$router->add('POST', '/familiar/turnos/desactivar', FamiliarController::class, 'desactivarTurno');

// Portal Conductor (Certificación + Kit +10%)
$router->add('GET', '/conductores', ConductorController::class, 'listar');
$router->add('POST', '/conductores', ConductorController::class, 'crear');
$router->add('POST', '/conductores/certificar', ConductorController::class, 'certificar');
$router->add('POST', '/conductores/disponibilidad', ConductorController::class, 'disponibilidad');

// Calificaciones enfocadas en trato y asistencia
$router->add('POST', '/calificaciones', CalificacionController::class, 'enviar');

$route = (string) ($_GET['route'] ?? '/health');
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

$router->dispatch($method, $route);
