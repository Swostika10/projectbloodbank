<?php
session_start();

require_once __DIR__ . '/includes/app_path.php';
require_once __DIR__ . '/includes/mail_helper.php';
include 'db_config.php';

$email = '';
$pageError = '';
$pageNotice = '';

if (isset($_GET['sent']) && $_GET['sent'] === '1') {
    $pageNotice = 'If an account exists for that email, a password reset link has been sent.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));

    if ($email === '') {
        $pageError = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pageError = 'Please enter a valid email address.';
    } else {
        $user = null;
        $userSql = 'SELECT id, name, email FROM users WHERE email = ? LIMIT 1';

        if ($userStmt = $conn->prepare($userSql)) {
            $userStmt->bind_param('s', $email);
            $userStmt->execute();
            $userResult = $userStmt->get_result();
            $user = $userResult instanceof mysqli_result ? $userResult->fetch_assoc() : null;
            $userStmt->close();
        } else {
            $pageError = 'Unable to start the password reset process right now.';
        }

        if ($pageError === '' && $user !== null) {
            try {
                $conn->begin_transaction();

                $invalidateSql = 'UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL';
                $invalidateStmt = $conn->prepare($invalidateSql);
                if ($invalidateStmt === false) {
                    throw new RuntimeException('Unable to invalidate prior reset links.');
                }

                $userId = (int) $user['id'];
                $invalidateStmt->bind_param('i', $userId);
                if (!$invalidateStmt->execute()) {
                    $invalidateStmt->close();
                    throw new RuntimeException('Unable to invalidate prior reset links.');
                }
                $invalidateStmt->close();

                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $insertSql = 'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))';
                $insertStmt = $conn->prepare($insertSql);
                if ($insertStmt === false) {
                    throw new RuntimeException('Unable to create a reset token.');
                }

                $insertStmt->bind_param('is', $userId, $tokenHash);
                if (!$insertStmt->execute()) {
                    $insertStmt->close();
                    throw new RuntimeException('Unable to save the reset token.');
                }
                $insertStmt->close();

                $conn->commit();

                $resetLink = app_absolute_url('reset_password.php?token=' . rawurlencode($token));
                $subject = 'Reset Your Password';
                $htmlBody = '
                    <html>
                    <body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.7;">
                        <p>Dear ' . mail_helper_escape($user['name']) . ',</p>
                        <p>We received a request to reset your Project Blood Bank password.</p>
                        <p>
                            <a href="' . mail_helper_escape($resetLink) . '" style="display: inline-block; padding: 12px 20px; border-radius: 999px; background: #ff2e7a; color: #ffffff; text-decoration: none; font-weight: 700;">
                                Reset Password
                            </a>
                        </p>
                        <p>If the button does not work, copy and paste this link into your browser:</p>
                        <p>' . mail_helper_escape($resetLink) . '</p>
                        <p>This reset link will expire in 1 hour.</p>
                        <p>If you did not request this, you can safely ignore the email.</p>
                        <p>Thank you,<br>Project Blood Bank</p>
                    </body>
                    </html>
                ';
                $plainTextBody = "Dear {$user['name']},\n\n" .
                    "We received a request to reset your Project Blood Bank password.\n\n" .
                    "Reset link: {$resetLink}\n\n" .
                    "This reset link will expire in 1 hour.\n" .
                    "If you did not request this, you can safely ignore this email.\n\n" .
                    "Thank you,\nProject Blood Bank";

                $mailError = '';
                if (!send_application_mail($user['email'], $user['name'], $subject, $htmlBody, $mailError, $plainTextBody)) {
                    error_log('Password reset mail failed for user ' . $userId . ': ' . $mailError);
                }
            } catch (Throwable $throwable) {
                $conn->rollback();
                $pageError = 'Unable to start the password reset process right now.';
            }
        }

        if ($pageError === '') {
            $conn->close();
            app_redirect('forgot_password.php?sent=1');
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
    <title>Blood Bank Management System - Forgot Password</title>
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
            width: min(100%, 430px);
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

        .auth-error,
        .auth-notice {
            margin-bottom: 18px;
            padding: 12px 16px;
            border-radius: 16px;
            font-size: 0.93rem;
            text-align: center;
        }

        .auth-error {
            border: 1px solid rgba(255, 46, 122, 0.45);
            background: rgba(255, 46, 122, 0.1);
            color: #ffd3e2;
        }

        .auth-notice {
            border: 1px solid rgba(166, 242, 201, 0.34);
            background: rgba(86, 200, 140, 0.12);
            color: #d7ffe8;
        }

        .field {
            position: relative;
            margin-bottom: 16px;
        }

        .field-icon {
            position: absolute;
            top: 50%;
            left: 22px;
            transform: translateY(-50%);
            color: var(--accent);
            font-size: 1rem;
            pointer-events: none;
        }

        .field input {
            width: 100%;
            min-height: 60px;
            padding: 0 20px 0 56px;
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
    <main class="auth-page">
        <section class="auth-card" aria-labelledby="forgot-password-title">
            <span class="auth-kicker">Account Recovery</span>
            <h1 class="auth-title" id="forgot-password-title">Forgot Password</h1>
            <p class="auth-subtitle">
                Enter the email used on your account and we will send you a secure link to reset your password.
            </p>

            <form action="<?php echo htmlspecialchars(app_url('forgot_password.php')); ?>" method="POST" novalidate>
                <?php if ($pageNotice !== ''): ?>
                    <div class="auth-notice"><?php echo htmlspecialchars($pageNotice); ?></div>
                <?php endif; ?>

                <?php if ($pageError !== ''): ?>
                    <div class="auth-error"><?php echo htmlspecialchars($pageError); ?></div>
                <?php endif; ?>

                <div class="field">
                    <span class="field-icon" aria-hidden="true">
                        <i class="fa-solid fa-envelope"></i>
                    </span>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Email Address"
                        value="<?php echo htmlspecialchars($email); ?>"
                        autocomplete="email"
                        required
                    >
                </div>

                <p class="auth-note">The reset link expires after 1 hour for security.</p>

                <button class="auth-button" type="submit">Send Reset Link</button>
            </form>

            <p class="auth-links">
                Remembered your password?
                <a href="<?php echo htmlspecialchars(app_url('login.php')); ?>">Back to Login</a>
            </p>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
