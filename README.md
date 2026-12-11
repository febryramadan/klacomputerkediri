# Sistem Informasi Store — KLA Computer

Aplikasi web manajemen penjualan, target tim sales, monitoring H2 rate, komitmen cross-selling, List Laptop Aging, Penjualan LSI (Laptop Second Indonesia), serta sinkronisasi otomatis ERP KLA & Price List cabang.

---

## Struktur Direktori Repository

| Folder / File | Kategori | Fungsi |
|---|---|---|
| `index.php`, `sales.php`, `login.php`, `logout.php` | **Halaman Utama** | Dashboard Super Admin, Portal Sales, Autentikasi & Logout |
| `api/` | **REST API** | Endpoint JSON (`penjualan`, `penjualan_lsi`, `price_list`, `laptop_aging`, `erp_sync`, `users`, `profile`) |
| `assets/` | **Frontend** | Stylesheet responsif (`css/style.css`), gambar/logo (`img/`), dan modul JavaScript (`js/`) |
| `config/` | **Konfigurasi Inti** | `branch.php` (konfigurasi cabang terpusat) & `database.php` (koneksi PDO + auto-migrasi skema) |
| `includes/` | **Library Backend** | Autentikasi sesi persisten hingga 00:00 WIB (`auth.php`), helper CSV, dan sinkronisasi ERP (`erp_sync.php`, `erp_pricelist_sync.php`) |
| `cron/` | **Otomasi** | Script cron sinkronisasi ERP berkala (`sync_erp.php`) |
| `database/` & `data/` | **Database & Seed** | Skema SQL lengkap (`database.sql`) & data referensi |
| **`cabang-baru/`** | **Khusus Cabang Baru** | **Seluruh file template, SQL kosong, template `.cpanel.yml`, checklist serah terima, dan panduan setup untuk cabang KLA lain** |

---

## Setup untuk Cabang Baru

Seluruh file khusus untuk menduplikasi website ini ke cabang KLA Computer lain telah dikelompokkan dalam folder **[`cabang-baru/`](cabang-baru/)**:
- **[`cabang-baru/PANDUAN_SETUP_CABANG_BARU.pdf`](cabang-baru/PANDUAN_SETUP_CABANG_BARU.pdf)** — Dokumen PDF panduan lengkap setup awal cabang baru (siap dibagikan / cetak).
- [`cabang-baru/PANDUAN_SETUP.md`](cabang-baru/PANDUAN_SETUP.md) — Panduan versi Markdown (baca langsung di GitHub).
- [`cabang-baru/config.local.example.php`](cabang-baru/config.local.example.php) — Template `config/config.local.php` (identitas cabang, target toko, database, ERP, admin awal).
- [`cabang-baru/.cpanel.example.yml`](cabang-baru/.cpanel.example.yml) — Template deployment cPanel.
- [`cabang-baru/database_kosong.sql`](cabang-baru/database_kosong.sql) — Skema database kosong tanpa data cabang sebelumnya.
- [`cabang-baru/CHECKLIST_SERAH_TERIMA.md`](cabang-baru/CHECKLIST_SERAH_TERIMA.md) — Checklist keamanan sebelum menyerahkan ke cabang lain.
