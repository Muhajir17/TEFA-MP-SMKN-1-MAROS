<?php
require "app.php";
require "payment_helpers.php";
header('Cache-Control: private, no-store');
$u = user();
if (!$u) {
    go("index.php?page=login");
}
$isAdmin = $u["role"] === "admin";
$error = "";
$uploadedPath = null;
$settingsPage = isset($_GET["settings"]);
$orderId = (int) ($_GET["order"] ?? 0);
try {
    $settings = q("SELECT * FROM payment_settings WHERE id=1")->fetch();
} catch (PDOException $e) {
    http_response_code(503);
    exit(
        "Fitur pembayaran belum diaktifkan. Import migrasi_pembayaran.sql melalui phpMyAdmin. Data lama tidak dihapus."
    );
}
if ($settingsPage) {
    admin();
}
if ($orderId) {
    $order = q(
        "SELECT o.*,u.name customer FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?",
        [$orderId],
    )->fetch();
    if (!$order || (!$isAdmin && $order["user_id"] != $u["id"])) {
        http_response_code(403);
        exit("Akses ditolak.");
    }
}
try {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        token();
        $action = $_POST["action"] ?? "";
        if ($action === "settings" && $settingsPage) {
            admin();
            $qr = $settings["qr_path"];
            if (!empty($_FILES["file"]["name"])) {
                $qr = $uploadedPath = payment_upload(true);
            }
            if (isset($_POST["remove_qr"])) {
                $qr = null;
            }
            foreach (
                [
                    "bank_name" => 100,
                    "account_number" => 100,
                    "account_name" => 150,
                    "instructions" => 5000,
                ]
                as $key => $max
            ) {
                if (mb_strlen($_POST[$key] ?? "") > $max) {
                    throw new Exception("Data pengaturan terlalu panjang.");
                }
            }
            q(
                "UPDATE payment_settings SET bank_name=?,account_number=?,account_name=?,instructions=?,qr_path=? WHERE id=1",
                [
                    trim($_POST["bank_name"]),
                    trim($_POST["account_number"]),
                    trim($_POST["account_name"]),
                    trim($_POST["instructions"]),
                    $qr,
                ],
            );
            flash("Pengaturan pembayaran disimpan.");
            go("payments.php?settings=1");
        }
        if (!$orderId) {
            throw new Exception("Pilih pesanan terlebih dahulu.");
        }
        $db->beginTransaction();
        // Kunci pesanan yang sama untuk penerbitan, unggahan, dan verifikasi.
        $locked = q("SELECT * FROM orders WHERE id=? FOR UPDATE", [$orderId])->fetch();
        $invoice = q("SELECT * FROM invoices WHERE order_id=?", [$orderId])->fetch();
        if ($action === "invoice") {
            admin();
            if ($locked["status"] === "Dibatalkan") {
                throw new Exception("Pesanan batal tidak dapat ditagihkan.");
            }
            if (q("SELECT COUNT(*) FROM payments WHERE order_id=?", [$orderId])->fetchColumn()) {
                throw new Exception("Tagihan terkunci karena riwayat pembayaran sudah ada.");
            }
            $amount = nominal($_POST["amount"] ?? "");
            $dp = nominal($_POST["dp_amount"] ?? "");
            if ($amount < 1 || $dp > $amount) {
                throw new Exception("Total harus positif dan DP tidak melebihi total.");
            }
            if (strlen($_POST["note"] ?? "") > 5000) {
                throw new Exception("Catatan terlalu panjang.");
            }
            q(
                "INSERT INTO invoices(order_id,amount,dp_amount,note,issued_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),dp_amount=VALUES(dp_amount),note=VALUES(note),issued_by=VALUES(issued_by),issued_at=CURRENT_TIMESTAMP",
                [$orderId, $amount, $dp, trim($_POST["note"]), $u["id"]],
            );
        } elseif ($action === "submit") {
            if ($locked["user_id"] != $u["id"]) {
                throw new Exception("Hanya pemilik pesanan dapat mengirim bukti.");
            }
            if (!$invoice || $locked["status"] === "Dibatalkan") {
                throw new Exception("Tagihan belum tersedia atau pesanan telah dibatalkan.");
            }
            if (
                q(
                    "SELECT COUNT(*) FROM payments WHERE order_id=? AND status='Menunggu verifikasi'",
                    [$orderId],
                )->fetchColumn()
            ) {
                throw new Exception("Tunggu verifikasi bukti sebelumnya.");
            }
            $paid = paid_total($orderId);
            $remaining = (int) $invoice["amount"] - $paid;
            $amount = nominal($_POST["amount"] ?? "");
            $minimum =
                $paid === 0 && (int) $invoice["dp_amount"] > 0
                    ? (int) $invoice["dp_amount"]
                    : $remaining;
            if ($remaining <= 0 || $amount < $minimum || $amount > $remaining) {
                throw new Exception(
                    "Nominal harus memenuhi minimum pembayaran dan tidak melebihi sisa tagihan.",
                );
            }
            $method = $_POST["method"] ?? "";
            if (!in_array($method, ["Transfer bank", "QRIS"])) {
                throw new Exception("Metode tidak valid.");
            }
            if (
                $method === "Transfer bank" &&
                (!$settings["bank_name"] ||
                    !$settings["account_number"] ||
                    !$settings["account_name"])
            ) {
                throw new Exception("Rekening belum diatur admin.");
            }
            if ($method === "QRIS" && !$settings["qr_path"]) {
                throw new Exception("QRIS belum diatur admin.");
            }
            $sender = trim($_POST["sender_name"] ?? "");
            if (!$sender || mb_strlen($sender) > 150) {
                throw new Exception("Nama pengirim wajib diisi, maksimal 150 karakter.");
            }
            $uploadedPath = payment_upload();
            q(
                "INSERT INTO payments(order_id,amount,method,sender_name,proof_path) VALUES(?,?,?,?,?)",
                [$orderId, $amount, $method, $sender, $uploadedPath],
            );
        } elseif ($action === "review") {
            admin();
            $p = q("SELECT * FROM payments WHERE id=? AND order_id=? FOR UPDATE", [
                (int) $_POST["payment_id"],
                $orderId,
            ])->fetch();
            if (!$p || $p["status"] !== "Menunggu verifikasi") {
                throw new Exception("Bukti sudah diproses atau tidak ditemukan.");
            }
            $decision = $_POST["decision"] ?? "";
            if (!in_array($decision, ["Diterima", "Ditolak"])) {
                throw new Exception("Keputusan tidak valid.");
            }
            $note = trim($_POST["review_note"] ?? "");
            if (strlen($note) > 5000 || ($decision === "Ditolak" && !$note)) {
                throw new Exception("Tuliskan alasan penolakan, maksimal 5.000 karakter.");
            }
            if ($decision === "Diterima") {
                if ($locked["status"] === "Dibatalkan") {
                    throw new Exception(
                        "Pesanan dibatalkan. Tolak bukti dan koordinasikan pengembalian dana bila dana sudah masuk.",
                    );
                }
                if (paid_total($orderId) + (int) $p["amount"] > (int) $invoice["amount"]) {
                    throw new Exception("Pembayaran melebihi tagihan.");
                }
                if (empty($_POST["funds_checked"])) {
                    throw new Exception("Periksa dana masuk lalu centang konfirmasi.");
                }
            }
            q(
                "UPDATE payments SET status=?,review_note=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?",
                [$decision, $note, $u["id"], $p["id"]],
            );
        } else {
            throw new Exception("Aksi tidak dikenal.");
        }
        $db->commit();
        flash("Data pembayaran berhasil disimpan.");
        go("payments.php?order=" . $orderId);
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($uploadedPath && is_file(__DIR__ . "/storage/" . $uploadedPath)) {
        unlink(__DIR__ . "/storage/" . $uploadedPath);
    }
    $error =
        $e instanceof PDOException
            ? "Gagal menyimpan pembayaran. Periksa data dan coba lagi."
            : $e->getMessage();
}
$settings = q("SELECT * FROM payment_settings WHERE id=1")->fetch();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Pembayaran | Work Office</title>
    <link rel="stylesheet" href="assets/bootstrap.min.css">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<aside>
    <a class="brand" href="index.php"><span class="logo">t.</span> Work<span>Office</span></a>
    <small>SMKN 1 MAROS</small>
    <nav>
        <a href="index.php">Jelajahi layanan</a>
        <a href="index.php?page=dashboard">Dashboard</a>
        <a href="payments.php">Pembayaran</a>
        <?php if ($isAdmin): ?><a href="payments.php?settings=1">Rekening & QRIS</a><?php endif; ?>
    </nav>
