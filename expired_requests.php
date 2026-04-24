<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';

if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    app_redirect('index.php');
}

if (!function_exists('expired_requests_format_date')) {
    function expired_requests_format_date($value, $format = 'M j, Y')
    {
        $timestamp = strtotime((string) $value);
        return $timestamp ? date($format, $timestamp) : (string) $value;
    }
}

$validBloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$selectedBloodGroup = trim((string) ($_GET['blood_group'] ?? ''));
if (!in_array($selectedBloodGroup, $validBloodGroups, true)) {
    $selectedBloodGroup = '';
}

request_expiry_mark_overdue_requests($conn);

$expiredRequests = [];
$query = "
    SELECT
        expired_requests.request_id,
        expired_requests.user_id,
        expired_requests.blood_group,
        expired_requests.contact,
        expired_requests.address,
        expired_requests.required_date,
        expired_requests.expired_at,
        expired_requests.expiry_reason,
        expired_requests.email_notice_sent_at,
        expired_requests.email_notice_error,
        expired_requests.requisition_form_path,
        users.name
    FROM expired_requests
    JOIN users ON expired_requests.user_id = users.id
";

$types = '';
$params = [];

if ($selectedBloodGroup !== '') {
    $query .= " WHERE expired_requests.blood_group = ?";
    $types .= 's';
    $params[] = $selectedBloodGroup;
}

$query .= "
    ORDER BY expired_requests.expired_at DESC, expired_requests.required_date DESC, expired_requests.request_id DESC
";

$stmt = $conn->prepare($query);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $expiredRequests[] = $row;
        }
    }

    $stmt->close();
}

$visibleExpiredCount = count($expiredRequests);
$mailSentCount = 0;
$mailPendingCount = 0;

