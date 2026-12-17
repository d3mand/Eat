<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
// Подава текущия банер като обикновена снимка (с ETag), иначе резервния banner.jpg.
ob_start();
session_write_close();
header_remove('Content-Type'); header_remove('Pragma'); header_remove('Expires'); header_remove('Set-Cookie');
try {
    $data = app_db()->query('SELECT banner FROM site_content WHERE id=1')->fetchColumn();
} catch (Throwable $e) { $data = ''; }
if (is_string($data) && preg_match('~^data:(image/(?:jpeg|png|webp));base64,(.+)$~s', $data, $m) && ($bin = base64_decode($m[2], true)) !== false) {
    $type = $m[1];
} else {
    $bin = (string)file_get_contents(__DIR__ . '/../banner.jpg'); $type = 'image/jpeg';
}
$etag = '"' . md5($bin) . '"';
ob_end_clean();
header('ETag: ' . $etag);
header('Cache-Control: no-cache');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
header('Content-Type: ' . $type);
header('Content-Length: ' . strlen($bin));
echo $bin;