</aside>
<main>
<header><span>Tagihan & pembayaran</span><b><?= h($u["name"]) ?></b></header>
<div class="content">
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
<?php if (isset($_SESSION["flash"])): ?><div class="alert alert-success"><?= h(
    $_SESSION["flash"],
) ?></div><?php unset($_SESSION["flash"]);endif; ?>
<?php if ($settingsPage): ?>
    <h1>Pengaturan pembayaran</h1>
    <p>Masukkan rekening resmi dan unggah gambar QRIS merchant yang sudah aktif.</p>
    <form class="panel" method="post" enctype="multipart/form-data">
        <?= csrf() ?><input type="hidden" name="action" value="settings">
        <label>Nama bank<input name="bank_name" maxlength="100" value="<?= h(
            $settings["bank_name"],
        ) ?>"></label>
        <label>Nomor rekening<input name="account_number" maxlength="100" value="<?= h(
            $settings["account_number"],
        ) ?>"></label>
        <label>Atas nama<input name="account_name" maxlength="150" value="<?= h(
            $settings["account_name"],
        ) ?>"></label>
        <label>Petunjuk pembayaran<textarea name="instructions" maxlength="5000" rows="3"><?= h(
            $settings["instructions"],
        ) ?></textarea></label>
        <label>Gambar QRIS resmi, PNG/JPG maksimal 5 MB<input type="file" name="file" accept=".png,.jpg,.jpeg"></label>
        <?php if ($settings["qr_path"]): ?>
            <img src="payment_file.php?qr=1" alt="QRIS merchant" style="max-width:260px;display:block;margin-top:15px">
            <label class="check"><input type="checkbox" name="remove_qr"> Hapus QRIS aktif</label>
        <?php endif; ?>
        <button class="btn btn-dark mt-3">Simpan pengaturan</button>
    </form>
