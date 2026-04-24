<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/request_form_helper.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';

if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    app_redirect('index.php');
}

if (!function_exists('requests_format_date')) {
    function requests_format_date($value, $format = 'M j, Y')
    {
        $timestamp = strtotime((string) $value);
        return $timestamp ? date($format, $timestamp) : (string) $value;
    }
}

if (!function_exists('requests_status_label')) {
    function requests_status_label($status)
    {
        return ucwords(str_replace('_', ' ', (string) $status));
    }
}

$validBloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$validStatuses = [
    'in_process' => 'In Process',
    'got_donor' => 'Got Donor',
    'completed' => 'Completed',
];
$selectedBloodGroup = trim((string) ($_GET['blood_group'] ?? ''));
if (!in_array($selectedBloodGroup, $validBloodGroups, true)) {
    $selectedBloodGroup = '';
}

$selectedStatus = trim((string) ($_GET['status'] ?? ''));
if (!array_key_exists($selectedStatus, $validStatuses)) {
    $selectedStatus = '';
}

$requests = [];
if (!request_form_ensure_schema($conn)) {
    die('Unable to load request forms right now. Please try again later.');
}
request_expiry_mark_overdue_requests($conn);

$query = "
    SELECT
        requests.id,
        users.name,
        requests.blood_group,
        requests.contact,
        requests.address,
        requests.required_date,
        requests.status,
        requests.requisition_form_path,
        requests.requisition_form_name
    FROM requests
    JOIN users ON requests.user_id = users.id
    WHERE requests.status <> 'not_completed'
";

$types = '';
$params = [];

if ($selectedBloodGroup !== '') {
    $query .= " AND requests.blood_group = ?";
    $types .= 's';
    $params[] = $selectedBloodGroup;
}

if ($selectedStatus !== '') {
    $query .= " AND requests.status = ?";
    $types .= 's';
    $params[] = $selectedStatus;
}

$query .= "
    ORDER BY
        CASE
            WHEN requests.status = 'in_process' THEN 0
            WHEN requests.status = 'got_donor' THEN 1
            WHEN requests.status = 'completed' THEN 2
            ELSE 3
        END,
        ABS(DATEDIFF(requests.required_date, CURDATE())) ASC,
        requests.required_date ASC,
        requests.created_at DESC,
        requests.id DESC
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
            $requests[] = $row;
        }
    }

    $stmt->close();
}

$visibleRequestsCount = count($requests);
$inProcessCount = 0;
$gotDonorCount = 0;
$completedCount = 0;

