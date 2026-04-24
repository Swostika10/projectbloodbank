<?php
// Start session and include database configuration
session_start();
require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';
require_once __DIR__ . '/includes/direct_donation_completion_helper.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    app_redirect('login.php');
}

request_expiry_mark_overdue_requests($conn);
direct_donation_completion_ensure_schema($conn);

if (!function_exists('profile_format_date')) {
    function profile_format_date($value, $format = 'F j, Y', $fallback = 'N/A')
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return $value;
        }

        return date($format, $timestamp);
    }
}

if (!function_exists('profile_next_donation_date')) {
    function profile_next_donation_date($lastDonationDate)
    {
        $lastDonationDate = trim((string) $lastDonationDate);
        if ($lastDonationDate === '') {
            return null;
        }

        $timestamp = strtotime($lastDonationDate . ' +90 days');
        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }
}

if (!function_exists('profile_donation_availability_text')) {
    function profile_donation_availability_text($lastDonationDate)
    {
        $lastDonationDate = trim((string) $lastDonationDate);
        if ($lastDonationDate === '') {
            return 'No completed donation date is recorded yet.';
        }

        $nextDonationDate = profile_next_donation_date($lastDonationDate);
        if ($nextDonationDate === null) {
            return 'Unable to calculate the next eligible donation date.';
        }

        $today = date('Y-m-d');
        if ($nextDonationDate > $today) {
            $daysRemaining = (int) ceil(max(0, strtotime($nextDonationDate) - strtotime($today)) / 86400);
            return sprintf(
                'You can donate again from %s. %d day%s remaining.',
                profile_format_date($nextDonationDate),
                $daysRemaining,
                $daysRemaining === 1 ? '' : 's'
            );
        }

        return 'You can donate again now. Your 90-day wait ended on ' . profile_format_date($nextDonationDate) . '.';
    }
}

if (!function_exists('profile_status_label')) {
    function profile_status_label($status)
    {
        $status = trim((string) $status);
        if ($status === '') {
            return 'Unknown';
        }

        return ucwords(str_replace('_', ' ', $status));
    }
}

if (!function_exists('profile_status_class')) {
    function profile_status_class($status)
    {
        $status = strtolower(trim((string) $status));
        if ($status === '') {
            return 'unknown';
        }

        return preg_replace('/[^a-z0-9_-]/', '-', $status);
    }
}

if (!function_exists('profile_initials')) {
    function profile_initials($name)
    {
        $name = trim((string) $name);
        if ($name === '') {
            return 'U';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $initials = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            $initials .= strtoupper(substr($part, 0, 1));
            if (strlen($initials) >= 2) {
                break;
            }
        }

        return $initials !== '' ? $initials : 'U';
    }
}

// Initialize variables
$name = $email = '';
$email_update_error = '';
$user_id = $_SESSION['user_id'];
$donor_info_available = false;
$request_info_available = false;
$donation_history = [];
$request_history = [];
$latest_donation = null;
$latest_request = null;
$notifications = [];
$match_history = [];
$matches_available = false;
$flash_message = '';
$flash_type = '';
$default_panel = 'overview';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_email'])) {
    $new_email = trim((string) ($_POST['new_email'] ?? ''));

    if ($new_email === '') {
        $email_update_error = "Please enter your email address.";
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $email_update_error = "Please enter a valid email address.";
    } else {
        $sql = "SELECT id FROM users WHERE email = ? AND id != ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("si", $new_email, $user_id);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                $email_update_error = "That email address is already in use.";
            }

            $stmt->close();
        }

        if ($email_update_error === '') {
            $sql = "UPDATE users SET email = ? WHERE id = ?";
            if ($stmt = $conn->prepare($sql)) {
                $stmt->bind_param("si", $new_email, $user_id);

                if ($stmt->execute()) {
                    $stmt->close();
                    app_redirect('profile.php?update=success');
                }

                $email_update_error = "Unable to update your email right now.";
                $stmt->close();
            } else {
                $email_update_error = "Unable to update your email right now.";
            }
        }
    }
}

// Fetch user details
$sql = "SELECT name, email FROM users WHERE id = ?";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($name, $email);
    $stmt->fetch();
    $stmt->close();
} else {
    echo "Prepare failed for user details: " . htmlspecialchars($conn->error);
}

// Fetch donor history
$sql = "SELECT id, blood_group, contact, address, email, last_donation_date, created_at FROM donors WHERE user_id = ? ORDER BY created_at DESC, id DESC";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($donation_id, $donation_blood_group, $donation_contact, $donation_address, $donation_email, $donation_last_donation_date, $donation_created_at);

    while ($stmt->fetch()) {
        $donation_history[] = [
            'id' => $donation_id,
            'blood_group' => $donation_blood_group,
            'contact' => $donation_contact,
            'address' => $donation_address,
            'email' => $donation_email,
            'last_donation_date' => $donation_last_donation_date,
            'created_at' => $donation_created_at,
        ];
    }

    $stmt->close();
}

if (!empty($donation_history)) {
    $donor_info_available = true;
    $latest_donation = $donation_history[0];
}