<?php elseif ($orderId):

    $invoice = q("SELECT * FROM invoices WHERE order_id=?", [$orderId])->fetch();
    $payments = q(
        "SELECT p.*,u.name reviewer FROM payments p LEFT JOIN users u ON u.id=p.reviewed_by WHERE order_id=? ORDER BY p.id DESC",
        [$orderId],
    )->fetchAll();
    $paid = paid_total($orderId);
    $pending = count(array_filter($payments, fn($p) => $p["status"] === "Menunggu verifikasi"));
    $remaining = $invoice ? (int) $invoice["amount"] - $paid : 0;
    ?>
    <a href="index.php?page=detail&id=<?= $orderId ?>">← Detail pesanan</a>
    <h1 class="mt-4 judul-tagihan">Tagihan #TEFA-<?= $orderId ?></h1>
    <p><?= h($order["item_name"]) ?> · <?= h($order["customer"]) ?> · Status pekerjaan: <?= h(
     $order["status"],
 ) ?></p>
    <span class="badge-soft"><?= h(payment_label($invoice, $paid, $pending)) ?></span>
    <?php if (
        $order["status"] === "Dibatalkan"
    ): ?><div class="alert alert-warning mt-3">Pesanan dibatalkan. Pembayaran baru ditutup. Dana yang sudah diterima tetap dicatat; pengembalian dana dikoordinasikan secara manual dengan admin.</div><?php endif; ?>
    <div class="stats">
        <div class="panel"><small>Total tagihan</small><h2><?= $invoice
            ? rp($invoice["amount"])
            : "—" ?></h2></div>
        <div class="panel"><small>Diterima</small><h2><?= rp($paid) ?></h2></div>
        <div class="panel"><small>Sisa tagihan</small><h2><?= rp($remaining) ?></h2></div>
        <div class="panel"><small>Minimum DP awal</small><h2><?= $invoice &&
        $invoice["dp_amount"] > 0
            ? rp($invoice["dp_amount"])
            : "Bayar penuh" ?></h2></div>
    </div>
    <?php if ($invoice): ?>
        <div class="panel"><h3>Catatan tagihan</h3><p class="preline"><?= h(
            $invoice["note"] ?: "Tidak ada catatan tambahan.",
        ) ?></p>
        <?php if (
            $remaining === 0
        ): ?><a class="btn btn-dark" href="receipt.php?order=<?= $orderId ?>">Kuitansi / Simpan PDF ↗</a><?php endif; ?></div>
    <?php else: ?><p>Admin belum menerbitkan tagihan. Estimasi pesanan: <?= rp(
    $order["total"],
) ?>. Tunggu konfirmasi total akhir sebelum membayar.</p><?php endif; ?>
    <?php if ($isAdmin): ?>
        <form class="panel mt-4" method="post">
            <?= csrf() ?><input type="hidden" name="action" value="invoice">
            <h2>Tetapkan tagihan</h2>
            <p>Tagihan terpisah dari estimasi pesanan. Setelah bukti pertama dikirim, nominal tagihan dikunci.</p>
            <label>Total akhir (Rp)<input type="number" name="amount" min="1" max="999999999999" required value="<?= h(
                $invoice["amount"] ?? $order["total"],
            ) ?>" <?= count($payments) ? "disabled" : "" ?>></label>
            <label>Minimum DP (Rp), isi 0 untuk wajib penuh<input type="number" name="dp_amount" min="0" required value="<?= h(
                $invoice["dp_amount"] ?? 0,
            ) ?>" <?= count($payments) ? "disabled" : "" ?>></label>
            <label>Catatan / kesepakatan<textarea name="note" maxlength="5000" <?= count($payments)
                ? "disabled"
                : "" ?>><?= h($invoice["note"] ?? "") ?></textarea></label>
            <button class="btn btn-dark mt-3" <?= count($payments) ||
            $order["status"] === "Dibatalkan"
                ? "disabled"
                : "" ?>>Terbitkan / perbarui tagihan</button>
        </form>
    <?php elseif ($invoice && $remaining > 0 && !$pending && $order["status"] !== "Dibatalkan"):

        $bankReady =
            $settings["bank_name"] && $settings["account_number"] && $settings["account_name"];
        $minimum =
            $paid === 0 && (int) $invoice["dp_amount"] > 0
                ? (int) $invoice["dp_amount"]
                : $remaining;
        ?>
        <div class="two-col">
        <div class="panel"><h2>Tujuan pembayaran</h2>
            <?php if ($bankReady): ?><p><b><?= h(
    $settings["bank_name"],
) ?></b><br>Nomor rekening: <?= h($settings["account_number"]) ?><br>Atas nama: <?= h(
    $settings["account_name"],
) ?></p><?php endif; ?>
            <?php if (
                $settings["qr_path"]
            ): ?><img src="payment_file.php?qr=1" alt="QRIS merchant TEFA" style="width:100%;max-width:300px"><p><a href="payment_file.php?qr=1&download=1">Unduh QRIS</a></p><?php endif; ?>
            <p class="preline"><?= h($settings["instructions"]) ?></p>
            <?php if (
                !$bankReady &&
                !$settings["qr_path"]
            ): ?><p>Admin belum mengatur tujuan pembayaran. Jangan membayar sebelum petunjuk tersedia.</p><?php endif; ?>
        </div>
        <?php if ($bankReady || $settings["qr_path"]): ?>
        <form class="panel" method="post" enctype="multipart/form-data">
            <?= csrf() ?><input type="hidden" name="action" value="submit"><h2>Kirim bukti pembayaran</h2>
            <p>Minimum pembayaran saat ini: <?= rp(
                $minimum,
            ) ?>. Unggahan belum berarti dana telah diterima.</p>
            <label>Metode<select name="method"><?php
            if ($bankReady): ?><option>Transfer bank</option><?php endif;
            if ($settings["qr_path"]): ?><option>QRIS</option><?php endif;
            ?></select></label>
            <label>Nama pengirim<input name="sender_name" maxlength="150" required></label>
            <label>Nominal yang ditransfer (Rp)<input type="number" name="amount" min="<?= $minimum ?>" max="<?= $remaining ?>" value="<?= $minimum ?>" required></label>
            <label>Bukti PNG/JPG/PDF, maksimal 5 MB<input type="file" name="file" required accept=".png,.jpg,.jpeg,.pdf"></label>
            <button class="btn btn-dark mt-3">Kirim untuk diverifikasi</button>
        </form>
        <?php endif; ?></div>
    <?php
    elseif (
        $pending &&
        !$isAdmin
    ): ?><p class="mt-4">Bukti sedang diperiksa. Tunggu keputusan admin sebelum mengirim pembayaran berikutnya.</p><?php endif; ?>
    <h2 class="mt-4">Riwayat pembayaran</h2>
    <?php if (!$payments): ?><p>Belum ada pembayaran.</p><?php endif; ?>
    <?php foreach ($payments as $p): ?>
        <div class="panel mt-3">
            <span class="badge-soft"><?= h($p["status"]) ?></span>
            <h3 class="mt-3">#PAY-<?= $p["id"] ?> · <?= rp($p["amount"]) ?></h3>
            <p><?= h($p["method"]) ?> · <?= h($p["sender_name"]) ?> · <?= h(
     $p["created_at"],
 ) ?> WITA</p>
            <a href="payment_file.php?id=<?= $p["id"] ?>">Unduh bukti pembayaran ↗</a>
            <?php if ($p["reviewed_at"]): ?><p class="mt-2">Diperiksa <?= h(
    $p["reviewer"],
) ?> · <?= h($p["reviewed_at"]) ?> WITA<br><?= h($p["review_note"]) ?></p><?php endif; ?>
            <?php if ($isAdmin && $p["status"] === "Menunggu verifikasi"): ?>
            <form method="post" class="mt-3">
                <?= csrf() ?><input type="hidden" name="action" value="review"><input type="hidden" name="payment_id" value="<?= $p[
    "id"
] ?>">
                <label>Catatan / alasan penolakan<textarea name="review_note" maxlength="5000"></textarea></label>
                <label class="check"><input type="checkbox" name="funds_checked"> Saya sudah memeriksa dana masuk di rekening / aplikasi merchant.</label>
                <button class="btn btn-dark mt-3" name="decision" value="Diterima">Terima pembayaran</button>
                <button class="btn btn-outline-danger mt-3" name="decision" value="Ditolak">Tolak bukti</button>
            </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php
