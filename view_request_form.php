<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/request_form_helper.php';

if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    http_response_code(403);
    echo 'Only admin users can open uploaded requisition forms.';
    exit();
}

if (!request_form_ensure_schema($conn)) {
    http_response_code(500);
    echo 'Unable to prepare requisition form access.';
    exit();
}

$requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
if (!$requestId) {
    http_response_code(400);
    echo 'A valid request form submission is required.';
    exit();
}

$stmt = $conn->prepare("
    SELECT requisition_form_path, requisition_form_name
    FROM requests
    WHERE id = ?
    LIMIT 1
");

if ($stmt === false) {
    http_response_code(500);
    echo 'Unable to load the requisition form.';
    exit();
}

$stmt->bind_param('i', $requestId);
$stmt->execute();
$result = $stmt->get_result();
$requestRow = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
$stmt->close();
$conn->close();

if ($requestRow === null || trim((string) ($requestRow['requisition_form_path'] ?? '')) === '') {
    http_response_code(404);
    echo 'No requisition form was found for this request.';
    exit();
}

$absolutePath = request_form_resolve_absolute_path($requestRow['requisition_form_path']);
if ($absolutePath === null || !is_file($absolutePath)) {
    http_response_code(404);
    echo 'The requisition form file is missing from storage.';
    exit();
}

$downloadName = request_form_display_name($requestRow['requisition_form_name'] ?? '');
if ($downloadName === '') {
    $downloadName = basename($absolutePath);
}

$mimeType = request_form_detect_mime_type($absolutePath);
$fileSize = filesize($absolutePath);

header('Content-Type: ' . $mimeType);
header('Content-Disposition: inline; filename="' . str_replace('"', '', $downloadName) . '"');
header('X-Content-Type-Options: nosniff');
if ($fileSize !== false) {
    header('Content-Length: ' . (string) $fileSize);
}

readfile($absolutePath);
exit();
