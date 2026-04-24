<?php
session_start();
require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php'; // Include your database connection file

// Check if the user is logged in
if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    app_redirect('index.php');
}

$donorRows = [];
$totalDonors = 0;
$bloodGroupCounts = [
    'A+' => 0,
    'A-' => 0,
    'B+' => 0,
    'B-' => 0,
    'AB+' => 0,
    'AB-' => 0,
    'O+' => 0,
    'O-' => 0,
];

// Fetch all donors along with user details from the database
$query = "
    SELECT donors.id, users.name, users.email, donors.blood_group, donors.contact, donors.address, donors.last_donation_date 
    FROM donors 
    JOIN (
        SELECT user_id, MAX(id) AS latest_donor_id
        FROM donors
        GROUP BY user_id
    ) latest_donor ON latest_donor.latest_donor_id = donors.id
    JOIN users ON donors.user_id = users.id
    ORDER BY donors.created_at DESC, donors.id DESC
";
$result = $conn->query($query);
if ($result instanceof mysqli_result) {
    while ($row = $result->fetch_assoc()) {
        $donorRows[] = $row;
        $totalDonors++;

        $bloodGroup = trim((string) ($row['blood_group'] ?? ''));
        if (array_key_exists($bloodGroup, $bloodGroupCounts)) {
            $bloodGroupCounts[$bloodGroup]++;
        }
    }
}

$topGroups = [];
foreach ($bloodGroupCounts as $group => $count) {
    if ($count > 0) {
        $topGroups[] = ['group' => $group, 'count' => $count];
    }
}

usort($topGroups, function ($left, $right) {
    return ($right['count'] <=> $left['count']) ?: strcmp($left['group'], $right['group']);
});

$topGroups = array_slice($topGroups, 0, 3);
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donors - Blood Bank Management System</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('style.css')); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body class="admin-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container admin-page">
    <section class="admin-hero">
        <div class="admin-hero__content">
            <span class="admin-kicker">Admin Donor Directory</span>
            <h1>Review donor coverage without the cramped old table.</h1>
            <p>
                The donor list now uses the shared admin layout, cleaner spacing, and a stronger table design so
                names, blood groups, and contact details stay easy to scan.
            </p>
            <div class="admin-hero__meta">
                <span class="admin-chip"><?php echo htmlspecialchars((string) $totalDonors); ?> active donor profiles</span>
                <?php foreach ($topGroups as $group): ?>
                    <span class="admin-chip"><?php echo htmlspecialchars($group['group']); ?>: <?php echo htmlspecialchars((string) $group['count']); ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="admin-stats-grid">
        <article class="admin-stat-card">
            <span class="admin-stat-label">Total Donors</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $totalDonors); ?></strong>
            <p class="admin-stat-note">Latest donor profile per registered donor account.</p>
        </article>
        <article class="admin-stat-card">
            <span class="admin-stat-label">Most Common Group</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars($topGroups[0]['group'] ?? 'N/A'); ?></strong>
            <p class="admin-stat-note">Highest donor count in the current directory.</p>
        </article>
        <article class="admin-stat-card">
            <span class="admin-stat-label">Blood Group Coverage</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars((string) count($topGroups)); ?></strong>
            <p class="admin-stat-note">Different blood groups with at least one donor right now.</p>
        </article>
    </section>

    <?php if (!empty($donorRows)): ?>
        <section class="admin-table-card">
            <div class="admin-table-head">
                <div>
                    <h2>Registered Donors</h2>
                    <p>Browse donor records, recent donation timing, and the contact details used for matching.</p>
                </div>
                <span class="admin-table-head__badge"><?php echo htmlspecialchars((string) $totalDonors); ?> active profiles</span>
            </div>

            <div class="admin-table-wrap">
                <table class="admin-table admin-table--medium">
                    <thead>
                        <tr>
                            <th>Donor</th>
                            <th>Blood Group</th>
                            <th>Contact</th>
                            <th>Address</th>
                            <th>Last Donation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($donorRows as $row): ?>
                            <tr>
                                <td>
                                    <div class="admin-person">
                                        <strong><?php echo htmlspecialchars($row['name']); ?></strong>
                                        <span><?php echo htmlspecialchars($row['email']); ?></span>
                                    </div>
                                </td>
                                <td><span class="admin-blood-pill"><?php echo htmlspecialchars($row['blood_group']); ?></span></td>
                                <td><span class="admin-contact"><?php echo htmlspecialchars($row['contact']); ?></span></td>
                                <td><span class="admin-address"><?php echo htmlspecialchars($row['address']); ?></span></td>
                                <td><span class="admin-date"><?php echo htmlspecialchars($row['last_donation_date'] ?: 'Not recorded'); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php else: ?>
        <section class="admin-empty">
            No donors are registered yet.
        </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
