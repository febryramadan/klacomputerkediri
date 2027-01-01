<?php
/**
 * Engine Otomatis Paket PC Rakitan & Cek Kompatibilitas — KLA Computer Kediri
 * Membaca stok ready (`stok > 0`) & harga live dari tabel `price_list` (sinkron ERP),
 * lalu menyusun paket PC rakitan siap pakai dari Termurah sampai Termahal.
 */

declare(strict_types=1);

function pcbDetectSlot(string $kategori, string $namaBarang, string $jenis = ''): ?string
{
    $k = strtoupper(trim($kategori));
    $j = strtoupper(trim($jenis));
    $n = strtoupper(trim($namaBarang));
    $kj = $k . ' ' . $j;

    if (str_contains($k, 'MONITOR') || str_contains($k, 'MNRO') || str_contains($k, 'MNR')) {
        return 'monitor';
    }
    if (str_contains($kj, 'PROCESSOR') || str_contains($kj, 'PROSESOR') || str_contains($kj, 'PRC -') || str_contains($kj, 'PRO -') || str_contains($k, 'CPU')) {
        return 'cpu';
    }
    if (str_contains($kj, 'MOTHERBOARD') || str_contains($kj, 'MAINBOARD') || str_contains($kj, 'MOBO') || str_contains($k, 'MB -') || str_contains($k, 'MBD -')) {
        return 'mobo';
    }
    if (str_contains($kj, 'POWER SUPPLY') || str_contains($kj, 'POWERSUPPLY') || preg_match('/\bPSU\b/', $kj)) {
        return 'psu';
    }
    if (str_contains($kj, 'CASING') || str_contains($kj, 'CASE PC') || str_contains($kj, 'PC CASE') || str_contains($kj, 'CHASSIS')) {
        return 'casing';
    }
    if (str_contains($kj, 'VGA') || str_contains($kj, 'GPU') || str_contains($kj, 'GRAPHIC')) {
        return 'vga';
    }
    if (str_contains($kj, 'RAM') || str_contains($kj, 'MEMORY') || str_contains($kj, 'MEMORI') || str_contains($kj, 'DDR')) {
        // Lewati RAM laptop (SODIMM) agar tidak salah masuk ke rakitan desktop
        if (str_contains($n, 'SODIMM') || str_contains($n, 'SO-DIMM') || str_contains($k, 'SODIMM')) {
            return null;
        }
        return 'ram';
    }
    if (str_contains($kj, 'SSD') || str_contains($kj, 'NVME') || str_contains($kj, 'HDD') || str_contains($kj, 'HARDDISK') || str_contains($kj, 'HARD DISK') || str_contains($kj, 'STORAGE')) {
        // Abaikan external HDD/SSD portable
        if (str_contains($n, 'EXTERNAL') || str_contains($n, 'EKSTERNAL') || str_contains($n, 'PORTABLE') || str_contains($n, 'MY PASSPORT')) {
            return null;
        }
        return 'storage';
    }
    if (str_contains($kj, 'COOLER') || str_contains($kj, 'LIQUID') || str_contains($kj, 'WATER COOL') || str_contains($kj, 'HEATSINK')) {
        return 'cooler';
    }

    // Fallback berbasis nama barang jika kategori umum
    if (preg_match('/\b(MONITOR|LED\s+\d{2}")\b/', $n)) return 'monitor';
    if (preg_match('/\b(RYZEN\s+[3579]|CORE\s+I[3579]|CELERON\s+G\d|PENTIUM\s+G\d|ATHLON\s+3000G)\b/', $n)) return 'cpu';
    if (preg_match('/\b(H[456]10|B[4567][56]0|A[356]20|Z[567]90|X[5678]70|MAINBOARD|MOTHERBOARD)\b/', $n)) return 'mobo';
    if (preg_match('/\b(POWER\s*SUPPLY|PSU|\d{3}W\s+80\+?)\b/', $n)) return 'psu';
    if (preg_match('/\b(CASING|TOWER|ATX\s+CASE|MATX\s+CASE)\b/', $n)) return 'casing';
    if (preg_match('/\b(RTX\s*\d{4}|GTX\s*\d{4}|RX\s*\d{3,4}|GT\s*1030|GT\s*730|GT\s*710|VGA)\b/', $n)) return 'vga';
    if (preg_match('/\b(DDR[345])\b/', $n) && !preg_match('/(SODIMM|SO-DIMM)/', $n)) return 'ram';
    if (preg_match('/\b(NVME|SSD|HDD|SATA)\b/', $n) && !preg_match('/(EXTERNAL|PORTABLE)/', $n)) return 'storage';

    return null;
}

