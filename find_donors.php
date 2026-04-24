<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
include_once 'haversine.php';
require_once __DIR__ . '/includes/blood_compatibility_helper.php';
require_once __DIR__ . '/includes/location_helpers.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';
require_once __DIR__ . '/includes/request_match_context_helper.php';
require_once __DIR__ . '/includes/direct_donation_completion_helper.php';

if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (strtolower(trim((string) ($_SESSION['role'] ?? ''))) !== 'admin') {
    app_redirect('index.php');
}

if (!function_exists('find_donors_format_date')) {
    function find_donors_format_date($value, $format = 'M j, Y')
    {
        $timestamp = strtotime((string) $value);
        return $timestamp ? date($format, $timestamp) : (string) $value;
    }
}

if (!function_exists('find_donors_status_label')) {
    function find_donors_status_label($status)
    {
        return ucwords(str_replace('_', ' ', (string) $status));
    }
}

$validBloodTypes = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$primaryDonors = [];
$secondaryDonors = [];
$compatibleBloodTypes = [];
$errorMessage = '';
$statusMessage = '';
$statusType = '';
$patientAddress = '';
$requiredBloodType = 'O+';
$patientLatitude = null;
$patientLongitude = null;
$requestId = null;
$selectedRequest = null;
$shouldSearch = false;

request_expiry_mark_overdue_requests($conn);
direct_donation_completion_ensure_schema($conn);

