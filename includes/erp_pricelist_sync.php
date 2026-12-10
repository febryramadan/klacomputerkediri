<?php
/**
 * Library Sinkronisasi Price List ERP KLA Computer (https://erp.kla.co.id/)
 * Sumber data: Dashboard -> Pricelist Barang -> Filter Cabang Kediri (C14) -> Export [Price List]
 *   - Endpoint Export Price List:
 *     GET /sales/setting/harga_barang/print_pricelist/{kode_cabang}?tinggi=1&tengah=1&rendah=1&kategori=&merk=&flag_stok=1
 *   - Enrich stok & brand dari DataTable Pricelist Barang:
 *     GET /admin/dashboard/dt-price-list?kode_cabang={kode_cabang}&flag_stok=1
 *
 * Data hasil penarikan disimpan permanen pada tabel `price_list` dan log `price_list_sync_logs`.
 */

declare(strict_types=1);

require_once __DIR__ . '/erp_sync.php';

function ensurePriceListTables(PDO $pdo): void
{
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
}

function erpPlCleanText(string $text): string
{
    $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $decoded = str_replace("\xC2\xA0", ' ', $decoded);
    $decoded = preg_replace('/\s+/u', ' ', $decoded);
    return trim((string)$decoded);
}

/**
 * Mengekstrak harga aktif & harga coret (promo) dari sel seperti:
 *   "Rp 4,780,000" -> ['price' => 4780000.0, 'strike' => null]
 *   "Rp 125,000 Rp 90,000" -> ['price' => 90000.0, 'strike' => 125000.0]
 */
function erpPlParsePriceCell(string $cellText): array
{
    $clean = erpPlCleanText($cellText);
    if ($clean === '' || $clean === '-') {
        return ['price' => 0.0, 'strike' => null];
    }

    preg_match_all('/(?:Rp\.?\s*)?([0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]+)/i', $clean, $matches);
    $nums = [];
    foreach ($matches[1] ?? [] as $tok) {
        $digits = preg_replace('/[^\d]/', '', $tok);
        if ($digits !== null && $digits !== '') {
            $nums[] = (float)$digits;
        }
    }

    if (empty($nums)) {
        return ['price' => 0.0, 'strike' => null];
    }
    if (count($nums) >= 2) {
        return [
            'strike' => $nums[0],
            'price'  => end($nums),
        ];
    }
    return ['price' => $nums[0], 'strike' => null];
}

function erpPlNormalizeKey(string $name): string
{
    return strtolower(erpPlCleanText($name));
}

/**
 * Parsing HTML hasil Export [Price List] ERP menjadi array terstruktur.
 *
 * @param string $html
 * @param array  $dtMetaMap Peta [lowercase(nama_barang) => ['brand'=>..., 'stok'=>..., 'spesifikasi'=>...]]
 * @return array
 */
