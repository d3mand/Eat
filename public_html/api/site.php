<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
try {
    $pdo = app_db();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'POST') {
        require_admin(); require_csrf();
        $data = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($data)) api_json(400, ['success'=>false,'message'=>'Невалидни данни.']);
        if (($data['action'] ?? '') === 'reorder') {
            $st = $pdo->prepare('UPDATE menu_products SET sort_order=? WHERE id=?');
            $pdo->beginTransaction();
            foreach (array_values((array)($data['ids'] ?? [])) as $i => $id) if (valid_id($id)) $st->execute([$i, $id]);
            $pdo->commit();
        } else {
            $banner = is_string($data['banner'] ?? null) ? $data['banner'] : '';
            if ($banner !== '' && (strlen($banner) > 4200000 || !preg_match('~^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$~', $banner)))
                api_json(422, ['success'=>false,'message'=>'Невалидна или прекалено голяма снимка.']);
            $st = $pdo->prepare('REPLACE INTO site_content (id,eyebrow,heading,intro,footer_note,banner) VALUES (1,?,?,?,?,?)');
            $st->execute([clean_string($data['eyebrow'] ?? '',255), clean_string($data['heading'] ?? '',255), clean_string($data['intro'] ?? '',600), clean_string($data['footer_note'] ?? '',600), $banner]);
        }
    } elseif ($method !== 'GET') api_json(405, ['success'=>false,'message'=>'Методът не е разрешен.']);
    $row = $pdo->query('SELECT eyebrow,heading,intro,footer_note,banner FROM site_content WHERE id=1')->fetch();
    api_json(200, ['success'=>true,'content'=>$row ?: null]);
} catch (Throwable $e) {
    error_log('Site content error: '.$e->getMessage());
    api_json(500, ['success'=>false,'message'=>'Промените не бяха записани.']);
}
