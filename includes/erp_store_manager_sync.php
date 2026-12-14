<?php
/**
 * Sinkronisasi Otomatis Report Store Manager — ERP Finance -> Report Kasir
 *
 * Alur otomatis (dijadwalkan setiap hari jam 22:00 WIB):
 *   1. Login ke https://erp.kla.co.id/
 *   2. Buka Finance -> Report Kasir (/finance/kasir/report)
 *   3. Filter: Tanggal [Hari Ini], Cabang [sesuai config/branch.php, default C14 Kediri],
 *      Status Penjualan [Offline = 1]
 *   4. Export Excel (/finance/kasir/report/download-excel)
 *   5. Gabungkan worksheet hasil export ke workbook bulanan pada folder `report/`
 *      (contoh: `LAPORAN PENJUALAN KLA COMPUTER KEDIRI DESEMBER 2026.xlsx`)
 *      dengan nama sheet berupa angka tanggal hari itu (`1`, `2`, ..., `14`, ..., `31`).
 *
 * Menggunakan pure-PHP ZIP (zlib) + DOMDocument sehingga berjalan konsisten baik di
 * XAMPP Windows (tanpa ekstensi ZipArchive) maupun di hosting cPanel Linux.
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/branch.php';
require_once __DIR__ . '/erp_sync.php';

const SMR_AUTOSYNC_TIME = '22:00';
const SMR_STATUS_OFFLINE = '1';

const SMR_NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
const SMR_NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
const SMR_NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
const SMR_NS_CT = 'http://schemas.openxmlformats.org/package/2006/content-types';
const SMR_NS_EXT_PROPS = 'http://schemas.openxmlformats.org/officeDocument/2006/extended-properties';
const SMR_NS_VT = 'http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes';
const SMR_REL_TYPE_WORKSHEET = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet';
const SMR_REL_TYPE_SHARED_STRINGS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings';
const SMR_CT_WORKSHEET = 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml';
const SMR_CT_SHARED_STRINGS = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml';

function smrStateFilePath(): string
{
    return __DIR__ . '/../config/.smr_autosync_state.json';
}

function smrLockFilePath(): string
{
    return __DIR__ . '/../config/.smr_autosync.lock';
}

function smrReportDirPath(): string
{
    $dir = __DIR__ . '/../report';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $real = realpath($dir);
    return $real !== false ? $real : $dir;
}

function smrReadAutoSyncState(): array
{
    $path = smrStateFilePath();
    if (!is_readable($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function smrWriteAutoSyncState(array $state): void
{
    $path = smrStateFilePath();
    $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
        if (!@rename($tmp, $path)) {
            @file_put_contents($path, $json, LOCK_EX);
            @unlink($tmp);
        }
    }
}

function smrGetAutoSyncStatus(): array
{
    $erpCfg = getErpConfig();
    $branchCfg = getBranchConfig();
    $state = smrReadAutoSyncState();

    return [
        'configured'       => (bool)$erpCfg['configured'],
        'schedule_time'    => SMR_AUTOSYNC_TIME,
        'timezone'         => 'WIB',
        'kode_cabang'      => $erpCfg['kode_cabang'],
        'branch_label'     => $branchCfg['branch_label'],
        'status_penjualan' => 'Offline',
        'today_date'       => date('Y-m-d'),
        'last_synced_date' => $state['last_synced_date'] ?? null,
        'last_synced_at'   => $state['last_synced_at'] ?? null,
        'last_trigger'     => $state['last_trigger'] ?? null,
        'last_file'        => $state['last_file'] ?? null,
        'last_sheet'       => $state['last_sheet'] ?? null,
        'last_action'      => $state['last_action'] ?? null,
        'last_total_sheets'=> isset($state['last_total_sheets']) ? (int)$state['last_total_sheets'] : null,
        'last_data_rows'   => isset($state['last_data_rows']) ? (int)$state['last_data_rows'] : null,
        'last_error'       => $state['last_error'] ?? null,
        'last_error_at'    => $state['last_error_at'] ?? null,
    ];
}

function smrMonthNameIdUpper(int $month): string
{
    $months = [
        1  => 'JANUARI',
        2  => 'FEBRUARI',
        3  => 'MARET',
        4  => 'APRIL',
        5  => 'MEI',
        6  => 'JUNI',
        7  => 'JULI',
        8  => 'AGUSTUS',
        9  => 'SEPTEMBER',
        10 => 'OKTOBER',
        11 => 'NOVEMBER',
        12 => 'DESEMBER',
    ];
    return $months[$month] ?? 'BULAN';
}

/**
 * Menentukan path workbook bulanan pada folder `report/` dan nama sheet tanggal hari tersebut.
 * Contoh untuk 2026-12-14 (Kediri):
 *   file_name  = "LAPORAN PENJUALAN KLA COMPUTER KEDIRI DESEMBER 2026.xlsx"
 *   sheet_name = "14"
 */
function smrResolveTargetForDate(string $targetDate): array
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $targetDate, $m)) {
        throw new InvalidArgumentException('Format tanggal tidak valid (wajib YYYY-MM-DD).');
    }
    $year = (int)$m[1];
    $month = (int)$m[2];
    $day = (int)$m[3];
    if (!checkdate($month, $day, $year)) {
        throw new InvalidArgumentException('Tanggal tidak valid: ' . $targetDate);
    }

    $branchCfg = getBranchConfig();
    $fullNameUpper = strtoupper(trim((string)$branchCfg['full_name']));
    $monthUpper = smrMonthNameIdUpper($month);
    $expectedName = sprintf('LAPORAN PENJUALAN %s %s %04d.xlsx', $fullNameUpper, $monthUpper, $year);
    $reportDir = smrReportDirPath();

    // Cek case-insensitive bila file bulan berjalan sudah ada dengan variasi huruf besar/kecil
    $fileName = $expectedName;
    if (is_dir($reportDir)) {
        $items = @scandir($reportDir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                if (strcasecmp($item, $expectedName) === 0 && is_file($reportDir . DIRECTORY_SEPARATOR . $item)) {
                    $fileName = $item;
                    break;
                }
            }
        }
    }

    return [
        'date'       => sprintf('%04d-%02d-%02d', $year, $month, $day),
        'year'       => $year,
        'month'      => $month,
        'day'        => $day,
        'month_name' => $monthUpper,
        'sheet_name' => (string)$day, // Hanya angka tanggal tanpa nol depan: 1..31
        'file_name'  => $fileName,
        'file_path'  => $reportDir . DIRECTORY_SEPARATOR . $fileName,
    ];
}

// =========================================================================
// Pure-PHP ZIP Reader & Writer (menggunakan zlib bawaan PHP, tanpa ZipArchive)
// =========================================================================

/**
 * Membaca seluruh entry dari buffer biner ZIP/XLSX.
 * @return array<string, string> Map [entryName => rawUncompressedBytes]
 */
