<?php
// Всички тайни идват от Railway Variables. Тук няма пароли.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $_SERVER['HTTPS'] = 'on';
$env = static fn(string $k, string $d = ''): string => ($v = getenv($k)) === false || $v === '' ? $d : $v;
return [
    'timezone' => 'Europe/Sofia',
    'db' => [
        'host' => $env('MYSQLHOST', 'localhost'),
        'port' => (int)$env('MYSQLPORT', '3306'),
        'name' => $env('MYSQLDATABASE'),
        'user' => $env('MYSQLUSER'),
        'password' => $env('MYSQLPASSWORD'),
        'charset' => 'utf8mb4',
    ],
    'smtp' => [
        'host' => $env('SMTP_HOST'),
        'port' => (int)$env('SMTP_PORT', '587'),
        'secure' => $env('SMTP_SECURE', 'tls'),
        'username' => $env('SMTP_USERNAME'),
        'password' => $env('SMTP_PASSWORD'),
        'from_email' => $env('MAIL_FROM', $env('SMTP_USERNAME')),
        'from_name' => $env('MAIL_FROM_NAME', 'Поръчки от сайта'),
        'notify_email' => $env('NOTIFY_EMAIL'),
    ],
    'resend_api_key' => $env('RESEND_API_KEY'),
    'admin_password_hash' => '',
];
