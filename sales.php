<?php
/**
 * Portal Akun Sales — KLA Computer Kediri
 * Hak Akses:
 *   1. Melihat Pencapaian (Rekapitulasi Performa per Sales, H2 Rate Laptop, Komitmen Cross-Selling)
 *   2. Edit Profil (Hanya Nama Lengkap & Password)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/branch.php';

$currentUser = requireAuthPage();
if (($currentUser['role'] ?? '') === 'super_admin') {
    header('Location: index.php');
    exit;
}
$isCsUser = ($currentUser['role'] ?? '') === 'cs';
$branch = getBranchConfig();
$branchNameEsc = htmlspecialchars($branch['branch_name'], ENT_QUOTES, 'UTF-8');
$branchLabelEsc = htmlspecialchars($branch['branch_label'], ENT_QUOTES, 'UTF-8');
$brandNameEsc = htmlspecialchars($branch['brand_name'], ENT_QUOTES, 'UTF-8');
$fullNameEsc = htmlspecialchars($branch['full_name'], ENT_QUOTES, 'UTF-8');
$systemTitleEsc = htmlspecialchars($branch['system_title'], ENT_QUOTES, 'UTF-8');
$logoPathEsc = htmlspecialchars($branch['logo_path'], ENT_QUOTES, 'UTF-8');
$footerCreditEsc = htmlspecialchars($branch['footer_credit'], ENT_QUOTES, 'UTF-8');
$portalTitleLabel = $isCsUser ? 'Portal CS' : 'Portal Sales';
$defaultPageTitle = $isCsUser ? 'Dashboard Store' : 'Pencapaian Sales';
$roleTextLabel = $isCsUser ? 'User CS' : 'User Sales';
$storeTargetFormatted = formatBranchIDR((float)($branch['store_monthly_target'] ?? 2050000000));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#36095d">
    <title><?= $portalTitleLabel ?> — <?= $systemTitleEsc ?></title>
    <link rel="icon" type="image/png" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="shortcut icon" href="favicon.ico?v=<?= filemtime(__DIR__ . '/favicon.ico') ?>">
    <link rel="apple-touch-icon" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.4/dist/jspdf.plugin.autotable.min.js"></script>
</head>
<body>
    <div class="app-shell">
        <!-- Sidebar Akun Sales -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <div class="brand-logo brand-logo-img">
                    <img src="<?= $logoPathEsc ?>" alt="Logo <?= $fullNameEsc ?>">
                </div>
                <div class="brand-text">
                    <span class="brand-name"><?= $brandNameEsc ?></span>
                    <span class="brand-sub"><?= $portalTitleLabel ?> · <?= $branchLabelEsc ?></span>
                </div>
                <button class="sidebar-close" id="btnCloseSidebar" aria-label="Tutup Menu">&times;</button>
            </div>

            <nav class="sidebar-nav">
                <!-- Grup 1: Ringkasan / Kinerja -->
                <div class="nav-group">
                    <div class="nav-label"><?= $isCsUser ? 'Ringkasan Store' : 'Kinerja &amp; Laporan' ?></div>
                    <div class="nav-group-items">
                        <button type="button" class="nav-item nav-btn active" data-view="pencapaian" id="navPencapaian">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>
                            <span><?= $defaultPageTitle ?></span>
                        </button>
                        <?php if (!$isCsUser): ?>
                        <button type="button" class="nav-item nav-btn" data-view="report" id="navReport">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>
                            <span>Report Harian</span>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($isCsUser): ?>
                <!-- Grup 2 (CS): Operasional CS -->
                <div class="nav-group">
                    <div class="nav-label">Operasional CS</div>
                    <div class="nav-group-items">
                        <button type="button" class="nav-item nav-btn" data-view="wa-crm" id="navWaCrm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                            <span>CRM WhatsApp</span>
                        </button>
                        <button type="button" class="nav-item nav-btn" data-view="shift-handover" id="navShiftHandover" title="Serah Terima Setoran Shift">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
                            <span>Setoran Shift CS</span>
                        </button>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Grup Katalog & Stok -->
                <div class="nav-group">
                    <div class="nav-label">Katalog &amp; Stok</div>
                    <div class="nav-group-items">
                        <button type="button" class="nav-item nav-btn" data-view="pricelist" id="navSalesPriceList">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                            <span>Price List</span>
                        </button>
                        <button type="button" class="nav-item nav-btn" data-view="pl-komponen-pc" id="navSalesPlKomponenPc">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><line x1="9" y1="1" x2="9" y2="4"/><line x1="15" y1="1" x2="15" y2="4"/><line x1="9" y1="20" x2="9" y2="23"/><line x1="15" y1="20" x2="15" y2="23"/><line x1="20" y1="9" x2="23" y2="9"/><line x1="20" y1="14" x2="23" y2="14"/><line x1="1" y1="9" x2="4" y2="9"/><line x1="1" y1="14" x2="4" y2="14"/></svg>
                            <span>PL Komponen PC</span>
                        </button>
                        <button type="button" class="nav-item nav-btn" data-view="aging" id="navAging">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <span>List Laptop Aging</span>
                        </button>
                    </div>
                </div>

                <?php if (!$isCsUser): ?>
                <!-- Grup Akun (Sales) -->
                <div class="nav-group">
                    <div class="nav-label">Pengaturan Akun</div>
                    <div class="nav-group-items">
                        <button type="button" class="nav-item nav-btn" data-view="profil" id="navProfil">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <span>Edit Profil</span>
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-user-box">
                    <div class="sidebar-user-info">
                        <strong id="sidebarUserName"><?= htmlspecialchars($currentUser['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <span>@<?= htmlspecialchars($currentUser['username'], ENT_QUOTES, 'UTF-8') ?> · <?= $roleTextLabel ?></span>
                    </div>
                    <a href="logout.php" class="sidebar-logout-btn" title="Keluar / Logout">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    </a>
                </div>
                <div class="db-badge" id="dbStatusBadge">
                    <span class="status-dot"></span>
                    <span id="dbStatusText">Menghubungkan...</span>
                </div>
            </div>
        </aside>

        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <!-- Main Workspace -->
        <div class="main-wrapper">
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" id="btnOpenSidebar" aria-label="Buka Menu">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <div>
                        <h1 class="page-title" id="salesPageTitle"><?= $defaultPageTitle ?></h1>
                        <p class="page-subtitle" id="activePeriodLabel">Memuat data...</p>
                    </div>
                </div>
                <div class="topbar-actions">
                    <div class="topbar-lsi-filter" id="salesGlobalLsiWrap">
                        <label for="salesFilterLsiMode" class="topbar-lsi-label">LSI</label>
                        <select id="salesFilterLsiMode" class="lsi-mode-select" aria-label="Filter Mode Penjualan LSI" title="Tampilkan pencapaian dengan atau tanpa Penjualan LSI">
                            <option value="with_lsi" selected>With LSI</option>
                            <option value="without_lsi">Without LSI</option>
                        </select>
                    </div>
                    <span class="user-greeting-pill">
                        Halo, <strong id="topbarUserName"><?= htmlspecialchars($currentUser['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </span>
                    <a href="logout.php" class="btn btn-outline btn-logout-top" title="Keluar">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span>Logout</span>
                    </a>
                </div>
            </header>

            <main class="content">
                <!-- VIEW 1: PENCAPAIAN -->
                <div id="viewPencapaian" class="sales-view">
                    <!-- Kartu Ungu Mewah: Revenue Hari Ini, H2 Rate Hari Ini & Total Unit Hari Ini -->
                    <section class="dashboard-section">
                        <article class="today-luxury-card">
                            <div class="today-luxury-left">
                                <div class="today-luxury-top">
                                    <span class="today-live-pill">
                                        <span class="today-live-dot"></span>
                                        <span id="salesTodayDatePill">Hari Ini</span>
                                    </span>
                                    <span class="today-luxury-label"><?= $isCsUser ? 'Revenue Hari Ini' : 'Revenue Anda Hari Ini' ?></span>
                                </div>
                                <div class="today-luxury-revenue" id="salesTodayRevenue">Rp 0</div>
                                <div class="today-luxury-meta" id="salesTodayRevenueMeta">0 faktur transaksi · 0 total item</div>
                            </div>

                            <div class="today-luxury-divider" aria-hidden="true"></div>

                            <div class="today-luxury-mid">
                                <div class="today-luxury-h2-head">
                                    <span class="today-luxury-label"><?= $isCsUser ? 'H2 Rate Hari Ini' : 'H2 Rate Anda Hari Ini' ?></span>
                                    <span class="today-h2-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                                    </span>
                                </div>
                                <div class="today-luxury-h2" id="salesTodayH2Rate">0,00%</div>
                                <div class="today-luxury-meta" id="salesTodayH2Detail">H2: 0 · H1: 0 · HD: 0</div>
                            </div>

                            <div class="today-luxury-divider" aria-hidden="true"></div>

                            <div class="today-luxury-right">
                                <div class="today-luxury-unit-head">
                                    <span class="today-luxury-label"><?= $isCsUser ? 'Total Unit Hari Ini' : 'Total Unit Anda Hari Ini' ?></span>
                                    <span class="today-unit-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                                    </span>
                                </div>
                                <div class="today-luxury-unit" id="salesTodayUnit">0 Unit</div>
                                <div class="today-luxury-meta" id="salesTodayUnitDetail">0 Laptop · 0 Tablet · 0 Prosesor · 0 PC/AIO</div>
                            </div>
                        </article>
                    </section>

                    <?php if (!$isCsUser): ?>
                    <!-- Kartu Persegi Panjang: Total Omzet Pribadi Sales & Estimasi Akhir Bulan -->
                    <section class="dashboard-section">
                        <article class="omzet-banner-card">
                            <div class="omzet-banner-left">
                                <div class="omzet-banner-label">
                                    <span class="omzet-rp-badge">Rp</span>
                                    <span>Total Omzet Anda</span>
                                </div>
                                <div class="omzet-banner-value" id="salesTotalOmzet">Rp 0</div>
                            </div>
                            <div class="omzet-banner-divider"></div>
                            <div class="omzet-banner-right">
                                <div class="omzet-banner-sublabel">Estimasi Sampai Akhir Bulan Anda</div>
                                <div class="omzet-banner-est" id="salesEstimasiAkhirBulan">Rp 0</div>
                                <div class="omzet-banner-meta" id="salesEstimasiHari">Berdasarkan 0 / 0 hari berjalan</div>
                            </div>
                        </article>
                    </section>

                    <!-- Note Insight Pribadi Sales: Fokus Aksi Kejar Ketertinggalan (Maksimal 3 Poin) -->
                    <section class="dashboard-section">
                        <article class="sales-insight-card" id="salesPersonalInsightCard">
                            <div class="sales-insight-head">
                                <div class="sales-insight-title-wrap">
                                    <span class="sales-insight-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/></svg>
                                    </span>
                                    <div>
                                        <h3 class="sales-insight-title">Note Insight &amp; Fokus Kejar Target Anda</h3>
                                        <p class="sales-insight-sub" id="salesInsightSubtitle">Rekomendasi aksi prioritas berdasarkan pencapaian bulan berjalan</p>
                                    </div>
                                </div>
                                <span class="sales-insight-pill" id="salesInsightStatusPill">Analisis Aktif</span>
                            </div>
                            <ul class="sales-insight-list" id="salesInsightList">
                                <li class="sales-insight-item">Memuat rekomendasi pencapaian pribadi Anda...</li>
                            </ul>
                        </article>
                    </section>
                    <?php endif; ?>

                    <!-- Kartu On Track Achievement (User CS: Target Toko | User Sales: Target Pribadi) -->
                    <section class="dashboard-section">
                        <article class="ontrack-card" id="salesOnTrackCard">
                            <div class="ontrack-header">
                                <div class="ontrack-title-wrap">
                                    <span class="ontrack-badge-fire" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none">
                                            <path class="flame-outer" d="M12.5 2C12.5 2 18 6.4 18 12.2C18 16.5 15.1 20 11.5 20C7.9 20 5 16.9 5 13C5 10.3 6.5 7.9 8.2 6.5C8.2 6.5 7.9 9.1 9.6 9.9C9.6 9.9 9.2 5.4 12.5 2Z" fill="url(#salesOntrackBadgeGrad)"/>
                                            <path class="flame-inner" d="M11.8 10.2C11.8 10.2 14.6 12.4 14.6 15.1C14.6 17.2 13.2 18.8 11.5 18.8C9.8 18.8 8.5 17.3 8.5 15.4C8.5 13.7 9.7 12.2 11.8 10.2Z" fill="#FEF08A"/>
                                            <defs>
                                                <linearGradient id="salesOntrackBadgeGrad" x1="11.5" y1="2" x2="11.5" y2="20" gradientUnits="userSpaceOnUse">
                                                    <stop offset="0%" stop-color="#FDE047"/>
                                                    <stop offset="48%" stop-color="#FB923C"/>
                                                    <stop offset="100%" stop-color="#DC2626"/>
                                                </linearGradient>
                                            </defs>
                                        </svg>
                                    </span>
                                    <div>
                                        <?php
                                        $salesBulanNames = [
                                            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
                                        ];
                                        $salesOnTrackTitle = 'On Track Achievement ' . ($salesBulanNames[(int)date('n')] ?? date('F')) . ' ' . date('Y');
                                        $salesDisplayName = trim((string)($currentUser['nama_sales'] ?? '')) ?: (string)($currentUser['nama_lengkap'] ?? 'Sales');
                                        $onTrackSubtitleText = $isCsUser
                                            ? ('Pencapaian total omzet menuju target toko ' . $storeTargetFormatted)
                                            : ('Pencapaian omzet ' . $salesDisplayName . ' menuju target pribadi');
                                        ?>
                                        <h3 class="ontrack-title" id="salesOnTrackTitle"><?= htmlspecialchars($salesOnTrackTitle, ENT_QUOTES, 'UTF-8') ?></h3>
                                        <p class="ontrack-subtitle" id="salesOnTrackSubtitle"><?= htmlspecialchars($onTrackSubtitleText, ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>
                                </div>

                                <div class="ontrack-pct-box">
                                    <span class="ontrack-pct-value" id="salesOnTrackPct">0,0%</span>
                                    <span class="ontrack-status-pill" id="salesOnTrackStatusPill">Gaspol Target!</span>
                                </div>
                            </div>

                            <div class="ontrack-numbers-row">
                                <div class="ontrack-metric">
                                    <span class="ontrack-metric-label"><?= $isCsUser ? 'Total Omzet Tercapai' : 'Omzet Anda Tercapai' ?></span>
                                    <strong class="ontrack-metric-val ontrack-val-current" id="salesOnTrackCurrentOmzet">Rp 0</strong>
                                </div>
                                <div class="ontrack-metric ontrack-metric-center">
                                    <span class="ontrack-metric-label" id="salesOnTrackGapLabel">Sisa Menuju Target</span>
                                    <strong class="ontrack-metric-val ontrack-val-gap" id="salesOnTrackGapValue">Rp 0</strong>
                                </div>
                                <div class="ontrack-metric ontrack-metric-right">
                                    <span class="ontrack-metric-label"><?= $isCsUser ? 'Target Toko' : 'Target Anda' ?></span>
                                    <strong class="ontrack-metric-val ontrack-val-target" id="salesOnTrackTargetOmzet"><?= $isCsUser ? htmlspecialchars($storeTargetFormatted, ENT_QUOTES, 'UTF-8') : 'Rp 0' ?></strong>
                                </div>
                            </div>

                            <div class="ontrack-bar-stage" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="salesOnTrackProgressRole" aria-label="<?= $isCsUser ? 'On Track Achievement Target Toko' : 'On Track Achievement Target Sales' ?>">
                                <div class="ontrack-bar-track">
                                    <div class="ontrack-bar-ticks" aria-hidden="true">
                                        <span style="left:25%"></span>
                                        <span style="left:50%"></span>
                                        <span style="left:75%"></span>
                                    </div>
                                    <div class="ontrack-bar-fill" id="salesOnTrackBarFill" style="width: 0%;">
                                        <span class="ontrack-bar-shimmer" aria-hidden="true"></span>
                                        <span class="ontrack-fire-head" aria-hidden="true">
                                            <span class="ontrack-spark s1"></span>
                                            <span class="ontrack-spark s2"></span>
                                            <span class="ontrack-spark s3"></span>
                                            <span class="ontrack-spark s4"></span>
                                            <span class="ontrack-spark s5"></span>
                                            <span class="ontrack-flame-glow"></span>
                                            <svg class="ontrack-flame-svg" viewBox="0 0 28 34" fill="none">
                                                <path class="flame-layer-outer" d="M15.2 1.2C15.2 1.2 24.5 8.6 24.5 18.2C24.5 25.3 19.6 31.2 13.7 31.2C7.8 31.2 3 25.9 3 19.4C3 14.9 5.5 10.9 8.4 8.6C8.4 8.6 7.9 12.8 10.7 14.1C10.7 14.1 9.9 6.8 15.2 1.2Z" fill="url(#salesOntrackTipOuter)"/>
                                                <path class="flame-layer-mid" d="M14.4 9.2C14.4 9.2 20.5 14 20.5 20.1C20.5 24.8 17.5 28.8 13.8 28.8C10.1 28.8 7.2 25.2 7.2 20.8C7.2 17.8 8.9 15.1 10.9 13.5C10.9 13.5 10.7 16.3 12.5 17.1C12.5 17.1 11.9 12.4 14.4 9.2Z" fill="url(#salesOntrackTipMid)"/>
                                                <path class="flame-layer-core" d="M13.9 16.8C13.9 16.8 17.1 19.4 17.1 22.8C17.1 25.4 15.5 27.4 13.7 27.4C11.9 27.4 10.4 25.5 10.4 23.1C10.4 21 11.8 19.1 13.9 16.8Z" fill="#FEF9C3"/>
                                                <defs>
                                                    <linearGradient id="salesOntrackTipOuter" x1="13.7" y1="1.2" x2="13.7" y2="31.2" gradientUnits="userSpaceOnUse">
                                                        <stop offset="0%" stop-color="#FDE047"/>
                                                        <stop offset="45%" stop-color="#F97316"/>
                                                        <stop offset="100%" stop-color="#DC2626"/>
                                                    </linearGradient>
                                                    <linearGradient id="salesOntrackTipMid" x1="13.8" y1="9.2" x2="13.8" y2="28.8" gradientUnits="userSpaceOnUse">
                                                        <stop offset="0%" stop-color="#FEF08A"/>
                                                        <stop offset="55%" stop-color="#FB923C"/>
                                                        <stop offset="100%" stop-color="#EA580C"/>
                                                    </linearGradient>
                                                </defs>
                                            </svg>
                                        </span>
                                    </div>
                                </div>
                                <div class="ontrack-scale-labels" aria-hidden="true">
                                    <span>0%</span>
                                    <span>25%</span>
                                    <span>50%</span>
                                    <span>75%</span>
                                    <span>100%</span>
                                </div>
                            </div>
                        </article>
                    </section>

                    <?php if (!$isCsUser): ?>
                    <!-- 1. Rekapitulasi Performa per Nama Sales -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Rekapitulasi Performa per Nama Sales</h3>
                                    <p class="card-desc">Realisasi Qty Laptop &amp; omzet serta perbandingan terhadap Target Qty Laptop, All Revenue, Laptop (90%), dan Aksesoris (10%)</p>
                                </div>
                                <div class="card-header-actions">
                                    <div class="card-date-filter" data-recap-card="sales_summary">
                                        <svg class="cdf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                        <input type="date" class="cdf-input cdf-from" aria-label="Dari tanggal Performa Sales" title="Dari Tanggal">
                                        <span class="cdf-sep">&ndash;</span>
                                        <input type="date" class="cdf-input cdf-to" aria-label="Sampai tanggal Performa Sales" title="Sampai Tanggal">
                                        <button type="button" class="cdf-btn cdf-today" title="Filter Hari Ini">Hari Ini</button>
                                        <button type="button" class="cdf-btn cdf-reset hidden" title="Kembalikan ke Filter Global">&times;</button>
                                    </div>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table" id="salesSummaryTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th>Nama Sales</th>
                                            <th class="text-right">Qty vs Target Laptop</th>
                                            <th class="text-right">Realisasi vs Target All Revenue</th>
                                            <th class="text-right">Target Laptop (90%)</th>
                                            <th class="text-right">Target Aksesoris (10%)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="salesSummaryBody">
                                        <tr><td colspan="6" class="empty-cell">Memuat data performa sales...</td></tr>
                                    </tbody>
                                    <tfoot id="salesSummaryFoot"></tfoot>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- 2. Rekapitulasi H2 Rate Laptop -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Rekapitulasi H2 Rate Laptop</h3>
                                    <p class="card-desc">Sebaran kuantiti dan persentase HD (termasuk &lt; HD), H1, dan H2 kategori Laptop, Tablet, Prosesor &amp; PC/AIO per Nama Sales</p>
                                </div>
                                <div class="card-header-actions">
                                    <div class="card-date-filter" data-recap-card="h2_rate">
                                        <svg class="cdf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                        <input type="date" class="cdf-input cdf-from" aria-label="Dari tanggal H2 Rate Laptop" title="Dari Tanggal">
                                        <span class="cdf-sep">&ndash;</span>
                                        <input type="date" class="cdf-input cdf-to" aria-label="Sampai tanggal H2 Rate Laptop" title="Sampai Tanggal">
                                        <button type="button" class="cdf-btn cdf-today" title="Filter Hari Ini">Hari Ini</button>
                                        <button type="button" class="cdf-btn cdf-reset hidden" title="Kembalikan ke Filter Global">&times;</button>
                                    </div>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table" id="h2RateTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th>Nama Sales</th>
                                            <th class="text-right">HD <span style="font-weight:500;text-transform:none">(+&lt;HD)</span></th>
                                            <th class="text-right">H1</th>
                                            <th class="text-right">H2</th>
                                            <th class="text-right">QTY</th>
                                            <th class="text-right">Persentase HD</th>
                                            <th class="text-right">Persentase H1</th>
                                            <th class="text-right">Persentase H2</th>
                                        </tr>
                                    </thead>
                                    <tbody id="h2RateBody">
                                        <tr><td colspan="9" class="empty-cell">Memuat data H2 Rate Laptop...</td></tr>
                                    </tbody>
                                    <tfoot id="h2RateFoot"></tfoot>
                                </table>
                            </div>
                        </div>
                    </section>

                    <!-- 3. Rekapitulasi Komitmen Cross-Selling per Sales (3 Kartu) -->
                    <section class="dashboard-section">
                        <div class="section-banner-head">
                            <div>
                                <h2 class="section-heading">Rekapitulasi Komitmen Cross-Selling per Sales</h2>
                                <p class="card-desc">Monitoring pencapaian target komitmen KLA Care / Protect, Anti Virus Norton, dan Screen Guard</p>
                            </div>
                        </div>

                        <div class="cross-selling-grid">
                            <!-- Kartu 1: KLA Care / Protect -->
                            <article class="card cs-card cs-card-indigo">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">KLA Care / Protect</h3>
                                        <p class="card-desc">Total Qty KLA Care &amp; KLA Protect (hanya berbayar)</p>
                                    </div>
                                    <span class="kpi-icon icon-indigo">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                    </span>
                                </div>
                                <div class="card-date-filter card-date-filter-compact" data-recap-card="cs_kla">
                                    <svg class="cdf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <input type="date" class="cdf-input cdf-from" aria-label="Dari tanggal KLA Care" title="Dari Tanggal">
                                    <span class="cdf-sep">&ndash;</span>
                                    <input type="date" class="cdf-input cdf-to" aria-label="Sampai tanggal KLA Care" title="Sampai Tanggal">
                                    <button type="button" class="cdf-btn cdf-today" title="Filter Hari Ini">Hari Ini</button>
                                    <button type="button" class="cdf-btn cdf-reset hidden" title="Kembalikan ke Filter Global">&times;</button>
                                </div>
                                <div class="table-responsive">
                                    <table class="data-table data-table-compact">
                                        <thead>
                                            <tr>
                                                <th>Nama Sales</th>
                                                <th class="text-right">Target</th>
                                                <th class="text-right">Realisasi</th>
                                                <th class="text-right">Pencapaian</th>
                                            </tr>
                                        </thead>
                                        <tbody id="csKlaBody">
                                            <tr><td colspan="4" class="empty-cell">Memuat data...</td></tr>
                                        </tbody>
                                        <tfoot id="csKlaFoot"></tfoot>
                                    </table>
                                </div>
                            </article>

                            <!-- Kartu 2: Anti Virus Norton -->
                            <article class="card cs-card cs-card-amber">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Anti Virus Norton</h3>
                                        <p class="card-desc">Total Qty Norton 360 1Y &amp; 3Y (berbayar &amp; tidak berbayar)</p>
                                    </div>
                                    <span class="kpi-icon icon-amber">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    </span>
                                </div>
                                <div class="card-date-filter card-date-filter-compact" data-recap-card="cs_norton">
                                    <svg class="cdf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <input type="date" class="cdf-input cdf-from" aria-label="Dari tanggal Norton" title="Dari Tanggal">
                                    <span class="cdf-sep">&ndash;</span>
                                    <input type="date" class="cdf-input cdf-to" aria-label="Sampai tanggal Norton" title="Sampai Tanggal">
                                    <button type="button" class="cdf-btn cdf-today" title="Filter Hari Ini">Hari Ini</button>
                                    <button type="button" class="cdf-btn cdf-reset hidden" title="Kembalikan ke Filter Global">&times;</button>
                                </div>
                                <div class="table-responsive">
                                    <table class="data-table data-table-compact">
                                        <thead>
                                            <tr>
                                                <th>Nama Sales</th>
                                                <th class="text-right">Target</th>
                                                <th class="text-right">Realisasi</th>
                                                <th class="text-right">Pencapaian</th>
                                            </tr>
                                        </thead>
                                        <tbody id="csNortonBody">
                                            <tr><td colspan="4" class="empty-cell">Memuat data...</td></tr>
                                        </tbody>
                                        <tfoot id="csNortonFoot"></tfoot>
                                    </table>
                                </div>
                            </article>

                            <!-- Kartu 3: Screen Guard -->
                            <article class="card cs-card cs-card-emerald">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Screen Guard</h3>
                                        <p class="card-desc">Total Qty semua jenis Screen Guard (berbayar &amp; tidak berbayar)</p>
                                    </div>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                                    </span>
                                </div>
                                <div class="card-date-filter card-date-filter-compact" data-recap-card="cs_sg">
                                    <svg class="cdf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <input type="date" class="cdf-input cdf-from" aria-label="Dari tanggal Screen Guard" title="Dari Tanggal">
                                    <span class="cdf-sep">&ndash;</span>
                                    <input type="date" class="cdf-input cdf-to" aria-label="Sampai tanggal Screen Guard" title="Sampai Tanggal">
                                    <button type="button" class="cdf-btn cdf-today" title="Filter Hari Ini">Hari Ini</button>
                                    <button type="button" class="cdf-btn cdf-reset hidden" title="Kembalikan ke Filter Global">&times;</button>
                                </div>
                                <div class="table-responsive">
                                    <table class="data-table data-table-compact">
                                        <thead>
                                            <tr>
                                                <th>Nama Sales</th>
                                                <th class="text-right">Target</th>
                                                <th class="text-right">Realisasi</th>
                                                <th class="text-right">Pencapaian</th>
                                            </tr>
                                        </thead>
                                        <tbody id="csScreenGuardBody">
                                            <tr><td colspan="4" class="empty-cell">Memuat data...</td></tr>
                                        </tbody>
                                        <tfoot id="csScreenGuardFoot"></tfoot>
                                    </table>
                                </div>
                            </article>
                        </div>
                    </section>
                    <?php endif; ?>
                </div>

                <?php if (!$isCsUser): ?>
                <!-- VIEW 2: REPORT HARIAN -->
                <div id="viewReport" class="sales-view hidden">
                    <div class="report-grid">
                        <!-- Panel Pengaturan & Input Manual -->
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Pengaturan Report Harian</h3>
                                    <p class="card-desc">Data omzet, target, dan faktur ditarik otomatis dari database; lengkapi data Leads &amp; Reason No Deal di bawah</p>
                                </div>
                            </div>

                            <div class="target-form">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="repDate">Tanggal Report</label>
                                        <input type="date" id="repDate" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label for="repSalesSelect">Nama Sales</label>
                                        <select id="repSalesSelect" class="form-control"></select>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="checkbox-inline-label">
                                        <input type="checkbox" id="repIncludeBonus">
                                        <span>Sertakan item bonus (Rp 0) pada daftar faktur</span>
                                    </label>
                                </div>

                                <div class="target-subdivider">Input Manual — *LAPTOP* (Sinkron Convertion Leads Admin)</div>

                                <div class="form-row form-row-3">
                                    <div class="form-group">
                                        <label for="repLeads">LEADS LAPTOP</label>
                                        <input type="number" id="repLeads" class="form-control num-acct" min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label for="repDeal">DEAL</label>
                                        <input type="number" id="repDeal" class="form-control num-acct" value="0" readonly tabindex="-1" style="background: rgba(16, 185, 129, 0.1); color: #047857; font-weight: 700; cursor: not-allowed;">
                                    </div>
                                    <div class="form-group">
                                        <label for="repNoDeal">LOSS</label>
                                        <input type="number" id="repNoDeal" class="form-control num-acct" min="0" max="50" step="1" value="0" placeholder="0">
                                    </div>
                                </div>
                                <span class="field-help" style="margin-top:-6px"><strong>LEADS LAPTOP</strong> &amp; <strong>LOSS</strong> diisi manual; <strong>DEAL</strong> otomatis dari total penjualan laptop hari ini. Mengisi angka <strong>LOSS</strong> akan memunculkan kolom <em>Jenis Loss</em> &amp; <em>Keterangan Loss</em> otomatis.</span>

                                <!-- Container Dinamis Baris Loss (muncul sebanyak angka di kolom LOSS) -->
                                <div id="repLossRowsWrap" class="rep-loss-wrap hidden">
                                    <div class="rep-loss-head">
                                        <span>Detail Loss Laptop (<strong id="repLossCountLabel">0</strong>)</span>
                                        <span class="rep-loss-req-note">* Jenis Loss &amp; Keterangan Loss wajib diisi</span>
                                    </div>
                                    <div id="repLossRowsContainer" class="rep-loss-rows"></div>
                                </div>

                                <div class="form-group" style="margin-top:2px;">
                                    <button type="button" class="btn btn-primary btn-sm" id="btnRepClSaveAll" style="width:100%;justify-content:center;">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                        <span id="btnRepClSaveAllText">Simpan Convertion Leads Laptop</span>
                                    </button>
                                </div>
                                <textarea id="repReasonNoDeal" class="hidden" readonly></textarea>

                                <div class="target-subdivider">Input Manual — *AKSESORIS*</div>

                                <div class="form-row form-row-3">
                                    <div class="form-group">
                                        <label for="repLeadsAcc">LEADS AKSESORIS</label>
                                        <input type="number" id="repLeadsAcc" class="form-control num-acct" min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label for="repDealAcc">DEAL</label>
                                        <input type="number" id="repDealAcc" class="form-control num-acct" min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label for="repNoDealAcc">NO DEAL</label>
                                        <input type="number" id="repNoDealAcc" class="form-control num-acct" min="0" step="1" placeholder="0">
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="repReasonNoDealAcc">REASON NO DEAL AKSESORIS</label>
                                    <textarea id="repReasonNoDealAcc" class="form-control report-reason-input" rows="3" placeholder="- Contoh: Aksesoris yang dicari sedang kosong"></textarea>
                                </div>

                                <div class="target-subdivider">Input Google Review (Sinkron Admin)</div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="repGrToday">JUMLAH GOOGLE REVIEW HARI INI</label>
                                        <div class="gr-stepper-wrap">
                                            <button type="button" class="btn btn-outline btn-sm gr-step-btn" id="btnRepGrMinus" aria-label="Kurangi">-</button>
                                            <input type="number" id="repGrToday" class="form-control num-acct gr-count-input" min="0" step="1" value="0" inputmode="numeric">
                                            <button type="button" class="btn btn-outline btn-sm gr-step-btn" id="btnRepGrPlus" aria-label="Tambah">+</button>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="repGrTotal">TOTAL GOOGLE REVIEW BULAN INI</label>
                                        <input type="number" id="repGrTotal" class="form-control num-acct" value="0" readonly disabled tabindex="-1" style="background: rgba(148, 163, 184, 0.14); cursor: not-allowed; font-weight: 700;">
                                    </div>
                                </div>
                                <div class="form-group" style="margin-top:-2px;">
                                    <button type="button" class="btn btn-primary btn-sm" id="btnSaveGrToday" title="Simpan Google Review ke Rekap Google Review Admin" style="width:100%;justify-content:center;">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                        <span id="btnSaveGrTodayText">Simpan Google Review</span>
                                    </button>
                                </div>
                                <span class="field-help" style="margin-top:-4px">Tersimpan langsung ke menu <strong>Rekap Google Review</strong> Admin untuk tanggal &amp; nama sales terpilih.</span>
                            </div>
                        </div>

                        <!-- Panel Preview Hasil Report & Copy Text -->
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Preview Hasil Report</h3>
                                    <p class="card-desc" id="repSummaryInfo">Siap disalin ke WhatsApp / grup laporan harian</p>
                                </div>
                                <button type="button" class="btn btn-primary" id="btnCopyReport">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                    <span id="btnCopyReportText">Copy Text</span>
                                </button>
                            </div>

                            <textarea id="repOutputText" class="form-control report-preview-box" rows="22" spellcheck="false"></textarea>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- VIEW 3: LIST LAPTOP AGING (READ-ONLY: LIHAT DAFTAR & FILTER SAJA) -->
                <div id="viewAging" class="sales-view hidden">
                    <!-- 4 Kartu Ringkasan: Total Unit Aging, Stok Belum Terjual, Stok Sudah Terjual, Best Sell Out Aging -->
                    <section class="dashboard-section">
                        <div class="kpi-grid">
                            <article class="kpi-card kpi-primary">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Unit Aging</span>
                                    <span class="kpi-icon">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="salesAgingKpiTotal">0 Unit</div>
                                <div class="kpi-sub" id="salesAgingKpiPeriodeInfo">Memuat data laptop aging...</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Stok Belum Terjual</span>
                                    <span class="kpi-icon icon-amber">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="salesAgingKpiTersedia">0 Unit</div>
                                <div class="kpi-sub" id="salesAgingKpiTersediaPct">0,00% dari total aging</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Stok Sudah Terjual</span>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="salesAgingKpiTerjual">0 Unit</div>
                                <div class="kpi-sub" id="salesAgingKpiTerjualPct">0,00% dari total aging</div>
                            </article>

                            <article class="kpi-card kpi-best-aging">
                                <div class="kpi-head">
                                    <span class="kpi-label">Best Sell Out Aging</span>
                                    <span class="kpi-icon icon-gold">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value kpi-value-name" id="salesAgingKpiBestName">-</div>
                                <div class="kpi-sub" id="salesAgingKpiBestSub">Belum ada penjualan aging</div>
                            </article>
                        </div>
                    </section>

                    <!-- Filter Khusus List Laptop Aging -->
                    <section class="filter-card">
                        <div class="filter-grid filter-grid-3">
                            <div class="filter-group">
                                <label for="salesAgingFilterBrand">Brand / Merk</label>
                                <select id="salesAgingFilterBrand" class="form-control">
                                    <option value="ALL">Semua Brand</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="salesAgingFilterStatus">Status Unit</label>
                                <select id="salesAgingFilterStatus" class="form-control">
                                    <option value="ALL">Semua Status</option>
                                    <option value="available">Stok Belum Terjual</option>
                                    <option value="priority">Aging Prioritas (&gt;150 Hari)</option>
                                    <option value="sold">Stok Sudah Terjual</option>
                                </select>
                            </div>
                            <div class="filter-group filter-search">
                                <label for="salesAgingFilterSearch">Cari Nama Barang / SN / Spek / Sales</label>
                                <div class="search-input-wrap">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="salesAgingFilterSearch" class="form-control" placeholder="Contoh: Ideapad, Aspire, SN, RTX4050...">
                                </div>
                            </div>
                        </div>
                        <div class="filter-footer">
                            <div class="active-filter-chips" id="salesAgingBrandChips">
                                <span class="filter-chip-muted">Memuat rekap brand...</span>
                            </div>
                            <button type="button" class="btn btn-ghost btn-sm" id="btnSalesAgingReset">Reset Filter</button>
                        </div>
                    </section>

                    <!-- Tabel Daftar Laptop Aging (Read-Only) -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header table-header-flex">
                                <div>
                                    <h3 class="card-title">Daftar Unit Laptop Aging</h3>
                                    <p class="card-desc" id="salesAgingCountInfo">Memuat daftar laptop aging...</p>
                                </div>
                                <div class="table-controls">
                                    <label class="inline-label">
                                        Tampilkan
                                        <select id="salesAgingPerPage" class="form-control form-control-sm">
                                            <option value="25" selected>25</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                            <option value="ALL">Semua</option>
                                        </select>
                                        baris
                                    </label>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="salesAgingTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no sortable" data-saging-sort="no_urut">No <span class="sort-icon"></span></th>
                                            <th class="sortable" data-saging-sort="nama_barang">Nama Barang &amp; Spesifikasi <span class="sort-icon"></span></th>
                                            <th class="sortable" data-saging-sort="brand">Brand <span class="sort-icon"></span></th>
                                            <th>SN</th>
                                            <th class="sortable text-right" data-saging-sort="umur_hari">Umur SN <span class="sort-icon"></span></th>
                                            <th class="sortable text-right" data-saging-sort="harga">Harga <span class="sort-icon"></span></th>
                                            <th class="sortable" data-saging-sort="sales">Status / Sales <span class="sort-icon"></span></th>
                                        </tr>
                                    </thead>
                                    <tbody id="salesAgingTableBody">
                                        <tr><td colspan="7" class="empty-cell">Memuat daftar laptop aging...</td></tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pagination-bar">
                                <div class="pagination-info" id="salesAgingPaginationInfo">Menampilkan 0 unit</div>
                                <div class="pagination-controls" id="salesAgingPaginationControls"></div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- VIEW 3B: PRICE LIST CABANG KEDIRI (READ-ONLY SALES) -->
                <div id="viewSalesPriceList" class="sales-view hidden">
                    <section class="dashboard-section">
                        <div class="kpi-grid kpi-grid-3">
                            <article class="kpi-card kpi-primary">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Produk <?= $branchNameEsc ?></span>
                                    <span class="kpi-icon">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="splKpiTotal">0 Item</div>
                                <div class="kpi-sub" id="splKpiStok">Total stok tersedia: 0 unit</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Kategori &amp; Brand</span>
                                    <span class="kpi-icon icon-indigo">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="splKpiKategori">0 Kategori</div>
                                <div class="kpi-sub" id="splKpiBrand">0 brand terdaftar</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Update Terakhir ERP</span>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value kpi-value-name" id="splKpiLastSync">-</div>
                                <div class="kpi-sub">Price List <?= $branchLabelEsc ?></div>
                            </article>
                        </div>
                    </section>

                    <section class="filter-card">
                        <div class="pl-filter-grid">
                            <div class="filter-group">
                                <label for="splFilterKategori">Kategori Barang</label>
                                <select id="splFilterKategori" class="form-control">
                                    <option value="ALL">Semua Kategori</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="splFilterBrand">Brand / Merk</label>
                                <select id="splFilterBrand" class="form-control">
                                    <option value="ALL">Semua Brand</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="splFilterLaptopAging">Laptop</label>
                                <select id="splFilterLaptopAging" class="form-control">
                                    <option value="all">Semua Produk</option>
                                    <option value="aging">Aging</option>
                                    <option value="non_aging">Non-Aging</option>
                                </select>
                            </div>
                            <div class="filter-group filter-search">
                                <label for="splFilterSearch">Cari Nama Barang / Spesifikasi</label>
                                <div class="search-input-wrap">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="splFilterSearch" class="form-control" placeholder="Cari laptop, monitor, aksesoris...">
                                </div>
                            </div>
                            <div class="pl-filter-actions">
                                <button type="button" class="btn btn-ghost btn-sm" id="btnSplResetFilters">Reset Filter</button>
                            </div>
                        </div>
                    </section>

                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Daftar Price List — <?= $branchLabelEsc ?></h3>
                                    <p class="card-desc">Referensi harga <?= $isCsUser ? 'HD, H1 &amp; H2' : 'H1 &amp; H2' ?> beserta spesifikasi dan stok <?= $branchLabelEsc ?></p>
                                </div>
                                <div class="card-header-actions">
                                    <div class="table-controls">
                                        <label class="inline-label">
                                            Tampilkan
                                            <select id="splPerPage" class="form-control form-control-sm">
                                                <option value="50" selected>50</option>
                                                <option value="100">100</option>
                                                <option value="ALL">Semua</option>
                                            </select>
                                        </label>
                                    </div>
                                    <button type="button" class="btn btn-primary btn-sm" id="btnSalesDownloadPlPdf" title="Download Price List (.PDF)">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                        <span>Download PDF</span>
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="splTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th class="sortable" data-spl-sort="kategori">Kategori <span class="sort-icon"></span></th>
                                            <th class="sortable" data-spl-sort="brand">Brand <span class="sort-icon"></span></th>
                                            <th class="sortable" data-spl-sort="nama_barang">Nama Barang &amp; Spesifikasi <span class="sort-icon"></span></th>
                                            <th class="sortable text-center" data-spl-sort="stok">Stok <span class="sort-icon"></span></th>
                                            <?php if ($isCsUser): ?>
                                            <th class="sortable text-right" data-spl-sort="harga_hd">HD <span class="sort-icon"></span></th>
                                            <?php endif; ?>
                                            <th class="sortable text-right" data-spl-sort="harga_h1">H1 <span class="sort-icon"></span></th>
                                            <th class="sortable text-right" data-spl-sort="harga_h2">H2 <span class="sort-icon"></span></th>
                                        </tr>
                                    </thead>
                                    <tbody id="splTableBody">
                                        <tr><td colspan="<?= $isCsUser ? 8 : 7 ?>" class="empty-cell">Memuat data Price List <?= $branchLabelEsc ?>...</td></tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pagination-bar">
                                <div class="pagination-info" id="splPaginationInfo">Menampilkan 0 item</div>
                                <div class="pagination-controls" id="splPaginationControls"></div>
                            </div>
                        </div>
                    </section>
                </div>

                <?php if ($isCsUser): ?>
                <?php
                $shRenderPart = 'view';
                $shViewClass = 'sales-view hidden';
                require __DIR__ . '/includes/shift_handover_view.php';
                $waCrmRenderPart = 'view';
                $waCrmViewClass = 'sales-view hidden';
                require __DIR__ . '/includes/wa_crm_view.php';
                ?>
                <?php endif; ?>

                <?php require __DIR__ . '/includes/pl_komponen_pc_view.php'; ?>

                <?php if (!$isCsUser): ?>
                <!-- VIEW 4: EDIT PROFIL (HANYA NAMA & PASSWORD) -->
                <div id="viewProfil" class="sales-view hidden">
                    <div class="profile-card-wrap">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Edit Profil Akun</h3>
                                    <p class="card-desc">Anda dapat mengubah Nama Lengkap dan Password login Anda di sini</p>
                                </div>
                            </div>

                            <form id="profileForm" class="target-form">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="profUsername">Username</label>
                                        <input
                                            type="text"
                                            id="profUsername"
                                            class="form-control"
                                            value="<?= htmlspecialchars($currentUser['username'], ENT_QUOTES, 'UTF-8') ?>"
                                            readonly
                                            disabled
                                        >
                                        <span class="field-help">Username hanya dapat diubah oleh Super Admin</span>
                                    </div>
                                    <div class="form-group">
                                        <label for="profNamaSales">Nama Sales Terhubung</label>
                                        <input
                                            type="text"
                                            id="profNamaSales"
                                            class="form-control"
                                            value="<?= htmlspecialchars($currentUser['nama_sales'] ?? '-', ENT_QUOTES, 'UTF-8') ?>"
                                            readonly
                                            disabled
                                        >
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="profNamaLengkap">Nama Lengkap <span class="req">*</span></label>
                                    <input
                                        type="text"
                                        id="profNamaLengkap"
                                        name="nama_lengkap"
                                        class="form-control"
                                        value="<?= htmlspecialchars($currentUser['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>"
                                        required
                                        maxlength="150"
                                    >
                                </div>

                                <div class="target-subdivider">Ganti Password (Opsional)</div>

                                <div class="form-group">
                                    <label for="profCurrentPassword">Password Lama</label>
                                    <input
                                        type="password"
                                        id="profCurrentPassword"
                                        name="current_password"
                                        class="form-control"
                                        placeholder="Wajib diisi jika ingin mengubah password"
                                        autocomplete="current-password"
                                    >
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="profNewPassword">Password Baru</label>
                                        <input
                                            type="password"
                                            id="profNewPassword"
                                            name="new_password"
                                            class="form-control"
                                            placeholder="Minimal 6 karakter"
                                            autocomplete="new-password"
                                        >
                                    </div>
                                    <div class="form-group">
                                        <label for="profConfirmPassword">Konfirmasi Password Baru</label>
                                        <input
                                            type="password"
                                            id="profConfirmPassword"
                                            name="confirm_password"
                                            class="form-control"
                                            placeholder="Ulangi password baru"
                                            autocomplete="new-password"
                                        >
                                    </div>
                                </div>

                                <div class="target-form-actions">
                                    <button type="submit" class="btn btn-primary" id="btnSaveProfile">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                        <span>Simpan Perubahan</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <footer class="app-footer">
                    <span><?= $systemTitleEsc ?></span>
                    <span class="app-footer-sep">&middot;</span>
                    <span><?= $footerCreditEsc ?></span>
                </footer>
            </main>
        </div>
    </div>

    <!-- Modal: Pilih Tier Harga & Download Price List PDF (CS: HD, H1, H2 · Sales: H1 & H2) -->
    <div class="modal-overlay hidden" id="splDownloadPdfModal" role="dialog" aria-modal="true" aria-labelledby="splPdfModalTitle">
        <div class="modal-card modal-card-sm">
            <div class="modal-header">
                <div>
                    <h3 id="splPdfModalTitle">Download Price List (.PDF)</h3>
                    <p class="modal-subtitle">Pilih tier harga yang ingin ditampilkan di dokumen PDF</p>
                </div>
                <button type="button" class="modal-close" id="btnCloseSplPdfModal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="pl-pdf-tier-grid">
                    <?php if ($isCsUser): ?>
                    <label class="pl-pdf-tier-option">
                        <input type="checkbox" id="splPdfOptHd" value="hd" checked>
                        <div class="pl-pdf-tier-body">
                            <strong>Price List HD</strong>
                            <span>Harga Dasar / Dealer</span>
                        </div>
                    </label>
                    <?php endif; ?>
                    <label class="pl-pdf-tier-option">
                        <input type="checkbox" id="splPdfOptH1" value="h1" checked>
                        <div class="pl-pdf-tier-body">
                            <strong>Price List H1</strong>
                            <span>Harga Tengah</span>
                        </div>
                    </label>
                    <label class="pl-pdf-tier-option">
                        <input type="checkbox" id="splPdfOptH2" value="h2" checked>
                        <div class="pl-pdf-tier-body">
                            <strong>Price List H2</strong>
                            <span>Harga Pricetag / Tinggi</span>
                        </div>
                    </label>
                </div>
                <div class="modal-hint" id="splPdfFilterSummary">
                    Mengunduh seluruh produk sesuai filter aktif pada menu Price List.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" id="btnCancelSplPdfModal">Batal</button>
                <button type="button" class="btn btn-primary" id="btnConfirmSalesDownloadPlPdf">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span id="btnConfirmSalesDownloadPlPdfText">Download .PDF</span>
                </button>
            </div>
        </div>
    </div>

    <?php if ($isCsUser): ?>
    <?php
    $shRenderPart = 'modal';
    require __DIR__ . '/includes/shift_handover_view.php';
    $waCrmRenderPart = 'modal';
    require __DIR__ . '/includes/wa_crm_view.php';
    ?>
    <?php endif; ?>

    <div class="toast-container" id="toastContainer"></div>

    <script>
        window.APP_CONFIG = <?= json_encode(getBranchPublicConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        window.CURRENT_USER = <?= json_encode($currentUser, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="assets/js/price_list_pdf.js?v=<?= filemtime(__DIR__ . '/assets/js/price_list_pdf.js') ?>"></script>
    <script src="assets/js/pl_komponen_pc.js?v=<?= filemtime(__DIR__ . '/assets/js/pl_komponen_pc.js') ?>"></script>
    <?php if ($isCsUser): ?>
    <script src="assets/js/shift_handover.js?v=<?= filemtime(__DIR__ . '/assets/js/shift_handover.js') ?>"></script>
    <script src="assets/js/wa_crm.js?v=<?= filemtime(__DIR__ . '/assets/js/wa_crm.js') ?>"></script>
    <?php endif; ?>
    <script src="assets/js/sales.js?v=<?= filemtime(__DIR__ . '/assets/js/sales.js') ?>"></script>
</body>
</html>
