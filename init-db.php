<?php
// Изпълнява се при всеки старт: създава таблиците и администраторската парола, ако липсват.
$c = require __DIR__ . '/private/config.php';
$d = $c['db'];
for ($i = 1; ; $i++) {
    try {
        $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $e) {
        if ($i >= 20) { fwrite(STDERR, "DB: " . $e->getMessage() . "\n"); exit(1); }
        sleep(3);
    }
}
$sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/database/schema.sql'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) $pdo->exec($q);
if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'customer_address'")->fetch()) $pdo->exec('ALTER TABLE orders ADD customer_address VARCHAR(300) NULL AFTER customer_phone');
if (!$pdo->query("SHOW COLUMNS FROM site_content LIKE 'show_email'")->fetch()) $pdo->exec('ALTER TABLE site_content ADD show_email TINYINT(1) NOT NULL DEFAULT 1');
foreach (['intro_html'=>'MEDIUMTEXT NULL','intro_bg'=>'VARCHAR(9) NULL','intro_color'=>'VARCHAR(9) NULL'] as $col=>$type)
    if (!$pdo->query("SHOW COLUMNS FROM site_content LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE site_content ADD $col $type");
if (!$pdo->query("SHOW COLUMNS FROM orders LIKE 'delivery_fee'")->fetch()) $pdo->exec('ALTER TABLE orders ADD delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0');
foreach (['delivery_fee'=>'DECIMAL(8,2) NULL','min_order'=>'DECIMAL(8,2) NULL'] as $col=>$type)
    if (!$pdo->query("SHOW COLUMNS FROM site_content LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE site_content ADD $col $type");
foreach (['amount'=>"VARCHAR(60) NOT NULL DEFAULT ''",'enabled'=>'TINYINT(1) NOT NULL DEFAULT 1'] as $col=>$type)
    if (!$pdo->query("SHOW COLUMNS FROM menu_addons LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE menu_addons ADD $col $type");
$pass = (string)getenv('ADMIN_PASSWORD');
if (strlen($pass) >= 10) {
    // INSERT IGNORE: паролата, сменена от админ панела, не се презаписва.
    $pdo->prepare('INSERT IGNORE INTO admin_auth (id,password_hash) VALUES (1,?)')->execute([password_hash($pass, PASSWORD_DEFAULT)]);
} else {
    fwrite(STDERR, "ADMIN_PASSWORD липсва или е под 10 символа\n");
}
echo "DB ready\n";
