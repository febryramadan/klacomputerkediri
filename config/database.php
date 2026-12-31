<?php
/**
 * Konfigurasi koneksi database MySQL / MariaDB
 * Mendukung otomatis:
 *  1. File override lokal/hosting (config/config.local.php — tidak ikut git)
 *  2. Environment Variables (DB_HOST / MYSQLHOST / MYSQL_URL / DATABASE_URL — Railway/Cloud)
 *  3. Default XAMPP Lokal (127.0.0.1 / root / db_penjualan_kla)
 */

require_once __DIR__ . '/branch.php';

$__dbUrl = getenv('MYSQL_URL') ?: (getenv('DATABASE_URL') ?: '');
$__parsedUrl = ($__dbUrl !== '' && str_starts_with($__dbUrl, 'mysql')) ? parse_url($__dbUrl) : null;

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: (getenv('MYSQLHOST') ?: ($__parsedUrl['host'] ?? '127.0.0.1')));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (string)(getenv('DB_PORT') ?: (getenv('MYSQLPORT') ?: ($__parsedUrl['port'] ?? '3306'))));
}
if (!defined('DB_NAME')) {
    $__urlDb = isset($__parsedUrl['path']) ? ltrim((string)$__parsedUrl['path'], '/') : '';
    define('DB_NAME', getenv('DB_NAME') ?: (getenv('MYSQLDATABASE') ?: ($__urlDb !== '' ? $__urlDb : 'db_penjualan_kla')));
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: (getenv('MYSQLUSER') ?: ($__parsedUrl['user'] ?? 'root')));
}
if (!defined('DB_PASS')) {
    $__envPass = getenv('DB_PASS');
    if ($__envPass === false) {
        $__envPass = getenv('MYSQLPASSWORD');
    }
    define('DB_PASS', $__envPass !== false ? $__envPass : ($__parsedUrl['pass'] ?? ''));
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}
if (!defined('DB_SSL')) {
    $__sslEnv = strtolower((string)(getenv('DB_SSL') ?: ''));
    $__autoSsl = str_contains(strtolower(DB_HOST), 'tidbcloud.com')
        || str_contains(strtolower(DB_HOST), 'aivencloud.com')
        || str_contains(strtolower(DB_HOST), 'psdb.cloud');
    define('DB_SSL', in_array($__sslEnv, ['1', 'true', 'yes', 'require'], true) || $__autoSsl);
}
if (!defined('DB_SSL_VERIFY')) {
    $__verifyEnv = getenv('DB_SSL_VERIFY');
    if ($__verifyEnv !== false) {
        define('DB_SSL_VERIFY', !in_array(strtolower((string)$__verifyEnv), ['0', 'false', 'no'], true));
    } else {
        // Aiven memakai CA sendiri; TiDB Cloud memakai CA publik yang ada di /etc/ssl/certs/ca-certificates.crt
        define('DB_SSL_VERIFY', !str_contains(strtolower(DB_HOST), 'aivencloud.com'));
    }
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/csv_helper.php';

/**
 * Mengembalikan instance PDO yang terhubung ke database MySQL/MariaDB/TiDB.
 * Jika database/tabel belum ada, otomatis membuat skema dan mengisi data awal dari CSV.
 */
function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if (DB_SSL && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $caCandidates = [
            getenv('DB_SSL_CA') ?: '',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ];
        foreach ($caCandidates as $caPath) {
            if ($caPath !== '' && is_readable($caPath)) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                break;
            }
        }
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = DB_SSL_VERIFY;
        }
    }

    $schemaMarker = __DIR__ . '/.schema_v14_' . md5(DB_HOST . ':' . DB_PORT . ':' . DB_NAME) . '.ok';

    try {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        if (!@is_file($schemaMarker)) {
            ensureSchemaAndSeed($pdo, false);
            @file_put_contents($schemaMarker, date('c'));
        }
        applyScheduledRoleTransitions($pdo);
        return $pdo;
    } catch (PDOException $e) {
        // Jika database belum dibuat (Error 1049: Unknown database), buat otomatis
        if ((int)$e->getCode() === 1049 || str_contains($e->getMessage(), 'Unknown database')) {
            $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
            $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, $options);
            $serverPdo->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                DB_NAME
            ));

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            ensureSchemaAndSeed($pdo, true);
            @file_put_contents($schemaMarker, date('c'));
            applyScheduledRoleTransitions($pdo);
            return $pdo;
        }
        throw $e;
    }
}

