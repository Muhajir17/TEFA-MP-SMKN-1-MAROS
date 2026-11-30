<?php
require "app.php";
$u = user();
if (!$u) {
    http_response_code(403);
    exit("Silakan masuk.");
}
if (isset($_GET["qr"])) {
    $path = q("SELECT qr_path FROM payment_settings WHERE id=1")->fetchColumn();
} else {
    $p = q(
        "SELECT p.proof_path,o.user_id FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.id=?",
        [(int) ($_GET["id"] ?? 0)],
    )->fetch();
    if (!$p || ($u["role"] !== "admin" && $p["user_id"] != $u["id"])) {
        http_response_code(403);
        exit("Akses ditolak.");
    }
    $path = $p["proof_path"];
}
$file = __DIR__ . "/storage/" . basename($path ?: "");
if (!$path || !is_file($file)) {
    http_response_code(404);
    exit("File tidak ditemukan.");
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
$inline =
    isset($_GET["qr"]) && !isset($_GET["download"]) && in_array($mime, ["image/png", "image/jpeg"]);
header("Content-Type: " . ($inline ? $mime : "application/octet-stream"));
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
header(
    "Content-Disposition: " .
        ($inline ? "inline" : "attachment") .
        '; filename="pembayaran.' .
        pathinfo($file, PATHINFO_EXTENSION) .
        '"',
);
readfile($file);
