<?php

if (!function_exists('request_match_context_key')) {
    function request_match_context_key()
    {
        return 'find_donors_request_id';
    }
}

if (!function_exists('request_match_context_set_request_id')) {
    function request_match_context_set_request_id($requestId)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $requestId = filter_var($requestId, FILTER_VALIDATE_INT);
        if ($requestId && $requestId > 0) {
            $_SESSION[request_match_context_key()] = (int) $requestId;
            return;
        }

        unset($_SESSION[request_match_context_key()]);
    }
}

if (!function_exists('request_match_context_get_request_id')) {
    function request_match_context_get_request_id()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        $requestId = filter_var($_SESSION[request_match_context_key()] ?? null, FILTER_VALIDATE_INT);
        return $requestId && $requestId > 0 ? (int) $requestId : null;
    }
}

if (!function_exists('request_match_context_clear')) {
    function request_match_context_clear()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[request_match_context_key()]);
        }
    }
}
