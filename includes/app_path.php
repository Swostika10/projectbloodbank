<?php

if (!function_exists('app_base_url')) {
    function app_base_url()
    {
        static $baseUrl = null;

        if ($baseUrl !== null) {
            return $baseUrl;
        }

        $projectRoot = realpath(__DIR__ . '/..');
        $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

        if ($projectRoot !== false && $documentRoot !== false) {
            $projectRoot = str_replace('\\', '/', $projectRoot);
            $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');

            if (strncasecmp($projectRoot, $documentRoot, strlen($documentRoot)) === 0) {
                $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
                $baseUrl = $relativePath === '' ? '' : '/' . $relativePath;

                return $baseUrl;
            }
        }

        if ($projectRoot !== false) {
            $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
            $projectDirectory = basename($projectRoot);
            $marker = '/' . $projectDirectory;
            $markerPosition = stripos($scriptName, $marker);

            if ($markerPosition !== false) {
                $baseUrl = substr($scriptName, 0, $markerPosition + strlen($marker));
                $baseUrl = rtrim($baseUrl, '/');

                return $baseUrl === '' ? '/' : $baseUrl;
            }
        }

        $scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $scriptDirectory = rtrim($scriptDirectory, '/.');
        $baseUrl = $scriptDirectory === '/' ? '' : $scriptDirectory;

        return $baseUrl;
    }
}

if (!function_exists('app_url')) {
    function app_url($path = '')
    {
        $baseUrl = app_base_url();
        $path = ltrim((string) $path, '/');

        if ($path === '') {
            return $baseUrl !== '' ? $baseUrl : '/';
        }

        return ($baseUrl !== '' ? $baseUrl : '') . '/' . $path;
    }
}

if (!function_exists('app_redirect')) {
    function app_redirect($path)
    {
        header('Location: ' . app_url($path));
        exit();
    }
}

if (!function_exists('app_absolute_url')) {
    function app_absolute_url($path = '')
    {
        $relativeUrl = app_url($path);

        if (preg_match('#^https?://#i', $relativeUrl)) {
            return $relativeUrl;
        }

        $isHttps = false;
        $httpsValue = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        if ($httpsValue !== '' && $httpsValue !== 'off') {
            $isHttps = true;
        }

        if (!$isHttps && isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443') {
            $isHttps = true;
        }

        $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwardedProto === 'https') {
            $isHttps = true;
        }

        $scheme = $isHttps ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        if ($host === '') {
            $host = 'localhost';
        }

        return $scheme . '://' . $host . $relativeUrl;
    }
}
