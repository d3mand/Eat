<?php
/**
 * Copy this file to ../private/config.php (outside public_html) and fill in values.
 * Do not upload real credentials inside the public_html directory.
 */
return [
    'timezone' => 'Europe/Sofia',

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'YOUR_MYSQL_DATABASE',
        'user' => 'YOUR_MYSQL_USERNAME',
        'password' => 'YOUR_MYSQL_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    'smtp' => [
        'host' => 'mail.example.com',
        'port' => 587,
        // Use 'tls' for STARTTLS/587 or 'ssl' for implicit TLS/465.
        'secure' => 'tls',
        'username' => 'orders@example.com',
        'password' => 'YOUR_MAILBOX_PASSWORD',
        'from_email' => 'orders@example.com',
        'from_name' => 'Поръчки от сайта',
        'notify_email' => 'YOUR_NOTIFICATION_EMAIL',
    ],

    // Create a hash with: php -r "echo password_hash('YOUR-STRONG-PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
    'admin_password_hash' => 'PASTE_PASSWORD_HASH_HERE',
];
