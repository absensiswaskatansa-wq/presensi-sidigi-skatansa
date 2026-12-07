# Sistem Presensi Digital Sekolah (RFID, QR Code, Face Recognition) + WhatsApp Gateway & E-Kantin

Aplikasi web Full Stack berbasis **Native PHP 8+**, **MySQL**, **Tailwind CSS CDN**, dan **Vanilla JavaScript** untuk manajemen presensi digital siswa & guru secara real-time.

## Fitur Utama
1. **Autentikasi Multi-Role (`index.php`):**
   - **Admin / Operator:** Login dengan `Username` & `Password`.
   - **Guru:** Login dengan `NIP` & `Password`.
   - **Siswa / Orang Tua:** Login dengan `NISN` & `Password`.
   - Keamanan `password_hash()` / `password_verify()` & proteksi `$_SESSION` per peran.
2. **Dashboard Admin (`dashboard_admin.php`):**
   - Statistik real-time (Total Siswa, Hadir, Telat, Belum Absen, Persentase).
   - 14 Menu Navigasi Cepat + Panel **Belum Absen** ber-pagination AJAX.
   - Monitor **Aktivitas WhatsApp** real-time (polling otomatis tiap 3 detik via `api/wa_status.php`).
3. **Manajemen Data Siswa (`siswa.php`) & Guru (`guru.php`):**
   - CRUD lengkap, registrasi UID RFID, nomor WA orang tua/guru, kuota siswa (`29/32`), Import CSV masal, Export CSV/Excel, Cetak Kartu ID + QR Code, Top-Up & mutasi E-Kantin.
4. **Laporan Presensi (`laporan.php`) & Rekap (`rekap.php`):**
   - Filter Tipe (Siswa/Guru), Mode (`HARIAN`, `BULANAN`, `RENTANG TANGGAL`), Pencarian, Kelas, dan Export Excel (`.xls`).
5. **Terminal Scan (`scan_rfid.php`, `scan_qr.php`, `scan_wajah.php`):**
   - **USB RFID Reader** dengan mode *auto-focus* + simulasi tap.
   - **QR Code Scanner** kamera webcam (`html5-qrcode`) + token dinamis (`token.php`).
   - **Face Recognition** pendaftaran & verifikasi biometrik wajah webcam.
   - Otomatis mendeteksi **Presensi Masuk** (Hadir/Telat) dan **Presensi Pulang** serta mengirim notifikasi ke **WhatsApp Gateway** (Fonnte / Wablas / Custom cURL).
6. **E-Kantin Cashless (`ekantin.php`):**
   - POS Kasir Kantin via Tap Kartu RFID/NISN, Top-Up saldo, dan notifikasi WA saldo ke orang tua.

## Cara Instalasi
1. Salin folder `presensi-digital-sekolah` ke `htdocs/` (XAMPP) atau `www/` (Laragon).
2. Buat database MySQL dan impor file `database.sql` (melalui phpMyAdmin atau MySQL CLI).
3. Sesuaikan kredensial database pada `config/database.php` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
4. Pastikan ekstensi PHP `pdo_mysql` dan `curl` aktif di `php.ini`.
5. Buka `http://localhost/presensi-digital-sekolah/` di browser.

## Akun Demo Siap Uji
- **Admin:** Username `admin` / Password `admin123`
- **Operator:** Username `operator` / Password `operator123`
- **Guru:** NIP `TB-2026-0001` / Password `guru123`
- **Siswa / Orang Tua:** NISN `0081234501` / Password `siswa123`