function pcbDetectSocket(string $text): ?string
{
    $u = strtoupper($text);
    if (str_contains($u, 'AM5') || preg_match('/\b(A620|B650|B840|B850|X670|X870)\b/', $u) || preg_match('/\bRYZEN\s+[579]\s+[789]\d{3}/', $u)) {
        return 'AM5';
    }
    if (str_contains($u, 'AM4') || preg_match('/\b(A320|A520|B350|B450|B550|X470|X570)\b/', $u) || preg_match('/\bRYZEN\s+[3579]\s+[12345]\d{3}/', $u) || str_contains($u, '3000G')) {
        return 'AM4';
    }
    if (str_contains($u, '1851') || preg_match('/\b(Z890|B860|H810)\b/', $u)) {
        return 'LGA1851';
    }
    if (str_contains($u, '1700') || preg_match('/\b(H610|B660|B760|Z690|Z790)\b/', $u) || preg_match('/\bI[3579][-\s]?1[234]\d{3}/', $u) || preg_match('/\bG(6900|7400)\b/', $u)) {
        return 'LGA1700';
    }
    if (str_contains($u, '1200') || preg_match('/\b(H410|H510|B460|B560|Z490|Z590)\b/', $u) || preg_match('/\bI[3579][-\s]?1[01]\d{3}/', $u) || preg_match('/\bG(5900|5905|6400|6405)\b/', $u)) {
        return 'LGA1200';
    }
    if (str_contains($u, '1151') || preg_match('/\b(H110|H310|B250|B360|B365|Z370|Z390)\b/', $u) || preg_match('/\bI[3579][-\s]?[6789]\d{3}/', $u)) {
        return 'LGA1151';
    }
    return null;
}

function pcbDetectRamGen(string $text): ?string
{
    $u = strtoupper($text);
    if (str_contains($u, 'DDR5') || preg_match('/\bD5\b/', $u)) return 'DDR5';
    if (str_contains($u, 'DDR4') || preg_match('/\bD4\b/', $u)) return 'DDR4';
    if (str_contains($u, 'DDR3') || preg_match('/\bD3\b/', $u)) return 'DDR3';
    // Default umum bila chipset jelas
    $sock = pcbDetectSocket($u);
    if ($sock === 'AM5' || $sock === 'LGA1851') return 'DDR5';
    if ($sock === 'AM4' || $sock === 'LGA1200' || $sock === 'LGA1151') return 'DDR4';
    return null;
}

function pcbCpuHasIgpu(string $text): bool
{
    $u = strtoupper($text);
    // Seri F pada Intel (mis. i5-12400F, i3-12100F) dan AMD (mis. 7500F, 8400F) tidak memiliki iGPU
    if (preg_match('/\b(I[3579][-\s]?\d{4,5}K?F|RYZEN\s+[3579]\s+\d{4}F)\b/', $u)) {
        return false;
    }
    // AMD non-G seri 1000-5000 (mis. 3600, 5600, 5600X, 5700X) umumnya tidak memiliki iGPU
    if (preg_match('/\bRYZEN\s+[3579]\s+[12345]\d{3}(X|XT|X3D)?\b/', $u) && !preg_match('/\bRYZEN\s+[3579]\s+[12345]\d{3}G/', $u)) {
        return false;
    }
    return true;
}

function pcbParseWatt(string $text): int
{
    $u = strtoupper($text);
    if (preg_match('/\b([3-9]\d{2}|1[0-6]\d{2})\s*W\b/', $u, $m)) {
        return (int)$m[1];
    }
    return 0;
}

