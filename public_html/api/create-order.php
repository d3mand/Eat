<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

function smtp_read($socket): string {
    $response='';
    while (($line=fgets($socket,515))!==false) { $response.=$line; if (isset($line[3]) && $line[3]===' ') break; }
    return $response;
}
function smtp_command($socket,string $command,array $expected): string {
    if (fwrite($socket,$command."\r\n")===false) throw new RuntimeException('SMTP write failed');
    $response=smtp_read($socket); $code=(int)substr($response,0,3);
    if (!in_array($code,$expected,true)) throw new RuntimeException('SMTP rejected command: '.trim($response));
    return $response;
}
// Изпращане по HTTPS (Railway Free/Hobby блокират SMTP).
function send_resend_email(array $config,string $subject,string $body): void {
    $m=$config['smtp'];
    $payload=json_encode(['from'=>$m['from_email']?:'onboarding@resend.dev','to'=>[$m['notify_email']],'subject'=>$subject,'text'=>$body]);
    $ctx=stream_context_create(['http'=>['method'=>'POST','timeout'=>15,'ignore_errors'=>true,'content'=>$payload,
        'header'=>"Authorization: Bearer ".$config['resend_api_key']."\r\nContent-Type: application/json\r\nUser-Agent: food-order\r\n"]]);
    $res=@file_get_contents('https://api.resend.com/emails',false,$ctx);
    $status=$http_response_header[0]??'';
    if ($res===false || !preg_match('~\s2\d\d\b~',$status)) throw new RuntimeException('Resend error: '.$status.' '.$res);
}

function send_smtp_email(array $smtp,string $subject,string $body): void {
    foreach (['host','port','username','password','from_email','from_name','notify_email'] as $key) if (empty($smtp[$key])) throw new RuntimeException('Missing SMTP setting: '.$key);
    $secure=strtolower((string)($smtp['secure']??'tls')); $host=(string)$smtp['host']; $port=(int)$smtp['port'];
    $target=($secure==='ssl'?'ssl://':'tcp://').$host.':'.$port;
    $context=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'SNI_enabled'=>true]]);
    $socket=@stream_socket_client($target,$errno,$errstr,15,STREAM_CLIENT_CONNECT,$context);
    if (!$socket) throw new RuntimeException('SMTP connection failed: '.$errstr);
    stream_set_timeout($socket,15);
    try {
        $greeting=smtp_read($socket); if ((int)substr($greeting,0,3)!==220) throw new RuntimeException('SMTP greeting failed');
        $helo=gethostname()?:'website.local'; $helo=preg_replace('/[^A-Za-z0-9.-]/','',$helo);
        smtp_command($socket,'EHLO '.$helo,[250]);
        if ($secure==='tls') { smtp_command($socket,'STARTTLS',[220]); if (stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)!==true) throw new RuntimeException('Could not establish SMTP TLS encryption'); smtp_command($socket,'EHLO '.$helo,[250]); }
        elseif ($secure!=='ssl' && $secure!=='none') throw new RuntimeException('Unsupported SMTP security mode');
        smtp_command($socket,'AUTH LOGIN',[334]); smtp_command($socket,base64_encode((string)$smtp['username']),[334]); smtp_command($socket,base64_encode((string)$smtp['password']),[235]);
        smtp_command($socket,'MAIL FROM:'.'<'.$smtp['from_email'].'>',[250]); smtp_command($socket,'RCPT TO:'.'<'.$smtp['notify_email'].'>',[250,251]); smtp_command($socket,'DATA',[354]);
        $fromName='=?UTF-8?B?'.base64_encode((string)$smtp['from_name']).'?='; $subjectEncoded='=?UTF-8?B?'.base64_encode($subject).'?=';
        $headers=['Date: '.date(DATE_RFC2822),'From: '.$fromName.' <'.$smtp['from_email'].'>','To: <'.$smtp['notify_email'].'>','Subject: '.$subjectEncoded,'MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: base64'];
        $message=implode("\r\n",$headers)."\r\n\r\n".chunk_split(base64_encode($body),76,"\r\n");
        $message=preg_replace('/\r?\n\./',"\r\n..",$message); fwrite($socket,$message."\r\n.\r\n");
        $response=smtp_read($socket); if ((int)substr($response,0,3)!==250) throw new RuntimeException('SMTP did not accept the email: '.trim($response));
        smtp_command($socket,'QUIT',[221]);
    } finally { fclose($socket); }
}

