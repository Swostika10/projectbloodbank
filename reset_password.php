<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
include 'db_config.php';

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$newPassword = '';
$confirmPassword = '';
$pageError = '';
$passwordError = '';
$confirmPasswordError = '';
$resetRecord = null;

if ($token !== '') {
    $tokenHash = hash('sha256', $token);
    $resetSql = "
        SELECT pr.id, pr.user_id, pr.expires_at, u.name, u.email
        FROM password_resets pr
        JOIN users u ON pr.user_id = u.id
        WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
        LIMIT 1
    ";

    if ($resetStmt = $conn->prepare($resetSql)) {
        $resetStmt->bind_param('s', $tokenHash);
        $resetStmt->execute();
        $resetResult = $resetStmt->get_result();
        $resetRecord = $resetResult instanceof mysqli_result ? $resetResult->fetch_assoc() : null;
        $resetStmt->close();
    } else {
        $pageError = 'Unable to validate this reset link right now.';
    }
}

if ($token === '' || ($resetRecord === null && $pageError === '')) {
    $pageError = 'This password reset link is invalid or has expired.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = trim((string) ($_POST['password'] ?? ''));
    $confirmPassword = trim((string) ($_POST['confirm_password'] ?? ''));

    if ($resetRecord === null) {
        $pageError = 'This password reset link is invalid or has expired.';
    }

    if ($newPassword === '') {
        $passwordError = 'Please enter a new password.';
    } elseif (strlen($newPassword) < 6) {
        $passwordError = 'Password must have at least 6 characters.';
    }

    if ($confirmPassword === '') {
        $confirmPasswordError = 'Please confirm your new password.';
    } elseif ($newPassword !== '' && $newPassword !== $confirmPassword) {
        $confirmPasswordError = 'Passwords do not match.';
    }

    if ($pageError === '' && $passwordError === '' && $confirmPasswordError === '' && $resetRecord !== null) {
        try {
            $conn->begin_transaction();

            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $userId = (int) $resetRecord['user_id'];

            $updateUserSql = 'UPDATE users SET password = ? WHERE id = ?';
            $updateUserStmt = $conn->prepare($updateUserSql);
            if ($updateUserStmt === false) {
                throw new RuntimeException('Unable to update the user password.');
            }

            $updateUserStmt->bind_param('si', $hashedPassword, $userId);
            if (!$updateUserStmt->execute()) {
                $updateUserStmt->close();
                throw new RuntimeException('Unable to update the user password.');
            }
            $updateUserStmt->close();

            $markUsedSql = 'UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL';
            $markUsedStmt = $conn->prepare($markUsedSql);
            if ($markUsedStmt === false) {
                throw new RuntimeException('Unable to close outstanding reset links.');
            }

            $markUsedStmt->bind_param('i', $userId);
            if (!$markUsedStmt->execute()) {
                $markUsedStmt->close();
                throw new RuntimeException('Unable to close outstanding reset links.');
            }
            $markUsedStmt->close();

            $conn->commit();
            $conn->close();
            app_redirect('login.php?reset=success');
        } catch (Throwable $throwable) {
            $conn->rollback();
            $pageError = 'Unable to reset your password right now. Please try again.';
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
    <title>Blood Bank Management System - Reset Password</title>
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

        .auth-page {
            position: relative;
            z-index: 1;
            flex: 1 0 auto;
            min-height: 0;
            display: grid;
            place-items: center;
            padding: 32px 20px;
        }

        .auth-card {
            width: min(100%, 440px);
            padding: 36px 32px 28px;
            border-radius: 30px;
            background: var(--panel);
            border: 1px solid var(--panel-border);
            box-shadow: var(--shadow);
            backdrop-filter: blur(18px);
        }

        .auth-kicker {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            background: rgba(255, 46, 122, 0.12);
            color: #ffd7e8;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .auth-title {
            margin: 16px 0 10px;
            font-size: clamp(1.95rem, 5vw, 2.8rem);
            line-height: 1.02;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .auth-subtitle {
            margin: 0 0 24px;
            color: var(--muted-strong);
            line-height: 1.7;
            font-size: 0.96rem;
        }

        .auth-error {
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
            margin-bottom: 16px;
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

        .auth-note {
            margin: 8px 0 22px;
            color: var(--muted);
            font-size: 0.9rem;
            line-height: 1.65;
        }

        .auth-button {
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

        .auth-button:hover,
        .auth-button:focus-visible {
            transform: translateY(-2px);
            box-shadow: 0 24px 42px rgba(255, 46, 122, 0.38);
            filter: brightness(1.04);
            outline: none;
        }

        .auth-links {
            margin: 22px 0 0;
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
            .auth-card {
                padding: 30px 20px 24px;
                border-radius: 24px;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/navigation.php'; ?>

    <main class="auth-page">
        <section class="auth-card" aria-labelledby="reset-password-title">
            <span class="auth-kicker">Account Recovery</span>
            <h1 class="auth-title" id="reset-password-title">Reset Password</h1>
            <p class="auth-subtitle">
                <?php if ($resetRecord !== null): ?>
                    Create a new password for your account and use it the next time you sign in.
                <?php else: ?>
                    Request a fresh reset link to continue changing your password.
                <?php endif; ?>
            </p>

            <?php if ($pageError !== ''): ?>
                <div class="auth-error"><?php echo htmlspecialchars($pageError); ?></div>
            <?php endif; ?>

            <?php if ($resetRecord !== null): ?>
                <form action="<?php echo htmlspecialchars(app_url('reset_password.php')); ?>" method="POST" novalidate>
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                    <div class="field">
                        <span class="field-icon" aria-hidden="true">
                            <i class="fa-solid fa-lock"></i>
                        </span>
                        <input
                            class="<?php echo $passwordError !== '' ? 'field-input--error' : ''; ?>"
                            type="password"
                            id="password"
                            name="password"
                            placeholder="New Password"
                            autocomplete="new-password"
                            required
                        >
                        <button class="field-toggle" type="button" data-toggle-target="password" aria-label="Show password" aria-pressed="false">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        </button>
                        <?php if ($passwordError !== ''): ?>
                            <p class="field-error"><?php echo htmlspecialchars($passwordError); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="field">
                        <span class="field-icon" aria-hidden="true">
                            <i class="fa-solid fa-lock"></i>
                        </span>
                        <input
                            class="<?php echo $confirmPasswordError !== '' ? 'field-input--error' : ''; ?>"
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Confirm New Password"
                            autocomplete="new-password"
                            required
                        >
                        <button class="field-toggle" type="button" data-toggle-target="confirm_password" aria-label="Show password" aria-pressed="false">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        </button>
                        <?php if ($confirmPasswordError !== ''): ?>
                            <p class="field-error"><?php echo htmlspecialchars($confirmPasswordError); ?></p>
                        <?php endif; ?>
                    </div>

                    <p class="auth-note">Use at least 6 characters for your new password.</p>

                    <button class="auth-button" type="submit">Save New Password</button>
                </form>
            <?php endif; ?>

            <p class="auth-links">
                <?php if ($resetRecord !== null): ?>
                    Back to
                    <a href="<?php echo htmlspecialchars(app_url('login.php')); ?>">Login</a>
                <?php else: ?>
                    Need a new link?
                    <a href="<?php echo htmlspecialchars(app_url('forgot_password.php')); ?>">Request Reset Email</a>
                <?php endif; ?>
            </p>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var toggleButtons = document.querySelectorAll('[data-toggle-target]');

            toggleButtons.forEach(function (toggleButton) {
                var targetId = toggleButton.getAttribute('data-toggle-target');
                var targetInput = document.getElementById(targetId);
                var toggleIcon = toggleButton.querySelector('i');

                if (!targetInput || !toggleIcon) {
                    return;
                }

                toggleButton.addEventListener('click', function () {
                    var isHidden = targetInput.type === 'password';

                    targetInput.type = isHidden ? 'text' : 'password';
                    toggleButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
                    toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                    toggleIcon.classList.toggle('fa-eye', !isHidden);
                    toggleIcon.classList.toggle('fa-eye-slash', isHidden);
                });
            });
        });
    </script>
</body>
</html>
