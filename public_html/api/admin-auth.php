<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') api_json(405,['success'=>false,'message'=>'Методът не е разрешен.']);
$raw=file_get_contents('php://input');
$data=json_decode($raw ?: '',true);
if (!is_array($data)) api_json(400,['success'=>false,'message'=>'Невалидна заявка.']);
$action=(string)($data['action'] ?? 'login');
if ($action === 'logout') {
    require_admin(); require_csrf();
    $_SESSION=[]; session_regenerate_id(true); session_destroy();
    api_json(200,['success'=>true]);
}
if ($action === 'status') {
    if (empty($_SESSION['authenticated']) || empty($_SESSION['csrf'])) api_json(401,['success'=>false]);
    api_json(200,['success'=>true,'csrf'=>$_SESSION['csrf']]);
}
if ($action !== 'login') api_json(400,['success'=>false,'message'=>'Непозната операция.']);
$now=time();
$attempts=$_SESSION['login_attempts'] ?? [];
$attempts=array_values(array_filter(is_array($attempts)?$attempts:[],fn($t)=>is_int($t)&&$t>$now-900));
if (count($attempts)>=10) api_json(429,['success'=>false,'message'=>'Твърде много неуспешни опити. Опитай отново след 15 минути.']);
$password=is_string($data['password'] ?? null)?$data['password']:'';
if ($password==='' || strlen($password)>1024) api_json(422,['success'=>false,'message'=>'Въведи администраторската парола.']);
try {
    $pdo=app_db();
    $row=$pdo->query('SELECT password_hash FROM admin_auth WHERE id=1')->fetch();
    $hash=(string)($row['password_hash'] ?? ($config['admin_password_hash'] ?? ''));
    if ($hash==='' || $hash==='PASTE_PASSWORD_HASH_HERE' || !password_verify($password,$hash)) {
        $attempts[]=$now; $_SESSION['login_attempts']=$attempts;
        api_json(401,['success'=>false,'message'=>'Невалидна администраторска парола.']);
    }
    session_regenerate_id(true);
    $_SESSION['authenticated']=true;
    $_SESSION['csrf']=bin2hex(random_bytes(32));
    $_SESSION['login_attempts']=[];
    api_json(200,['success'=>true,'csrf'=>$_SESSION['csrf']]);
} catch (Throwable $e) {
    error_log('Admin login error: '.$e->getMessage());
    api_json(503,['success'=>false,'message'=>'Неуспешна връзка със системата. Провери настройките на хостинга.']);
}
