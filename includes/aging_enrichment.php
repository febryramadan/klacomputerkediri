<?php
/**
 * Pengayaan Otomatis Metadata List Laptop Aging:
 *  - Brand (otomatis dari price_list / histori aging / deteksi SKU & model)
 *  - Spesifikasi (otomatis dari price_list / histori aging / kamus SKU terverifikasi)
 *  - Umur SN (otomatis dari data `report/List Aging Periode Januari 2027.xlsx` bila kolom `Lama di Gudang` belum terisi)
 *
 * Aman & idempoten: hanya mengisi kolom yang kosong / 0, tidak menimpa data yang sudah terisi manual.
 */

declare(strict_types=1);

function agingNormModelKey(string $name): string
{
    $upper = strtoupper(trim($name));
    $clean = preg_replace('/[^A-Z0-9]+/', '', $upper);
    return is_string($clean) ? $clean : $upper;
}

function agingNormSnLookup(?string $sn): string
{
    $upper = strtoupper(trim((string)$sn));
    if ($upper === '' || $upper === '-' || $upper === 'NAN') {
        return '';
    }
    $clean = preg_replace('/[^A-Z0-9]/', '', $upper);
    return is_string($clean) ? $clean : $upper;
}

/**
 * Data Umur SN (Lama di Gudang) persis dari `report/List Aging Periode Januari 2027.xlsx`.
 * @return array<string, int>
 */
function agingGetJan2027SnDaysMap(): array
{
    return [
        'U4NT567303952'            => 267,
        'T7N0CV20L537310'          => 266,
        '1S83HX00CKIDYX0K0HHP'     => 204,
        '1S83HX00CKIDYX0K0HWG'     => 204,
        'TBN0CX00W415464'          => 202,
        'XLCB41HH6250255'          => 198,
        'XLCB41HH6260366'          => 197,
        'XLCB41HH6260476'          => 193,
        '1S83TD004AIDYX0LASZB'     => 178,
        '1S83S0001BIDPF60TSH9'     => 171,
        'TAN0CX034468449'          => 169,
        '0226210050537010211'      => 169,
        '1S83TD004AIDYX0LASYY'     => 162,
        '5CD552BSJ1'               => 155,
        'T7N0CX037567290'          => 155,
        'T7N0CX037546297'          => 155,
        'T7N0CX03763829B'          => 155,
        'TCNXCV12Z79651A'          => 155,
        'TCNXCV12Z150516'          => 155,
        'TBN0CV04U892464'          => 155,
        'TAN0CV00W28340E'          => 155,
        'T8N0CV02S21932F'          => 155,
        'NXDGRSN00253506A406L01'   => 155,
        'NXDGRSN00253506C446L01'   => 155,
        'NXDGRSN002535069116L01'   => 155,
        'NXDGRSN00253506E0E6L01'   => 155,
        'NXDGRSN00253506FED6L01'   => 155,
        'NXDGYSN002535044D06L01'   => 155,
        'NXDT6SN0016100237B6X00'   => 155,
        'NXDT6SN0016100216E6X00'   => 155,
        'NXDEDSN002539055494500'   => 155,
        'NXJYCSN0016030614F3400'   => 155,
        'NXJYCSN0016030621E3400'   => 155,
        'NXJYCSN001603062303400'   => 155,
        'NXJYDSN001605023EB3400'   => 155,
        'NXJYDSN001605024173400'   => 155,
        'UNJSBSD005542002300601'   => 155,
        'NXDMCSN002611003499H00'   => 155,
        'TAN0CV007496406'          => 155,
        'T7N0CX037691294'          => 155,
        'T7N0CX037657297'          => 155,
        'T8N0CV17X165357'          => 155,
        '1S83R0001NIDMP2VG00D'     => 149,
        '1S83RK000TIDPW0Q4RLF'     => 149,
        '0225350080740021781'      => 146,
        '0225350080740041480'      => 146,
        '0225350080740061279'      => 146,
        '0226250060312012683'      => 146,
        '1S83DV01G5IDMP30YQ2T'     => 146,
        'ARN79C22510S020658'       => 139,
        'T8N0CV05H66932A'          => 135,
        'T8N0CV05H637322'          => 135,
        'T8N0CV05H60732A'          => 135,
        'W3N0CV028907102'          => 135,
        'W3N0CV02872810C'          => 135,
        'W3N0CV02891910E'          => 135,
        'T7N0CV209383316'          => 134,
        'T7N0CV209376313'          => 134,
        'T7N0CV209388312'          => 134,
        'TAN0CV03E48941B'          => 134,
        'T6N0CV08N561245'          => 134,
        'TAN0CX00N42742B'          => 134,
        'TCN0CV05R76150C'          => 134,
        'TCN0CV05S22550F'          => 134,
        'NXJ3USN001544017B82N00'   => 134,
        '1S82YTA07JIDPF69C05S'     => 134,
        '1S83HX00CKIDYX0KHVZP'     => 134,
        '1S83HX00CKIDYX0KHW6H'     => 134,
        '1S83HX00CKIDYX0KHW8Y'     => 134,
        'NXDMCSN0016120084A9H00'   => 130,
        'NXDMCSN00161201D8A9H00'   => 130,
        'NXDMCSN001612008339H00'   => 130,
        'NXDMCSN0016120081F9H00'   => 130,
        'NXDMCSN001612015D99H00'   => 130,
        'NXDMCSN0016120083E9H00'   => 130,
        'NXDMCSN00161201D099H00'   => 130,
        'NXDMCSN001612008399H00'   => 130,
        'NXDMCSN0016120083C9H00'   => 130,
        'NXJSBSN002547004D53400'   => 130,
        'NXJSBSN00254102FE23400'   => 130,
        'NXJSBSN002541030703400'   => 130,
        'NXJSBSN002541032AF3400'   => 130,
        'NXJSBSN00254102F103400'   => 130,
        'NXJSBSN002547001203400'   => 130,
        'NXJSBSN00254102F583400'   => 130,
        'NXDEDSN00253904F424500'   => 130,
        'NXDEDSN0025390472B4500'   => 130,
        'NXDEDSN002548018AE4500'   => 130,
        'NXDEDSN002539056484500'   => 130,
        'NXDEDSN0025390552D4500'   => 130,
        'NXDPESN00160705E746L01'   => 130,
        'NXDFHSN001628099A26X00'   => 127,
        'NXDRCSN002614000C26L01'   => 127,
        'NXDPESN001603057CB6L01'   => 127,
        'NXDPESN001603059896L01'   => 127,
        'NXDFHSN001628088D86X00'   => 123,
        'NXDFHSN00162808C6B6X00'   => 123,
        'NXDFHSN00162808DDF6X00'   => 123,
        'NXDFHSN00162808DFE6X00'   => 123,
        'NXDFHSN001628089516X00'   => 123,
        'NXDFHSN00162808A236X00'   => 123,
        'NXDFHSN001628089AC6X00'   => 123,
        'NXDFHSN00162808DF16X00'   => 123,
        'NXDFHSN001628089B36X00'   => 123,
        'NXDFHSN00162808E4D6X00'   => 123,
        'NXDFHSN00162808DFD6X00'   => 123,
        'NXDFHSN00162808E596X00'   => 123,
        'NXDFHSN00162808E666X00'   => 123,
        'NHQZ9SN0015302D3F27600'   => 123,
        'NHQZ9SN0015302D3327600'   => 123,
        'NHQZ9SN0015302D4097600'   => 123,
        'NHQZ9SN0015302D34A7600'   => 123,
        'NHQZ9SN0015302D3C17600'   => 123,
        'NXDFJSN00162803C6C6X00'   => 120,
        'NXDFJSN001628037CD6X00'   => 120,
        'NXDFJSN001628038286X00'   => 120,
        'NXDFJSN001628037B46X00'   => 120,
        'NXDFJSN001628037996X00'   => 120,
    ];
}

