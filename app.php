<?php
ob_start();
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
session_start();
date_default_timezone_set('Asia/Makassar');
$c = require __DIR__ . '/config.php';
try {
    $db = new PDO("mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) {
    http_response_code(503);
    exit('Database belum terhubung. Import database.sql melalui phpMyAdmin dan periksa config.php.');
}
function q($sql, $params = [])
{
    global $db;
    $s = $db->prepare($sql);
    $s->execute($params);
    return $s;
}
function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
function rp($n)
{
    return 'Rp' . number_format((float)$n, 0, ',', '.');
}
function go($url)
{
    header('Location: ' . $url);
    exit;
}
function user()
{
    return isset($_SESSION['uid']) ? q('SELECT id,name,email,role FROM users WHERE id=?', [$_SESSION['uid']])->fetch() : false;
}
function admin()
{
    $u = user();
    if (!$u || $u['role'] !== 'admin') {
        http_response_code(403);
        exit('Akses ditolak.');
    }
    return $u;
}
function csrf()
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}
function token()
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '') || empty($_SESSION['csrf'])) throw new Exception('Sesi formulir tidak valid. Muat ulang halaman.');
}
function flash($s)
{
    $_SESSION['flash'] = $s;
}
function uploaded()
{
    if (empty($_FILES['file']['name'])) return null;
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10 * 1024 * 1024) throw new Exception('Unggahan gagal atau lebih dari 10 MB.');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png'])) throw new Exception('Jenis file tidak didukung.');
    $name = bin2hex(random_bytes(20)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/storage/' . $name)) throw new Exception('File gagal disimpan.');
    return $name;
}