foreach ($requests as $request) {
    $status = trim((string) ($request['status'] ?? ''));

    if ($status === 'in_process') {
        $inProcessCount++;
    } elseif ($status === 'got_donor') {
        $gotDonorCount++;
    } elseif ($status === 'completed') {
        $completedCount++;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Requests - Blood Bank Management System</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('style.css')); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .requests-table .admin-actions {
            min-width: 132px;
        }

        .requests-table .admin-inline-form {
            width: 100%;
        }

        .requests-table .admin-action {
            width: 100%;
        }

        @media (max-width: 860px) {
            .requests-table .admin-actions {
                min-width: 0;
            }
        }
    </style>
</head>
<body class="admin-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container admin-page">
    <section class="admin-hero">
        <div class="admin-hero__content">
            <span class="admin-kicker">Admin Request Queue</span>
            <h1>Blood Requests</h1>
            <p>Requests that are due closest to today appear first so urgent matching stays at the top of the list.</p>
            <div class="admin-hero__meta">
                <span class="admin-chip">Sorted by nearest required date</span>
                <span class="admin-chip">Filter by blood group</span>
                <span class="admin-chip">Filter by status</span>
                <?php if ($selectedBloodGroup !== ''): ?>
                    <span class="admin-chip">Blood: <?php echo htmlspecialchars($selectedBloodGroup); ?></span>
                <?php endif; ?>
                <?php if ($selectedStatus !== ''): ?>
                    <span class="admin-chip">Status: <?php echo htmlspecialchars($validStatuses[$selectedStatus]); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="admin-toolbar">
        <form class="admin-filter-card" action="<?php echo htmlspecialchars(app_url('requests.php')); ?>" method="get">
            <div>
                <p class="admin-filter-eyebrow">Filter</p>
                <h2>Category by Blood Group and Status</h2>
                <p>Combine blood-group and status filters when you need to triage the queue quickly.</p>
            </div>
            <div class="admin-filter-controls">
                <select id="requests-blood-group" name="blood_group">
                    <option value="">All blood groups</option>
                    <?php foreach ($validBloodGroups as $bloodGroup): ?>
                        <option value="<?php echo htmlspecialchars($bloodGroup); ?>" <?php echo $selectedBloodGroup === $bloodGroup ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($bloodGroup); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select id="requests-status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($validStatuses as $statusValue => $statusLabel): ?>
                        <option value="<?php echo htmlspecialchars($statusValue); ?>" <?php echo $selectedStatus === $statusValue ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($statusLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="admin-action" type="submit">Apply Filter</button>
                <?php if ($selectedBloodGroup !== '' || $selectedStatus !== ''): ?>
                    <a class="admin-action admin-action--secondary" href="<?php echo htmlspecialchars(app_url('requests.php')); ?>">Clear</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="admin-stats-grid">
            <article class="admin-stat-card">
                <span class="admin-stat-label">Visible Queue</span>
                <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $visibleRequestsCount); ?></strong>
                <p class="admin-stat-note">
                    Requests currently shown<?php echo $selectedBloodGroup !== '' ? ' for ' . htmlspecialchars($selectedBloodGroup) : ''; ?><?php echo $selectedStatus !== '' ? ' with status ' . htmlspecialchars($validStatuses[$selectedStatus]) : ''; ?>.
                </p>
            </article>
            <article class="admin-stat-card">
                <span class="admin-stat-label">In Process</span>
                <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $inProcessCount); ?></strong>
                <p class="admin-stat-note">Still open and ready for donor matching.</p>
            </article>
            <article class="admin-stat-card">
                <span class="admin-stat-label">Handled</span>
                <strong class="admin-stat-value"><?php echo htmlspecialchars((string) ($gotDonorCount + $completedCount)); ?></strong>
                <p class="admin-stat-note">Matched or completed requests in the current filtered view.</p>
            </article>
        </div>
    </div>

    <?php if (!empty($requests)): ?>
        <section class="admin-table-card">
            <div class="admin-table-head">
                <div>
                    <h2>Request Queue</h2>
                    <p>Review each request, open the medical form, and move straight into donor matching.</p>
                </div>
                <span class="admin-table-head__badge">
                    <?php echo htmlspecialchars((string) $visibleRequestsCount); ?> visible request<?php echo $visibleRequestsCount === 1 ? '' : 's'; ?>
                </span>
            </div>

            <div class="admin-table-wrap">
                <table class="admin-table admin-table--wide requests-table">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Blood Group</th>
                            <th>Contact</th>
                            <th>Address</th>
                            <th>Required Date</th>
                            <th>Status</th>
                            <th>Form</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $request): ?>
                            <?php $statusClass = preg_replace('/[^a-z0-9_-]/', '-', strtolower((string) $request['status'])); ?>
                            <tr>
                                <td>
                                    <div class="admin-person">
                                        <strong><?php echo htmlspecialchars($request['name']); ?></strong>
                                        <span>Blood request record</span>
                                    </div>
                                </td>
                                <td><span class="admin-blood-pill"><?php echo htmlspecialchars($request['blood_group']); ?></span></td>
                                <td><span class="admin-contact"><?php echo htmlspecialchars($request['contact']); ?></span></td>
                                <td><span class="admin-address"><?php echo htmlspecialchars($request['address']); ?></span></td>
                                <td><span class="admin-date"><?php echo htmlspecialchars(requests_format_date($request['required_date'])); ?></span></td>
                                <td>
                                    <span class="admin-status-badge <?php echo htmlspecialchars($statusClass); ?>">
                                        <?php echo htmlspecialchars(requests_status_label($request['status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="admin-actions">
                                        <?php if (trim((string) ($request['requisition_form_path'] ?? '')) !== ''): ?>
                                            <form class="admin-inline-form" action="<?php echo htmlspecialchars(app_url('view_request_form.php')); ?>" method="post" target="_blank">
                                                <input type="hidden" name="request_id" value="<?php echo htmlspecialchars((string) $request['id']); ?>">
                                                <button class="admin-action admin-action--secondary" type="submit">Open Form</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="admin-action is-disabled">No Form</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="admin-actions">
                                        <?php if ($request['status'] === 'in_process'): ?>
                                            <form class="admin-inline-form" action="<?php echo htmlspecialchars(app_url('find_donors.php')); ?>" method="post">
                                                <input type="hidden" name="request_id" value="<?php echo htmlspecialchars((string) $request['id']); ?>">
                                                <button class="admin-action admin-action--blue" type="submit">Match Donors</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="admin-action is-disabled">Closed</span>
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
            <?php if ($selectedBloodGroup !== '' || $selectedStatus !== ''): ?>
                No active blood requests matched the selected filters.
            <?php else: ?>
                No blood requests have been submitted yet.
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
