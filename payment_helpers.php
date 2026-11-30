<?php
// Semua perhitungan nominal memakai rupiah bulat.
function nominal($value)
{
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false || $n < 0 || $n > 999999999999) {
        throw new Exception("Nominal harus berupa rupiah bulat yang valid.");
    }
    return $n;
}

function paid_total($orderId)
{
    return (int) q(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE order_id=? AND status='Diterima'",
        [$orderId],
    )->fetchColumn();
}

function payment_label($invoice, $paid, $pending)
{
    if (!$invoice) {
        return "Belum ditagihkan";
    }
    if ($paid >= (int) $invoice["amount"]) {
        return "Lunas";
    }
    if ($pending) {
        return "Menunggu verifikasi";
    }
    if ($paid > 0) {
        return "DP / sebagian diterima";
    }
    return "Belum dibayar";
}

function payment_upload($qr = false)
{
    $f = $_FILES["file"] ?? null;
    if (!$f || $f["error"] !== UPLOAD_ERR_OK || $f["size"] > 5 * 1024 * 1024) {
        throw new Exception("Pilih file valid, maksimal 5 MB. Periksa juga batas upload PHP.");
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);
    $allowed = ["image/png" => "png", "image/jpeg" => "jpg"];
    if (!$qr) {
        $allowed["application/pdf"] = "pdf";
    }
    if (!isset($allowed[$mime])) {
        throw new Exception(
            $qr ? "QRIS harus berupa PNG/JPG." : "Bukti harus berupa PNG, JPG, atau PDF.",
        );
    }
    if (str_starts_with($mime, "image/") && !getimagesize($f["tmp_name"])) {
        throw new Exception("Gambar tidak valid.");
    }
    $path = bin2hex(random_bytes(24)) . "." . $allowed[$mime];
    if (!move_uploaded_file($f["tmp_name"], __DIR__ . "/storage/" . $path)) {
        throw new Exception("File gagal disimpan.");
    }
    return $path;
}
