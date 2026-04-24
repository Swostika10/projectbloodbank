<?php
session_start(); // Start the session
require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php'; // Include your database connection file

// Initialize variables for error messages
$login_error = "";
$login_identifier = "";
$login_notice = "";

if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $login_notice = "Your password has been reset. Please sign in with your new password.";
}

// Process form data when submitted
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $login_identifier = trim((string) ($_POST['username'] ?? ''));
    $password = trim($_POST['password']);

    // Fetch user details from the database
    $query = $conn->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
    if ($query === false) {
        die("Prepare failed: " . $conn->error);
    }

    $query->bind_param('ss', $login_identifier, $login_identifier);
    $query->execute();
    $result = $query->get_result();

    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();

        // Verify the hashed password
        if (password_verify($password, $user['password'])) {
            // Successful login: set session variables
            $_SESSION['user_id'] = $user['id']; // Store user ID
            $_SESSION['username'] = $user['username'];   // Store canonical username
            $_SESSION['role'] = $user['role'];    // Store user role

            // Redirect based on user role
            if ($user['role'] === 'admin') {
                app_redirect('dashboard.php');
            } else {
                app_redirect('index.php');
            }
        } else {
            $login_error = "Incorrect password.";
        }
    } else {
        $login_error = "No user found with that username or email.";
    }

    // Close the statement and connection
    $query->close();
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blood Bank Management System - Login</title>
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

        .login-page {
            position: relative;
            z-index: 1;
            flex: 1 0 auto;
            min-height: 0;
            display: grid;
            place-items: center;
            padding: 32px 20px;
        }

        .login-card {
            width: min(100%, 400px);
            padding: 38px 32px 28px;
            border-radius: 30px;
            background: var(--panel);
            border: 1px solid var(--panel-border);
            box-shadow: var(--shadow);
            backdrop-filter: blur(18px);
        }

        .login-title {
            margin: 0 0 28px;
            text-align: center;
            color: var(--text);
            font-size: clamp(2.2rem, 5vw, 3rem);
            font-weight: 700;
            letter-spacing: 0.18em;
            text-transform: uppercase;
        }

        .login-error {
            margin-bottom: 18px;
            padding: 12px 16px;
            border-radius: 16px;
            border: 1px solid rgba(255, 46, 122, 0.45);
            background: rgba(255, 46, 122, 0.1);
            color: #ffd3e2;
            font-size: 0.93rem;
            text-align: center;
        }

        .login-notice {
            margin-bottom: 18px;
            padding: 12px 16px;
            border-radius: 16px;
            border: 1px solid rgba(166, 242, 201, 0.34);
            background: rgba(86, 200, 140, 0.12);
            color: #d7ffe8;
            font-size: 0.93rem;
            text-align: center;
        }

        .field {
            position: relative;
            margin-bottom: 18px;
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

        .options-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin: 6px 0 22px;
            font-size: 0.92rem;
        }

        .remember-me {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--muted-strong);
            cursor: pointer;
        }

        .remember-me input {
            appearance: none;
            width: 18px;
            height: 18px;
            margin: 0;
            border: 2px solid var(--accent);
            border-radius: 5px;
            background: transparent;
            display: grid;
            place-items: center;
            cursor: pointer;
            transition: background-color 0.2s ease, box-shadow 0.2s ease;
        }

        .remember-me input::before {
            content: "";
            width: 9px;
            height: 9px;
            border-radius: 2px;
            background: var(--text);
            transform: scale(0);
            transition: transform 0.2s ease;
        }

        .remember-me input:checked {
            background: var(--accent);
            box-shadow: 0 0 0 4px rgba(255, 46, 122, 0.14);
        }

        .remember-me input:checked::before {
            transform: scale(1);
        }

        .auth-links a {
            color: var(--muted-strong);
            text-decoration: none;
            transition: color 0.2s ease;
        }

        .auth-links a:hover,
        .auth-links a:focus-visible {
            color: var(--text);
            outline: none;
        }

        .forgot-link {
            color: var(--muted-strong);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.2s ease;
        }

        .forgot-link:hover,
        .forgot-link:focus-visible {
            color: #ffffff;
            outline: none;
        }

        .sign-in-button {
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

        .sign-in-button:hover,
        .sign-in-button:focus-visible {
            transform: translateY(-2px);
            box-shadow: 0 24px 42px rgba(255, 46, 122, 0.38);
            filter: brightness(1.04);
            outline: none;
        }

        .sign-in-button:active {
            transform: translateY(0);
        }

        .auth-links {
            margin: 24px 0 0;
            text-align: center;
            color: var(--muted);
            font-size: 0.95rem;
        }

        .auth-links .register-link {
            color: var(--accent);
            font-weight: 700;
        }

        @media (max-width: 540px) {
            body {
                overflow-y: auto;
                overflow-x: hidden;
            }

            body::before {
                left: -90px;
                width: 170px;
                height: 260px;
                opacity: 0.92;
            }

            .login-card {
                padding: 30px 20px 24px;
                border-radius: 24px;
            }

            .login-title {
                margin-bottom: 24px;
                letter-spacing: 0.12em;
            }

            .options-row {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <main class="login-page">
        <section class="login-card" aria-labelledby="login-title">
            <h1 class="login-title" id="login-title">LOGIN</h1>

            <form action="<?php echo htmlspecialchars(app_url('login.php')); ?>" method="POST">
                <?php if (!empty($login_notice)) { ?>
                    <div class="login-notice"><?php echo htmlspecialchars($login_notice); ?></div>
                <?php } ?>

                <?php if (!empty($login_error)) { ?>
                    <div class="login-error"><?php echo htmlspecialchars($login_error); ?></div>
                <?php } ?>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Username or Email"
                        value="<?php echo htmlspecialchars($login_identifier); ?>"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-lock"></i>
                    </span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Password"
                        autocomplete="current-password"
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
                </div>

                <div class="options-row">
                    <label class="remember-me" for="remember">
                        <input type="checkbox" id="remember" name="remember">
                        <span>Remember me</span>
                    </label>

                    <a class="forgot-link" href="<?php echo htmlspecialchars(app_url('forgot_password.php')); ?>">Forgot password?</a>
                </div>

                <button class="sign-in-button" type="submit">Sign In</button>
            </form>

            <p class="auth-links">
                Don't have account?
                <a class="register-link" href="<?php echo htmlspecialchars(app_url('register.php')); ?>">Register</a>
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




                                                                                                                                            
