# Panduan Setup Website untuk Cabang Baru — KLA Computer

Folder `cabang-baru/` berisi **seluruh file khusus yang dibutuhkan untuk menduplikasi dan mengaktifkan website ini pada cabang lain** tanpa perlu mengedit kode PHP/JavaScript satu per satu.

---

## Isi Folder `cabang-baru/`
| File | Fungsi |
|---|---|
| `config.local.example.php` | Template konfigurasi cabang (salin ke `config/config.local.php`) |
| `.cpanel.example.yml` | Template auto-deploy cPanel (salin ke `.cpanel.yml` pada repo cabang baru) |
| `database_kosong.sql` | Skema tabel MySQL kosong tanpa data Kediri (opsional — tabel juga dibuat otomatis) |
| `CHECKLIST_SERAH_TERIMA.md` | Checklist apa yang dibagikan dan apa yang **jangan** dibagikan |
| `PANDUAN_SETUP_CABANG_BARU.pdf` | Dokumen PDF panduan setup awal siap cetak / kirim ke cabang lain |
| `PANDUAN_SETUP.md` | Panduan ini (versi Markdown) |

---

## Langkah Cepat Setup (5 Menit)

### 1. Siapkan Source Code
Clone repository ini ke repo/hosting cabang baru. Pastikan file rahasia cabang Kediri (`config/config.local.php`, `config/.auth_secret.key`, `config/.sessions/`) tidak ikut tersalin.

### 2. Buat `config/config.local.php`
Salin `cabang-baru/config.local.example.php` → `config/config.local.php`, lalu isi:
- **Identitas & Target Toko:** `BRANCH_NAME`, `BRANCH_SHORT_LABEL`, `APP_FULL_NAME`, `APP_SYSTEM_TITLE`, `STORE_MONTHLY_TARGET`, `AUTO_SEED_DEMO_CSV = false`.
- **Database MySQL/MariaDB:** `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
- **Integrasi ERP KLA (`https://erp.kla.co.id/`):** `ERP_USERNAME`, `ERP_PASSWORD`, `ERP_KODE_CABANG`:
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
  | `C24` | Jember | `C15` | Ngaliyan |
- **Akun Super Admin Awal & Secret Sesi:** `DEFAULT_ADMIN_USERNAME`, `DEFAULT_ADMIN_PASSWORD`, `DEFAULT_ADMIN_NAME`, dan `AUTH_SECRET` (string acak unik minimal 32 karakter).

> **Catatan Hosting Cloud (Render / Railway / VPS):** Semua konstanta di atas juga bisa diisi melalui **Environment Variables** dengan nama yang sama.

### 3. Sesuaikan Deploy cPanel (Jika Menggunakan cPanel Git)
Salin `cabang-baru/.cpanel.example.yml` → `.cpanel.yml` dan ubah `DEPLOYPATH` menjadi `/home/USER_CPANEL_CABANG/public_html/`.

### 4. Siapkan Database
Buat 1 database MySQL kosong sesuai `DB_NAME`. Anda bisa langsung membuka website (tabel & akun Super Admin awal dibuat otomatis oleh `config/database.php`), atau impor `cabang-baru/database_kosong.sql` di phpMyAdmin terlebih dahulu.

### 5. Inisialisasi Data Cabang Baru
1. Buka `login.php` dan masuk menggunakan akun Super Admin awal yang Anda isi di `config/config.local.php`.
2. Klik **Sync ERP Sekarang** untuk menarik data penjualan Offline cabang baru.
3. Buka menu **Price List** untuk menarik Export Price List cabang baru dari ERP.
4. Buka menu **Isi Target Sales** untuk mengatur target bulanan masing-masing sales.
5. Buka menu **Kelola User Sales** untuk membuat akun login sales cabang baru, dan upload Excel **List Laptop Aging** jika ada.
6. *(Opsional)* Tambahkan Cron Job ke `cron/sync_erp.php` untuk auto-sync berkala.