function erpParseExportPriceListHtml(string $html, array $dtMetaMap = []): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);

    $tables = $xpath->query('//table');
    $items = [];
    $order = 0;

    for ($t = 0; $t < $tables->length; $t++) {
        $tableNode = $tables->item($t);
        $rows = $xpath->query('.//tr', $tableNode);
        if ($rows->length === 0) {
            continue;
        }

        // Deteksi apakah tabel ini adalah tabel Laptop (Table 0 di ERP Export Price List:
        // header 1 kolom adalah nama Brand seperti ADVAN, ASUS, LENOVO, HP, ACER, dll. dengan baris 5 kolom)
        $isLaptopBrandTable = ($t === 0);
        $currentKategori = $isLaptopBrandTable ? 'LAPTOP' : 'LAINNYA';
        $currentBrand = '';

        for ($r = 0; $r < $rows->length; $r++) {
            $cellNodes = $xpath->query('./th|./td', $rows->item($r));
            if ($cellNodes->length === 0) {
                continue;
            }

            $vals = [];
            foreach ($cellNodes as $cn) {
                $vals[] = erpPlCleanText($cn->textContent);
            }

            // Abaikan baris catatan kaki "Stock dan harga dapat berubah sewaktu-waktu"
            $firstLower = strtolower($vals[0] ?? '');
            if ($firstLower === '' || str_contains($firstLower, 'stock dan harga') || str_contains($firstLower, 'stok dan harga')) {
                continue;
            }

            // Abaikan baris header kolom seperti ["Brand","Tipe","Jenis","Spesifikasi","HD","H1","H2"]
            if (
                in_array($firstLower, ['brand', 'nama barang', 'tipe', 'no', '#'], true)
                && count($vals) >= 4
                && (strtoupper($vals[count($vals) - 1] ?? '') === 'H2' || strtoupper($vals[count($vals) - 1] ?? '') === 'HARGA')
            ) {
                continue;
            }

            // Baris pemisah 1 kolom = Nama Brand (pada tabel Laptop) atau Nama Kategori (pada tabel lainnya)
            if (count($vals) === 1) {
                $headerTxt = strtoupper($vals[0]);
                if ($isLaptopBrandTable) {
                    $currentKategori = 'LAPTOP';
                    $currentBrand = $headerTxt;
                } else {
                    $currentKategori = $headerTxt;
                    $currentBrand = '';
                }
                continue;
            }

            $brand = $currentBrand;
            $namaBarang = '';
            $jenis = '';
            $spesifikasi = '';
            $hdCell = '';
            $h1Cell = '';
            $h2Cell = '';

            if (count($vals) >= 7) {
                // Format 7 kolom: [Brand, Tipe, Jenis, Spesifikasi, HD, H1, H2]
                $brand = strtoupper($vals[0]);
                $namaBarang = $vals[1];
                $jenis = $vals[2];
                $spesifikasi = $vals[3];
                $hdCell = $vals[4];
                $h1Cell = $vals[5];
                $h2Cell = $vals[6];
            } elseif (count($vals) === 5) {
                // Format 5 kolom: [Nama Barang, Spesifikasi, HD, H1, H2]
                $namaBarang = $vals[0];
                $spesifikasi = $vals[1];
                $hdCell = $vals[2];
                $h1Cell = $vals[3];
                $h2Cell = $vals[4];
            } elseif (count($vals) === 4) {
                // Format 4 kolom: [Nama Barang, HD, H1, H2]
                $namaBarang = $vals[0];
                $hdCell = $vals[1];
                $h1Cell = $vals[2];
                $h2Cell = $vals[3];
            } else {
                continue;
            }

            if ($namaBarang === '') {
                continue;
            }

            $hd = erpPlParsePriceCell($hdCell);
            $h1 = erpPlParsePriceCell($h1Cell);
            $h2 = erpPlParsePriceCell($h2Cell);

            // Enrich brand, stok, dan spesifikasi dari dt-price-list ERP (Cabang Kediri)
            // Export Price List sering menambahkan akhiran warna (" - Grey", " - M.Blue") sehingga dicek juga tanpa akhiran warna
            $meta = $dtMetaMap[erpPlNormalizeKey($namaBarang)] ?? null;
            if (!is_array($meta) && str_contains($namaBarang, ' - ')) {
                $baseName = preg_replace('/\s+-\s+[^-]+$/u', '', $namaBarang);
                if (is_string($baseName) && $baseName !== '') {
                    $meta = $dtMetaMap[erpPlNormalizeKey($baseName)] ?? null;
                }
            }
            $stok = 0;
            if (is_array($meta)) {
                $stok = (int)($meta['stok'] ?? 0);
                if ($brand === '' && !empty($meta['brand'])) {
                    $brand = strtoupper((string)$meta['brand']);
                }
                if ($spesifikasi === '' && !empty($meta['spesifikasi'])) {
                    $spesifikasi = (string)$meta['spesifikasi'];
                }
            }

            $order++;
            $items[] = [
                'urutan'         => $order,
                'kategori'       => $currentKategori !== '' ? $currentKategori : 'LAINNYA',
                'brand'          => $brand !== '' ? $brand : null,
                'nama_barang'    => $namaBarang,
                'jenis'          => $jenis !== '' ? $jenis : null,
                'spesifikasi'    => $spesifikasi !== '' ? $spesifikasi : null,
                'stok'           => $stok,
                'harga_hd'       => $hd['price'],
                'harga_h1'       => $h1['price'],
                'harga_h2'       => $h2['price'],
                'harga_hd_coret' => $hd['strike'],
                'harga_h1_coret' => $h1['strike'],
                'harga_h2_coret' => $h2['strike'],
            ];
        }
    }

    return $items;
}

