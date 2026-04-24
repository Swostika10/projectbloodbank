<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/location_helpers.php';

if (!isset($_SESSION['username'])) {
    app_redirect('login.php');
}

if (!function_exists('donate_screening_session_key')) {
    function donate_screening_session_key()
    {
        return 'donor_registration_screening_gate';
    }
}

if (!function_exists('donate_clear_screening_gate')) {
    function donate_clear_screening_gate()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[donate_screening_session_key()]);
        }
    }
}

if (!function_exists('donate_store_screening_gate')) {
    function donate_store_screening_gate($userId, array $screeningData, array $evaluation)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION[donate_screening_session_key()] = [
            'user_id' => (int) $userId,
            'screening' => $screeningData,
            'evaluation' => $evaluation,
            'checked_at' => time(),
        ];
    }
}

if (!function_exists('donate_get_screening_gate')) {
    function donate_get_screening_gate($userId)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        $gate = $_SESSION[donate_screening_session_key()] ?? null;
        if (!is_array($gate)) {
            return null;
        }

        if ((int) ($gate['user_id'] ?? 0) !== (int) $userId) {
            return null;
        }

        return $gate;
    }
}

if (!function_exists('donate_format_date')) {
    function donate_format_date($value, $fallback = 'Not recorded')
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('F j, Y', $timestamp) : $value;
    }
}

if (!function_exists('donate_next_eligible_date')) {
    function donate_next_eligible_date($lastDonationDate)
    {
        $lastDonationDate = trim((string) $lastDonationDate);
        if ($lastDonationDate === '') {
            return null;
        }

        $timestamp = strtotime($lastDonationDate . ' +90 days');
        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }
}

if (!function_exists('donate_pick_allowed_value')) {
    function donate_pick_allowed_value($value, array $allowed, $default = '')
    {
        $value = trim((string) $value);
        return in_array($value, $allowed, true) ? $value : $default;
    }
}

