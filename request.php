<?php
// Start session and include database configuration
session_start();
require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';
require_once __DIR__ . '/includes/location_helpers.php';
require_once __DIR__ . '/includes/request_form_helper.php';
require_once __DIR__ . '/includes/request_expiry_helper.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    app_redirect('login.php');
}

request_expiry_mark_overdue_requests($conn);

$validBloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

// Define variables and initialize with empty values
$name = $blood_group = $contact = $address = $email = $required_date = '';
$latitude = $longitude = null;
$name_err = $blood_group_err = $contact_err = $address_err = $email_err = $required_date_err = $location_err = $requisition_form_err = '';
$request_submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';

if (!request_form_ensure_schema($conn)) {
    die('Unable to prepare request form storage. Please try again later.');
}

// Get user ID from session
$user_id = $_SESSION['user_id'];

// Fetch user details
$sql = "SELECT name, email FROM users WHERE id = ?";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($name, $email);
    $stmt->fetch();
    $stmt->close();
}

// Process form data when submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate blood group
    if (empty(trim($_POST['blood_group'] ?? ''))) {
        $blood_group_err = "Please select the blood group you need.";
    } else {
        $blood_group = trim((string) $_POST['blood_group']);
        if (!in_array($blood_group, $validBloodGroups, true)) {
            $blood_group_err = "Please select a valid blood group.";
        }
    }

    // Validate contact
    if (empty(trim($_POST['contact'] ?? ''))) {
        $contact_err = "Please enter your contact number.";
    } else {
        $contact = trim((string) $_POST['contact']);
        if (!preg_match("/^9[0-9]{9}$/", $contact)) {
            $contact_err = "Please enter a valid 10-digit contact number starting with 9.";
        }
    }

    // Validate address
    if (empty(trim($_POST['address'] ?? ''))) {
        $address_err = "Please enter your address.";
    } else {
        $address = trim((string) $_POST['address']);
    }

    if ($address_err === '') {
        $resolvedLocation = resolveLocationCoordinates(
            $address,
            $_POST['latitude'] ?? null,
            $_POST['longitude'] ?? null
        );

        if (isset($resolvedLocation['error'])) {
            $location_err = $resolvedLocation['error'];
        } else {
            $latitude = $resolvedLocation['latitude'];
            $longitude = $resolvedLocation['longitude'];
        }
    }

    // Validate required date
    if (empty(trim($_POST['required_date'] ?? ''))) {
        $required_date_err = "Please select the date you need the blood.";
    } else {
        $required_date = trim((string) $_POST['required_date']);
        $current_date = date("Y-m-d");

        // Ensure the required date is not in the past
        if ($required_date < $current_date) {
            $required_date_err = "Required date cannot be in the past.";
        }
    }

    $uploadedForm = $_FILES['requisition_form'] ?? null;
    if (!is_array($uploadedForm) || (int) ($uploadedForm['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $requisition_form_err = 'Please upload the blood requisition form from the medical provider.';
    }

    // Check input errors before inserting into the database
    if (empty($blood_group_err) && empty($contact_err) && empty($address_err) && empty($required_date_err) && empty($location_err) && empty($requisition_form_err)) {
        $requisition_form_path = '';
        $requisition_form_name = '';

        if (!request_form_store_upload($uploadedForm, $requisition_form_path, $requisition_form_name, $requisition_form_err)) {
            $requisition_form_path = '';
            $requisition_form_name = '';
        }
    }

    if (empty($blood_group_err) && empty($contact_err) && empty($address_err) && empty($required_date_err) && empty($location_err) && empty($requisition_form_err)) {
        $sql = "INSERT INTO requests (user_id, blood_group, contact, address, email, required_date, latitude, longitude, requisition_form_path, requisition_form_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("isssssddss", $user_id, $blood_group, $contact, $address, $email, $required_date, $latitude, $longitude, $requisition_form_path, $requisition_form_name);

            if ($stmt->execute()) {
                $stmt->close();
                $conn->close();
                app_redirect('request.php?submitted=1');
            }

            request_form_delete_file($requisition_form_path);
            $stmt->close();
            echo "Something went wrong. Please try again later.";
        } else {
            request_form_delete_file($requisition_form_path);
            echo 'Prepare failed: ' . htmlspecialchars($conn->error);
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Blood</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="<?php echo htmlspecialchars(app_url('location_picker.js')); ?>" defer></script>
    <style>
        .request-body {
            background:
                radial-gradient(circle at top left, rgba(207, 61, 60, 0.16), transparent 30%),
                linear-gradient(180deg, #fff6f4 0%, #ffffff 220px, #f7f8fb 100%);
        }

        .request-page {
            max-width: 1180px;
            margin: 28px auto 48px;
            padding: 0;
            background: transparent;
            box-shadow: none;
            text-align: left;
        }

        .request-shell {
            display: grid;
            grid-template-columns: minmax(320px, 0.95fr) minmax(0, 1.2fr);
            gap: 24px;
            align-items: start;
        }

        .request-story,
        .request-card {
            animation: requestRise 0.6s ease both;
        }

        .request-card {
            animation-delay: 0.1s;
        }

        @keyframes requestRise {
            from {
                opacity: 0;
                transform: translateY(18px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .request-story {
            position: sticky;
            top: 28px;
            overflow: hidden;
            padding: 34px;
            border-radius: 30px;
            background: linear-gradient(145deg, #7f1820 0%, #b72d33 58%, #e8735f 100%);
            color: #ffffff;
            box-shadow: 0 30px 70px rgba(146, 30, 30, 0.2);
        }

        .request-story::after {
            content: "";
            position: absolute;
            right: -90px;
            bottom: -120px;
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
        }

        .request-story__eyebrow {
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

        .request-story h1 {
            margin: 18px 0 14px;
            color: #ffffff;
            font-size: clamp(2rem, 4vw, 3.2rem);
            line-height: 1.05;
        }

        .request-story__lead {
            margin: 0;
            color: rgba(255, 255, 255, 0.9);
            font-size: 1.02rem;
            line-height: 1.7;
        }

        .request-highlights {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 14px;
            margin-top: 30px;
        }

        .request-highlight {
            padding: 18px;
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(6px);
        }

        .request-highlight strong {
            display: block;
            margin-bottom: 6px;
            font-size: 1rem;
        }

        .request-highlight span {
            display: block;
            color: rgba(255, 255, 255, 0.82);
            line-height: 1.55;
        }

        .request-card {
            padding: 32px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid #efe2de;
            box-shadow: 0 24px 56px rgba(29, 41, 57, 0.08);
        }

        .request-card__eyebrow {
            margin: 0 0 6px;
            color: #b72d33;
            font-size: 0.83rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .request-card h2 {
            margin: 0;
            color: #1f2937;
            text-align: left;
            font-size: 1.9rem;
        }

        .request-card__note {
            margin: 10px 0 0;
            color: #667085;
            line-height: 1.7;
        }

        .request-success {
            margin-top: 20px;
            padding: 16px 18px;
            border-radius: 18px;
            background: #ecfdf3;
            border: 1px solid #c9edd7;
            color: #146c43;
            font-weight: 600;
        }

        .request-form {
            margin-top: 26px;
        }

        .request-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .request-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .request-field--full {
            grid-column: 1 / -1;
        }

        .request-field label {
            margin: 0;
            color: #1f2937;
            font-weight: 700;
        }

        .request-field input,
        .request-field select,
        .request-field textarea {
            min-height: 52px;
            margin: 0;
            padding: 14px 16px;
            border: 1px solid #ead8d3;
            border-radius: 16px;
            background: #fffdfd;
            color: #1f2937;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.75);
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
        }

        .request-field textarea {
            min-height: 110px;
            resize: vertical;
        }

        .request-field input:focus,
        .request-field select:focus,
        .request-field textarea:focus {
            border-color: #d46969;
            box-shadow: 0 0 0 4px rgba(207, 61, 60, 0.12);
            outline: none;
            transform: translateY(-1px);
        }

        .request-field input[readonly] {
            background: #f8fafc;
            color: #475467;
        }

        .request-field .error {
            margin-top: -2px;
        }

        .request-map {
            margin-top: 8px;
        }

        .request-upload {
            padding: 18px;
            border: 1px dashed #d8b9b5;
            border-radius: 20px;
            background: linear-gradient(180deg, #fff7f6 0%, #fffdfd 100%);
        }

        .request-upload input[type="file"] {
            min-height: auto;
            padding: 12px;
            background: #ffffff;
        }

        .request-upload__hint {
            margin: 0;
            color: #667085;
            line-height: 1.6;
        }

        .request-submit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: auto;
            min-width: 190px;
            min-height: 54px;
            margin-top: 24px;
            padding: 0 24px;
            border-radius: 999px;
            background: linear-gradient(135deg, #b72d33 0%, #d6544d 100%);
            box-shadow: 0 16px 30px rgba(183, 45, 51, 0.18);
            font-weight: 700;
            transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
        }

        .request-submit:hover,
        .request-submit:focus-visible {
            background: linear-gradient(135deg, #a9272d 0%, #c94741 100%);
            transform: translateY(-2px);
            outline: none;
        }

        @media (max-width: 980px) {
            .request-shell {
                grid-template-columns: 1fr;
            }

            .request-story {
                position: static;
            }
        }

        @media (max-width: 720px) {
            .request-page {
                margin: 20px auto 36px;
            }

            .request-story,
            .request-card {
                padding: 24px 20px;
                border-radius: 24px;
            }

            .request-grid {
                grid-template-columns: 1fr;
            }

            .request-submit {
                width: 100%;
            }
        }
    </style>
</head>
<body class="request-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="container request-page">
    <div class="request-shell">
        <section class="request-story">
            <span class="request-story__eyebrow">Blood Request</span>
            <h1>Send one clear request with the exact details donors need.</h1>
            <p class="request-story__lead">
                Fill in the needed blood group, contact number, address, exact map location, and the date required.
                The form stays focused on just the essentials so the request can be submitted quickly.
            </p>

            <div class="request-highlights">
                <div class="request-highlight">
                    <strong>1. Share the requirement</strong>
                    <span>Select the blood group and the date the blood is needed.</span>
                </div>
                <div class="request-highlight">
                    <strong>2. Add a reachable contact</strong>
                    <span>Include a phone number and address so follow-up stays simple.</span>
                </div>
                <div class="request-highlight">
                    <strong>3. Mark the exact location</strong>
                    <span>Use the map to place the pin as accurately as possible.</span>
                </div>
            </div>
        </section>

        <section class="request-card">
            <p class="request-card__eyebrow">Request Form</p>
            <h2>Submit a Blood Request</h2>
            <p class="request-card__note">
                This page keeps the same request workflow you already had, just with a cleaner layout and clearer form structure.
            </p>

            <?php if ($request_submitted): ?>
                <div class="request-success">Your blood request was submitted successfully.</div>
            <?php endif; ?>

            <form class="request-form" action="<?php echo htmlspecialchars(app_url('request.php')); ?>" method="POST" enctype="multipart/form-data">
                <div class="request-grid">
                    <div class="request-field">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name); ?>" readonly>
                    </div>

                    <div class="request-field">
                        <label for="blood_group">Blood Group</label>
                        <select id="blood_group" name="blood_group" required>
                            <option value="">Select the blood group you need</option>
                            <?php foreach ($validBloodGroups as $group): ?>
                                <option value="<?php echo htmlspecialchars($group); ?>" <?php echo $blood_group === $group ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($group); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="error"><?php echo htmlspecialchars($blood_group_err); ?></span>
                    </div>

                    <div class="request-field">
                        <label for="contact">Contact Number</label>
                        <input type="tel" id="contact" name="contact" pattern="9[0-9]{9}" value="<?php echo htmlspecialchars($contact); ?>" required>
                        <span class="error"><?php echo htmlspecialchars($contact_err); ?></span>
                    </div>

                    <div class="request-field">
                        <label for="required_date">Required Date</label>
                        <input type="date" id="required_date" name="required_date" value="<?php echo htmlspecialchars($required_date); ?>" required>
                        <span class="error"><?php echo htmlspecialchars($required_date_err); ?></span>
                    </div>

                    <div class="request-field request-field--full">
                        <label for="address">Address</label>
                        <textarea id="address" name="address" required><?php echo htmlspecialchars($address); ?></textarea>
                        <span class="error"><?php echo htmlspecialchars($address_err); ?></span>
                    </div>

                    <div class="request-field request-field--full">
                        <label for="request-location-map">Exact Location on Map</label>
                        <div
                            class="location-picker request-map"
                            data-location-picker
                            data-address-input-id="address"
                            data-lookup-url="<?php echo htmlspecialchars(app_url('location_lookup.php')); ?>"
                        >
                            <div class="location-picker__actions">
                                <button type="button" class="location-picker__action" data-location-search>Find on map</button>
                                <button type="button" class="location-picker__action location-picker__action--secondary" data-location-current>Use my current location</button>
                            </div>
                            <p class="location-picker__hint">Search your address, then drag the pin or click the map to mark the exact spot.</p>
                            <div class="location-picker__map" id="request-location-map" data-location-map></div>
                            <input type="hidden" name="latitude" value="<?php echo htmlspecialchars($latitude !== null ? (string) $latitude : ''); ?>" data-location-latitude>
                            <input type="hidden" name="longitude" value="<?php echo htmlspecialchars($longitude !== null ? (string) $longitude : ''); ?>" data-location-longitude>
                            <p class="location-picker__status<?php echo $location_err !== '' ? ' is-error' : ''; ?>" data-location-status>
                                <?php echo htmlspecialchars($location_err !== '' ? $location_err : 'Search the address, click the map, or use your current location to place the pin.'); ?>
                            </p>
                            <p class="location-picker__coords" data-location-coords></p>
                        </div>
                    </div>

                    <div class="request-field request-field--full">
                        <label for="requisition_form">Medical Blood Requisition Form</label>
                        <div class="request-upload">
                            <input
                                type="file"
                                id="requisition_form"
                                name="requisition_form"
                                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                required
                            >
                            <p class="request-upload__hint">
                                Upload the hospital or medical firm blood requisition form as a PDF, JPG, or PNG file. This is required before your request can be submitted.
                            </p>
                        </div>
                        <span class="error"><?php echo htmlspecialchars($requisition_form_err); ?></span>
                    </div>
                </div>

                <button class="request-submit" type="submit">Submit Request</button>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