/**
 * Menarik data langsung dari ERP:
 *   Dashboard -> Pricelist Barang -> Filter Cabang Kediri (C14) -> Export [Price List]
 */
function erpFetchPriceListLive(?string $kodeCabangOverride = null): array
{
    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        throw new RuntimeException('Kredensial ERP belum dikonfigurasi pada config/config.local.php (ERP_USERNAME & ERP_PASSWORD).');
    }

    $kodeCabang = trim((string)($kodeCabangOverride ?: $cfg['kode_cabang'] ?: 'C14'));
    $cookieFile = __DIR__ . '/../config/.erp_pl_cookie_' . bin2hex(random_bytes(6)) . '.tmp';

    try {
        $base = $cfg['base_url'];

        // 1. Ambil CSRF & sesi login
        $loginPage = erpCurlRequest($base . '/', $cookieFile);
        if ($loginPage['code'] !== 200) {
            throw new RuntimeException('Halaman login ERP mengembalikan HTTP ' . $loginPage['code']);
        }
        $csrfLogin = erpExtractCsrf($loginPage['body']);
        if (!$csrfLogin) {
            throw new RuntimeException('CSRF token tidak ditemukan pada halaman login ERP.');
        }

        // 2. Autentikasi ke ERP
        $loginRes = erpCurlRequest(
            $base . '/auth/login',
            $cookieFile,
            [
                'username' => $cfg['username'],
                'password' => $cfg['password'],
            ],
            [
                'X-CSRF-TOKEN: ' . $csrfLogin,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]
        );
        $loginJson = json_decode($loginRes['body'], true);
        if ($loginRes['code'] !== 200 || !is_array($loginJson) || (int)($loginJson['status'] ?? 0) !== 1) {
            $errDetail = is_array($loginJson) ? (string)($loginJson['message'] ?? '') : '';
            throw new RuntimeException('Login ke ERP gagal (HTTP ' . $loginRes['code'] . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
        }

        // 3. Buka halaman Pricelist Barang untuk CSRF aktif
        $plPage = erpCurlRequest($base . '/admin/dashboard/price-list', $cookieFile);
        $csrfPl = ($plPage['code'] === 200 ? erpExtractCsrf($plPage['body']) : null) ?: $csrfLogin;

        // 4. Tarik metadata stok & brand dari DataTable Pricelist Barang (Filter Cabang Kediri, Stok Ada)
        $dtMetaMap = [];
        try {
            $dtQuery = http_build_query([
                'draw'        => 1,
                'start'       => 0,
                'length'      => 5000,
                'search'      => ['value' => '', 'regex' => 'false'],
                'order'       => [['column' => 2, 'dir' => 'desc']],
                'columns'     => array_map(
                    static fn($i) => [
                        'data'       => $i,
                        'name'       => '',
                        'searchable' => 'true',
                        'orderable'  => 'true',
                        'search'     => ['value' => '', 'regex' => 'false'],
                    ],
                    range(0, 11)
                ),
                'flag_stok'   => 1,
                'kode_cabang' => $kodeCabang,
            ]);
            $dtRes = erpCurlRequest($base . '/admin/dashboard/dt-price-list?' . $dtQuery, $cookieFile, null, [
                'X-CSRF-TOKEN: ' . $csrfPl,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]);
            if ($dtRes['code'] === 200) {
                $dtJson = json_decode($dtRes['body'], true);
                if (is_array($dtJson) && isset($dtJson['data']) && is_array($dtJson['data'])) {
                    foreach ($dtJson['data'] as $row) {
                        if (!is_array($row) || count($row) < 5) {
                            continue;
                        }
                        $nm = erpCleanCell($row[1] ?? '');
                        if ($nm === '') {
                            continue;
                        }
                        $dtMetaMap[erpPlNormalizeKey($nm)] = [
                            'brand'       => erpCleanCell($row[2] ?? ''),
                            'spesifikasi' => erpCleanCell($row[3] ?? ''),
                            'stok'        => (int)preg_replace('/[^\d-]/', '', erpCleanCell($row[4] ?? '0')),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            // Enrich stok bersifat opsional; tetap lanjut ke Export Price List utama
        }

        // 5. Tarik Export [Price List] Cabang Kediri (semua tier harga: tinggi=H2, tengah=H1, rendah=HD, flag_stok=1)
        $exportUrl = $base . '/sales/setting/harga_barang/print_pricelist/' . rawurlencode($kodeCabang)
            . '?tinggi=1&tengah=1&rendah=1&kategori=&merk=&flag_stok=1';
        $exportRes = erpCurlRequest($exportUrl, $cookieFile);
        if ($exportRes['code'] !== 200 || trim($exportRes['body']) === '') {
            throw new RuntimeException('Gagal menarik Export Price List dari ERP (HTTP ' . $exportRes['code'] . ').');
        }

        $items = erpParseExportPriceListHtml($exportRes['body'], $dtMetaMap);
        if (empty($items)) {
            throw new RuntimeException('Data Export Price List dari ERP kosong atau format tabel tidak dikenali.');
        }

        return [
            'kode_cabang' => $kodeCabang,
            'items'       => $items,
        ];
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}

/**
 * Menarik & menyimpan data Export [Price List] Cabang Kediri dari ERP ke database MySQL.
 */
function erpSyncPriceList(PDO $pdo, array $opts = []): array
{
    ensurePriceListTables($pdo);

    $kodeCabang = trim((string)($opts['kode_cabang'] ?? '')) ?: null;
    $syncedBy = trim((string)($opts['synced_by'] ?? 'system'));

    $fetched = erpFetchPriceListLive($kodeCabang);
    $cabang = $fetched['kode_cabang'];
    $items = $fetched['items'];
    $syncedAt = date('Y-m-d H:i:s');

    $kategoriSet = [];
    foreach ($items as $it) {
        $kategoriSet[$it['kategori']] = true;
    }

    $pdo->beginTransaction();
    try {
        $del = $pdo->prepare('DELETE FROM price_list WHERE kode_cabang = :cabang');
        $del->execute([':cabang' => $cabang]);

        $ins = $pdo->prepare("
            INSERT INTO price_list (
                kode_cabang, urutan, kategori, brand, nama_barang, jenis, spesifikasi, stok,
                harga_hd, harga_h1, harga_h2, harga_hd_coret, harga_h1_coret, harga_h2_coret, synced_at
            ) VALUES (
                :kode_cabang, :urutan, :kategori, :brand, :nama_barang, :jenis, :spesifikasi, :stok,
                :harga_hd, :harga_h1, :harga_h2, :harga_hd_coret, :harga_h1_coret, :harga_h2_coret, :synced_at
            )
        ");

        foreach ($items as $it) {
            $ins->execute([
                ':kode_cabang'    => $cabang,
                ':urutan'         => $it['urutan'],
                ':kategori'       => $it['kategori'],
                ':brand'          => $it['brand'],
                ':nama_barang'    => $it['nama_barang'],
                ':jenis'          => $it['jenis'],
                ':spesifikasi'    => $it['spesifikasi'],
                ':stok'           => $it['stok'],
                ':harga_hd'       => $it['harga_hd'],
                ':harga_h1'       => $it['harga_h1'],
                ':harga_h2'       => $it['harga_h2'],
                ':harga_hd_coret' => $it['harga_hd_coret'],
                ':harga_h1_coret' => $it['harga_h1_coret'],
                ':harga_h2_coret' => $it['harga_h2_coret'],
                ':synced_at'      => $syncedAt,
            ]);
        }

        $log = $pdo->prepare("
            INSERT INTO price_list_sync_logs (kode_cabang, total_items, total_kategori, synced_by)
            VALUES (:cabang, :total_items, :total_kategori, :synced_by)
        ");
        $log->execute([
            ':cabang'         => $cabang,
            ':total_items'    => count($items),
            ':total_kategori' => count($kategoriSet),
            ':synced_by'      => $syncedBy,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $branchLabel = function_exists('getBranchConfig') ? getBranchConfig()['branch_label'] : 'Cabang ' . $cabang;

    return [
        'kode_cabang'    => $cabang,
        'total_items'    => count($items),
        'total_kategori' => count($kategoriSet),
        'synced_at'      => $syncedAt,
        'message'        => sprintf(
            'Price List %s (%s) berhasil disinkronkan dari ERP: %d item dari %d kategori.',
            $branchLabel,
            $cabang,
            count($items),
            count($kategoriSet)
        ),
    ];
}
