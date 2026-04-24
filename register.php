<?php
session_start();
require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';

$username = '';
$password = '';
$email = '';
$name = '';
$username_err = '';
$password_err = '';
$email_err = '';
$name_err = '';
$register_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = trim((string) ($_POST['password'] ?? ''));

    if ($name === '') {
        $name_err = 'Please enter your name.';
    }

    if ($username === '') {
        $username_err = 'Please enter a username.';
    } else {
        $sql = 'SELECT id FROM users WHERE username = ?';
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                $username_err = 'This username is already taken.';
            }

            $stmt->close();
        } else {
            $register_error = 'Unable to validate the username right now.';
        }
    }

    if ($email === '') {
        $email_err = 'Please enter your email.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email_err = 'Please enter a valid email address.';
    } else {
        $sql = 'SELECT id FROM users WHERE email = ?';
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                $email_err = 'This email is already registered.';
            }

            $stmt->close();
        } else {
            $register_error = 'Unable to validate the email right now.';
        }
    }

    if ($password === '') {
        $password_err = 'Please enter a password.';
    } elseif (strlen($password) < 6) {
        $password_err = 'Password must have at least 6 characters.';
    }

    if ($name_err === '' && $username_err === '' && $email_err === '' && $password_err === '' && $register_error === '') {
        $sql = 'INSERT INTO users (username, password, email, name) VALUES (?, ?, ?, ?)';

        if ($stmt = $conn->prepare($sql)) {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $stmt->bind_param('ssss', $username, $hashedPassword, $email, $name);

            if ($stmt->execute()) {
                $_SESSION['user_id'] = (int) $conn->insert_id;
                $_SESSION['username'] = $username;
                $_SESSION['role'] = 'user';
                $stmt->close();
                $conn->close();
                app_redirect('index.php');
            }

            $register_error = 'Something went wrong while creating your account. Please try again.';
            $stmt->close();
        } else {
            $register_error = 'Unable to create your account right now.';
        }
    }

    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blood Bank Management System - Register</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;700&display=swap" rel="stylesheet">
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
        crossorigin="anonymous"
        referrerpolicy="no-referrer"
    >
    <style>
        :root {
            --bg: #2b2b2b;
            --panel: rgba(22, 22, 22, 0.82);
            --panel-border: rgba(255, 255, 255, 0.08);
            --accent: #ff2e7a;
            --accent-dark: #d81b61;
            --text: #ffffff;
            --muted: #ababab;
            --muted-strong: #d4d4d4;
            --input-bg: rgba(255, 255, 255, 0.03);
            --shadow: 0 32px 70px rgba(0, 0, 0, 0.38);
            --ok: #ffd7e8;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            min-height: 100%;
        }

        body {
            margin: 0;
            font-family: "Space Grotesk", sans-serif;
            background:
                radial-gradient(circle at top right, rgba(255, 46, 122, 0.16), transparent 32%),
                linear-gradient(145deg, #303030 0%, var(--bg) 45%, #222222 100%);
            color: var(--text);
            overflow-x: hidden;
        }

        body::before,
        body::after {
            content: "";
            position: fixed;
            pointer-events: none;
            z-index: 0;
        }

        body::before {
            top: 50%;
            left: clamp(-80px, -3vw, -20px);
            width: clamp(180px, 22vw, 300px);
            height: clamp(320px, 42vw, 520px);
            background: linear-gradient(180deg, rgba(255, 46, 122, 0.95), rgba(255, 46, 122, 0.58));
            clip-path: polygon(0 0, 100% 50%, 0 100%, 18% 50%);
            transform: translateY(-50%);
            filter: drop-shadow(0 0 28px rgba(255, 46, 122, 0.24));
        }

        body::after {
            right: -120px;
            bottom: -120px;
            width: 320px;
            height: 320px;
            background: radial-gradient(circle, rgba(255, 46, 122, 0.14) 0%, rgba(255, 46, 122, 0) 70%);
        }

        .register-page {
            position: relative;
            z-index: 1;
            flex: 1 0 auto;
            min-height: 0;
            display: grid;
            place-items: center;
            padding: 32px 20px;
        }

        .register-card {
            width: min(100%, 440px);
            padding: 36px 32px 28px;
            border-radius: 30px;
            background: var(--panel);
            border: 1px solid var(--panel-border);
            box-shadow: var(--shadow);
            backdrop-filter: blur(18px);
        }

        .register-kicker {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            background: rgba(255, 46, 122, 0.12);
            color: var(--ok);
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .register-title {
            margin: 16px 0 10px;
            color: var(--text);
            font-size: clamp(2rem, 5vw, 2.85rem);
            line-height: 1.02;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .register-subtitle {
            margin: 0 0 24px;
            color: var(--muted-strong);
            line-height: 1.7;
            font-size: 0.96rem;
        }

        .register-error {
            margin-bottom: 18px;
            padding: 12px 16px;
            border-radius: 16px;
            border: 1px solid rgba(255, 46, 122, 0.45);
            background: rgba(255, 46, 122, 0.1);
            color: #ffd3e2;
            font-size: 0.93rem;
            text-align: center;
        }

        .field {
            position: relative;
            margin-bottom: 14px;
        }

        .field-icon,
        .field-toggle {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            color: var(--accent);
            font-size: 1rem;
        }

        .field-icon {
            left: 22px;
            pointer-events: none;
        }

        .field-toggle {
            right: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: transparent;
            cursor: pointer;
            transition: color 0.25s ease, background-color 0.25s ease, transform 0.25s ease;
        }

        .field-toggle:hover,
        .field-toggle:focus-visible {
            color: #ff7dac;
            background: rgba(255, 46, 122, 0.1);
            outline: none;
        }

        .field-toggle:active {
            transform: translateY(-50%) scale(0.96);
        }

        .field input {
            width: 100%;
            min-height: 60px;
            padding: 0 56px 0 56px;
            border-radius: 999px;
            border: 2px solid var(--accent);
            background: var(--input-bg);
            color: var(--text);
            font: inherit;
            font-size: 0.98rem;
            letter-spacing: 0.02em;
            transition: border-color 0.25s ease, box-shadow 0.25s ease, background-color 0.25s ease;
        }

        .field input::placeholder {
            color: var(--muted);
        }

        .field input:focus {
            outline: none;
            background: rgba(255, 255, 255, 0.05);
            box-shadow: 0 0 0 4px rgba(255, 46, 122, 0.14), 0 0 24px rgba(255, 46, 122, 0.24);
        }

        .field input.field-input--error {
            border-color: #ff7dac;
            box-shadow: 0 0 0 3px rgba(255, 125, 172, 0.1);
        }

        .field-error {
            margin: 8px 0 0 18px;
            color: #ffd3e2;
            font-size: 0.88rem;
        }

        .register-note {
            margin: 10px 0 22px;
            color: var(--muted);
            font-size: 0.9rem;
            line-height: 1.6;
        }

        .register-button {
            width: 100%;
            min-height: 58px;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--accent) 0%, #ff4f93 100%);
            color: var(--text);
            font: inherit;
            font-size: 1rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            cursor: pointer;
            box-shadow: 0 20px 38px rgba(255, 46, 122, 0.3);
            transition: transform 0.25s ease, box-shadow 0.25s ease, filter 0.25s ease;
        }

        .register-button:hover,
        .register-button:focus-visible {
            transform: translateY(-2px);
            box-shadow: 0 24px 42px rgba(255, 46, 122, 0.38);
            filter: brightness(1.04);
            outline: none;
        }

        .register-button:active {
            transform: translateY(0);
        }

        .auth-links {
            margin: 24px 0 0;
            text-align: center;
            color: var(--muted);
            font-size: 0.95rem;
        }

        .auth-links a {
            color: var(--accent);
            font-weight: 700;
            text-decoration: none;
        }

        .auth-links a:hover,
        .auth-links a:focus-visible {
            color: #ff7dac;
            outline: none;
        }

        @media (max-width: 540px) {
            body::before {
                left: -90px;
                width: 170px;
                height: 260px;
                opacity: 0.92;
            }

            .register-card {
                padding: 30px 20px 24px;
                border-radius: 24px;
            }

            .register-title {
                letter-spacing: 0.08em;
            }
        }
    </style>
</head>
<body>
    <main class="register-page">
        <section class="register-card" aria-labelledby="register-title">
            <span class="register-kicker">Create Account</span>
            <h1 class="register-title" id="register-title">Register</h1>
            <p class="register-subtitle">
                Create your blood bank account to request blood, donate, and receive notifications from one private space.
            </p>

            <form action="<?php echo htmlspecialchars(app_url('register.php')); ?>" method="POST" novalidate>
                <?php if ($register_error !== ''): ?>
                    <div class="register-error"><?php echo htmlspecialchars($register_error); ?></div>
                <?php endif; ?>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-id-badge"></i>
                    </span>
                    <input
                        class="<?php echo $name_err !== '' ? 'field-input--error' : ''; ?>"
                        type="text"
                        id="name"
                        name="name"
                        placeholder="Full Name"
                        value="<?php echo htmlspecialchars($name); ?>"
                        autocomplete="name"
                        required
                    >
                    <?php if ($name_err !== ''): ?>
                        <p class="field-error"><?php echo htmlspecialchars($name_err); ?></p>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <input
                        class="<?php echo $username_err !== '' ? 'field-input--error' : ''; ?>"
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Username"
                        value="<?php echo htmlspecialchars($username); ?>"
                        autocomplete="username"
                        required
                    >
                    <?php if ($username_err !== ''): ?>
                        <p class="field-error"><?php echo htmlspecialchars($username_err); ?></p>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-envelope"></i>
                    </span>
                    <input
                        class="<?php echo $email_err !== '' ? 'field-input--error' : ''; ?>"
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Email Address"
                        value="<?php echo htmlspecialchars($email); ?>"
                        autocomplete="email"
                        required
                    >
                    <?php if ($email_err !== ''): ?>
                        <p class="field-error"><?php echo htmlspecialchars($email_err); ?></p>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-lock"></i>
                    </span>
                    <input
                        class="<?php echo $password_err !== '' ? 'field-input--error' : ''; ?>"
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Password"
                        autocomplete="new-password"
                        required
                    >
                    <button
                        class="field-toggle"
                        type="button"
                        id="password-toggle"
                        aria-label="Show password"
                        aria-pressed="false"
                    >
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                    </button>
                    <?php if ($password_err !== ''): ?>
                        <p class="field-error"><?php echo htmlspecialchars($password_err); ?></p>
                    <?php endif; ?>
                </div>

                <p class="register-note">Use at least 6 characters for your password. You can sign in with either your username or email after registration.</p>

                <button class="register-button" type="submit">Create Account</button>
            </form>

            <p class="auth-links">
                Already have an account?
                <a href="<?php echo htmlspecialchars(app_url('login.php')); ?>">Sign In</a>
            </p>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var passwordInput = document.getElementById('password');
            var toggleButton = document.getElementById('password-toggle');
            var toggleIcon = toggleButton ? toggleButton.querySelector('i') : null;

            if (!passwordInput || !toggleButton || !toggleIcon) {
                return;
            }

            toggleButton.addEventListener('click', function () {
                var isHidden = passwordInput.type === 'password';

                passwordInput.type = isHidden ? 'text' : 'password';
                toggleButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
                toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                toggleIcon.classList.toggle('fa-eye', !isHidden);
                toggleIcon.classList.toggle('fa-eye-slash', isHidden);
            });
        });
    </script>
</body>
</html>
