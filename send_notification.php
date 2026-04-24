<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';
require_once __DIR__ . '/includes/request_match_context_helper.php';
require_once __DIR__ . '/includes/direct_donation_completion_helper.php';

if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    $conn->close();
    app_redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $conn->close();
    app_redirect('find_donors.php');
}

$donorId = filter_input(INPUT_POST, 'donor_id', FILTER_VALIDATE_INT);
$requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
$redirectPath = 'find_donors.php';

if (!$requestId) {
    $requestId = request_match_context_get_request_id();
}

if ($requestId) {
    request_match_context_set_request_id($requestId);
}

request_expiry_mark_overdue_requests($conn);
direct_donation_completion_ensure_schema($conn);

if (!$donorId || !$requestId) {
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('A valid donor and request are required.'));
}

$requestSql = "
    SELECT requests.id, requests.user_id, requests.blood_group, requests.address, requests.status, users.name AS requester_name
    FROM requests
    JOIN users ON requests.user_id = users.id
    WHERE requests.id = ?
    LIMIT 1
";
$requestData = null;

if ($requestStmt = $conn->prepare($requestSql)) {
    $requestStmt->bind_param('i', $requestId);
    $requestStmt->execute();
    $requestResult = $requestStmt->get_result();
    $requestData = $requestResult instanceof mysqli_result ? $requestResult->fetch_assoc() : null;
    $requestStmt->close();
}

if ($requestData === null) {
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('The selected request could not be found.'));
}

if (($requestData['status'] ?? '') !== 'in_process') {
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('This request is no longer open for donor matching.'));
}

$donorSql = "
    SELECT donors.id, donors.user_id, donors.last_donation_date
    FROM donors
    JOIN (
        SELECT user_id, MAX(id) AS latest_donor_id
        FROM donors
        GROUP BY user_id
    ) latest_donor ON latest_donor.latest_donor_id = donors.id
    WHERE donors.id = ?
    LIMIT 1
";
$donorData = null;

if ($donorStmt = $conn->prepare($donorSql)) {
    $donorStmt->bind_param('i', $donorId);
    $donorStmt->execute();
    $donorResult = $donorStmt->get_result();
    $donorData = $donorResult instanceof mysqli_result ? $donorResult->fetch_assoc() : null;
    $donorStmt->close();
}

if ($donorData === null) {
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('The selected donor could not be found or is no longer the active donor profile for that user.'));
}

if ((int) $donorData['user_id'] === (int) $requestData['user_id']) {
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('You cannot send a donor request to the same user who created the request.'));
}

$donorUserId = (int) $donorData['user_id'];

$ninetyDaysAgo = date('Y-m-d', strtotime('-90 days'));
$lastDonationDate = trim((string) ($donorData['last_donation_date'] ?? ''));
if ($lastDonationDate !== '' && $lastDonationDate > $ninetyDaysAgo) {
    $nextEligibleDate = date('F j, Y', strtotime($lastDonationDate . ' +90 days'));
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('This donor is still in the 90-day waiting period and can donate again from ' . $nextEligibleDate . '.'));
}

$activeMatchSql = "
    SELECT id
    FROM direct_donations
    WHERE donor_user_id = ? AND status = 'got_donor'
    LIMIT 1
";
if ($activeMatchStmt = $conn->prepare($activeMatchSql)) {
    $activeMatchStmt->bind_param('i', $donorUserId);
    $activeMatchStmt->execute();
    $activeMatchStmt->store_result();

    if ($activeMatchStmt->num_rows > 0) {
        $activeMatchStmt->close();
        $conn->close();
        app_redirect($redirectPath . '?notification=error&message=' . rawurlencode('This donor already has an active matched donation waiting for completion confirmation.'));
    }

    $activeMatchStmt->close();
}

$duplicateSql = "
    SELECT id
    FROM notifications
    WHERE user_id = ? AND request_id = ? AND donor_id = ? AND type = 'request' AND is_read = 0
    LIMIT 1
";
if ($duplicateStmt = $conn->prepare($duplicateSql)) {
    $duplicateStmt->bind_param('iii', $donorUserId, $requestId, $donorId);
    $duplicateStmt->execute();
    $duplicateStmt->store_result();

    if ($duplicateStmt->num_rows > 0) {
        $duplicateStmt->close();
        $conn->close();
        app_redirect($redirectPath . '?notification=already_sent');
    }

    $duplicateStmt->close();
}

$message = sprintf(
    'Blood needed for %s near %s. Accept this request to receive the requester details.',
    $requestData['blood_group'],
    $requestData['address']
);

$insertSql = "
    INSERT INTO notifications (user_id, request_id, donor_id, message, type, is_read)
    VALUES (?, ?, ?, ?, 'request', 0)
";

if ($insertStmt = $conn->prepare($insertSql)) {
    $insertStmt->bind_param('iiis', $donorUserId, $requestId, $donorId, $message);

    if ($insertStmt->execute()) {
        $insertStmt->close();
        $conn->close();
        app_redirect($redirectPath . '?notification=success');
    }

    $errorMessage = $insertStmt->error;
    $insertStmt->close();
    $conn->close();
    app_redirect($redirectPath . '?notification=error&message=' . rawurlencode($errorMessage));
}

$errorMessage = $conn->error;
$conn->close();
app_redirect($redirectPath . '?notification=error&message=' . rawurlencode($errorMessage));
?>