if (($_SERVER['REQUEST_METHOD']??'')!=='POST') api_json(405,['success'=>false,'message'=>'Методът не е разрешен.']);
$raw=file_get_contents('php://input');
if ($raw===false || strlen($raw)>65536) api_json(413,['success'=>false,'message'=>'Поръчката е прекалено голяма.']);
$data=json_decode($raw,true);
if (!is_array($data)) api_json(400,['success'=>false,'message'=>'Невалидни данни за поръчката.']);
if (!empty($data['website'])) api_json(200,['success'=>true,'order_number'=>'','email_sent'=>false]);
$customer=is_array($data['customer']??null)?$data['customer']:[];
$name=clean_string($customer['name']??'',160); $phone=clean_string($customer['phone']??'',60); $email=clean_string($customer['email']??'',190);
$address=clean_string($customer['address']??'',300);
    $notes=clean_string($data['notes']??'',4000); $items=$data['items']??null;
if ($phone!=='' && !preg_match('/^[0-9+#() ]{1,30}$/',$phone)) api_json(422,['success'=>false,'message'=>'Телефонът може да съдържа само цифри и знаците + # ( ) и интервал.']);
if ($name==='' || $phone==='' || $address==='') api_json(422,['success'=>false,'message'=>'Попълни име, телефон и адрес за доставка.']);
if ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) api_json(422,['success'=>false,'message'=>'Имейл адресът не е валиден.']);
if (!is_array($items) || count($items)<1 || count($items)>80) api_json(422,['success'=>false,'message'=>'Поръчката трябва да съдържа между 1 и 80 позиции.']);