/**
 * Menjalankan perubahan role user terjadwal secara otomatis & idempoten
 * tanpa menghapus data histori pencapaian penjualan sebelumnya.
 */
function applyScheduledRoleTransitions(PDO $pdo): void
{
    static $checkedInRequest = false;
    if ($checkedInRequest) {
        return;
    }
    $checkedInRequest = true;

    // Jadwal: 00:01 WIB, 1 Januari 2027 — ubah role naura.sales (Naurana Sidaisti Salwa Nariswari) menjadi User CS
    $effectiveAt = (new DateTimeImmutable('2027-01-01 00:01:00', new DateTimeZone('Asia/Jakarta')))->getTimestamp();
    if (time() < $effectiveAt) {
        return;
    }

    $markerFile = __DIR__ . '/.role_transition_naura_cs_20270101_' . md5(DB_HOST . ':' . DB_PORT . ':' . DB_NAME) . '.done';
    if (@is_file($markerFile)) {
        return;
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE `users`
            SET `role` = 'cs', `nama_sales` = NULL
            WHERE `username` = :username AND `role` = 'sales'
        ");
        $stmt->execute([':username' => 'naura.sales']);
        @file_put_contents($markerFile, date('c') . ' rows=' . $stmt->rowCount());
    } catch (Throwable $e) {
        // Jangan gagalkan request utama jika tabel users belum siap; akan dicoba lagi di request berikutnya.
    }
}

/**
 * Memastikan tabel `penjualan` tersedia dan terisi data awal jika baru dibuat.
 */
