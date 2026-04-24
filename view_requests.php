<?php
session_start();
require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_SESSION['user_id'];
    $blood_group = $_POST['blood_group'];
    $units_requested = $_POST['units_requested'];

    $query = $conn->prepare("INSERT INTO blood_requests (user_id, blood_group, units_requested, request_date) VALUES (?, ?, ?, NOW())");
    $query->bind_param('isi', $user_id, $blood_group, $units_requested);
    if ($query->execute()) {
        echo "Request submitted successfully!";
    } else {
        echo "Error: " . $query->error;
    }
}
?>

<form action="<?php echo htmlspecialchars(app_url('view_requests.php')); ?>" method="POST">
    <label for="blood_group">Blood Group:</label>
    <select id="blood_group" name="blood_group" required>
        <option value="A+">A+</option>
        <option value="A-">A-</option>
        <option value="B+">B+</option>
        <option value="B-">B-</option>
        <option value="AB+">AB+</option>
        <option value="AB-">AB-</option>
        <option value="O+">O+</option>
        <option value="O-">O-</option>
    </select>
    <label for="units_requested">Units Requested:</label>
    <input type="number" id="units_requested" name="units_requested" required>
    <button type="submit">Request Blood</button>
</form>
