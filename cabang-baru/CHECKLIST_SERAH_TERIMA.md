# Checklist Serah Terima Website ke Cabang Lain

Gunakan checklist ini setiap kali Anda membagikan website ini ke cabang KLA Computer lainnya agar data dan keamanan Cabang Kediri tetap terjaga.

## 1. File yang Diberikan
- [x] Source code dari repository GitHub (tanpa file lokal rahasia).
- [x] Folder `cabang-baru/` berisi:
  - `config.local.example.php`
  - `.cpanel.example.yml`
  - `database_kosong.sql`
  - `PANDUAN_SETUP_CABANG_BARU.pdf`
  - `PANDUAN_SETUP.md`

## 2. File yang **JANGAN** Pernah Diberikan
- [ ] `config/config.local.php` milik Kediri (berisi password DB & password ERP Kediri).
- [ ] `config/.auth_secret.key` (kunci tanda tangan sesi Kediri).
- [ ] `config/.sessions/` & `config/.schema_*.ok` & `config/.erp_*_cookie_*.tmp`.
- [ ] File backup database lokal (`*.sql` dump Kediri, `*.zip`).

## 3. Verifikasi Sebelum Cabang Baru Go-Live
- [ ] `config/config.local.php` sudah dibuat dengan `AUTO_SEED_DEMO_CSV = false`.
- [ ] `ERP_KODE_CABANG`, `ERP_USERNAME`, dan `ERP_PASSWORD` sudah menggunakan akun ERP cabang baru.
- [ ] `STORE_MONTHLY_TARGET` sudah sesuai target omzet bulanan cabang baru.
- [ ] `AUTH_SECRET` sudah diganti dengan string acak unik baru (minimal 32 karakter).
- [ ] `.cpanel.yml` sudah diarahkan ke `public_html` hosting cabang baru.
- [ ] Test login Super Admin, **Sync ERP Sekarang**, **Price List**, **Isi Target Sales**, dan login 1 akun Sales.
