<?php
/**
 * REST API Report Store Manager — KLA Computer Kediri
 * Membaca dan menyajikan daftar serta isi file laporan dari folder `report/` di repository
 * untuk preview langsung di browser.
 *
 * Format didukung: .xlsx, .xlsm, .xlsb, .xls, .csv, .xml, .ods, .pdf
 *
 * Endpoint:
 *   GET ?action=list                       -> Daftar seluruh file laporan pada folder `report/`
 *   GET ?action=file&path=<rel>&download=0 -> Stream isi file biner untuk preview / unduh
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$currentUser = requireSuperAdminApi();

const SMR_ALLOWED_EXT = ['xlsx', 'xlsm', 'xlsb', 'xls', 'csv', 'xml', 'ods', 'pdf'];

function smrJson(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function smrFormatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
}

function smrMimeForExt(string $ext): string
{
    $map = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        'xlsb' => 'application/vnd.ms-excel.sheet.binary.macroEnabled.12',
        'xls'  => 'application/vnd.ms-excel',
        'csv'  => 'text/csv; charset=utf-8',
        'xml'  => 'application/xml; charset=utf-8',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
        'pdf'  => 'application/pdf',
    ];
    return $map[$ext] ?? 'application/octet-stream';
}

function smrGetReportRoot(): ?string
{
    $dir = __DIR__ . '/../report';
    if (!is_dir($dir)) {
        return null;
    }
    $real = realpath($dir);
    return $real !== false ? $real : null;
}

function smrResolveSafePath(string $root, string $relPath): ?string
{
    $clean = str_replace(['\\', "\0"], ['/', ''], trim($relPath));
    $clean = ltrim($clean, '/');
    if ($clean === '' || str_contains($clean, '..')) {
        return null;
    }
    $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
    $resolved = realpath($candidate);
    if ($resolved === false || !is_file($resolved)) {
        return null;
    }
    $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($resolved, $rootPrefix)) {
        return null;
    }
    $baseName = basename($resolved);
    if (str_starts_with($baseName, '.') || str_starts_with($baseName, '~$')) {
        return null;
    }
    $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
    if (!in_array($ext, SMR_ALLOWED_EXT, true)) {
        return null;
    }
    return $resolved;
}

$action = trim((string)($_GET['action'] ?? 'list'));
$rootDir = smrGetReportRoot();

if ($action === 'list') {
    $files = [];
    if ($rootDir !== null) {
        $rootPrefixLen = strlen(rtrim($rootDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $baseName = $fileInfo->getFilename();
            if (str_starts_with($baseName, '.') || str_starts_with($baseName, '~$')) {
                continue;
            }
            $ext = strtolower($fileInfo->getExtension());
            if (!in_array($ext, SMR_ALLOWED_EXT, true)) {
                continue;
            }
            $fullPath = $fileInfo->getRealPath();
            if ($fullPath === false) {
                continue;
            }
            $relPath = str_replace(DIRECTORY_SEPARATOR, '/', substr($fullPath, $rootPrefixLen));
            $folder = dirname($relPath);
            if ($folder === '.' || $folder === '/') {
                $folder = '';
            }
            $size = (int)$fileInfo->getSize();
            $mtime = (int)$fileInfo->getMTime();

            $files[] = [
                'path'        => $relPath,
                'name'        => $baseName,
                'folder'      => $folder,
                'ext'         => $ext,
                'size'        => $size,
                'size_label'  => smrFormatBytes($size),
                'modified_ts' => $mtime,
                'modified_at' => date('Y-m-d H:i:s', $mtime),
            ];
        }

        usort($files, static function (array $a, array $b): int {
            if ($b['modified_ts'] !== $a['modified_ts']) {
                return $b['modified_ts'] <=> $a['modified_ts'];
            }
            return strnatcasecmp($a['name'], $b['name']);
        });
    }

    smrJson([
        'success'            => true,
        'folder_exists'      => $rootDir !== null,
        'allowed_extensions' => SMR_ALLOWED_EXT,
        'total_files'        => count($files),
        'files'              => $files,
    ]);
}

if ($action === 'file') {
    if ($rootDir === null) {
        smrJson(['success' => false, 'message' => 'Folder report tidak ditemukan di server.'], 404);
    }
    $relPath = (string)($_GET['path'] ?? '');
    $resolved = smrResolveSafePath($rootDir, $relPath);
    if ($resolved === null) {
        smrJson(['success' => false, 'message' => 'File laporan tidak ditemukan atau ekstensi tidak didukung.'], 404);
    }

    $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
    $fileName = basename($resolved);
    $download = ((string)($_GET['download'] ?? '0')) === '1';
    $disposition = $download ? 'attachment' : 'inline';
    $safeAsciiName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $fileName) ?: ('report.' . $ext);

    header('Content-Type: ' . smrMimeForExt($ext));
    header('Content-Length: ' . (string)filesize($resolved));
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeAsciiName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=60');

    readfile($resolved);
    exit;
}

smrJson(['success' => false, 'message' => 'Action API tidak dikenali.'], 400);