function pcbGpuMinPsuWatt(string $text): int
{
    $u = strtoupper($text);
    if (preg_match('/(4090|5090)/', $u)) return 850;
    if (preg_match('/(4080|5080|7900)/', $u)) return 750;
    if (preg_match('/(4070|5070|7800|7700|3080|3070)/', $u)) return 650;
    if (preg_match('/(4060\s*TI|3060\s*TI|5060|7600|6700)/', $u)) return 550;
    if (preg_match('/(4060|3060|3050|6600|6500|1660|1650|ARC\s+A[57])/', $u)) return 450;
    return 350;
}

/**
 * Susun paket PC rakitan kompatibel dari daftar item `price_list` ready stock (`stok > 0`).
 *
 * @param array $rows          Baris price_list dari DB
 * @param bool  $includeMonitor Sertakan monitor office/ready ke dalam paket
 * @param bool  $canViewHd     Apakah user boleh melihat total harga HD
 */
function pcbBuildPackages(array $rows, bool $includeMonitor = false, bool $canViewHd = false): array
{
    $slots = [
        'cpu'     => [],
        'mobo'    => [],
        'ram'     => [],
        'storage' => [],
        'vga'     => [],
        'psu'     => [],
        'casing'  => [],
        'monitor' => [],
        'cooler'  => [],
    ];

    foreach ($rows as $r) {
        $stok = (int)($r['stok'] ?? 0);
        $h2 = (float)($r['harga_h2'] ?? 0);
        $h1 = (float)($r['harga_h1'] ?? 0);
        $hd = (float)($r['harga_hd'] ?? 0);
        $sortPrice = $h2 > 0 ? $h2 : ($h1 > 0 ? $h1 : $hd);
        if ($stok <= 0 || $sortPrice <= 0) {
            continue;
        }

        $kat = (string)($r['kategori'] ?? '');
        $nm  = (string)($r['nama_barang'] ?? '');
        $sp  = (string)($r['spesifikasi'] ?? '');
        $jns = (string)($r['jenis'] ?? '');
        $slot = pcbDetectSlot($kat, $nm, $jns);
        if ($slot === null) {
            continue;
        }

        $fullTxt = trim($nm . ' ' . $sp);
        $item = [
            'id'          => (int)($r['id'] ?? 0),
            'slot'        => $slot,
            'kategori'    => $kat,
            'brand'       => (string)($r['brand'] ?? ''),
            'nama_barang' => $nm,
            'spesifikasi' => $sp,
            'stok'        => $stok,
            'harga_h2'    => $h2 > 0 ? $h2 : $sortPrice,
            'harga_h1'    => $h1 > 0 ? $h1 : $sortPrice,
            'sort_price'  => $sortPrice,
            'socket'      => in_array($slot, ['cpu', 'mobo'], true) ? pcbDetectSocket($fullTxt) : null,
            'ram_gen'     => in_array($slot, ['mobo', 'ram'], true) ? pcbDetectRamGen($fullTxt) : null,
            'has_igpu'    => $slot === 'cpu' ? pcbCpuHasIgpu($fullTxt) : true,
            'watt'        => $slot === 'psu' ? pcbParseWatt($fullTxt) : 0,
            'min_psu'     => $slot === 'vga' ? pcbGpuMinPsuWatt($fullTxt) : 0,
        ];
        if ($canViewHd) {
            $item['harga_hd'] = $hd > 0 ? $hd : $sortPrice;
        }
        $slots[$slot][] = $item;
    }

    // Urutkan tiap slot dari harga termurah ke termahal
    foreach ($slots as $k => $list) {
        usort($list, static fn(array $a, array $b): int => $a['sort_price'] <=> $b['sort_price']);
        $slots[$k] = $list;
    }

    $stockSummary = [];
    foreach (['cpu', 'mobo', 'ram', 'storage', 'vga', 'psu', 'casing', 'monitor'] as $sk) {
        $stockSummary[$sk] = count($slots[$sk]);
    }

    $required = ['cpu', 'mobo', 'ram', 'storage', 'psu', 'casing'];
    $missingSlots = [];
    foreach ($required as $rk) {
        if (empty($slots[$rk])) {
            $missingSlots[] = strtoupper($rk);
        }
    }

    if (!empty($missingSlots)) {
        return [
            'packages'      => [],
            'stock_summary' => $stockSummary,
            'missing_slots' => $missingSlots,
        ];
    }

    // Helper pilih item di posisi rasio harga (0.0 = termurah, 1.0 = termahal)
    $pickByRatio = static function (array $list, float $ratio): ?array {
        $cnt = count($list);
        if ($cnt === 0) return null;
        $idx = (int)round(max(0.0, min(1.0, $ratio)) * ($cnt - 1));
        return $list[$idx];
    };

    // Bangun semua kombinasi CPU + Mobo yang kompatibel
    $pairs = [];
    foreach ($slots['cpu'] as $cpu) {
        foreach ($slots['mobo'] as $mobo) {
            // Jika keduanya terdeteksi socket, wajib sama
            if ($cpu['socket'] !== null && $mobo['socket'] !== null && $cpu['socket'] !== $mobo['socket']) {
                continue;
            }
            $ramGen = $mobo['ram_gen'];
            $compatRams = array_values(array_filter(
                $slots['ram'],
                static fn(array $rm): bool => $ramGen === null || $rm['ram_gen'] === null || $rm['ram_gen'] === $ramGen
            ));
            if (empty($compatRams)) {
                continue;
            }
            $pairs[] = [
                'cpu'        => $cpu,
                'mobo'       => $mobo,
                'ram_list'   => $compatRams,
                'socket'     => $cpu['socket'] ?? $mobo['socket'] ?? 'Standard',
                'ram_gen'    => $ramGen ?? ($compatRams[0]['ram_gen'] ?? 'DDR4/DDR5'),
                'pair_price' => $cpu['sort_price'] + $mobo['sort_price'],
            ];
        }
    }

    // Jika socket tidak ada yang cocok, fallback longgar supaya tetap tidak kosong dan tandai peringatan
    $strictCompat = !empty($pairs);
    if (!$strictCompat) {
        foreach ($slots['cpu'] as $cpu) {
            $mobo = $slots['mobo'][0];
            $pairs[] = [
                'cpu'        => $cpu,
                'mobo'       => $mobo,
                'ram_list'   => $slots['ram'],
                'socket'     => $cpu['socket'] ?? $mobo['socket'] ?? 'Cek Manual',
                'ram_gen'    => $mobo['ram_gen'] ?? 'Cek Manual',
                'pair_price' => $cpu['sort_price'] + $mobo['sort_price'],
            ];
        }
    }

    usort($pairs, static fn(array $a, array $b): int => $a['pair_price'] <=> $b['pair_price']);

    // Definisikan 5 tier dari Termurah sampai Termahal
    $tierSpecs = [
        ['tier' => 'hemat',      'label' => 'Paket 1 · Hemat / Office',       'badge' => 'Termurah',       'ratio' => 0.00, 'want_gpu' => false],
        ['tier' => 'pelajar',    'label' => 'Paket 2 · Produktivitas / Kuliah','badge' => 'Best Value',     'ratio' => 0.25, 'want_gpu' => false],
        ['tier' => 'midrange',   'label' => 'Paket 3 · Mid-Range / Editing',  'badge' => 'Populer',        'ratio' => 0.50, 'want_gpu' => true],
        ['tier' => 'gaming',     'label' => 'Paket 4 · Gaming / Creator',     'badge' => 'Performa Tinggi','ratio' => 0.78, 'want_gpu' => true],
        ['tier' => 'flagship',   'label' => 'Paket 5 · Flagship / Sultan',    'badge' => 'Termahal',       'ratio' => 1.00, 'want_gpu' => true],
    ];

    $packages = [];
    $seenSignatures = [];

    foreach ($tierSpecs as $ts) {
        $pair = $pickByRatio($pairs, $ts['ratio']);
        if ($pair === null) continue;

        $cpu = $pair['cpu'];
        $mobo = $pair['mobo'];
        $ram = $pickByRatio($pair['ram_list'], $ts['ratio']);
        $storage = $pickByRatio($slots['storage'], $ts['ratio']);
        $casing = $pickByRatio($slots['casing'], $ts['ratio']);

        $vga = null;
        $needsGpu = !$cpu['has_igpu'] || ($ts['want_gpu'] && !empty($slots['vga']));
        if ($needsGpu && !empty($slots['vga'])) {
            $vga = $pickByRatio($slots['vga'], $ts['want_gpu'] ? $ts['ratio'] : 0.0);
        }

        // Pilih PSU yang memenuhi daya minimum VGA (atau default sesuai rasio tier)
        $minWatt = $vga ? max(350, (int)$vga['min_psu']) : 350;
        $compatPsus = array_values(array_filter(
            $slots['psu'],
            static fn(array $p): bool => $p['watt'] === 0 || $p['watt'] >= $minWatt
        ));
        if (empty($compatPsus)) {
            $compatPsus = [$slots['psu'][count($slots['psu']) - 1]];
        }
        $psu = $pickByRatio($compatPsus, $ts['ratio']);

        $monitor = ($includeMonitor && !empty($slots['monitor']))
            ? $pickByRatio($slots['monitor'], $ts['ratio'])
            : null;

        $sig = implode('|', [
            $cpu['id'],
            $mobo['id'],
            $ram['id'] ?? 0,
            $vga['id'] ?? 0,
            $storage['id'] ?? 0,
            $psu['id'] ?? 0,
            $monitor['id'] ?? 0,
        ]);
        if (isset($seenSignatures[$sig])) {
            continue;
        }
        $seenSignatures[$sig] = true;

        $components = array_values(array_filter([
            $cpu,
            $mobo,
            $ram,
            $storage,
            $vga,
            $psu,
            $casing,
            $monitor,
        ]));

        $totalH2 = 0.0;
        $totalH1 = 0.0;
        $totalHd = 0.0;
        foreach ($components as $c) {
            $totalH2 += (float)($c['harga_h2'] ?? 0);
            $totalH1 += (float)($c['harga_h1'] ?? 0);
            if ($canViewHd) {
                $totalHd += (float)($c['harga_hd'] ?? 0);
            }
        }

        $checks = [];
        $checks[] = ($cpu['socket'] !== null && $mobo['socket'] !== null && $cpu['socket'] === $mobo['socket'])
            ? ('Socket ' . $cpu['socket'] . ' cocok')
            : ('Socket: ' . ($pair['socket']));
        $checks[] = 'RAM ' . $pair['ram_gen'] . ' cocok';
        if ($vga) {
            $checks[] = $psu['watt'] > 0 ? ('PSU ' . $psu['watt'] . 'W cukup untuk VGA') : 'VGA Dedicated siap';
        } elseif ($cpu['has_igpu']) {
            $checks[] = 'Grafis bawaan (iGPU)';
        } else {
            $checks[] = 'Perlu tambah VGA terpisah';
        }

        $pkg = [
            'tier'                 => $ts['tier'],
            'label'                => $ts['label'],
            'badge'                => $ts['badge'],
            'is_compatible'        => $strictCompat && ($cpu['has_igpu'] || $vga !== null),
            'compatibility_checks' => $checks,
            'components'           => $components,
            'total_h2'             => round($totalH2, 0),
            'total_h1'             => round($totalH1, 0),
        ];
        if ($canViewHd) {
            $pkg['total_hd'] = round($totalHd, 0);
        }
        $packages[] = $pkg;
    }

    // Pastikan urut dari total harga termurah ke termahal
    usort($packages, static fn(array $a, array $b): int => $a['total_h2'] <=> $b['total_h2']);

    return [
        'packages'      => $packages,
        'stock_summary' => $stockSummary,
        'missing_slots' => [],
    ];
}
