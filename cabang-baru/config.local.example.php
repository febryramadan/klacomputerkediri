<?php
/**
 * TEMPLATE KONFIGURASI CABANG BARU — KLA Computer
 *
 * Cara pakai untuk cabang baru:
 *   1. Salin file ini ke folder `config/` dan ubah namanya menjadi:
 *        config/config.local.php
 *      (File `config/config.local.php` diabaikan .gitignore agar password tidak ikut ter-upload ke Git)
 *   2. Isi pengaturan Identitas Cabang, Target Toko, Database, ERP, dan Admin Awal di bawah.
 *
 * Daftar Kode Cabang ERP KLA (https://erp.kla.co.id/):
 *   C2  = Semarang          | C15 = Ngaliyan
 *   C5  = Yogyakarta        | C16 = Sukoharjo
 *   C8  = Slawi             | C17 = MERR Surabaya
 *   C9  = Tegal             | C18 = Mojokerto
 *   C11 = Head Office       | C19 = Babatan Surabaya
 *   C12 = Pekalongan        | C20 = Purwokerto
 *   C13 = Cirebon           | C21 = Solo
 *   C14 = Kediri            | C22 = Tasikmalaya
 *   C23 = Bandung           | C24 = Jember
 */

// =========================================================================
// 1. IDENTITAS CABANG & TARGET TOKO
// =========================================================================
define('BRANCH_NAME', 'Solo');                          // Nama kota/cabang (contoh: Solo, MERR Surabaya, Yogyakarta, Jember)
define('BRANCH_SHORT_LABEL', 'Cabang Solo');            // Label singkat di sidebar & header
define('APP_BRAND_NAME', 'KLA Computer');               // Nama brand utama
define('APP_FULL_NAME', 'KLA Computer Solo');           // Nama lengkap cabang
define('APP_SYSTEM_TITLE', 'Sistem Informasi Store KLA Computer Solo');
define('STORE_MONTHLY_TARGET', 1500000000);             // Target omzet bulanan toko (kartu On Track Achievement)

// Opsional: ganti logo jika cabang punya file logo sendiri di folder assets/img/
// define('BRANCH_LOGO_PATH', 'assets/img/logo-kla-solo.png');

// Nonaktifkan seed data CSV demo Kediri pada cabang baru (wajib false untuk cabang lain)
define('AUTO_SEED_DEMO_CSV', false);

// =========================================================================
// 2. KONEKSI DATABASE MYSQL / MARIADB / TIDB
// =========================================================================
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_penjualan_kla_solo');
define('DB_USER', 'root');
define('DB_PASS', '');

// =========================================================================
// 3. INTEGRASI ERP KLA (https://erp.kla.co.id/)
// =========================================================================
define('ERP_BASE_URL', 'https://erp.kla.co.id');
define('ERP_USERNAME', 'USERNAME_ERP_CABANG');
define('ERP_PASSWORD', 'PASSWORD_ERP_CABANG');
define('ERP_KODE_CABANG', 'C21');                       // Sesuaikan kode cabang ERP di daftar atas
define('ERP_KODE_MARKETPLACE', 'OFF');                  // OFF = Penjualan Offline

// =========================================================================
// 4. AKUN SUPER ADMIN AWAL & KEAMANAN SESI
// =========================================================================
define('DEFAULT_ADMIN_USERNAME', 'adminsolo');
define('DEFAULT_ADMIN_PASSWORD', 'GantiPasswordKuat123!');
define('DEFAULT_ADMIN_NAME', 'Kepala Toko Solo');

// Buat string acak unik minimal 32 karakter (JANGAN samakan antar cabang!)
define('AUTH_SECRET', 'GANTI_DENGAN_STRING_ACAK_UNIK_MINIMAL_32_KARAKTER_PER_CABANG');
