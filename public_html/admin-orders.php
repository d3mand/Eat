<?php
declare(strict_types=1);
$configPath = dirname(__DIR__) . '/private/config.php';
if (!is_file($configPath)) { http_response_code(500); echo 'Липсва сървърна конфигурация. Виж INSTALL-BG.txt.'; exit; }
$config = require $configPath;
date_default_timezone_set((string)($config['timezone'] ?? 'Europe/Sofia'));
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('food_order_admin');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Strict']);
session_start();
function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function db(): PDO {
    global $config;
    $d=$config['db'];
    $dsn=sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',$d['host'],(int)($d['port']??3306),$d['name'],$d['charset']??'utf8mb4');
    $pdo=new PDO($dsn,$d['user'],$d['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}
function display_date(string $value): string {
    $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
    return $dt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d.m.Y H:i');
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf']??''))) { $error='Сесията е изтекла. Презареди страницата.'; }
    elseif (isset($_POST['logout'])) { $_SESSION=[]; session_destroy(); header('Location: admin-orders.php'); exit; }
    elseif (isset($_POST['password'])) {
        $hash=(string)($config['admin_password_hash']??'');
        try {
            $authRow=db()->query('SELECT password_hash FROM admin_auth WHERE id=1')->fetch();
            if ($authRow && !empty($authRow['password_hash'])) $hash=(string)$authRow['password_hash'];
        } catch (Throwable $ignored) { /* Older installations can still authenticate against config.php. */ }
        if ($hash!=='' && $hash!=='PASTE_PASSWORD_HASH_HERE' && password_verify((string)$_POST['password'],$hash)) {
            session_regenerate_id(true); $_SESSION['authenticated']=true; $_SESSION['csrf']=bin2hex(random_bytes(32)); header('Location: admin-orders.php'); exit;
        }
        $error='Невалидна парола.';
    }
    elseif (!empty($_SESSION['authenticated']) && isset($_POST['delete_order'])) {
        // Изтриват се само отказани поръчки; артикулите им се трият каскадно.
        try { db()->prepare("DELETE FROM orders WHERE id=? AND status='cancelled'")->execute([(int)$_POST['delete_order']]); }
        catch(Throwable $e){ error_log('Order delete failed: '.$e->getMessage()); $error='Поръчката не беше изтрита.'; }
    }
    elseif (!empty($_SESSION['authenticated']) && isset($_POST['order_id'],$_POST['status'])) {
        $allowed=['new','accepted','preparing','ready','completed','cancelled'];
        $newStatus=(string)$_POST['status']; $orderId=filter_var($_POST['order_id'],FILTER_VALIDATE_INT);
        if ($orderId && in_array($newStatus,$allowed,true)) {
            try { $pdo=db(); $st=$pdo->prepare('UPDATE orders SET status=? WHERE id=?'); $st->execute([$newStatus,$orderId]); }
            catch(Throwable $e){ error_log('Order admin update failed: '.$e->getMessage()); $error='Статусът не беше променен.'; }
        }
    }
}
$authenticated=!empty($_SESSION['authenticated']);
$orders=[]; $itemsByOrder=[]; $totals=[]; $showEmail=true;
$day=static function(string $key): ?DateTimeImmutable {
    $v=(string)($_GET[$key]??'');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    return ($d && $d->format('Y-m-d')===$v) ? $d : null;
};
$from=$day('from'); $to=$day('to');
if ($from && $to && $from>$to) [$from,$to]=[$to,$from];
$filtered=$from || $to;
if ($authenticated) {
    try {
        $pdo=db();
        $flag=$pdo->query('SELECT show_email FROM site_content WHERE id=1')->fetchColumn();
        $showEmail=$flag===false || (int)$flag===1;
        // Датите са по българско време, а в базата часът е UTC.
        $where=[]; $args=[]; $utc=new DateTimeZone('UTC');
        if ($from) { $where[]='created_at >= ?'; $args[]=$from->setTimezone($utc)->format('Y-m-d H:i:s'); }
        if ($to) { $where[]='created_at < ?'; $args[]=$to->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'); }
        $st=$pdo->prepare('SELECT * FROM orders'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY created_at DESC'.($filtered?'':' LIMIT 200'));
        $st->execute($args); $orders=$st->fetchAll();
        if ($orders) {
            $ids=array_map(fn($o)=>(int)$o['id'],$orders);
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $stmt=$pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($marks) ORDER BY id ASC"); $stmt->execute($ids);
            foreach($stmt->fetchAll() as $item) $itemsByOrder[(int)$item['order_id']][]=$item;
        }
        if ($filtered) {
            // Всички продукти от менюто (и с 0 поръчки), плюс поръчаните, които вече са изтрити.
            foreach($pdo->query('SELECT id,name FROM menu_products ORDER BY sort_order')->fetchAll() as $p) $totals[$p['id'].'|product|'.$p['name']]=[$p['name'],0];
            foreach($orders as $o) {
                if ($o['status']==='cancelled') continue;
                foreach($itemsByOrder[(int)$o['id']]??[] as $it) {
                    $name=$it['item_kind']==='addon' ? $it['item_name'].' (добавка към '.$it['parent_name'].')' : $it['item_name'];
                    $key=$it['product_id'].'|'.$it['item_kind'].'|'.$name;
                    $totals[$key]??=[$name,0];
                    $totals[$key][1]+=(int)$it['quantity'];
                }
            }
        }
    } catch(Throwable $e) { error_log('Order admin load failed: '.$e->getMessage()); $error='Неуспешна връзка с базата данни. Провери настройките и SQL таблиците.'; }
}
$labels=['new'=>'Нова','accepted'=>'Приета','preparing'=>'Приготвя се','ready'=>'Готова','completed'=>'Завършена','cancelled'=>'Отказана'];
?>
<!doctype html>
<html lang="bg"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Поръчки — Администрация</title>
<style>
:root{--brand:#98502f;--dark:#693b29;--cream:#f6f0ea;--line:#e7dcd3;--ink:#302821;--muted:#786b61;--green:#466a40}*{box-sizing:border-box}body{margin:0;background:var(--cream);font:14px/1.5 Arial,sans-serif;color:var(--ink)}.wrap{max-width:1120px;margin:0 auto;padding:24px 16px 50px}.top{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:18px}.top h1{font:500 30px Georgia,serif;margin:0}.top p{color:var(--muted);margin:4px 0}.card,.order{background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px;margin:0 0 14px;box-shadow:0 3px 14px #4325130a}.login{max-width:430px;margin:8vh auto}.field{display:grid;gap:5px;margin:0 0 12px}.field label{font-size:12px;font-weight:bold}.field input{border:1px solid var(--line);border-radius:8px;padding:11px;font:inherit;width:100%}button,.btn{border:0;border-radius:8px;background:var(--brand);color:white;padding:10px 15px;font-weight:bold;cursor:pointer;text-decoration:none;display:inline-block}button:hover,.btn:hover{background:var(--dark)}.secondary{background:#f1e7df;color:var(--dark)}.error{color:#9a3829;background:#fff0ed;border-radius:8px;padding:10px;margin:0 0 12px}.stats{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 15px}.stat{background:white;border:1px solid var(--line);border-radius:9px;padding:9px 13px}.stat b{font-size:18px;margin-right:5px}.order-head{display:flex;justify-content:space-between;gap:15px;align-items:flex-start}.order-head h2{font-size:17px;margin:0}.muted{color:var(--muted);font-size:12px}.total{font-weight:bold;font-size:19px;color:var(--dark);white-space:nowrap}.meta{display:flex;gap:14px;flex-wrap:wrap;margin:7px 0 11px}.items{border-top:1px solid #f0e9e4;padding-top:8px}.item{display:flex;justify-content:space-between;gap:12px;padding:5px 0}.item span:last-child{white-space:nowrap}.notes{background:#faf6f2;border-radius:8px;padding:9px;margin-top:8px;white-space:pre-wrap}.actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px}.actions select{padding:9px;border:1px solid var(--line);border-radius:8px;background:white}.badge{display:inline-block;padding:3px 8px;border-radius:20px;background:#f2e8e1;color:var(--dark);font-size:11px;font-weight:bold}.mail-sent{color:var(--green)}.mail-failed{color:#a0392b}.empty{text-align:center;padding:35px;color:var(--muted)}@media(max-width:600px){.wrap{padding:15px 10px 35px}.top{align-items:flex-start;flex-direction:column}.order{padding:13px}.order-head{flex-direction:column;gap:4px}.total{font-size:17px}}
.struck{text-decoration:line-through;text-decoration-color:#d11;text-decoration-thickness:3px}
.tab-link{display:inline-block;border:1px solid #e4d8d3;border-radius:8px;background:#fff;padding:9px 14px;color:#62584f;font:inherit;text-decoration:none;cursor:pointer}
.admin-tabs{display:flex;gap:8px;margin-bottom:16px;border-bottom:1px solid #e4d8d3;padding-bottom:10px;flex-wrap:wrap}
.admin-tabs .tab-link.active{background:#a83d07;color:#fff;border-color:#a83d07}
.filter-btn{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-width:110px;height:40px;padding:0 18px;border-radius:8px;border:1px solid #e4d8d3;background:#fff;color:#62584f;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
.filter-btn.go{background:#a83d07;border-color:#a83d07;color:#fff}
</style>
<link rel="stylesheet" href="theme.css">
<style>
/* Еднаква цветова система и типография с „Меню и ястия“. */
body{background:var(--cream);font-family:Manrope,Arial,sans-serif;color:var(--ink)}
.wrap{max-width:1120px}
.top h1{font-family:Cormorant,Georgia,serif;font-weight:600}
.top p,.muted{color:var(--muted)}
.card,.order,.stat{background:var(--card);border-color:var(--line);box-shadow:var(--shadow)}
.stats{gap:12px}
.stat{border-radius:12px;padding:12px 16px}
.order{border-radius:16px;padding:20px}
.total{color:var(--brand-dark)}
.notes{background:var(--soft);border:1px solid var(--line);border-radius:10px}
.admin-tabs{border-bottom-color:var(--line)}
.admin-tabs .tab-link.active{background:var(--brand);border-color:var(--brand);color:#fff}
.tab-link{border-radius:8px;min-height:42px;display:inline-flex;align-items:center;justify-content:center}
.filter-btn{min-width:110px;min-height:42px;height:auto;padding:0 18px;display:inline-flex;align-items:center;justify-content:center;text-decoration:none}
button:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid var(--beet);outline-offset:2px}
button.primary-btn,button.secondary-btn,button.danger-btn,a.secondary-btn{min-height:42px;border-radius:99px;padding:11px 18px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}
button.primary-btn{background:var(--brand);color:#fff;border:0}
button.primary-btn:hover{background:var(--brand-dark);transform:translateY(-1px)}
button.secondary-btn,a.secondary-btn{background:#f4e9e1;color:var(--brand-dark);border:0}
button.secondary-btn:hover,a.secondary-btn:hover{background:#edd9cb}
button.danger-btn{background:#f9e9e6;color:#9a3829;border:0}
button.danger-btn:hover{background:#f2d8d3}
.actions select{min-height:42px;border:1px solid var(--line);border-radius:10px;padding:8px 12px;color:var(--ink);font:inherit}
@media(max-width:600px){.order{padding:14px}.filter-btn{flex:1 1 120px}}
</style></head><body><main class="wrap">
<?php if (!$authenticated): ?>
  <div class="card login"><h1 style="font:500 27px Georgia,serif;margin:0 0 6px">Администрация на поръчките</h1><p class="muted">Въведи администраторската парола, зададена в private/config.php.</p>
  <?php if ($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>
  <?php if (($config['admin_password_hash']??'')==='PASTE_PASSWORD_HASH_HERE'): ?><div class="error">Първо задай администраторска парола в конфигурационния файл.</div><?php endif; ?>
  <form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><div class="field"><label for="password">Парола</label><input id="password" name="password" type="password" required autocomplete="current-password"></div><button type="submit" class="primary-btn">Вход</button></form>
  <p class="muted"><a href="index.html">Обратно към поръчките</a></p></div>
<?php else: ?>
  <header class="top"><div><h1>Администраторски панел</h1><p>Централно управление на менюто, добавките, цените и настройките за всички клиенти.</p></div><div class="actions"><a class="tab-link" href="index.html">Към формата за поръчки</a></div></header>
  <nav class="admin-tabs"><a class="tab-link active" href="admin-orders.php">Поръчки</a><a class="tab-link" href="index.html?admin=menu">Меню и ястия</a><a class="tab-link" href="index.html?admin=settings">Основни настройки</a></nav>
  <?php if ($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>
  <form method="get" class="card" style="padding:14px;margin-bottom:14px;display:flex;flex-wrap:wrap;gap:12px;align-items:end">
    <label>От дата<br><input type="date" name="from" value="<?=h($from?->format('Y-m-d')??'')?>"></label>
    <label>До дата<br><input type="date" name="to" value="<?=h($to?->format('Y-m-d')??'')?>"></label>
    <button type="submit" class="filter-btn primary-btn">Покажи</button><a class="filter-btn secondary-btn" href="admin-orders.php">Изчисти</a>
  </form>
  <?php if ($filtered): ?><details class="card" style="padding:14px;margin-bottom:14px" open><summary><b>Общо поръчани за периода</b> (без отказаните)</summary>
    <table style="width:100%;border-collapse:collapse;margin-top:8px"><?php foreach($totals as [$name,$qty]): ?><tr style="border-top:1px solid var(--line)"><td style="padding:6px 0"><?=h($name)?></td><td style="text-align:right"><b><?=$qty?></b> бр.</td></tr><?php endforeach; ?></table>
  </details><?php endif; ?>
  <div class="stats"><div class="stat"><b><?=count($orders)?></b><span>поръчки в списъка</span></div><div class="stat"><b><?=count(array_filter($orders,fn($o)=>$o['status']==='new'))?></b><span>нови</span></div><div class="stat"><b><?=number_format(array_sum(array_map(fn($o)=>(float)$o['total'],$orders)),2,',','')?> €</b><span>обща сума в списъка</span></div></div>
  <?php if (!$orders): ?><div class="card empty"><?= $filtered ? 'Няма поръчки за избрания период.' : 'Все още няма получени поръчки.' ?></div><?php endif; ?>
  <?php foreach($orders as $order): $id=(int)$order['id']; ?>
    <article class="order"><div class="order-head"><div><h2><span<?= $order['status']==='cancelled' ? ' class="struck"' : '' ?>><?=h($order['order_number'])?></span> <span class="badge"><?=h($labels[$order['status']]??$order['status'])?></span></h2><div class="muted"><?=h(display_date($order['created_at']))?> · Поръчка № <?=$id?></div></div><div class="total"><?=number_format((float)$order['total'],2,',','')?> €</div></div>
    <div class="meta"><span><b>Клиент:</b> <?=h($order['customer_name'])?></span><span><b>Телефон:</b> <a href="tel:<?=h(preg_replace('/[^0-9+]/','',$order['customer_phone']))?>"><?=h($order['customer_phone'])?></a></span><?php if($order['customer_email']): ?><span><b>Имейл:</b> <a href="mailto:<?=h($order['customer_email'])?>"><?=h($order['customer_email'])?></a></span><?php endif; ?><?php if($showEmail): ?><span class="<?= $order['email_status']==='sent'?'mail-sent':'mail-failed' ?>"><b>Имейл известие:</b> <?= $order['email_status']==='sent'?'Изпратено':($order['email_status']==='failed'?'Неуспешно':'В изчакване') ?></span><?php endif; ?></div>
    <div class="items"><?php foreach(($itemsByOrder[$id]??[]) as $item): ?><div class="item"><span><?=h($item['item_name'])?><?php if($item['item_kind']==='addon'): ?><span class="muted"> (добавка към <?=h($item['parent_name'])?>)</span><?php endif; ?> × <?= (int)$item['quantity'] ?></span><span><?=number_format((float)$item['line_total'],2,',','')?> €</span></div><?php endforeach; ?><?php if((float)($order['delivery_fee']??0)>0): ?><div class="item"><span>Доставка за гр. София</span><span><?=number_format((float)$order['delivery_fee'],2,',','')?> €</span></div><?php endif; ?></div>
    <?php if(!empty($order['customer_address'])): ?><div class="notes"><b>Адрес за доставка:</b> <?=h($order['customer_address'])?></div><?php endif; ?>
<?php if($order['notes']): ?><div class="notes"><b>Коментар:</b> <?=h($order['notes'])?></div><?php endif; ?>
    <?php if($showEmail && $order['email_error']): ?><div class="notes"><b>Проблем с имейла:</b> <?=h($order['email_error'])?></div><?php endif; ?>
    <form method="post" class="actions"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="order_id" value="<?=$id?>"><label class="muted" for="status-<?=$id?>">Статус:</label><select name="status" id="status-<?=$id?>"><?php foreach($labels as $value=>$label): ?><option value="<?=h($value)?>" <?=$order['status']===$value?'selected':''?>><?=h($label)?></option><?php endforeach; ?></select><button type="submit" class="primary-btn">Запази</button></form>
    <?php if($order['status']==='cancelled'): ?><form method="post" style="margin-top:10px" onsubmit="return confirm('Да изтрия ли поръчката завинаги?')"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><button type="submit" name="delete_order" value="<?=$id?>" class="danger-btn">Изтрий поръчката</button></form><?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php endif; ?>
</main>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/bg.js"></script>
<script>
// Календар с формат дд/мм/гггг; към сървъра се изпраща гггг-мм-дд.
if (window.flatpickr) flatpickr('input[type=date]', {altInput:true, altFormat:'d/m/Y', dateFormat:'Y-m-d', allowInput:true, disableMobile:true, locale:flatpickr.l10ns.bg || 'default'});
</script>
</body></html>
