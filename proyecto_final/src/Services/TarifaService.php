<?php
declare(strict_types=1);

/**
 * Servicio TarifaService
 * Calcula el costo estimado, el incentivo +10% del conductor certificado
 * y la cobertura de Obra Social / PAMI.
 */
class TarifaService
{
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? require __DIR__ . '/../../config/app_config.php';
    }

    public function calcularCotizacion(float $distanciaKm, string $categoria, string $metodoPago): array
    {
        $tarifas = $this->config['tarifas'];
        $multiplicadorCategoria = match ($categoria) {
            'moto' => 0.55,
            'autox' => 0.85,
            'confort' => 1.15,
            default => 1.00, // adaptado
        };

        $tarifaBase = round(
            ($tarifas['base_adaptado'] + ($distanciaKm * $tarifas['por_km_adaptado'])) * $multiplicadorCategoria,
            2
        );

        $bonoConductor = $categoria === 'adaptado'
            ? round($tarifaBase * ($tarifas['bono_conductor_pct'] / 100), 2)
            : 0.00;

        $totalBruto = round($tarifaBase + $bonoConductor, 2);
        $coberturaPct = (int) ($tarifas['cobertura_pagos'][$metodoPago] ?? 0);
        $montoFinalUsuario = round($totalBruto * (1 - ($coberturaPct / 100)), 2);

        return [
            'distancia_km' => $distanciaKm,
            'tarifa_base' => $tarifaBase,
            'bono_conductor' => $bonoConductor,
            'total_bruto' => $totalBruto,
            'metodo_pago' => $metodoPago,
            'cobertura_pct' => $coberturaPct,
            'monto_final_usuario' => $montoFinalUsuario,
        ];
    }
}