foreach ($expiredRequests as $request) {
    if (trim((string) ($request['email_notice_sent_at'] ?? '')) !== '') {
        $mailSentCount++;
    } else {
        $mailPendingCount++;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expired Requests - Blood Bank Management System</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('style.css')); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .expired-table .admin-actions {
            min-width: 120px;
        }

        .expired-table .admin-inline-form {
            width: 100%;
        }

        .expired-table .admin-action {
            width: 100%;
        }

        .expired-mail-status {
            display: grid;
            gap: 6px;
        }

        .expired-mail-status strong {
            color: #1f2937;
            line-height: 1.55;
        }

        @media (max-width: 860px) {
            .expired-table .admin-actions {
                min-width: 0;
            }
        }
    </style>
</head>
<body class="admin-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container admin-page">
    <section class="admin-hero admin-hero--danger">
        <div class="admin-hero__content">
            <span class="admin-kicker">Admin Expired Archive</span>
            <h1>Expired Requests</h1>
            <p>Requests that passed their required date without a donor match appear here automatically, together with the requester email notice status.</p>
            <div class="admin-hero__meta">
                <span class="admin-chip">Auto-expired after required date</span>
                <span class="admin-chip">Email notice tracking included</span>
                <?php if ($selectedBloodGroup !== ''): ?>
                    <span class="admin-chip">Viewing <?php echo htmlspecialchars($selectedBloodGroup); ?> only</span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="admin-toolbar">
        <form class="admin-filter-card" action="<?php echo htmlspecialchars(app_url('expired_requests.php')); ?>" method="get">
            <div>
                <p class="admin-filter-eyebrow">Filter</p>
                <h2>Category by Blood Group</h2>
                <p>Slice the expired archive by blood type to review request patterns and follow-up outcomes.</p>
            </div>
            <div class="admin-filter-controls">
                <select id="expired-blood-group" name="blood_group">
                    <option value="">All blood groups</option>
                    <?php foreach ($validBloodGroups as $bloodGroup): ?>
                        <option value="<?php echo htmlspecialchars($bloodGroup); ?>" <?php echo $selectedBloodGroup === $bloodGroup ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($bloodGroup); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="admin-action" type="submit">Apply Filter</button>
                <?php if ($selectedBloodGroup !== ''): ?>
                    <a class="admin-action admin-action--secondary" href="<?php echo htmlspecialchars(app_url('expired_requests.php')); ?>">Clear</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="admin-stats-grid">
            <article class="admin-stat-card">
                <span class="admin-stat-label">Visible Archive</span>
                <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $visibleExpiredCount); ?></strong>
                <p class="admin-stat-note">Expired requests currently shown<?php echo $selectedBloodGroup !== '' ? ' for ' . htmlspecialchars($selectedBloodGroup) : ''; ?>.</p>
            </article>
            <article class="admin-stat-card">
                <span class="admin-stat-label">Notice Sent</span>
                <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $mailSentCount); ?></strong>
                <p class="admin-stat-note">Requester expiration emails successfully logged.</p>
            </article>
            <article class="admin-stat-card">
                <span class="admin-stat-label">Needs Review</span>
                <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $mailPendingCount); ?></strong>
                <p class="admin-stat-note">Requests without a completed expiration email log.</p>
            </article>
        </div>
    </div>

    <?php if (!empty($expiredRequests)): ?>
        <section class="admin-table-card">
            <div class="admin-table-head">
                <div>
                    <h2>Expired Request Archive</h2>
                    <p>Review the request details, open the requisition form, and confirm whether the requester notice was delivered.</p>
                </div>
                <span class="admin-table-head__badge">
                    <?php echo htmlspecialchars((string) $visibleExpiredCount); ?> expired request<?php echo $visibleExpiredCount === 1 ? '' : 's'; ?>
                </span>
            </div>

            <div class="admin-table-wrap">
                <table class="admin-table admin-table--wide expired-table">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Blood Group</th>
                            <th>Contact</th>
                            <th>Address</th>
                            <th>Required Date</th>
                            <th>Expired At</th>
                            <th>Status</th>
                            <th>Form</th>
                            <th>Requester Mail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expiredRequests as $request): ?>
                            <tr>
                                <td>
                                    <div class="admin-person">
                                        <strong><?php echo htmlspecialchars($request['name']); ?></strong>
                                        <span>Archived request record</span>
                                    </div>
                                </td>
                                <td><span class="admin-blood-pill"><?php echo htmlspecialchars($request['blood_group']); ?></span></td>
                                <td><span class="admin-contact"><?php echo htmlspecialchars($request['contact']); ?></span></td>
                                <td><span class="admin-address"><?php echo htmlspecialchars($request['address']); ?></span></td>
                                <td><span class="admin-date"><?php echo htmlspecialchars(expired_requests_format_date($request['required_date'])); ?></span></td>
                                <td><span class="admin-date"><?php echo htmlspecialchars(expired_requests_format_date($request['expired_at'], 'M j, Y g:i a')); ?></span></td>
                                <td>
                                    <span class="admin-status-badge expired">Expired</span>
                                </td>
                                <td>
                                    <div class="admin-actions">
                                        <?php if (trim((string) ($request['requisition_form_path'] ?? '')) !== ''): ?>
                                            <form class="admin-inline-form" action="<?php echo htmlspecialchars(app_url('view_request_form.php')); ?>" method="post" target="_blank">
                                                <input type="hidden" name="request_id" value="<?php echo htmlspecialchars((string) $request['request_id']); ?>">
                                                <button class="admin-action admin-action--secondary" type="submit">Open Form</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="admin-action is-disabled">No Form</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="expired-mail-status">
                                        <?php if (trim((string) ($request['email_notice_sent_at'] ?? '')) !== ''): ?>
                                            <span class="admin-mail-pill is-sent">Sent</span>
                                            <strong><?php echo htmlspecialchars(expired_requests_format_date($request['email_notice_sent_at'], 'M j, Y g:i a')); ?></strong>
                                        <?php else: ?>
                                            <span class="admin-mail-pill is-pending">Pending / Failed</span>
                                            <strong><?php echo htmlspecialchars(trim((string) ($request['email_notice_error'] ?? 'No delivery log was saved.'))); ?></strong>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php else: ?>
        <section class="admin-empty">
            <?php if ($selectedBloodGroup !== ''): ?>
                No expired blood requests were found for blood group <?php echo htmlspecialchars($selectedBloodGroup); ?>.
            <?php else: ?>
                No expired blood requests are recorded yet.
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
