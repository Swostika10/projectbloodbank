<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
require_once __DIR__ . '/includes/mail_helper.php';
include 'db_config.php';
require_once __DIR__ . '/includes/direct_donation_completion_helper.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';

if (!isset($_SESSION['user_id'])) {
    app_redirect('login.php');
}

if (!function_exists('accept_request_pick_email')) {
    function accept_request_pick_email($primary, $fallback = '')
    {
        $primary = trim((string) $primary);
        if ($primary !== '' && filter_var($primary, FILTER_VALIDATE_EMAIL)) {
            return $primary;
        }

        $fallback = trim((string) $fallback);
        if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
            return $fallback;
        }

        return '';
    }
}

if (!function_exists('accept_request_format_date')) {
    function accept_request_format_date($value, $fallback = 'Not provided')
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('F j, Y', $timestamp) : $value;
    }
}

if (!function_exists('accept_request_insert_notification')) {
    function accept_request_insert_notification($conn, $userId, $requestId, $donorId, $message, $type = 'info', $isRead = 0)
    {
        $sql = "
            INSERT INTO notifications (user_id, request_id, donor_id, message, type, is_read)
            VALUES (?, ?, ?, ?, ?, ?)
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            return false;
        }

        $stmt->bind_param('iiissi', $userId, $requestId, $donorId, $message, $type, $isRead);
        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }
}

$notificationId = filter_input(INPUT_GET, 'notification_id', FILTER_VALIDATE_INT);
$userId = (int) $_SESSION['user_id'];

if (!$notificationId) {
    $conn->close();
    app_redirect('profile.php');
}

request_expiry_mark_overdue_requests($conn);
direct_donation_completion_ensure_schema($conn);

$contextSql = "
    SELECT
        n.id,
        n.request_id,
        n.donor_id,
        r.user_id AS requester_user_id,
        r.blood_group AS request_blood_group,
        r.contact AS requester_contact,
        r.address AS requester_address,
        r.email AS requester_request_email,
        r.required_date,
        r.status AS request_status,
        requester.name AS requester_name,
        requester.email AS requester_user_email,
        d.user_id AS donor_user_id,
        d.blood_group AS donor_blood_group,
        d.contact AS donor_contact,
        d.address AS donor_address,
        d.email AS donor_record_email,
        d.last_donation_date,
        donor_user.name AS donor_name,
        donor_user.email AS donor_user_email
    FROM notifications n
    JOIN requests r ON n.request_id = r.id
    JOIN users requester ON r.user_id = requester.id
    JOIN donors d ON n.donor_id = d.id
    JOIN users donor_user ON d.user_id = donor_user.id
    WHERE n.id = ? AND n.user_id = ? AND n.type = 'request'
    LIMIT 1
";

$context = null;
if ($contextStmt = $conn->prepare($contextSql)) {
    $contextStmt->bind_param('ii', $notificationId, $userId);
    $contextStmt->execute();
    $contextResult = $contextStmt->get_result();
    $context = $contextResult instanceof mysqli_result ? $contextResult->fetch_assoc() : null;
    $contextStmt->close();
}

if ($context === null) {
    $conn->close();
    app_redirect('profile.php?notification=error');
}