$legacyRequestId = filter_input(INPUT_GET, 'request_id', FILTER_VALIDATE_INT);
if ($legacyRequestId) {
    request_match_context_set_request_id($legacyRequestId);

    $queryParts = [];
    if (isset($_GET['notification'])) {
        $queryParts[] = 'notification=' . rawurlencode((string) $_GET['notification']);
    }
    if (isset($_GET['email'])) {
        $queryParts[] = 'email=' . rawurlencode((string) $_GET['email']);
    }
    if (isset($_GET['message'])) {
        $queryParts[] = 'message=' . rawurlencode((string) $_GET['message']);
    }

    app_redirect('find_donors.php' . (!empty($queryParts) ? '?' . implode('&', $queryParts) : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedRequestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
    if ($postedRequestId) {
        $requestId = $postedRequestId;
        request_match_context_set_request_id($requestId);
    }
}

if (!$requestId) {
    $requestId = request_match_context_get_request_id();
}

if ($requestId) {
    $requestSql = "
        SELECT
            requests.id,
            requests.user_id,
            requests.blood_group,
            requests.contact,
            requests.address,
            requests.email,
            requests.required_date,
            requests.status,
            requests.latitude,
            requests.longitude,
            users.name AS requester_name,
            users.email AS requester_account_email
        FROM requests
        JOIN users ON requests.user_id = users.id
        WHERE requests.id = ?
        LIMIT 1
    ";

    if ($requestStmt = $conn->prepare($requestSql)) {
        $requestStmt->bind_param('i', $requestId);
        $requestStmt->execute();
        $requestResult = $requestStmt->get_result();
        $selectedRequest = $requestResult instanceof mysqli_result ? $requestResult->fetch_assoc() : null;
        $requestStmt->close();
    }

    if ($selectedRequest === null) {
        request_match_context_clear();
        $requestId = null;
        $errorMessage = 'The selected blood request could not be found.';
    } elseif (($selectedRequest['status'] ?? '') === 'not_completed') {
        request_match_context_clear();
        $requestId = null;
        $selectedRequest = null;
        $errorMessage = 'This request has expired and is now listed under Expired Requests.';
    } else {
        $patientAddress = trim((string) $selectedRequest['address']);
        $requiredBloodType = trim((string) $selectedRequest['blood_group']);
        $patientLatitude = normalizeLocationCoordinate($selectedRequest['latitude'] ?? null, -90, 90);
        $patientLongitude = normalizeLocationCoordinate($selectedRequest['longitude'] ?? null, -180, 180);
        $shouldSearch = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patientAddress = trim((string) ($_POST['address'] ?? $patientAddress));
    $requiredBloodType = trim((string) ($_POST['blood_type'] ?? $requiredBloodType));
    $patientLatitude = normalizeLocationCoordinate($_POST['latitude'] ?? $patientLatitude, -90, 90);
    $patientLongitude = normalizeLocationCoordinate($_POST['longitude'] ?? $patientLongitude, -180, 180);
    $shouldSearch = true;
}

if (isset($_GET['notification'])) {
    if ($_GET['notification'] === 'success') {
        $statusMessage = 'Notification sent to the donor successfully.';
        $statusType = 'success';
    } elseif ($_GET['notification'] === 'already_sent') {
        $statusMessage = 'A pending notification already exists for this donor and request.';
        $statusType = 'warning';
    } elseif ($_GET['notification'] === 'error') {
        $statusMessage = trim((string) ($_GET['message'] ?? 'Unable to send the donor notification.'));
        $statusType = 'danger';
    }
}

if (isset($_GET['email'])) {
    if ($_GET['email'] === 'sent') {
        $statusMessage = 'Email sent to the donor successfully.';
        $statusType = 'success';
    } elseif ($_GET['email'] === 'error') {
        $statusMessage = trim((string) ($_GET['message'] ?? 'Unable to send the donor email.'));
        $statusType = 'danger';
    }
}

if ($shouldSearch && $errorMessage === '') {
    if (!in_array($requiredBloodType, $validBloodTypes, true)) {
        $errorMessage = 'Please select a valid blood type.';
    } elseif ($patientAddress === '') {
        $errorMessage = 'Please provide the patient address before searching.';
    } else {
        $compatibleBloodTypes = blood_compatibility_donor_groups_for_recipient($requiredBloodType);

        if (empty($compatibleBloodTypes)) {
            $errorMessage = 'No compatible donor groups are configured for the selected blood type.';
        }
    }

    if ($errorMessage === '') {
        $patientCoordinates = resolveLocationCoordinates(
            $patientAddress,
            $patientLatitude,
            $patientLongitude
        );

        if (isset($patientCoordinates['error'])) {
            $errorMessage = $patientCoordinates['error'];
        } else {
            $patientLatitude = $patientCoordinates['latitude'];
            $patientLongitude = $patientCoordinates['longitude'];
            $ninetyDaysAgo = date('Y-m-d', strtotime('-90 days'));
            $compatibleBloodTypeSql = implode(', ', array_map(function ($bloodType) use ($conn) {
                return "'" . $conn->real_escape_string($bloodType) . "'";
            }, $compatibleBloodTypes));
            $donorSql = "
                SELECT donors.*, users.email AS account_email, users.name
                FROM donors
                JOIN (
                    SELECT user_id, MAX(id) AS latest_donor_id
                    FROM donors
                    GROUP BY user_id
                ) latest_donor ON latest_donor.latest_donor_id = donors.id
                JOIN users ON donors.user_id = users.id
                WHERE donors.blood_group IN ({$compatibleBloodTypeSql})
                AND (donors.last_donation_date IS NULL OR donors.last_donation_date <= ?)
                AND NOT EXISTS (
                    SELECT 1
                    FROM direct_donations
                    WHERE direct_donations.donor_user_id = donors.user_id
                    AND direct_donations.status = 'got_donor'
                )
            ";
            $donorStmt = $conn->prepare($donorSql);

            if ($donorStmt === false) {
                $errorMessage = 'Unable to prepare the donor search query.';
            } else {
                $donorStmt->bind_param('s', $ninetyDaysAgo);
                $donorStmt->execute();
                $result = $donorStmt->get_result();
                $donors = [];
                $cacheCoordinatesStmt = $conn->prepare('UPDATE donors SET latitude = ?, longitude = ? WHERE id = ?');

                if ($result instanceof mysqli_result) {
                    while ($row = $result->fetch_assoc()) {
                        $donorLatitude = normalizeLocationCoordinate($row['latitude'] ?? null, -90, 90);
                        $donorLongitude = normalizeLocationCoordinate($row['longitude'] ?? null, -180, 180);

                        if ($donorLatitude === null || $donorLongitude === null) {
                            $donorCoordinates = getCoordinates($row['address']);
                            if (isset($donorCoordinates['error'])) {
                                continue;
                            }

                            $donorLatitude = $donorCoordinates['latitude'];
                            $donorLongitude = $donorCoordinates['longitude'];
                            $donorRecordId = (int) $row['id'];

                            if ($cacheCoordinatesStmt !== false) {
                                $cacheCoordinatesStmt->bind_param('ddi', $donorLatitude, $donorLongitude, $donorRecordId);
                                $cacheCoordinatesStmt->execute();
                            }
                        }

                        $row['distance'] = haversine($patientLatitude, $patientLongitude, $donorLatitude, $donorLongitude);
                        $row['latitude'] = $donorLatitude;
                        $row['longitude'] = $donorLongitude;
                        $row['match_tier'] = blood_compatibility_match_tier($row['blood_group'] ?? '', $requiredBloodType);
                        $donors[] = $row;
                    }
                }

                if ($cacheCoordinatesStmt !== false) {
                    $cacheCoordinatesStmt->close();
                }

                usort($donors, function ($left, $right) {
                    return $left['distance'] <=> $right['distance'];
                });

                foreach ($donors as $donor) {
                    if (($donor['match_tier'] ?? '') === 'primary') {
                        $primaryDonors[] = $donor;
                    } elseif (($donor['match_tier'] ?? '') === 'secondary') {
                        $secondaryDonors[] = $donor;
                    }
                }

                $donorStmt->close();
            }
        }
    }
}

$requestIsTrackable = $selectedRequest !== null && ($selectedRequest['status'] ?? '') === 'in_process';
$compatibleBloodTypes = !empty($compatibleBloodTypes) ? $compatibleBloodTypes : blood_compatibility_donor_groups_for_recipient($requiredBloodType);
$compatibleBloodTypeLabel = implode(', ', $compatibleBloodTypes);
$primaryDonorCount = count($primaryDonors);
$secondaryDonorCount = count($secondaryDonors);
$totalMatchedDonors = $primaryDonorCount + $secondaryDonorCount;
$searchModeLabel = $requestIsTrackable ? 'Trackable' : 'Manual';

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Donors - Blood Bank Management System</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('style.css')); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="<?php echo htmlspecialchars(app_url('location_picker.js')); ?>" defer></script>
    <style>
        .match-page {
            padding-bottom: 40px;
        }

        .match-panel {
            display: grid;
            gap: 20px;
            align-self: start;
            height: fit-content;
        }

        .match-form .admin-action--blue {
            width: 100%;
        }

        .match-search-summary {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .match-results-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
        }

        .match-results-head h2 {
            margin: 0 0 6px;
        }

        .match-results-head p {
            margin: 0;
            color: #5b6b80;
            line-height: 1.65;
        }

        .match-group {
            display: grid;
            gap: 16px;
            padding: 18px;
            border-radius: 28px;
            border: 1px solid rgba(148, 163, 184, 0.18);
            box-shadow: 0 20px 44px rgba(15, 23, 42, 0.08);
        }

        .match-group--primary {
            background: linear-gradient(180deg, rgba(240, 253, 244, 0.96) 0%, rgba(255, 255, 255, 0.98) 100%);
            border-color: rgba(34, 197, 94, 0.18);
        }

        .match-group--secondary {
            background: linear-gradient(180deg, rgba(239, 246, 255, 0.96) 0%, rgba(255, 255, 255, 0.98) 100%);
            border-color: rgba(37, 99, 235, 0.16);
        }

        .match-group__header,
        .match-group .admin-result-card,
        .match-group .admin-empty {
            margin: 0;
        }

        .match-request-grid > .admin-meta-card:last-child,
        .match-donor-grid > .admin-meta-card:last-child {
            grid-column: 1 / -1;
        }

        .match-search-summary .admin-stat-value {
            font-size: clamp(1.7rem, 3vw, 2.3rem);
        }

        .match-tier-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 12px;
            border-radius: 999px;
            font-size: 0.84rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            white-space: nowrap;
        }

        .match-tier-pill--primary {
            background: rgba(22, 163, 74, 0.12);
            color: #15803d;
        }

        .match-tier-pill--secondary {
            background: rgba(37, 99, 235, 0.11);
            color: #2563eb;
        }

        .match-result-badges {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
        }

        .match-results > .admin-empty {
            text-align: left;
        }

        @media (max-width: 1180px) {
            .match-search-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 860px) {
            .match-request-grid,
            .match-donor-grid {
                grid-template-columns: 1fr;
            }

            .match-search-summary {
                grid-template-columns: 1fr;
            }

            .match-results-head {
                flex-direction: column;
                align-items: flex-start;
            }

            .match-result-badges {
                justify-content: flex-start;
            }
        }
    </style>
</head>
<body class="admin-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container admin-page match-page">
    <section class="admin-hero admin-hero--match">
        <div class="admin-hero__content">
            <span class="admin-kicker">Admin Donor Matching</span>
            <h1>Match a Request With Nearby Donors</h1>
            <p>
                Open this page from a blood request to search matching donors, send a request-linked notification,
                and only exchange donor and requester details after the donor accepts.
            </p>
            <div class="admin-hero__meta">
                <span class="admin-chip">Exact matches first</span>
                <span class="admin-chip">Compatible red-cell matches second</span>
                <span class="admin-chip">Request-linked notifications</span>
                <?php if ($selectedRequest !== null): ?>
                    <span class="admin-chip">Tracking <?php echo htmlspecialchars($selectedRequest['blood_group']); ?> request</span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="admin-banner-stack">
        <?php if ($statusMessage !== ''): ?>
            <div class="admin-banner <?php echo htmlspecialchars($statusType); ?>">
                <?php echo htmlspecialchars($statusMessage); ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="admin-banner danger">
                <?php echo htmlspecialchars($errorMessage); ?>
            </div>
        <?php endif; ?>
    </div>

    <section class="admin-stats-grid match-search-summary">
        <article class="admin-stat-card">
            <span class="admin-stat-label">Required Blood Type</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars($requiredBloodType); ?></strong>
            <p class="admin-stat-note">Exact <?php echo htmlspecialchars($requiredBloodType); ?> donors are shown as the primary match list.</p>
        </article>
        <article class="admin-stat-card">
            <span class="admin-stat-label">Primary Exact Matches</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $primaryDonorCount); ?></strong>
            <p class="admin-stat-note">Donors with the exact requested blood type.</p>
        </article>
        <article class="admin-stat-card">
            <span class="admin-stat-label">Secondary Compatible</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars((string) $secondaryDonorCount); ?></strong>
            <p class="admin-stat-note">Compatible donor groups: <?php echo htmlspecialchars($compatibleBloodTypeLabel !== '' ? $compatibleBloodTypeLabel : 'N/A'); ?></p>
        </article>
        <article class="admin-stat-card">
            <span class="admin-stat-label">Search Mode</span>
            <strong class="admin-stat-value"><?php echo htmlspecialchars($searchModeLabel); ?></strong>
            <p class="admin-stat-note">
                <?php echo $requestIsTrackable ? 'Notifications stay linked to the active request.' : 'Manual search is available, but request-linked notifications are not.'; ?>
            </p>
        </article>
    </section>

    <div class="admin-layout-split">
        <section class="admin-card match-panel">
            <div class="admin-section-stack">
                <div>
                    <p class="admin-card__eyebrow">Search Filters</p>
                    <h2>Patient Location and Blood Type</h2>
                    <p class="admin-note">Review the saved request location here. The admin map is locked so the requester coordinates stay unchanged during donor matching.</p>
                </div>

                <?php if ($selectedRequest !== null): ?>
                    <?php $statusClass = preg_replace('/[^a-z0-9_-]/', '-', strtolower((string) $selectedRequest['status'])); ?>
                    <div class="admin-meta-grid match-request-grid">
                        <div class="admin-meta-card">
                            <span class="admin-meta-label">Requester</span>
                            <span class="admin-meta-value"><?php echo htmlspecialchars($selectedRequest['requester_name']); ?></span>
                        </div>
                        <div class="admin-meta-card">
                            <span class="admin-meta-label">Required Date</span>
                            <span class="admin-meta-value"><?php echo htmlspecialchars(find_donors_format_date($selectedRequest['required_date'])); ?></span>
                        </div>
                        <div class="admin-meta-card">
                            <span class="admin-meta-label">Status</span>
                            <span class="admin-status-badge <?php echo htmlspecialchars($statusClass); ?>">
                                <?php echo htmlspecialchars(find_donors_status_label($selectedRequest['status'])); ?>
                            </span>
                        </div>
                        <div class="admin-meta-card">
                            <span class="admin-meta-label">Contact</span>
                            <span class="admin-meta-value"><?php echo htmlspecialchars($selectedRequest['contact']); ?></span>
                        </div>
                        <div class="admin-meta-card">
                            <span class="admin-meta-label">Email</span>
                            <span class="admin-meta-value"><?php echo htmlspecialchars($selectedRequest['email'] ?: $selectedRequest['requester_account_email']); ?></span>
                        </div>
                        <div class="admin-meta-card">
                            <span class="admin-meta-label">Address</span>
                            <span class="admin-meta-value"><?php echo htmlspecialchars($selectedRequest['address']); ?></span>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <form class="match-form admin-form admin-form-stack" action="<?php echo htmlspecialchars(app_url('find_donors.php')); ?>" method="post">
                <div class="admin-field">
                    <label for="address">Patient Address</label>
                    <input type="text" id="address" name="address" required value="<?php echo htmlspecialchars($patientAddress); ?>" placeholder="e.g. Thamel, Kathmandu, Nepal">
                </div>

                <div class="admin-field admin-field--full">
                    <label for="match-location-map">Exact Location on Map</label>
                    <div
                    class="location-picker"
                    data-location-picker
                    data-location-readonly="true"
                    data-address-input-id="address"
                    data-lookup-url="<?php echo htmlspecialchars(app_url('location_lookup.php')); ?>"
                >
                    <p class="location-picker__hint">Preview only. The request location is shown here and cannot be changed from the admin donor-matching page.</p>
                    <div class="location-picker__map" id="match-location-map" data-location-map></div>
                    <input type="hidden" name="latitude" value="<?php echo htmlspecialchars($patientLatitude !== null ? (string) $patientLatitude : ''); ?>" data-location-latitude>
                    <input type="hidden" name="longitude" value="<?php echo htmlspecialchars($patientLongitude !== null ? (string) $patientLongitude : ''); ?>" data-location-longitude>
                    <p class="location-picker__status" data-location-status>This map is view-only for admins during donor matching.</p>
                    <p class="location-picker__coords" data-location-coords></p>
                </div>
                </div>

                <div class="admin-field">
                    <label for="blood_type">Required Blood Type</label>
                    <select id="blood_type" name="blood_type">
                        <?php foreach ($validBloodTypes as $bloodType): ?>
                            <option value="<?php echo htmlspecialchars($bloodType); ?>" <?php echo $requiredBloodType === $bloodType ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($bloodType); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button class="admin-action admin-action--blue" type="submit">Search Matching Donors</button>
            </form>
        </section>

        <section class="admin-results match-results">
            <article class="admin-card">
                <div class="match-results-head">
                    <div>
                        <p class="admin-card__eyebrow">Match Results</p>
                        <h2>Primary and Secondary Donor Matches</h2>
                        <p>The exact requested blood group appears first, and other red-cell-compatible donors are listed underneath by distance.</p>
                    </div>
                    <span class="admin-table-head__badge">
                        <?php echo htmlspecialchars((string) $totalMatchedDonors); ?> total match<?php echo $totalMatchedDonors === 1 ? '' : 'es'; ?>
                    </span>
                </div>
            </article>

            <?php if ($shouldSearch && $errorMessage === ''): ?>
                <?php
                $matchSections = [
                    [
                        'eyebrow' => 'Priority 1',
                        'title' => 'Primary Exact Matches',
                        'description' => 'These donors match the requested blood group exactly and should be reviewed first.',
                        'badge' => 'Primary',
                        'badge_class' => 'primary',
                        'donors' => $primaryDonors,
                        'empty' => 'No exact ' . $requiredBloodType . ' donors were found for this search yet.',
                    ],
                    [
                        'eyebrow' => 'Priority 2',
                        'title' => 'Secondary Compatible Matches',
                        'description' => 'These donors are compatible for red-cell donation even though their blood group is different.',
                        'badge' => 'Secondary',
                        'badge_class' => 'secondary',
                        'donors' => $secondaryDonors,
                        'empty' => 'No secondary compatible donors were found beyond the exact matches.',
                    ],
                ];
                ?>

                <?php foreach ($matchSections as $section): ?>
                    <div class="match-group match-group--<?php echo htmlspecialchars($section['badge_class']); ?>">
                        <article class="admin-card match-group__header">
                            <div class="match-results-head">
                                <div>
                                    <p class="admin-card__eyebrow"><?php echo htmlspecialchars($section['eyebrow']); ?></p>
                                    <h2><?php echo htmlspecialchars($section['title']); ?></h2>
                                    <p><?php echo htmlspecialchars($section['description']); ?></p>
                                </div>
                                <span class="admin-table-head__badge">
                                    <?php echo htmlspecialchars((string) count($section['donors'])); ?> donor<?php echo count($section['donors']) === 1 ? '' : 's'; ?>
                                </span>
                            </div>
                        </article>

                        <?php if (!empty($section['donors'])): ?>
                            <?php foreach ($section['donors'] as $donor): ?>
                                <article class="admin-result-card match-result-card">
                                    <div class="admin-result-head">
                                        <div>
                                            <h3><?php echo htmlspecialchars($donor['name']); ?></h3>
                                            <p>
                                                <?php echo $section['badge_class'] === 'primary'
                                                    ? 'Exact ' . htmlspecialchars($requiredBloodType) . ' donor match.'
                                                    : 'Compatible donor for requested ' . htmlspecialchars($requiredBloodType) . ' blood.'; ?>
                                            </p>
                                        </div>
                                        <div class="match-result-badges">
                                            <span class="match-tier-pill match-tier-pill--<?php echo htmlspecialchars($section['badge_class']); ?>">
                                                <?php echo htmlspecialchars($section['badge']); ?>
                                            </span>
                                            <span class="admin-distance-pill"><?php echo htmlspecialchars(number_format((float) $donor['distance'], 2)); ?> km</span>
                                        </div>
                                    </div>

                                    <div class="admin-meta-grid match-donor-grid">
                                        <div class="admin-meta-card">
                                            <span class="admin-meta-label">Blood Group</span>
                                            <span class="admin-meta-value"><?php echo htmlspecialchars($donor['blood_group']); ?></span>
                                        </div>
                                        <div class="admin-meta-card">
                                            <span class="admin-meta-label">Contact</span>
                                            <span class="admin-meta-value"><?php echo htmlspecialchars($donor['contact']); ?></span>
                                        </div>
                                        <div class="admin-meta-card">
                                            <span class="admin-meta-label">Email</span>
                                            <span class="admin-meta-value"><?php echo htmlspecialchars($donor['email']); ?></span>
                                        </div>
                                        <div class="admin-meta-card">
                                            <span class="admin-meta-label">Last Donation</span>
                                            <span class="admin-meta-value"><?php echo htmlspecialchars(find_donors_format_date($donor['last_donation_date'] ?: 'N/A')); ?></span>
                                        </div>
                                        <div class="admin-meta-card">
                                            <span class="admin-meta-label">Address</span>
                                            <span class="admin-meta-value"><?php echo htmlspecialchars($donor['address']); ?></span>
                                        </div>
                                    </div>

                                    <div class="admin-actions">
                                        <form action="<?php echo htmlspecialchars(app_url('send_email.php')); ?>" method="post">
                                            <input type="hidden" name="donor_id" value="<?php echo htmlspecialchars((string) $donor['id']); ?>">
                                            <input type="hidden" name="donor_email" value="<?php echo htmlspecialchars($donor['email']); ?>">
                                            <input type="hidden" name="patient_address" value="<?php echo htmlspecialchars($patientAddress); ?>">
                                            <input type="hidden" name="required_blood_type" value="<?php echo htmlspecialchars($requiredBloodType); ?>">
                                            <button class="admin-action admin-action--success" type="submit">Email Donor</button>
                                        </form>

                                        <?php if ($requestIsTrackable): ?>
                                            <form action="<?php echo htmlspecialchars(app_url('send_notification.php')); ?>" method="post">
                                                <input type="hidden" name="donor_id" value="<?php echo htmlspecialchars((string) $donor['id']); ?>">
                                                <button class="admin-action admin-action--blue" type="submit">Notify Donor</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="admin-copy">
                                                Open this page from an in-process request to send a trackable notification.
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="admin-empty">
                                <?php echo htmlspecialchars($section['empty']); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php elseif ($shouldSearch && $errorMessage === ''): ?>
                <div class="admin-empty">
                    No eligible donors were found for this search yet.
                </div>
            <?php else: ?>
                <div class="admin-empty">
                    Choose a request from the requests page or enter a patient location to start donor matching.
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