else:
    $rows = q(
        "SELECT o.id,o.item_name,o.status,o.user_id,u.name customer,i.amount,i.dp_amount,
        COALESCE(p.paid,0) paid,COALESCE(p.pending,0) pending
        FROM orders o JOIN users u ON u.id=o.user_id
        LEFT JOIN invoices i ON i.order_id=o.id
        LEFT JOIN (SELECT order_id,SUM(CASE WHEN status='Diterima' THEN amount ELSE 0 END) paid,
        SUM(CASE WHEN status='Menunggu verifikasi' THEN 1 ELSE 0 END) pending FROM payments GROUP BY order_id) p ON p.order_id=o.id " .
            ($isAdmin ? "" : "WHERE o.user_id=? ") .
            "ORDER BY o.id DESC",
        $isAdmin ? [] : [$u["id"]],
    )->fetchAll(); ?>
    <h1 class="judul-tagihan"><?= $isAdmin ? "Rekap pembayaran" : "Pembayaran saya" ?></h1>
    <p>Status pembayaran terpisah dari status pengerjaan pesanan.</p>
    <?php if ($isAdmin): ?>
        <a class="btn btn-dark mb-3" href="payments.php?settings=1">Atur rekening & QRIS</a>
        <div class="stats">
            <div class="panel"><small>Dana diterima (kumulatif)</small><h2><?= rp(
                array_sum(array_column($rows, "paid")),
            ) ?></h2></div>
            <div class="panel"><small>Bukti menunggu verifikasi</small><h2><?= array_sum(
                array_column($rows, "pending"),
            ) ?></h2></div>
        </div>
        <p>Dana diterima termasuk pesanan yang kemudian dibatalkan. Pengembalian dana belum dicatat otomatis.</p>
    <?php endif; ?>
    <div class="panel table-responsive"><table class="table align-middle">
        <thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Tagihan</th><th>Diterima</th><th>Sisa</th><th>Status pembayaran</th><th></th></tr></thead>
        <tbody><?php
        foreach ($rows as $r): ?>
        <tr><td>#TEFA-<?= $r["id"] ?><br><?= h($r["item_name"]) ?><br><small>Pekerjaan: <?= h(
    $r["status"],
) ?></small></td>
            <td><?= h($r["customer"]) ?></td><td><?= $r["amount"] !== null
    ? rp($r["amount"])
    : "Belum ditagihkan" ?></td>
            <td><?= rp($r["paid"]) ?></td><td><?= $r["amount"] !== null
    ? rp((int) $r["amount"] - (int) $r["paid"])
    : "—" ?></td>
            <td><?= h(
                payment_label(
                    $r["amount"] !== null ? $r : false,
                    (int) $r["paid"],
                    (int) $r["pending"],
                ),
            ) ?></td>
            <td><a href="payments.php?order=<?= $r["id"] ?>">Buka ↗</a></td></tr>
        <?php endforeach;
        if (!$rows): ?><tr><td colspan="7">Belum ada pesanan.</td></tr><?php endif;
        ?></tbody>
    </table></div>
<?php
endif; ?>
<footer>Work Office · SMKN 1 Maros · Pembayaran diverifikasi manual</footer>
</div></main>
</body></html>
