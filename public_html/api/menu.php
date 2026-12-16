<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

try {
    $pdo=app_db();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        api_json(200,['success'=>true,'state'=>load_menu_state($pdo)]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_json(405,['success'=>false,'message'=>'Методът не е разрешен.']);
    require_admin(); require_csrf();
    $raw=file_get_contents('php://input');
    if ($raw===false || strlen($raw)>7000000) api_json(413,['success'=>false,'message'=>'Данните са прекалено големи. Намали размера на снимките.']);
    $data=json_decode($raw,true);
    if (!is_array($data)) api_json(400,['success'=>false,'message'=>'Невалидни данни.']);
    $action=(string)($data['action'] ?? '');
    if ($action==='save_product') {
        $p=$data['product'] ?? null;
        if (!is_array($p)) api_json(422,['success'=>false,'message'=>'Липсват данни за ястието.']);
        $existing=load_menu_state($pdo);
        $single=normalize_menu_payload(['settings'=>$existing['settings'],'menu'=>[$p]]);
        if (!$single['menu']) api_json(422,['success'=>false,'message'=>'Невалидни данни за ястието.']);
        $clean=$single['menu'][0];
        $orderStmt=$pdo->prepare('SELECT sort_order FROM menu_products WHERE id=?');
        $orderStmt->execute([$clean['id']]); $oldOrder=$orderStmt->fetchColumn();
        $sortOrder=($oldOrder!==false)?(int)$oldOrder:(int)$pdo->query('SELECT COALESCE(MAX(sort_order),-1)+1 FROM menu_products')->fetchColumn();
        $pdo->beginTransaction();
        try {
            $upsert=$pdo->prepare('INSERT INTO menu_products (id,name,weight,price,category,description,image,active,sort_order) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),weight=VALUES(weight),price=VALUES(price),category=VALUES(category),description=VALUES(description),image=VALUES(image),active=VALUES(active)');
            $upsert->execute([$clean['id'],$clean['name'],$clean['weight'],$clean['price'],$clean['category'],$clean['description'],$clean['image'],(int)$clean['active'],$sortOrder]);
            $pdo->prepare('DELETE FROM menu_addons WHERE product_id=?')->execute([$clean['id']]);
            $addonInsert=$pdo->prepare('INSERT INTO menu_addons (id,product_id,label,amount,enabled,price,sort_order) VALUES (?,?,?,?,?,?,?)');
            foreach ($clean['addons'] as $a) $addonInsert->execute([$a['id'],$clean['id'],$a['label'],$a['amount']??'',(int)($a['enabled']??true),$a['price'],$a['sort_order']]);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    } elseif ($action==='delete_product') {
        $id=clean_string($data['product_id'] ?? '',100);
        if (!valid_id($id)) api_json(422,['success'=>false,'message'=>'Невалиден идентификатор.']);
        $pdo->prepare('DELETE FROM menu_products WHERE id=?')->execute([$id]);
    } elseif ($action==='save_settings') {
        $newPassword=(string)($data['new_password'] ?? '');
        if ($newPassword!=='' && (mb_strlen($newPassword,'UTF-8')<10 || strlen($newPassword)>1024)) api_json(422,['success'=>false,'message'=>'Новата парола трябва да е поне 10 символа.']);
        $settings=is_array($data['settings'] ?? null)?$data['settings']:[];
        $cleanSettings=[
            'title'=>clean_string($settings['title'] ?? '',255),
            'subtitle'=>clean_string($settings['subtitle'] ?? '',2000),
            'deadline'=>clean_string($settings['deadline'] ?? '',4000),
            'contact'=>clean_string($settings['contact'] ?? '',4000)
        ];
        if ($cleanSettings['title']==='') api_json(422,['success'=>false,'message'=>'Заглавието е задължително.']);
        $st=$pdo->prepare('INSERT INTO menu_settings (id,title,subtitle,deadline,contact) VALUES (1,?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title),subtitle=VALUES(subtitle),deadline=VALUES(deadline),contact=VALUES(contact)');
        $st->execute([$cleanSettings['title'],$cleanSettings['subtitle'],$cleanSettings['deadline'],$cleanSettings['contact']]);
        if ($newPassword!=='') {
            $hash=password_hash($newPassword,PASSWORD_DEFAULT);
            $auth=$pdo->prepare('INSERT INTO admin_auth (id,password_hash) VALUES (1,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)');
            $auth->execute([$hash]);
        }
    } elseif ($action==='replace_all') {
        $replacement=$data['state'] ?? null;
        if (!is_array($replacement)) api_json(422,['success'=>false,'message'=>'Архивът няма валидна структура.']);
        save_menu_state($pdo,$replacement);
    } else {
        api_json(400,['success'=>false,'message'=>'Непозната операция.']);
    }
    api_json(200,['success'=>true,'state'=>load_menu_state($pdo),'message'=>'Промените са записани в централната база данни.']);
} catch (InvalidArgumentException $e) {
    api_json(422,['success'=>false,'message'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Menu API error: '.$e->getMessage());
    api_json(500,['success'=>false,'message'=>'Промените не бяха записани. Провери базата данни и PHP error log.']);
}