if (($context['request_status'] ?? '') !== 'in_process') {
    $closedRequestMessage = ($context['request_status'] ?? '') === 'not_completed'
        ? 'This request has expired, so it is no longer open for donor matching.'
        : 'This request has already been matched with another donor.';

    $closeStmt = $conn->prepare("
        UPDATE notifications
        SET type = 'info', is_read = 1, message = ?
        WHERE id = ? AND user_id = ?
    ");
    if ($closeStmt) {
        $closeStmt->bind_param('sii', $closedRequestMessage, $notificationId, $userId);
        $closeStmt->execute();
        $closeStmt->close();
    }

    $conn->close();
    app_redirect('profile.php?notification=already_matched');
}

$requestId = (int) $context['request_id'];
$donorId = (int) $context['donor_id'];
$requesterUserId = (int) $context['requester_user_id'];
$donorUserId = (int) $context['donor_user_id'];
$requesterEmail = accept_request_pick_email($context['requester_request_email'], $context['requester_user_email']);
$donorEmail = accept_request_pick_email($context['donor_record_email'], $context['donor_user_email']);

$donorLastDonationDate = trim((string) ($context['last_donation_date'] ?? ''));
$ninetyDaysAgo = date('Y-m-d', strtotime('-90 days'));
if ($donorLastDonationDate !== '' && $donorLastDonationDate > $ninetyDaysAgo) {
    $nextEligibleDate = accept_request_format_date(date('Y-m-d', strtotime($donorLastDonationDate . ' +90 days')));
    $waitingMessage = 'You are still in the 90-day waiting period after your last completed donation. You can donate again from ' . $nextEligibleDate . '.';
    $closeStmt = $conn->prepare("
        UPDATE notifications
        SET type = 'info', is_read = 1, message = ?
        WHERE id = ? AND user_id = ?
    ");
    if ($closeStmt) {
        $closeStmt->bind_param('sii', $waitingMessage, $notificationId, $userId);
        $closeStmt->execute();
        $closeStmt->close();
    }

    $conn->close();
    app_redirect('profile.php?notification=donor_waiting');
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
        $activeMatchMessage = 'You already have an active matched donation waiting for completion confirmation.';
        $closeStmt = $conn->prepare("
            UPDATE notifications
            SET type = 'info', is_read = 1, message = ?
            WHERE id = ? AND user_id = ?
        ");
        if ($closeStmt) {
            $closeStmt->bind_param('sii', $activeMatchMessage, $notificationId, $userId);
            $closeStmt->execute();
            $closeStmt->close();
        }

        $conn->close();
        app_redirect('profile.php?notification=donor_active_match');
    }

    $activeMatchStmt->close();
}

$donorNotificationMessage = sprintf(
    'You accepted request #%d. Requester: %s, Contact: %s, Email: %s, Address: %s, Needed by: %s.',
    $requestId,
    $context['requester_name'],
    $context['requester_contact'],
    $requesterEmail !== '' ? $requesterEmail : 'Not provided',
    $context['requester_address'],
    accept_request_format_date($context['required_date'])
);

$requesterNotificationMessage = sprintf(
    'Donor confirmed for request #%d. Donor: %s, Blood Group: %s, Contact: %s, Email: %s, Address: %s, Last Donation: %s.',
    $requestId,
    $context['donor_name'],
    $context['donor_blood_group'],
    $context['donor_contact'],
    $donorEmail !== '' ? $donorEmail : 'Not provided',
    $context['donor_address'],
    accept_request_format_date($context['last_donation_date'])
);

$adminMessage = sprintf(
    'Donor %s accepted request #%d for %s. Requester: %s.',
    $context['donor_name'],
    $requestId,
    $context['request_blood_group'],
    $context['requester_name']
);

$requestUpdateSql = "UPDATE requests SET status = 'got_donor' WHERE id = ? AND status = 'in_process'";
$notificationUpdateSql = "
    UPDATE notifications
    SET type = 'approved', is_read = 1, message = ?
    WHERE id = ? AND user_id = ? AND type = 'request'
";
$directDonationSql = "
    INSERT INTO direct_donations (
        request_id,
        donor_user_id,
        recipient_user_id,
        donor_confirmed,
        recipient_confirmed,
        donor_completion_confirmed,
        recipient_completion_confirmed,
        status
    )
    VALUES (?, ?, ?, 1, 0, 0, 0, 'got_donor')
    ON DUPLICATE KEY UPDATE
        donor_user_id = VALUES(donor_user_id),
        recipient_user_id = VALUES(recipient_user_id),
        donor_confirmed = 1,
        donor_completion_confirmed = 0,
        recipient_completion_confirmed = 0,
        status = 'got_donor',
        completed_at = NULL,
        updated_at = CURRENT_TIMESTAMP
";

$dbSucceeded = false;
$mailWarnings = [];

$conn->begin_transaction();

try {
    $requestUpdateStmt = $conn->prepare($requestUpdateSql);
    if ($requestUpdateStmt === false) {
        throw new RuntimeException('Unable to prepare request update.');
    }

    $requestUpdateStmt->bind_param('i', $requestId);
    if (!$requestUpdateStmt->execute()) {
        $requestUpdateStmt->close();
        throw new RuntimeException('Unable to update request status.');
    }

    if ($requestUpdateStmt->affected_rows !== 1) {
        $requestUpdateStmt->close();
        throw new RuntimeException('Request already matched.');
    }
    $requestUpdateStmt->close();

    $notificationUpdateStmt = $conn->prepare($notificationUpdateSql);
    if ($notificationUpdateStmt === false) {
        throw new RuntimeException('Unable to prepare notification update.');
    }

    $notificationUpdateStmt->bind_param('sii', $donorNotificationMessage, $notificationId, $userId);
    if (!$notificationUpdateStmt->execute()) {
        $notificationUpdateStmt->close();
        throw new RuntimeException('Unable to update donor notification.');
    }
    $notificationUpdateStmt->close();

    $directDonationStmt = $conn->prepare($directDonationSql);
    if ($directDonationStmt === false) {
        throw new RuntimeException('Unable to prepare donation match.');
    }

    $directDonationStmt->bind_param('iii', $requestId, $donorUserId, $requesterUserId);
    if (!$directDonationStmt->execute()) {
        $directDonationStmt->close();
        throw new RuntimeException('Unable to save the donor match.');
    }
    $directDonationStmt->close();

    if (!accept_request_insert_notification($conn, $requesterUserId, $requestId, $donorId, $requesterNotificationMessage, 'approved', 0)) {
        throw new RuntimeException('Unable to notify the requester.');
    }

    $adminIds = [];
    $adminResult = $conn->query("
        SELECT id
        FROM users
        WHERE role = 'admin'
    ");
    if ($adminResult instanceof mysqli_result) {
        while ($adminRow = $adminResult->fetch_assoc()) {
            $adminId = (int) $adminRow['id'];
            if ($adminId === $requesterUserId || $adminId === $donorUserId) {
                continue;
            }
            $adminIds[] = $adminId;
        }
    }

    foreach ($adminIds as $adminId) {
        if (!accept_request_insert_notification($conn, $adminId, $requestId, $donorId, $adminMessage, 'info', 0)) {
            throw new RuntimeException('Unable to notify an admin user.');
        }
    }

    $conn->commit();
    $dbSucceeded = true;
} catch (Throwable $throwable) {
    $conn->rollback();

    if ($throwable->getMessage() === 'Request already matched.') {
        $alreadyMatchedMessage = 'This request has already been matched with another donor.';
        $closeStmt = $conn->prepare("
            UPDATE notifications
            SET type = 'info', is_read = 1, message = ?
            WHERE id = ? AND user_id = ?
        ");
        if ($closeStmt) {
            $closeStmt->bind_param('sii', $alreadyMatchedMessage, $notificationId, $userId);
            $closeStmt->execute();
            $closeStmt->close();
        }

        $conn->close();
        app_redirect('profile.php?notification=already_matched');
    }

    $conn->close();
    app_redirect('profile.php?notification=error');
}

if ($dbSucceeded) {
    $requesterSubject = 'Blood Request Confirmed: Donor Details Shared';
    $requesterHtml = '
        <html>
        <body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.7;">
            <p>Dear ' . mail_helper_escape($context['requester_name']) . ',</p>
            <p>Your blood request #' . mail_helper_escape((string) $requestId) . ' has been accepted by a donor.</p>
            <p><strong>Donor Name:</strong> ' . mail_helper_escape($context['donor_name']) . '</p>
            <p><strong>Blood Group:</strong> ' . mail_helper_escape($context['donor_blood_group']) . '</p>
            <p><strong>Contact:</strong> ' . mail_helper_escape($context['donor_contact']) . '</p>
            <p><strong>Email:</strong> ' . mail_helper_escape($donorEmail !== '' ? $donorEmail : 'Not provided') . '</p>
            <p><strong>Address:</strong> ' . mail_helper_escape($context['donor_address']) . '</p>
            <p><strong>Last Donation Date:</strong> ' . mail_helper_escape(accept_request_format_date($context['last_donation_date'])) . '</p>
            <p>Please coordinate directly and confirm the next steps safely.</p>
            <p>Thank you,<br>Project Blood Bank</p>
        </body>
        </html>
    ';
    $requesterText = "Dear {$context['requester_name']},\n\n" .
        "Your blood request #{$requestId} has been accepted by a donor.\n" .
        "Donor Name: {$context['donor_name']}\n" .
        "Blood Group: {$context['donor_blood_group']}\n" .
        "Contact: {$context['donor_contact']}\n" .
        'Email: ' . ($donorEmail !== '' ? $donorEmail : 'Not provided') . "\n" .
        "Address: {$context['donor_address']}\n" .
        'Last Donation Date: ' . accept_request_format_date($context['last_donation_date']) . "\n\n" .
        "Please coordinate directly and confirm the next steps safely.\n\n" .
        "Thank you,\nProject Blood Bank";

    if (!send_application_mail($requesterEmail, $context['requester_name'], $requesterSubject, $requesterHtml, $requesterMailError, $requesterText)) {
        $mailWarnings[] = $requesterMailError ?: 'Requester email could not be sent.';
    }

    $donorSubject = 'Blood Donation Match Confirmed: Requester Details Shared';
    $donorHtml = '
        <html>
        <body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.7;">
            <p>Dear ' . mail_helper_escape($context['donor_name']) . ',</p>
            <p>You accepted blood request #' . mail_helper_escape((string) $requestId) . '. The requester details are below.</p>
            <p><strong>Requester Name:</strong> ' . mail_helper_escape($context['requester_name']) . '</p>
            <p><strong>Required Blood Group:</strong> ' . mail_helper_escape($context['request_blood_group']) . '</p>
            <p><strong>Contact:</strong> ' . mail_helper_escape($context['requester_contact']) . '</p>
            <p><strong>Email:</strong> ' . mail_helper_escape($requesterEmail !== '' ? $requesterEmail : 'Not provided') . '</p>
            <p><strong>Address:</strong> ' . mail_helper_escape($context['requester_address']) . '</p>
            <p><strong>Required Date:</strong> ' . mail_helper_escape(accept_request_format_date($context['required_date'])) . '</p>
            <p>Please coordinate directly with the requester and proceed safely.</p>
            <p>Thank you,<br>Project Blood Bank</p>
        </body>
        </html>
    ';
    $donorText = "Dear {$context['donor_name']},\n\n" .
        "You accepted blood request #{$requestId}. The requester details are below.\n" .
        "Requester Name: {$context['requester_name']}\n" .
        "Required Blood Group: {$context['request_blood_group']}\n" .
        "Contact: {$context['requester_contact']}\n" .
        'Email: ' . ($requesterEmail !== '' ? $requesterEmail : 'Not provided') . "\n" .
        "Address: {$context['requester_address']}\n" .
        'Required Date: ' . accept_request_format_date($context['required_date']) . "\n\n" .
        "Please coordinate directly with the requester and proceed safely.\n\n" .
        "Thank you,\nProject Blood Bank";

    if (!send_application_mail($donorEmail, $context['donor_name'], $donorSubject, $donorHtml, $donorMailError, $donorText)) {
        $mailWarnings[] = $donorMailError ?: 'Donor email could not be sent.';
    }
}

$conn->close();

if (!empty($mailWarnings)) {
    app_redirect('profile.php?notification=accepted_mail_warning');
}

app_redirect('profile.php?notification=accepted');
?>
