<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/direct_donation_completion_helper.php';

if (!isset($_SESSION['user_id'])) {
    app_redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    app_redirect('profile.php?completion=error');
}

$userId = (int) $_SESSION['user_id'];
$directDonationId = filter_input(INPUT_POST, 'direct_donation_id', FILTER_VALIDATE_INT);

if (!$directDonationId || !direct_donation_completion_ensure_schema($conn)) {
    $conn->close();
    app_redirect('profile.php?completion=error');
}

$conn->begin_transaction();

try {
    $matchSql = "
        SELECT
            direct_donations.id,
            direct_donations.request_id,
            direct_donations.donor_user_id,
            direct_donations.recipient_user_id,
            direct_donations.donor_completion_confirmed,
            direct_donations.recipient_completion_confirmed,
            direct_donations.status AS match_status,
            requests.status AS request_status
        FROM direct_donations
        JOIN requests ON direct_donations.request_id = requests.id
        WHERE direct_donations.id = ?
        LIMIT 1
        FOR UPDATE
    ";

    $match = null;
    if ($matchStmt = $conn->prepare($matchSql)) {
        $matchStmt->bind_param('i', $directDonationId);
        $matchStmt->execute();
        $matchResult = $matchStmt->get_result();
        $match = $matchResult instanceof mysqli_result ? $matchResult->fetch_assoc() : null;
        $matchStmt->close();
    }

    if ($match === null) {
        throw new RuntimeException('Match not found.');
    }

    $isDonor = (int) $match['donor_user_id'] === $userId;
    $isRecipient = (int) $match['recipient_user_id'] === $userId;

    if (!$isDonor && !$isRecipient) {
        throw new RuntimeException('User is not part of this match.');
    }

    if (($match['match_status'] ?? '') === 'completed' || ($match['request_status'] ?? '') === 'completed') {
        $conn->commit();
        $conn->close();
        app_redirect('profile.php?completion=already_completed');
    }

    if (($match['match_status'] ?? '') !== 'got_donor' || ($match['request_status'] ?? '') !== 'got_donor') {
        throw new RuntimeException('This match is not ready for completion confirmation.');
    }

    $updateColumn = $isDonor ? 'donor_completion_confirmed' : 'recipient_completion_confirmed';
    $updateSql = "UPDATE direct_donations SET {$updateColumn} = 1 WHERE id = ?";
    $updateStmt = $conn->prepare($updateSql);
    if ($updateStmt === false) {
        throw new RuntimeException('Unable to prepare confirmation update.');
    }
    $updateStmt->bind_param('i', $directDonationId);
    if (!$updateStmt->execute()) {
        $updateStmt->close();
        throw new RuntimeException('Unable to save confirmation.');
    }
    $updateStmt->close();

    $checkSql = "
        SELECT donor_completion_confirmed, recipient_completion_confirmed, request_id
        FROM direct_donations
        WHERE id = ?
        LIMIT 1
    ";
    $checkStmt = $conn->prepare($checkSql);
    if ($checkStmt === false) {
        throw new RuntimeException('Unable to check confirmation status.');
    }

    $checkStmt->bind_param('i', $directDonationId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $updatedMatch = $checkResult instanceof mysqli_result ? $checkResult->fetch_assoc() : null;
    $checkStmt->close();

    if ($updatedMatch === null) {
        throw new RuntimeException('Unable to load updated match.');
    }

    $bothConfirmed = (int) $updatedMatch['donor_completion_confirmed'] === 1
        && (int) $updatedMatch['recipient_completion_confirmed'] === 1;

    if ($bothConfirmed) {
        $completeMatchSql = "
            UPDATE direct_donations
            SET status = 'completed', completed_at = NOW()
            WHERE id = ? AND status = 'got_donor'
        ";
        $completeMatchStmt = $conn->prepare($completeMatchSql);
        if ($completeMatchStmt === false) {
            throw new RuntimeException('Unable to prepare match completion.');
        }
        $completeMatchStmt->bind_param('i', $directDonationId);
        if (!$completeMatchStmt->execute()) {
            $completeMatchStmt->close();
            throw new RuntimeException('Unable to complete match.');
        }
        $completeMatchStmt->close();

        $requestId = (int) $updatedMatch['request_id'];
        $completeRequestSql = "UPDATE requests SET status = 'completed' WHERE id = ? AND status = 'got_donor'";
        $completeRequestStmt = $conn->prepare($completeRequestSql);
        if ($completeRequestStmt === false) {
            throw new RuntimeException('Unable to prepare request completion.');
        }
        $completeRequestStmt->bind_param('i', $requestId);
        if (!$completeRequestStmt->execute()) {
            $completeRequestStmt->close();
            throw new RuntimeException('Unable to complete request.');
        }
        $completeRequestStmt->close();

        $donorUserId = (int) $match['donor_user_id'];
        $updateDonorSql = "UPDATE donors SET last_donation_date = CURDATE() WHERE user_id = ?";
        $updateDonorStmt = $conn->prepare($updateDonorSql);
        if ($updateDonorStmt === false) {
            throw new RuntimeException('Unable to prepare donor donation-date update.');
        }
        $updateDonorStmt->bind_param('i', $donorUserId);
        if (!$updateDonorStmt->execute()) {
            $updateDonorStmt->close();
            throw new RuntimeException('Unable to update donor donation date.');
        }
        $updateDonorStmt->close();
    }

    $conn->commit();
    $conn->close();
    app_redirect('profile.php?completion=' . ($bothConfirmed ? 'completed' : 'confirmed'));
} catch (Throwable $throwable) {
    $conn->rollback();
    $conn->close();
    app_redirect('profile.php?completion=error');
}