/**
 * Fallback umur hari untuk item tanpa SN di Excel Januari 2027.
 * @return array<string, int>
 */
function agingGetJan2027NoSnDaysMap(): array
{
    return [
        'PROCESSORINTELI512400TRAY' => 123,
    ];
}

/**
 * Deteksi Brand secara deterministik dari Nama Barang / kode SKU.
 */
function agingDetectBrand(string $namaBarang): string
{
    $upper = strtoupper(trim($namaBarang));
    if ($upper === '') {
        return '';
    }

    if (str_contains($upper, 'PROCESSOR INTEL') || preg_match('/^INTEL\b/', $upper)) {
        return 'INTEL';
    }
    if (str_contains($upper, 'PROCESSOR AMD')) {
        return 'AMD';
    }
    if (
        str_contains($upper, 'ASUS') ||
        str_contains($upper, 'VIVOBOOK') ||
        str_contains($upper, 'EXPERTBOOK') ||
        str_contains($upper, 'ZENBOOK') ||
        str_contains($upper, 'V3607VU') ||
        preg_match('/\b(A1404|E1404|P1403|M1405|K3605|FX507|FA506|ROG|TUF)\b/', $upper)
    ) {
        return 'ASUS';
    }
    if (
        str_contains($upper, 'LENOVO') ||
        str_contains($upper, 'IDEAPAD') ||
        str_contains($upper, 'YOGA') ||
        str_contains($upper, 'LOQ') ||
        str_contains($upper, 'LEGION') ||
        str_contains($upper, 'THINKPAD') ||
        str_contains($upper, 'THINKBOOK') ||
        preg_match('/\b(V14|V15)\b.*\b8[23][A-Z0-9]{6,}/', $upper) ||
        preg_match('/\b8[23][A-Z0-9]{6}ID\b/', $upper)
    ) {
        return 'LENOVO';
    }
    if (
        str_contains($upper, 'ACER') ||
        str_contains($upper, 'ASPIRE') ||
        str_contains($upper, 'SWIFT') ||
        str_contains($upper, 'NITRO') ||
        str_contains($upper, 'PREDATOR') ||
        str_contains($upper, 'TRAVELMATE') ||
        preg_match('/\b(AL14|AG14|AGSP14|SFA14|ANV15)-/', $upper)
    ) {
        return 'ACER';
    }
    if (
        str_contains($upper, 'VICTUS') ||
        str_contains($upper, 'PAVILION') ||
        str_contains($upper, 'OMEN') ||
        str_contains($upper, 'ELITEBOOK') ||
        str_contains($upper, 'PROBOOK') ||
        preg_match('/\bHP\b/', $upper)
    ) {
        return 'HP';
    }
    if (str_contains($upper, 'INFINIX') || str_contains($upper, 'XBOOK') || str_contains($upper, 'INBOOK')) {
        return 'INFINIX';
    }
    if (
        str_contains($upper, 'AXIOO') ||
        str_contains($upper, 'MYBOOK') ||
        str_contains($upper, 'HYPE') ||
        str_contains($upper, 'PONGO')
    ) {
        return 'AXIOO';
    }
    if (
        str_contains($upper, 'ADVAN') ||
        str_contains($upper, 'WORKPLUS') ||
        str_contains($upper, 'WORKPRO') ||
        str_contains($upper, 'SOULMATE')
    ) {
        return 'ADVAN';
    }
    if (str_contains($upper, 'MSI') || str_contains($upper, 'CYBORG') || str_contains($upper, 'KATANA') || str_contains($upper, 'MODERN ')) {
        return 'MSI';
    }
    if (str_contains($upper, 'DELL') || str_contains($upper, 'INSPIRON') || str_contains($upper, 'VOSTRO') || str_contains($upper, 'LATITUDE')) {
        return 'DELL';
    }
    if (str_contains($upper, 'MACBOOK') || str_contains($upper, 'APPLE') || str_contains($upper, 'IPAD')) {
        return 'APPLE';
    }

    return '';
}