// Fetch request history
$sql = "SELECT id, blood_group, contact, address, email, required_date, status, created_at FROM requests WHERE user_id = ? ORDER BY created_at DESC, id DESC";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($request_id, $request_blood_group, $request_contact, $request_address, $request_email, $request_required_date, $request_status, $request_created_at);

    while ($stmt->fetch()) {
        $request_history[] = [
            'id' => $request_id,
            'blood_group' => $request_blood_group,
            'contact' => $request_contact,
            'address' => $request_address,
            'email' => $request_email,
            'required_date' => $request_required_date,
            'status' => $request_status,
            'created_at' => $request_created_at,
        ];
    }

    $stmt->close();
}

if (!empty($request_history)) {
    $request_info_available = true;
    $latest_request = $request_history[0];
}

// Fetch notifications for the user
$sql = "
    SELECT
        n.id,
        n.message,
        n.created_at,
        n.type,
        CASE
            WHEN n.type = 'request' THEN 'pending'
            ELSE n.type
        END AS status
    FROM notifications n
    WHERE n.user_id = ?
    ORDER BY n.created_at DESC";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($notification_id, $notification_message, $notification_created_at, $notification_type, $notification_status);

    while ($stmt->fetch()) {
        $notifications[] = [
            'id' => $notification_id,
            'message' => $notification_message,
            'created_at' => $notification_created_at,
            'type' => $notification_type,
            'status' => $notification_status,
        ];
    }

    $stmt->close();
}

$sql = "
    SELECT
        direct_donations.id,
        direct_donations.request_id,
        direct_donations.donor_user_id,
        direct_donations.recipient_user_id,
        direct_donations.donor_completion_confirmed,
        direct_donations.recipient_completion_confirmed,
        direct_donations.status,
        direct_donations.completed_at,
        direct_donations.updated_at,
        requests.blood_group,
        requests.required_date,
        requests.status,
        donor_user.name,
        recipient_user.name
    FROM direct_donations
    JOIN requests ON direct_donations.request_id = requests.id
    JOIN users donor_user ON direct_donations.donor_user_id = donor_user.id
    JOIN users recipient_user ON direct_donations.recipient_user_id = recipient_user.id
    WHERE direct_donations.donor_user_id = ? OR direct_donations.recipient_user_id = ?
    ORDER BY direct_donations.updated_at DESC, direct_donations.id DESC
";

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param('ii', $user_id, $user_id);
    $stmt->execute();
    $stmt->bind_result(
        $match_id,
        $match_request_id,
        $match_donor_user_id,
        $match_recipient_user_id,
        $match_donor_completion_confirmed,
        $match_recipient_completion_confirmed,
        $match_status,
        $match_completed_at,
        $match_updated_at,
        $match_blood_group,
        $match_required_date,
        $match_request_status,
        $match_donor_name,
        $match_recipient_name
    );

    while ($stmt->fetch()) {
        $isCurrentUserDonor = (int) $match_donor_user_id === (int) $user_id;
        $currentUserConfirmed = $isCurrentUserDonor
            ? (int) $match_donor_completion_confirmed === 1
            : (int) $match_recipient_completion_confirmed === 1;
        $otherPartyConfirmed = $isCurrentUserDonor
            ? (int) $match_recipient_completion_confirmed === 1
            : (int) $match_donor_completion_confirmed === 1;

        $match_history[] = [
            'id' => $match_id,
            'request_id' => $match_request_id,
            'user_role' => $isCurrentUserDonor ? 'donor' : 'requester',
            'donor_name' => $match_donor_name,
            'recipient_name' => $match_recipient_name,
            'blood_group' => $match_blood_group,
            'required_date' => $match_required_date,
            'request_status' => $match_request_status,
            'match_status' => $match_status,
            'donor_completion_confirmed' => (int) $match_donor_completion_confirmed === 1,
            'recipient_completion_confirmed' => (int) $match_recipient_completion_confirmed === 1,
            'current_user_confirmed' => $currentUserConfirmed,
            'other_party_confirmed' => $otherPartyConfirmed,
            'completed_at' => $match_completed_at,
            'updated_at' => $match_updated_at,
        ];
    }

    $stmt->close();
}

$matches_available = !empty($match_history);

$conn->close();

if (isset($_GET['update']) && $_GET['update'] === 'success') {
    $flash_message = 'Email updated successfully.';
    $flash_type = 'success';
}

if (isset($_GET['notification']) && $_GET['notification'] === 'accepted') {
    $flash_message = 'Request accepted. Contact details have been shared with both sides.';
    $flash_type = 'success';
    $default_panel = 'notifications';
} elseif (isset($_GET['notification']) && $_GET['notification'] === 'accepted_mail_warning') {
    $flash_message = 'Request accepted and saved, but one or both confirmation emails could not be sent.';
    $flash_type = 'warning';
    $default_panel = 'notifications';
} elseif (isset($_GET['notification']) && $_GET['notification'] === 'declined') {
    $flash_message = 'Notification declined.';
    $flash_type = 'danger';
    $default_panel = 'notifications';
} elseif (isset($_GET['notification']) && $_GET['notification'] === 'already_matched') {
    $flash_message = 'That request has already been matched or closed.';
    $flash_type = 'warning';
    $default_panel = 'notifications';
} elseif (isset($_GET['notification']) && $_GET['notification'] === 'donor_waiting') {
    $flash_message = 'You are still inside the 90-day waiting period after your last completed donation.';
    $flash_type = 'warning';
    $default_panel = 'notifications';
} elseif (isset($_GET['notification']) && $_GET['notification'] === 'donor_active_match') {
    $flash_message = 'You already have a matched donation waiting for completion confirmation.';
    $flash_type = 'warning';
    $default_panel = 'notifications';
} elseif (isset($_GET['notification']) && $_GET['notification'] === 'error') {
    $flash_message = 'Something went wrong while updating the request.';
    $flash_type = 'danger';
    $default_panel = 'notifications';
}

