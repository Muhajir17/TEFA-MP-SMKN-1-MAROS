<?php
require 'app.php';
$page = $_GET['page'] ?? 'home';
$u = user();
$error = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        token();
        $a = $_POST['action'] ?? '';
        if (in_array($a, ['register', 'setup'])) {
            if ($a === 'setup' && q("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()) throw new Exception('Admin sudah dibuat.');
            if (!trim($_POST['name']) || !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL) || strlen($_POST['password']) < 8) throw new Exception('Isi nama, email valid dan sandi minimal 8 karakter.');
            q('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)', [trim($_POST['name']), trim($_POST['email']), password_hash($_POST['password'], PASSWORD_DEFAULT), $a === 'setup' ? 'admin' : 'user']);
            session_regenerate_id(true);
            $_SESSION['uid'] = $db->lastInsertId();
            go('?page=dashboard');
        }
        if ($a === 'login') {
            $r = q('SELECT * FROM users WHERE email=?', [trim($_POST['email'])])->fetch();
            if (!$r || !password_verify($_POST['password'], $r['password'])) throw new Exception('Email atau sandi salah.');
            session_regenerate_id(true);
            $_SESSION['uid'] = $r['id'];
            go('?page=dashboard');
        }
        if ($a === 'logout') {
            $_SESSION = [];
            session_destroy();
            go('index.php');
        }
        if ($a === 'save') {
            admin();
            $cat = $_POST['category'];
            $price = filter_var($_POST['price'], FILTER_VALIDATE_INT);
            $stock = filter_var($_POST['stock'], FILTER_VALIDATE_INT);
            if (!trim($_POST['name']) || !trim($_POST['unit']) || !in_array($cat, ['Dokumen', 'MC & Event', 'Cetak & Jilid', 'ATK']) || $price === false || $price < 0 || $stock === false || $stock < 0) throw new Exception('Data katalog tidak valid.');
            $args = [trim($_POST['name']), $cat, trim($_POST['description']), $price, trim($_POST['unit']), $stock, isset($_POST['active']) ? 1 : 0];
            if ((int)$_POST['id']) {
                $args[] = (int)$_POST['id'];
                q('UPDATE services SET name=?,category=?,description=?,price=?,unit=?,stock=?,active=? WHERE id=?', $args);
            } else q('INSERT INTO services(name,category,description,price,unit,stock,active) VALUES(?,?,?,?,?,?,?)', $args);
            flash('Katalog disimpan.');
            go('?page=catalog');
        }
        if ($a === 'order') {
            if (!$u) go('?page=login');
            $qty = filter_var($_POST['quantity'], FILTER_VALIDATE_INT);
            if (!$qty || $qty < 1 || $qty > 10000 || !preg_match('/^[+0-9 ()-]{8,25}$/', $_POST['phone'])) throw new Exception('Periksa jumlah dan nomor telepon.');
            $db->beginTransaction();
            $s = q('SELECT * FROM services WHERE id=? FOR UPDATE', [(int)$_POST['service_id']])->fetch();
            if (!$s || !$s['active']) throw new Exception('Layanan tidak tersedia.');
            $date = null;
            if ($s['category'] === 'MC & Event') {
                $dt = DateTime::createFromFormat('Y-m-d\TH:i', $_POST['event_date'] ?? '');
                if (!$dt || $dt->format('Y-m-d\TH:i') !== $_POST['event_date'] || $dt <= new DateTime()) throw new Exception('Pilih jadwal acara di masa mendatang.');
                $date = $dt->format('Y-m-d H:i:s');
                $qty = 1;
                if (q("SELECT COUNT(*) FROM orders WHERE service_id=? AND DATE(event_date)=DATE(?) AND status IN ('Dikonfirmasi','Diproses','Selesai')", [$s['id'], $date])->fetchColumn()) throw new Exception('MC sudah terjadwal pada tanggal tersebut.');
            }
            if ($s['category'] === 'ATK') {
                if ($s['stock'] < $qty) throw new Exception('Stok tidak cukup.');
                q('UPDATE services SET stock=stock-? WHERE id=?', [$qty, $s['id']]);
            }
            $file = uploaded();
            q('INSERT INTO orders(user_id,service_id,item_name,unit,quantity,total,event_date,phone,notes,file_path) VALUES(?,?,?,?,?,?,?,?,?,?)', [$u['id'], $s['id'], $s['name'], $s['unit'], $qty, $qty * $s['price'], $date, trim($_POST['phone']), trim($_POST['notes']), $file]);
            $db->commit();
            flash('Pesanan berhasil dibuat. Tunggu konfirmasi admin.');
            go('?page=dashboard');
        }
        if ($a === 'status') {
            admin();
            $db->beginTransaction();
            $o = q('SELECT o.*,s.category FROM orders o JOIN services s ON s.id=o.service_id WHERE o.id=? FOR UPDATE', [(int)$_POST['id']])->fetch();
            if (!$o) throw new Exception('Pesanan tidak ditemukan.');
            $st = $_POST['status'];
            $flow = ['Menunggu' => ['Menunggu', 'Dikonfirmasi', 'Dibatalkan'], 'Dikonfirmasi' => ['Dikonfirmasi', 'Diproses', 'Dibatalkan'], 'Diproses' => ['Diproses', 'Selesai', 'Dibatalkan'], 'Selesai' => ['Selesai'], 'Dibatalkan' => ['Dibatalkan']];
            if (!in_array($st, $flow[$o['status']])) throw new Exception('Ikuti urutan Menunggu → Dikonfirmasi → Diproses → Selesai.');
            if ($o['category'] === 'MC & Event' && $st === 'Dikonfirmasi') {
                q('SELECT id FROM services WHERE id=? FOR UPDATE', [$o['service_id']]);
                if (q("SELECT COUNT(*) FROM orders WHERE service_id=? AND id<>? AND DATE(event_date)=DATE(?) AND status IN ('Dikonfirmasi','Diproses','Selesai')", [$o['service_id'], $o['id'], $o['event_date']])->fetchColumn()) throw new Exception('Jadwal MC bentrok.');
            }
            if ($o['category'] === 'ATK' && $st === 'Dibatalkan' && $o['status'] !== 'Dibatalkan') q('UPDATE services SET stock=stock+? WHERE id=?', [$o['quantity'], $o['service_id']]);
            $f = uploaded() ?? $o['result_path'];
            q('UPDATE orders SET status=?,admin_note=?,result_path=? WHERE id=?', [$st, trim($_POST['admin_note']), $f, $o['id']]);
            $db->commit();
            flash('Pesanan diperbarui.');
            go('?page=detail&id=' . $o['id']);
        }
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    $error = $e instanceof PDOException ? 'Gagal menyimpan. Periksa data; email mungkin sudah terdaftar.' : $e->getMessage();
}
$u = user();
$cats = ['Dokumen', 'MC & Event', 'Cetak & Jilid', 'ATK'];
function field($n, $label, $v = '', $type = 'text', $extra = '')
{
    echo '<label>' . h($label) . '<input name="' . h($n) . '" type="' . h($type) . '" value="' . h($v) . '" ' . $extra . ' required></label>';
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Work Job Station | SMKN 1 Maros</title>
    <link rel="stylesheet" href="assets/bootstrap.min.css">
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>
    <aside><a class="brand" href="index.php"><span class="logo">t.</span> Work<span>Office</span></a><small>SMKN 1 MAROS</small>
        <div class="nav-label">RUANG LAYANAN</div>
        <nav><a href="index.php">▦ &nbsp; Jelajahi layanan</a><?php if ($u): ?><a href="payments.php">Pembayaran</a><a href="?page=dashboard">◷ &nbsp; <?= $u['role'] === 'admin' ? 'Dashboard admin' : 'Pesanan saya' ?></a><?php if ($u['role'] === 'admin'): ?><a href="?page=catalog">▤ &nbsp; Kelola katalog</a><?php endif;
                                                                                                                                                                                                                                                            else: ?><a href="?page=login">↗ &nbsp; Masuk akun</a><?php endif; ?></nav>
        <div class="aside-bottom">● Belajar. Berkarya. Melayani.<p>Teaching Factory<br>Layanan sekolah, kualitas profesional.</p>
        </div>
    </aside>
    <main>
        <header><span>Layanan kreatif & kebutuhan kantor</span>
            <div><?php if ($u): ?><b><?= h($u['name']) ?></b>
                    <form class="inline" method="post"><?= csrf() ?><input type="hidden" name="action" value="logout"><button class="text-button">Keluar</button></form><?php else: ?><a href="?page=login">Masuk</a> <a class="btn btn-dark ms-3" href="?page=register">Daftar akun ↗</a><?php endif; ?>
            </div>
        </header>
        <div class="content">
            <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif;
                                                                                if (isset($_SESSION['flash'])): ?><div class="alert alert-success"><?= h($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']);
                                                                                                                                                                                            endif; ?>
            <?php if (in_array($page, ['login', 'register', 'setup'])): if ($page === 'setup' && q("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()): ?><p>Admin sudah dibuat. Silakan masuk.</p><?php else: ?>
                    <div class="panel auth">
                        <div class="eyebrow">SELAMAT DATANG</div>
                        <h1><?= $page === 'login' ? 'Senang bertemu lagi.' : ($page === 'setup' ? 'Buat admin pertama.' : 'Mulai dari sini.') ?></h1>
                        <form method="post"><?= csrf() ?><input type="hidden" name="action" value="<?= h($page) ?>"><?php if ($page !== 'login') field('name', 'Nama lengkap');
                                                                                                                                                                                                        field('email', 'Email', '', 'email');
                                                                                                                                                                                                        field('password', 'Kata sandi', '', 'password', 'minlength="8"'); ?><button class="btn btn-dark w-100 mt-3">Lanjutkan ↗</button></form>
                        <p class="mt-3"><a href="?page=<?= $page === 'login' ? 'register' : 'login' ?>"><?= $page === 'login' ? 'Belum punya akun? Daftar' : 'Sudah punya akun? Masuk' ?></a></p>
                    </div><?php endif; ?>
            <?php elseif ($page === 'home'): ?>
                <section class="hero">
                    <div>
                        <div class="eyebrow">✦ TEACHING FACTORY • SMKN 1 MAROS</div>
                        <h1>Kebutuhan Anda.<br><em>Karya terbaik kami.</em></h1>
                        <p>Dari dokumen yang rapi, acara yang berkesan,<br>hingga perlengkapan kantor. Semua di satu tempat.</p><a class="btn btn-dark" href="#layanan">Temukan layanan &nbsp; ↗</a>
                    </div>
                   <div class="hero-art hero-logos">
    <img src="assets/logo-tambahan.png" alt="Logo SMKN 1 Maros" class="hero-logo">
    <img src="assets/logo-sekolah.png" alt="Logo PPLG SMKN 1 Maros" class="hero-logo">
</div>
                </section>
                <div class="section-heading" id="layanan">
                    <div>
                        <div class="eyebrow">DIBUAT UNTUK KEBUTUHAN ANDA</div>
                        <h2>Jelajahi layanan kami</h2>
                    </div><span>Dokumen, acara, cetak & ATK</span>
                </div>
                <div class="filters"><?php foreach (array_merge(['Semua'], $cats) as $i => $cat): ?><button class="filter <?= $i === 0 ? 'selected' : '' ?>" data-filter="<?= h($cat) ?>"><?= h($cat) ?></button><?php endforeach; ?></div>
                <div class="cards">
                    <?php foreach (q('SELECT * FROM services ORDER BY id') as $s): $ok = $s['active'] && ($s['category'] !== 'ATK' || $s['stock'] > 0); ?><article data-category="<?= h($s['category']) ?>">
                            <div class="card-top"><span class="service-icon"><?= ['Dokumen' => '▤', 'MC & Event' => '♬', 'Cetak & Jilid' => '▧', 'ATK' => '✎'][$s['category']] ?></span><span class="badge-soft <?= $ok ? '' : 'off' ?>"><?= $ok ? 'Tersedia' : 'Tidak tersedia' ?></span></div><small><?= h($s['category']) ?></small>
                            <h3><?= h($s['name']) ?></h3>
                            <p><?= h($s['description']) ?></p>
                            <div class="card-bottom">
                                <div><b><?= rp($s['price']) ?></b><small>/ <?= h($s['unit']) ?><?= $s['category'] === 'ATK' ? ' · Stok ' . $s['stock'] : '' ?></small></div><?php if ($ok): ?><a class="round-link" aria-label="Pesan <?= h($s['name']) ?>" href="?page=order&id=<?= $s['id'] ?>">↗</a><?php endif; ?>
                            </div>
                        </article><?php endforeach; ?></div>
                <section class="banner">
                    <h2>Punya kebutuhan khusus?</h2>
                    <p>Tuliskan detail kebutuhan saat memesan. Tim kami akan mengonfirmasi pesanan dan jadwal Anda.</p><a class="btn btn-light" href="?page=dashboard">Lihat pesanan saya ↗</a>
                </section>
                <?php elseif ($page === 'order'): if (!$u) go('?page=login');
                $s = q('SELECT * FROM services WHERE id=?', [(int)($_GET['id'] ?? 0)])->fetch();
                if (!$s): ?><p>Layanan tidak ditemukan.</p><?php else: ?>
                    <a href="index.php">← Kembali ke katalog</a>
                    <h1 class="judul-tagihan">Kelola katalog</h1>
                    <div class="two-col">
                        <form class="panel" method="post" enctype="multipart/form-data"><?= csrf() ?><input type="hidden" name="action" value="order"><input type="hidden" name="service_id" value="<?= $s['id'] ?>"><?php field('quantity', 'Jumlah (' . $s['unit'] . ')', 1, 'number', 'id="quantity" min="1" max="10000" data-price="' . $s['price'] . '" ' . ($s['category'] === 'MC & Event' ? 'readonly' : ''));
                                                                                                                                                                                                                    field('phone', 'Nomor telepon / WhatsApp', '', 'tel');
                                                                                                                                                                                                                    if ($s['category'] === 'MC & Event') field('event_date', 'Tanggal dan jam acara (WITA)', '', 'datetime-local'); ?><label>Detail kebutuhan / lokasi acara<textarea name="notes" rows="4" required maxlength="5000"></textarea></label><label>Dokumen pendukung (opsional, maks. 10 MB)<input type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png"></label><button class="btn btn-dark mt-3">Kirim pesanan ↗</button></form>
                        <div class="panel">
                            <div class="eyebrow">RINGKASAN PESANAN</div>
                            <h2><?= h($s['name']) ?></h2>
                            <p><?= h($s['description']) ?></p>
                            <hr>
                            <p><?= rp($s['price']) ?> / <?= h($s['unit']) ?></p>
                            <h2 id="estimate"></h2>
                            <p>Pesanan menunggu konfirmasi admin. Pembayaran dan pengambilan dikoordinasikan langsung dengan tim TEFA.</p>
                            <p>Untuk MC, satu pesanan adalah satu acara. Jadwal diperiksa kembali saat konfirmasi.</p>
                        </div>
                    </div><?php endif; ?>
            <?php elseif ($page === 'dashboard'): if (!$u) go('?page=login');
                $adm = $u['role'] === 'admin';
                $orders = q('SELECT o.*,u.name customer FROM orders o JOIN users u ON u.id=o.user_id ' . ($adm ? '' : 'WHERE o.user_id=?') . ' ORDER BY o.id DESC', $adm ? [] : [$u['id']])->fetchAll(); ?>
                <div class="eyebrow"><?= $adm ? 'PUSAT PENGELOLAAN' : 'RUANG PELANGGAN' ?></div>
                <h1><?= $adm ? 'Dashboard admin' : 'Pesanan saya' ?></h1>
                <p>Pantau setiap kebutuhan, dari pemesanan hingga selesai.</p>
                <div class="stats"><?php foreach (['Total pesanan' => count($orders), 'Menunggu' => count(array_filter($orders, fn($x) => $x['status'] === 'Menunggu')), 'Diproses' => count(array_filter($orders, fn($x) => $x['status'] === 'Diproses')), 'Selesai' => count(array_filter($orders, fn($x) => $x['status'] === 'Selesai'))] as $label => $n): ?><div class="panel"><small><?= h($label) ?></small>
                            <h2><?= $n ?></h2>
                        </div><?php endforeach; ?></div>
                <div class="panel table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Pesanan</th>
                                <th><?= $adm ? 'Pelanggan' : 'Tanggal' ?></th>
                                <th>Total</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody><?php foreach ($orders as $o): ?><tr>
                                    <td>#TEFA-<?= $o['id'] ?><br><b><?= h($o['item_name']) ?></b></td>
                                    <td><?= h($adm ? $o['customer'] : $o['created_at']) ?></td>
                                    <td><?= rp($o['total']) ?></td>
                                    <td><span class="badge-soft"><?= h($o['status']) ?></span></td>
                                    <td><a href="?page=detail&id=<?= $o['id'] ?>">Detail ↗</a></td>
                                </tr><?php endforeach;
                                    if (!$orders): ?><tr>
                                    <td colspan="5">Belum ada pesanan. <a href="index.php">Jelajahi layanan.</a></td>
                                </tr><?php endif; ?></tbody>
                    </table>
                </div>
                <?php elseif ($page === 'detail'): if (!$u) go('?page=login');
                $o = q('SELECT o.*,u.name customer,u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?', [(int)($_GET['id'] ?? 0)])->fetch();
                if (!$o || ($u['role'] !== 'admin' && $u['id'] != $o['user_id'])): http_response_code(403); ?><p>Akses ditolak.</p><?php else: ?>
                    <a href="?page=dashboard">← Semua pesanan</a>
                    <h1 class="mt-4">Pesanan #TEFA-<?= $o['id'] ?></h1>
                    <div class="two-col">
                        <div class="panel"><span class="badge-soft"><?= h($o['status']) ?></span>
                            <h2 class="mt-3"><?= h($o['item_name']) ?></h2>
                            <p><?= h($o['quantity'] . ' ' . $o['unit']) ?> · <?= rp($o['total']) ?></p>
                            <hr>
                            <p><b>Pelanggan:</b> <?= h($o['customer']) ?><br><b>Email:</b> <?= h($o['email']) ?><br><b>Telepon:</b> <?= h($o['phone']) ?><br><b>Dibuat:</b> <?= h($o['created_at']) ?> WITA</p><?php if ($o['event_date']): ?><p>Jadwal acara: <?= h($o['event_date']) ?> WITA</p><?php endif; ?><h3>Detail kebutuhan</h3>
                            <p class="preline"><?= h($o['notes']) ?></p><?php if ($o['file_path']): ?><a class="btn btn-outline-dark" href="download.php?id=<?= $o['id'] ?>">Unduh dokumen pelanggan</a><?php endif; ?><h3 class="mt-4">Catatan admin</h3>
                            <p class="preline"><?= h($o['admin_note'] ?: 'Belum ada catatan.') ?></p><?php if ($o['result_path']): ?><a class="btn btn-dark" href="download.php?id=<?= $o['id'] ?>&type=result">Unduh hasil pekerjaan</a><?php endif; ?>
                        </div>
                        <?php if ($u['role'] === 'admin'): ?><form class="panel" method="post" enctype="multipart/form-data"><?= csrf() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $o['id'] ?>">
                                <h2>Kelola pesanan</h2><label>Status<select name="status"><?php foreach (['Menunggu', 'Dikonfirmasi', 'Diproses', 'Selesai', 'Dibatalkan'] as $st): ?><option <?= $o['status'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></label>
                                <p class="muted">Ikuti urutan proses. Pembatalan sebelum selesai mengembalikan stok ATK.</p><label>Catatan admin<textarea name="admin_note" rows="4" maxlength="5000"><?= h($o['admin_note']) ?></textarea></label><label>Hasil pekerjaan (maks. 10 MB)<input type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png"></label><button class="btn btn-dark mt-3">Simpan perubahan</button>
                            </form><?php endif; ?>
                    </div><?php endif; ?>
            <?php elseif ($page === 'catalog'): admin();
                $edit = q('SELECT * FROM services WHERE id=?', [(int)($_GET['edit'] ?? 0)])->fetch() ?: ['id' => 0, 'name' => '', 'category' => 'Dokumen', 'description' => '', 'price' => 0, 'unit' => 'halaman', 'stock' => 0, 'active' => 1]; ?>
                <h1>Kelola katalog</h1>
                <p>Atur harga, ketersediaan layanan, dan stok ATK.</p>
                <div class="two-col">
                    <div class="panel table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Layanan</th>
                                    <th>Harga</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody><?php foreach (q('SELECT * FROM services ORDER BY id') as $s): ?><tr>
                                        <td><b><?= h($s['name']) ?></b><br><small><?= $s['active'] ? 'Aktif' : 'Nonaktif' ?><?= $s['category'] === 'ATK' ? ' · Stok ' . $s['stock'] : '' ?></small></td>
                                        <td><?= rp($s['price']) ?></td>
                                        <td><a href="?page=catalog&edit=<?= $s['id'] ?>">Edit</a></td>
                                    </tr><?php endforeach; ?></tbody>
                        </table>
                    </div>
                    <form class="panel" method="post"><?= csrf() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $edit['id'] ?>">
                        <h2><?= $edit['id'] ? 'Edit layanan' : 'Tambah layanan' ?></h2><?php field('name', 'Nama layanan', $edit['name']); ?><label>Kategori<select name="category"><?php foreach ($cats as $cat): ?><option <?= $edit['category'] === $cat ? 'selected' : '' ?>><?= h($cat) ?></option><?php endforeach; ?></select></label><label>Deskripsi<textarea name="description" required><?= h($edit['description']) ?></textarea></label><?php field('price', 'Harga per satuan (Rp)', $edit['price'], 'number', 'min="0"');
                                                                                                                                                                                                                                                                                                                                                                                                                            field('unit', 'Satuan', $edit['unit']);
                                                                                                                                                                                                                                                                                                                                                                                                                            field('stock', 'Stok (khusus ATK)', $edit['stock'], 'number', 'min="0"'); ?><label class="check"><input type="checkbox" name="active" <?= $edit['active'] ? 'checked' : '' ?>> Layanan tersedia / aktif</label><button class="btn btn-dark mt-3">Simpan katalog</button> <a href="?page=catalog">Tambah baru</a>
                    </form>
                </div>
            <?php else: http_response_code(404); ?><h1>Halaman tidak ditemukan</h1><?php endif; ?>
            <footer>© <?= date('Y') ?> WORK JOB STATION · SMKN 1 Maros <span>Belajar melalui karya nyata.</span></footer>
        </div>
    </main>
    <script src="assets/app.js"></script>
</body>

</html>