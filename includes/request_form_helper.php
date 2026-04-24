<?php

if (!function_exists('request_form_ensure_schema')) {
    function request_form_ensure_schema($conn)
    {
        static $ensured = false;

        if ($ensured) {
            return true;
        }

        $columns = [
            'requisition_form_path' => "ALTER TABLE requests ADD COLUMN requisition_form_path VARCHAR(255) DEFAULT NULL AFTER longitude",
            'requisition_form_name' => "ALTER TABLE requests ADD COLUMN requisition_form_name VARCHAR(255) DEFAULT NULL AFTER requisition_form_path",
        ];

        foreach ($columns as $column => $alterSql) {
            $columnName = preg_replace('/[^a-z0-9_]/i', '', (string) $column);
            $result = $conn->query("SHOW COLUMNS FROM requests LIKE '" . $conn->real_escape_string($columnName) . "'");
            if ($result === false) {
                return false;
            }

            $exists = $result instanceof mysqli_result && $result->num_rows > 0;
            if ($result instanceof mysqli_result) {
                $result->free();
            }

            if (!$exists && !$conn->query($alterSql)) {
                return false;
            }
        }

        $ensured = true;
        return true;
    }
}

if (!function_exists('request_form_upload_relative_directory')) {
    function request_form_upload_relative_directory()
    {
        return 'uploads/request_forms';
    }
}

if (!function_exists('request_form_upload_directory')) {
    function request_form_upload_directory()
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'request_forms';
    }
}

if (!function_exists('request_form_allowed_mime_types')) {
    function request_form_allowed_mime_types()
    {
        return [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];
    }
}

if (!function_exists('request_form_upload_error_message')) {
    function request_form_upload_error_message($uploadError)
    {
        switch ((int) $uploadError) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'The requisition form is too large. Please upload a file under 8 MB.';
            case UPLOAD_ERR_PARTIAL:
                return 'The requisition form upload was interrupted. Please try again.';
            case UPLOAD_ERR_NO_FILE:
                return 'Please upload the blood requisition form from the medical provider.';
            default:
                return 'The requisition form could not be uploaded. Please try again.';
        }
    }
}

if (!function_exists('request_form_display_name')) {
    function request_form_display_name($filename)
    {
        $filename = trim((string) $filename);
        if ($filename === '') {
            return '';
        }

        $filename = basename($filename);
        $filename = preg_replace('/[^A-Za-z0-9._ -]/', '-', $filename);
        $filename = trim((string) $filename, " .-_");

        return $filename !== '' ? $filename : 'requisition-form';
    }
}

if (!function_exists('request_form_store_upload')) {
    function request_form_store_upload($file, &$storedRelativePath, &$storedOriginalName, &$errorMessage)
    {
        $storedRelativePath = '';
        $storedOriginalName = '';
        $errorMessage = '';

        if (!is_array($file)) {
            $errorMessage = 'Please upload the blood requisition form from the medical provider.';
            return false;
        }

        $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            $errorMessage = request_form_upload_error_message($uploadError);
            return false;
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            $errorMessage = 'The uploaded requisition form could not be verified.';
            return false;
        }

        $fileSize = (int) ($file['size'] ?? 0);
        if ($fileSize <= 0) {
            $errorMessage = 'The uploaded requisition form is empty.';
            return false;
        }

        if ($fileSize > 8 * 1024 * 1024) {
            $errorMessage = 'The requisition form is too large. Please upload a file under 8 MB.';
            return false;
        }

        $mimeTypes = request_form_allowed_mime_types();
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = (string) $finfo->file($tmpName);
        if (!isset($mimeTypes[$mimeType])) {
            $errorMessage = 'Please upload the requisition form as a PDF, JPG, or PNG file.';
            return false;
        }

        $uploadDirectory = request_form_upload_directory();
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
            $errorMessage = 'The server could not prepare secure storage for the requisition form.';
            return false;
        }

        try {
            $randomSuffix = bin2hex(random_bytes(12));
        } catch (Throwable $throwable) {
            $randomSuffix = uniqid('', true);
        }

        $extension = $mimeTypes[$mimeType];
        $storedFilename = date('Ymd_His') . '_' . preg_replace('/[^A-Za-z0-9]/', '', $randomSuffix) . '.' . $extension;
        $absolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . $storedFilename;

        if (!move_uploaded_file($tmpName, $absolutePath)) {
            $errorMessage = 'The requisition form could not be saved on the server.';
            return false;
        }

        $originalName = request_form_display_name((string) ($file['name'] ?? ''));
        if ($originalName === '') {
            $originalName = 'requisition-form.' . $extension;
        }

        $storedRelativePath = request_form_upload_relative_directory() . '/' . $storedFilename;
        $storedOriginalName = $originalName;

        return true;
    }
}

if (!function_exists('request_form_delete_file')) {
    function request_form_delete_file($relativePath)
    {
        $absolutePath = request_form_resolve_absolute_path($relativePath);
        if ($absolutePath !== null && is_file($absolutePath)) {
            @unlink($absolutePath);
        }
    }
}

if (!function_exists('request_form_resolve_absolute_path')) {
    function request_form_resolve_absolute_path($relativePath)
    {
        $relativePath = trim((string) $relativePath);
        if ($relativePath === '') {
            return null;
        }

        $baseDirectory = request_form_upload_directory();
        if (!is_dir($baseDirectory)) {
            return null;
        }

        $normalizedRelativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
        $absolutePath = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . ltrim($normalizedRelativePath, DIRECTORY_SEPARATOR));
        $allowedRoot = realpath($baseDirectory);

        if ($absolutePath === false || $allowedRoot === false) {
            return null;
        }

        $absoluteNormalized = str_replace('\\', '/', $absolutePath);
        $allowedNormalized = rtrim(str_replace('\\', '/', $allowedRoot), '/');

        if ($absoluteNormalized !== $allowedNormalized && strpos($absoluteNormalized, $allowedNormalized . '/') !== 0) {
            return null;
        }

        return $absolutePath;
    }
}

if (!function_exists('request_form_detect_mime_type')) {
    function request_form_detect_mime_type($absolutePath)
    {
        if (!is_file($absolutePath)) {
            return 'application/octet-stream';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = (string) $finfo->file($absolutePath);

        return $mimeType !== '' ? $mimeType : 'application/octet-stream';
    }
}