if (isset($_GET['completion'])) {
    if ($_GET['completion'] === 'completed') {
        $flash_message = 'Both parties confirmed the donation. The request is now marked completed.';
        $flash_type = 'success';
        $default_panel = 'matches';
    } elseif ($_GET['completion'] === 'confirmed') {
        $flash_message = 'Your completion confirmation was saved. Waiting for the other party to confirm.';
        $flash_type = 'success';
        $default_panel = 'matches';
    } elseif ($_GET['completion'] === 'already_completed') {
        $flash_message = 'This donation match is already completed.';
        $flash_type = 'warning';
        $default_panel = 'matches';
    } elseif ($_GET['completion'] === 'error') {
        $flash_message = 'Unable to update the completion status for that match.';
        $flash_type = 'danger';
        $default_panel = 'matches';
    }
}

if ($email_update_error !== '') {
    $default_panel = 'overview';
}

$pending_notifications_count = 0;
foreach ($notifications as $notification) {
    if (($notification['status'] ?? '') === 'pending') {
        $pending_notifications_count++;
    }
}

$profile_sections = [
    ['id' => 'overview', 'label' => 'Overview', 'count' => null],
];

if ($donor_info_available) {
    $profile_sections[] = ['id' => 'donations', 'label' => 'Donations', 'count' => count($donation_history)];
}

if ($request_info_available) {
    $profile_sections[] = ['id' => 'requests', 'label' => 'Requests', 'count' => count($request_history)];
}

if ($matches_available) {
    $profile_sections[] = ['id' => 'matches', 'label' => 'Matches', 'count' => count($match_history)];
}

