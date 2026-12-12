<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$configPath = dirname(__DIR__, 2) . '/private/config.php';
if (!is_file($configPath)) { http_response_code(503); echo json_encode(['ok'=>false,'message'=>'Сървърната конфигурация не е намерена.']); exit; }
try {
    $config = require $configPath;
    $d = $config['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $d['host'], (int)($d['port'] ?? 3306), $d['name'], $d['charset'] ?? 'utf8mb4');
    $pdo = new PDO($dsn, $d['user'], $d['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->query('SELECT 1');
    echo json_encode(['ok'=>true,'message'=>'Връзката с базата данни работи.']);
} catch (Throwable $e) {
    error_log('Food order health check failed: '.$e->getMessage());
    http_response_code(503);
    echo json_encode(['ok'=>false,'message'=>'Неуспешна връзка с базата. Провери настройките и таблиците.']);
}
