<?php

require_once __DIR__ . '/../geocode.php';

if (!function_exists('normalizeLocationCoordinate')) {
    function normalizeLocationCoordinate($value, $minimum, $maximum)
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        $coordinate = (float) $value;
        if ($coordinate < $minimum || $coordinate > $maximum) {
            return null;
        }

        return $coordinate;
    }
}

if (!function_exists('resolveLocationCoordinates')) {
    function resolveLocationCoordinates($address, $latitudeInput = null, $longitudeInput = null)
    {
        $address = trim((string) $address);
        $latitude = normalizeLocationCoordinate($latitudeInput, -90, 90);
        $longitude = normalizeLocationCoordinate($longitudeInput, -180, 180);

        if ($latitude !== null && $longitude !== null) {
            return [
                'latitude' => $latitude,
                'longitude' => $longitude,
            ];
        }

        if ($address === '') {
            return ['error' => 'Please enter an address or choose a point on the map.'];
        }

        return getCoordinates($address);
    }
}
