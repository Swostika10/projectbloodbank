<?php

require_once __DIR__ . '/request_form_helper.php';
require_once __DIR__ . '/mail_helper.php';

if (!function_exists('request_expiry_pick_email')) {
    function request_expiry_pick_email($primary, $fallback = '')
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

if (!function_exists('request_expiry_ensure_schema')) {
    function request_expiry_ensure_schema($conn)
    {
        static $ensured = false;

        if ($ensured) {
            return true;
        }

        if (!request_form_ensure_schema($conn)) {
            return false;
        }

        $sql = "
            CREATE TABLE IF NOT EXISTS expired_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                user_id INT NOT NULL,
                blood_group VARCHAR(5) NOT NULL,
                contact VARCHAR(30) NOT NULL,
                address VARCHAR(255) NOT NULL,
                email VARCHAR(120) DEFAULT NULL,
                required_date DATE NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'expired',
                requisition_form_path VARCHAR(255) DEFAULT NULL,
                requisition_form_name VARCHAR(255) DEFAULT NULL,
                request_created_at DATETIME NOT NULL,
                expired_at DATETIME NOT NULL,
                expiry_reason VARCHAR(255) NOT NULL,
                email_notice_sent_at DATETIME DEFAULT NULL,
                email_notice_error TEXT DEFAULT NULL,
                UNIQUE KEY uniq_expired_requests_request_id (request_id),
                KEY idx_expired_requests_user_id (user_id),
                KEY idx_expired_requests_required_date (required_date),
                KEY idx_expired_requests_expired_at (expired_at),
                CONSTRAINT fk_expired_requests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ";

        if (!$conn->query($sql)) {
            return false;
        }

        $ensured = true;
        return true;
    }
}

if (!function_exists('request_expiry_mark_overdue_requests')) {
    function request_expiry_mark_overdue_requests($conn)
    {
        static $processed = false;

        if ($processed) {
            return 0;
        }

        if (!request_expiry_ensure_schema($conn)) {
            return 0;
        }

        $today = date('Y-m-d');
        $expiredAt = date('Y-m-d H:i:s');
        $processedCount = 0;

        $sql = "
            SELECT
                requests.id,
                requests.user_id,
                requests.blood_group,
                requests.contact,
                requests.address,
                requests.email,
                requests.required_date,
                requests.created_at,
                requests.requisition_form_path,
                requests.requisition_form_name,
                users.name AS requester_name,
                users.email AS requester_account_email
            FROM requests
            JOIN users ON requests.user_id = users.id
            WHERE requests.status = 'in_process' AND requests.required_date < ?
            ORDER BY requests.required_date ASC, requests.id ASC
        ";

        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            return 0;
        }

        $stmt->bind_param('s', $today);
        $stmt->execute();
        $result = $stmt->get_result();
        $expiredRows = [];
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $expiredRows[] = $row;
            }
        }
        $stmt->close();

        $updateSql = "UPDATE requests SET status = 'not_completed' WHERE id = ? AND status = 'in_process' AND required_date < ?";
        $insertSql = "
            INSERT INTO expired_requests (
                request_id,
                user_id,
                blood_group,
                contact,
                address,
                email,
                required_date,
                status,
                requisition_form_path,
                requisition_form_name,
                request_created_at,
                expired_at,
                expiry_reason
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'expired', ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                blood_group = VALUES(blood_group),
                contact = VALUES(contact),
                address = VALUES(address),
                email = VALUES(email),
                required_date = VALUES(required_date),
                status = VALUES(status),
                requisition_form_path = VALUES(requisition_form_path),
                requisition_form_name = VALUES(requisition_form_name),
                request_created_at = VALUES(request_created_at),
                expired_at = VALUES(expired_at),
                expiry_reason = VALUES(expiry_reason)
        ";

        foreach ($expiredRows as $row) {
            $reason = 'Required date passed without a donor match.';
            $requestId = (int) $row['id'];
            $userId = (int) $row['user_id'];

            $conn->begin_transaction();

            try {
                $updateStmt = $conn->prepare($updateSql);
                if ($updateStmt === false) {
                    throw new RuntimeException('Unable to update the expired request status.');
                }

                $updateStmt->bind_param('is', $requestId, $today);
                if (!$updateStmt->execute()) {
                    $updateStmt->close();
                    throw new RuntimeException('Unable to update the expired request status.');
                }

                if ($updateStmt->affected_rows !== 1) {
                    $updateStmt->close();
                    $conn->rollback();
                    continue;
                }
                $updateStmt->close();

                $insertStmt = $conn->prepare($insertSql);
                if ($insertStmt === false) {
                    throw new RuntimeException('Unable to save the expired request record.');
                }

                $contact = (string) $row['contact'];
                $address = (string) $row['address'];
                $email = trim((string) ($row['email'] ?? ''));
                $requiredDate = (string) $row['required_date'];
                $bloodGroup = (string) $row['blood_group'];
                $formPath = trim((string) ($row['requisition_form_path'] ?? ''));
                $formName = trim((string) ($row['requisition_form_name'] ?? ''));
                $requestCreatedAt = (string) $row['created_at'];

                $insertStmt->bind_param(
                    'iissssssssss',
                    $requestId,
                    $userId,
                    $bloodGroup,
                    $contact,
                    $address,
                    $email,
                    $requiredDate,
                    $formPath,
                    $formName,
                    $requestCreatedAt,
                    $expiredAt,
                    $reason
                );

                if (!$insertStmt->execute()) {
                    $insertStmt->close();
                    throw new RuntimeException('Unable to save the expired request record.');
                }
                $insertStmt->close();

                $conn->commit();
            } catch (Throwable $throwable) {
                $conn->rollback();
                continue;
            }

            $processedCount++;

            $recipientEmail = request_expiry_pick_email($row['email'] ?? '', $row['requester_account_email'] ?? '');
            $requesterName = trim((string) ($row['requester_name'] ?? 'Requester'));
            $mailError = '';

            if ($recipientEmail !== '') {
                $subject = 'Blood Request Expired';
                $htmlBody = '
                    <html>
                    <body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.7;">
                        <p>Dear ' . mail_helper_escape($requesterName) . ',</p>
                        <p>Your blood request could not be matched with a donor before the required date.</p>
                        <p><strong>Blood Group:</strong> ' . mail_helper_escape($row['blood_group']) . '</p>
                        <p><strong>Required Date:</strong> ' . mail_helper_escape(date('F j, Y', strtotime((string) $row['required_date']))) . '</p>
                        <p><strong>Address:</strong> ' . mail_helper_escape($row['address']) . '</p>
                        <p>The request has now been marked as expired in the system.</p>
                        <p>Thank you,<br>Project Blood Bank</p>
                    </body>
                    </html>
                ';

                $plainTextBody = "Dear {$requesterName},\n\n" .
                    "Your blood request could not be matched with a donor before the required date.\n" .
                    "Blood Group: {$row['blood_group']}\n" .
                    'Required Date: ' . date('F j, Y', strtotime((string) $row['required_date'])) . "\n" .
                    "Address: {$row['address']}\n\n" .
                    "The request has now been marked as expired in the system.\n\n" .
                    "Thank you,\nProject Blood Bank";

                send_application_mail($recipientEmail, $requesterName, $subject, $htmlBody, $mailError, $plainTextBody);
            } else {
                $mailError = 'No valid requester email was available for the expiration notice.';
            }

            if ($mailError === '') {
                $noticeStmt = $conn->prepare("
                    UPDATE expired_requests
                    SET email_notice_sent_at = NOW(), email_notice_error = NULL
                    WHERE request_id = ?
                ");
                if ($noticeStmt) {
                    $noticeStmt->bind_param('i', $requestId);
                    $noticeStmt->execute();
                    $noticeStmt->close();
                }
            } else {
                $noticeStmt = $conn->prepare("
                    UPDATE expired_requests
                    SET email_notice_error = ?
                    WHERE request_id = ?
                ");
                if ($noticeStmt) {
                    $noticeStmt->bind_param('si', $mailError, $requestId);
                    $noticeStmt->execute();
                    $noticeStmt->close();
                }
            }
        }

        $processed = true;
        return $processedCount;
    }
}
