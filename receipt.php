<?php
require "app.php";
require "payment_helpers.php";
$u = user();
if (!$u) {
    go("index.php?page=login");
}
$id = (int) ($_GET["order"] ?? 0);
$o = q(
    "SELECT o.*,u.name customer,i.amount,i.note,i.issued_at FROM orders o JOIN users u ON u.id=o.user_id JOIN invoices i ON i.order_id=o.id WHERE o.id=?",
    [$id],
)->fetch();
if (!$o || ($u["role"] !== "admin" && $o["user_id"] != $u["id"])) {
    http_response_code(403);
    exit("Akses ditolak.");
}
$paid = paid_total($id);
if ($paid < (int) $o["amount"]) {
    http_response_code(403);
    exit("Kuitansi tersedia setelah lunas.");
}
$payments = q("SELECT * FROM payments WHERE order_id=? AND status='Diterima' ORDER BY id", [
    $id,
])->fetchAll();
header("Cache-Control: private, no-store");
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kuitansi TEFA-<?= $id ?></title>
<style>
body{font:15px "Segoe UI",sans-serif;color:#193b34;max-width:800px;margin:45px auto;padding:25px}h1{font-size:32px}header{display:flex;justify-content:space-between;border-bottom:2px solid #193b34;padding-bottom:20px}.stamp{font-weight:700;color:#397835}table{width:100%;border-collapse:collapse;margin:25px 0}th,td{text-align:left;padding:12px 5px;border-bottom:1px solid #ddd}.total{font-size:23px;text-align:right}p{line-height:1.8}button,a{padding:10px;cursor:pointer}@media print{.noprint{display:none}body{margin:0;max-width:none}}
</style>
</head>
<body>
<div class="noprint"><a href="payments.php?order=<?= $id ?>">← Pembayaran</a> <button onclick="window.print()">Cetak / Simpan sebagai PDF</button></div>
<header><div><h1>TEFA Studio</h1><p>SMKN 1 Maros</p></div><div><h2>KUITANSI</h2><p>No. KWT-TEFA-<?= $id ?><br><span class="stamp">LUNAS</span></p></div></header>
<p>Telah diterima dari: <b><?= h($o["customer"]) ?></b><br>
Untuk: <b><?= h($o["item_name"]) ?></b><br>Pesanan: #TEFA-<?= $id ?><br>
Jumlah: <?= h($o["quantity"] . " " . $o["unit"]) ?><br>Tagihan diterbitkan: <?= h(
    $o["issued_at"],
) ?> WITA</p>
<table><thead><tr><th>Referensi</th><th>Metode</th><th>Diverifikasi (WITA)</th><th>Nominal</th></tr></thead><tbody>
<?php foreach ($payments as $p): ?><tr><td>PAY-<?= $p["id"] ?></td><td><?= h(
    $p["method"],
) ?></td><td><?= h($p["reviewed_at"]) ?></td><td><?= rp(
    $p["amount"],
) ?></td></tr><?php endforeach; ?>
</tbody></table>
<p class="total">Total diterima: <b><?= rp($paid) ?></b><br>Sisa: <?= rp(0) ?></p>
<p><?= h($o["note"]) ?></p>
<?php if (
    $o["status"] === "Dibatalkan"
): ?><p>Pesanan telah dibatalkan. Dokumen ini mencatat penerimaan dana; pengembalian dana dikonfirmasi secara terpisah.</p><?php endif; ?>
<hr><p>Kuitansi elektronik berdasarkan pembayaran yang telah diverifikasi admin.<br>Dicetak: <?= date(
    "d-m-Y H:i",
) ?> WITA</p>
</body></html>
