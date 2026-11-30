<?php
require 'app.php';
$u = user();
if (!$u) go('index.php?page=login');
$o = q('SELECT * FROM orders WHERE id=?', [(int)($_GET['id'] ?? 0)])->fetch();
if (!$o || ($o['user_id'] != $u['id'] && $u['role'] !== 'admin')) {
    http_response_code(403);
    exit('Akses ditolak.');
}
$key = ($_GET['type'] ?? '') === 'result' ? 'result_path' : 'file_path';
$file = $o[$key];
if (!$file || !is_file(__DIR__ . '/storage/' . basename($file))) {
    http_response_code(404);
    exit('File tidak ditemukan.');
}
header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="dokumen-' . $o['id'] . '.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
readfile(__DIR__ . '/storage/' . basename($file));
