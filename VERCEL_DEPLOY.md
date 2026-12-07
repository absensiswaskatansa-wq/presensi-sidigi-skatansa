# Panduan Deploy Publik ke Vercel (Gratis + PHP 8 + Supabase / Cloud MySQL)

Aplikasi ini sudah dikonfigurasi agar berjalan di **Vercel Serverless** menggunakan runtime **`vercel-php@0.7.4`** (1 Serverless Function front-controller `api/index.php`), lengkap dengan **Session Database (`php_sessions`)**, **Penyimpanan Media Database (`media_assets`)**, dan dukungan **dua jenis database**:
- **Supabase (PostgreSQL)** menggunakan skema `database_supabase.sql`
- **TiDB Cloud / MySQL / XAMPP** menggunakan skema `database.sql`

---

## Opsi A: Menggunakan Supabase (PostgreSQL) — Langkah Lengkap

### 1. Buat Project di Supabase
1. Buka **https://supabase.com**, login, lalu klik **New Project**.
2. Isi **Name** (misal `presensi-digital-sekolah`), masukkan **Database Password** (catat password ini!), pilih **Region** `Southeast Asia (Singapore)`, lalu klik **Create new project**.

### 2. Impor Tabel & Data Awal (`database_supabase.sql`)
1. Di dashboard Supabase, buka menu **SQL Editor** di sidebar kiri → klik **New query**.
2. Buka file **`database_supabase.sql`** di proyek ini, salin seluruh isinya (`Ctrl + A` lalu `Ctrl + C`), tempel ke SQL Editor Supabase.
3. Klik tombol **`Run`** (kanan bawah). Pastikan muncul pesan **`Success. No rows returned`**, lalu cek menu **Table Editor** untuk memastikan ke-12 tabel (`pengaturan`, `users`, `guru`, `kelas`, `siswa`, `presensi`, `izin_online`, `whatsapp_queue`, `ekantin_transaksi`, `qr_tokens`, `php_sessions`, `media_assets`) sudah terbentuk.

### 3. Ambil Detail Koneksi Session Pooler (PENTING untuk Vercel!)
> **Penting:** Koneksi *Direct* Supabase (`db.xxxx.supabase.co`) memakai IPv6, sedangkan Vercel memakai jaringan IPv4. Jadi wajib pakai **Session Pooler** dari menu **Connect**.
1. Di bagian atas dashboard Supabase, klik tombol **`Connect`**.
2. Pada tab **Connection String** → bagian **Method**, pilih **`Session pooler`** (bukan *Direct connection*).
3. Catat detailnya (atau langsung salin URI-nya):
   - `DB_DRIVER` = `pgsql`
   - `DB_HOST` = host pooler (contoh: `aws-0-ap-southeast-1.pooler.supabase.com`)
   - `DB_PORT` = `5432`
   - `DB_NAME` = `postgres`
   - `DB_USER` = username pooler (format: `postgres.<project-ref>`)
   - `DB_PASS` = password database Supabase Anda
   - `DB_SSL` = `1`
   - `USE_DB_SESSIONS` = `1`
   - `USE_DB_MEDIA` = `1`
   *(Alternatif lebih ringkas: cukup isi `DATABASE_URL` dengan Connection String Session Pooler + `USE_DB_SESSIONS=1` dan `USE_DB_MEDIA=1`.)*

---

## Opsi B: Menggunakan TiDB Cloud (MySQL)

1. Buat cluster gratis di **https://tidbcloud.com/** dan pilih region **Singapore**.
2. Buka **SQL Editor**:
   - Pastikan dropdown schema di kanan atas memilih `test` dulu, lalu jalankan `CREATE DATABASE IF NOT EXISTS presensi_digital_sekolah ...;`.
   - Refresh daftar *Schemas* di kiri, pilih **`presensi_digital_sekolah`** pada dropdown schema kanan atas.
   - Tempel isi **`database.sql`**, tekan **`Ctrl + A`**, lalu klik **`Run`**.
3. Isi Environment Variables di Vercel: `DB_DRIVER=mysql`, `DB_HOST`, `DB_PORT=4000`, `DB_NAME=presensi_digital_sekolah`, `DB_USER`, `DB_PASS`, `DB_SSL=1`, `USE_DB_SESSIONS=1`, `USE_DB_MEDIA=1`.

---

## Langkah Deploy di Vercel
1. Upload seluruh isi folder `presensi-digital-sekolah` (termasuk folder `api`, `config`, `endpoints`, `includes` serta file `database_supabase.sql`, `vercel.json`, dll.) ke repository GitHub.
2. Di Vercel, buka **Project → Settings → Environment Variables**, masukkan variabel database di atas (**di level Project**, centang *Production* & *Preview*).
3. Buka tab **Deployments** → **`...`** → **Redeploy**.
4. Akses domain `https://<nama-proyek>.vercel.app` dan login dengan akun demo (`admin` / `admin123`).

---

## Catatan Penting
* **Localhost (XAMPP)** tetap berfungsi normal memakai MySQL/MariaDB tanpa mengubah konfigurasi.
* **Keamanan Akun Demo:** Segera ubah password default akun `admin`, `operator`, `kantin`, dan `bendahara` setelah aplikasi online publik.
