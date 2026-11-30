CREATE DATABASE IF NOT EXISTS tefa_maros CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tefa_maros;
CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password VARCHAR(255) NOT NULL,role ENUM('user','admin') NOT NULL DEFAULT 'user',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE services (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150) NOT NULL,category ENUM('Dokumen','MC & Event','Cetak & Jilid','ATK') NOT NULL,description TEXT NOT NULL,price DECIMAL(12,0) NOT NULL,unit VARCHAR(40) NOT NULL,stock INT NOT NULL DEFAULT 0,active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB;
CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,service_id INT NOT NULL,item_name VARCHAR(150) NOT NULL,unit VARCHAR(40) NOT NULL,quantity INT NOT NULL,total DECIMAL(14,0) NOT NULL,event_date DATETIME NULL,phone VARCHAR(30) NOT NULL,notes TEXT NOT NULL,file_path VARCHAR(100) NULL,result_path VARCHAR(100) NULL,status ENUM('Menunggu','Dikonfirmasi','Diproses','Selesai','Dibatalkan') NOT NULL DEFAULT 'Menunggu',admin_note TEXT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(user_id) REFERENCES users(id),FOREIGN KEY(service_id) REFERENCES services(id)) ENGINE=InnoDB;
INSERT INTO services(name,category,description,price,unit,stock) VALUES
('Pengetikan dokumen','Dokumen','Pengetikan rapi dari catatan atau berkas Anda.',5000,'halaman',0),
('Pembuatan makalah','Dokumen','Pendampingan penyusunan, format, dan penyuntingan makalah. Pelanggan bertanggung jawab atas isi dan sumber.',15000,'halaman',0),
('Pembuatan laporan','Dokumen','Penyusunan laporan kegiatan atau usaha dari data pelanggan.',12000,'halaman',0),
('Penulisan artikel','Dokumen','Artikel informatif berdasarkan brief dan sumber yang disepakati.',50000,'artikel',0),
('Pembuatan surat','Dokumen','Surat resmi, undangan, dan korespondensi organisasi.',10000,'surat',0),
('MC Seminar','MC & Event','Pembawa acara seminar dengan susunan acara terencana.',350000,'acara',0),
('MC Pelatihan','MC & Event','Pemandu kegiatan pelatihan dan workshop.',300000,'acara',0),
('MC Perayaan / Acara Lain','MC & Event','Pembawa acara perayaan, gathering, dan kegiatan lainnya.',400000,'acara',0),
('Cetak file hitam putih','Cetak & Jilid','Cetak dokumen A4 hitam putih. Jumlah diisi total halaman yang dicetak.',500,'halaman',0),
('Cetak file berwarna','Cetak & Jilid','Cetak dokumen A4 berwarna.',2000,'halaman',0),
('Penjilidan dokumen','Cetak & Jilid','Jilid lakban dengan sampul mika.',10000,'buku',0),
('Pulpen gel hitam','ATK','Pulpen gel hitam untuk kebutuhan harian.',5000,'buah',50),
('Buku tulis','ATK','Buku tulis 38 lembar.',6000,'buah',40),
('Kertas A4 80 gsm','ATK','Kertas A4 satu rim 500 lembar.',60000,'rim',20),
('Map dokumen','ATK','Map penyimpanan dokumen.',3000,'buah',60);