if (!function_exists('donate_evaluate_screening')) {
    function donate_evaluate_screening(array $screeningData)
    {
        $age = (int) ($screeningData['age'] ?? 0);

        if ($age < 18) {
            return [
                'eligible' => false,
                'code' => 'not_eligible',
                'label' => 'Not Eligible',
                'message' => 'You must be at least 18 years old to register as a blood donor.',
                'tone' => 'danger',
            ];
        }

        if (($screeningData['donation'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'temporarily_not_eligible',
                'label' => 'Temporarily Not Eligible',
                'message' => 'You donated blood recently. Please wait 90 days before registering again.',
                'tone' => 'warning',
            ];
        }

        if (($screeningData['healthy'] ?? 'yes') === 'no') {
            return [
                'eligible' => false,
                'code' => 'temporarily_not_eligible',
                'label' => 'Temporarily Not Eligible',
                'message' => 'You are not feeling healthy today, so donation should be postponed.',
                'tone' => 'warning',
            ];
        }

        if (($screeningData['disease'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'not_eligible',
                'label' => 'Not Eligible',
                'message' => 'A major disease such as HIV or Hepatitis makes blood donation unsafe.',
                'tone' => 'danger',
            ];
        }

        if (($screeningData['illness'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'temporarily_not_eligible',
                'label' => 'Temporarily Not Eligible',
                'message' => 'Recent illness means you should recover fully before donating blood.',
                'tone' => 'warning',
            ];
        }

        if (($screeningData['medication'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'needs_doctor_approval',
                'label' => 'Needs Doctor Approval',
                'message' => 'Please consult a doctor before registering as a donor while taking medication.',
                'tone' => 'info',
            ];
        }

        if (($screeningData['surgery'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'temporarily_not_eligible',
                'label' => 'Temporarily Not Eligible',
                'message' => 'Recent surgery requires recovery time before blood donation.',
                'tone' => 'warning',
            ];
        }

        if (($screeningData['anemia'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'not_eligible',
                'label' => 'Not Eligible',
                'message' => 'Anemia or low hemoglobin means you should not register as a donor right now.',
                'tone' => 'danger',
            ];
        }

        if (($screeningData['tattoo'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'temporarily_not_eligible',
                'label' => 'Temporarily Not Eligible',
                'message' => 'A recent tattoo requires a waiting period before blood donation.',
                'tone' => 'warning',
            ];
        }

        if (($screeningData['pregnant'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'not_eligible',
                'label' => 'Not Eligible',
                'message' => 'Pregnancy is a restriction for blood donation at this time.',
                'tone' => 'danger',
            ];
        }

        if (($screeningData['menstruation'] ?? 'no') === 'yes') {
            return [
                'eligible' => false,
                'code' => 'temporarily_not_eligible',
                'label' => 'Temporarily Not Eligible',
                'message' => 'Please try again after your cycle is complete.',
                'tone' => 'warning',
            ];
        }

        return [
            'eligible' => true,
            'code' => 'eligible',
            'label' => 'Eligible',
            'message' => 'You are eligible to continue. Please complete the donor details form below to register as a blood donor.',
            'tone' => 'success',
        ];
    }
}

if (isset($_GET['reset_screening']) && $_GET['reset_screening'] === '1') {
    donate_clear_screening_gate();
    app_redirect('donate.php');
}

$validBloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$validGenders = ['Male', 'Female', 'Other'];
$yesNoFields = [
    'donation' => 'no',
    'healthy' => 'yes',
    'disease' => 'no',
    'illness' => 'no',
    'medication' => 'no',
    'surgery' => 'no',
    'anemia' => 'no',
    'tattoo' => 'no',
    'pregnant' => 'no',
    'menstruation' => 'no',
];
$screeningLabels = [
    'donation' => 'Donated in the last 90 days?',
    'healthy' => 'Feeling healthy today?',
    'disease' => 'Any major disease such as HIV or Hepatitis?',
    'illness' => 'Recent illness?',
    'medication' => 'Taking medication?',
    'surgery' => 'Recent surgery?',
    'anemia' => 'Anemia or low hemoglobin?',
    'tattoo' => 'Tattoo in the last 6 months?',
    'pregnant' => 'Pregnant?',
    'menstruation' => 'Menstruating?',
];

$form_success = isset($_GET['registered']) && $_GET['registered'] === '1';
$form_updated = isset($_GET['updated']) && $_GET['updated'] === '1';
if ($form_success || $form_updated) {
    donate_clear_screening_gate();
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$username = trim((string) ($_SESSION['username'] ?? ''));
$userName = '';
$userEmail = '';
$userContact = '';

if ($userId) {
    $userStmt = $conn->prepare("
        SELECT id, name, email, contact
        FROM users
        WHERE id = ?
        LIMIT 1
    ");
    if ($userStmt) {
        $userStmt->bind_param('i', $userId);
        $userStmt->execute();
        $userStmt->bind_result($resolvedUserId, $userName, $userEmail, $userContact);
        if ($userStmt->fetch()) {
            $userId = (int) $resolvedUserId;
        }
        $userStmt->close();
    }
} elseif ($username !== '') {
    $userStmt = $conn->prepare("
        SELECT id, name, email, contact
        FROM users
        WHERE username = ?
        LIMIT 1
    ");
    if ($userStmt) {
        $userStmt->bind_param('s', $username);
        $userStmt->execute();
        $userStmt->bind_result($resolvedUserId, $userName, $userEmail, $userContact);
        if ($userStmt->fetch()) {
            $userId = (int) $resolvedUserId;
        }
        $userStmt->close();
    }
}

if (!$userId) {
    $conn->close();
    app_redirect('login.php');
}

$today = date('Y-m-d');
$existingDonorProfile = null;
$hasExistingDonorProfile = false;
$latestDonationDate = null;
$nextEligibleDate = null;
$donationDaysRemaining = 0;
$donorRegistrationBlocked = false;
$donorStatusMessage = '';
$donorStatusTone = 'info';

$existingDonorSql = "
    SELECT
        donors.id,
        donors.blood_group,
        donors.contact,
        donors.address,
        donors.email,
        donors.last_donation_date,
        donors.latitude,
        donors.longitude,
        latest.latest_donation_date
    FROM donors
    JOIN (
        SELECT user_id, MAX(id) AS latest_donor_id, MAX(last_donation_date) AS latest_donation_date
        FROM donors
        WHERE user_id = ?
        GROUP BY user_id
    ) latest ON latest.latest_donor_id = donors.id
    WHERE donors.user_id = ?
    LIMIT 1
";

if ($existingDonorStmt = $conn->prepare($existingDonorSql)) {
    $existingDonorStmt->bind_param('ii', $userId, $userId);
    $existingDonorStmt->execute();
    $existingDonorResult = $existingDonorStmt->get_result();
    $existingDonorProfile = $existingDonorResult instanceof mysqli_result ? $existingDonorResult->fetch_assoc() : null;
    $existingDonorStmt->close();
}

if ($existingDonorProfile !== null) {
    $hasExistingDonorProfile = true;
    $latestDonationDate = trim((string) ($existingDonorProfile['latest_donation_date'] ?: $existingDonorProfile['last_donation_date']));
    $nextEligibleDate = donate_next_eligible_date($latestDonationDate);

    if ($nextEligibleDate !== null && $nextEligibleDate > $today) {
        $donorRegistrationBlocked = true;
        $secondsRemaining = max(0, strtotime($nextEligibleDate) - strtotime($today));
        $donationDaysRemaining = (int) ceil($secondsRemaining / 86400);
        $donorStatusTone = 'warning';
        $donorStatusMessage = sprintf(
            'You last donated on %s. You can register/update your donor availability again from %s. %d day%s remaining.',
            donate_format_date($latestDonationDate),
            donate_format_date($nextEligibleDate),
            $donationDaysRemaining,
            $donationDaysRemaining === 1 ? '' : 's'
        );
        donate_clear_screening_gate();
    } elseif ($nextEligibleDate !== null) {
        $donorStatusMessage = sprintf(
            'You last donated on %s. Your 90-day wait ended on %s, so your donor profile is available for matching again.',
            donate_format_date($latestDonationDate),
            donate_format_date($nextEligibleDate)
        );
    } else {
        $donorStatusMessage = 'You already have a donor profile. Submitting this page will update your existing donor details instead of creating a duplicate.';
    }
}

$screeningData = [
    'name' => $userName,
    'age' => '',
    'gender' => 'Male',
    'contact' => $userContact ?? '',
];
foreach ($yesNoFields as $field => $default) {
    $screeningData[$field] = $default;
}

$screeningErrors = [
    'name' => '',
    'age' => '',
    'gender' => '',
    'contact' => '',
];
$screeningChecked = false;
$screeningEvaluation = null;
$eligibilityPassed = false;
$registrationError = '';

$storedGate = donate_get_screening_gate($userId);
if ($storedGate) {
    $screeningData = array_merge($screeningData, (array) ($storedGate['screening'] ?? []));
    $screeningEvaluation = is_array($storedGate['evaluation'] ?? null) ? $storedGate['evaluation'] : null;
    $screeningChecked = $screeningEvaluation !== null;
    $eligibilityPassed = (bool) ($screeningEvaluation['eligible'] ?? false);
}

$blood_group = '';
$contact = trim((string) ($screeningData['contact'] !== '' ? $screeningData['contact'] : $userContact));
$address = '';
$email = $userEmail;
$last_donation_date = '';
$latitude = null;
$longitude = null;

if ($hasExistingDonorProfile) {
    $blood_group = trim((string) ($existingDonorProfile['blood_group'] ?? ''));
    $contact = trim((string) ($existingDonorProfile['contact'] ?? $contact));
    $address = trim((string) ($existingDonorProfile['address'] ?? ''));
    $email = trim((string) ($existingDonorProfile['email'] ?: $userEmail));
    $last_donation_date = $latestDonationDate !== '' ? $latestDonationDate : trim((string) ($existingDonorProfile['last_donation_date'] ?? ''));
    $latitude = $existingDonorProfile['latitude'] ?? null;
    $longitude = $existingDonorProfile['longitude'] ?? null;
}

$blood_group_err = '';
$contact_err = '';
$address_err = '';
$email_err = '';
$last_donation_date_err = '';
$location_err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formStep = trim((string) ($_POST['form_step'] ?? ''));

    if ($donorRegistrationBlocked) {
        $registrationError = $donorStatusMessage !== ''
            ? $donorStatusMessage
            : 'You must wait 90 days after your last completed donation before registering as a donor again.';
        donate_clear_screening_gate();
        $eligibilityPassed = false;
    } elseif ($formStep === 'screening') {
        $screeningData['name'] = trim((string) ($_POST['screening_name'] ?? ''));
        $screeningData['age'] = trim((string) ($_POST['screening_age'] ?? ''));
        $screeningData['gender'] = donate_pick_allowed_value($_POST['screening_gender'] ?? '', $validGenders, '');
        $screeningData['contact'] = trim((string) ($_POST['screening_contact'] ?? ''));

        foreach ($yesNoFields as $field => $default) {
            $screeningData[$field] = donate_pick_allowed_value($_POST['screening_' . $field] ?? $default, ['yes', 'no'], $default);
        }

        if ($screeningData['name'] === '') {
            $screeningErrors['name'] = 'Please enter your name.';
        }

        if ($screeningData['age'] === '') {
            $screeningErrors['age'] = 'Please enter your age.';
        } elseif (!ctype_digit($screeningData['age'])) {
            $screeningErrors['age'] = 'Please enter a valid age.';
        }

        if ($screeningData['gender'] === '') {
            $screeningErrors['gender'] = 'Please select your gender.';
        }

        if ($screeningData['contact'] === '') {
            $screeningErrors['contact'] = 'Please enter your contact number.';
        } elseif (!preg_match('/^9[0-9]{9}$/', $screeningData['contact'])) {
            $screeningErrors['contact'] = 'Please enter a valid 10-digit contact number starting with 9.';
        }

        if (
            $screeningErrors['name'] === '' &&
            $screeningErrors['age'] === '' &&
            $screeningErrors['gender'] === '' &&
            $screeningErrors['contact'] === ''
        ) {
            $screeningEvaluation = donate_evaluate_screening($screeningData);
            $screeningChecked = true;
            $eligibilityPassed = (bool) ($screeningEvaluation['eligible'] ?? false);

            if ($eligibilityPassed) {
                donate_store_screening_gate($userId, $screeningData, $screeningEvaluation);
                $contact = $screeningData['contact'];
            } else {
                donate_clear_screening_gate();
            }
        } else {
            donate_clear_screening_gate();
        }
    } elseif ($formStep === 'registration') {
        $storedGate = donate_get_screening_gate($userId);
        if ($storedGate) {
            $screeningData = array_merge($screeningData, (array) ($storedGate['screening'] ?? []));
            $screeningEvaluation = is_array($storedGate['evaluation'] ?? null) ? $storedGate['evaluation'] : null;
            $screeningChecked = $screeningEvaluation !== null;
            $eligibilityPassed = (bool) ($screeningEvaluation['eligible'] ?? false);
        } else {
            $eligibilityPassed = false;
        }

        $blood_group = trim((string) ($_POST['blood_group'] ?? ''));
        $contact = trim((string) ($_POST['contact'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $last_donation_date = trim((string) ($_POST['last_donation_date'] ?? ''));
        if ($last_donation_date === '' && $hasExistingDonorProfile) {
            $last_donation_date = $latestDonationDate !== ''
                ? $latestDonationDate
                : trim((string) ($existingDonorProfile['last_donation_date'] ?? ''));
        }
        $latitude = $_POST['latitude'] ?? null;
        $longitude = $_POST['longitude'] ?? null;

        if (!$eligibilityPassed) {
            $registrationError = 'Complete the eligibility screening first and receive Eligible status before registering as a donor.';
        }

        if ($blood_group === '') {
            $blood_group_err = 'Please select your blood group.';
        } elseif (!in_array($blood_group, $validBloodGroups, true)) {
            $blood_group_err = 'Please select a valid blood group.';
        }

        if ($contact === '') {
            $contact_err = 'Please enter your contact number.';
        } elseif (!preg_match('/^9[0-9]{9}$/', $contact)) {
            $contact_err = 'Please enter a valid 10-digit contact number starting with 9.';
        }

        if ($address === '') {
            $address_err = 'Please enter your address.';
        }

        if ($address_err === '') {
            $resolvedLocation = resolveLocationCoordinates(
                $address,
                $latitude,
                $longitude
            );

            if (isset($resolvedLocation['error'])) {
                $location_err = $resolvedLocation['error'];
            } else {
                $latitude = $resolvedLocation['latitude'];
                $longitude = $resolvedLocation['longitude'];
            }
        }

        if ($email === '') {
            $email_err = 'Please enter your email address.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email_err = 'Please enter a valid email address.';
        }

        if ($last_donation_date !== '') {
            $currentDate = date('Y-m-d');
            $ninetyDaysAgo = date('Y-m-d', strtotime('-90 days'));

            if ($last_donation_date > $currentDate) {
                $last_donation_date_err = 'Last donation date cannot be in the future.';
            } elseif ($last_donation_date > $ninetyDaysAgo) {
                $nextEligibleFromPostedDate = donate_next_eligible_date($last_donation_date);
                $last_donation_date_err = 'You must wait 90 days after your previous donation before registering again.';
                if ($nextEligibleFromPostedDate !== null) {
                    $last_donation_date_err .= ' You can donate again from ' . donate_format_date($nextEligibleFromPostedDate) . '.';
                }
            }
        } else {
            $last_donation_date = null;
        }

        if (
            $registrationError === '' &&
            $blood_group_err === '' &&
            $contact_err === '' &&
            $address_err === '' &&
            $email_err === '' &&
            $last_donation_date_err === '' &&
            $location_err === ''
        ) {
            $saveSql = $hasExistingDonorProfile
                ? "
                    UPDATE donors
                    SET blood_group = ?, contact = ?, address = ?, email = ?, last_donation_date = ?, latitude = ?, longitude = ?
                    WHERE id = ? AND user_id = ?
                "
                : "
                    INSERT INTO donors (user_id, blood_group, contact, address, email, last_donation_date, latitude, longitude)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ";

            $stmt = $conn->prepare($saveSql);
            if ($stmt) {
                if ($hasExistingDonorProfile) {
                    $existingDonorId = (int) ($existingDonorProfile['id'] ?? 0);
                    $stmt->bind_param(
                        'sssssddii',
                        $blood_group,
                        $contact,
                        $address,
                        $email,
                        $last_donation_date,
                        $latitude,
                        $longitude,
                        $existingDonorId,
                        $userId
                    );
                } else {
                    $stmt->bind_param(
                        'isssssdd',
                        $userId,
                        $blood_group,
                        $contact,
                        $address,
                        $email,
                        $last_donation_date,
                        $latitude,
                        $longitude
                    );
                }

                if ($stmt->execute()) {
                    $stmt->close();
                    donate_clear_screening_gate();
                    $conn->close();
                    app_redirect($hasExistingDonorProfile ? 'donate.php?updated=1' : 'donate.php?registered=1');
                }

                $registrationError = 'Something went wrong while saving your donor registration. Please try again later.';
                $stmt->close();
            } else {
                $registrationError = 'Unable to prepare your donor registration right now.';
            }
        }
    }
}

$unlockDetailsForm = $eligibilityPassed && !$donorRegistrationBlocked;
$screeningStatusTone = trim((string) ($screeningEvaluation['tone'] ?? ''));
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donate Blood</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="<?php echo htmlspecialchars(app_url('location_picker.js')); ?>" defer></script>
    <style>
        .donate-body {
            background:
                radial-gradient(circle at top right, rgba(226, 172, 92, 0.18), transparent 26%),
                radial-gradient(circle at left center, rgba(183, 45, 51, 0.12), transparent 22%),
                linear-gradient(180deg, #fff9f2 0%, #fffdf9 220px, #f7f7f4 100%);
        }

        .donate-page {
            max-width: 1180px;
            margin: 26px auto 48px;
            padding: 0;
            background: transparent;
            box-shadow: none;
            text-align: left;
        }

        .donate-hero,
        .donate-layout {
            animation: donateLift 0.65s ease both;
        }

        .donate-layout {
            animation-delay: 0.12s;
        }

        @keyframes donateLift {
            from {
                opacity: 0;
                transform: translateY(18px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .donate-hero {
            position: relative;
            overflow: hidden;
            padding: 34px;
            border-radius: 34px;
            background:
                linear-gradient(130deg, #56161c 0%, #8b262d 48%, #c9443c 72%, #d5a34c 100%);
            color: #ffffff;
            box-shadow: 0 34px 70px rgba(101, 26, 26, 0.18);
        }

        .donate-hero::before {
            content: "";
            position: absolute;
            right: -70px;
            top: -60px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
        }

        .donate-hero::after {
            content: "";
            position: absolute;
            left: -90px;
            bottom: -120px;
            width: 320px;
            height: 320px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
        }

        .donate-hero__inner {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(280px, 0.8fr);
            gap: 24px;
            align-items: end;
        }

        .donate-kicker {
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

        .donate-hero h1 {
            margin: 18px 0 14px;
            color: #ffffff;
            font-size: clamp(2rem, 4vw, 3.45rem);
            line-height: 1.02;
        }

        .donate-hero__lead {
            max-width: 680px;
            margin: 0;
            color: rgba(255, 255, 255, 0.92);
            font-size: 1.03rem;
            line-height: 1.72;
        }

        .donate-hero__panel {
            padding: 22px;
            border-radius: 26px;
            background: rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(8px);
        }

        .donate-hero__panel h2 {
            margin: 0 0 14px;
            color: #ffffff;
            text-align: left;
            font-size: 1.25rem;
        }

        .donate-hero__list {
            display: grid;
            gap: 12px;
        }

        .donate-hero__item strong {
            display: block;
            margin-bottom: 4px;
            font-size: 0.98rem;
        }

        .donate-hero__item span {
            display: block;
            color: rgba(255, 255, 255, 0.82);
            line-height: 1.55;
        }

        .donate-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.18fr) minmax(280px, 0.72fr);
            gap: 24px;
            margin-top: 24px;
            align-items: start;
        }

        .donate-form-shell {
            padding: 30px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid #eee3d8;
            box-shadow: 0 24px 56px rgba(29, 41, 57, 0.08);
        }

        .donate-form-shell__eyebrow {
            margin: 0 0 6px;
            color: #9a5d0b;
            font-size: 0.83rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .donate-form-shell h2 {
            margin: 0;
            color: #1f2937;
            text-align: left;
            font-size: 1.95rem;
        }

        .donate-form-shell__note {
            margin: 10px 0 0;
            color: #667085;
            line-height: 1.72;
        }

        .donate-trigger-band {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-top: 20px;
            padding: 18px 20px;
            border-radius: 22px;
            background: linear-gradient(135deg, #fff6e9 0%, #fffdf9 100%);
            border: 1px solid #f0dfc9;
        }

        .donate-trigger-band p {
            margin: 0;
            color: #725844;
            line-height: 1.6;
        }

        .donate-trigger-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 0 20px;
            border-radius: 999px;
            background: linear-gradient(135deg, #8b262d 0%, #cf5a43 72%, #d5a34c 100%);
            color: #ffffff;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            box-shadow: 0 16px 28px rgba(158, 74, 35, 0.18);
        }

        .donate-trigger-btn:hover,
        .donate-trigger-btn:focus-visible {
            color: #ffffff;
            text-decoration: none;
            transform: translateY(-1px);
            outline: none;
        }

        .donate-banner,
        .donate-success {
            margin-top: 20px;
            padding: 16px 18px;
            border-radius: 18px;
            font-weight: 600;
            line-height: 1.6;
        }

        .donate-success {
            background: #f3fbef;
            border: 1px solid #d6e8c8;
            color: #315a1c;
        }

        .donate-banner--danger {
            background: #fff1f2;
            border: 1px solid #fecdd3;
            color: #b42318;
        }

        .donate-form {
            margin-top: 24px;
        }

        .donate-section + .donate-section {
            margin-top: 18px;
        }

        .donate-section {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fffdfa 0%, #fff7ef 100%);
            border: 1px solid #f1e2d5;
        }

        .donate-section--details {
            background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
            border-color: #dfe9f2;
        }

        .donate-section__header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }

        .donate-section__title {
            margin: 0;
            color: #1f2937;
            font-size: 1.08rem;
            font-weight: 800;
            letter-spacing: 0.01em;
        }

        .donate-section__intro {
            margin: 8px 0 0;
            color: #667085;
            line-height: 1.68;
        }

        .donate-step {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 78px;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            background: #fff3dd;
            color: #9a5d0b;
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .donate-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .donate-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .donate-field--full {
            grid-column: 1 / -1;
        }

        .donate-field label {
            margin: 0;
            color: #1f2937;
            font-weight: 700;
        }

        .donate-field input,
        .donate-field select,
        .donate-field textarea {
            min-height: 52px;
            margin: 0;
            padding: 14px 16px;
            border: 1px solid #e8d8c9;
            border-radius: 16px;
            background: #ffffff;
            color: #1f2937;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.85);
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
        }

        .donate-field textarea {
            min-height: 110px;
            resize: vertical;
        }

        .donate-field input:focus,
        .donate-field select:focus,
        .donate-field textarea:focus {
            border-color: #cf8d55;
            box-shadow: 0 0 0 4px rgba(213, 163, 76, 0.18);
            outline: none;
            transform: translateY(-1px);
        }

        .donate-field--readonly input {
            background: #f8fafc;
            color: #475467;
        }

        .donate-field .error {
            margin-top: -2px;
        }

        .donate-question-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .donate-question {
            padding: 16px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.75);
            border: 1px solid #f0dfd0;
        }

        .donate-question label {
            margin-bottom: 8px;
            line-height: 1.55;
        }

        .donate-status-card,
        .donate-locked-card,
        .donate-unlocked-card {
            margin-top: 18px;
            padding: 22px;
            border-radius: 24px;
            border: 1px solid transparent;
        }

        .donate-status-card h3,
        .donate-locked-card h3,
        .donate-unlocked-card h3,
        .donate-aside-card h3 {
            margin: 0 0 12px;
            text-align: left;
        }

        .donate-status-card p,
        .donate-locked-card p,
        .donate-unlocked-card p,
        .donate-aside-card p {
            margin: 0;
            line-height: 1.68;
        }

        .donate-status-card__meta {
            margin-top: 10px !important;
            font-weight: 700;
        }

        .donate-status-card--success,
        .donate-unlocked-card {
            background: #f3fbef;
            border-color: #d6e8c8;
            color: #315a1c;
        }

        .donate-status-card--warning {
            background: #fffbeb;
            border-color: #fde68a;
            color: #92400e;
        }

        .donate-status-card--danger,
        .donate-locked-card {
            background: #fff1f2;
            border-color: #fecdd3;
            color: #b42318;
        }

        .donate-status-card--info {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .donate-status-card__label {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            margin-bottom: 14px;
            padding: 0 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.72);
            font-size: 0.84rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .donate-status-card__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 16px;
        }

        .donate-secondary-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.06);
            color: inherit;
            font-weight: 700;
            text-decoration: none;
        }

        .donate-secondary-link:hover,
        .donate-secondary-link:focus-visible {
            color: inherit;
            text-decoration: none;
            transform: translateY(-1px);
            outline: none;
        }

        .donate-submit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: auto;
            min-width: 220px;
            min-height: 56px;
            margin-top: 24px;
            padding: 0 26px;
            border-radius: 999px;
            background: linear-gradient(135deg, #8b262d 0%, #cf5a43 72%, #d5a34c 100%);
            box-shadow: 0 18px 34px rgba(158, 74, 35, 0.18);
            font-weight: 700;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .donate-submit--details {
            background: linear-gradient(135deg, #184e77 0%, #0f766e 100%);
            box-shadow: 0 18px 34px rgba(24, 78, 119, 0.16);
        }

        .donate-submit:hover,
        .donate-submit:focus-visible {
            transform: translateY(-2px);
            outline: none;
        }

        .donate-side {
            display: grid;
            gap: 18px;
        }

        .donate-aside-card {
            padding: 22px;
            border-radius: 24px;
            background: #ffffff;
            border: 1px solid #eee3d8;
            box-shadow: 0 18px 40px rgba(29, 41, 57, 0.06);
        }

        .donate-aside-card--accent {
            background: linear-gradient(180deg, #fff7ea 0%, #fffdf8 100%);
        }

        .donate-checklist {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 12px;
        }

        .donate-checklist li {
            position: relative;
            padding-left: 24px;
            color: #344054;
            line-height: 1.6;
        }

        .donate-checklist li::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0.62em;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: linear-gradient(135deg, #c9443c 0%, #d5a34c 100%);
            transform: translateY(-50%);
        }

        @media (max-width: 980px) {
            .donate-hero__inner,
            .donate-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 720px) {
            .donate-page {
                margin: 20px auto 36px;
            }

            .donate-hero,
            .donate-form-shell,
            .donate-aside-card,
            .donate-section,
            .donate-status-card,
            .donate-locked-card,
            .donate-unlocked-card {
                padding: 22px 18px;
                border-radius: 24px;
            }

            .donate-grid,
            .donate-question-grid {
                grid-template-columns: 1fr;
            }

            .donate-section__header,
            .donate-trigger-band {
                flex-direction: column;
                align-items: flex-start;
            }

            .donate-submit,
            .donate-trigger-btn,
            .donate-secondary-link {
                width: 100%;
            }
        }
    </style>
</head>
<body class="donate-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container donate-page">
    <section class="donate-hero">
        <div class="donate-hero__inner">
            <div>
                <span class="donate-kicker">Donor Registration</span>
                <h1>Pass the donor screening first, then unlock the full registration form.</h1>
                <p class="donate-hero__lead">
                    This page now works in two clear steps. First, the screening form checks whether you are eligible to donate.
                    Only users who pass that screening can open the donor details form and finish registration.
                </p>
            </div>

            <div class="donate-hero__panel">
                <h2>What this flow now covers</h2>
                <div class="donate-hero__list">
                    <div class="donate-hero__item">
                        <strong>Step 1. Eligibility check</strong>
                        <span>Health screening questions decide whether you can continue right now.</span>
                    </div>
                    <div class="donate-hero__item">
                        <strong>Step 2. Donor profile</strong>
                        <span>Only eligible users can fill blood group, contact, and location details.</span>
                    </div>
                    <div class="donate-hero__item">
                        <strong>Step 3. Accurate matching</strong>
                        <span>Your saved donor profile becomes easier to match when urgent requests appear.</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="donate-layout">
        <section class="donate-form-shell">
            <p class="donate-form-shell__eyebrow">Donor Form</p>
            <h2><?php echo $hasExistingDonorProfile ? 'Manage Blood Donor Profile' : 'Register as a Blood Donor'; ?></h2>
            <p class="donate-form-shell__note">
                <?php if ($hasExistingDonorProfile): ?>
                    You already have a donor profile, so this page prevents duplicate registration and only allows updates when you are eligible.
                <?php else: ?>
                    Complete the screening first. The donor details form stays hidden until the screening result is marked Eligible.
                <?php endif; ?>
            </p>

            <div class="donate-trigger-band">
                <a class="donate-trigger-btn" href="<?php echo $donorRegistrationBlocked ? '#donor-waiting' : ($unlockDetailsForm ? '#donor-details' : '#donor-screening'); ?>">
                    <?php echo $donorRegistrationBlocked ? '90-Day Wait Active' : ($unlockDetailsForm ? 'Eligible to Continue' : 'Check Eligibility First'); ?>
                </a>
                <p>
                    <?php if ($donorRegistrationBlocked): ?>
                        Your donor profile stays locked until the 90-day waiting period ends.
                    <?php elseif ($unlockDetailsForm): ?>
                        Your screening is already complete, so this now jumps straight to the donor details form below.
                    <?php else: ?>
                        This button takes you straight to the screening form below. You must pass the screening before the
                        Donation Details section becomes available.
                    <?php endif; ?>
                </p>
            </div>

            <?php if ($form_success): ?>
                <div class="donate-success">
                    Your donor registration was submitted successfully.
                </div>
            <?php endif; ?>

            <?php if ($form_updated): ?>
                <div class="donate-success">
                    Your donor profile was updated successfully.
                </div>
            <?php endif; ?>

            <?php if ($registrationError !== ''): ?>
                <div class="donate-banner donate-banner--danger">
                    <?php echo htmlspecialchars($registrationError); ?>
                </div>
            <?php endif; ?>

            <?php if ($hasExistingDonorProfile): ?>
                <section class="donate-status-card donate-status-card--<?php echo htmlspecialchars($donorStatusTone); ?>" id="<?php echo $donorRegistrationBlocked ? 'donor-waiting' : 'donor-profile-status'; ?>">
                    <span class="donate-status-card__label"><?php echo $donorRegistrationBlocked ? 'Waiting Period' : 'Existing Donor Profile'; ?></span>
                    <h3>Donation Timing</h3>
                    <p><?php echo htmlspecialchars($donorStatusMessage); ?></p>
                    <?php if ($latestDonationDate !== ''): ?>
                        <p class="donate-status-card__meta">
                            Last donation: <?php echo htmlspecialchars(donate_format_date($latestDonationDate)); ?>
                            <?php if ($nextEligibleDate !== null): ?>
                                | Donate again from: <?php echo htmlspecialchars(donate_format_date($nextEligibleDate)); ?>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (!$unlockDetailsForm && !$donorRegistrationBlocked): ?>
                <form class="donate-form" id="donor-screening" action="<?php echo htmlspecialchars(app_url('donate.php')); ?>" method="post">
                    <input type="hidden" name="form_step" value="screening">

                    <section class="donate-section">
                        <div class="donate-section__header">
                            <div>
                                <h3 class="donate-section__title">Donor Eligibility Screening</h3>
                                <p class="donate-section__intro">
                                    This step is compulsory. Answer every question honestly so the system can decide whether you
                                    are eligible to register as a donor.
                                </p>
                            </div>
                            <span class="donate-step">Step 1</span>
                        </div>

                        <div class="donate-grid">
                            <div class="donate-field">
                                <label for="screening_name">Name</label>
                                <input type="text" id="screening_name" name="screening_name" value="<?php echo htmlspecialchars($screeningData['name']); ?>" required>
                                <span class="error"><?php echo htmlspecialchars($screeningErrors['name']); ?></span>
                            </div>

                            <div class="donate-field">
                                <label for="screening_age">Age</label>
                                <input type="number" id="screening_age" name="screening_age" min="0" value="<?php echo htmlspecialchars($screeningData['age']); ?>" required>
                                <span class="error"><?php echo htmlspecialchars($screeningErrors['age']); ?></span>
                            </div>

                            <div class="donate-field">
                                <label for="screening_gender">Gender</label>
                                <select id="screening_gender" name="screening_gender" required>
                                    <option value="">Select gender</option>
                                    <?php foreach ($validGenders as $gender): ?>
                                        <option value="<?php echo htmlspecialchars($gender); ?>" <?php echo $screeningData['gender'] === $gender ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($gender); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="error"><?php echo htmlspecialchars($screeningErrors['gender']); ?></span>
                            </div>

                            <div class="donate-field">
                                <label for="screening_contact">Contact</label>
                                <input type="tel" id="screening_contact" name="screening_contact" pattern="9[0-9]{9}" value="<?php echo htmlspecialchars($screeningData['contact']); ?>" required>
                                <span class="error"><?php echo htmlspecialchars($screeningErrors['contact']); ?></span>
                            </div>
                        </div>
                    </section>

                    <section class="donate-section">
                        <div class="donate-section__header">
                            <div>
                                <h3 class="donate-section__title">Health and Donation Questions</h3>
                                <p class="donate-section__intro">
                                    These answers determine whether the donation details form opens for you.
                                </p>
                            </div>
                        </div>

                        <div class="donate-question-grid">
                            <?php foreach ($screeningLabels as $field => $label): ?>
                                <div class="donate-question">
                                    <label for="screening_<?php echo htmlspecialchars($field); ?>"><?php echo htmlspecialchars($label); ?></label>
                                    <select id="screening_<?php echo htmlspecialchars($field); ?>" name="screening_<?php echo htmlspecialchars($field); ?>">
                                        <option value="yes" <?php echo $screeningData[$field] === 'yes' ? 'selected' : ''; ?>>Yes</option>
                                        <option value="no" <?php echo $screeningData[$field] === 'no' ? 'selected' : ''; ?>>No</option>
                                    </select>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <button class="donate-submit" type="submit">Check Eligibility</button>
                </form>
            <?php endif; ?>

            <?php if ($screeningChecked && $screeningEvaluation !== null): ?>
                <section class="donate-status-card donate-status-card--<?php echo htmlspecialchars($screeningStatusTone); ?>">
                    <span class="donate-status-card__label"><?php echo htmlspecialchars($screeningEvaluation['label']); ?></span>
                    <h3>Screening Result</h3>
                    <p><?php echo htmlspecialchars($screeningEvaluation['message']); ?></p>
                    <div class="donate-status-card__actions">
                        <?php if (!$unlockDetailsForm): ?>
                            <a class="donate-secondary-link" href="<?php echo htmlspecialchars(app_url('donate.php?reset_screening=1')); ?>">Retake Screening</a>
                        <?php else: ?>
                            <a class="donate-secondary-link" href="#donor-details">Continue to Donation Details</a>
                            <a class="donate-secondary-link" href="<?php echo htmlspecialchars(app_url('donate.php?reset_screening=1')); ?>">Reset Screening</a>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($unlockDetailsForm): ?>
                <section class="donate-unlocked-card" id="donor-details">
                    <h3><?php echo $hasExistingDonorProfile ? 'Update Donor Details' : 'Donation Details Unlocked'; ?></h3>
                    <p>
                        <?php if ($hasExistingDonorProfile): ?>
                            Your screening result is Eligible. You already have a donor profile, so this form will update
                            that profile instead of creating a duplicate donor registration.
                        <?php else: ?>
                            Your screening result is Eligible. Complete the form below to register yourself as a blood donor.
                        <?php endif; ?>
                        Every field in this donor form is required except the last donation date.
                    </p>
                </section>

                <form class="donate-form" action="<?php echo htmlspecialchars(app_url('donate.php')); ?>" method="post">
                    <input type="hidden" name="form_step" value="registration">

                    <section class="donate-section donate-section--details">
                        <div class="donate-section__header">
                            <div>
                                <h3 class="donate-section__title">Donation Details</h3>
                                <p class="donate-section__intro">
                                    This section stays hidden until eligibility is confirmed. Fill it completely to finish registration.
                                </p>
                            </div>
                            <span class="donate-step">Step 2</span>
                        </div>

                        <div class="donate-grid">
                            <div class="donate-field donate-field--readonly">
                                <label for="registered_name">Account Name</label>
                                <input type="text" id="registered_name" value="<?php echo htmlspecialchars($screeningData['name']); ?>" readonly>
                            </div>

                            <div class="donate-field">
                                <label for="blood_group">Blood Group</label>
                                <select id="blood_group" name="blood_group" required>
                                    <option value="">Select your blood group</option>
                                    <?php foreach ($validBloodGroups as $group): ?>
                                        <option value="<?php echo htmlspecialchars($group); ?>" <?php echo $blood_group === $group ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($group); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="error"><?php echo htmlspecialchars($blood_group_err); ?></span>
                            </div>

                            <div class="donate-field">
                                <label for="contact">Contact Number</label>
                                <input type="tel" id="contact" name="contact" pattern="9[0-9]{9}" value="<?php echo htmlspecialchars($contact); ?>" required>
                                <span class="error"><?php echo htmlspecialchars($contact_err); ?></span>
                            </div>

                            <div class="donate-field">
                                <label for="email">Email</label>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                                <span class="error"><?php echo htmlspecialchars($email_err); ?></span>
                            </div>

                            <div class="donate-field donate-field--full">
                                <label for="address">Address</label>
                                <textarea id="address" name="address" required><?php echo htmlspecialchars($address); ?></textarea>
                                <span class="error"><?php echo htmlspecialchars($address_err); ?></span>
                            </div>

                            <div class="donate-field">
                                <label for="last_donation_date">Last Donation Date</label>
                                <input type="date" id="last_donation_date" name="last_donation_date" value="<?php echo htmlspecialchars((string) $last_donation_date); ?>">
                                <span class="error"><?php echo htmlspecialchars($last_donation_date_err); ?></span>
                            </div>
                        </div>
                    </section>

                    <section class="donate-section donate-section--details">
                        <div class="donate-section__header">
                            <div>
                                <h3 class="donate-section__title">Location Details</h3>
                                <p class="donate-section__intro">
                                    Mark the exact place where you can be reached, so donor matching stays more useful.
                                </p>
                            </div>
                        </div>

                        <div class="donate-grid">
                            <div class="donate-field donate-field--full">
                                <label for="donor-location-map">Exact Location on Map</label>
                                <div
                                    class="location-picker"
                                    data-location-picker
                                    data-address-input-id="address"
                                    data-lookup-url="<?php echo htmlspecialchars(app_url('location_lookup.php')); ?>"
                                >
                                    <div class="location-picker__actions">
                                        <button type="button" class="location-picker__action" data-location-search>Find on map</button>
                                        <button type="button" class="location-picker__action location-picker__action--secondary" data-location-current>Use my current location</button>
                                    </div>
                                    <p class="location-picker__hint">Search your address, then drag the pin or click the map to mark the exact spot.</p>
                                    <div class="location-picker__map" id="donor-location-map" data-location-map></div>
                                    <input type="hidden" name="latitude" value="<?php echo htmlspecialchars($latitude !== null ? (string) $latitude : ''); ?>" data-location-latitude>
                                    <input type="hidden" name="longitude" value="<?php echo htmlspecialchars($longitude !== null ? (string) $longitude : ''); ?>" data-location-longitude>
                                    <p class="location-picker__status<?php echo $location_err !== '' ? ' is-error' : ''; ?>" data-location-status>
                                        <?php echo htmlspecialchars($location_err !== '' ? $location_err : 'Search the address, click the map, or use your current location to place the pin.'); ?>
                                    </p>
                                    <p class="location-picker__coords" data-location-coords></p>
                                </div>
                            </div>
                        </div>
                    </section>

                    <button class="donate-submit donate-submit--details" type="submit">
                        <?php echo $hasExistingDonorProfile ? 'Update Donor Profile' : 'Register as Donor'; ?>
                    </button>
                </form>
            <?php else: ?>
                <section class="donate-locked-card">
                    <?php if ($donorRegistrationBlocked): ?>
                        <h3>Donation Details Are Locked Until <?php echo htmlspecialchars(donate_format_date($nextEligibleDate)); ?></h3>
                        <p>
                            <?php echo htmlspecialchars($donorStatusMessage); ?>
                        </p>
                    <?php else: ?>
                        <h3>Donation Details Are Locked</h3>
                        <p>
                            The current donor details form stays hidden until your screening result is Eligible. If the result is
                            Temporarily Not Eligible, Not Eligible, or Needs Doctor Approval, you will not be able to register as a donor yet.
                        </p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </section>

        <aside class="donate-side">
            <section class="donate-aside-card donate-aside-card--accent">
                <h3>Before You Submit</h3>
                <ul class="donate-checklist">
                    <li>Complete the compulsory screening before expecting the donor form to appear.</li>
                    <li>If you completed a donation, wait 90 days before becoming available again.</li>
                    <li>Use a phone number and address that can be reached quickly in an emergency.</li>
                    <li>Place the map pin as accurately as possible for smarter donor matching.</li>
                </ul>
            </section>

            <section class="donate-aside-card">
                <h3>How eligibility works now</h3>
                <p>
                    The screening answers decide whether you can continue. Only an Eligible result unlocks the donor registration
                    form. If you already donated recently, the 90-day waiting period also keeps the form closed until your next
                    eligible date.
                </p>
            </section>

            <section class="donate-aside-card">
                <h3>Donation Reminder</h3>
                <p>
                    Registering here helps the system know you are available, but it only remains useful when your donor
                    profile, contact details, and location stay accurate.
                </p>
            </section>
        </aside>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