try {
    $pdo=app_db();
    // The database is the sole source of truth for menu labels and prices.
    $cleanItems=[]; $calculatedTotal=0.0;
    $productQuery=$pdo->prepare('SELECT id,name,price FROM menu_products WHERE id=? AND active=1');
    $addonQuery=$pdo->prepare('SELECT a.id,a.label,a.price,p.id AS product_id,p.name AS parent_name FROM menu_addons a INNER JOIN menu_products p ON p.id=a.product_id WHERE a.id=? AND a.product_id=? AND p.active=1 AND a.enabled=1');
    foreach ($items as $item) {
        if (!is_array($item)) api_json(422,['success'=>false,'message'=>'Невалидна позиция в поръчката.']);
        $productId=clean_string($item['product_id']??'',100); $kind=(string)($item['kind']??'');
        $qty=filter_var($item['quantity']??null,FILTER_VALIDATE_INT);
        if (!valid_id($productId) || !in_array($kind,['product','addon'],true) || $qty===false || $qty<1 || $qty>99) api_json(422,['success'=>false,'message'=>'Невалидни артикул или количество.']);
        $productQuery->execute([$productId]); $product=$productQuery->fetch();
        if (!$product) api_json(422,['success'=>false,'message'=>'Едно от избраните ястия вече не е налично. Обнови страницата и опитай отново.']);
        if ($kind==='product') {
            $unit=(float)$product['price']; $itemName=(string)$product['name']; $parentName='';
        } else {
            $addonId=clean_string($item['addon_id']??'',100);
            if (!valid_id($addonId)) api_json(422,['success'=>false,'message'=>'Липсва валидна добавка. Обнови страницата и опитай отново.']);
            $addonQuery->execute([$addonId,$productId]); $addon=$addonQuery->fetch();
            if (!$addon) api_json(422,['success'=>false,'message'=>'Една от добавките вече не е налична. Обнови страницата и опитай отново.']);
            $unit=(float)$addon['price']; $itemName=(string)$addon['label']; $parentName=(string)$addon['parent_name'];
        }
        $expected=filter_var($item['expected_unit_price']??null,FILTER_VALIDATE_FLOAT);
        if ($expected===false || round((float)$expected,2)!==round($unit,2)) api_json(409,['success'=>false,'message'=>'Цените или менюто са променени след отварянето на страницата. Обнови менюто и провери сумата преди да изпратиш поръчката.']);
        $line=round($unit*(int)$qty,2); $calculatedTotal=round($calculatedTotal+$line,2);
        $cleanItems[]=['product_id'=>$productId,'kind'=>$kind,'name'=>$itemName,'parent_name'=>$parentName,'quantity'=>(int)$qty,'unit_price'=>round($unit,2),'line_total'=>$line];
    }
    if ($calculatedTotal<=0 || $calculatedTotal>100000) api_json(422,['success'=>false,'message'=>'Общата сума на поръчката е невалидна.']);
    // Минимална сума (само ястия и добавки, без доставката) и фиксирана доставка за гр. София.
    $cfg=$pdo->query('SELECT delivery_fee,min_order FROM site_content WHERE id=1')->fetch() ?: [];
    $minOrder=isset($cfg['min_order']) ? (float)$cfg['min_order'] : 10.00;
    $deliveryFee=isset($cfg['delivery_fee']) ? (float)$cfg['delivery_fee'] : 3.00;
    $subtotal=round($calculatedTotal,2);
    if ($subtotal < $minOrder) api_json(422,['success'=>false,'message'=>'Минималната сума за поръчка е '.number_format($minOrder,2,',','').' € (без доставката). Добави още от менюто.']);
    $calculatedTotal=round($subtotal+$deliveryFee,2);
    $menuTitle=(string)($pdo->query('SELECT title FROM menu_settings WHERE id=1')->fetchColumn() ?: 'Поръчка от сайта');
    $orderNumber='ETH-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
    $pdo->beginTransaction();
    $insert=$pdo->prepare("INSERT INTO orders (order_number,customer_name,customer_phone,customer_address,customer_email,notes,menu_title,delivery_fee,total,status,email_status) VALUES (?,?,?,?,?,?,?,?,?,'new','pending')");
    $insert->execute([$orderNumber,$name,$phone,$address,$email?:null,$notes?:null,$menuTitle,$deliveryFee,$calculatedTotal]);
    $orderId=(int)$pdo->lastInsertId();
    $lineInsert=$pdo->prepare('INSERT INTO order_items (order_id,product_id,item_kind,item_name,parent_name,quantity,unit_price,line_total) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($cleanItems as $line) $lineInsert->execute([$orderId,$line['product_id'],$line['kind'],$line['name'],$line['parent_name']?:null,$line['quantity'],$line['unit_price'],$line['line_total']]);
    $pdo->commit();

    $mailSent=false; $mailError=null;
    try {
        $mailLines=['Нова поръчка: '.$orderNumber,'Меню: '.$menuTitle,'','Клиент: '.$name,'Телефон: '.$phone,'Адрес: '.$address];
        if ($email!=='') $mailLines[]='Имейл: '.$email;
        $mailLines[]=''; $mailLines[]='ПОЗИЦИИ:';
        foreach ($cleanItems as $line) {
            $label=$line['kind']==='addon'?$line['name'].' (добавка към '.$line['parent_name'].')':$line['name'];
            $mailLines[]='- '.$label.' — '.$line['quantity'].' бр. × '.number_format($line['unit_price'],2,',','').' € = '.number_format($line['line_total'],2,',','').' €';
        }
        $mailLines[]=''; $mailLines[]='Доставка за гр. София: '.number_format($deliveryFee,2,',','').' €'; $mailLines[]='ОБЩО: '.number_format($calculatedTotal,2,',','').' €';
        if ($notes!=='') { $mailLines[]=''; $mailLines[]='Коментар: '.$notes; }
        $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https://':'http://';
        $mailLines[]=''; $mailLines[]='Административен панел: '.$scheme.($_SERVER['HTTP_HOST']??'').'/admin-orders.php';
        $subject='Нова поръчка '.$orderNumber; $body=implode("\n",$mailLines);
        if (!empty($config['resend_api_key'])) send_resend_email($config,$subject,$body);
        else send_smtp_email($config['smtp']??[],$subject,$body);
        $mailSent=true; $pdo->prepare("UPDATE orders SET email_status='sent',email_error=NULL WHERE id=?")->execute([$orderId]);
    } catch (Throwable $mailException) {
        $mailError=substr($mailException->getMessage(),0,2000);
        $pdo->prepare("UPDATE orders SET email_status='failed',email_error=? WHERE id=?")->execute([$mailError,$orderId]);
        error_log('Order email failed for '.$orderNumber.': '.$mailError);
    }
    api_json(201,['success'=>true,'order_number'=>$orderNumber,'email_sent'=>$mailSent,'order_id'=>$orderId,'delivery'=>$deliveryFee,'total'=>$calculatedTotal,'items'=>$cleanItems,'menu_title'=>$menuTitle,'message'=>$mailSent?'Поръчката е записана и известието е изпратено.':'Поръчката е записана, но имейлът не беше изпратен.']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Order save failed: '.$e->getMessage());
    api_json(500,['success'=>false,'message'=>'Възникна проблем при записването на поръчката. Моля, опитай отново или се свържи с нас по телефона.']);
}
