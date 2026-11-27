<?php
declare(strict_types=1);

date_default_timezone_set('America/Argentina/Buenos_Aires');

/**
 * Configuración central de Larrey NEMT ("Adaptado").
 * Define credenciales de MySQL/phpMyAdmin, textos legales de alcance no crítico
 * y reglas tarifarias / incentivos de la categoría.
 */
return [
    'app' => [
        'name' => 'MoviApp · Módulo Larrey NEMT (Adaptado)',
        'version' => '1.0.0',
        'emergency_number' => '107 / 911',
        'disclaimer' => 'Servicio exclusivo para traslados médicos NO críticos (programados o puntuales). NO reemplaza a una ambulancia ni al servicio de emergencias médicas. Ante una urgencia vital, llamá de inmediato al 107 / 911.',
        'kit_disclaimer' => 'El equipamiento del vehículo (rampa de pendiente suave, anclaje de 4 puntos y botiquín básico) y la formación del conductor en RCP/Primeros Auxilios básicos son de asistencia no médica.',
    ],
    'db' => [
        'host' => getenv('LARREY_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('LARREY_DB_PORT') ?: '3306',
        'name' => getenv('LARREY_DB_NAME') ?: 'larrey_nemt',
        'user' => getenv('LARREY_DB_USER') ?: 'root',
        'pass' => getenv('LARREY_DB_PASS') !== false ? getenv('LARREY_DB_PASS') : '',
        'charset' => 'utf8mb4',
    ],
    'tarifas' => [
        'base_adaptado' => 3200.00,
        'por_km_adaptado' => 750.00,
        'bono_conductor_pct' => 10.0, // +10% incentivo al conductor certificado con kit
        'cobertura_pagos' => [
            'pami' => 100,        // 100% cubierto por convenio PAMI
            'obra_social' => 80,  // 80% cubierto por Obra Social
            'tarjeta' => 0,
            'efectivo' => 0,
        ],
    ],
];