$profile_sections[] = ['id' => 'notifications', 'label' => 'Notifications', 'count' => count($notifications)];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Profile</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <style>
        .profile-page {
            --profile-ink: #182230;
            --profile-muted: #667085;
            --profile-line: #e5e7eb;
            --profile-surface: #ffffff;
            --profile-soft: #f8fafc;
            --profile-red: #c03535;
            --profile-red-deep: #8f2323;
            --profile-blue: #184e77;
            --profile-blue-deep: #102a43;
            margin: 28px auto 48px;
            max-width: 1220px;
            padding: 0 20px;
        }

        .profile-body {
            background:
                radial-gradient(circle at top left, rgba(24, 78, 119, 0.14), transparent 28%),
                radial-gradient(circle at top right, rgba(192, 53, 53, 0.12), transparent 24%),
                linear-gradient(180deg, #f6f9fc 0%, #ffffff 220px, #f8fafc 100%);
        }

        .profile-page button {
            width: auto;
        }

        .profile-page h2,
        .profile-page h3 {
            text-align: left;
        }

        .profile-hero,
        .profile-tabs,
        .profile-panels {
            animation: profileLift 0.65s ease both;
        }

        .profile-tabs {
            animation-delay: 0.08s;
        }

        .profile-panels {
            animation-delay: 0.14s;
        }

        @keyframes profileLift {
            from {
                opacity: 0;
                transform: translateY(18px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .profile-flash {
            margin-bottom: 18px;
            padding: 14px 18px;
            border-radius: 18px;
            font-weight: 600;
        }

        .profile-flash.success {
            background: #ecfdf3;
            border: 1px solid #c9edd7;
            color: #146c43;
        }

        .profile-flash.danger {
            background: #fff1f2;
            border: 1px solid #fecdd3;
            color: #b42318;
        }

        .profile-flash.warning {
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
        }

        .profile-hero {
            position: relative;
            overflow: hidden;
            padding: 34px;
            border-radius: 34px;
            background:
                linear-gradient(135deg, var(--profile-blue-deep) 0%, var(--profile-blue) 46%, var(--profile-red) 100%);
            color: #ffffff;
            box-shadow: 0 34px 74px rgba(24, 42, 66, 0.18);
        }

        .profile-hero::before {
            content: "";
            position: absolute;
            right: -80px;
            top: -90px;
            width: 260px;
            height: 260px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
        }

        .profile-hero::after {
            content: "";
            position: absolute;
            left: -120px;
            bottom: -160px;
            width: 360px;
            height: 360px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
        }

        .profile-hero__inner {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(300px, 0.85fr);
            gap: 24px;
            align-items: end;
        }

        .profile-kicker {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            font-size: 0.84rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .profile-identity {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-top: 18px;
        }

        .profile-avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 76px;
            height: 76px;
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.16);
            color: #ffffff;
            font-size: 1.65rem;
            font-weight: 800;
            letter-spacing: 0.05em;
            backdrop-filter: blur(10px);
        }

        .profile-identity h1 {
            margin: 0;
            color: #ffffff;
            font-size: clamp(2rem, 4vw, 3.2rem);
            line-height: 1.02;
        }

        .profile-lead {
            margin: 10px 0 0;
            color: rgba(255, 255, 255, 0.9);
            font-size: 1.02rem;
            line-height: 1.72;
        }

        .profile-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 14px;
        }

        .profile-chip {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            padding: 0 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
            font-size: 0.88rem;
            font-weight: 600;
        }

        .profile-hero__panel {
            display: grid;
            gap: 14px;
        }

        .profile-stat-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .profile-stat {
            padding: 18px 16px;
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(8px);
        }

        .profile-stat strong {
            display: block;
            margin-bottom: 6px;
            font-size: 1.75rem;
            line-height: 1;
        }

        .profile-stat span {
            display: block;
            color: rgba(255, 255, 255, 0.84);
            line-height: 1.45;
        }

        .profile-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 22px;
        }

        .profile-tab {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-height: 48px;
            padding: 0 16px;
            border: 1px solid #d8e2e8;
            border-radius: 999px;
            background: #ffffff;
            color: var(--profile-ink);
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
        }

        .profile-tab:hover,
        .profile-tab:focus-visible {
            transform: translateY(-1px);
            border-color: #bfd1dc;
            outline: none;
        }

        .profile-tab.is-active {
            background: linear-gradient(135deg, var(--profile-blue) 0%, var(--profile-red) 100%);
            color: #ffffff;
            border-color: transparent;
            box-shadow: 0 18px 32px rgba(24, 78, 119, 0.18);
        }

        .profile-tab__count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.12);
            font-size: 0.82rem;
            font-weight: 800;
        }

        .profile-tab:not(.is-active) .profile-tab__count {
            background: #eef4f8;
            color: var(--profile-blue);
        }

        .profile-panels {
            margin-top: 22px;
        }

        .profile-panel {
            display: none;
        }

        .profile-panel.is-active {
            display: block;
        }

        .profile-panel-grid {
            display: grid;
            gap: 20px;
        }

        .profile-overview-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(320px, 0.95fr);
            gap: 20px;
        }

        .profile-stack {
            display: grid;
            gap: 20px;
        }

        .profile-card {
            padding: 28px;
            border-radius: 30px;
            background: var(--profile-surface);
            border: 1px solid #e6edf1;
            box-shadow: 0 22px 48px rgba(20, 34, 48, 0.08);
        }

        .profile-card__eyebrow {
            margin: 0 0 6px;
            color: var(--profile-blue);
            font-size: 0.83rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .profile-card h2 {
            margin: 0;
            color: var(--profile-ink);
            font-size: 1.85rem;
        }

        .profile-card__note {
            margin: 10px 0 0;
            color: var(--profile-muted);
            line-height: 1.72;
        }

        .profile-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-top: 20px;
        }

        .profile-detail {
            padding: 16px;
            border-radius: 20px;
            background: linear-gradient(180deg, #f9fbfc 0%, #ffffff 100%);
            border: 1px solid #e7edf0;
        }

        .profile-detail dt {
            margin: 0 0 6px;
            color: var(--profile-muted);
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .profile-detail dd {
            margin: 0;
            color: var(--profile-ink);
            font-weight: 700;
            line-height: 1.52;
            word-break: break-word;
        }

        .profile-mini-grid {
            display: grid;
            gap: 14px;
            margin-top: 20px;
        }

        .profile-mini-card {
            padding: 18px;
            border-radius: 22px;
            background: linear-gradient(180deg, #f9fbfc 0%, #ffffff 100%);
            border: 1px solid #e7edf0;
        }

        .profile-mini-card h3 {
            margin: 0 0 10px;
            color: var(--profile-ink);
            font-size: 1.02rem;
        }

        .profile-mini-card p {
            margin: 0;
            color: var(--profile-muted);
            line-height: 1.68;
        }

        .profile-highlight {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            margin-top: 12px;
            padding: 0 12px;
            border-radius: 999px;
            background: #eef5f9;
            color: var(--profile-blue);
            font-size: 0.84rem;
            font-weight: 700;
        }

        .profile-form {
            margin-top: 20px;
        }

        .profile-field {
            display: grid;
            gap: 8px;
        }

        .profile-field label {
            margin: 0;
            color: var(--profile-ink);
            font-weight: 700;
        }

        .profile-field input {
            min-height: 52px;
            margin: 0;
            padding: 14px 16px;
            border: 1px solid #d8e2e8;
            border-radius: 16px;
            background: #ffffff;
            color: var(--profile-ink);
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .profile-field input:focus {
            border-color: #7aa8bf;
            box-shadow: 0 0 0 4px rgba(24, 78, 119, 0.12);
            outline: none;
        }

        .profile-error {
            margin: 10px 0 0;
            color: #b42318;
            font-weight: 600;
        }

        .profile-save {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            margin-top: 16px;
            padding: 0 18px;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--profile-blue) 0%, var(--profile-red) 100%);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 16px 28px rgba(24, 78, 119, 0.16);
        }

        .profile-save:hover,
        .profile-save:focus-visible {
            transform: translateY(-1px);
            outline: none;
        }

        .history-stack {
            display: grid;
            gap: 16px;
            margin-top: 22px;
        }

        .history-entry {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fbfcfd 0%, #ffffff 100%);
            border: 1px solid #e5edf1;
        }

        .history-entry__header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .history-entry__identity {
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }

        .history-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 58px;
            min-height: 44px;
            padding: 0 16px;
            border-radius: 999px;
            background: #fee2e2;
            color: var(--profile-red-deep);
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: 0.04em;
        }

        .history-entry__identity h3 {
            margin: 0 0 6px;
            color: var(--profile-ink);
            font-size: 1.08rem;
        }

        .history-entry__identity p {
            margin: 0;
            color: var(--profile-muted);
            line-height: 1.6;
        }

        .history-meta-chip {
            display: inline-flex;
            align-items: center;
            min-height: 38px;
            padding: 0 14px;
            border-radius: 999px;
            background: #eef5f9;
            color: var(--profile-blue);
            font-weight: 700;
        }

        .history-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-top: 18px;
        }

        .history-meta {
            padding: 14px 16px;
            border-radius: 18px;
            background: #ffffff;
            border: 1px solid #e8eef1;
        }

        .history-meta__label {
            display: block;
            margin-bottom: 6px;
            color: var(--profile-muted);
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .history-meta__value {
            display: block;
            color: var(--profile-ink);
            font-weight: 700;
            line-height: 1.56;
            word-break: break-word;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 32px;
            padding: 0 12px;
            border-radius: 999px;
            font-size: 0.84rem;
            font-weight: 800;
            letter-spacing: 0.02em;
            text-transform: capitalize;
        }

        .status-badge.pending,
        .status-badge.in_process {
            background: #fff4db;
            color: #9a6700;
        }

        .status-badge.approved,
        .status-badge.completed,
        .status-badge.got_donor {
            background: #e8f7ee;
            color: #146c43;
        }

        .status-badge.rejected,
        .status-badge.not_completed {
            background: #fdecec;
            color: #b42318;
        }

        .status-badge.info {
            background: #e9f2ff;
            color: #1d4ed8;
        }

        .notification-stack {
            display: grid;
            gap: 16px;
            margin-top: 22px;
        }

        .notification-card {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fbfcfd 0%, #ffffff 100%);
            border: 1px solid #e5edf1;
        }

        .notification-card__header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        .notification-card__time {
            color: var(--profile-muted);
            font-size: 0.92rem;
            line-height: 1.5;
        }

        .notification-card p {
            margin: 14px 0 0;
            color: var(--profile-ink);
            line-height: 1.72;
        }

        .notification-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        .profile-link-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 14px;
            border-radius: 999px;
            font-weight: 700;
        }

        .profile-link-btn--accept {
            background: #e8f7ee;
            color: #146c43;
        }

        .profile-link-btn--decline {
            background: #fdecec;
            color: #b42318;
        }

        .profile-link-btn--complete {
            background: #e9f2ff;
            color: #1d4ed8;
            border: 0;
            cursor: pointer;
            font: inherit;
        }

        .completion-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 16px;
        }

        .completion-form {
            margin: 0;
        }

        .completion-note {
            margin: 16px 0 0;
            padding: 12px 14px;
            border-radius: 16px;
            background: #f8fafc;
            color: var(--profile-muted);
            line-height: 1.6;
        }

        .profile-empty {
            padding: 24px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fbfcfd 0%, #ffffff 100%);
            border: 1px dashed #d8e2e8;
            text-align: center;
        }

        .profile-empty h3 {
            margin: 0 0 10px;
            color: var(--profile-ink);
            font-size: 1.2rem;
        }

        .profile-empty p {
            margin: 0;
            color: var(--profile-muted);
            line-height: 1.72;
        }

        @media (max-width: 1040px) {
            .profile-hero__inner,
            .profile-overview-grid,
            .history-grid {
                grid-template-columns: 1fr;
            }

            .profile-stat-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        @media (max-width: 820px) {
            .profile-page {
                margin: 20px auto 36px;
                padding: 0 14px;
            }

            .profile-hero,
            .profile-card,
            .history-entry,
            .notification-card {
                padding: 22px 18px;
                border-radius: 24px;
            }

            .profile-stat-grid,
            .profile-detail-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .profile-identity {
                align-items: flex-start;
            }
        }

        @media (max-width: 620px) {
            .profile-stat-grid,
            .profile-detail-grid {
                grid-template-columns: 1fr;
            }

            .profile-identity {
                flex-direction: column;
            }

            .profile-tab {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
    <script>
        function showProfilePanel(panelId) {
            const tabs = document.querySelectorAll('[data-profile-tab]');
            const panels = document.querySelectorAll('[data-profile-panel]');

            panels.forEach(function (panel) {
                panel.classList.toggle('is-active', panel.dataset.profilePanel === panelId);
            });

            tabs.forEach(function (tab) {
                const isActive = tab.dataset.profileTab === panelId;
                tab.classList.toggle('is-active', isActive);
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });

            if (window.history.replaceState) {
                const hash = panelId === 'overview' ? '' : '#' + panelId;
                window.history.replaceState(null, '', window.location.pathname + window.location.search + hash);
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            const panels = Array.from(document.querySelectorAll('[data-profile-panel]')).map(function (panel) {
                return panel.dataset.profilePanel;
            });
            const defaultPanel = document.body.getAttribute('data-default-panel') || 'overview';
            const hashPanel = window.location.hash.replace('#', '');
            const initialPanel = panels.indexOf(hashPanel) !== -1
                ? hashPanel
                : (panels.indexOf(defaultPanel) !== -1 ? defaultPanel : 'overview');

            showProfilePanel(initialPanel);
        });
    </script>
</head>
<body class="profile-body" data-default-panel="<?php echo htmlspecialchars($default_panel); ?>">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="profile-page">
    <?php if ($flash_message !== ''): ?>
        <div class="profile-flash <?php echo htmlspecialchars($flash_type); ?>">
            <?php echo htmlspecialchars($flash_message); ?>
        </div>
    <?php endif; ?>

    <section class="profile-hero">
        <div class="profile-hero__inner">
            <div>
                <span class="profile-kicker">Profile Dashboard</span>
                <div class="profile-identity">
                    <div class="profile-avatar"><?php echo htmlspecialchars(profile_initials($name)); ?></div>
                    <div>
                        <h1><?php echo htmlspecialchars($name); ?></h1>
                        <p class="profile-lead">
                            Manage your account details, review your donor and request history, and stay on top of
                            incoming notifications from one place.
                        </p>
                        <div class="profile-chips">
                            <span class="profile-chip"><?php echo htmlspecialchars($email); ?></span>
                            <span class="profile-chip">User ID: <?php echo htmlspecialchars((string) $user_id); ?></span>
                            <span class="profile-chip"><?php echo $donor_info_available ? 'Donor history available' : 'No donor history yet'; ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <aside class="profile-hero__panel">
                <div class="profile-stat-grid">
                    <div class="profile-stat">
                        <strong><?php echo count($donation_history); ?></strong>
                        <span>Donation entries</span>
                    </div>
                    <div class="profile-stat">
                        <strong><?php echo count($request_history); ?></strong>
                        <span>Request entries</span>
                    </div>
                    <div class="profile-stat">
                        <strong><?php echo count($notifications); ?></strong>
                        <span>Total notifications</span>
                    </div>
                    <div class="profile-stat">
                        <strong><?php echo $pending_notifications_count; ?></strong>
                        <span>Pending actions</span>
                    </div>
                </div>
            </aside>
        </div>
    </section>

    <nav class="profile-tabs" aria-label="Profile sections">
        <?php foreach ($profile_sections as $section): ?>
            <button
                type="button"
                class="profile-tab"
                data-profile-tab="<?php echo htmlspecialchars($section['id']); ?>"
                aria-selected="false"
                onclick="showProfilePanel('<?php echo htmlspecialchars($section['id']); ?>')"
            >
                <span><?php echo htmlspecialchars($section['label']); ?></span>
                <?php if ($section['count'] !== null): ?>
                    <span class="profile-tab__count"><?php echo htmlspecialchars((string) $section['count']); ?></span>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
    </nav>

    <div class="profile-panels">
        <section class="profile-panel" data-profile-panel="overview">
            <div class="profile-overview-grid">
                <div class="profile-stack">
                    <article class="profile-card">
                        <p class="profile-card__eyebrow">Account</p>
                        <h2>User Details</h2>
                        <p class="profile-card__note">These are the main profile details currently associated with your account.</p>

                        <dl class="profile-detail-grid">
                            <div class="profile-detail">
                                <dt>Name</dt>
                                <dd><?php echo htmlspecialchars($name); ?></dd>
                            </div>
                            <div class="profile-detail">
                                <dt>Email</dt>
                                <dd><?php echo htmlspecialchars($email); ?></dd>
                            </div>
                            <div class="profile-detail">
                                <dt>Donation Entries</dt>
                                <dd><?php echo htmlspecialchars((string) count($donation_history)); ?></dd>
                            </div>
                            <div class="profile-detail">
                                <dt>Request Entries</dt>
                                <dd><?php echo htmlspecialchars((string) count($request_history)); ?></dd>
                            </div>
                        </dl>
                    </article>

                    <article class="profile-card">
                        <p class="profile-card__eyebrow">Update</p>
                        <h2>Update Email</h2>
                        <p class="profile-card__note">Keep your email current so request and notification follow-up still reaches you.</p>

                        <form class="profile-form" action="<?php echo htmlspecialchars(app_url('profile.php')); ?>" method="POST">
                            <div class="profile-field">
                                <label for="new-email">Email Address</label>
                                <input type="email" name="new_email" id="new-email" value="<?php echo htmlspecialchars($email); ?>" required>
                            </div>
                            <?php if ($email_update_error !== ''): ?>
                                <p class="profile-error"><?php echo htmlspecialchars($email_update_error); ?></p>
                            <?php endif; ?>
                            <button class="profile-save" type="submit">Save Email</button>
                        </form>
                    </article>
                </div>

                <article class="profile-card">
                    <p class="profile-card__eyebrow">Latest Activity</p>
                    <h2>Quick Snapshot</h2>
                    <p class="profile-card__note">The most recent donor and request records appear here for a fast overview.</p>

                    <div class="profile-mini-grid">
                        <?php if ($latest_donation !== null): ?>
                            <div class="profile-mini-card">
                                <h3>Latest Donation Entry</h3>
                                <p><strong>Blood Group:</strong> <?php echo htmlspecialchars($latest_donation['blood_group']); ?></p>
                                <p><strong>Created:</strong> <?php echo htmlspecialchars(profile_format_date($latest_donation['created_at'], 'F j, Y, g:i a')); ?></p>
                                <span class="profile-highlight">
                                    Last donated: <?php echo htmlspecialchars(profile_format_date($latest_donation['last_donation_date'])); ?>
                                </span>
                                <p><strong>Next eligible date:</strong> <?php echo htmlspecialchars(profile_donation_availability_text($latest_donation['last_donation_date'])); ?></p>
                            </div>
                        <?php else: ?>
                            <div class="profile-mini-card">
                                <h3>No Donation History Yet</h3>
                                <p>Your donor records will appear here once you register through the donate page.</p>
                            </div>
                        <?php endif; ?>

                        <?php if ($latest_request !== null): ?>
                            <div class="profile-mini-card">
                                <h3>Latest Blood Request</h3>
                                <p><strong>Blood Group:</strong> <?php echo htmlspecialchars($latest_request['blood_group']); ?></p>
                                <p><strong>Required Date:</strong> <?php echo htmlspecialchars(profile_format_date($latest_request['required_date'])); ?></p>
                                <span class="profile-highlight">
                                    Status: <?php echo htmlspecialchars(profile_status_label($latest_request['status'])); ?>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="profile-mini-card">
                                <h3>No Request History Yet</h3>
                                <p>Any blood requests you submit will show up here and in the request history section.</p>
                            </div>
                        <?php endif; ?>

                        <div class="profile-mini-card">
                            <h3>Notification Summary</h3>
                            <p>
                                You currently have <?php echo htmlspecialchars((string) $pending_notifications_count); ?>
                                pending notification<?php echo $pending_notifications_count === 1 ? '' : 's'; ?> that may need action.
                            </p>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <?php if ($donor_info_available): ?>
            <section class="profile-panel" data-profile-panel="donations">
                <div class="profile-panel-grid">
                    <article class="profile-card">
                        <p class="profile-card__eyebrow">History</p>
                        <h2>Donation History</h2>
                        <p class="profile-card__note">All donor profile entries for this account, ordered from newest to oldest.</p>

                        <div class="history-stack">
                            <?php foreach ($donation_history as $donation): ?>
                                <article class="history-entry">
                                    <div class="history-entry__header">
                                        <div class="history-entry__identity">
                                            <span class="history-badge"><?php echo htmlspecialchars($donation['blood_group']); ?></span>
                                            <div>
                                                <h3>Donation Entry #<?php echo htmlspecialchars((string) $donation['id']); ?></h3>
                                                <p>Created <?php echo htmlspecialchars(profile_format_date($donation['created_at'], 'F j, Y, g:i a')); ?></p>
                                            </div>
                                        </div>

                                        <span class="history-meta-chip">
                                            Last donation: <?php echo htmlspecialchars(profile_format_date($donation['last_donation_date'])); ?>
                                        </span>
                                    </div>

                                    <div class="history-grid">
                                        <div class="history-meta">
                                            <span class="history-meta__label">Contact</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($donation['contact']); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Email</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($donation['email']); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Address</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($donation['address']); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Next Eligible Donation</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars(profile_donation_availability_text($donation['last_donation_date'])); ?></span>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </article>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($request_info_available): ?>
            <section class="profile-panel" data-profile-panel="requests">
                <div class="profile-panel-grid">
                    <article class="profile-card">
                        <p class="profile-card__eyebrow">History</p>
                        <h2>Blood Request History</h2>
                        <p class="profile-card__note">Every blood request submitted through this account, with current status information.</p>

                        <div class="history-stack">
                            <?php foreach ($request_history as $request): ?>
                                <article class="history-entry">
                                    <div class="history-entry__header">
                                        <div class="history-entry__identity">
                                            <span class="history-badge"><?php echo htmlspecialchars($request['blood_group']); ?></span>
                                            <div>
                                                <h3>Request Entry #<?php echo htmlspecialchars((string) $request['id']); ?></h3>
                                                <p>Submitted <?php echo htmlspecialchars(profile_format_date($request['created_at'], 'F j, Y, g:i a')); ?></p>
                                            </div>
                                        </div>

                                        <span class="status-badge <?php echo htmlspecialchars(profile_status_class($request['status'])); ?>">
                                            <?php echo htmlspecialchars(profile_status_label($request['status'])); ?>
                                        </span>
                                    </div>

                                    <div class="history-grid">
                                        <div class="history-meta">
                                            <span class="history-meta__label">Required Date</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars(profile_format_date($request['required_date'])); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Contact</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($request['contact']); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Address</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($request['address']); ?></span>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </article>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($matches_available): ?>
            <section class="profile-panel" data-profile-panel="matches">
                <div class="profile-panel-grid">
                    <article class="profile-card">
                        <p class="profile-card__eyebrow">Completion</p>
                        <h2>Matched Donation Confirmations</h2>
                        <p class="profile-card__note">
                            After a donor is found, both the donor and requester must confirm that the donation is completed.
                            Once both confirmations are saved, the request status becomes Completed.
                        </p>

                        <div class="history-stack">
                            <?php foreach ($match_history as $match): ?>
                                <?php
                                $isCompleted = ($match['match_status'] ?? '') === 'completed' || ($match['request_status'] ?? '') === 'completed';
                                $canConfirmCompletion = !$isCompleted
                                    && ($match['match_status'] ?? '') === 'got_donor'
                                    && ($match['request_status'] ?? '') === 'got_donor'
                                    && !($match['current_user_confirmed'] ?? false);
                                ?>
                                <article class="history-entry">
                                    <div class="history-entry__header">
                                        <div class="history-entry__identity">
                                            <span class="history-badge"><?php echo htmlspecialchars($match['blood_group']); ?></span>
                                            <div>
                                                <h3>Matched Request #<?php echo htmlspecialchars((string) $match['request_id']); ?></h3>
                                                <p>
                                                    You are the <?php echo htmlspecialchars($match['user_role']); ?> for this matched donation.
                                                </p>
                                            </div>
                                        </div>

                                        <span class="status-badge <?php echo htmlspecialchars(profile_status_class($match['request_status'])); ?>">
                                            <?php echo htmlspecialchars(profile_status_label($match['request_status'])); ?>
                                        </span>
                                    </div>

                                    <div class="history-grid">
                                        <div class="history-meta">
                                            <span class="history-meta__label">Requester</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($match['recipient_name']); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Donor</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars($match['donor_name']); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Required Date</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars(profile_format_date($match['required_date'])); ?></span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Your Confirmation</span>
                                            <span class="history-meta__value">
                                                <?php echo ($match['current_user_confirmed'] ?? false) || $isCompleted ? 'Confirmed' : 'Not confirmed yet'; ?>
                                            </span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Other Party</span>
                                            <span class="history-meta__value">
                                                <?php echo ($match['other_party_confirmed'] ?? false) || $isCompleted ? 'Confirmed' : 'Waiting'; ?>
                                            </span>
                                        </div>
                                        <div class="history-meta">
                                            <span class="history-meta__label">Completed At</span>
                                            <span class="history-meta__value"><?php echo htmlspecialchars(profile_format_date($match['completed_at'], 'F j, Y, g:i a', 'Not completed yet')); ?></span>
                                        </div>
                                    </div>

                                    <?php if ($canConfirmCompletion): ?>
                                        <div class="completion-actions">
                                            <form class="completion-form" action="<?php echo htmlspecialchars(app_url('confirm_completion.php')); ?>" method="post">
                                                <input type="hidden" name="direct_donation_id" value="<?php echo htmlspecialchars((string) $match['id']); ?>">
                                                <button class="profile-link-btn profile-link-btn--complete" type="submit">
                                                    Confirm Donation Completed
                                                </button>
                                            </form>
                                        </div>
                                    <?php elseif ($isCompleted): ?>
                                        <p class="completion-note">Both sides have confirmed this donation. The request is completed.</p>
                                    <?php elseif ($match['current_user_confirmed'] ?? false): ?>
                                        <p class="completion-note">Your confirmation is saved. This request will become completed after the other party confirms.</p>
                                    <?php else: ?>
                                        <p class="completion-note">This match is not ready for completion confirmation yet.</p>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </article>
                </div>
            </section>
        <?php endif; ?>

        <section class="profile-panel" data-profile-panel="notifications">
            <div class="profile-panel-grid">
                <article class="profile-card">
                    <p class="profile-card__eyebrow">Inbox</p>
                    <h2>Notifications</h2>
                    <p class="profile-card__note">Messages related to requests and account activity appear here, with pending actions highlighted.</p>

                    <?php if (!empty($notifications)): ?>
                        <div class="notification-stack">
                            <?php foreach ($notifications as $notification): ?>
                                <article class="notification-card">
                                    <div class="notification-card__header">
                                        <span class="status-badge <?php echo htmlspecialchars(profile_status_class($notification['status'])); ?>">
                                            <?php echo htmlspecialchars(profile_status_label($notification['status'])); ?>
                                        </span>
                                        <span class="notification-card__time">
                                            <?php echo htmlspecialchars(profile_format_date($notification['created_at'], 'F j, Y, g:i a')); ?>
                                        </span>
                                    </div>

                                    <p><?php echo htmlspecialchars($notification['message']); ?></p>

                                    <?php if ($notification['status'] === 'pending'): ?>
                                        <div class="notification-actions">
                                            <a class="profile-link-btn profile-link-btn--accept" href="<?php echo htmlspecialchars(app_url('accept_request.php?notification_id=' . $notification['id'])); ?>">
                                                Accept
                                            </a>
                                            <a class="profile-link-btn profile-link-btn--decline" href="<?php echo htmlspecialchars(app_url('decline_request.php?notification_id=' . $notification['id'])); ?>">
                                                Decline
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="profile-empty">
                            <h3>No notifications yet</h3>
                            <p>Notifications related to blood requests and profile activity will appear here once they are available.</p>
                        </div>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