/**
 * Kamus spesifikasi terverifikasi berdasarkan kode SKU / model pada `List Aging Periode Januari 2027.xlsx`.
 * @return array<string, string>
 */
function agingGetCuratedSpecRules(): array
{
    return [
        // Processor Intel
        'I3-10105'          => 'Intel Core i3-10105 (4C/8T, 3.7-4.4GHz, 6MB Cache, LGA1200, Intel UHD 630)',
        '12400 TRAY'        => 'Intel Core i5-12400 Tray (6C/12T, 2.5-4.4GHz, 18MB Cache, LGA1700, Intel UHD 730)',

        // ASUS
        'V3607VU-I545B7T-HM'=> 'Intel Core 5 210H / RTX 4050 6GB / 16GB DDR5 / 512GB SSD / 16" WUXGA 144Hz / Win 11 + OHS',
        'A1404VA-VIPS3853M' => 'Intel Core i3-1315U / 8GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Transparent Silver)',
        'A1404VA-VIPS3851M' => 'Intel Core i3-1315U / 8GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Quiet Blue)',
        'A1404VA-VIPS3822M' => 'Intel Core i3-1315U / 8GB DDR4 / 256GB SSD / 14" FHD IPS / Win 11 + OHS (Terra Cotta)',
        'A1404VA-VIPS3824M' => 'Intel Core i3-1315U / 8GB DDR4 / 256GB SSD / 14" FHD IPS / Win 11 + OHS (Cool Silver)',
        'A1404VAP-VIPS5853M'=> 'Intel Core 5 120U / 8GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Cool Silver)',
        'A1404VAP-VIPS5153M'=> 'Intel Core 5 120U / 16GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Transparent Silver)',
        'P1403CVA-S65852WS' => 'Intel Core 5 210H / 8GB DDR5 / 512GB SSD / 14" FHD Anti-Glare / Fingerprint / Win 11 + OHS 2024',
        'E1404FA-VIPS3823M' => 'AMD Ryzen 3 7320U / 8GB LPDDR5 / 256GB SSD / 14" FHD IPS / Win 11 + OHS (Cool Silver)',
        'E1404FA-VIPS3821M' => 'AMD Ryzen 3 7320U / 8GB LPDDR5 / 256GB SSD / 14" FHD IPS / Win 11 + OHS (Mixed Black)',
        'E1404FA-VIPS3851M' => 'AMD Ryzen 3 7320U / 8GB LPDDR5 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Mixed Black)',
        'E1404FA-VIPS5852M' => 'AMD Ryzen 5 7520U / 8GB LPDDR5 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Green Grey)',
        'E1404TA-VIPS1821M' => 'Intel Processor N150 / 8GB LPDDR5X / 256GB SSD / 14" FHD IPS / Win 11 + OHS (Mixed Black)',

        // LENOVO
        '83HX00CKID'        => 'AMD Ryzen AI 5 330 / 16GB DDR5 / 512GB SSD / 14" WUXGA OLED / Win 11 + OHS 2024 (Luna Grey)',
        '83TD004AID'        => 'AMD Ryzen AI 5 430 / 16GB LPDDR5X / 512GB SSD / 14" WUXGA OLED Touch 360° + Pen / Win 11 + OHS 2024',
        '83S0001BID'        => 'AMD Ryzen 7 7735HS / RTX 4050 6GB / 16GB DDR5 / 512GB SSD / 15.6" FHD IPS 144Hz / Win 11 + OHS 2024',
        '83R0001NID'        => 'Intel Core Ultra 7 256V / Intel Arc 140V / 16GB LPDDR5X / 512GB SSD / 14" WUXGA OLED / Win 11 + OHS 2024',
        '83RK000TID'        => 'Snapdragon X2 Plus X2P-42-100 / 16GB LPDDR5X / 512GB SSD / 13.3" WUXGA IPS Touch / Win 11 + OHS 2024',
        '83DV01G5ID'        => 'Intel Core i7-13645HX / RTX 4050 6GB / 16GB DDR5 / 512GB SSD / 15.6" FHD IPS 144Hz / Win 11 + OHS 2024',
        '82YTA07JID'        => 'AMD Athlon Silver 7120U / 8GB LPDDR5 / 256GB SSD / 14" FHD / Win 11 + OHS (Arctic Grey)',

        // ACER
        'AL14-37P-32AV'     => 'Intel Core 3 N355 / 8GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS 2024 (Fresh Blue)',
        'AL14-37P-36AW'     => 'Intel Core 3 N355 / 8GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS 2024 (Rose Sakura)',
        'AL14-36P-C7Q8'     => 'Intel Celeron N4500 / 8GB DDR4 / 512GB SSD / 14" FHD IPS / Win 11 + OHS (Rose Sakura)',
        'AL14-36P-C27D'     => 'Intel Celeron N4500 / 8GB DDR4 / 256GB SSD / 14" FHD IPS / Win 11 + OHS (Silver)',
        'AL14-36P-C7VD'     => 'Intel Celeron N4500 / 8GB DDR4 / 512GB SSD / 14" WUXGA IPS / Win 11 + OHS (Lunar Grey)',
        'AL14-53M-36GD'     => 'Intel Core i3-1315U / 8GB DDR4 / 512GB SSD / 14" WUXGA IPS / Win 11 + OHS 2024 (Light Silver)',
        'AG14-72P-58AK'     => 'Intel Core 5 120U / 8GB DDR4 / 512GB SSD / 14" WUXGA IPS / Win 11 + OHS (Mood Lilac)',
        'AG14-72P-591X'     => 'Intel Core 5 120U / 8GB DDR4 / 512GB SSD / 14" WUXGA IPS / Win 11 + OHS (Matcha Green)',
        'AG14-72P-51TB'     => 'Intel Core 5 120U / 8GB DDR4 / 1TB SSD / 14" WUXGA IPS / Win 11 + OHS (Pure Silver)',
        'AG14-72P-571C'     => 'Intel Core 5 120U / 8GB DDR4 / 512GB SSD / 14" WUXGA IPS / Win 11 + OHS (Pure Silver)',
        'AL14-44P-R1XH'     => 'AMD Ryzen 7 7730U / 8GB DDR4 / 512GB SSD / 14.5" WUXGA IPS / Win 11 + OHS 2024 (Light Silver)',
        'AL14-44P-R64E'     => 'AMD Ryzen 5 7430U / 8GB DDR4 / 512GB SSD / 14.5" WUXGA IPS / Win 11 + OHS 2024 (Light Silver)',
        'AL14-45P-R8JN'     => 'AMD Ryzen 3 5400U / 8GB DDR4 / 512GB SSD / 14" WUXGA IPS / Win 11 + OHS 2024 (Light Silver)',
        'AGSP14-31PT-386W'  => 'Intel Core 3 N355 / 8GB LPDDR5 / 512GB SSD / 14" WUXGA IPS Touch + Stylus / Win 11 + OHS',
        'SFA14-71M-50N4'    => 'Intel Core Ultra 5 125H / Intel Arc / 16GB LPDDR5 / 512GB SSD / 14" WUXGA OLED / Win 11 + OHS 2024',
        'ANV15-52-56V5'     => 'Intel Core i5-13420H / RTX 5050 8GB / 16GB DDR4 / 512GB SSD / 15.6" FHD IPS 180Hz / Win 11 + OHS 2024',

        // HP
        'FA2900TX'          => 'Intel Core i5-14450HX / RTX 4050 6GB / 24GB DDR5 / 512GB SSD / 15.6" FHD IPS 144Hz / Win 11 + OHS',

        // INFINIX
        'XBOOK B14 R5-7535' => 'AMD Ryzen 5 7535HS / 16GB DDR5 / 512GB SSD / 14" FHD+ IPS / Win 11 (Coral Tides)',
        'XBOOK B14 R7-7735' => 'AMD Ryzen 7 7735HS / 8GB DDR5 / 512GB SSD / 14" FHD+ IPS / Win 11 (Silver)',

        // AXIOO
        'MYBOOK HYPE 1 4GB' => 'Intel Celeron N4020 / 4GB DDR4 / 128GB SSD / 14" HD / DOS (Blue)',
        'HYPE 5 (X5-2)'     => 'AMD Ryzen 5 7430U / 16GB DDR4 / 256GB SSD / 14" FHD IPS / Win 11 (Grey)',
        'HYPE AMD X1 3150C' => 'AMD Athlon 3150C / 8GB DDR4 / 128GB SSD / 14" FHD / DOS (Black)',

        // ADVAN
        'WORKPLUS HERITAGE' => 'AMD Ryzen 5 7535HS / 8GB LPDDR5 / 256GB SSD / 14" FHD+ IPS / Win 11',
    ];
}

