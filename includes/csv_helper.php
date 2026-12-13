<?php
/**
 * Helper untuk parsing file CSV laporan penjualan (format report-laba-rugi-per-nota atau CSV 6 kolom standar).
 */

function parseSalesCsvFile(string $filePath): array
{
    if (!is_readable($filePath)) {
        throw new RuntimeException('File CSV tidak dapat dibaca.');
    }

    $handle = fopen($filePath, 'r');
    if ($handle === false) {
        throw new RuntimeException('Gagal membuka file CSV.');
    }

    // Deteksi delimiter (koma atau titik koma) dan baris header
    $firstLines = [];
    for ($i = 0; $i < 5 && !feof($handle); $i++) {
        $line = fgets($handle);
        if ($line !== false) {
            $firstLines[] = $line;
        }
    }
    rewind($handle);

    $delimiter = ',';
    foreach ($firstLines as $sample) {
        if (substr_count($sample, ';') > substr_count($sample, ',')) {
            $delimiter = ';';
            break;
        }
    }

    $headerMap = null;
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        if (empty(array_filter($row, fn($v) => trim((string)$v) !== ''))) {
            continue;
        }
        $normalized = array_map(function ($col) {
            $col = preg_replace('/^\xEF\xBB\xBF/', '', (string)$col);
            return strtolower(trim($col));
        }, $row);

        if (in_array('nama sales', $normalized, true) && in_array('nama barang', $normalized, true)) {
            $headerMap = array_flip($normalized);
            break;
        }
    }

    if ($headerMap === null) {
        fclose($handle);
        throw new RuntimeException('Header CSV tidak valid. Pastikan terdapat kolom Nama Sales, Tanggal/Tanggal Transaksi, Nama Barang, Qty, Jumlah, dan H/Harga.');
    }

    $getCol = function (array $row, array $candidates) use ($headerMap): string {
        foreach ($candidates as $key) {
            if (isset($headerMap[$key])) {
                $idx = $headerMap[$key];
                return isset($row[$idx]) ? trim((string)$row[$idx]) : '';
            }
        }
        return '';
    };

    $records = [];
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $sales = $getCol($row, ['nama sales', 'sales']);
        $tanggal = $getCol($row, ['tanggal transaksi', 'tanggal', 'tgl']);
        $barang = html_entity_decode($getCol($row, ['nama barang', 'barang', 'produk']), ENT_QUOTES, 'UTF-8');

        // Lewati baris kosong atau baris total (#, NaN, ...)
        if ($sales === '' || strtoupper($sales) === 'NAN' || $barang === '' || strtoupper($barang) === 'NAN') {
            continue;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $ts = strtotime($tanggal);
            if ($ts === false) {
                continue;
            }
            $tanggal = date('Y-m-d', $ts);
        }

        $qtyRaw = $getCol($row, ['qty', 'kuantitas']);
        $jumlahRaw = $getCol($row, ['jumlah', 'total', 'omzet']);
        $hargaH = $getCol($row, ['h', 'harga', 'harga [kolom h]', 'harga_h', 'kategori harga']);
        $noFaktur = $getCol($row, ['no. faktur', 'no faktur', 'no_faktur', 'faktur']);
        $customer = $getCol($row, ['nama customer', 'customer']);
        $kelompok = $getCol($row, ['kelompok', 'kategori']);
        $merk = $getCol($row, ['merk', 'brand']);
        $sn = $getCol($row, ['sn', 'serial number', 'no. sn', 'no sn', 'no_sn', 'serial']);
        if ($sn === '-' || strtoupper($sn) === 'NAN') {
            $sn = '';
        }

        $qty = (int)preg_replace('/[^\d\-]/', '', $qtyRaw);
        $jumlahClean = str_replace([',', 'Rp', 'rp', ' '], '', $jumlahRaw);
        $jumlah = is_numeric($jumlahClean) ? (float)$jumlahClean : 0.0;

        if ($hargaH === '') {
            $hargaH = '-';
        }

        $records[] = [
            'nama_sales' => $sales,
            'tanggal_transaksi' => $tanggal,
            'nama_barang' => $barang,
            'qty' => $qty > 0 ? $qty : 1,
            'jumlah' => $jumlah,
            'harga_h' => $hargaH,
            'no_faktur' => $noFaktur !== '' ? $noFaktur : null,
            'nama_customer' => $customer !== '' ? $customer : null,
            'kelompok' => $kelompok !== '' ? $kelompok : null,
            'merk' => $merk !== '' ? $merk : null,
            'sn' => $sn !== '' ? mb_substr($sn, 0, 120) : null,
        ];
    }

    fclose($handle);
    return $records;
}
