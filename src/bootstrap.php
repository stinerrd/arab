<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Arab\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 5)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Наружу ошибки не показываем: текст исключения раскрывает пути и схему базы.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

date_default_timezone_set('Europe/Berlin');

if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header(
        "Content-Security-Policy: "
        . "default-src 'self'; "
        . "script-src 'self'; "
        . "style-src 'self'; "
        . "img-src 'self' data:; "
        . "font-src 'self'; "
        . "connect-src 'self'; "
        . "media-src 'self' blob:; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'none'"
    );
    header(
        'Permissions-Policy: '
        . 'camera=(), microphone=(self), geolocation=(), payment=(), usb=(), '
        . 'midi=(), magnetometer=(), gyroscope=(), accelerometer=(), display-capture=()'
    );
    // Страницы личные: общему кешу хранить их нельзя.
    header('Cache-Control: private, no-cache');
}
