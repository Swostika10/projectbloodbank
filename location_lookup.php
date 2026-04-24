<?php

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/includes/location_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Only GET requests are allowed.',
    ]);
    exit;
}

$address = trim((string) ($_GET['address'] ?? ''));
if ($address === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error' => 'Please enter an address to locate on the map.',
    ]);
    exit;
}

$coordinates = getCoordinates($address);
if (isset($coordinates['error'])) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error' => $coordinates['error'],
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'latitude' => $coordinates['latitude'],
    'longitude' => $coordinates['longitude'],
]);