function ensureSchemaAndSeed(PDO $pdo, bool $autoSeedIfEmpty = false): void
{
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'penjualan'")->fetchColumn();
    if ($tableCheck === false) {
        $pdo->exec("
            CREATE TABLE `penjualan` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `nama_sales` VARCHAR(150) NOT NULL,
              `tanggal_transaksi` DATE NOT NULL,
              `nama_barang` VARCHAR(255) NOT NULL,
              `qty` INT NOT NULL DEFAULT 1,
              `jumlah` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
              `harga_h` VARCHAR(20) NOT NULL COMMENT 'Kategori Harga dari Kolom H (H2, H1, HD, < HD)',
              `no_faktur` VARCHAR(60) DEFAULT NULL,
              `nama_customer` VARCHAR(150) DEFAULT NULL,
              `kelompok` VARCHAR(100) DEFAULT NULL,
              `merk` VARCHAR(100) DEFAULT NULL,
              `sn` VARCHAR(120) DEFAULT NULL,
              `soa` VARCHAR(120) DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_tanggal` (`tanggal_transaksi`),
              KEY `idx_sales` (`nama_sales`),
              KEY `idx_harga_h` (`harga_h`),
              KEY `idx_no_faktur` (`no_faktur`),
              KEY `idx_sn` (`sn`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $autoSeedIfEmpty = true;
    } else {
        // Pastikan index idx_no_faktur & kolom sn ada pada tabel yang sudah dibuat sebelumnya
        $idxCheck = $pdo->query("SHOW INDEX FROM `penjualan` WHERE Key_name = 'idx_no_faktur'")->fetch();
        if ($idxCheck === false) {
            $pdo->exec("ALTER TABLE `penjualan` ADD INDEX `idx_no_faktur` (`no_faktur`)");
        }
        $penjualanCols = $pdo->query("SHOW COLUMNS FROM `penjualan`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sn', $penjualanCols, true)) {
            $pdo->exec("ALTER TABLE `penjualan` ADD COLUMN `sn` VARCHAR(120) DEFAULT NULL AFTER `merk`");
        }
        if (!in_array('soa', $penjualanCols, true)) {
            $pdo->exec("ALTER TABLE `penjualan` ADD COLUMN `soa` VARCHAR(120) DEFAULT NULL AFTER `sn`");
        }
        $snIdxCheck = $pdo->query("SHOW INDEX FROM `penjualan` WHERE Key_name = 'idx_sn'")->fetch();
        if ($snIdxCheck === false) {
            $pdo->exec("ALTER TABLE `penjualan` ADD INDEX `idx_sn` (`sn`)");
        }
    }

    // Pastikan tabel target_sales selalu tersedia (dengan periode bulan & tahun)
    $defaultMonth = (int)date('n');
    $defaultYear = (int)date('Y');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `target_sales` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `nama_sales` VARCHAR(150) NOT NULL,
          `periode_bulan` TINYINT UNSIGNED NOT NULL DEFAULT {$defaultMonth},
          `periode_tahun` SMALLINT UNSIGNED NOT NULL DEFAULT {$defaultYear},
          `target_all_revenue` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `target_laptop` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `target_aksesoris` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `target_qty_laptop` INT NOT NULL DEFAULT 0,
          `target_kla_care` INT NOT NULL DEFAULT 0,
          `target_norton` INT NOT NULL DEFAULT 0,
          `target_screen_guard` INT NOT NULL DEFAULT 0,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_sales_periode` (`nama_sales`, `periode_bulan`, `periode_tahun`),
          KEY `idx_target_periode` (`periode_tahun`, `periode_bulan`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Migrasi otomatis kolom target cross-selling & periode bulan/tahun jika tabel target_sales sudah ada sebelumnya
    $existingCols = $pdo->query("SHOW COLUMNS FROM `target_sales`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('target_kla_care', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `target_sales` ADD COLUMN `target_kla_care` INT NOT NULL DEFAULT 0 AFTER `target_aksesoris`");
    }
    if (!in_array('target_norton', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `target_sales` ADD COLUMN `target_norton` INT NOT NULL DEFAULT 0 AFTER `target_kla_care`");
    }
    if (!in_array('target_screen_guard', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `target_sales` ADD COLUMN `target_screen_guard` INT NOT NULL DEFAULT 0 AFTER `target_norton`");
    }
    if (!in_array('target_qty_laptop', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `target_sales` ADD COLUMN `target_qty_laptop` INT NOT NULL DEFAULT 0 AFTER `target_aksesoris`");
    }
    if (!in_array('periode_bulan', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `target_sales` ADD COLUMN `periode_bulan` TINYINT UNSIGNED NOT NULL DEFAULT {$defaultMonth} AFTER `nama_sales`");
        $pdo->exec("UPDATE `target_sales` SET `periode_bulan` = {$defaultMonth} WHERE `periode_bulan` = 0 OR `periode_bulan` > 12");
    }
    if (!in_array('periode_tahun', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `target_sales` ADD COLUMN `periode_tahun` SMALLINT UNSIGNED NOT NULL DEFAULT {$defaultYear} AFTER `periode_bulan`");
        $pdo->exec("UPDATE `target_sales` SET `periode_tahun` = {$defaultYear} WHERE `periode_tahun` < 2000");
    }
    $oldUniqIdx = $pdo->query("SHOW INDEX FROM `target_sales` WHERE Key_name = 'uniq_nama_sales'")->fetch();
    if ($oldUniqIdx !== false) {
        $pdo->exec("ALTER TABLE `target_sales` DROP INDEX `uniq_nama_sales`");
    }
    $newUniqIdx = $pdo->query("SHOW INDEX FROM `target_sales` WHERE Key_name = 'uniq_sales_periode'")->fetch();
    if ($newUniqIdx === false) {
        $pdo->exec("ALTER TABLE `target_sales` ADD UNIQUE KEY `uniq_sales_periode` (`nama_sales`, `periode_bulan`, `periode_tahun`)");
    }
    $periodeIdx = $pdo->query("SHOW INDEX FROM `target_sales` WHERE Key_name = 'idx_target_periode'")->fetch();
    if ($periodeIdx === false) {
        $pdo->exec("ALTER TABLE `target_sales` ADD KEY `idx_target_periode` (`periode_tahun`, `periode_bulan`)");
    }

    // Pastikan tabel import_logs tersedia untuk mencatat riwayat upload Excel/CSV
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `import_logs` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `filename` VARCHAR(255) NOT NULL,
          `sync_mode` VARCHAR(40) NOT NULL,
          `date_from` DATE DEFAULT NULL,
          `date_to` DATE DEFAULT NULL,
          `total_faktur` INT NOT NULL DEFAULT 0,
          `rows_replaced` INT NOT NULL DEFAULT 0,
          `rows_inserted` INT NOT NULL DEFAULT 0,
          `total_omzet` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Pastikan tabel users tersedia & akun Super Admin default selalu ada
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `users` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `username` VARCHAR(60) NOT NULL,
          `password_hash` VARCHAR(255) NOT NULL,
          `nama_lengkap` VARCHAR(150) NOT NULL,
          `role` ENUM('super_admin', 'sales', 'cs') NOT NULL DEFAULT 'sales',
          `nama_sales` VARCHAR(150) DEFAULT NULL,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `last_login_at` DATETIME DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_username` (`username`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Migrasi otomatis enum role pada tabel users agar mendukung role 'cs' (User CS)
    $roleColInfo = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'role'")->fetch();
    $roleType = strtolower((string)($roleColInfo['Type'] ?? ''));
    if ($roleType !== '' && !str_contains($roleType, "'cs'")) {
        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('super_admin', 'sales', 'cs') NOT NULL DEFAULT 'sales'");
    }

    $branchCfg = getBranchConfig();
    $adminUsername = $branchCfg['default_admin_username'];
    $adminPassword = $branchCfg['default_admin_password'];
    $adminFullName = $branchCfg['default_admin_name'];

    $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'super_admin'")->fetchColumn();
    if ($adminCount === 0) {
        $seedAdmin = $pdo->prepare("
            INSERT INTO `users` (`username`, `password_hash`, `nama_lengkap`, `role`, `nama_sales`, `is_active`)
            VALUES (?, ?, ?, 'super_admin', NULL, 1)
        ");
        $seedAdmin->execute([
            $adminUsername,
            password_hash($adminPassword, PASSWORD_DEFAULT),
            $adminFullName,
        ]);
    }

    // Pastikan tabel sales_google_reviews tersedia untuk akumulasi Google Review harian per sales
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `sales_google_reviews` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `nama_sales` VARCHAR(150) NOT NULL,
          `tanggal` DATE NOT NULL,
          `review_count` INT NOT NULL DEFAULT 0,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_sales_tanggal` (`nama_sales`, `tanggal`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabel Convertion Leads Sales (catatan Deal & Loss per sales)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `convertion_leads_loss` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `tanggal` DATE NOT NULL,
          `nama_sales` VARCHAR(150) NOT NULL,
          `status` VARCHAR(10) NOT NULL DEFAULT 'Loss',
          `qty` INT UNSIGNED NOT NULL DEFAULT 1,
          `jenis_loss` VARCHAR(150) DEFAULT NULL,
          `keterangan` TEXT DEFAULT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_cll_tanggal` (`tanggal`),
          KEY `idx_cll_sales` (`nama_sales`),
          KEY `idx_cll_status` (`status`),
          KEY `idx_cll_jenis` (`jenis_loss`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $cllCols = $pdo->query("SHOW COLUMNS FROM `convertion_leads_loss`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('status', $cllCols, true)) {
        $pdo->exec("ALTER TABLE `convertion_leads_loss` ADD COLUMN `status` VARCHAR(10) NOT NULL DEFAULT 'Loss' AFTER `nama_sales`");
    }
    if (!in_array('qty', $cllCols, true)) {
        $pdo->exec("ALTER TABLE `convertion_leads_loss` ADD COLUMN `qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `status`");
    }
    $pdo->exec("ALTER TABLE `convertion_leads_loss` MODIFY COLUMN `jenis_loss` VARCHAR(150) DEFAULT NULL");

    // Tabel terpisah khusus List Laptop Aging (tidak tergabung dengan data penjualan utama)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `laptop_aging` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `periode` VARCHAR(100) NOT NULL,
          `no_urut` INT DEFAULT NULL,
          `nama_barang` VARCHAR(255) NOT NULL,
          `kategori` VARCHAR(100) DEFAULT 'Laptop',
          `brand` VARCHAR(100) DEFAULT NULL,
          `sn` VARCHAR(120) DEFAULT NULL,
          `tanggal_masuk` DATE DEFAULT NULL,
          `umur_hari` INT UNSIGNED NOT NULL DEFAULT 0,
          `umur_label` VARCHAR(50) DEFAULT NULL,
          `spesifikasi` TEXT DEFAULT NULL,
          `sales` VARCHAR(150) DEFAULT NULL,
          `tanggal_terjual` DATE DEFAULT NULL,
          `harga` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_aging_periode` (`periode`),
          KEY `idx_aging_brand` (`brand`),
          KEY `idx_aging_sn` (`sn`),
          KEY `idx_aging_umur` (`umur_hari`),
          KEY `idx_aging_sales` (`sales`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Riwayat upload khusus Excel Laptop Aging (terpisah dari import_logs utama)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `laptop_aging_imports` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `filename` VARCHAR(255) NOT NULL,
          `periode` VARCHAR(255) NOT NULL,
          `sync_mode` VARCHAR(40) NOT NULL,
          `rows_replaced` INT NOT NULL DEFAULT 0,
          `rows_inserted` INT NOT NULL DEFAULT 0,
          `uploaded_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabel terpisah khusus Penjualan LSI (Laptop Second Indonesia) tanpa nomor faktur
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `penjualan_lsi` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `nama_sales` VARCHAR(150) NOT NULL,
          `tanggal_transaksi` DATE NOT NULL,
          `nama_barang` VARCHAR(255) NOT NULL,
          `qty` INT UNSIGNED NOT NULL DEFAULT 1,
          `jumlah` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `tier_harga` ENUM('Pricetag', 'Nett') NOT NULL DEFAULT 'Pricetag',
          `nama_customer` VARCHAR(150) NOT NULL,
          `no_whatsapp` VARCHAR(30) NOT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_lsi_tanggal` (`tanggal_transaksi`),
          KEY `idx_lsi_sales` (`nama_sales`),
          KEY `idx_lsi_tier` (`tier_harga`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabel Price List Cabang Kediri (disinkronkan dari ERP Export Price List)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `price_list` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `kode_cabang` VARCHAR(20) NOT NULL DEFAULT 'C14',
          `urutan` INT UNSIGNED NOT NULL DEFAULT 0,
          `kategori` VARCHAR(120) NOT NULL,
          `brand` VARCHAR(100) DEFAULT NULL,
          `nama_barang` VARCHAR(255) NOT NULL,
          `jenis` VARCHAR(60) DEFAULT NULL,
          `spesifikasi` TEXT DEFAULT NULL,
          `stok` INT NOT NULL DEFAULT 0,
          `harga_hd` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `harga_h1` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `harga_h2` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `harga_hd_coret` DECIMAL(15,2) DEFAULT NULL,
          `harga_h1_coret` DECIMAL(15,2) DEFAULT NULL,
          `harga_h2_coret` DECIMAL(15,2) DEFAULT NULL,
          `synced_at` DATETIME NOT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_pl_cabang` (`kode_cabang`),
          KEY `idx_pl_kategori` (`kategori`),
          KEY `idx_pl_brand` (`brand`),
          KEY `idx_pl_urutan` (`urutan`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Riwayat sinkronisasi Price List dari ERP
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `price_list_sync_logs` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `kode_cabang` VARCHAR(20) NOT NULL DEFAULT 'C14',
          `total_items` INT UNSIGNED NOT NULL DEFAULT 0,
          `total_kategori` INT UNSIGNED NOT NULL DEFAULT 0,
          `synced_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabel Serah Terima Setoran Shift (CS Shift Pagi -> Shift Siang)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `shift_cash_handovers` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `no_berita_acara` VARCHAR(40) NOT NULL,
          `tanggal` DATE NOT NULL,
          `waktu_serah_terima` TIME NOT NULL,
          `shift_asal` VARCHAR(40) NOT NULL DEFAULT 'Shift Pagi',
          `shift_tujuan` VARCHAR(40) NOT NULL DEFAULT 'Shift Siang',
          `cs_penyerah` VARCHAR(150) NOT NULL,
          `cs_penerima` VARCHAR(150) NOT NULL,
          `pecahan_json` TEXT NOT NULL,
          `total_fisik` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `saldo_sistem` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `modal_kasir` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `selisih` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `status_konfirmasi` ENUM('pending', 'confirmed') NOT NULL DEFAULT 'pending',
          `confirmed_at` DATETIME DEFAULT NULL,
          `confirmed_by` VARCHAR(150) DEFAULT NULL,
          `catatan` TEXT DEFAULT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_no_ba` (`no_berita_acara`),
          KEY `idx_sch_tanggal` (`tanggal`),
          KEY `idx_sch_status` (`status_konfirmasi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Tabel Mini-CRM WhatsApp Store Kediri (sinkron dengan Chrome Extension Side Panel)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `wa_crm_leads` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `wa_key` VARCHAR(120) NOT NULL,
          `nama_pelanggan` VARCHAR(150) NOT NULL,
          `no_wa` VARCHAR(40) DEFAULT NULL,
          `kategori` ENUM('Laptop', 'Aksesoris', 'PC Rakitan', 'Lainnya / Servis') NOT NULL DEFAULT 'Lainnya / Servis',
          `status` ENUM('Chat Masuk', 'Pending', 'Follow-Up', 'Deal', 'Loss') NOT NULL DEFAULT 'Chat Masuk',
          `prioritas_followup` TINYINT(1) NOT NULL DEFAULT 0,
          `jadwal_followup` DATETIME DEFAULT NULL,
          `nama_cs` VARCHAR(120) DEFAULT NULL,
          `catatan` TEXT DEFAULT NULL,
          `item_terjual` VARCHAR(255) DEFAULT NULL,
          `nominal_deal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `alasan_batal` VARCHAR(120) DEFAULT NULL,
          `auto_kategori` VARCHAR(60) DEFAULT NULL,
          `last_messages_json` TEXT DEFAULT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_wa_key` (`wa_key`),
          KEY `idx_wacrm_status` (`status`),
          KEY `idx_wacrm_kategori` (`kategori`),
          KEY `idx_wacrm_cs` (`nama_cs`),
          KEY `idx_wacrm_prio` (`prioritas_followup`, `jadwal_followup`),
          KEY `idx_wacrm_updated` (`updated_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if ($autoSeedIfEmpty && !empty($branchCfg['auto_seed_demo_csv'])) {
        $count = (int)$pdo->query('SELECT COUNT(*) FROM penjualan')->fetchColumn();
        if ($count === 0) {
            seedDefaultCsvData($pdo);
        }
    }
}

/**
 * Mengisi tabel penjualan dari file CSV bawaan.
 */
function seedDefaultCsvData(PDO $pdo): int
{
    $csvPath = __DIR__ . '/../data/report-laba-rugi-per-nota_2026-12-06.csv';
    if (!is_readable($csvPath)) {
        return 0;
    }

    $records = parseSalesCsvFile($csvPath);
    if (empty($records)) {
        return 0;
    }

    $stmt = $pdo->prepare("
        INSERT INTO penjualan
            (nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, harga_h, no_faktur, nama_customer, kelompok, merk, sn)
        VALUES
            (:nama_sales, :tanggal_transaksi, :nama_barang, :qty, :jumlah, :harga_h, :no_faktur, :nama_customer, :kelompok, :merk, :sn)
    ");

    $pdo->beginTransaction();
    try {
        foreach ($records as $r) {
            $stmt->execute([
                ':nama_sales'        => $r['nama_sales'],
                ':tanggal_transaksi' => $r['tanggal_transaksi'],
                ':nama_barang'       => $r['nama_barang'],
                ':qty'               => $r['qty'],
                ':jumlah'            => $r['jumlah'],
                ':harga_h'           => $r['harga_h'],
                ':no_faktur'         => $r['no_faktur'],
                ':nama_customer'     => $r['nama_customer'],
                ':kelompok'          => $r['kelompok'],
                ':merk'              => $r['merk'],
                ':sn'                => $r['sn'] ?? null,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return count($records);
}
