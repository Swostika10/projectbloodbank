<?php
session_start();
require_once __DIR__ . '/includes/app_path.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';

// Check if the user is logged in
if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    app_redirect('index.php');
}

// Include database configuration
include 'db_config.php';
request_expiry_mark_overdue_requests($conn);

// Initialize counters
$total_users = $total_donors = $total_requests = $active_requests = $expired_requests = 0;

// Fetch total users
$sql = "SELECT COUNT(*) FROM users";
if ($stmt = $conn->prepare($sql)) {
    $stmt->execute();
    $stmt->bind_result($total_users);
    $stmt->fetch();
    $stmt->close();
}

// Fetch total donor accounts, not duplicate donor profile rows.
$sql = "SELECT COUNT(DISTINCT user_id) FROM donors";
if ($stmt = $conn->prepare($sql)) {
    $stmt->execute();
    $stmt->bind_result($total_donors);
    $stmt->fetch();
    $stmt->close();
}

// Fetch total requests
$sql = "SELECT COUNT(*) FROM requests";
if ($stmt = $conn->prepare($sql)) {
    $stmt->execute();
    $stmt->bind_result($total_requests);
    $stmt->fetch();
    $stmt->close();
}

$sql = "SELECT COUNT(*) FROM requests WHERE status = 'in_process'";
if ($stmt = $conn->prepare($sql)) {
    $stmt->execute();
    $stmt->bind_result($active_requests);
    $stmt->fetch();
    $stmt->close();
}

if (request_expiry_ensure_schema($conn)) {
    $sql = "SELECT COUNT(*) FROM expired_requests";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->execute();
        $stmt->bind_result($expired_requests);
        $stmt->fetch();
        $stmt->close();
    }
}

// Close connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Blood Bank Management System</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('style.css')); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body class="admin-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container admin-page">
    <section class="admin-hero">
        <div class="admin-hero__content">
            <span class="admin-kicker">Admin Dashboard</span>
            <h1>Run the blood bank from one cleaner control panel.</h1>
            <p>
                Track user growth, donor coverage, active demand, and expired requests from a single admin overview
                with the new blue, red, white, and black theme across the backend.
            </p>
            <div class="admin-hero__meta">
                <span class="admin-chip"><?php echo htmlspecialchars((string) $active_requests); ?> requests still open</span>
                <span class="admin-chip"><?php echo htmlspecialchars((string) $expired_requests); ?> expired requests archived</span>
                <span class="admin-chip"><?php echo htmlspecialchars((string) $total_donors); ?> donor profiles available</span>
            </div>
        </div>
    </section>

    <section class="dashboard-content">
        <article class="card">
            <h3>Total Users</h3>
            <p><?php echo htmlspecialchars((string) $total_users); ?></p>
            <div class="admin-stat-note">All registered accounts currently in the system.</div>
        </article>
        <article class="card">
            <h3>Total Donors</h3>
            <p><?php echo htmlspecialchars((string) $total_donors); ?></p>
            <div class="admin-stat-note">Eligible donor profiles available for matching.</div>
        </article>
        <article class="card">
            <h3>Total Requests</h3>
            <p><?php echo htmlspecialchars((string) $total_requests); ?></p>
            <div class="admin-stat-note">All blood request records, including completed ones.</div>
        </article>
        <article class="card">
            <h3>Active Requests</h3>
            <p><?php echo htmlspecialchars((string) $active_requests); ?></p>
            <div class="admin-stat-note">Requests still waiting for donor matching or follow-up.</div>
        </article>
        <article class="card">
            <h3>Expired Requests</h3>
            <p><?php echo htmlspecialchars((string) $expired_requests); ?></p>
            <div class="admin-stat-note">Requests that passed the required date without a donor match.</div>
        </article>
        <article class="card">
            <h3>Admin Focus</h3>
            <p><?php echo htmlspecialchars((string) ($total_donors > 0 ? round(($active_requests / max($total_donors, 1)) * 100) : 0)); ?>%</p>
            <div class="admin-stat-note">Open-request pressure compared with the current donor pool.</div>
        </article>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
