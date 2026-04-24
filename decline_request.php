<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';

if (!isset($_SESSION['user_id'])) {
    app_redirect('login.php');
}

if (!function_exists('decline_request_insert_notification')) {
    function decline_request_insert_notification($conn, $userId, $requestId, $donorId, $message, $type = 'info', $isRead = 0)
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

$contextSql = "
    SELECT
        n.id,
        n.request_id,
        n.donor_id,
        r.user_id AS requester_user_id,
        r.blood_group,
        r.status AS request_status,
        requester.name AS requester_name,
        d.user_id AS donor_user_id,
        donor_user.name AS donor_name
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

$requestId = (int) $context['request_id'];
$donorId = (int) $context['donor_id'];
$requesterUserId = (int) $context['requester_user_id'];
$donorUserId = (int) $context['donor_user_id'];

if (($context['request_status'] ?? '') !== 'in_process') {
    $closedMessage = ($context['request_status'] ?? '') === 'not_completed'
        ? 'This request has expired, so no action was needed.'
        : 'This request is already closed, so no action was needed.';

    $closeStmt = $conn->prepare("
        UPDATE notifications
        SET type = 'info', is_read = 1, message = ?
        WHERE id = ? AND user_id = ?
    ");
    if ($closeStmt) {
        $closeStmt->bind_param('sii', $closedMessage, $notificationId, $userId);
        $closeStmt->execute();
        $closeStmt->close();
    }

    $conn->close();
    app_redirect('profile.php?notification=already_matched');
}

$donorDeclinedMessage = sprintf(
    'You declined request #%d. No requester details were shared.',
    $requestId
);
$requesterMessage = sprintf(
    'A donor declined request #%d for %s blood. We will keep looking for another match.',
    $requestId,
    $context['blood_group']
);
$adminMessage = sprintf(
    'Donor %s declined request #%d from %s.',
    $context['donor_name'],
    $requestId,
    $context['requester_name']
);

$updateSql = "
    UPDATE notifications
    SET type = 'rejected', is_read = 1, message = ?
    WHERE id = ? AND user_id = ? AND type = 'request'
";

$conn->begin_transaction();

try {
    $updateStmt = $conn->prepare($updateSql);
    if ($updateStmt === false) {
        throw new RuntimeException('Unable to update donor notification.');
    }

    $updateStmt->bind_param('sii', $donorDeclinedMessage, $notificationId, $userId);
    if (!$updateStmt->execute()) {
        $updateStmt->close();
        throw new RuntimeException('Unable to update donor notification.');
    }
    $updateStmt->close();

    if (!decline_request_insert_notification($conn, $requesterUserId, $requestId, $donorId, $requesterMessage, 'rejected', 0)) {
        throw new RuntimeException('Unable to notify requester.');
    }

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

            if (!decline_request_insert_notification($conn, $adminId, $requestId, $donorId, $adminMessage, 'info', 0)) {
                throw new RuntimeException('Unable to notify admin.');
            }
        }
    }

    $conn->commit();
} catch (Throwable $throwable) {
    $conn->rollback();
    $conn->close();
    app_redirect('profile.php?notification=error');
}

$conn->close();
app_redirect('profile.php?notification=declined');
?>