function smrZipReadAll(string $zipBytes): array
{
    $len = strlen($zipBytes);
    if ($len < 22 || substr($zipBytes, 0, 4) !== "PK\x03\x04") {
        throw new RuntimeException('File XLSX tidak valid (signature ZIP tidak ditemukan).');
    }

    // Cari End of Central Directory (EOCD: PK\x05\x06) dari belakang
    $searchStart = max(0, $len - 65557);
    $eocdPos = strrpos(substr($zipBytes, $searchStart), "PK\x05\x06");
    if ($eocdPos === false) {
        throw new RuntimeException('Struktur ZIP rusak (End of Central Directory tidak ditemukan).');
    }
    $eocdPos += $searchStart;

    $eocdData = unpack('Vsig/vdisk/vcdDisk/vcdCountDisk/vcdCountTotal/VcdSize/VcdOffset/vcommentLen', substr($zipBytes, $eocdPos, 22));
    if (!is_array($eocdData)) {
        throw new RuntimeException('Gagal membaca header EOCD ZIP.');
    }

    $cdOffset = (int)$eocdData['cdOffset'];
    $cdCount = (int)$eocdData['cdCountTotal'];

    $entries = [];
    $pos = $cdOffset;
    for ($i = 0; $i < $cdCount; $i++) {
        if ($pos + 46 > $len || substr($zipBytes, $pos, 4) !== "PK\x01\x02") {
            throw new RuntimeException('Central Directory ZIP tidak valid pada entry ke-' . $i);
        }
        $hdr = unpack(
            'Vsig/vverMade/vverNeed/vflags/vmethod/vmodTime/vmodDate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOffset',
            substr($zipBytes, $pos, 46)
        );
        $nameLen = (int)$hdr['nameLen'];
        $extraLen = (int)$hdr['extraLen'];
        $commentLen = (int)$hdr['commentLen'];
        $name = substr($zipBytes, $pos + 46, $nameLen);
        $pos += 46 + $nameLen + $extraLen + $commentLen;

        // Lewati entry direktori
        if (str_ends_with($name, '/')) {
            continue;
        }

        $localOffset = (int)$hdr['localOffset'];
        if ($localOffset + 30 > $len || substr($zipBytes, $localOffset, 4) !== "PK\x03\x04") {
            throw new RuntimeException('Local File Header ZIP tidak valid untuk: ' . $name);
        }
        $lhdr = unpack('Vsig/vver/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen', substr($zipBytes, $localOffset, 30));
        $dataStart = $localOffset + 30 + (int)$lhdr['nameLen'] + (int)$lhdr['extraLen'];
        $compSize = (int)$hdr['compSize'];
        $compData = substr($zipBytes, $dataStart, $compSize);

        $method = (int)$hdr['method'];
        if ($method === 0) {
            $rawData = $compData;
        } elseif ($method === 8) {
            $rawData = @gzinflate($compData);
            if ($rawData === false) {
                throw new RuntimeException('Gagal mendekompresi entry ZIP: ' . $name);
            }
        } else {
            throw new RuntimeException('Metode kompresi ZIP tidak didukung (' . $method . ') pada: ' . $name);
        }

        $entries[$name] = $rawData;
    }

    return $entries;
}

/**
 * Membangun buffer biner ZIP/XLSX yang 100% kompatibel dengan Excel & SheetJS.
 * @param array<string, string> $entries
 */
function smrZipWriteAll(array $entries): string
{
    $now = getdate();
    $dosTime = (($now['hours'] & 0x1F) << 11) | (($now['minutes'] & 0x3F) << 5) | ((int)floor($now['seconds'] / 2) & 0x1F);
    $dosDate = ((max(1980, (int)$now['year']) - 1980) << 9) | (($now['mon'] & 0x0F) << 5) | ($now['mday'] & 0x1F);

    $localParts = '';
    $centralDir = '';
    $count = 0;

    foreach ($entries as $name => $rawData) {
        $entryName = ltrim(str_replace('\\', '/', (string)$name), '/');
        if ($entryName === '') {
            continue;
        }
        $uncompSize = strlen($rawData);
        $crc = crc32($rawData) & 0xFFFFFFFF;

        $method = 0;
        $compData = $rawData;
        if ($uncompSize > 0 && function_exists('gzdeflate')) {
            $deflated = @gzdeflate($rawData, 6);
            if ($deflated !== false && strlen($deflated) < $uncompSize) {
                $method = 8;
                $compData = $deflated;
            }
        }

        $compSize = strlen($compData);
        $nameLen = strlen($entryName);
        $localOffset = strlen($localParts);
        $flags = 0x0800; // UTF-8 filename flag

        $localParts .= pack(
            'VvvvvvVVVvv',
            0x04034B50, // Local file header signature
            20,         // Version needed (2.0)
            $flags,
            $method,
            $dosTime,
            $dosDate,
            $crc,
            $compSize,
            $uncompSize,
            $nameLen,
            0           // Extra field length
        ) . $entryName . $compData;

        $centralDir .= pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014B50, // Central directory header signature
            20,         // Version made by
            20,         // Version needed
            $flags,
            $method,
            $dosTime,
            $dosDate,
            $crc,
            $compSize,
            $uncompSize,
            $nameLen,
            0,          // Extra field length
            0,          // Comment length
            0,          // Disk number start
            0,          // Internal file attributes
            0,          // External file attributes
            $localOffset
        ) . $entryName;

        $count++;
    }

    $cdOffset = strlen($localParts);
    $cdSize = strlen($centralDir);

    $eocd = pack(
        'VvvvvVVv',
        0x06054B50, // End of central directory signature
        0,          // Number of this disk
        0,          // Disk where CD starts
        $count,     // Entries on this disk
        $count,     // Total entries
        $cdSize,
        $cdOffset,
        0           // Comment length
    );

    return $localParts . $centralDir . $eocd;
}

// =========================================================================
// ERP Report Kasir Exporter (Finance -> Report Kasir -> Export Excel)
// =========================================================================

