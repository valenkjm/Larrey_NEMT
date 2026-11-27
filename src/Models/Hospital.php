<?php
declare(strict_types=1);

/**
 * Clase Hospital
 * Administra los centros de salud cercanos geolocalizados y cálculo de distancias.
 */
class Hospital extends Model
{
    protected string $table = 'hospitales';

    /**
     * Fórmula de Haversine para calcular distancia en kilómetros entre dos coordenadas.
     */
    public static function calcularDistanciaKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return round($earthRadiusKm * $c, 2);
    }

    /**
     * Devuelve hospitales ordenados por cercanía desde el origen dado, con ETA estimado.
     */
    public function listarCercanos(float $origenLat, float $origenLng): array
    {
        $hospitales = $this->findAll('nombre ASC');
        foreach ($hospitales as &$h) {
            $dist = self::calcularDistanciaKm(
                $origenLat,
                $origenLng,
                (float) $h['lat'],
                (float) $h['lng']
            );
            // Velocidad urbana asistida promedio ~22 km/h + 4 min de abordaje seguro
            $etaMin = (int) max(8, round(($dist / 22.0) * 60) + 4);
            $h['distancia_km'] = $dist;
            $h['eta_estimado_min'] = $etaMin;
        }
        unset($h);

        usort($hospitales, static fn(array $a, array $b): int => $a['distancia_km'] <=> $b['distancia_km']);
        return $hospitales;
    }
}
