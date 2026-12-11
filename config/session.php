<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'use_strict_mode' => true,
        'use_only_cookies' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => (
            isset($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
        ),
    ]);
}