function smrExtractFormToken(string $html): ?string
{
    $meta = erpExtractCsrf($html);
    if ($meta !== null && $meta !== '') {
        return $meta;
    }
    if (preg_match('/name=["\']_token["\']\s+value=["\']([^"\']+)["\']/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/value=["\']([^"\']+)["\']\s+name=["\']_token["\']/i', $html, $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Mengunduh file Excel asli dari ERP:
 *   Finance -> Report Kasir -> Filter: Tanggal [targetDate], Cabang [kode_cabang],
 *   Status Penjualan [Offline = 1] -> Export Excel
 */
function smrExportReportKasirFromErp(string $targetDate): string
{
    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        throw new RuntimeException('Kredensial ERP belum dikonfigurasi pada config/config.local.php (ERP_USERNAME & ERP_PASSWORD).');
    }

    $baseUrl = $cfg['base_url'];
    $cookieFile = __DIR__ . '/../config/.erp_smr_cookie_' . getmypid() . '_' . mt_rand(1000, 9999) . '.tmp';

    try {
        // 1. Ambil halaman login & CSRF token
        $loginPage = erpCurlRequest($baseUrl . '/', $cookieFile);
        $csrf = smrExtractFormToken($loginPage['body']);
        if (!$csrf) {
            throw new RuntimeException('Gagal mengambil CSRF token dari halaman login ERP (HTTP ' . $loginPage['code'] . ').');
        }

        // 2. Login ke ERP
        $loginRes = erpCurlRequest(
            $baseUrl . '/auth/login',
            $cookieFile,
            [
                'username' => $cfg['username'],
                'password' => $cfg['password'],
            ],
            [
                'X-CSRF-TOKEN: ' . $csrf,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json, text/javascript, */*; q=0.01',
                'Referer: ' . $baseUrl . '/',
            ]
        );
        $loginJson = json_decode($loginRes['body'], true);
        if ($loginRes['code'] >= 400 || (is_array($loginJson) && isset($loginJson['status']) && !$loginJson['status'])) {
            $errMsg = is_array($loginJson) && !empty($loginJson['message'])
                ? (string)$loginJson['message']
                : ('HTTP ' . $loginRes['code']);
            throw new RuntimeException('Login ERP gagal: ' . $errMsg);
        }

        // 3. Buka halaman Finance -> Report Kasir untuk mendapatkan CSRF session terbaru
        $reportUrl = $baseUrl . '/finance/kasir/report';
        $reportPage = erpCurlRequest($reportUrl, $cookieFile, null, [
            'Referer: ' . $baseUrl . '/',
        ]);
        if ($reportPage['code'] !== 200) {
            throw new RuntimeException('Gagal membuka halaman Report Kasir ERP (HTTP ' . $reportPage['code'] . ').');
        }
        $reportCsrf = smrExtractFormToken($reportPage['body']) ?: $csrf;

        // 4. POST Export Excel Report Kasir (Filter: Tanggal, Cabang, Status Penjualan = Offline)
        $exportUrl = $baseUrl . '/finance/kasir/report/download-excel';
        $exportRes = erpCurlRequest(
            $exportUrl,
            $cookieFile,
            [
                '_token'           => $reportCsrf,
                'start'            => '0',
                'limit'            => '-1',
                'search'           => '',
                'cabang'           => $cfg['kode_cabang'],
                'tanggal_start'    => $targetDate,
                'tanggal_end'      => $targetDate,
                'status_penjualan' => SMR_STATUS_OFFLINE,
            ],
            [
                'X-CSRF-TOKEN: ' . $reportCsrf,
                'Referer: ' . $reportUrl,
                'Origin: ' . $baseUrl,
            ]
        );

        if ($exportRes['code'] !== 200) {
            throw new RuntimeException('Export Excel Report Kasir gagal (HTTP ' . $exportRes['code'] . ').');
        }

        $xlsxBytes = $exportRes['body'];
        if (strlen($xlsxBytes) < 256 || substr($xlsxBytes, 0, 4) !== "PK\x03\x04") {
            $snippet = trim(strip_tags(substr($xlsxBytes, 0, 220)));
            throw new RuntimeException('Respons ERP bukan file Excel (.xlsx) yang valid: ' . ($snippet !== '' ? $snippet : 'kosong'));
        }

        return $xlsxBytes;
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}

// =========================================================================
// XLSX Multi-Sheet Merger (Preserves SharedStrings, Styles, Merged Cells)
// =========================================================================

function smrLoadXml(string $xml, bool $preserveWhiteSpace = true): DOMDocument
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->preserveWhiteSpace = $preserveWhiteSpace;
    $dom->formatOutput = false;
    $prev = libxml_use_internal_errors(true);
    $ok = $dom->loadXML($xml);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) {
        throw new RuntimeException('Gagal mem-parsing XML di dalam file XLSX.');
    }
    return $dom;
}

function smrDirectChildByLocalName(DOMElement $parent, string $localName): ?DOMElement
{
    foreach ($parent->childNodes as $child) {
        if ($child instanceof DOMElement && $child->localName === $localName) {
            return $child;
        }
    }
    return null;
}

function smrDirectChildrenByLocalName(DOMElement $parent, string $localName): array
{
    $out = [];
    foreach ($parent->childNodes as $child) {
        if ($child instanceof DOMElement && $child->localName === $localName) {
            $out[] = $child;
        }
    }
    return $out;
}

function smrFirstWorksheetEntryPath(array $entries): string
{
    if (isset($entries['xl/workbook.xml']) && isset($entries['xl/_rels/workbook.xml.rels'])) {
        $wbDom = smrLoadXml($entries['xl/workbook.xml']);
        $relsDom = smrLoadXml($entries['xl/_rels/workbook.xml.rels']);
        $ridToTarget = [];
        foreach ($relsDom->getElementsByTagName('Relationship') as $rel) {
            if ($rel instanceof DOMElement) {
                $ridToTarget[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
            }
        }
        foreach ($wbDom->getElementsByTagName('sheet') as $sheet) {
            if ($sheet instanceof DOMElement) {
                $rid = $sheet->getAttributeNS(SMR_NS_REL, 'id') ?: $sheet->getAttribute('r:id');
                if ($rid !== '' && isset($ridToTarget[$rid])) {
                    $target = ltrim($ridToTarget[$rid], '/');
                    if (!str_starts_with($target, 'xl/')) {
                        $target = 'xl/' . $target;
                    }
                    if (isset($entries[$target])) {
                        return $target;
                    }
                }
            }
        }
    }

    if (isset($entries['xl/worksheets/sheet1.xml'])) {
        return 'xl/worksheets/sheet1.xml';
    }
    foreach (array_keys($entries) as $k) {
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $k)) {
            return $k;
        }
    }
    throw new RuntimeException('Worksheet sumber tidak ditemukan di dalam file export ERP.');
}

function smrNodeSignature(DOMElement $el): string
{
    $parts = [$el->localName];
    if ($el->hasAttributes()) {
        $attrs = [];
        foreach ($el->attributes as $attr) {
            $attrs[$attr->name] = $attr->value;
        }
        ksort($attrs);
        foreach ($attrs as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
    }
    $childSigs = [];
    foreach ($el->childNodes as $ch) {
        if ($ch instanceof DOMElement) {
            $childSigs[] = smrNodeSignature($ch);
        } elseif ($ch instanceof DOMText && trim($ch->wholeText) !== '') {
            $childSigs[] = '#T:' . $ch->wholeText;
        }
    }
    return implode('|', $parts) . '{' . implode(',', $childSigs) . '}';
}

function smrFontSignature(DOMElement $font): string
{
    $b = '0';
    $i = '0';
    $strike = '0';
    $u = 'none';
    $sz = '11';
    $color = '';
    $name = '';
    $family = '';

    foreach ($font->childNodes as $ch) {
        if (!($ch instanceof DOMElement)) {
            continue;
        }
        $val = $ch->hasAttribute('val') ? strtolower($ch->getAttribute('val')) : '1';
        switch ($ch->localName) {
            case 'b':
                $b = ($val === '0' || $val === 'false') ? '0' : '1';
                break;
            case 'i':
                $i = ($val === '0' || $val === 'false') ? '0' : '1';
                break;
            case 'strike':
                $strike = ($val === '0' || $val === 'false') ? '0' : '1';
                break;
            case 'u':
                $u = ($val === 'none' || $val === '0' || $val === 'false') ? 'none' : $val;
                break;
            case 'sz':
                $sz = $ch->getAttribute('val');
                break;
            case 'color':
                $color = strtoupper($ch->getAttribute('rgb') ?: ('T:' . $ch->getAttribute('theme') . ':' . $ch->getAttribute('tint')));
                break;
            case 'name':
                $name = strtolower($ch->getAttribute('val'));
                break;
            case 'family':
                $family = $ch->getAttribute('val');
                break;
        }
    }

    return "b=$b;i=$i;s=$strike;u=$u;sz=$sz;c=$color;n=$name;f=$family";
}

function smrFillSignature(DOMElement $fill): string
{
    $pf = smrDirectChildByLocalName($fill, 'patternFill');
    if (!$pf) {
        return smrNodeSignature($fill);
    }
    $pt = strtolower($pf->getAttribute('patternType'));
    $fg = '';
    $bg = '';
    $fgEl = smrDirectChildByLocalName($pf, 'fgColor');
    if ($fgEl) {
        $fg = strtoupper($fgEl->getAttribute('rgb') ?: ('T:' . $fgEl->getAttribute('theme')));
    }
    $bgEl = smrDirectChildByLocalName($pf, 'bgColor');
    if ($bgEl) {
        $bg = strtoupper($bgEl->getAttribute('rgb') ?: ('T:' . $bgEl->getAttribute('theme')));
    }
    return "pt=$pt;fg=$fg;bg=$bg";
}

function smrBorderSignature(DOMElement $border): string
{
    $sides = ['left', 'right', 'top', 'bottom', 'diagonal'];
    $parts = [];
    foreach ($sides as $side) {
        $el = smrDirectChildByLocalName($border, $side);
        if (!$el) {
            $parts[] = $side . ':';
            continue;
        }
        $st = strtolower($el->getAttribute('style'));
        $colEl = smrDirectChildByLocalName($el, 'color');
        $col = $colEl ? strtoupper($colEl->getAttribute('rgb') ?: $colEl->getAttribute('indexed')) : '';
        $parts[] = "$side:$st:$col";
    }
    return implode('|', $parts);
}

function smrXfSignature(DOMElement $xf): string
{
    $numFmtId = (int)($xf->getAttribute('numFmtId') ?: 0);
    $fontId = (int)($xf->getAttribute('fontId') ?: 0);
    $fillId = (int)($xf->getAttribute('fillId') ?: 0);
    $borderId = (int)($xf->getAttribute('borderId') ?: 0);

    $al = smrDirectChildByLocalName($xf, 'alignment');
    $h = $al ? strtolower($al->getAttribute('horizontal')) : '';
    $v = $al ? strtolower($al->getAttribute('vertical')) : '';
    if ($v === 'bottom') {
        $v = ''; // default Excel alignment vertical adalah bottom
    }
    $wrap = ($al && in_array(strtolower($al->getAttribute('wrapText')), ['1', 'true'], true)) ? '1' : '0';

    return "nf=$numFmtId;f=$fontId;fl=$fillId;b=$borderId;h=$h;v=$v;w=$wrap";
}

/**
 * Menggabungkan sharedStrings dari workbook sumber ke workbook target.
 * @return array{xml: string, map: array<int, int>}
 */
function smrMergeSharedStrings(?string $targetXml, ?string $sourceXml): array
{
    if ($targetXml !== null && trim($targetXml) !== '') {
        $tgtDom = smrLoadXml($targetXml, true);
        $tgtRoot = $tgtDom->documentElement;
    } else {
        $tgtDom = new DOMDocument('1.0', 'UTF-8');
        $tgtDom->preserveWhiteSpace = true;
        $tgtDom->formatOutput = false;
        $tgtRoot = $tgtDom->createElementNS(SMR_NS_MAIN, 'sst');
        $tgtRoot->setAttribute('count', '0');
        $tgtRoot->setAttribute('uniqueCount', '0');
        $tgtDom->appendChild($tgtRoot);
    }

    $existing = [];
    $idx = 0;
    foreach (smrDirectChildrenByLocalName($tgtRoot, 'si') as $si) {
        $key = $tgtDom->saveXML($si);
        if ($key !== false && !isset($existing[$key])) {
            $existing[$key] = $idx;
        }
        $idx++;
    }

    $map = [];
    if ($sourceXml !== null && trim($sourceXml) !== '') {
        $srcDom = smrLoadXml($sourceXml, true);
        $srcRoot = $srcDom->documentElement;
        if ($srcRoot instanceof DOMElement) {
            $srcIdx = 0;
            foreach (smrDirectChildrenByLocalName($srcRoot, 'si') as $srcSi) {
                $imported = $tgtDom->importNode($srcSi, true);
                $key = $tgtDom->saveXML($imported);
                if ($key !== false && isset($existing[$key])) {
                    $map[$srcIdx] = $existing[$key];
                } else {
                    $tgtRoot->appendChild($imported);
                    $map[$srcIdx] = $idx;
                    if ($key !== false) {
                        $existing[$key] = $idx;
                    }
                    $idx++;
                }
                $srcIdx++;
            }
        }
    }

    $prevCount = (int)($tgtRoot->getAttribute('count') ?: 0);
    $tgtRoot->setAttribute('uniqueCount', (string)$idx);
    $tgtRoot->setAttribute('count', (string)max($prevCount, $idx));

    return [
        'xml' => (string)$tgtDom->saveXML(),
        'map' => $map,
    ];
}

/**
 * Menggabungkan styles.xml (numFmts, fonts, fills, borders, cellXfs)
 * dan mengembalikan map [srcStyleIndex => targetStyleIndex].
 * @return array{xml: string, map: array<int, int>}
 */
function smrMergeStyles(string $targetStylesXml, ?string $sourceStylesXml): array
{
    if ($sourceStylesXml === null || trim($sourceStylesXml) === '') {
        return ['xml' => $targetStylesXml, 'map' => []];
    }

    $tgtDom = smrLoadXml($targetStylesXml, true);
    $srcDom = smrLoadXml($sourceStylesXml, true);
    $tgtRoot = $tgtDom->documentElement;
    $srcRoot = $srcDom->documentElement;

    if (!($tgtRoot instanceof DOMElement) || !($srcRoot instanceof DOMElement)) {
        return ['xml' => $targetStylesXml, 'map' => []];
    }

    // 1. Custom numFmts
    $numFmtMap = [];
    $tgtNumFmts = smrDirectChildByLocalName($tgtRoot, 'numFmts');
    $srcNumFmts = smrDirectChildByLocalName($srcRoot, 'numFmts');
    $tgtNumFmtByCode = [];
    $maxNumFmtId = 163;
    if ($tgtNumFmts) {
        foreach (smrDirectChildrenByLocalName($tgtNumFmts, 'numFmt') as $nf) {
            $id = (int)$nf->getAttribute('numFmtId');
            $code = $nf->getAttribute('formatCode');
            $tgtNumFmtByCode[$code] = $id;
            if ($id > $maxNumFmtId) {
                $maxNumFmtId = $id;
            }
        }
    }
    if ($srcNumFmts) {
        foreach (smrDirectChildrenByLocalName($srcNumFmts, 'numFmt') as $snf) {
            $srcId = (int)$snf->getAttribute('numFmtId');
            $code = $snf->getAttribute('formatCode');
            if (isset($tgtNumFmtByCode[$code])) {
                $numFmtMap[$srcId] = $tgtNumFmtByCode[$code];
            } else {
                if (!$tgtNumFmts) {
                    $tgtNumFmts = $tgtDom->createElementNS(SMR_NS_MAIN, 'numFmts');
                    $tgtRoot->insertBefore($tgtNumFmts, $tgtRoot->firstChild);
                }
                $newId = ++$maxNumFmtId;
                $newEl = $tgtDom->createElementNS(SMR_NS_MAIN, 'numFmt');
                $newEl->setAttribute('numFmtId', (string)$newId);
                $newEl->setAttribute('formatCode', $code);
                $tgtNumFmts->appendChild($newEl);
                $tgtNumFmtByCode[$code] = $newId;
                $numFmtMap[$srcId] = $newId;
            }
        }
        if ($tgtNumFmts) {
            $tgtNumFmts->setAttribute('count', (string)count(smrDirectChildrenByLocalName($tgtNumFmts, 'numFmt')));
        }
    }

    // Helper merge untuk fonts, fills, borders
    $mergeTable = static function (string $containerTag, string $itemTag, callable $sigFn) use ($tgtDom, $tgtRoot, $srcRoot): array {
        $tgtCont = smrDirectChildByLocalName($tgtRoot, $containerTag);
        $srcCont = smrDirectChildByLocalName($srcRoot, $containerTag);
        $map = [];
        if (!$tgtCont || !$srcCont) {
            return $map;
        }
        $existing = [];
        $idx = 0;
        foreach (smrDirectChildrenByLocalName($tgtCont, $itemTag) as $item) {
            $sig = $sigFn($item);
            if (!isset($existing[$sig])) {
                $existing[$sig] = $idx;
            }
            $idx++;
        }
        $sIdx = 0;
        foreach (smrDirectChildrenByLocalName($srcCont, $itemTag) as $sItem) {
            $sig = $sigFn($sItem);
            if (isset($existing[$sig])) {
                $map[$sIdx] = $existing[$sig];
            } else {
                $imported = $tgtDom->importNode($sItem, true);
                $tgtCont->appendChild($imported);
                $map[$sIdx] = $idx;
                $existing[$sig] = $idx;
                $idx++;
            }
            $sIdx++;
        }
        $tgtCont->setAttribute('count', (string)$idx);
        return $map;
    };

    $fontMap = $mergeTable('fonts', 'font', 'smrFontSignature');
    $fillMap = $mergeTable('fills', 'fill', 'smrFillSignature');
    $borderMap = $mergeTable('borders', 'border', 'smrBorderSignature');

    // 2. cellXfs
    $tgtCellXfs = smrDirectChildByLocalName($tgtRoot, 'cellXfs');
    $srcCellXfs = smrDirectChildByLocalName($srcRoot, 'cellXfs');
    $styleMap = [];

    if ($tgtCellXfs && $srcCellXfs) {
        $existingXfs = [];
        $tgtIdx = 0;
        foreach (smrDirectChildrenByLocalName($tgtCellXfs, 'xf') as $txf) {
            $sig = smrXfSignature($txf);
            if (!isset($existingXfs[$sig])) {
                $existingXfs[$sig] = $tgtIdx;
            }
            $tgtIdx++;
        }

        $srcIdx = 0;
        foreach (smrDirectChildrenByLocalName($srcCellXfs, 'xf') as $sxf) {
            $cloned = $tgtDom->importNode($sxf, true);
            if ($cloned instanceof DOMElement) {
                $nfId = (int)($cloned->getAttribute('numFmtId') ?: 0);
                if (isset($numFmtMap[$nfId])) {
                    $cloned->setAttribute('numFmtId', (string)$numFmtMap[$nfId]);
                }
                $fId = (int)($cloned->getAttribute('fontId') ?: 0);
                if (isset($fontMap[$fId])) {
                    $cloned->setAttribute('fontId', (string)$fontMap[$fId]);
                }
                $flId = (int)($cloned->getAttribute('fillId') ?: 0);
                if (isset($fillMap[$flId])) {
                    $cloned->setAttribute('fillId', (string)$fillMap[$flId]);
                }
                $bId = (int)($cloned->getAttribute('borderId') ?: 0);
                if (isset($borderMap[$bId])) {
                    $cloned->setAttribute('borderId', (string)$borderMap[$bId]);
                }

                $sig = smrXfSignature($cloned);
                if (isset($existingXfs[$sig])) {
                    $styleMap[$srcIdx] = $existingXfs[$sig];
                } else {
                    $tgtCellXfs->appendChild($cloned);
                    $styleMap[$srcIdx] = $tgtIdx;
                    $existingXfs[$sig] = $tgtIdx;
                    $tgtIdx++;
                }
            }
            $srcIdx++;
        }

        $tgtCellXfs->setAttribute('count', (string)$tgtIdx);
    }

    return [
        'xml' => (string)$tgtDom->saveXML(),
        'map' => $styleMap,
    ];
}

/**
 * Mengubah index sharedStrings & styles pada worksheet sumber agar cocok dengan workbook target.
 * @return array{xml: string, data_rows: int}
 */
function smrTransformWorksheetXml(string $sheetXml, array $ssMap, array $styleMap): array
{
    $dom = smrLoadXml($sheetXml, true);
    $root = $dom->documentElement;
    if (!($root instanceof DOMElement)) {
        throw new RuntimeException('XML worksheet sumber tidak valid.');
    }

    // Bersihkan tabSelected dari sheetView agar tidak konflik dengan sheet lain di workbook
    $sheetViews = smrDirectChildByLocalName($root, 'sheetViews');
    if ($sheetViews) {
        foreach (smrDirectChildrenByLocalName($sheetViews, 'sheetView') as $sv) {
            if ($sv->hasAttribute('tabSelected')) {
                $sv->removeAttribute('tabSelected');
            }
        }
    }

    // Hapus referensi relasi eksternal yang tidak disalin (defensif)
    foreach (['hyperlinks', 'drawing', 'legacyDrawing', 'tableParts'] as $stripTag) {
        $node = smrDirectChildByLocalName($root, $stripTag);
        if ($node) {
            $root->removeChild($node);
        }
    }

    $dataRows = 0;
    $sheetData = smrDirectChildByLocalName($root, 'sheetData');
    if ($sheetData) {
        foreach (smrDirectChildrenByLocalName($sheetData, 'row') as $row) {
            $rowNum = (int)$row->getAttribute('r');
            $hasValue = false;
            foreach (smrDirectChildrenByLocalName($row, 'c') as $cell) {
                if ($cell->hasAttribute('s')) {
                    $oldS = (int)$cell->getAttribute('s');
                    if (isset($styleMap[$oldS])) {
                        $cell->setAttribute('s', (string)$styleMap[$oldS]);
                    }
                }
                if ($cell->getAttribute('t') === 's') {
                    $vNode = smrDirectChildByLocalName($cell, 'v');
                    if ($vNode) {
                        $oldIdx = (int)trim((string)$vNode->nodeValue);
                        if (isset($ssMap[$oldIdx])) {
                            $vNode->nodeValue = (string)$ssMap[$oldIdx];
                        }
                        $hasValue = true;
                    }
                } else {
                    $vNode = smrDirectChildByLocalName($cell, 'v');
                    if ($vNode && trim((string)$vNode->nodeValue) !== '') {
                        $hasValue = true;
                    }
                }
            }
            if ($hasValue && $rowNum >= 3) {
                $dataRows++;
            }
        }
    }

    return [
        'xml'       => (string)$dom->saveXML(),
        'data_rows' => $dataRows,
    ];
}

function smrUpdateSheetTabSelected(string $sheetXml, bool $selected): string
{
    $dom = smrLoadXml($sheetXml, true);
    $root = $dom->documentElement;
    if (!($root instanceof DOMElement)) {
        return $sheetXml;
    }
    $sheetViews = smrDirectChildByLocalName($root, 'sheetViews');
    if ($sheetViews) {
        foreach (smrDirectChildrenByLocalName($sheetViews, 'sheetView') as $sv) {
            if ($selected) {
                $sv->setAttribute('tabSelected', '1');
            } elseif ($sv->hasAttribute('tabSelected')) {
                $sv->removeAttribute('tabSelected');
            }
        }
    }
    return (string)$dom->saveXML();
}

function smrUpdateAppPropsXml(string $appXml, array $sheetNames): string
{
    $dom = smrLoadXml($appXml, true);
    $root = $dom->documentElement;
    if (!($root instanceof DOMElement)) {
        return $appXml;
    }

    $count = count($sheetNames);

    // Update <HeadingPairs> -> Worksheets count
    $hp = smrDirectChildByLocalName($root, 'HeadingPairs');
    if ($hp) {
        $i4Nodes = $hp->getElementsByTagNameNS(SMR_NS_VT, 'i4');
        if ($i4Nodes->length > 0) {
            $i4Nodes->item(0)->nodeValue = (string)$count;
        }
    }

    // Update <TitlesOfParts>
    $top = smrDirectChildByLocalName($root, 'TitlesOfParts');
    if ($top) {
        while ($top->firstChild) {
            $top->removeChild($top->firstChild);
        }
        $vec = $dom->createElementNS(SMR_NS_VT, 'vt:vector');
        $vec->setAttribute('size', (string)$count);
        $vec->setAttribute('baseType', 'lpstr');
        foreach ($sheetNames as $name) {
            $lp = $dom->createElementNS(SMR_NS_VT, 'vt:lpstr');
            $lp->appendChild($dom->createTextNode((string)$name));
            $vec->appendChild($lp);
        }
        $top->appendChild($vec);
    }

    return (string)$dom->saveXML();
}

function smrWriteFileAtomic(string $targetPath, string $bytes): void
{
    $dir = dirname($targetPath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    // Gunakan awalan titik agar tidak muncul di API list saat proses penulisan
    $tmpPath = $dir . DIRECTORY_SEPARATOR . '.smr_write_' . getmypid() . '_' . mt_rand(10000, 99999) . '.tmp';
    if (@file_put_contents($tmpPath, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('Gagal menulis file sementara workbook di folder report/.');
    }
    if (!@rename($tmpPath, $targetPath)) {
        // Fallback di Windows bila file tujuan sedang dibuka sejenak
        if (!@copy($tmpPath, $targetPath)) {
            @unlink($tmpPath);
            throw new RuntimeException('Gagal menyimpan workbook ke: ' . basename($targetPath));
        }
        @unlink($tmpPath);
    }
}

/**
 * Menggabungkan atau memperbarui sheet `$sheetName` (mis. "14") pada workbook `$targetPath`
 * menggunakan file Excel export ERP `$sourceXlsxBytes`.
 */
function smrMergeSheetIntoWorkbook(string $targetPath, string $sourceXlsxBytes, string $sheetName): array
{
    $srcEntries = smrZipReadAll($sourceXlsxBytes);
    $srcSheetPath = smrFirstWorksheetEntryPath($srcEntries);

    // KASUS 1: Workbook bulan berjalan belum ada -> buat file baru dari export ERP & ubah nama sheet
    if (!is_file($targetPath)) {
        $wbDom = smrLoadXml($srcEntries['xl/workbook.xml'], true);
        $sheetsNode = smrDirectChildByLocalName($wbDom->documentElement, 'sheets');
        if ($sheetsNode) {
            foreach (smrDirectChildrenByLocalName($sheetsNode, 'sheet') as $sh) {
                $sh->setAttribute('name', $sheetName);
                break;
            }
        }
        $srcEntries['xl/workbook.xml'] = (string)$wbDom->saveXML();

        if (isset($srcEntries['docProps/app.xml'])) {
            $srcEntries['docProps/app.xml'] = smrUpdateAppPropsXml($srcEntries['docProps/app.xml'], [$sheetName]);
        }

        // Hitung baris data pada worksheet baru
        $counted = smrTransformWorksheetXml($srcEntries[$srcSheetPath], [], []);
        $srcEntries[$srcSheetPath] = smrUpdateSheetTabSelected($counted['xml'], true);

        $newBytes = smrZipWriteAll($srcEntries);
        smrWriteFileAtomic($targetPath, $newBytes);

        return [
            'action'       => 'created',
            'sheet_name'   => $sheetName,
            'total_sheets' => 1,
            'sheet_names'  => [$sheetName],
            'data_rows'    => $counted['data_rows'],
            'file_size'    => strlen($newBytes),
        ];
    }

    // KASUS 2: Workbook bulan berjalan sudah ada -> gabungkan sharedStrings, styles, dan sheet
    $tgtRaw = @file_get_contents($targetPath);
    if ($tgtRaw === false) {
        throw new RuntimeException('Gagal membaca workbook yang sudah ada: ' . basename($targetPath));
    }
    $tgtEntries = smrZipReadAll($tgtRaw);

    if (!isset($tgtEntries['xl/workbook.xml']) || !isset($tgtEntries['xl/_rels/workbook.xml.rels'])) {
        throw new RuntimeException('Struktur workbook tujuan tidak valid (workbook.xml tidak ditemukan).');
    }

    // 1. Merge sharedStrings
    $hadTargetSharedStrings = isset($tgtEntries['xl/sharedStrings.xml']);
    $ssMerged = smrMergeSharedStrings(
        $tgtEntries['xl/sharedStrings.xml'] ?? null,
        $srcEntries['xl/sharedStrings.xml'] ?? null
    );
    $tgtEntries['xl/sharedStrings.xml'] = $ssMerged['xml'];

    // 2. Merge styles
    $styleMap = [];
    if (isset($tgtEntries['xl/styles.xml'])) {
        $stMerged = smrMergeStyles($tgtEntries['xl/styles.xml'], $srcEntries['xl/styles.xml'] ?? null);
        $tgtEntries['xl/styles.xml'] = $stMerged['xml'];
        $styleMap = $stMerged['map'];
    }

    // 3. Transform source worksheet XML
    $transformed = smrTransformWorksheetXml($srcEntries[$srcSheetPath], $ssMerged['map'], $styleMap);

    // 4. Parse workbook.xml & workbook.xml.rels target
    $wbDom = smrLoadXml($tgtEntries['xl/workbook.xml'], true);
    $wbRoot = $wbDom->documentElement;
    $sheetsNode = smrDirectChildByLocalName($wbRoot, 'sheets');
    if (!$sheetsNode) {
        throw new RuntimeException('Elemen <sheets> tidak ditemukan pada workbook tujuan.');
    }

    $relsDom = smrLoadXml($tgtEntries['xl/_rels/workbook.xml.rels'], true);
    $relsRoot = $relsDom->documentElement;

    $ridToTarget = [];
    $maxRId = 0;
    $hasSharedStringsRel = false;
    foreach (smrDirectChildrenByLocalName($relsRoot, 'Relationship') as $rel) {
        $id = $rel->getAttribute('Id');
        $target = $rel->getAttribute('Target');
        $type = $rel->getAttribute('Type');
        $ridToTarget[$id] = $target;
        if (preg_match('/^rId(\d+)$/i', $id, $rm)) {
            $maxRId = max($maxRId, (int)$rm[1]);
        }
        if ($type === SMR_REL_TYPE_SHARED_STRINGS) {
            $hasSharedStringsRel = true;
        }
    }

    // Pastikan sharedStrings terdaftar di rels & Content_Types bila workbook awal belum memilikinya
    if (!$hadTargetSharedStrings && !$hasSharedStringsRel) {
        $ssRId = 'rId' . (++$maxRId);
        $ssRel = $relsDom->createElementNS(SMR_NS_PKG_REL, 'Relationship');
        $ssRel->setAttribute('Id', $ssRId);
        $ssRel->setAttribute('Type', SMR_REL_TYPE_SHARED_STRINGS);
        $ssRel->setAttribute('Target', 'sharedStrings.xml');
        $relsRoot->appendChild($ssRel);
    }

    // Cek apakah sheet dengan nama tanggal tersebut sudah ada
    $existingSheetEl = null;
    $existingSheetPartPath = null;
    $maxSheetId = 0;
    foreach (smrDirectChildrenByLocalName($sheetsNode, 'sheet') as $sh) {
        $sid = (int)$sh->getAttribute('sheetId');
        if ($sid > $maxSheetId) {
            $maxSheetId = $sid;
        }
        if (strcasecmp(trim($sh->getAttribute('name')), $sheetName) === 0) {
            $existingSheetEl = $sh;
            $rid = $sh->getAttributeNS(SMR_NS_REL, 'id') ?: $sh->getAttribute('r:id');
            if ($rid !== '' && isset($ridToTarget[$rid])) {
                $t = ltrim($ridToTarget[$rid], '/');
                $existingSheetPartPath = str_starts_with($t, 'xl/') ? $t : ('xl/' . $t);
            }
        }
    }

    $action = 'updated';
    $targetPartPath = $existingSheetPartPath;

    if ($existingSheetEl !== null && $existingSheetPartPath !== null) {
        // Perbarui sheet yang sudah ada pada tanggal yang sama
        $tgtEntries[$existingSheetPartPath] = $transformed['xml'];
        $action = 'updated';
    } else {
        // Tambahkan sheet baru dengan urutan numerik tanggal (1, 2, ..., 13, 14, ...)
        $maxSheetFileNum = 0;
        foreach (array_keys($tgtEntries) as $entryName) {
            if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#i', $entryName, $sm)) {
                $maxSheetFileNum = max($maxSheetFileNum, (int)$sm[1]);
            }
        }
        $newSheetFileNum = $maxSheetFileNum + 1;
        $newSheetRelTarget = 'worksheets/sheet' . $newSheetFileNum . '.xml';
        $targetPartPath = 'xl/' . $newSheetRelTarget;
        $newRId = 'rId' . (++$maxRId);
        $newSheetId = $maxSheetId + 1;

        $tgtEntries[$targetPartPath] = $transformed['xml'];

        // Tambahkan Relationship
        $newRel = $relsDom->createElementNS(SMR_NS_PKG_REL, 'Relationship');
        $newRel->setAttribute('Id', $newRId);
        $newRel->setAttribute('Type', SMR_REL_TYPE_WORKSHEET);
        $newRel->setAttribute('Target', $newSheetRelTarget);
        $relsRoot->appendChild($newRel);

        // Buat elemen <sheet> baru & sisipkan pada posisi urutan tanggal yang tepat
        $newSheetEl = $wbDom->createElementNS(SMR_NS_MAIN, 'sheet');
        $newSheetEl->setAttribute('name', $sheetName);
        $newSheetEl->setAttribute('sheetId', (string)$newSheetId);
        $newSheetEl->setAttributeNS(SMR_NS_REL, 'r:id', $newRId);

        $insertBeforeNode = null;
        if (ctype_digit($sheetName)) {
            $newDay = (int)$sheetName;
            foreach (smrDirectChildrenByLocalName($sheetsNode, 'sheet') as $sh) {
                $existingName = trim($sh->getAttribute('name'));
                if (ctype_digit($existingName) && (int)$existingName > $newDay) {
                    $insertBeforeNode = $sh;
                    break;
                }
            }
        }
        if ($insertBeforeNode !== null) {
            $sheetsNode->insertBefore($newSheetEl, $insertBeforeNode);
        } else {
            $sheetsNode->appendChild($newSheetEl);
        }

        // Daftarkan Override di [Content_Types].xml
        if (isset($tgtEntries['[Content_Types].xml'])) {
            $ctDom = smrLoadXml($tgtEntries['[Content_Types].xml'], true);
            $ctRoot = $ctDom->documentElement;
            $partName = '/' . $targetPartPath;
            $existsOverride = false;
            $existsSsOverride = false;
            foreach (smrDirectChildrenByLocalName($ctRoot, 'Override') as $ov) {
                $pn = $ov->getAttribute('PartName');
                if ($pn === $partName) {
                    $existsOverride = true;
                }
                if ($pn === '/xl/sharedStrings.xml') {
                    $existsSsOverride = true;
                }
            }
            if (!$existsOverride) {
                $ovEl = $ctDom->createElementNS(SMR_NS_CT, 'Override');
                $ovEl->setAttribute('PartName', $partName);
                $ovEl->setAttribute('ContentType', SMR_CT_WORKSHEET);
                $ctRoot->appendChild($ovEl);
            }
            if (!$hadTargetSharedStrings && !$existsSsOverride) {
                $ssOv = $ctDom->createElementNS(SMR_NS_CT, 'Override');
                $ssOv->setAttribute('PartName', '/xl/sharedStrings.xml');
                $ssOv->setAttribute('ContentType', SMR_CT_SHARED_STRINGS);
                $ctRoot->appendChild($ssOv);
            }
            $tgtEntries['[Content_Types].xml'] = (string)$ctDom->saveXML();
        }

        $action = 'added';
    }

    // 5. Kumpulkan urutan nama sheet final & arahkan activeTab ke sheet yang baru disinkronkan
    $allSheetNames = [];
    $syncedTabIdx = 0;
    $allSheetElements = smrDirectChildrenByLocalName($sheetsNode, 'sheet');
    foreach ($allSheetElements as $idx => $sh) {
        $nm = $sh->getAttribute('name');
        $allSheetNames[] = $nm;
        if (strcasecmp(trim($nm), $sheetName) === 0) {
            $syncedTabIdx = $idx;
        }
    }

    $bookViews = smrDirectChildByLocalName($wbRoot, 'bookViews');
    if ($bookViews) {
        $wbView = smrDirectChildByLocalName($bookViews, 'workbookView');
        if ($wbView) {
            $wbView->setAttribute('activeTab', (string)$syncedTabIdx);
        }
    }

    // Pastikan hanya sheet yang aktif yang memiliki tabSelected="1"
    foreach (array_keys($tgtEntries) as $entryKey) {
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $entryKey)) {
            $isTarget = ($entryKey === $targetPartPath);
            $tgtEntries[$entryKey] = smrUpdateSheetTabSelected($tgtEntries[$entryKey], $isTarget);
        }
    }

    $tgtEntries['xl/workbook.xml'] = (string)$wbDom->saveXML();
    $tgtEntries['xl/_rels/workbook.xml.rels'] = (string)$relsDom->saveXML();

    if (isset($tgtEntries['docProps/app.xml'])) {
        $tgtEntries['docProps/app.xml'] = smrUpdateAppPropsXml($tgtEntries['docProps/app.xml'], $allSheetNames);
    }

    // 6. Simpan workbook baru secara atomik
    $newBytes = smrZipWriteAll($tgtEntries);
    smrWriteFileAtomic($targetPath, $newBytes);

    return [
        'action'       => $action,
        'sheet_name'   => $sheetName,
        'total_sheets' => count($allSheetNames),
        'sheet_names'  => $allSheetNames,
        'data_rows'    => $transformed['data_rows'],
        'file_size'    => strlen($newBytes),
    ];
}

// =========================================================================
// Orchestrator Sinkronisasi Harian & Penjadwalan Otomatis 22:00 WIB
// =========================================================================

/**
 * Menjalankan sinkronisasi Report Kasir (Offline) untuk tanggal tertentu ke workbook bulanan.
 *
 * @param string|null $targetDate Format YYYY-MM-DD (default: hari ini WIB)
 * @param array       $opts       ['trigger' => 'auto_2200'|'cron'|'manual']
 */
function smrSyncReportKasirForDate(?string $targetDate = null, array $opts = []): array
{
    $date = ($targetDate !== null && trim($targetDate) !== '') ? trim($targetDate) : date('Y-m-d');
    $trigger = (string)($opts['trigger'] ?? 'manual');
    $target = smrResolveTargetForDate($date);
    $erpCfg = getErpConfig();

    try {
        $xlsxBytes = smrExportReportKasirFromErp($target['date']);
        $mergeRes = smrMergeSheetIntoWorkbook($target['file_path'], $xlsxBytes, $target['sheet_name']);

        $nowStr = date('Y-m-d H:i:s');
        $state = smrReadAutoSyncState();

        // Hanya perbarui last_synced_date bila yang disinkronkan adalah hari ini atau lebih baru,
        // agar sync manual tanggal lama tidak menimpa status auto-sync hari ini.
        $prevSyncedDate = (string)($state['last_synced_date'] ?? '');
        if ($target['date'] >= $prevSyncedDate || $trigger !== 'manual') {
            $state['last_synced_date'] = $target['date'];
        }
        $state['last_synced_at'] = $nowStr;
        $state['last_trigger'] = $trigger;
        $state['last_file'] = $target['file_name'];
        $state['last_sheet'] = $target['sheet_name'];
        $state['last_action'] = $mergeRes['action'];
        $state['last_total_sheets'] = $mergeRes['total_sheets'];
        $state['last_data_rows'] = $mergeRes['data_rows'];
        $state['last_error'] = null;
        $state['last_error_at'] = null;
        smrWriteAutoSyncState($state);

        return [
            'success'      => true,
            'date'         => $target['date'],
            'file_name'    => $target['file_name'],
            'file_path'    => $target['file_path'],
            'sheet_name'   => $target['sheet_name'],
            'action'       => $mergeRes['action'],
            'total_sheets' => $mergeRes['total_sheets'],
            'sheet_names'  => $mergeRes['sheet_names'],
            'data_rows'    => $mergeRes['data_rows'],
            'file_size'    => $mergeRes['file_size'],
            'kode_cabang'  => $erpCfg['kode_cabang'],
            'synced_at'    => $nowStr,
            'trigger'      => $trigger,
        ];
    } catch (Throwable $e) {
        $state = smrReadAutoSyncState();
        $state['last_error'] = $e->getMessage();
        $state['last_error_at'] = date('Y-m-d H:i:s');
        smrWriteAutoSyncState($state);
        throw $e;
    }
}

/**
 * Guard otomatis 22:00 WIB:
 * Dipanggil oleh cron/sync_erp.php (tiap 10 menit), cron/sync_store_manager_report.php,
 * dan api/store_manager_reports.php?action=list.
 *
 * Hanya menjalankan ekspor ERP maksimal 1 kali per hari setelah jam >= 22:00 WIB.
 */
function smrMaybeAutoSyncDaily2200(string $trigger = 'auto_2200', bool $respectErrorCooldown = false): array
{
    $erpCfg = getErpConfig();
    if (!$erpCfg['configured']) {
        return ['ran' => false, 'reason' => 'not_configured'];
    }

    $today = date('Y-m-d');
    $nowHm = date('H:i');
    if ($nowHm < SMR_AUTOSYNC_TIME) {
        return ['ran' => false, 'reason' => 'before_schedule', 'schedule' => SMR_AUTOSYNC_TIME . ' WIB'];
    }

    $state = smrReadAutoSyncState();
    if (($state['last_synced_date'] ?? '') === $today) {
        return ['ran' => false, 'reason' => 'already_synced_today', 'date' => $today];
    }

    if ($respectErrorCooldown && !empty($state['last_error_at'])) {
        $lastErrTs = strtotime((string)$state['last_error_at']);
        if ($lastErrTs !== false && (time() - $lastErrTs) < 600) {
            return ['ran' => false, 'reason' => 'error_cooldown'];
        }
    }

    $lockPath = smrLockFilePath();
    $fp = @fopen($lockPath, 'c+');
    if ($fp === false) {
        return ['ran' => false, 'reason' => 'lock_open_failed'];
    }

    try {
        if (!@flock($fp, LOCK_EX | LOCK_NB)) {
            return ['ran' => false, 'reason' => 'locked'];
        }

        // Re-check setelah mendapatkan lock
        $state = smrReadAutoSyncState();
        if (($state['last_synced_date'] ?? '') === $today) {
            return ['ran' => false, 'reason' => 'already_synced_today', 'date' => $today];
        }

        $res = smrSyncReportKasirForDate($today, ['trigger' => $trigger]);
        return ['ran' => true, 'result' => $res];
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}
