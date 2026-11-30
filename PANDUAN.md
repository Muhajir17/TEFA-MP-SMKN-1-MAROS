# TEFA Studio — SMKN 1 Maros
Aplikasi PHP native + JavaScript + Bootstrap 5.3.3, database MySQL/MariaDB.
Semua aset CSS dan JS tersedia lokal; tidak perlu internet untuk tampilan.

## Instalasi di Windows / XAMPP
1. Pasang XAMPP dengan PHP 8.1 atau lebih baru dan aktifkan Apache serta MySQL.
2. Ekstrak ZIP. Salin folder tefa-maros ke C:\xampp\htdocs\tefa-maros.
   Pastikan index.php berada langsung di folder tersebut.
3. Buka http://localhost/phpmyadmin dan pilih tab Import.
4. Pilih tefa-maros/database.sql lalu klik Go/Kirim. File SQL membuat database tefa_maros beserta tabel dan katalog awal. Import hanya sekali pada database baru.
5. Periksa config.php. Bawaan: host 127.0.0.1, database tefa_maros, username root, password kosong.
   Sesuaikan bila MySQL Anda memakai sandi atau host lain.
6. Buka http://localhost/tefa-maros/?page=setup untuk membuat admin pertama.
   Buat akun ini sebelum memberikan akses ke orang lain. Setup otomatis terkunci setelah admin ada.
7. Buka http://localhost/tefa-maros/ untuk menggunakan website.

Tidak ada akun/sandi bawaan. Admin dibuat sendiri. Pelanggan memakai menu Daftar akun.
Jangan membuka index.php dengan klik ganda; jalankan melalui localhost.

## Alur pelanggan
- Daftar dan masuk.
- Pilih kategori: Dokumen, MC & Event, Cetak & Jilid, atau ATK.
- Pilih layanan, masukkan jumlah, telepon, dan detail kebutuhan.
- MC memerlukan tanggal/jam acara dalam WITA dan selalu satu acara per pesanan.
- Tambahkan file pendukung bila diperlukan, lalu kirim pesanan.
- Buka Pesanan saya → Detail untuk melihat status, catatan admin, dan hasil pekerjaan.
- Satu pesanan memuat satu layanan/produk. Buat pesanan lain untuk layanan tambahan.

## Alur admin
- Dashboard menampilkan seluruh pesanan dan ringkasan status.
- Kelola katalog: tambah/edit layanan, harga per satuan, deskripsi, stok ATK, dan sakelar ketersediaan.
- Nonaktifkan layanan untuk menghentikan pemesanan; data pesanan lama tetap tersimpan.
- Detail pesanan: lihat dokumen pelanggan, koordinasikan kebutuhan, ubah status, tulis catatan, unggah hasil.
- Urutan status: Menunggu → Dikonfirmasi → Diproses → Selesai.
- Pesanan sebelum selesai dapat Dibatalkan. Status selesai/batal bersifat final.
- Stok ATK dicadangkan saat pesanan masuk. Pembatalan mengembalikannya satu kali.
- Perubahan harga/nama katalog tidak mengubah total/nama pesanan lama.
- Jadwal MC: satu layanan MC hanya bisa dikonfirmasi untuk satu acara per tanggal.
  Pesanan menunggu dapat berada pada tanggal sama; hanya satu yang dapat dikonfirmasi.
  Berbagai jenis MC dianggap sumber daya berbeda. Bila seluruh jenis dilayani orang yang sama,
  admin perlu mengoordinasikan ketersediaan antarjenis secara manual.
- Untuk menutup layanan sementara, nonaktifkan dari katalog.

## Katalog awal
Pengetikan, makalah, laporan, artikel, surat, MC seminar, MC pelatihan,
MC perayaan/acara lain, cetak hitam putih, cetak warna, penjilidan, serta contoh ATK.
Harga dan stok adalah data contoh, bukan harga resmi sekolah. Ubah sebelum digunakan.
Jasa makalah dimaksudkan untuk pendampingan/penyuntingan dari bahan pelanggan.

## Pembayaran dan penyerahan
Belum ada payment gateway atau pembayaran otomatis. Harga dihitung sesuai satuan katalog.
Admin dan pelanggan mengoordinasikan pembayaran, jadwal pengerjaan, dan pengambilan
melalui nomor telepon yang dicantumkan. Tidak ada pengiriman WhatsApp otomatis.
Untuk cetak, jumlah berarti total halaman yang dicetak. Spesifikasi khusus ditulis di catatan.

## File dan konfigurasi
- config.php: koneksi database.
- database.sql: skema dan data awal.
- index.php: halaman dan aksi aplikasi.
- app.php: koneksi, sesi, keamanan formulir, unggahan.
- download.php: unduhan berizin untuk admin dan pemilik pesanan.
- assets/: Bootstrap lokal, CSS khusus, JavaScript.
- storage/: file pelanggan dan hasil pekerjaan; akses langsung ditolak oleh .htaccess.

Jenis file: PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, TXT, JPG/JPEG, PNG. Batas aplikasi 10 MB.
Untuk file hingga 10 MB, ubah php.ini melalui XAMPP:
upload_max_filesize = 10M
post_max_size = 12M
Restart Apache setelah perubahan. Jika batas PHP lebih kecil, gunakan file lebih kecil.
Pastikan Apache dapat menulis ke folder storage. Gunakan Apache XAMPP agar aturan
.htaccess aktif; jangan melayani storage sebagai direktori statis publik.

## Pemecahan masalah
- Database belum terhubung: pastikan MySQL berjalan, database telah diimport, dan config.php benar.
- Apache tidak berjalan: periksa konflik port 80/443 di XAMPP.
- Port Apache 8080: gunakan http://localhost:8080/tefa-maros/.
- Upload gagal: periksa batas php.ini, ukuran file, dan izin storage.
- Email sudah dipakai: gunakan email lain atau masuk dengan akun sebelumnya.

## Pemeriksaan sebelum penggunaan sekolah
1. Daftarkan pelanggan uji dan buat pesanan dokumen dengan file.
2. Masuk sebagai admin, konfirmasi, proses, unggah hasil, lalu selesaikan pesanan.
3. Masuk sebagai pelanggan dan unduh hasil.
4. Pesan ATK dan pastikan stok berkurang; batalkan sebagai admin lalu pastikan stok kembali.
5. Konfirmasi MC dan coba pesanan lain pada tanggal sama.
6. Nonaktifkan layanan dan pastikan tidak dapat dipesan.

Kode telah diperiksa dengan parser PHP dan pemeriksaan JavaScript.
Pengujian langsung PHP/MySQL dan tampilan browser belum dilakukan di lingkungan pembuatan.
Jalankan langkah uji di atas setelah instalasi XAMPP.

Sebelum hosting publik, gunakan HTTPS, akun database khusus, backup database dan storage,
serta tambahkan pembatasan percobaan login dan pemindaian unggahan sesuai kebijakan sekolah.
