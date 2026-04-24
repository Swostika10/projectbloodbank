<?php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

if (!function_exists('mail_helper_env')) {
    function mail_helper_env($key, $default = '')
    {
        $value = getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return $value;
    }
}

if (!function_exists('mail_helper_escape')) {
    function mail_helper_escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('application_mail_config')) {
    function application_mail_config()
    {
        $encryption = strtolower(trim((string) mail_helper_env('MAIL_ENCRYPTION', 'tls')));

        if ($encryption === 'ssl' || $encryption === 'smtps') {
            $mailerEncryption = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mailerEncryption = PHPMailer::ENCRYPTION_STARTTLS;
        }

        return [
            'host' => mail_helper_env('MAIL_HOST', 'smtp.gmail.com'),
            'username' => mail_helper_env('MAIL_USERNAME', 'fuzu079@gmail.com'),
            'password' => mail_helper_env('MAIL_PASSWORD', 'fxns rqpi shdt frgq'),
            'port' => (int) mail_helper_env('MAIL_PORT', $mailerEncryption === PHPMailer::ENCRYPTION_SMTPS ? '465' : '587'),
            'encryption' => $mailerEncryption,
            'from_address' => mail_helper_env('MAIL_FROM_ADDRESS', mail_helper_env('MAIL_USERNAME', 'fuzu079@gmail.com')),
            'from_name' => mail_helper_env('MAIL_FROM_NAME', 'Project Blood Bank'),
        ];
    }
}

if (!function_exists('send_application_mail')) {
    function send_application_mail($toEmail, $toName, $subject, $htmlBody, &$errorInfo = null, $plainTextBody = '')
    {
        $toEmail = trim((string) $toEmail);
        $toName = trim((string) $toName);
        $subject = trim((string) $subject);

        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            $errorInfo = 'Recipient email address is invalid.';
            return false;
        }

        $config = application_mail_config();
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['username'];
            $mail->Password = $config['password'];
            $mail->SMTPSecure = $config['encryption'];
            $mail->Port = (int) $config['port'];
            $mail->CharSet = 'UTF-8';

            $mail->setFrom($config['from_address'], $config['from_name']);
            $mail->addAddress($toEmail, $toName !== '' ? $toName : $toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $plainTextBody !== '' ? $plainTextBody : trim(preg_replace('/\s+/', ' ', strip_tags($htmlBody)));

            $mail->send();
            return true;
        } catch (Exception $exception) {
            $errorInfo = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $exception->getMessage();
            return false;
        }
    }
}
