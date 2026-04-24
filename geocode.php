<?php

require_once __DIR__ . '/includes/geocoding_config.php';

if (!function_exists('getGeocodingApiKey')) {
    function getGeocodingApiKey($override = null)
    {
        $override = trim((string) $override);
        if ($override !== '') {
            return $override;
        }

        $candidates = [
            getenv('OPENCAGE_API_KEY'),
            $_ENV['OPENCAGE_API_KEY'] ?? null,
            $_SERVER['OPENCAGE_API_KEY'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        if (defined('OPENCAGE_API_KEY')) {
            $configuredKey = trim((string) OPENCAGE_API_KEY);
            if ($configuredKey !== '') {
                return $configuredKey;
            }
        }

        return null;
    }
}

if (!function_exists('getCoordinates')) {
    function getCoordinates($address, $apiKey = null)
    {
        $address = trim((string) $address);
        if ($address === '') {
            return ['error' => 'Please provide an address for geocoding.'];
        }

        $apiKey = getGeocodingApiKey($apiKey);
        if ($apiKey === null) {
            return ['error' => 'Geocoding API key is not configured. Add it in includes/geocoding_config.php or set OPENCAGE_API_KEY.'];
        }

        $url = 'https://api.opencagedata.com/geocode/v1/json?q=' . urlencode($address)
            . '&key=' . urlencode($apiKey)
            . '&limit=1&no_annotations=1';

        $response = geocodingRequest($url);
        if (isset($response['error'])) {
            return ['error' => $response['error']];
        }

        $data = $response['data'];
        $statusCode = (int) ($data['status']['code'] ?? $response['status_code'] ?? 0);

        if ($statusCode !== 200) {
            $statusMessage = trim((string) ($data['status']['message'] ?? 'Unexpected geocoding error.'));

            if ($statusCode === 401) {
                return ['error' => 'Geocoding error: invalid OpenCage API key. Update includes/geocoding_config.php or OPENCAGE_API_KEY.'];
            }

            return ['error' => 'Geocoding error: ' . $statusMessage];
        }

        if (
            !isset($data['results'][0]['geometry'])
            || !array_key_exists('lat', $data['results'][0]['geometry'])
            || !array_key_exists('lng', $data['results'][0]['geometry'])
        ) {
            return ['error' => 'No results found for the provided address.'];
        }

        return [
            'latitude' => (float) $data['results'][0]['geometry']['lat'],
            'longitude' => (float) $data['results'][0]['geometry']['lng'],
        ];
    }
}

if (!function_exists('geocodingRequest')) {
    function geocodingRequest($url)
    {
        if (function_exists('curl_init')) {
            return geocodingRequestWithCurl($url);
        }

        return geocodingRequestWithStreams($url);
    }
}

if (!function_exists('geocodingRequestWithCurl')) {
    function geocodingRequestWithCurl($url)
    {
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: ProjectBloodBank/1.0',
            ],
        ]);

        $rawResponse = curl_exec($ch);

        if ($rawResponse === false) {
            $errorMessage = curl_error($ch);
            curl_close($ch);

            return ['error' => 'Unable to reach the geocoding service: ' . $errorMessage];
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return geocodingDecodeResponse($rawResponse, $statusCode);
    }
}

if (!function_exists('geocodingRequestWithStreams')) {
    function geocodingRequestWithStreams($url)
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 15,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nUser-Agent: ProjectBloodBank/1.0\r\n",
            ],
        ]);

        $rawResponse = @file_get_contents($url, false, $context);
        if ($rawResponse === false) {
            $lastError = error_get_last();
            $message = $lastError['message'] ?? 'Unknown connection error.';

            return ['error' => 'Unable to reach the geocoding service: ' . $message];
        }

        $statusCode = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
            $statusCode = (int) $matches[1];
        }

        return geocodingDecodeResponse($rawResponse, $statusCode);
    }
}

if (!function_exists('geocodingDecodeResponse')) {
    function geocodingDecodeResponse($rawResponse, $statusCode)
    {
        $data = json_decode($rawResponse, true);

        if (!is_array($data)) {
            return ['error' => 'Invalid response received from the geocoding service.'];
        }

        return [
            'data' => $data,
            'status_code' => (int) $statusCode,
        ];
    }
}
