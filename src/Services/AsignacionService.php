<?php
declare(strict_types=1);

/**
 * Servicio AsignacionService
 * Selecciona automáticamente el conductor habilitado más cercano que cumpla con:
 * certificación vigente de primeros auxilios/RCP, vehículo adaptado y kit completo.
 */
class AsignacionService
{
    private Conductor $conductorModel;

    public function __construct(?Conductor $conductorModel = null)
    {
        $this->conductorModel = $conductorModel ?? new Conductor();
    }

    /**
     * Asigna un conductor certificado para la categoría Adaptado o lanza error controlado.
     */
    public function asignarConductorAdaptado(
        float $origenLat,
        float $origenLng,
        bool $simularSinConductores = false
    ): array {
        if ($simularSinConductores) {
            throw new DomainExceptionWithCode(
                'En este momento no hay conductores certificados con vehículo Adaptado disponibles en tu zona. Podés reintentar en unos minutos o programar un turno anticipado.',
                'NO_DRIVERS_AVAILABLE',
                409
            );
        }

        $candidatos = $this->conductorModel->listarHabilitadosAdaptado();
        if (empty($candidatos)) {
            throw new DomainExceptionWithCode(
                'No hay conductores con certificación vigente y kit Adaptado disponibles ahora. Intentá nuevamente o elegí modalidad Programado.',
                'NO_DRIVERS_AVAILABLE',
                409
            );
        }

        foreach ($candidatos as &$c) {
            $c['distancia_al_pasajero_km'] = Hospital::calcularDistanciaKm(
                $origenLat,
                $origenLng,
                (float) $c['lat_actual'],
                (float) $c['lng_actual']
            );
            $c['eta_llegada_origen_min'] = (int) max(3, round(($c['distancia_al_pasajero_km'] / 24.0) * 60) + 2);
        }
        unset($c);

        usort($candidatos, static function (array $a, array $b): int {
            $cmp = $a['distancia_al_pasajero_km'] <=> $b['distancia_al_pasajero_km'];
            return $cmp !== 0 ? $cmp : ($b['calificacion_promedio'] <=> $a['calificacion_promedio']);
        });

        return $candidatos[0];
    }
}
