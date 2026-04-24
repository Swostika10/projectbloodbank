<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
require_once __DIR__ . '/includes/mail_helper.php';
require_once __DIR__ . '/includes/request_match_context_helper.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';
include 'db_config.php';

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

$donorEmail = trim((string) ($_POST['donor_email'] ?? ''));
$patientAddress = trim((string) ($_POST['patient_address'] ?? ''));
$requiredBloodType = trim((string) ($_POST['required_blood_type'] ?? ''));
$requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);

if (!$requestId) {
    $requestId = request_match_context_get_request_id();
}

if ($requestId) {
    request_match_context_set_request_id($requestId);
}

$queryParts = [];

if ($requestId) {
    request_expiry_mark_overdue_requests($conn);

    $requestStatus = null;
    $requestStmt = $conn->prepare("
        SELECT status
        FROM requests
        WHERE id = ?
        LIMIT 1
    ");

    if ($requestStmt) {
        $requestStmt->bind_param('i', $requestId);
        $requestStmt->execute();
        $requestStmt->bind_result($requestStatus);
        $requestStmt->fetch();
        $requestStmt->close();
    }

    if ($requestStatus === null) {
        $conn->close();
        app_redirect('find_donors.php?email=error&message=' . rawurlencode('The selected blood request could not be found.'));
    }

    if ($requestStatus === 'not_completed') {
        $conn->close();
        app_redirect('find_donors.php?email=error&message=' . rawurlencode('This request has already expired, so donor outreach has been closed.'));
    }
}

$subject = 'Urgent Blood Donation Request';
$htmlBody = '
    <html>
    <body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.7;">
        <p>Dear Donor,</p>
        <p>We have a blood request that may match your profile.</p>
        <p><strong>Patient Address:</strong> ' . mail_helper_escape($patientAddress) . '</p>
        <p><strong>Required Blood Type:</strong> ' . mail_helper_escape($requiredBloodType) . '</p>
        <p>Please review your donor profile and contact the blood bank team if you are available to help.</p>
        <p>Thank you,<br>Project Blood Bank</p>
    </body>
    </html>
';

$plainTextBody = "Dear Donor,\n\n" .
    "We have a blood request that may match your profile.\n" .
    "Patient Address: " . $patientAddress . "\n" .
    "Required Blood Type: " . $requiredBloodType . "\n\n" .
    "Please review your donor profile and contact the blood bank team if you are available to help.\n\n" .
    "Thank you,\nProject Blood Bank";

$mailError = '';
$emailSent = send_application_mail($donorEmail, 'Donor', $subject, $htmlBody, $mailError, $plainTextBody);

if ($emailSent) {
    $queryParts[] = 'email=sent';
} else {
    $queryParts[] = 'email=error';
    if ($mailError !== '') {
        $queryParts[] = 'message=' . rawurlencode($mailError);
    }
}

$conn->close();
app_redirect('find_donors.php' . (!empty($queryParts) ? '?' . implode('&', $queryParts) : ''));
?>
