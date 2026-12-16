<?php
declare(strict_types=1);

$configPath = dirname(__DIR__, 2) . '/private/config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success'=>false,'message'=>'Липсва сървърна конфигурация. Следвай инструкциите за инсталация.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$config = require $configPath;
date_default_timezone_set((string)($config['timezone'] ?? 'Europe/Sofia'));
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('food_order_admin');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Strict']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function api_json(int $status, array $data): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function app_db(): PDO {
    global $config;
    $d = $config['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $d['host'], (int)($d['port'] ?? 3306), $d['name'], $d['charset'] ?? 'utf8mb4');
    $pdo = new PDO($dsn, $d['user'], $d['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}
function require_admin(): void {
    if (empty($_SESSION['authenticated'])) api_json(401, ['success'=>false,'message'=>'Администраторският достъп е необходим.']);
}
function require_csrf(): void {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf']) || $token === '' || !hash_equals((string)$_SESSION['csrf'], $token)) {
        api_json(419, ['success'=>false,'message'=>'Сесията е изтекла. Влез отново в администрацията.']);
    }
}
function clean_string(mixed $value, int $max): string {
    if (!is_string($value)) return '';
    $value = trim(str_replace("\0", '', $value));
    return mb_substr($value, 0, $max, 'UTF-8');
}
function valid_id(mixed $id): bool {
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,100}$/', $id) === 1;
}
function normalize_menu_payload(array $state): array {
    $settings = is_array($state['settings'] ?? null) ? $state['settings'] : [];
    $products = is_array($state['menu'] ?? null) ? $state['menu'] : [];
    if (count($products) > 100) throw new InvalidArgumentException('Менюто може да съдържа най-много 100 ястия.');
    $normalized = [];
    $seenProductIds = []; $seenAddonIds = [];
    foreach ($products as $index => $p) {
        if (!is_array($p)) continue;
        $id = clean_string($p['id'] ?? '', 100);
        if (!valid_id($id) || isset($seenProductIds[$id])) throw new InvalidArgumentException('Невалиден или повторен идентификатор на ястие.');
        $seenProductIds[$id] = true;
        $name = clean_string($p['name'] ?? '', 220);
        $price = filter_var($p['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($name === '' || $price === false || $price < 0 || $price > 50000) throw new InvalidArgumentException('Провери името и цената на ястие: '.$name);
        $image = is_string($p['image'] ?? null) ? $p['image'] : '';
        if (strlen($image) > 4200000) throw new InvalidArgumentException('Снимката на „'.$name.'“ е прекалено голяма (максимум 3 MB).');
        if ($image !== '') {
            $isDataImage = preg_match('~^data:image/(?:jpeg|png|webp);base64,[A-Za-z0-9+/=]+$~i', $image) === 1;
            $isHttpsImage = filter_var($image, FILTER_VALIDATE_URL) !== false && strtolower((string)parse_url($image, PHP_URL_SCHEME)) === 'https';
            if (!$isDataImage && !$isHttpsImage) throw new InvalidArgumentException('Невалиден формат на снимката за „'.$name.'“.');
        }
        $addonsIn = is_array($p['addons'] ?? null) ? $p['addons'] : [];
        if (count($addonsIn) > 50) throw new InvalidArgumentException('Едно ястие може да има най-много 50 добавки.');
        $addons = [];
        foreach ($addonsIn as $ai => $a) {
            if (!is_array($a)) continue;
            $aid = clean_string($a['id'] ?? '', 100);
            if ($aid === '') $aid = 'addon-' . bin2hex(random_bytes(8));
            if (!valid_id($aid) || isset($seenAddonIds[$aid])) throw new InvalidArgumentException('Невалиден или повторен идентификатор на добавка.');
            $seenAddonIds[$aid] = true;
            $label = clean_string($a['label'] ?? '', 220);
            $aPrice = filter_var($a['price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($label === '' || $aPrice === false || $aPrice < 0 || $aPrice > 50000) throw new InvalidArgumentException('Провери име и цена на добавка към „'.$name.'“.');
            $addons[] = ['id'=>$aid,'label'=>$label,'amount'=>clean_string($a['amount'] ?? '', 60),'enabled'=>!array_key_exists('enabled',$a) || !empty($a['enabled']),'price'=>round((float)$aPrice,2),'sort_order'=>$ai];
        }
        $normalized[] = [
            'id'=>$id, 'name'=>$name, 'weight'=>clean_string($p['weight'] ?? '',100),
            'price'=>round((float)$price,2), 'category'=>clean_string($p['category'] ?? '',120),
            'description'=>clean_string($p['description'] ?? '',5000), 'image'=>$image,
            'active'=>!empty($p['active']), 'sort_order'=>(int)$index, 'addons'=>$addons
        ];
    }
    // Legacy migration: if old archive contains the 10-piece box as a product, move it under chickpea sweets.
    $boxIndex = null; $sweetIndex = null;
    foreach ($normalized as $i => $p) {
        if ($p['id'] === 'chickpea-box' || preg_match('/^Кутия от 10 бр\. бонбони от нахут$/iu', $p['name'])) $boxIndex = $i;
        if ($p['id'] === 'chickpea' || preg_match('/^Бонбони от нахут$/iu', $p['name'])) $sweetIndex = $i;
    }
    if ($boxIndex !== null && $sweetIndex !== null) {
        $box = $normalized[$boxIndex];
        $normalized[$sweetIndex]['addons'][] = ['id'=>'addon-chickpea-box','label'=>'Кутия от 10 бр. бонбони от нахут','price'=>round((float)$box['price'],2),'sort_order'=>count($normalized[$sweetIndex]['addons'])];
        array_splice($normalized, $boxIndex, 1);
    }
    return ['settings'=>[
        'title'=>clean_string($settings['title'] ?? 'Поръчка на храна',255) ?: 'Поръчка на храна',
        'subtitle'=>clean_string($settings['subtitle'] ?? '',2000),
        'deadline'=>clean_string($settings['deadline'] ?? '',4000),
        'contact'=>clean_string($settings['contact'] ?? '',4000)
    ], 'menu'=>$normalized];
}
function save_menu_state(PDO $pdo, array $state): void {
    $data = normalize_menu_payload($state);
    $pdo->beginTransaction();
    try {
        $s = $data['settings'];
        $st = $pdo->prepare('INSERT INTO menu_settings (id,title,subtitle,deadline,contact) VALUES (1,?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title),subtitle=VALUES(subtitle),deadline=VALUES(deadline),contact=VALUES(contact)');
        $st->execute([$s['title'],$s['subtitle'],$s['deadline'],$s['contact']]);
        $pdo->exec('DELETE FROM menu_products');
        $productInsert = $pdo->prepare('INSERT INTO menu_products (id,name,weight,price,category,description,image,active,sort_order) VALUES (?,?,?,?,?,?,?,?,?)');
        $addonInsert = $pdo->prepare('INSERT INTO menu_addons (id,product_id,label,amount,enabled,price,sort_order) VALUES (?,?,?,?,?,?,?)');
        foreach ($data['menu'] as $p) {
            $productInsert->execute([$p['id'],$p['name'],$p['weight'],$p['price'],$p['category'],$p['description'],$p['image'],(int)$p['active'],$p['sort_order']]);
            foreach ($p['addons'] as $a) $addonInsert->execute([$a['id'],$p['id'],$a['label'],$a['amount']??'',(int)($a['enabled']??true),$a['price'],$a['sort_order']]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function load_menu_state(PDO $pdo): array {
    $settingsRow = $pdo->query('SELECT title,subtitle,deadline,contact FROM menu_settings WHERE id=1')->fetch();
    if (!$settingsRow) {
        $seedPath = dirname(__DIR__, 2) . '/database/initial-menu.json';
        if (!is_file($seedPath)) throw new RuntimeException('Липсва началното меню database/initial-menu.json.');
        $seed = json_decode((string)file_get_contents($seedPath), true);
        if (!is_array($seed)) throw new RuntimeException('Началното меню е невалидно.');
        save_menu_state($pdo, $seed);
        $settingsRow = $pdo->query('SELECT title,subtitle,deadline,contact FROM menu_settings WHERE id=1')->fetch();
    }
    $products = $pdo->query('SELECT id,name,weight,price,category,description,image,active FROM menu_products ORDER BY sort_order ASC, name ASC')->fetchAll();
    $addonRows = $pdo->query('SELECT id,product_id,label,amount,enabled,price FROM menu_addons ORDER BY sort_order ASC,label ASC')->fetchAll();
    $addonsByProduct = [];
    foreach ($addonRows as $a) $addonsByProduct[$a['product_id']][] = ['id'=>$a['id'],'label'=>$a['label'],'amount'=>(string)$a['amount'],'enabled'=>(bool)$a['enabled'],'price'=>(float)$a['price']];
    $menu = [];
    foreach ($products as $p) $menu[] = [
        'id'=>$p['id'],'name'=>$p['name'],'weight'=>$p['weight'] ?? '', 'price'=>(float)$p['price'],
        'category'=>$p['category'] ?? '', 'description'=>$p['description'] ?? '', 'image'=>$p['image'] ?? '',
        'active'=>(bool)$p['active'],'addons'=>$addonsByProduct[$p['id']] ?? []
    ];
    return ['settings'=>[
        'title'=>$settingsRow['title'],'subtitle'=>$settingsRow['subtitle'] ?? '',
        'deadline'=>$settingsRow['deadline'] ?? '', 'contact'=>$settingsRow['contact'] ?? ''
    ],'menu'=>$menu];
}
