# Panduan Setup Website untuk Cabang Lain — KLA Computer

Website ini sudah mendukung **konfigurasi terpusat 1 file** sehingga untuk menyiapkan cabang baru Anda **tidak perlu mengedit kode PHP/JS satu per satu**.

---

## Langkah Cepat Setup Cabang Baru (5 Menit)

### 1. Ambil Source Code
Clone repository atau unduh source code terbaru (**jangan** ikut sertakan `config/config.local.php`, `config/.auth_secret.key`, `config/.sessions/`, maupun file `.sql`/`.zip` milik cabang sebelumnya).

### 2. Buat File `config/config.local.php`
Salin file template:
```text
config/config.local.example.php  -->  config/config.local.php
```
Lalu sesuaikan 4 bagian berikut di dalam `config/config.local.php`:
1. **Identitas Cabang & Target Toko**:
   - `BRANCH_NAME` (contoh: `'Solo'`, `'MERR Surabaya'`, `'Yogyakarta'`, `'Jember'`)
   - `BRANCH_SHORT_LABEL` (contoh: `'Cabang Solo'`)
   - `APP_FULL_NAME` (contoh: `'KLA Computer Solo'`)
   - `APP_SYSTEM_TITLE` (contoh: `'Sistem Informasi Store KLA Computer Solo'`)
   - `STORE_MONTHLY_TARGET` (contoh: `1500000000` untuk Rp 1.500.000.000)
   - `AUTO_SEED_DEMO_CSV` biarkan `false` agar database mulai bersih tanpa data cabang lain.
   - *(Opsional)* `BRANCH_LOGO_PATH` jika cabang memiliki file logo sendiri di `assets/img/`.
2. **Database MySQL / MariaDB**:
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
   - Cukup buat 1 database kosong; seluruh tabel (`penjualan`, `target_sales`, `users`, `laptop_aging`, `penjualan_lsi`, `price_list`, dll.) akan dibuat **otomatis** saat website dibuka pertama kali.
3. **Kredensial & Kode Cabang ERP (`https://erp.kla.co.id/`)**:
   - `ERP_USERNAME`, `ERP_PASSWORD`
   - `ERP_KODE_CABANG` sesuai daftar kode cabang ERP:
     | Kode | Cabang | Kode | Cabang |
     |---|---|---|---|
     | `C2` | Semarang | `C16` | Sukoharjo |
     | `C5` | Yogyakarta | `C17` | MERR Surabaya |
     | `C8` | Slawi | `C18` | Mojokerto |
     | `C9` | Tegal | `C19` | Babatan Surabaya |
     | `C11` | Head Office | `C20` | Purwokerto |
     | `C12` | Pekalongan | `C21` | Solo |
     | `C13` | Cirebon | `C22` | Tasikmalaya |
     | `C14` | Kediri | `C23` | Bandung |
     | `C15` | Ngaliyan | `C24` | Jember |
4. **Akun Super Admin Awal & Keamanan Sesi**:
   - `DEFAULT_ADMIN_USERNAME`, `DEFAULT_ADMIN_PASSWORD`, `DEFAULT_ADMIN_NAME`
   - `AUTH_SECRET` (wajib diisi string acak unik minimal 32 karakter per cabang).

> **Catatan Cloud Hosting (Render / Railway / VPS):** Semua konstanta di atas juga dapat diset langsung melalui **Environment Variables** dengan nama yang sama tanpa perlu membuat `config/config.local.php`.

### 3. Login Pertama & Inisialisasi Data Cabang
1. Buka `login.php` dan masuk menggunakan akun `DEFAULT_ADMIN_USERNAME` / `DEFAULT_ADMIN_PASSWORD`.
2. Klik **Sync ERP Sekarang** untuk menarik data transaksi Offline cabang baru dari ERP.
3. Buka menu **Price List** (otomatis menarik Export Price List cabang baru, atau klik **Sync Price List ERP**).
4. Buka menu **Isi Target Sales** untuk mengisi target per sales (per bulan & tahun).
5. Buka menu **Kelola User Sales** untuk membuat akun login masing-masing sales, dan upload Excel **List Laptop Aging** jika ada.
6. *(Opsional)* Pasang Cron Job ke `cron/sync_erp.php` untuk sinkronisasi penjualan ERP otomatis secara berkala.