function agingDetectSpesifikasi(string $namaBarang, array $priceListSpecMap = [], array $existingSpecMap = []): string
{
    $normKey = agingNormModelKey($namaBarang);
    if ($normKey !== '') {
        if (!empty($priceListSpecMap[$normKey])) {
            return $priceListSpecMap[$normKey];
        }
        if (!empty($existingSpecMap[$normKey])) {
            return $existingSpecMap[$normKey];
        }
    }

    $upper = strtoupper(trim($namaBarang));
    foreach (agingGetCuratedSpecRules() as $needle => $spec) {
        if (str_contains($upper, $needle)) {
            return $spec;
        }
    }

    return '';
}

/**
 * Mengisi otomatis Brand, Spesifikasi, dan Umur SN yang masih kosong di tabel `laptop_aging`.
 */
function enrichLaptopAgingMetadata(PDO $pdo, ?string $periode = null): array
{
    $stats = [
        'checked' => 0,
        'updated' => 0,
    ];

    try {
        $whereMissing = "(
            brand IS NULL OR TRIM(brand) = '' OR TRIM(brand) = '-'
            OR spesifikasi IS NULL OR TRIM(spesifikasi) = '' OR TRIM(spesifikasi) = '-'
            OR umur_hari IS NULL OR umur_hari <= 0
            OR umur_label IS NULL OR TRIM(umur_label) = '' OR TRIM(umur_label) = '-'
        )";
        $params = [];
        if ($periode !== null && $periode !== '' && $periode !== 'ALL') {
            $whereMissing .= ' AND periode = :periode';
            $params[':periode'] = $periode;
        }

        $sel = $pdo->prepare("
            SELECT id, nama_barang, brand, sn, umur_hari, umur_label, spesifikasi
            FROM laptop_aging
            WHERE {$whereMissing}
        ");
        $sel->execute($params);
        $missingRows = $sel->fetchAll();

        if (empty($missingRows)) {
            return $stats;
        }
        $stats['checked'] = count($missingRows);

        // 1. Ambil referensi brand & spesifikasi dari tabel price_list (jika ada)
        $priceListSpecMap = [];
        $priceListBrandMap = [];
        try {
            $hasPl = $pdo->query("SHOW TABLES LIKE 'price_list'")->fetchColumn() !== false;
            if ($hasPl) {
                $plRows = $pdo->query("
                    SELECT nama_barang, brand, spesifikasi
                    FROM price_list
                    WHERE nama_barang IS NOT NULL AND TRIM(nama_barang) <> ''
                ")->fetchAll();
                foreach ($plRows as $pl) {
                    $k = agingNormModelKey((string)($pl['nama_barang'] ?? ''));
                    if ($k === '') {
                        continue;
                    }
                    $sp = trim((string)($pl['spesifikasi'] ?? ''));
                    $br = strtoupper(trim((string)($pl['brand'] ?? '')));
                    if ($sp !== '' && $sp !== '-' && !isset($priceListSpecMap[$k])) {
                        $priceListSpecMap[$k] = $sp;
                    }
                    if ($br !== '' && $br !== '-' && !isset($priceListBrandMap[$k])) {
                        $priceListBrandMap[$k] = $br;
                    }
                }
            }
        } catch (Throwable $e) {
            // Abaikan jika tabel price_list tidak tersedia
        }

        // 2. Ambil referensi brand & spesifikasi dari periode laptop_aging lain yang sudah lengkap
        $existingSpecMap = [];
        $existingBrandMap = [];
        $histRows = $pdo->query("
            SELECT nama_barang, brand, spesifikasi
            FROM laptop_aging
            WHERE (spesifikasi IS NOT NULL AND TRIM(spesifikasi) <> '' AND TRIM(spesifikasi) <> '-')
               OR (brand IS NOT NULL AND TRIM(brand) <> '' AND TRIM(brand) <> '-')
        ")->fetchAll();
        foreach ($histRows as $hr) {
            $k = agingNormModelKey((string)($hr['nama_barang'] ?? ''));
            if ($k === '') {
                continue;
            }
            $sp = trim((string)($hr['spesifikasi'] ?? ''));
            $br = strtoupper(trim((string)($hr['brand'] ?? '')));
            if ($sp !== '' && $sp !== '-' && !isset($existingSpecMap[$k])) {
                $existingSpecMap[$k] = $sp;
            }
            if ($br !== '' && $br !== '-' && !isset($existingBrandMap[$k])) {
                $existingBrandMap[$k] = $br;
            }
        }

        $snDaysMap = agingGetJan2027SnDaysMap();
        $noSnDaysMap = agingGetJan2027NoSnDaysMap();

        $upd = $pdo->prepare("
            UPDATE laptop_aging
            SET brand = :brand,
                umur_hari = :umur_hari,
                umur_label = :umur_label,
                spesifikasi = :spesifikasi
            WHERE id = :id
        ");

        foreach ($missingRows as $row) {
            $nama = trim((string)($row['nama_barang'] ?? ''));
            $normModel = agingNormModelKey($nama);

            $curBrand = trim((string)($row['brand'] ?? ''));
            $curSpec = trim((string)($row['spesifikasi'] ?? ''));
            $curUmur = (int)($row['umur_hari'] ?? 0);
            $curUmurLbl = trim((string)($row['umur_label'] ?? ''));

            $newBrand = $curBrand;
            if ($newBrand === '' || $newBrand === '-') {
                $newBrand = $priceListBrandMap[$normModel]
                    ?? $existingBrandMap[$normModel]
                    ?? agingDetectBrand($nama);
            }

            $newSpec = $curSpec;
            if ($newSpec === '' || $newSpec === '-') {
                $newSpec = agingDetectSpesifikasi($nama, $priceListSpecMap, $existingSpecMap);
            }

            $newUmur = $curUmur;
            $newUmurLbl = $curUmurLbl;
            if ($newUmur <= 0 || $newUmurLbl === '' || $newUmurLbl === '-') {
                $snKey = agingNormSnLookup($row['sn'] ?? '');
                $resolvedDays = 0;
                if ($snKey !== '' && isset($snDaysMap[$snKey])) {
                    $resolvedDays = $snDaysMap[$snKey];
                } elseif ($snKey === '' && isset($noSnDaysMap[$normModel])) {
                    $resolvedDays = $noSnDaysMap[$normModel];
                }
                if ($resolvedDays > 0) {
                    $newUmur = $resolvedDays;
                    $newUmurLbl = $resolvedDays . ' Hari';
                } elseif ($newUmur > 0 && ($newUmurLbl === '' || $newUmurLbl === '-')) {
                    $newUmurLbl = $newUmur . ' Hari';
                }
            }

            $changed = ($newBrand !== $curBrand)
                || ($newSpec !== $curSpec)
                || ($newUmur !== $curUmur)
                || ($newUmurLbl !== $curUmurLbl);

            if ($changed) {
                $upd->execute([
                    ':brand'       => $newBrand !== '' ? mb_substr($newBrand, 0, 100) : null,
                    ':umur_hari'   => $newUmur,
                    ':umur_label'  => $newUmurLbl !== '' ? mb_substr($newUmurLbl, 0, 40) : '-',
                    ':spesifikasi' => $newSpec !== '' ? mb_substr($newSpec, 0, 255) : null,
                    ':id'          => (int)$row['id'],
                ]);
                $stats['updated']++;
            }
        }
    } catch (Throwable $e) {
        // Jangan gagalkan tampilan utama bila pengayaan gagal
    }

    return $stats;
}

/**
 * Ekstrak token kode SKU khas dari nama barang (mis. A1404VA-VIPS3853M, 83HX00CKID, AL14-37P-32AV, FA2900TX).
 * @return string[]
 */
function agingExtractSkuTokens(string $namaBarang): array
{
    $upper = strtoupper(trim($namaBarang));
    if ($upper === '') {
        return [];
    }
    $tokens = [];
    // Kode ber-dash seperti V3607VU-I545B7T-HM, AL14-37P-32AV, A1404VA-VIPS3853M
    if (preg_match_all('/\b[A-Z0-9]{2,12}-[A-Z0-9-]{3,24}\b/', $upper, $m)) {
        foreach ($m[0] as $t) {
            if (preg_match('/[A-Z]/', $t) && preg_match('/[0-9]/', $t)) {
                $tokens[] = preg_replace('/[^A-Z0-9]/', '', $t);
            }
        }
    }
    // Kode MTM / SKU alfanumerik panjang (mis. 83HX00CKID, FA2900TX, 82YTA07JID)
    if (preg_match_all('/\b[A-Z0-9]{7,16}\b/', $upper, $m2)) {
        foreach ($m2[0] as $t) {
            if (preg_match('/[A-Z]/', $t) && preg_match('/[0-9]/', $t)) {
                $tokens[] = $t;
            }
        }
    }
    return array_values(array_unique(array_filter($tokens)));
}

function agingStripBrandWord(string $namaBarang, string $brand): string
{
    $nm = trim($namaBarang);
    $br = trim($brand);
    if ($br !== '') {
        $nm = (string)preg_replace('/^' . preg_quote($br, '/') . '\b[\s\-:]*/i', '', $nm);
    }
    return trim($nm);
}

/**
 * Hapus akhiran warna (mis. "Blue", "Grey", "- Blue", "Coral Tides") agar varian warna
 * dari model yang sama (mis. "Mybook Hype 1 4GB Blue" <-> "Mybook Hype 1 4GB Grey")
 * tetap cocok saat lookup harga HD/H1/H2.
 */
function agingStripColorSuffix(string $namaBarang): string
{
    $clean = trim($namaBarang);
    if ($clean === '') {
        return '';
    }
    // Hapus format "Nama Model - Warna"
    if (str_contains($clean, ' - ')) {
        $stripped = preg_replace('/\s+-\s+[^-]+$/u', '', $clean);
        if (is_string($stripped) && trim($stripped) !== '') {
            $clean = trim($stripped);
        }
    }
    // Hapus kata warna di akhir nama barang (termasuk warna 2 kata)
    $colorPattern = '/(?:\s+[\(\[]?(?:'
        . 'coral\s+tides|rose\s+sakura|mood\s+lilac|matcha\s+green|neo\s+green|'
        . 'lunar\s+gr[ae]y|cool\s+silver|quiet\s+blue|mixed\s+black|terra\s+cotta|'
        . 'arctic\s+gr[ae]y|luna\s+gr[ae]y|misty\s+gr[ae]y|cloud\s+gr[ae]y|'
        . 'pure\s+silver|fresh\s+blue|light\s+silver|transparent\s+silver|green\s+gr[ae]y|'
        . 'mica\s+silver|matte\s+black|tidal\s+teal|pale\s+purple|seashell|'
        . 'blue|gr[ae]y|silver|black|white|gold|green|pink|red|purple|teal|brown|orange|yellow|biru|abu|hitam|putih|perak|hijau|merah|ungu'
        . ')[\)\]]?)+$/iu';
    $noColor = preg_replace($colorPattern, '', $clean);
    if (is_string($noColor) && trim($noColor) !== '') {
        return trim($noColor);
    }
    return $clean;
}

/**
 * Bangun peta harga HD / H1 / H2 dari tabel `price_list` (dan fallback histori `penjualan` & `laptop_aging`)
 * untuk lookup cepat & akurat per unit Laptop Aging (termasuk beda varian warna).
 */
function agingBuildPriceListPriceMap(PDO $pdo): array
{
    $map = [
        'by_key'       => [],
        'by_base'      => [],
        'by_sku'       => [],
        'fallback_base'=> [],
    ];

    try {
        $hasPl = $pdo->query("SHOW TABLES LIKE 'price_list'")->fetchColumn() !== false;
        if ($hasPl) {
            $rows = $pdo->query("
                SELECT nama_barang, brand, harga_hd, harga_h1, harga_h2
                FROM price_list
                WHERE nama_barang IS NOT NULL AND TRIM(nama_barang) <> ''
                  AND (harga_h2 > 0 OR harga_h1 > 0 OR harga_hd > 0)
            ")->fetchAll();

            foreach ($rows as $r) {
                $nm = trim((string)($r['nama_barang'] ?? ''));
                $br = strtoupper(trim((string)($r['brand'] ?? '')));
                $entry = [
                    'harga_hd' => (float)($r['harga_hd'] ?? 0),
                    'harga_h1' => (float)($r['harga_h1'] ?? 0),
                    'harga_h2' => (float)($r['harga_h2'] ?? 0),
                ];
                $kFull = agingNormModelKey($nm);
                if ($kFull !== '' && !isset($map['by_key'][$kFull])) {
                    $map['by_key'][$kFull] = $entry;
                }
                $stripped = agingStripBrandWord($nm, $br);
                $kStrip = agingNormModelKey($stripped);
                if ($kStrip !== '' && !isset($map['by_key'][$kStrip])) {
                    $map['by_key'][$kStrip] = $entry;
                }
                // Base key tanpa akhiran warna (mis. Mybook Hype 1 4GB Grey -> MYBOOKHYPE14GB)
                $baseNoColor = agingStripColorSuffix($stripped);
                $kBase = agingNormModelKey($baseNoColor);
                if ($kBase !== '' && !isset($map['by_base'][$kBase])) {
                    $map['by_base'][$kBase] = $entry;
                }
                foreach (agingExtractSkuTokens($nm) as $sku) {
                    if (!isset($map['by_sku'][$sku])) {
                        $map['by_sku'][$sku] = $entry;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // Abaikan bila tabel price_list belum ada
    }

    // Fallback tier HD / H1 / H2 dari histori transaksi `penjualan` untuk barang yang sudah tidak ada di price_list aktif
    try {
        $hasSales = $pdo->query("SHOW TABLES LIKE 'penjualan'")->fetchColumn() !== false;
        if ($hasSales) {
            $sRows = $pdo->query("
                SELECT nama_barang, brand, harga_h, qty, jumlah
                FROM penjualan
                WHERE nama_barang IS NOT NULL AND TRIM(nama_barang) <> ''
                  AND qty > 0 AND jumlah > 0
                  AND harga_h IN ('HD', 'H1', 'H2')
                ORDER BY tanggal_transaksi DESC, id DESC
            ")->fetchAll();
            foreach ($sRows as $sr) {
                $nm = trim((string)($sr['nama_barang'] ?? ''));
                $br = strtoupper(trim((string)($sr['brand'] ?? '')));
                $baseKey = agingNormModelKey(agingStripColorSuffix(agingStripBrandWord($nm, $br)));
                if ($baseKey === '') {
                    continue;
                }
                $unitPrice = round(((float)$sr['jumlah']) / max(1, (int)$sr['qty']), 0);
                if ($unitPrice <= 0) {
                    continue;
                }
                if (!isset($map['fallback_base'][$baseKey])) {
                    $map['fallback_base'][$baseKey] = ['harga_hd' => 0.0, 'harga_h1' => 0.0, 'harga_h2' => 0.0];
                }
                $h = strtoupper(trim((string)$sr['harga_h']));
                if ($h === 'HD' && $map['fallback_base'][$baseKey]['harga_hd'] <= 0) {
                    $map['fallback_base'][$baseKey]['harga_hd'] = $unitPrice;
                } elseif ($h === 'H1' && $map['fallback_base'][$baseKey]['harga_h1'] <= 0) {
                    $map['fallback_base'][$baseKey]['harga_h1'] = $unitPrice;
                } elseif ($h === 'H2' && $map['fallback_base'][$baseKey]['harga_h2'] <= 0) {
                    $map['fallback_base'][$baseKey]['harga_h2'] = $unitPrice;
                }
            }
        }
    } catch (Throwable $e) {
        // Abaikan bila tabel penjualan belum siap
    }

    return $map;
}

/**
 * Cari harga HD / H1 / H2 untuk 1 baris Laptop Aging.
 * @return array{harga_hd: float, harga_h1: float, harga_h2: float}
 */
function agingLookupPriceTiers(string $namaBarang, string $brand, array $priceMap): array
{
    $empty = ['harga_hd' => 0.0, 'harga_h1' => 0.0, 'harga_h2' => 0.0];
    if (
        empty($priceMap['by_key']) &&
        empty($priceMap['by_base']) &&
        empty($priceMap['by_sku']) &&
        empty($priceMap['fallback_base'])
    ) {
        return $empty;
    }

    $kFull = agingNormModelKey($namaBarang);
    if ($kFull !== '' && isset($priceMap['by_key'][$kFull])) {
        return $priceMap['by_key'][$kFull];
    }

    $stripped = agingStripBrandWord($namaBarang, $brand);
    $kStrip = agingNormModelKey($stripped);
    if ($kStrip !== '' && isset($priceMap['by_key'][$kStrip])) {
        return $priceMap['by_key'][$kStrip];
    }

    if ($brand !== '') {
        $kWithBrand = agingNormModelKey($brand . ' ' . $namaBarang);
        if ($kWithBrand !== '' && isset($priceMap['by_key'][$kWithBrand])) {
            return $priceMap['by_key'][$kWithBrand];
        }
    }

    // Cocokkan berdasarkan model tanpa warna (mis. Mybook Hype 1 4GB Blue -> Mybook Hype 1 4GB Grey)
    $kBase = agingNormModelKey(agingStripColorSuffix($stripped));
    if ($kBase !== '' && isset($priceMap['by_base'][$kBase])) {
        return $priceMap['by_base'][$kBase];
    }

    // Cocokkan berdasarkan kode SKU unik (mis. A1404VA-VIPS3853M, 83HX00CKID)
    foreach (agingExtractSkuTokens($namaBarang) as $sku) {
        if (isset($priceMap['by_sku'][$sku])) {
            return $priceMap['by_sku'][$sku];
        }
    }

    // Fallback terakhir: histori harga jual HD/H1/H2 dari tabel penjualan (untuk stok aging lama yang sudah tidak ada di price_list)
    if ($kBase !== '' && isset($priceMap['fallback_base'][$kBase])) {
        $fb = $priceMap['fallback_base'][$kBase];
        // Jika H2 belum ada di histori namun H1/HD ada, pastikan tetap tampil harga tertinggi yang tersedia
        if ($fb['harga_h2'] <= 0) {
            $fb['harga_h2'] = $fb['harga_h1'] > 0 ? $fb['harga_h1'] : $fb['harga_hd'];
        }
        return $fb;
    }

    return $empty;
}
