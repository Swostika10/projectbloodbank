<?php
session_start(); // Start the session
require_once __DIR__ . '/includes/app_path.php';
session_unset(); // Remove all session variables
session_destroy(); // Destroy the session

// Redirect to the login page
app_redirect('login.php');
?>
