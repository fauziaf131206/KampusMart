# KampusMart (versi revisi hasil audit) - Panduan Menjalankan

## A. Cara paling gampang: Laragon (Windows)

1. Install **Laragon Full** (https://laragon.org). Sudah termasuk Apache, MySQL, PHP 8.
2. Ekstrak zip ini. Pindahkan folder `kampusmart` ke `C:\laragon\www\` sehingga hasilnya `C:\laragon\www\kampusmart\index.html`.
3. Buka Laragon, klik **Start All** (Apache dan MySQL harus hijau).
4. Import database:
   - Klik kanan Laragon > **MySQL > phpMyAdmin** (atau pakai HeidiSQL).
   - Menu **Import**, pilih file `database.sql` dari folder ini, klik **Go/Kirim**.
   - Skrip otomatis membuat database `db_kampusmart` berikut isinya.
5. Buka browser:
   - `http://localhost/kampusmart/`  (atau `http://kampusmart.test` setelah Laragon di-reload)
6. Konfigurasi DB ada di `api/config/db.php`. Default Laragon (host 127.0.0.1, user `root`, sandi kosong) sudah cocok, tidak perlu diubah.

> JANGAN buka `index.html` dengan klik dua kali (file://). Harus lewat `http://` karena frontend memanggil folder `api/` (PHP).

## B. Tanpa Laragon (XAMPP atau PHP CLI)

- **XAMPP:** taruh folder di `C:\xampp\htdocs\kampusmart`, start Apache dan MySQL, import `database.sql` di phpMyAdmin, buka `http://localhost/kampusmart/`.
- **PHP CLI:** pastikan MySQL jalan dan `database.sql` sudah diimport. Lalu di folder proyek ini: `php -S localhost:8000`, buka `http://localhost:8000/`.
- Ekstensi PHP yang dipakai: `pdo_mysql`, `mbstring`, `fileinfo` (aktif default di Laragon/XAMPP).

## C. Akun demo (sandi semua: `mahasiswa123`)

| Peran | Cara masuk |
|---|---|
| Pembeli | tab Pembeli, NIM `21120122130001` (atau daftar akun baru) |
| Admin | halaman `admin-login.html`, akun `u-admin` |
| Penjual | tab Penjual, tipe `BEM`, nama `BEM Fakultas Teknik` (juga `HIMA Multimedia`, `UKM Futsal`, `UKM Musik`, `Dapur Rara` dengan tipenya masing-masing) |

**Ganti sandi akun seed sebelum dipublikasikan ke server sungguhan.** Cara membuat hash: `php -r "echo password_hash('SandiBaru', PASSWORD_BCRYPT);"` lalu `UPDATE users SET sandi='<hash>' WHERE user_uid='u-admin';`

## D. Skenario uji supaya semua fitur kelihatan (pakai 2-3 jendela browser/incognito)

1. **Verifikasi toko:** daftar penjual baru (tab Penjual > Daftar). Toko berstatus "Menunggu Verifikasi Admin", tidak bisa tambah produk. Masuk sebagai admin > tab *Verifikasi Toko* > klik Verifikasi. Sekarang penjual bisa menambah produk.
2. **Checkout COD:** sebagai pembeli, beli produk > pilih titik & jadwal COD > Pesan. Stok berkurang.
3. **Pembatalan:** di *Pesanan Saya* klik **Batalkan Pesanan** (selama belum diproses). Stok kembali. Pesanan yang tidak dikonfirmasi penjual > 24 jam dibatalkan otomatis.
4. **Alur penjual:** workspace toko > Konfirmasi & Proses > Barang Siap Diambil > (bertemu pembeli) > **Selesaikan Pesanan**. Pemasukan otomatis masuk tab Catatan Keuangan. (Sesuai Sequence Diagram, hanya penjual yang menandai selesai.)
5. **Transfer/QRIS:** bukti bayar wajib diunggah (JPG/PNG/WEBP/PDF, maks 5 MB).
6. **Ulasan:** setelah pesanan *Selesai*, pembeli pemilik pesanan bisa memberi ulasan. Admin bisa menyembunyikan di tab *Moderasi Ulasan* (rating produk dihitung ulang).
7. **Chat Pembeli - Admin (fitur baru):** pembeli klik ikon 💬 di header > kirim pesan. Admin buka tab *Chat Pembeli*, pilih percakapan, balas. Pesan baru muncul otomatis (polling 4 detik) dan ada badge belum dibaca.
8. **Catat keuangan manual (fitur baru):** workspace penjual > Catatan Keuangan > form *Catat Keuangan Manual* (pengeluaran/pemasukan di luar pesanan).

## E. Kalau sudah punya database lama

Jangan import `database.sql` (itu menghapus data). Backup dulu, lalu jalankan `migration_audit.sql` di phpMyAdmin, baru timpa file proyek.

## F. Masalah umum

| Gejala | Solusi |
|---|---|
| "Koneksi database gagal" | MySQL belum jalan, atau nama/sandi DB di `api/config/db.php` beda |
| Halaman kosong / tidak ada data produk | belum import `database.sql`, atau dibuka lewat file:// |
| Login muncul "Terlalu banyak percobaan gagal" | tunggu 15 menit, atau jalankan `DELETE FROM login_attempts;` |
| Upload bukti bayar gagal | ukuran > 5 MB atau format bukan JPG/PNG/WEBP/PDF |
| Muncul error 500 di Apache | cek log Laragon (Menu > Apache > error.log) |
