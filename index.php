<?php
/**
 * Dashboard Penjualan — KLA Computer Kediri
 * Teknologi: PHP, HTML5, CSS3, JavaScript (Chart.js), MySQL / MariaDB (phpMyAdmin)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/branch.php';

$currentUser = requireAuthPage();
$isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';
if (!$isSuperAdmin) {
    header('Location: sales.php');
    exit;
}
$roleLabel = 'Super Admin';
$branch = getBranchConfig();
$branchNameEsc = htmlspecialchars($branch['branch_name'], ENT_QUOTES, 'UTF-8');
$branchLabelEsc = htmlspecialchars($branch['branch_label'], ENT_QUOTES, 'UTF-8');
$brandNameEsc = htmlspecialchars($branch['brand_name'], ENT_QUOTES, 'UTF-8');
$fullNameEsc = htmlspecialchars($branch['full_name'], ENT_QUOTES, 'UTF-8');
$systemTitleEsc = htmlspecialchars($branch['system_title'], ENT_QUOTES, 'UTF-8');
$kodeCabangEsc = htmlspecialchars($branch['kode_cabang'], ENT_QUOTES, 'UTF-8');
$kodeMpEsc = htmlspecialchars($branch['kode_marketplace'], ENT_QUOTES, 'UTF-8');
$storeTargetFmtEsc = htmlspecialchars(formatBranchIDR($branch['store_monthly_target']), ENT_QUOTES, 'UTF-8');
$logoPathEsc = htmlspecialchars($branch['logo_path'], ENT_QUOTES, 'UTF-8');
$footerCreditEsc = htmlspecialchars($branch['footer_credit'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#36095d">
    <title>Super Admin — <?= $systemTitleEsc ?></title>
    <link rel="icon" type="image/png" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="shortcut icon" href="favicon.ico?v=<?= filemtime(__DIR__ . '/favicon.ico') ?>">
    <link rel="apple-touch-icon" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.4/dist/jspdf.plugin.autotable.min.js"></script>
</head>
<body>
    <div class="app-shell">
        <!-- Sidebar Navigation -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <div class="brand-logo brand-logo-img">
                    <img src="<?= $logoPathEsc ?>" alt="Logo <?= $fullNameEsc ?>">
                </div>
                <div class="brand-text">
                    <span class="brand-name"><?= $brandNameEsc ?></span>
                    <span class="brand-sub"><?= $branchLabelEsc ?></span>
                </div>
                <button class="sidebar-close" id="btnCloseSidebar" aria-label="Tutup Menu">&times;</button>
            </div>

            <nav class="sidebar-nav">
                <!-- Grup 1: Dashboard & Analitik -->
                <div class="nav-group" data-nav-group="analitik">
                    <button type="button" class="nav-group-toggle" aria-expanded="true">
                        <span class="nav-label">Dashboard &amp; Analitik</span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="nav-group-items">
                        <a href="#section-overview" class="nav-item active" data-section="overview">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                            <span>Ringkasan Dashboard</span>
                        </a>
                        <a href="#section-sales" class="nav-item" data-section="sales">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <span>Performa Sales</span>
                        </a>
                        <a href="#section-h2-rate" class="nav-item" data-section="h2-rate">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>
                            <span>H2 Rate Laptop</span>
                        </a>
                        <a href="#section-cross-selling" class="nav-item" data-section="cross-selling">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
                            <span>Komitmen Cross-Selling</span>
                        </a>
                    </div>
                </div>

                <!-- Grup 2: Laporan & Stok -->
                <div class="nav-group" data-nav-group="laporan-stok">
                    <button type="button" class="nav-group-toggle" aria-expanded="true">
                        <span class="nav-label">Laporan &amp; Stok</span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="nav-group-items">
                        <?php if ($isSuperAdmin): ?>
                        <a href="#price-list" class="nav-item" data-section="price-list" id="navPriceList">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                            <span>Price List</span>
                        </a>
                        <a href="#laptop-aging" class="nav-item" data-section="laptop-aging" id="navLaptopAging">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <span>List Laptop Aging</span>
                        </a>
                        <a href="#preview-report-sales" class="nav-item" data-section="preview-report-sales" id="navPreviewReports">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>
                            <span>Preview Report Sales</span>
                        </a>
                        <a href="#convertion-leads" class="nav-item" data-section="convertion-leads" id="navConvertionLeads">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                            <span>Convertion Leads Sales</span>
                        </a>
                        <a href="#rekap-google-review" class="nav-item" data-section="rekap-google-review" id="navRekapGoogleReview">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <span>Rekap Google Review</span>
                        </a>
                        <a href="#penjualan-lsi" class="nav-item" data-section="penjualan-lsi" id="navPenjualanLsi">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                            <span>Penjualan LSI</span>
                        </a>
                        <a href="#shift-handover" class="nav-item" data-section="shift-handover" id="navShiftHandover">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
                            <span>Serah Terima Setoran Shift</span>
                        </a>
                        <a href="#report-soa" class="nav-item" data-section="report-soa" id="navReportSoa">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 3v9l6 3"/><path d="M3.6 9h4.4"/></svg>
                            <span>Report SOA</span>
                        </a>
                        <a href="#wa-crm" class="nav-item" data-section="wa-crm" id="navWaCrm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                            <span>CRM WhatsApp</span>
                        </a>
                        <?php endif; ?>
                        <a href="#section-transactions" class="nav-item" data-section="transactions">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/></svg>
                            <span>Data Transaksi</span>
                        </a>
                    </div>
                </div>

                <?php if ($isSuperAdmin): ?>
                <!-- Grup 3: Manajemen Tim -->
                <div class="nav-group" data-nav-group="manajemen">
                    <button type="button" class="nav-group-toggle" aria-expanded="true">
                        <span class="nav-label">Manajemen Tim</span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="nav-group-items">
                        <a href="#target-sales" class="nav-item" data-section="target-sales" id="navTargetSales">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></svg>
                            <span>Isi Target Sales</span>
                        </a>
                        <a href="#section-users" class="nav-item" data-section="users">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                            <span>Kelola Akun</span>
                        </a>
                    </div>
                </div>

                <!-- Grup 4: Aksi Cepat -->
                <div class="nav-group" data-nav-group="aksi-cepat">
                    <button type="button" class="nav-group-toggle" aria-expanded="true">
                        <span class="nav-label">Aksi Cepat</span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="nav-group-items">
                        <button type="button" class="nav-item nav-btn nav-item-accent" id="navBtnSyncErp">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                            <span>Sync ERP Sekarang</span>
                        </button>
                        <button type="button" class="nav-item nav-btn" id="navBtnImport">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            <span>Upload Excel / CSV</span>
                        </button>
                        <button type="button" class="nav-item nav-btn" id="navBtnAdd">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
                            <span>Tambah Transaksi</span>
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-user-box">
                    <div class="sidebar-user-info">
                        <strong><?= htmlspecialchars($currentUser['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <span>@<?= htmlspecialchars($currentUser['username'], ENT_QUOTES, 'UTF-8') ?> · <?= $roleLabel ?></span>
                    </div>
                    <a href="logout.php" class="sidebar-logout-btn" title="Keluar / Logout">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    </a>
                </div>
                <div class="db-badge" id="dbStatusBadge">
                    <span class="status-dot"></span>
                    <span id="dbStatusText">Menghubungkan MySQL...</span>
                </div>
                <div class="db-meta">Sistem Informasi · <code>KLA <?= $branchNameEsc ?></code></div>
                <div class="db-meta" id="erpSyncStatusMeta" style="margin-top:3px;">Auto-Sync ERP: <code><?= $kodeCabangEsc ?> · <?= $kodeMpEsc ?></code></div>
            </div>
        </aside>

        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <!-- Main Workspace -->
        <div class="main-wrapper">
            <!-- Top Header -->
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" id="btnOpenSidebar" aria-label="Buka Menu">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <div>
                        <h1 class="page-title" id="mainPageTitle">Dashboard Penjualan</h1>
                        <p class="page-subtitle" id="activePeriodLabel">Memuat data laporan penjualan...</p>
                    </div>
                </div>
                <div class="topbar-actions">
                    <?php if ($isSuperAdmin): ?>
                    <div class="topbar-action-group" id="topbarMainActions">
                        <button type="button" class="btn btn-outline btn-erp-sync" id="btnSyncErp" title="Tarik data Offline <?= $branchLabelEsc ?> (<?= $kodeCabangEsc ?>) dari ERP KLA sekarang">
                            <svg class="erp-sync-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                            <span id="btnSyncErpText">Sync ERP</span>
                        </button>
                        <button type="button" class="btn btn-outline" id="btnImportCsv">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            <span>Upload Excel</span>
                        </button>
                        <button type="button" class="btn btn-primary" id="btnAddTransaction">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            <span>Tambah Transaksi</span>
                        </button>
                    </div>
                    <div class="topbar-action-group hidden" id="topbarAgingActions">
                        <button type="button" class="btn btn-primary" id="btnTopAgingImport">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            <span>Upload Excel Laptop Aging</span>
                        </button>
                    </div>
                    <div class="topbar-action-group hidden" id="topbarPriceListActions">
                        <button type="button" class="btn btn-outline" id="btnTopDownloadPlPdf" title="Download Price List dalam format .PDF">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            <span>Download PDF</span>
                        </button>
                        <button type="button" class="btn btn-primary btn-erp-sync" id="btnTopSyncPriceList" title="Tarik Export Price List <?= $branchLabelEsc ?> dari ERP KLA">
                            <svg class="erp-sync-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                            <span id="btnTopSyncPriceListText">Sync Price List ERP</span>
                        </button>
                    </div>
                    <?php endif; ?>
                    <a href="logout.php" class="btn btn-outline btn-logout-top" title="Keluar dari Dashboard">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        <span>Logout</span>
                    </a>
                </div>
            </header>

            <main class="content">
                <div id="viewMainDashboard" class="dashboard-view">
                <!-- Database Connection Alert (hidden unless MySQL error) -->
                <div class="alert-banner hidden" id="dbErrorBanner">
                    <div class="alert-icon">!</div>
                    <div class="alert-body">
                        <strong>Koneksi Database MySQL Belum Aktif</strong>
                        <p id="dbErrorMessage">Pastikan Apache &amp; MySQL sudah dijalankan di XAMPP Control Panel. Anda juga dapat mengimpor file <code>database/database.sql</code> melalui phpMyAdmin.</p>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" id="btnRetryConnect">Coba Lagi</button>
                </div>

                <!-- Global Filter Panel -->
                <section class="filter-card">
                    <div class="filter-grid filter-grid-5">
                        <div class="filter-group">
                            <label for="filterDateFrom">Dari Tanggal</label>
                            <input type="date" id="filterDateFrom" class="form-control">
                        </div>
                        <div class="filter-group">
                            <label for="filterDateTo">Sampai Tanggal</label>
                            <input type="date" id="filterDateTo" class="form-control">
                        </div>
                        <div class="filter-group">
                            <label for="filterSales">Nama Sales</label>
                            <select id="filterSales" class="form-control">
                                <option value="ALL">Semua Sales</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="filterLsiMode">Penjualan LSI</label>
                            <select id="filterLsiMode" class="form-control">
                                <option value="with_lsi" selected>With LSI</option>
                                <option value="without_lsi">Without LSI</option>
                            </select>
                        </div>
                        <div class="filter-group filter-search">
                            <label for="filterSearch">Cari Barang / SN / Sales / Faktur</label>
                            <div class="search-input-wrap">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                <input type="text" id="filterSearch" class="form-control" placeholder="Contoh: Ideapad, LOQ, SN, Advan, Mouse...">
                            </div>
                        </div>
                    </div>
                    <div class="filter-footer">
                        <div class="active-filter-chips" id="activeFilterChips"></div>
                        <button type="button" class="btn btn-ghost btn-sm" id="btnResetFilters">Reset Filter</button>
                    </div>
                </section>

                <!-- Section 1: KPI & Overview Charts -->
                <section id="section-overview" class="dashboard-section">
                    <!-- Kartu Ungu Mewah: Revenue Hari Ini & Total Unit Hari Ini -->
                    <article class="today-luxury-card">
                        <div class="today-luxury-left">
                            <div class="today-luxury-top">
                                <span class="today-live-pill">
                                    <span class="today-live-dot"></span>
                                    <span id="kpiTodayDatePill">Hari Ini</span>
                                </span>
                                <span class="today-luxury-label">Revenue Hari Ini</span>
                            </div>
                            <div class="today-luxury-revenue" id="kpiTodayRevenue">Rp 0</div>
                            <div class="today-luxury-meta" id="kpiTodayRevenueMeta">0 faktur transaksi hari ini</div>
                        </div>

                        <div class="today-luxury-divider" aria-hidden="true"></div>

                        <div class="today-luxury-mid">
                            <div class="today-luxury-h2-head">
                                <span class="today-luxury-label">H2 Rate Hari Ini</span>
                                <span class="today-h2-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                                </span>
                            </div>
                            <div class="today-luxury-h2" id="kpiTodayH2Rate">0,00%</div>
                            <div class="today-luxury-meta" id="kpiTodayH2Detail">H2: 0 · H1: 0 · HD: 0</div>
                        </div>

                        <div class="today-luxury-divider" aria-hidden="true"></div>

                        <div class="today-luxury-right">
                            <div class="today-luxury-unit-head">
                                <span class="today-luxury-label">Total Unit Hari Ini</span>
                                <span class="today-unit-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                                </span>
                            </div>
                            <div class="today-luxury-unit" id="kpiTodayUnit">0 Unit</div>
                            <div class="today-luxury-meta" id="kpiTodayUnitDetail">0 Laptop · 0 Tablet · 0 Prosesor · 0 PC/AIO</div>
                        </div>
                    </article>

                    <!-- Kartu On Track Achievement: Progress Bar Api & Sparks menuju Target Toko Rp 2.050.000.000 -->
                    <article class="ontrack-card" id="onTrackAchievementCard">
                        <div class="ontrack-header">
                            <div class="ontrack-title-wrap">
                                <span class="ontrack-badge-fire" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none">
                                        <path class="flame-outer" d="M12.5 2C12.5 2 18 6.4 18 12.2C18 16.5 15.1 20 11.5 20C7.9 20 5 16.9 5 13C5 10.3 6.5 7.9 8.2 6.5C8.2 6.5 7.9 9.1 9.6 9.9C9.6 9.9 9.2 5.4 12.5 2Z" fill="url(#ontrackBadgeGrad)"/>
                                        <path class="flame-inner" d="M11.8 10.2C11.8 10.2 14.6 12.4 14.6 15.1C14.6 17.2 13.2 18.8 11.5 18.8C9.8 18.8 8.5 17.3 8.5 15.4C8.5 13.7 9.7 12.2 11.8 10.2Z" fill="#FEF08A"/>
                                        <defs>
                                            <linearGradient id="ontrackBadgeGrad" x1="11.5" y1="2" x2="11.5" y2="20" gradientUnits="userSpaceOnUse">
                                                <stop offset="0%" stop-color="#FDE047"/>
                                                <stop offset="48%" stop-color="#FB923C"/>
                                                <stop offset="100%" stop-color="#DC2626"/>
                                            </linearGradient>
                                        </defs>
                                    </svg>
                                </span>
                                <div>
                                    <?php
                                    $bulanIdNames = [
                                        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
                                    ];
                                    $onTrackDefaultTitle = 'On Track Achievement ' . ($bulanIdNames[(int)date('n')] ?? date('F')) . ' ' . date('Y');
                                    ?>
                                    <h3 class="ontrack-title" id="onTrackTitle"><?= htmlspecialchars($onTrackDefaultTitle, ENT_QUOTES, 'UTF-8') ?></h3>
                                    <p class="ontrack-subtitle" id="onTrackSubtitle">Pencapaian total omzet menuju target toko <?= $storeTargetFmtEsc ?></p>
                                </div>
                            </div>

                            <div class="ontrack-pct-box">
                                <span class="ontrack-pct-value" id="onTrackPct">0,0%</span>
                                <span class="ontrack-status-pill" id="onTrackStatusPill">On Fire</span>
                            </div>
                        </div>

                        <div class="ontrack-numbers-row">
                            <div class="ontrack-metric">
                                <span class="ontrack-metric-label">Total Omzet Tercapai</span>
                                <strong class="ontrack-metric-val ontrack-val-current" id="onTrackCurrentOmzet">Rp 0</strong>
                            </div>
                            <div class="ontrack-metric ontrack-metric-center">
                                <span class="ontrack-metric-label" id="onTrackGapLabel">Sisa Menuju Target</span>
                                <strong class="ontrack-metric-val ontrack-val-gap" id="onTrackGapValue"><?= $storeTargetFmtEsc ?></strong>
                            </div>
                            <div class="ontrack-metric ontrack-metric-right">
                                <span class="ontrack-metric-label">Target Toko</span>
                                <strong class="ontrack-metric-val ontrack-val-target" id="onTrackTargetOmzet"><?= $storeTargetFmtEsc ?></strong>
                            </div>
                        </div>

                        <div class="ontrack-bar-stage" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="onTrackProgressRole" aria-label="On Track Achievement Target Toko">
                            <div class="ontrack-bar-track">
                                <div class="ontrack-bar-ticks" aria-hidden="true">
                                    <span style="left:25%"></span>
                                    <span style="left:50%"></span>
                                    <span style="left:75%"></span>
                                </div>
                                <div class="ontrack-bar-fill" id="onTrackBarFill" style="width: 0%;">
                                    <span class="ontrack-bar-shimmer" aria-hidden="true"></span>
                                    <span class="ontrack-fire-head" id="onTrackFireHead" aria-hidden="true">
                                        <span class="ontrack-spark s1"></span>
                                        <span class="ontrack-spark s2"></span>
                                        <span class="ontrack-spark s3"></span>
                                        <span class="ontrack-spark s4"></span>
                                        <span class="ontrack-spark s5"></span>
                                        <span class="ontrack-flame-glow"></span>
                                        <svg class="ontrack-flame-svg" viewBox="0 0 28 34" fill="none">
                                            <path class="flame-layer-outer" d="M15.2 1.2C15.2 1.2 24.5 8.6 24.5 18.2C24.5 25.3 19.6 31.2 13.7 31.2C7.8 31.2 3 25.9 3 19.4C3 14.9 5.5 10.9 8.4 8.6C8.4 8.6 7.9 12.8 10.7 14.1C10.7 14.1 9.9 6.8 15.2 1.2Z" fill="url(#ontrackTipOuter)"/>
                                            <path class="flame-layer-mid" d="M14.4 9.2C14.4 9.2 20.5 14 20.5 20.1C20.5 24.8 17.5 28.8 13.8 28.8C10.1 28.8 7.2 25.2 7.2 20.8C7.2 17.8 8.9 15.1 10.9 13.5C10.9 13.5 10.7 16.3 12.5 17.1C12.5 17.1 11.9 12.4 14.4 9.2Z" fill="url(#ontrackTipMid)"/>
                                            <path class="flame-layer-core" d="M13.9 16.8C13.9 16.8 17.1 19.4 17.1 22.8C17.1 25.4 15.5 27.4 13.7 27.4C11.9 27.4 10.4 25.5 10.4 23.1C10.4 21 11.8 19.1 13.9 16.8Z" fill="#FEF9C3"/>
                                            <defs>
                                                <linearGradient id="ontrackTipOuter" x1="13.7" y1="1.2" x2="13.7" y2="31.2" gradientUnits="userSpaceOnUse">
                                                    <stop offset="0%" stop-color="#FDE047"/>
                                                    <stop offset="45%" stop-color="#F97316"/>
                                                    <stop offset="100%" stop-color="#DC2626"/>
                                                </linearGradient>
                                                <linearGradient id="ontrackTipMid" x1="13.8" y1="9.2" x2="13.8" y2="28.8" gradientUnits="userSpaceOnUse">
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

                    <div class="kpi-grid">
                        <article class="kpi-card kpi-primary">
                            <div class="kpi-head">
                                <span class="kpi-label">Total Jumlah (Omzet)</span>
                                <span class="kpi-icon icon-blue">Rp</span>
                            </div>
                            <div class="kpi-value" id="kpiTotalOmzet">Rp 0</div>
                            <div class="kpi-sub" id="kpiEstimasiAkhirBulan">Estimasi Akhir Bulan: Rp 0</div>
                        </article>

                        <article class="kpi-card">
                            <div class="kpi-head">
                                <span class="kpi-label">Total Qty Terjual (Laptop, Tablet, Prosesor &amp; PC/AIO)</span>
                                <span class="kpi-icon icon-emerald">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                                </span>
                            </div>
                            <div class="kpi-value" id="kpiTotalQty">0 Unit</div>
                            <div class="kpi-sub" id="kpiQtyDetail">0 Laptop · 0 Tablet · 0 Prosesor · 0 PC/AIO</div>
                        </article>

                        <article class="kpi-card">
                            <div class="kpi-head">
                                <span class="kpi-label">KLA Care &amp; KLA Protect Berbayar</span>
                                <span class="kpi-icon icon-indigo">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                </span>
                            </div>
                            <div class="kpi-value" id="kpiKlaServiceQty">0 Unit</div>
                            <div class="kpi-sub" id="kpiKlaServiceDetail">Rp 0 (0 KLA Care · 0 KLA Protect)</div>
                        </article>

                        <article class="kpi-card">
                            <div class="kpi-head">
                                <span class="kpi-label">Sales Aktif</span>
                                <span class="kpi-icon icon-amber">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                </span>
                            </div>
                            <div class="kpi-value" id="kpiTotalSales">0</div>
                            <div class="kpi-sub" id="kpiTotalHari">Dalam 0 hari transaksi</div>
                        </article>
                    </div>

                    <!-- Charts Row -->
                    <div class="charts-grid charts-grid-main">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Tren Penjualan Harian</h3>
                                    <p class="card-desc">Total Jumlah (Rp) dan Qty Laptop, Tablet, Prosesor &amp; PC/AIO terjual per Tanggal Transaksi</p>
                                </div>
                            </div>
                            <div class="chart-box chart-box-lg">
                                <canvas id="chartDailyTrend"></canvas>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Perbandingan Omzet per Sales</h3>
                                    <p class="card-desc">Total Jumlah (Rp) berdasarkan Nama Sales</p>
                                </div>
                            </div>
                            <div class="chart-box chart-box-lg">
                                <canvas id="chartSalesBar"></canvas>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Section 2: Sales Performance Table -->
                <section id="section-sales" class="dashboard-section">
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
                                <?php if ($isSuperAdmin): ?>
                                <a href="#target-sales" class="btn btn-outline btn-sm" id="btnJumpToTarget" data-open-target-view="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></svg>
                                    <span>Atur Target Sales</span>
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table" id="salesSummaryTable">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Nama Sales</th>
                                        <th class="text-right">Qty vs Target Laptop</th>
                                        <th class="text-right">Realisasi vs Target All Revenue</th>
                                        <th class="text-right">Target Laptop (90%)</th>
                                        <th class="text-right">Target Aksesoris (10%)</th>
                                    </tr>
                                </thead>
                                <tbody id="salesSummaryBody">
                                    <tr><td colspan="6" class="empty-cell">Memuat data sales...</td></tr>
                                </tbody>
                                <tfoot id="salesSummaryFoot"></tfoot>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- Section 2A: Rekapitulasi H2 Rate Laptop -->
                <section id="section-h2-rate" class="dashboard-section">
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
                                        <th class="text-right" title="Total HD + < HD kategori Laptop">HD <span style="font-weight:500;text-transform:none">(+&lt;HD)</span></th>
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

                <!-- Section 2A2: Rekapitulasi Komitmen Cross-Selling per Sales (3 Kartu) -->
                <section id="section-cross-selling" class="dashboard-section">
                    <div class="section-banner-head">
                        <div>
                            <h2 class="section-heading">Rekapitulasi Komitmen Cross-Selling per Sales</h2>
                            <p class="card-desc">Monitoring pencapaian target komitmen KLA Care / Protect, Anti Virus Norton, dan Screen Guard</p>
                        </div>
                        <?php if ($isSuperAdmin): ?>
                        <a href="#target-sales" class="btn btn-outline btn-sm" id="btnJumpToTargetCross" data-open-target-view="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></svg>
                            <span>Isi Target Cross-Selling</span>
                        </a>
                        <?php endif; ?>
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

                <?php if ($isSuperAdmin): ?>
                <!-- Section 2C: Kelola Akun (User Sales & User CS, Khusus Super Admin) -->
                <section id="section-users" class="dashboard-section">
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h3 class="card-title">Kelola Akun</h3>
                                <p class="card-desc">Tambahkan, ubah, nonaktifkan, atau hapus akun login untuk User Sales dan User CS (khusus Super Admin)</p>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" id="btnAddUser">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                <span>Tambah Akun</span>
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table" id="usersTable">
                                <thead>
                                    <tr>
                                        <th class="col-no">#</th>
                                        <th>Username</th>
                                        <th>Nama Lengkap</th>
                                        <th>Terhubung ke Nama Sales</th>
                                        <th class="text-center">Role</th>
                                        <th class="text-center">Status</th>
                                        <th>Login Terakhir</th>
                                        <th class="text-center col-actions">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="usersTableBody">
                                    <tr><td colspan="8" class="empty-cell">Memuat daftar user...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <!-- Section 3: Detailed Transactions Table -->
                <section id="section-transactions" class="dashboard-section">
                    <div class="card">
                        <div class="card-header table-header-flex">
                            <div>
                                <h3 class="card-title">Detail Data Transaksi Penjualan</h3>
                                <p class="card-desc" id="tableCountInfo">Menampilkan data transaksi dari MySQL</p>
                            </div>
                            <div class="table-controls">
                                <label class="inline-label">
                                    Tampilkan
                                    <select id="perPageSelect" class="form-control form-control-sm">
                                        <option value="10">10</option>
                                        <option value="20" selected>20</option>
                                        <option value="50">50</option>
                                        <option value="100">100</option>
                                    </select>
                                    baris
                                </label>
                                <?php if ($isSuperAdmin): ?>
                                <button type="button" class="btn btn-ghost btn-sm" id="btnResetSeed" title="Kembalikan 210 data awal dari CSV">
                                    Reset Data Awal
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="data-table" id="transactionsTable">
                                <thead>
                                    <tr>
                                        <th class="col-no">No</th>
                                        <th class="sortable" data-sort="nama_sales">Nama Sales <span class="sort-icon"></span></th>
                                        <th class="sortable" data-sort="tanggal_transaksi">Tanggal Transaksi <span class="sort-icon"></span></th>
                                        <th class="sortable" data-sort="nama_barang">Nama Barang <span class="sort-icon"></span></th>
                                        <th class="sortable text-right" data-sort="qty">Qty <span class="sort-icon"></span></th>
                                        <th class="sortable text-right" data-sort="jumlah">Jumlah <span class="sort-icon"></span></th>
                                        <th class="sortable text-center" data-sort="harga_h">Harga [Kolom H] <span class="sort-icon"></span></th>
                                        <th class="text-center col-actions">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="transactionsBody">
                                    <tr><td colspan="8" class="empty-cell">Memuat data transaksi...</td></tr>
                                </tbody>
                                <tfoot>
                                    <tr class="summary-row">
                                        <td colspan="4" class="text-right"><strong>Total (Sesuai Filter Aktif)</strong></td>
                                        <td class="text-right"><strong id="footerTotalQty">0</strong></td>
                                        <td class="text-right"><strong id="footerTotalJumlah">Rp 0</strong></td>
                                        <td colspan="2"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div class="pagination-bar">
                            <div class="pagination-info" id="paginationInfo">Halaman 1 dari 1</div>
                            <div class="pagination-controls" id="paginationControls"></div>
                        </div>
                    </div>
                </section>
                </div><!-- /#viewMainDashboard -->

                <?php if ($isSuperAdmin): ?>
                <!-- VIEW KHUSUS SUPER ADMIN: LIST LAPTOP AGING (TERPISAH DARI DATA PENJUALAN UTAMA) -->
                <div id="viewLaptopAging" class="dashboard-view hidden">
                    <!-- KPI Ringkasan Aging -->
                    <section class="dashboard-section">
                        <div class="kpi-grid kpi-grid-5">
                            <article class="kpi-card kpi-primary">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Unit Aging</span>
                                    <span class="kpi-icon">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="agingKpiTotal">0 Unit</div>
                                <div class="kpi-sub" id="agingKpiPeriodeInfo">Belum ada data aging diunggah</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Stok Belum Terjual</span>
                                    <span class="kpi-icon icon-amber">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="agingKpiTersedia">0 Unit</div>
                                <div class="kpi-sub" id="agingKpiNilaiTersedia">Nilai Stok: Rp 0</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Sudah Terjual</span>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="agingKpiTerjual">0 Unit</div>
                                <div class="kpi-sub" id="agingKpiTerjualPct">0,00% dari total aging</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Rata-Rata Umur SN</span>
                                    <span class="kpi-icon icon-indigo">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="agingKpiAvgUmur">0 Hari</div>
                                <div class="kpi-sub" id="agingKpiMaxUmur">Umur Tertua: 0 Hari</div>
                            </article>

                            <article class="kpi-card kpi-best-aging">
                                <div class="kpi-head">
                                    <span class="kpi-label">Best Sell Out Aging</span>
                                    <span class="kpi-icon icon-gold">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value kpi-value-name" id="agingKpiBestName">-</div>
                                <div class="kpi-sub" id="agingKpiBestSub">Belum ada penjualan aging</div>
                            </article>
                        </div>
                    </section>

                    <!-- Filter Khusus List Laptop Aging -->
                    <section class="filter-card">
                        <div class="filter-grid">
                            <div class="filter-group">
                                <label for="agingFilterPeriode">Periode / Sheet</label>
                                <select id="agingFilterPeriode" class="form-control">
                                    <option value="ALL">Semua Periode</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="agingFilterBrand">Brand / Merk</label>
                                <select id="agingFilterBrand" class="form-control">
                                    <option value="ALL">Semua Brand</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="agingFilterStatus">Status Unit</label>
                                <select id="agingFilterStatus" class="form-control">
                                    <option value="ALL">Semua Status</option>
                                    <option value="available">Belum Terjual (Stok Aging)</option>
                                    <option value="priority">Aging Prioritas (&gt;150 Hari)</option>
                                    <option value="sold">Sudah Terjual</option>
                                </select>
                            </div>
                            <div class="filter-group filter-search">
                                <label for="agingFilterSearch">Cari Nama Barang / SN / Spek / Sales</label>
                                <div class="search-input-wrap">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="agingFilterSearch" class="form-control" placeholder="Contoh: Ideapad, Aspire, SN, RTX4050, JULIO...">
                                </div>
                            </div>
                        </div>
                        <div class="filter-footer">
                            <div class="active-filter-chips" id="agingBrandSummaryChips">
                                <span class="filter-chip-muted">Rekap brand akan tampil setelah data aging diunggah</span>
                            </div>
                            <button type="button" class="btn btn-ghost btn-sm" id="btnAgingResetFilter">Reset Filter</button>
                        </div>
                    </section>

                    <!-- Tabel List Laptop Aging -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header table-header-flex">
                                <div>
                                    <h3 class="card-title">Daftar Unit Laptop Aging</h3>
                                    <p class="card-desc" id="agingTableCountInfo">Data terpisah khusus Laptop Aging (tidak tergabung dengan data penjualan utama)</p>
                                </div>
                                <div class="table-controls">
                                    <label class="inline-label">
                                        Tampilkan
                                        <select id="agingPerPage" class="form-control form-control-sm">
                                            <option value="25" selected>25</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                            <option value="ALL">Semua</option>
                                        </select>
                                        baris
                                    </label>
                                    <button type="button" class="btn btn-outline btn-sm hidden" id="btnAgingDeletePeriode" title="Hapus seluruh data pada periode aktif">
                                        Hapus Periode Ini
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm" id="btnAgingSyncSn" title="Sinkronisasi otomatis status terjual berdasarkan SN di Data Transaksi Penjualan">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                        <span>Sync SN Penjualan</span>
                                    </button>
                                    <button type="button" class="btn btn-primary btn-sm" id="btnCardAgingImport">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                        <span>Upload Excel Laptop Aging</span>
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="agingTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no sortable" data-aging-sort="no_urut">No <span class="sort-icon"></span></th>
                                            <th class="sortable" data-aging-sort="nama_barang">Nama Barang &amp; Spesifikasi <span class="sort-icon"></span></th>
                                            <th class="sortable" data-aging-sort="brand">Brand <span class="sort-icon"></span></th>
                                            <th>SN</th>
                                            <th class="sortable text-right" data-aging-sort="umur_hari">Umur SN <span class="sort-icon"></span></th>
                                            <th class="sortable text-right" data-aging-sort="harga">Harga <span class="sort-icon"></span></th>
                                            <th class="sortable" data-aging-sort="sales">Status / Sales <span class="sort-icon"></span></th>
                                            <th class="text-center col-actions">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="agingTableBody">
                                        <tr><td colspan="8" class="empty-cell">Belum ada data Laptop Aging. Klik tombol <strong>Upload Excel Laptop Aging</strong> untuk mengunggah data.</td></tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pagination-bar">
                                <div class="pagination-info" id="agingPaginationInfo">Menampilkan 0 unit</div>
                                <div class="pagination-controls" id="agingPaginationControls"></div>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewLaptopAging -->

                <!-- VIEW KHUSUS SUPER ADMIN: PREVIEW REPORT SALES (SEMUA SALES AKTIF + MARK JUARA REVENUE HARI INI) -->
                <div id="viewPreviewReports" class="dashboard-view hidden">
                    <!-- Kontrol Tanggal Kalender & Filter Preview Report Sales (Paling Atas) -->
                    <section class="filter-card">
                        <div class="pr-controls-grid">
                            <div class="filter-group">
                                <label for="prDateInput">Filter Tanggal Kalender</label>
                                <div class="pr-date-stepper">
                                    <button type="button" class="btn btn-outline btn-sm pr-step-btn" id="btnPrPrevDay" title="Hari Sebelumnya" aria-label="Hari Sebelumnya">&#8249;</button>
                                    <input type="date" id="prDateInput" class="form-control">
                                    <button type="button" class="btn btn-outline btn-sm pr-step-btn" id="btnPrNextDay" title="Hari Berikutnya" aria-label="Hari Berikutnya">&#8250;</button>
                                    <button type="button" class="btn btn-outline btn-sm pr-today-btn" id="btnPrToday" title="Kembali ke Hari Ini">Hari Ini</button>
                                </div>
                            </div>
                            <div class="filter-group filter-search">
                                <label for="prSearchSales">Cari Nama Sales</label>
                                <div class="search-input-wrap">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="prSearchSales" class="form-control" placeholder="Ketik nama sales...">
                                </div>
                            </div>
                            <div class="pr-controls-right">
                                <label class="checkbox-inline-label">
                                    <input type="checkbox" id="prIncludeBonus">
                                    <span>Sertakan item bonus (Rp 0)</span>
                                </label>
                                <button type="button" class="btn btn-outline btn-sm" id="btnPrRefresh">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                                    <span>Muat Ulang</span>
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Ringkasan Hari Ini & Juara Revenue -->
                    <section class="dashboard-section">
                        <div class="kpi-grid">
                            <article class="kpi-card kpi-primary">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Revenue Tim Hari Ini</span>
                                    <span class="kpi-icon">Rp</span>
                                </div>
                                <div class="kpi-value" id="prKpiTeamRev">Rp 0</div>
                                <div class="kpi-sub" id="prKpiDateLabel">Memuat tanggal report...</div>
                            </article>

                            <article class="kpi-card kpi-best-aging">
                                <div class="kpi-head">
                                    <span class="kpi-label">Juara Revenue Hari Ini</span>
                                    <span class="kpi-icon icon-gold">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value kpi-value-name" id="prKpiChampName">-</div>
                                <div class="kpi-sub" id="prKpiChampRev">Belum ada transaksi hari ini</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Unit Terjual Hari Ini</span>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="prKpiTeamLaptop">0 Unit</div>
                                <div class="kpi-sub" id="prKpiEstimasiHari">Hari ke-0 / 0 bulan berjalan</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Sales Aktif Ditampilkan</span>
                                    <span class="kpi-icon icon-indigo">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="prKpiSalesCount">0 Sales</div>
                                <div class="kpi-sub">Diurutkan dari Revenue Hari Ini tertinggi</div>
                            </article>
                        </div>
                    </section>

                    <!-- Grid Kartu Preview Report Harian Semua Sales Aktif -->
                    <section class="dashboard-section">
                        <div class="preview-reports-grid" id="prCardsGrid">
                            <div class="card empty-cell">Memuat Preview Report Harian semua sales aktif...</div>
                        </div>
                    </section>
                </div><!-- /#viewPreviewReports -->

                <!-- VIEW KHUSUS SUPER ADMIN: PENJUALAN LSI (LAPTOP SECOND INDONESIA) -->
                <div id="viewPenjualanLsi" class="dashboard-view hidden">
                    <!-- Kartu Ungu Mewah: Revenue LSI Hari Ini & Unit LSI Terjual Hari Ini -->
                    <section class="dashboard-section">
                        <article class="today-luxury-card">
                            <div class="today-luxury-left">
                                <div class="today-luxury-top">
                                    <span class="today-live-pill">
                                        <span class="today-live-dot"></span>
                                        <span id="lsiTodayDatePill">Hari Ini</span>
                                    </span>
                                    <span class="today-luxury-label">Revenue LSI Hari Ini</span>
                                </div>
                                <div class="today-luxury-revenue" id="lsiTodayRevenue">Rp 0</div>
                                <div class="today-luxury-meta" id="lsiTodayRevenueMeta">0 transaksi LSI hari ini</div>
                            </div>

                            <div class="today-luxury-divider" aria-hidden="true"></div>

                            <div class="today-luxury-right">
                                <div class="today-luxury-unit-head">
                                    <span class="today-luxury-label">Unit LSI Terjual Hari Ini</span>
                                    <span class="today-unit-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="12" rx="2"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                                    </span>
                                </div>
                                <div class="today-luxury-unit" id="lsiTodayUnit">0 Unit</div>
                                <div class="today-luxury-meta" id="lsiTodayUnitDetail">0 Pricetag · 0 Nett</div>
                            </div>
                        </article>
                    </section>

                    <!-- KPI Ringkasan Penjualan LSI -->
                    <section class="dashboard-section">
                        <div class="kpi-grid kpi-grid-2">
                            <article class="kpi-card kpi-primary">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Revenue LSI</span>
                                    <span class="kpi-icon">Rp</span>
                                </div>
                                <div class="kpi-value" id="lsiKpiOmzet">Rp 0</div>
                                <div class="kpi-sub" id="lsiKpiTransaksi">0 transaksi tercatat</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Qty Terjual</span>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="lsiKpiQty">0 Unit</div>
                                <div class="kpi-sub" id="lsiKpiAvg">Rata-rata Rp 0 / unit</div>
                            </article>
                        </div>
                    </section>

                    <!-- Form Input Transaksi Penjualan LSI (Tanpa Nomor Faktur) -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title" id="lsiFormTitle">Input Transaksi Penjualan LSI (Laptop Second Indonesia)</h3>
                                    <p class="card-desc">Input transaksi penjualan langsung tanpa nomor faktur</p>
                                </div>
                                <span class="badge-edit-mode hidden" id="lsiEditBadge">Mode Edit Transaksi</span>
                            </div>

                            <form id="lsiTransactionForm" class="lsi-form" autocomplete="off">
                                <input type="hidden" id="lsiTxId" name="id">

                                <div class="form-row form-row-3">
                                    <div class="form-group">
                                        <label for="lsiNamaSales">Nama Sales <span class="req">*</span></label>
                                        <select id="lsiNamaSales" name="nama_sales" class="form-control" required>
                                            <option value="">-- Pilih Nama Sales --</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="lsiTanggal">Tanggal Transaksi <span class="req">*</span></label>
                                        <input type="date" id="lsiTanggal" name="tanggal_transaksi" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="lsiTierHarga">Tier Harga <span class="req">*</span></label>
                                        <select id="lsiTierHarga" name="tier_harga" class="form-control" required>
                                            <option value="">-- Pilih Tier Harga --</option>
                                            <option value="Pricetag">Pricetag</option>
                                            <option value="Nett">Nett</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-row lsi-row-item">
                                    <div class="form-group">
                                        <label for="lsiNamaBarang">Nama Barang <span class="req">*</span></label>
                                        <input type="text" id="lsiNamaBarang" name="nama_barang" class="form-control" required placeholder="Contoh: ThinkPad X1 Carbon Gen 9 i7 16/512GB">
                                    </div>
                                    <div class="form-group">
                                        <label for="lsiQty">Qty <span class="req">*</span></label>
                                        <input type="number" id="lsiQty" name="qty" class="form-control num-acct" min="1" step="1" inputmode="numeric" value="1" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="lsiJumlah">Jumlah <span class="req">*</span></label>
                                        <div class="accounting-input-wrap">
                                            <span class="currency-prefix">Rp</span>
                                            <input type="text" id="lsiJumlah" name="jumlah" class="form-control accounting-input" inputmode="numeric" autocomplete="off" placeholder="0" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="lsiNamaCustomer">Nama Customer <span class="req">*</span></label>
                                        <input type="text" id="lsiNamaCustomer" name="nama_customer" class="form-control" required placeholder="Masukkan nama customer">
                                    </div>
                                    <div class="form-group">
                                        <label for="lsiNoWhatsapp">No. WhatsApp <span class="req">*</span></label>
                                        <div class="accounting-input-wrap">
                                            <span class="currency-prefix">+62</span>
                                            <input type="tel" id="lsiNoWhatsapp" name="no_whatsapp" class="form-control lsi-wa-input" inputmode="numeric" autocomplete="off" placeholder="81234567890" required>
                                        </div>
                                        <span class="field-help">Otomatis diawali (+62), ketik angka setelah 0 (contoh: 81234567890)</span>
                                    </div>
                                </div>

                                <div class="lsi-form-actions">
                                    <button type="button" class="btn btn-outline hidden" id="btnCancelLsiEdit">Batal Edit</button>
                                    <button type="button" class="btn btn-ghost" id="btnResetLsiForm">Reset</button>
                                    <button type="submit" class="btn btn-primary" id="btnSaveLsiTx">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                        <span id="btnSaveLsiTxLabel">Simpan Transaksi</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- Daftar Transaksi Penjualan LSI -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Daftar Transaksi Penjualan LSI (Laptop Second Indonesia)</h3>
                                    <p class="card-desc">Riwayat seluruh transaksi Penjualan LSI tanpa nomor faktur</p>
                                </div>
                                <div class="card-header-actions">
                                    <button type="button" class="btn btn-outline btn-sm" id="btnRefreshLsi">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                                        <span>Muat Ulang</span>
                                    </button>
                                </div>
                            </div>

                            <div class="lsi-filter-bar">
                                <div class="filter-group">
                                    <label for="lsiFilterDateFrom">Dari Tanggal</label>
                                    <input type="date" id="lsiFilterDateFrom" class="form-control">
                                </div>
                                <div class="filter-group">
                                    <label for="lsiFilterDateTo">Sampai Tanggal</label>
                                    <input type="date" id="lsiFilterDateTo" class="form-control">
                                </div>
                                <div class="filter-group">
                                    <label for="lsiFilterSales">Nama Sales</label>
                                    <select id="lsiFilterSales" class="form-control">
                                        <option value="ALL">Semua Sales</option>
                                    </select>
                                </div>
                                <div class="filter-group">
                                    <label for="lsiFilterTier">Tier Harga</label>
                                    <select id="lsiFilterTier" class="form-control">
                                        <option value="ALL">Semua Tier</option>
                                        <option value="Pricetag">Pricetag</option>
                                        <option value="Nett">Nett</option>
                                    </select>
                                </div>
                                <div class="filter-group filter-search">
                                    <label for="lsiFilterSearch">Cari Barang / Customer / WA</label>
                                    <div class="search-input-wrap">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                        <input type="text" id="lsiFilterSearch" class="form-control" placeholder="Cari transaksi LSI...">
                                    </div>
                                </div>
                                <div class="lsi-filter-reset-wrap">
                                    <button type="button" class="btn btn-ghost btn-sm" id="btnResetLsiFilters">Reset Filter</button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="lsiTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th>Tanggal</th>
                                            <th>Nama Sales</th>
                                            <th>Nama Barang</th>
                                            <th class="text-right">Qty</th>
                                            <th class="text-right">Jumlah (Rp)</th>
                                            <th>Tier Harga</th>
                                            <th>Nama Customer</th>
                                            <th>No. WhatsApp</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="lsiTableBody">
                                        <tr><td colspan="10" class="empty-cell">Memuat data Penjualan LSI...</td></tr>
                                    </tbody>
                                    <tfoot id="lsiTableFoot"></tfoot>
                                </table>
                            </div>

                            <div class="table-pagination">
                                <div class="pagination-info" id="lsiPaginationInfo">Menampilkan 0 transaksi</div>
                                <div class="pagination-controls" id="lsiPaginationControls"></div>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewPenjualanLsi -->

                <!-- VIEW KHUSUS SUPER ADMIN: ISI TARGET & DAFTAR TARGET SALES (FILTER PER BULAN & TAHUN) -->
                <div id="viewTargetSales" class="dashboard-view hidden">
                    <!-- Filter Periode Bulan & Tahun -->
                    <section class="filter-card">
                        <div class="target-period-bar">
                            <div class="filter-group">
                                <label for="targetFilterBulan">Filter Periode Bulan</label>
                                <select id="targetFilterBulan" class="form-control">
                                    <option value="1">Januari</option>
                                    <option value="2">Februari</option>
                                    <option value="3">Maret</option>
                                    <option value="4">April</option>
                                    <option value="5">Mei</option>
                                    <option value="6">Juni</option>
                                    <option value="7">Juli</option>
                                    <option value="8">Agustus</option>
                                    <option value="9">September</option>
                                    <option value="10">Oktober</option>
                                    <option value="11">November</option>
                                    <option value="12">Desember</option>
                                    <option value="ALL">Semua Bulan</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="targetFilterTahun">Filter Periode Tahun</label>
                                <select id="targetFilterTahun" class="form-control"></select>
                            </div>
                            <div class="target-period-actions">
                                <button type="button" class="btn btn-outline btn-sm" id="btnTargetCurrentPeriod">Bulan Ini</button>
                                <span class="target-period-pill" id="targetActivePeriodPill">Periode: -</span>
                            </div>
                        </div>
                    </section>

                    <!-- Kartu Isi Target Sales & Daftar Target Sales Tersimpan -->
                    <section id="section-target-sales" class="dashboard-section">
                        <div class="target-grid">
                            <div class="card">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Isi Target Sales</h3>
                                        <p class="card-desc">Tentukan Target All Revenue — Target Laptop (90%) dan Target Aksesoris (10%) dihitung otomatis</p>
                                    </div>
                                </div>
                                <form id="targetSalesForm" class="target-form">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="targetPeriodeBulan">Bulan <span class="req">*</span></label>
                                            <select id="targetPeriodeBulan" name="periode_bulan" class="form-control" required>
                                                <option value="1">Januari</option>
                                                <option value="2">Februari</option>
                                                <option value="3">Maret</option>
                                                <option value="4">April</option>
                                                <option value="5">Mei</option>
                                                <option value="6">Juni</option>
                                                <option value="7">Juli</option>
                                                <option value="8">Agustus</option>
                                                <option value="9">September</option>
                                                <option value="10">Oktober</option>
                                                <option value="11">November</option>
                                                <option value="12">Desember</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label for="targetPeriodeTahun">Tahun <span class="req">*</span></label>
                                            <select id="targetPeriodeTahun" name="periode_tahun" class="form-control" required></select>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label for="targetNamaSales">Nama Sales <span class="req">*</span></label>
                                        <select id="targetNamaSales" name="nama_sales" class="form-control" required>
                                            <option value="">-- Pilih Nama Sales --</option>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label for="targetAllRevenue">Target All Revenue</label>
                                        <div class="accounting-input-wrap">
                                            <span class="currency-prefix">Rp</span>
                                            <input
                                                type="text"
                                                id="targetAllRevenue"
                                                name="target_all_revenue"
                                                class="form-control accounting-input"
                                                inputmode="numeric"
                                                autocomplete="off"
                                                placeholder="0"
                                            >
                                        </div>
                                        <span class="field-help">Ketik angka, otomatis diformat akunting (contoh: 150.000.000)</span>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="targetLaptop">Target Laptop <span class="pct-pill pill-blue">90%</span></label>
                                            <div class="accounting-input-wrap readonly-wrap">
                                                <span class="currency-prefix">Rp</span>
                                                <input
                                                    type="text"
                                                    id="targetLaptop"
                                                    class="form-control accounting-input"
                                                    value="0"
                                                    readonly
                                                    tabindex="-1"
                                                >
                                            </div>
                                            <span class="field-help">90% &times; Target All Revenue</span>
                                        </div>

                                        <div class="form-group">
                                            <label for="targetAksesoris">Target Aksesoris <span class="pct-pill pill-emerald">10%</span></label>
                                            <div class="accounting-input-wrap readonly-wrap">
                                                <span class="currency-prefix">Rp</span>
                                                <input
                                                    type="text"
                                                    id="targetAksesoris"
                                                    class="form-control accounting-input"
                                                    value="0"
                                                    readonly
                                                    tabindex="-1"
                                                >
                                            </div>
                                            <span class="field-help">10% &times; Target All Revenue</span>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label for="targetQtyLaptop">Target Qty Laptop (Unit)</label>
                                        <input type="number" id="targetQtyLaptop" name="target_qty_laptop" class="form-control num-acct" min="0" step="1" placeholder="0">
                                        <span class="field-help">Target jumlah unit Laptop, Tablet, Prosesor &amp; PC/AIO terjual pada periode terpilih (ditampilkan di Performa Sales)</span>
                                    </div>

                                    <div class="target-subdivider">Target Komitmen Cross-Selling (Unit / Qty)</div>

                                    <div class="form-row form-row-3">
                                        <div class="form-group">
                                            <label for="targetKlaCare">KLA Care / Protect</label>
                                            <input type="number" id="targetKlaCare" name="target_kla_care" class="form-control num-acct" min="0" step="1" placeholder="0">
                                        </div>
                                        <div class="form-group">
                                            <label for="targetNorton">Anti Virus Norton</label>
                                            <input type="number" id="targetNorton" name="target_norton" class="form-control num-acct" min="0" step="1" placeholder="0">
                                        </div>
                                        <div class="form-group">
                                            <label for="targetScreenGuard">Screen Guard</label>
                                            <input type="number" id="targetScreenGuard" name="target_screen_guard" class="form-control num-acct" min="0" step="1" placeholder="0">
                                        </div>
                                    </div>

                                    <div class="target-form-actions">
                                        <button type="button" class="btn btn-outline" id="btnResetTargetForm">Reset</button>
                                        <button type="submit" class="btn btn-primary" id="btnSaveTarget">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                            <span>Simpan Target Sales</span>
                                        </button>
                                    </div>
                                </form>
                            </div>

                            <div class="card">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Daftar Target Sales Tersimpan</h3>
                                        <p class="card-desc">Klik edit untuk mengubah target atau langsung lihat pencapaiannya di tabel Performa Sales</p>
                                    </div>
                                    <span class="target-period-pill" id="targetListPeriodBadge">-</span>
                                </div>
                                <div class="table-responsive">
                                    <table class="data-table" id="savedTargetsTable">
                                        <thead>
                                            <tr>
                                                <th>Periode</th>
                                                <th>Nama Sales</th>
                                                <th class="text-right">Target All Revenue</th>
                                                <th class="text-right">Laptop (90%)</th>
                                                <th class="text-right">Aksesoris (10%)</th>
                                                <th class="text-right">Qty Laptop</th>
                                                <th class="text-right">KLA Care</th>
                                                <th class="text-right">Norton</th>
                                                <th class="text-right">Screen Guard</th>
                                                <th class="text-center col-actions">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody id="savedTargetsBody">
                                            <tr><td colspan="10" class="empty-cell">Memuat daftar target sales...</td></tr>
                                        </tbody>
                                        <tfoot id="savedTargetsFoot"></tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewTargetSales -->

                <!-- VIEW KHUSUS SUPER ADMIN: PRICE LIST CABANG KEDIRI (SYNC DARI ERP) -->
                <div id="viewPriceList" class="dashboard-view hidden">
                    <!-- KPI Ringkasan Price List -->
                    <section class="dashboard-section">
                        <div class="kpi-grid">
                            <article class="kpi-card kpi-primary">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Produk <?= $branchNameEsc ?></span>
                                    <span class="kpi-icon">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="plKpiTotal">0 Item</div>
                                <div class="kpi-sub" id="plKpiStok">Total stok tersedia: 0 unit</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Kategori &amp; Brand</span>
                                    <span class="kpi-icon icon-indigo">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="plKpiKategori">0 Kategori</div>
                                <div class="kpi-sub" id="plKpiBrand">0 brand terdaftar</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Produk Harga Promo</span>
                                    <span class="kpi-icon icon-emerald">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="plKpiPromo">0 Item</div>
                                <div class="kpi-sub">Item dengan harga coret promo ERP</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Sinkronisasi ERP</span>
                                    <span class="kpi-icon icon-amber">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value kpi-value-name" id="plKpiLastSync">Belum Sync</div>
                                <div class="kpi-sub" id="plKpiLastSyncMeta"><?= $branchLabelEsc ?> (<?= $kodeCabangEsc ?>) · Export Price List</div>
                            </article>
                        </div>
                    </section>

                    <!-- Filter Price List -->
                    <section class="filter-card">
                        <div class="pl-filter-grid">
                            <div class="filter-group">
                                <label for="plFilterKategori">Kategori Barang</label>
                                <select id="plFilterKategori" class="form-control">
                                    <option value="ALL">Semua Kategori</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="plFilterBrand">Brand / Merk</label>
                                <select id="plFilterBrand" class="form-control">
                                    <option value="ALL">Semua Brand</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="plFilterLaptopAging">Laptop</label>
                                <select id="plFilterLaptopAging" class="form-control">
                                    <option value="all">Semua Produk</option>
                                    <option value="aging">Aging</option>
                                    <option value="non_aging">Non-Aging</option>
                                </select>
                            </div>
                            <div class="filter-group filter-search">
                                <label for="plFilterSearch">Cari Nama Barang / Spesifikasi</label>
                                <div class="search-input-wrap">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="plFilterSearch" class="form-control" placeholder="Contoh: Ideapad, RTX, SSD, Monitor, Asus...">
                                </div>
                            </div>
                            <div class="pl-filter-actions">
                                <label class="checkbox-inline-label">
                                    <input type="checkbox" id="plFilterPromoOnly">
                                    <span>Hanya Promo</span>
                                </label>
                                <button type="button" class="btn btn-ghost btn-sm" id="btnPlResetFilters">Reset Filter</button>
                            </div>
                        </div>
                    </section>

                    <!-- Tabel Price List Cabang Kediri -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Daftar Price List — <?= $branchLabelEsc ?></h3>
                                    <p class="card-desc">Sumber resmi ERP KLA (Dashboard &rarr; Pricelist Barang &rarr; <?= $branchLabelEsc ?> &rarr; Export Price List)</p>
                                </div>
                                <div class="card-header-actions">
                                    <div class="table-controls">
                                        <label class="inline-label">
                                            Tampilkan
                                            <select id="plPerPage" class="form-control form-control-sm">
                                                <option value="50" selected>50</option>
                                                <option value="100">100</option>
                                                <option value="ALL">Semua</option>
                                            </select>
                                        </label>
                                    </div>
                                    <button type="button" class="btn btn-outline btn-sm" id="btnCardDownloadPlPdf" title="Download Price List (.PDF)">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                        <span>Download PDF</span>
                                    </button>
                                    <button type="button" class="btn btn-primary btn-sm btn-erp-sync" id="btnCardSyncPriceList">
                                        <svg class="erp-sync-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                        <span id="btnCardSyncPriceListText">Sync dari ERP</span>
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="plTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th class="sortable" data-pl-sort="kategori">Kategori <span class="sort-icon"></span></th>
                                            <th class="sortable" data-pl-sort="brand">Brand <span class="sort-icon"></span></th>
                                            <th class="sortable" data-pl-sort="nama_barang">Nama Barang &amp; Spesifikasi <span class="sort-icon"></span></th>
                                            <th class="sortable text-center" data-pl-sort="stok">Stok <span class="sort-icon"></span></th>
                                            <th class="sortable text-right" data-pl-sort="harga_hd">HD <span class="sort-icon"></span></th>
                                            <th class="sortable text-right" data-pl-sort="harga_h1">H1 <span class="sort-icon"></span></th>
                                            <th class="sortable text-right" data-pl-sort="harga_h2">H2 <span class="sort-icon"></span></th>
                                        </tr>
                                    </thead>
                                    <tbody id="plTableBody">
                                        <tr><td colspan="8" class="empty-cell">Memuat data Price List <?= $branchLabelEsc ?>...</td></tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pagination-bar">
                                <div class="pagination-info" id="plPaginationInfo">Menampilkan 0 item</div>
                                <div class="pagination-controls" id="plPaginationControls"></div>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewPriceList -->

                <!-- VIEW KHUSUS SUPER ADMIN: CONVERTION LEADS SALES -->
                <div id="viewConvertionLeads" class="dashboard-view hidden">
                    <!-- Header Judul Tengah & Filter Periode -->
                    <section class="dashboard-section">
                        <div class="cl-hero-banner">
                            <div class="cl-hero-eyebrow">
                                <span class="cl-hero-dot"></span>
                                <span><?= strtoupper($brandNameEsc) ?> &middot; SALES CONVERSION ANALYTICS</span>
                            </div>
                            <h2 class="cl-hero-title">Convertion Leads Sales Store <?= $branchNameEsc ?></h2>
                            <div class="cl-hero-rule" aria-hidden="true"></div>
                            <div class="cl-period-bar">
                                <select id="clFilterBulan" class="form-control form-control-sm cl-period-select" aria-label="Pilih Bulan">
                                    <option value="1">Januari</option>
                                    <option value="2">Februari</option>
                                    <option value="3">Maret</option>
                                    <option value="4">April</option>
                                    <option value="5">Mei</option>
                                    <option value="6">Juni</option>
                                    <option value="7">Juli</option>
                                    <option value="8">Agustus</option>
                                    <option value="9">September</option>
                                    <option value="10">Oktober</option>
                                    <option value="11">November</option>
                                    <option value="12">Desember</option>
                                    <option value="ALL">Semua Bulan</option>
                                </select>
                                <select id="clFilterTahun" class="form-control form-control-sm cl-period-select" aria-label="Pilih Tahun"></select>
                                <button type="button" class="btn btn-sm cl-btn-current" id="btnClCurrentMonth">Bulan Ini</button>
                                <button type="button" class="btn btn-sm cl-btn-reset" id="btnClResetPeriod" title="Reset seluruh angka Deal & Loss periode ini menjadi 0">Reset Angka</button>
                                <span class="cl-team-pill" id="clTeamSummaryPill">Tim: 0 Leads &middot; 0 Deal &middot; 0 Loss (0.0%)</span>
                            </div>
                        </div>
                    </section>

                    <!-- Rekap Convertion Semua Sales (Glassmorphism Cards) -->
                    <section class="dashboard-section">
                        <div class="cl-section-head">
                            <div>
                                <h3 class="section-heading">Rekap Convertion Deal &amp; Loss per Sales</h3>
                                <p class="card-desc">Persentase dihitung otomatis: <code>(Total Deal / Total Leads) &times; 100%</code></p>
                            </div>
                        </div>
                        <div class="cl-glass-grid" id="clSalesCardsGrid">
                            <div class="cl-empty-card">Memuat rekap convertion leads sales...</div>
                        </div>
                    </section>

                    <!-- Form Input Rekap Convertion Leads (Loss) -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Input Rekap Convertion Leads</h3>
                                    <p class="card-desc">Input data Deal atau Loss per sales (seluruh angka rekap dihitung dari input Anda)</p>
                                </div>
                            </div>
                            <form id="clInputForm">
                                <div class="cl-form-grid">
                                    <div class="form-group">
                                        <label for="clInputTanggal">Tanggal <span class="req">*</span></label>
                                        <input type="date" id="clInputTanggal" name="tanggal" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="clInputSales">Nama Sales <span class="req">*</span></label>
                                        <select id="clInputSales" name="nama_sales" class="form-control" required>
                                            <option value="">-- Pilih Nama Sales --</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="clInputStatus">Status Leads <span class="req">*</span></label>
                                        <select id="clInputStatus" name="status" class="form-control" required>
                                            <option value="Loss" selected>Loss</option>
                                            <option value="Deal">Deal</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="clInputQty">Jumlah <span class="req">*</span></label>
                                        <input type="number" id="clInputQty" name="qty" class="form-control num-acct" min="1" step="1" value="1" inputmode="numeric" required>
                                    </div>
                                    <div class="form-group" id="clJenisLossGroup">
                                        <label for="clInputJenisLoss">Jenis Loss <span class="req">*</span></label>
                                        <select id="clInputJenisLoss" name="jenis_loss" class="form-control" required>
                                            <option value="">-- Pilih Jenis Loss --</option>
                                            <option value="No stock / Tidak ada unit yang di cari">No stock / Tidak ada unit yang di cari</option>
                                            <option value="Discontinue / EOL">Discontinue / EOL</option>
                                            <option value="Reject lising / Cicilan mahal">Reject lising / Cicilan mahal</option>
                                            <option value="Budgeting">Budgeting</option>
                                            <option value="Survey / Pikir-pikir">Survey / Pikir-pikir</option>
                                            <option value="Cari second">Cari second</option>
                                            <option value="Tukar tambah tidak cocok">Tukar tambah tidak cocok</option>
                                            <option value="Lainnya">Lainnya</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="clInputKeterangan">Keterangan</label>
                                        <input type="text" id="clInputKeterangan" name="keterangan" class="form-control" placeholder="Informasi tambahan (mis: tipe unit, budget, catatan)...">
                                    </div>
                                    <div class="form-group cl-submit-wrap">
                                        <button type="submit" class="btn btn-primary" id="btnClSaveLoss">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                            <span id="btnClSaveLossLabel">Simpan</span>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- 3 Kartu Analitik: Line Graph (Loss per Sales), Bar Graph (Loss per Jenis), & Tabel Ranking Jenis Loss -->
                    <section class="dashboard-section">
                        <div class="cl-analytics-grid">
                            <article class="card cl-chart-card">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Total Loss per Sales</h3>
                                        <p class="card-desc">Grafik garis perbandingan jumlah Loss masing-masing sales</p>
                                    </div>
                                </div>
                                <div class="cl-chart-box">
                                    <canvas id="clChartLossBySales"></canvas>
                                </div>
                            </article>

                            <article class="card cl-chart-card">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Total Loss per Jenis</h3>
                                        <p class="card-desc">Grafik batang distribusi Loss berdasarkan 8 kategori</p>
                                    </div>
                                </div>
                                <div class="cl-chart-box">
                                    <canvas id="clChartLossByJenis"></canvas>
                                </div>
                            </article>

                            <article class="card cl-ranking-card">
                                <div class="card-header">
                                    <div>
                                        <h3 class="card-title">Jenis Loss Terbanyak &amp; Porsi Tim</h3>
                                        <p class="card-desc">Persentase kontribusi tiap jenis Loss terhadap total Loss seluruh tim</p>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="data-table cl-modern-table" id="clRankingTable">
                                        <thead>
                                            <tr>
                                                <th class="col-no">#</th>
                                                <th>Jenis Loss</th>
                                                <th class="text-right">Loss</th>
                                                <th>Porsi Tim</th>
                                            </tr>
                                        </thead>
                                        <tbody id="clRankingBody">
                                            <tr><td colspan="4" class="empty-cell">Memuat data jenis loss...</td></tr>
                                        </tbody>
                                        <tfoot id="clRankingFoot"></tfoot>
                                    </table>
                                </div>
                            </article>
                        </div>
                    </section>

                    <!-- Riwayat Catatan Loss -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Riwayat Input Loss Leads</h3>
                                    <p class="card-desc" id="clEntriesSummary">Daftar catatan Loss pada periode aktif</p>
                                </div>
                                <div class="card-header-actions">
                                    <div class="search-input-wrap gr-search-wrap">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                        <input type="text" id="clSearchEntries" class="form-control form-control-sm" placeholder="Cari sales / jenis / keterangan...">
                                    </div>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table" id="clEntriesTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th>Tanggal</th>
                                            <th>Nama Sales</th>
                                            <th>Status</th>
                                            <th class="text-right">Qty</th>
                                            <th>Jenis Loss</th>
                                            <th>Keterangan</th>
                                            <th class="text-center col-actions">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="clEntriesBody">
                                        <tr><td colspan="8" class="empty-cell">Belum ada catatan pada periode ini.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewConvertionLeads -->

                <!-- VIEW KHUSUS SUPER ADMIN: REKAP GOOGLE REVIEW PER SALES -->
                <div id="viewRekapGoogleReview" class="dashboard-view hidden">
                    <!-- Header Judul & Filter Periode Bulan / Tahun -->
                    <section class="filter-card">
                        <div class="gr-header-bar">
                            <div>
                                <div class="gr-breadcrumb">Laporan &amp; Stok &rsaquo; Rekap Google Review</div>
                                <h2 class="gr-page-title" id="grPageTitle">Rekap Google Review Bulan Berjalan</h2>
                            </div>
                            <div class="gr-period-controls">
                                <select id="grFilterBulan" class="form-control form-control-sm" aria-label="Pilih Bulan">
                                    <option value="1">Januari</option>
                                    <option value="2">Februari</option>
                                    <option value="3">Maret</option>
                                    <option value="4">April</option>
                                    <option value="5">Mei</option>
                                    <option value="6">Juni</option>
                                    <option value="7">Juli</option>
                                    <option value="8">Agustus</option>
                                    <option value="9">September</option>
                                    <option value="10">Oktober</option>
                                    <option value="11">November</option>
                                    <option value="12">Desember</option>
                                </select>
                                <select id="grFilterTahun" class="form-control form-control-sm" aria-label="Pilih Tahun"></select>
                                <button type="button" class="btn btn-outline btn-sm" id="btnGrCurrentMonth">Bulan Ini</button>
                            </div>
                        </div>
                    </section>

                    <!-- KPI Ringkasan Google Review -->
                    <section class="dashboard-section">
                        <div class="kpi-grid kpi-grid-3">
                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Total Google Review (<span class="gr-period-label">-</span>)</span>
                                    <span class="kpi-icon icon-purple">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="grKpiTotal">0</div>
                                <div class="kpi-sub" id="grKpiTodaySub">+0 review hari ini</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Rata-rata per Sales</span>
                                    <span class="kpi-icon icon-blue">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value" id="grKpiAvg">0</div>
                                <div class="kpi-sub" id="grKpiSalesCount">Dari 0 sales aktif</div>
                            </article>

                            <article class="kpi-card">
                                <div class="kpi-head">
                                    <span class="kpi-label">Top Sales Google Review</span>
                                    <span class="kpi-icon icon-gold">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>
                                    </span>
                                </div>
                                <div class="kpi-value kpi-value-name" id="grKpiTopName">-</div>
                                <div class="kpi-sub" id="grKpiTopCount">0 Review</div>
                            </article>
                        </div>
                    </section>

                    <!-- Form Input Google Review per Sales -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title">Input Google Review per Sales</h3>
                                    <p class="card-desc">Catat atau perbarui jumlah Google Review harian per sales (otomatis terhubung dengan Report Harian Sales).</p>
                                </div>
                            </div>
                            <form id="grInputForm" class="gr-input-form">
                                <div class="gr-form-grid">
                                    <div class="form-group">
                                        <label for="grInputSales">Nama Sales <span class="req">*</span></label>
                                        <select id="grInputSales" name="nama_sales" class="form-control" required>
                                            <option value="">-- Pilih Sales --</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="grInputTanggal">Tanggal <span class="req">*</span></label>
                                        <input type="date" id="grInputTanggal" name="tanggal" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="grInputCount">Jumlah Google Review <span class="req">*</span></label>
                                        <div class="gr-stepper-wrap">
                                            <button type="button" class="btn btn-outline btn-sm gr-step-btn" id="btnGrMinus" aria-label="Kurangi">-</button>
                                            <input type="number" id="grInputCount" name="review_count" class="form-control num-acct gr-count-input" min="0" step="1" value="1" inputmode="numeric" required>
                                            <button type="button" class="btn btn-outline btn-sm gr-step-btn" id="btnGrPlus" aria-label="Tambah">+</button>
                                        </div>
                                    </div>
                                    <div class="form-group gr-submit-group">
                                        <button type="submit" class="btn btn-primary" id="btnGrSave">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                            <span id="btnGrSaveLabel">Simpan Google Review</span>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </section>

                    <!-- Tabel Rekap & Riwayat Harian Google Review -->
                    <section class="dashboard-section">
                        <div class="card">
                            <div class="card-header">
                                <div class="gr-tab-buttons" role="tablist">
                                    <button type="button" class="btn btn-primary btn-sm" id="btnGrTabRekap" role="tab" aria-selected="true">Rekap per Sales</button>
                                    <button type="button" class="btn btn-outline btn-sm" id="btnGrTabHarian" role="tab" aria-selected="false">Riwayat Harian</button>
                                </div>
                                <div class="card-header-actions">
                                    <div class="search-input-wrap gr-search-wrap">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                        <input type="text" id="grSearchSales" class="form-control form-control-sm" placeholder="Cari nama sales...">
                                    </div>
                                    <button type="button" class="btn btn-outline btn-sm" id="btnGrRefresh" title="Muat ulang data Rekap Google Review">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                        <span>Muat Ulang</span>
                                    </button>
                                </div>
                            </div>

                            <div id="grPanelRekap" class="table-responsive">
                                <table class="data-table" id="grRekapTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th>Nama Sales</th>
                                            <th class="text-right">Hari Ini</th>
                                            <th class="text-right">Total <span class="gr-period-label">Bulan Ini</span></th>
                                            <th>Kontribusi</th>
                                            <th class="text-center col-actions">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="grRekapBody">
                                        <tr><td colspan="6" class="empty-cell">Memuat rekap Google Review...</td></tr>
                                    </tbody>
                                </table>
                            </div>

                            <div id="grPanelHarian" class="table-responsive hidden">
                                <table class="data-table" id="grHarianTable">
                                    <thead>
                                        <tr>
                                            <th>Tanggal</th>
                                            <th>Nama Sales</th>
                                            <th class="text-right">Jumlah Review</th>
                                            <th class="text-center col-actions">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="grHarianBody">
                                        <tr><td colspan="4" class="empty-cell">Memuat riwayat harian...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewRekapGoogleReview -->

                <?php
                $shRenderPart = 'view';
                $shViewClass = 'dashboard-view hidden';
                require __DIR__ . '/includes/shift_handover_view.php';
                ?>

                <!-- VIEW KHUSUS SUPER ADMIN: REPORT SOA (ERP REPORT PENJUALAN OFFLINE) -->
                <div id="viewReportSoa" class="dashboard-view hidden">
                    <!-- Glassmorphic Hero & Filter Controls -->
                    <section class="dashboard-section">
                        <div class="soa-glass-hero">
                            <div class="soa-hero-top">
                                <div>
                                    <div class="soa-hero-eyebrow">
                                        <span class="soa-live-dot"></span>
                                        <span>ERP Report Penjualan &middot; <?= $branchLabelEsc ?> &middot; Offline</span>
                                    </div>
                                    <h2 class="soa-hero-title">Report SOA (Source of Awareness)</h2>
                                    <p class="soa-hero-sub" id="soaHeroSub">Menampilkan 1 Nomor Faktur = 1 SOA beserta Total Transaksi dari ERP KLA</p>
                                </div>
                                <div class="soa-hero-actions">
                                    <select id="soaFilterBulan" class="soa-glass-select" aria-label="Pilih Bulan">
                                        <option value="1">Januari</option>
                                        <option value="2">Februari</option>
                                        <option value="3">Maret</option>
                                        <option value="4">April</option>
                                        <option value="5">Mei</option>
                                        <option value="6">Juni</option>
                                        <option value="7">Juli</option>
                                        <option value="8">Agustus</option>
                                        <option value="9">September</option>
                                        <option value="10">Oktober</option>
                                        <option value="11">November</option>
                                        <option value="12">Desember</option>
                                    </select>
                                    <select id="soaFilterTahun" class="soa-glass-select" aria-label="Pilih Tahun"></select>
                                    <button type="button" class="btn btn-outline btn-sm soa-glass-btn" id="btnSoaCurrentMonth">Bulan Ini</button>
                                    <button type="button" class="btn btn-primary btn-sm" id="btnSoaRefreshErp">
                                        <svg class="erp-sync-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                        <span id="btnSoaRefreshErpText">Sync ERP</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Segmented Category Filter (Semua / Laptop / Aksesoris) + SOA & Search -->
                            <div class="soa-filter-strip">
                                <div class="soa-cat-segmented" role="tablist" aria-label="Filter Kategori Barang">
                                    <button type="button" class="soa-cat-pill active" data-soa-cat="ALL" role="tab" aria-selected="true">
                                        <span>Semua</span>
                                        <strong class="soa-pill-count" id="soaCountAll">0</strong>
                                    </button>
                                    <button type="button" class="soa-cat-pill" data-soa-cat="Laptop" role="tab" aria-selected="false" title="Laptop, Tablet, Prosesor, PC/AIO">
                                        <span>Laptop</span>
                                        <strong class="soa-pill-count" id="soaCountLaptop">0</strong>
                                    </button>
                                    <button type="button" class="soa-cat-pill" data-soa-cat="Aksesoris" role="tab" aria-selected="false" title="Selain Laptop, Tablet, Prosesor, PC/AIO">
                                        <span>Aksesoris</span>
                                        <strong class="soa-pill-count" id="soaCountAksesoris">0</strong>
                                    </button>
                                </div>

                                <div class="soa-filter-right">
                                    <select id="soaFilterChannel" class="soa-glass-select" aria-label="Filter Kanal SOA">
                                        <option value="ALL">Semua SOA</option>
                                    </select>
                                    <div class="soa-search-box">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                        <input type="text" id="soaSearchInput" placeholder="Cari No. Faktur, SOA, customer, sales...">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Glassmorphic KPI Cards -->
                    <section class="dashboard-section">
                        <div class="soa-kpi-grid">
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Total Faktur (SO)</div>
                                <div class="soa-kpi-value" id="soaKpiFaktur">0</div>
                                <div class="soa-kpi-sub" id="soaKpiFakturSub">0 Laptop &middot; 0 Aksesoris</div>
                            </article>
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Total Transaksi</div>
                                <div class="soa-kpi-value" id="soaKpiOmzet">Rp 0</div>
                                <div class="soa-kpi-sub" id="soaKpiAvgSub">Rata-rata Rp 0 / faktur</div>
                            </article>
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Top SOA Terbanyak</div>
                                <div class="soa-kpi-value soa-kpi-name" id="soaKpiTopName">-</div>
                                <div class="soa-kpi-sub" id="soaKpiTopSub">0 faktur (0,0%)</div>
                            </article>
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Kanal SOA Aktif</div>
                                <div class="soa-kpi-value" id="soaKpiChannelCount">0</div>
                                <div class="soa-kpi-sub" id="soaKpiSyncMeta">Menunggu sinkronisasi ERP...</div>
                            </article>
                        </div>
                    </section>

                    <!-- Glassmorphic Analytics: Breakdown per SOA + Chart -->
                    <section class="dashboard-section">
                        <div class="soa-analytics-grid">
                            <div class="soa-glass-card">
                                <div class="soa-card-head">
                                    <div>
                                        <h3 class="card-title">Ringkasan per SOA</h3>
                                        <p class="card-desc">Klik salah satu kanal SOA untuk memfilter tabel faktur di bawah</p>
                                    </div>
                                    <button type="button" class="btn btn-ghost btn-sm hidden" id="btnSoaClearChannel">Tampilkan Semua SOA</button>
                                </div>
                                <div class="soa-rank-list" id="soaRankList">
                                    <div class="empty-cell">Memuat data SOA dari ERP...</div>
                                </div>
                            </div>

                            <div class="soa-glass-card">
                                <div class="soa-card-head">
                                    <div>
                                        <h3 class="card-title">Distribusi Faktur per SOA</h3>
                                        <p class="card-desc">Proporsi jumlah nomor faktur berdasarkan sumber informasi customer</p>
                                    </div>
                                </div>
                                <div class="soa-chart-wrap">
                                    <canvas id="soaDistributionChart"></canvas>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Glassmorphic Table: 1 Nomor Faktur = 1 SOA & Total Transaksi -->
                    <section class="dashboard-section">
                        <div class="soa-glass-card">
                            <div class="soa-card-head">
                                <div>
                                    <h3 class="card-title">Daftar Nomor Faktur &amp; SOA</h3>
                                    <p class="card-desc" id="soaTableMeta">1 Nomor Faktur = 1 SOA &middot; Kategori Laptop mencakup Laptop, Tablet, Prosesor, dan PC/AIO</p>
                                </div>
                                <div class="card-header-actions">
                                    <label class="inline-label">
                                        Tampilkan
                                        <select id="soaPerPage" class="form-control form-control-sm">
                                            <option value="25" selected>25</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                            <option value="ALL">Semua</option>
                                        </select>
                                    </label>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="soaInvoiceTable">
                                    <thead>
                                        <tr>
                                            <th class="col-no">#</th>
                                            <th>Nomor Faktur</th>
                                            <th>Tanggal</th>
                                            <th>SOA</th>
                                            <th class="text-center">Kategori</th>
                                            <th>Customer &amp; Sales</th>
                                            <th class="text-right">Total Transaksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="soaInvoiceBody">
                                        <tr><td colspan="7" class="empty-cell">Memuat data Report SOA dari ERP...</td></tr>
                                    </tbody>
                                    <tfoot id="soaInvoiceFoot"></tfoot>
                                </table>
                            </div>

                            <div class="pagination-bar">
                                <div class="pagination-info" id="soaPaginationInfo">Menampilkan 0 faktur</div>
                                <div class="pagination-controls" id="soaPaginationControls"></div>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewReportSoa -->

                <!-- VIEW KHUSUS SUPER ADMIN: CRM WHATSAPP (TERHUBUNG CHROME EXTENSION) -->
                <div id="viewWaCrm" class="dashboard-view hidden">
                    <section class="dashboard-section">
                        <div class="soa-glass-hero">
                            <div class="soa-hero-top">
                                <div>
                                    <div class="soa-hero-eyebrow">
                                        <span class="soa-live-dot"></span>
                                        <span>Mini-CRM WhatsApp Web &middot; <?= $branchLabelEsc ?></span>
                                    </div>
                                    <h2 class="soa-hero-title">Dashboard CRM WhatsApp</h2>
                                    <p class="soa-hero-sub">Tracking leads chat WhatsApp, jadwal follow-up prioritas, dan realisasi Deal / Loss dari Chrome Extension Side Panel</p>
                                </div>
                                <div class="soa-hero-actions">
                                    <button type="button" class="btn btn-outline btn-sm soa-glass-btn" id="btnWaCrmSetup">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                                        <span>Koneksi Extension</span>
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm soa-glass-btn" id="btnWaCrmRefresh">Refresh</button>
                                    <button type="button" class="btn btn-primary btn-sm" id="btnWaCrmAdd">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                        <span>Tambah Lead</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- KPI Cards -->
                    <section class="dashboard-section">
                        <div class="wacrm-kpi-grid">
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Total Leads WA</div>
                                <div class="soa-kpi-value" id="waCrmKpiTotal">0</div>
                                <div class="soa-kpi-sub" id="waCrmKpiChatSub">0 Chat Masuk &middot; 0 Pending</div>
                            </article>
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Follow-Up Prioritas</div>
                                <div class="soa-kpi-value" id="waCrmKpiPrio" style="color:#d97706;">0</div>
                                <div class="soa-kpi-sub" id="waCrmKpiOverdueSub">0 jatuh tempo / overdue</div>
                            </article>
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Total Deal</div>
                                <div class="soa-kpi-value" id="waCrmKpiDeal" style="color:#059669;">0</div>
                                <div class="soa-kpi-sub" id="waCrmKpiConvSub">Konversi 0,0%</div>
                            </article>
                            <article class="soa-glass-kpi">
                                <div class="soa-kpi-label">Omzet Deal WA</div>
                                <div class="soa-kpi-value" id="waCrmKpiOmzet" style="color:#6b21a8;">Rp 0</div>
                                <div class="soa-kpi-sub" id="waCrmKpiLossSub">0 Loss / Batal</div>
                            </article>
                        </div>
                    </section>

                    <!-- Filter & Tabel Leads -->
                    <section class="dashboard-section">
                        <div class="soa-glass-card">
                            <div class="soa-card-head">
                                <div>
                                    <h3 class="card-title">Daftar Leads &amp; Tracking Chat WhatsApp</h3>
                                    <p class="card-desc">Sinkron otomatis setiap kali CS menyimpan data dari Side Panel Chrome Extension di web.whatsapp.com</p>
                                </div>
                                <div class="wacrm-filters">
                                    <input type="date" id="waCrmDateFrom" class="form-control form-control-sm" aria-label="Dari tanggal">
                                    <span class="cdf-sep">&ndash;</span>
                                    <input type="date" id="waCrmDateTo" class="form-control form-control-sm" aria-label="Sampai tanggal">
                                    <select id="waCrmFilterKategori" class="form-control form-control-sm" aria-label="Filter Kategori">
                                        <option value="ALL">Semua Kategori</option>
                                        <option value="Laptop">Laptop</option>
                                        <option value="Aksesoris">Aksesoris</option>
                                        <option value="PC Rakitan">PC Rakitan</option>
                                        <option value="Lainnya / Servis">Lainnya / Servis</option>
                                    </select>
                                    <select id="waCrmFilterStatus" class="form-control form-control-sm" aria-label="Filter Status">
                                        <option value="ALL">Semua Status</option>
                                        <option value="Chat Masuk">Chat Masuk</option>
                                        <option value="Pending">Pending</option>
                                        <option value="Follow-Up">Follow-Up</option>
                                        <option value="Deal">Deal</option>
                                        <option value="Loss">Loss / Batal</option>
                                    </select>
                                    <select id="waCrmFilterCs" class="form-control form-control-sm" aria-label="Filter CS">
                                        <option value="ALL">Semua CS</option>
                                    </select>
                                    <select id="waCrmFilterPrio" class="form-control form-control-sm" aria-label="Filter Prioritas">
                                        <option value="ALL">Semua Prioritas</option>
                                        <option value="1">Prioritas Follow-Up</option>
                                    </select>
                                    <input type="text" id="waCrmSearch" class="form-control form-control-sm" placeholder="Cari nama, WA, catatan..." style="min-width:180px;">
                                    <button type="button" class="btn btn-ghost btn-sm" id="btnWaCrmReset">Reset</button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="data-table" id="waCrmTable">
                                    <thead>
                                        <tr>
                                            <th>Pelanggan &amp; No. WA</th>
                                            <th>Kategori</th>
                                            <th>Status &amp; Detail</th>
                                            <th>Follow-Up</th>
                                            <th>CS &amp; Catatan</th>
                                            <th>Update</th>
                                            <th class="text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="waCrmTableBody">
                                        <tr><td colspan="7" class="empty-cell">Memuat data CRM WhatsApp...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div><!-- /#viewWaCrm -->

                <!-- Modal Edit Total Manual Google Review per Sales -->
                <div class="modal-overlay hidden" id="grEditTotalModal" role="dialog" aria-modal="true" aria-labelledby="grEditTotalModalTitle">
                    <div class="modal modal-sm">
                        <div class="modal-header">
                            <h3 id="grEditTotalModalTitle">Edit Total Google Review</h3>
                            <button type="button" class="modal-close" data-close-modal="grEditTotalModal" aria-label="Tutup">&times;</button>
                        </div>
                        <form id="grEditTotalForm">
                            <div class="modal-body">
                                <div class="gr-modal-meta">
                                    <div><span>Sales:</span> <strong id="grModalSalesName">-</strong></div>
                                    <div><span>Periode:</span> <strong id="grModalPeriodLabel">-</strong></div>
                                </div>
                                <div class="form-group" style="margin-top: 12px;">
                                    <label for="grModalTotalInput">Total Google Review <span class="req">*</span></label>
                                    <input type="number" id="grModalTotalInput" class="form-control num-acct" min="0" step="1" inputmode="numeric" required>
                                    <span class="field-help">Total ini otomatis menyesuaikan catatan Google Review sales pada bulan terpilih.</span>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline" data-close-modal="grEditTotalModal">Batal</button>
                                <button type="submit" class="btn btn-primary" id="btnGrModalSaveTotal">
                                    <span id="btnGrModalSaveTotalLabel">Simpan Total</span>
                                </button>
                            </div>
                        </form>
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

    <!-- Modal: Tambah / Edit Transaksi -->
    <div class="modal-overlay hidden" id="transactionModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-card">
            <div class="modal-header">
                <h3 id="modalTitle">Tambah Data Transaksi</h3>
                <button type="button" class="modal-close" data-close-modal="transactionModal">&times;</button>
            </div>
            <form id="transactionForm">
                <input type="hidden" id="txId" name="id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="txNamaSales">Nama Sales <span class="req">*</span></label>
                            <input type="text" id="txNamaSales" name="nama_sales" class="form-control" list="salesDatalist" required placeholder="Masukkan atau pilih nama sales">
                            <datalist id="salesDatalist"></datalist>
                        </div>
                        <div class="form-group">
                            <label for="txTanggal">Tanggal Transaksi <span class="req">*</span></label>
                            <input type="date" id="txTanggal" name="tanggal_transaksi" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="txNamaBarang">Nama Barang <span class="req">*</span></label>
                        <input type="text" id="txNamaBarang" name="nama_barang" class="form-control" required placeholder="Contoh: Ideapad Slim 3 82XN00C5ID">
                    </div>

                    <div class="form-group">
                        <label for="txSn">Serial Number / SN (Opsional)</label>
                        <input type="text" id="txSn" name="sn" class="form-control" placeholder="Kosongkan jika barang tidak memiliki SN" autocomplete="off">
                    </div>

                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label for="txQty">Qty <span class="req">*</span></label>
                            <input type="number" id="txQty" name="qty" class="form-control" min="1" value="1" required>
                        </div>
                        <div class="form-group">
                            <label for="txJumlah">Jumlah (Rp) <span class="req">*</span></label>
                            <input type="number" id="txJumlah" name="jumlah" class="form-control" min="0" step="1" value="0" required>
                        </div>
                        <div class="form-group">
                            <label for="txHargaH">Harga [Kolom H] <span class="req">*</span></label>
                            <select id="txHargaH" name="harga_h" class="form-control" required>
                                <option value="H2">H2</option>
                                <option value="H1">H1</option>
                                <option value="HD">HD</option>
                                <option value="< HD">&lt; HD</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label for="txKelompok">Kategori / Kelompok</label>
                            <input type="text" id="txKelompok" name="kelompok" class="form-control" list="kelompokDatalist" placeholder="LAP - LAPTOP">
                            <datalist id="kelompokDatalist">
                                <option value="LAP - LAPTOP"></option>
                                <option value="TAB - TABLET"></option>
                                <option value="PC/AIO - PC/AIO"></option>
                                <option value="PRN - PRINTER"></option>
                                <option value="ACC - AKSESORIS LAPTOP"></option>
                                <option value="SG - SCREENGUARD"></option>
                                <option value="JASA - JASA"></option>
                                <option value="BNS - BONUS"></option>
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label for="txNoFaktur">No. Faktur (Opsional)</label>
                            <input type="text" id="txNoFaktur" name="no_faktur" class="form-control" placeholder="SO/00001/202612">
                        </div>
                        <div class="form-group">
                            <label for="txCustomer">Nama Customer (Opsional)</label>
                            <input type="text" id="txCustomer" name="nama_customer" class="form-control" placeholder="Nama pembeli">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close-modal="transactionModal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveTransaction">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Upload Excel / CSV & Sinkronisasi Akurat -->
    <div class="modal-overlay hidden" id="importModal" role="dialog" aria-modal="true" aria-labelledby="importModalTitle">
        <div class="modal-card modal-card-lg">
            <div class="modal-header">
                <div>
                    <h3 id="importModalTitle">Upload Excel / CSV &amp; Update Data Penjualan</h3>
                    <p class="modal-subtitle">Sinkronisasi akurat berdasarkan No. Faktur &amp; Rentang Tanggal tanpa duplikasi</p>
                </div>
                <button type="button" class="modal-close" data-close-modal="importModal">&times;</button>
            </div>
            <form id="importForm">
                <div class="modal-body modal-body-scroll">
                    <!-- Dropzone File Excel / CSV -->
                    <div class="upload-dropzone" id="excelDropzone">
                        <input type="file" id="excelFileInput" accept=".xlsx,.xls,.csv" class="hidden">
                        <div class="dropzone-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M12 18v-6"/><polyline points="9 15 12 12 15 15"/></svg>
                        </div>
                        <div class="dropzone-text">
                            <strong id="dropzoneFileName">Klik atau tarik file Excel (.xlsx / .xls / .csv) ke sini</strong>
                            <span id="dropzoneFileMeta">Mendukung format <code>report-laba-rugi-per-nota_*.xlsx</code> maupun file Excel dari sumber lain</span>
                        </div>
                        <button type="button" class="btn btn-outline btn-sm" id="btnPickExcel">Pilih File</button>
                    </div>

                    <!-- Sheet Selector (jika workbook memiliki > 1 sheet) -->
                    <div class="form-row hidden" id="sheetSelectorWrap">
                        <div class="form-group">
                            <label for="excelSheetSelect">Pilih Sheet Excel</label>
                            <select id="excelSheetSelect" class="form-control"></select>
                        </div>
                        <div class="form-group">
                            <label>Status Pembacaan</label>
                            <div class="status-pill-box" id="excelParseStatus">-</div>
                        </div>
                    </div>

                    <!-- Mode Sinkronisasi -->
                    <div class="form-group">
                        <label>Strategi Update Data</label>
                        <div class="sync-mode-grid">
                            <label class="radio-card radio-card-featured">
                                <input type="radio" name="sync_mode" value="faktur_date" checked>
                                <div>
                                    <strong>No. Faktur &amp; Rentang Tanggal <span class="pct-pill pill-emerald">Direkomendasikan</span></strong>
                                    <span>Memperbarui seluruh data pada rentang tanggal file + mencocokkan No. Faktur agar bebas duplikat. Tanggal lain tetap aman.</span>
                                </div>
                            </label>
                            <label class="radio-card">
                                <input type="radio" name="sync_mode" value="faktur_only">
                                <div>
                                    <strong>Khusus per No. Faktur</strong>
                                    <span>Hanya menimpa baris dengan No. Faktur yang ada di file Excel (cocok untuk revisi sebagian nota).</span>
                                </div>
                            </label>
                            <label class="radio-card">
                                <input type="radio" name="sync_mode" value="date_range">
                                <div>
                                    <strong>Khusus per Rentang Tanggal</strong>
                                    <span>Mengganti seluruh transaksi antara tanggal terawal hingga tanggal terakhir di file Excel.</span>
                                </div>
                            </label>
                            <label class="radio-card">
                                <input type="radio" name="sync_mode" value="replace_all">
                                <div>
                                    <strong>Ganti Seluruh Database</strong>
                                    <span>Menghapus seluruh data lama di database lalu menggantinya 100% dengan isi file ini.</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Pemetaan Kolom (Auto-detect + Opsional Edit untuk Excel Sumber Lain) -->
                    <details class="mapping-details hidden" id="columnMappingDetails">
                        <summary>
                            <span>Pemetaan Kolom Excel</span>
                            <span class="mapping-badge" id="mappingStatusBadge">Otomatis Terdeteksi</span>
                        </summary>
                        <div class="mapping-grid" id="columnMappingGrid">
                            <div class="form-group">
                                <label for="mapNamaSales">Nama Sales <span class="req">*</span></label>
                                <select id="mapNamaSales" class="form-control form-control-sm map-select" data-field="nama_sales"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapTanggal">Tanggal Transaksi <span class="req">*</span></label>
                                <select id="mapTanggal" class="form-control form-control-sm map-select" data-field="tanggal_transaksi"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapNoFaktur">No. Faktur</label>
                                <select id="mapNoFaktur" class="form-control form-control-sm map-select" data-field="no_faktur"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapNamaBarang">Nama Barang <span class="req">*</span></label>
                                <select id="mapNamaBarang" class="form-control form-control-sm map-select" data-field="nama_barang"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapQty">Qty <span class="req">*</span></label>
                                <select id="mapQty" class="form-control form-control-sm map-select" data-field="qty"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapJumlah">Jumlah (Rp) <span class="req">*</span></label>
                                <select id="mapJumlah" class="form-control form-control-sm map-select" data-field="jumlah"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapHargaH">Harga [Kolom H]</label>
                                <select id="mapHargaH" class="form-control form-control-sm map-select" data-field="harga_h"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapKelompok">Kelompok / Kategori</label>
                                <select id="mapKelompok" class="form-control form-control-sm map-select" data-field="kelompok"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapCustomer">Nama Customer</label>
                                <select id="mapCustomer" class="form-control form-control-sm map-select" data-field="nama_customer"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapMerk">Merk</label>
                                <select id="mapMerk" class="form-control form-control-sm map-select" data-field="merk"></select>
                            </div>
                            <div class="form-group">
                                <label for="mapSn">SN (Serial Number)</label>
                                <select id="mapSn" class="form-control form-control-sm map-select" data-field="sn"></select>
                            </div>
                        </div>
                    </details>

                    <!-- Live Dry-Run Preview dari MySQL -->
                    <div class="sync-preview-panel hidden" id="syncPreviewPanel">
                        <div class="sync-preview-head">
                            <strong>Preview Sinkronisasi (Cek Sebelum Simpan)</strong>
                            <span id="previewDateRangeBadge" class="badge-h badge-h1">-</span>
                        </div>
                        <div class="sync-stats-grid" id="syncStatsGrid"></div>
                        <div class="sync-warning hidden" id="syncNewSalesWarning"></div>
                        <div class="table-responsive" style="max-height: 190px; overflow-y: auto;">
                            <table class="data-table data-table-compact">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>No. Faktur</th>
                                        <th>Nama Sales</th>
                                        <th>Nama Barang</th>
                                        <th class="text-right">Qty</th>
                                        <th class="text-right">Jumlah</th>
                                        <th class="text-center">H</th>
                                    </tr>
                                </thead>
                                <tbody id="syncSampleBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Riwayat Upload Terakhir -->
                    <details class="mapping-details" id="importLogsDetails">
                        <summary>
                            <span>Riwayat Upload Terakhir</span>
                            <span class="mapping-badge badge-neutral" id="importLogsCount">0 riwayat</span>
                        </summary>
                        <div class="table-responsive" style="margin-top: 10px;">
                            <table class="data-table data-table-compact">
                                <thead>
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Nama File</th>
                                        <th>Periode</th>
                                        <th class="text-right">Faktur</th>
                                        <th class="text-right">Diperbarui / Masuk</th>
                                        <th class="text-right">Total Omzet</th>
                                    </tr>
                                </thead>
                                <tbody id="importLogsBody">
                                    <tr><td colspan="6" class="empty-cell">Belum ada riwayat upload.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close-modal="importModal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSubmitImport" disabled>Terapkan &amp; Update Database</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($isSuperAdmin): ?>
    <!-- Modal: Tambah / Edit Akun (User Sales & User CS) -->
    <div class="modal-overlay hidden" id="userModal" role="dialog" aria-modal="true" aria-labelledby="userModalTitle">
        <div class="modal-card modal-card-sm">
            <div class="modal-header">
                <h3 id="userModalTitle">Tambah Akun</h3>
                <button type="button" class="modal-close" data-close-modal="userModal">&times;</button>
            </div>
            <form id="userForm">
                <input type="hidden" id="usrId" name="id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="usrUsername">Username <span class="req">*</span></label>
                            <input type="text" id="usrUsername" name="username" class="form-control" required placeholder="misal: andri.sales / dina.cs" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="usrIsActive">Status Akun</label>
                            <select id="usrIsActive" name="is_active" class="form-control">
                                <option value="1">Aktif</option>
                                <option value="0">Nonaktif</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="usrRole">Role Akun <span class="req">*</span></label>
                        <select id="usrRole" name="role" class="form-control" required>
                            <option value="sales">User Sales</option>
                            <option value="cs">User CS</option>
                        </select>
                        <span class="field-help" id="usrRoleHelp">User CS hanya dapat melihat Kartu Pencapaian Hari Ini, On Track Achievement Store, List Laptop Aging, dan Price List.</span>
                    </div>

                    <div class="form-group">
                        <label for="usrNamaLengkap">Nama Lengkap <span class="req">*</span></label>
                        <input type="text" id="usrNamaLengkap" name="nama_lengkap" class="form-control" required placeholder="Nama lengkap pengguna">
                    </div>

                    <div class="form-group" id="usrNamaSalesGroup">
                        <label for="usrNamaSales">Hubungkan ke Nama Sales (Opsional)</label>
                        <select id="usrNamaSales" name="nama_sales" class="form-control">
                            <option value="">-- Tidak Dihubungkan --</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="usrPassword">Password <span class="req" id="usrPwdReq">*</span></label>
                        <input type="password" id="usrPassword" name="password" class="form-control" placeholder="Minimal 6 karakter" autocomplete="new-password">
                        <span class="field-help" id="usrPwdHelp">Minimal 6 karakter.</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close-modal="userModal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveUser">Simpan User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Khusus: Upload Excel List Laptop Aging (Terpisah dari Upload Utama) -->
    <div class="modal-overlay hidden" id="agingImportModal" role="dialog" aria-modal="true" aria-labelledby="agingImportTitle">
        <div class="modal-card modal-card-lg">
            <div class="modal-header">
                <div>
                    <h3 id="agingImportTitle">Upload Excel — List Laptop Aging</h3>
                    <p class="modal-subtitle">Khusus untuk update data List Laptop Aging (terpisah dan tidak mengubah Data Transaksi Penjualan utama)</p>
                </div>
                <button type="button" class="modal-close" data-close-modal="agingImportModal">&times;</button>
            </div>
            <form id="agingImportForm">
                <div class="modal-body modal-body-scroll">
                    <div class="upload-dropzone" id="agingDropzone">
                        <input type="file" id="agingFileInput" accept=".xlsx,.xls,.csv" class="hidden">
                        <div class="dropzone-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M12 18v-6"/><polyline points="9 15 12 12 15 15"/></svg>
                        </div>
                        <div class="dropzone-text">
                            <strong id="agingDropzoneName">Klik atau tarik file Excel Laptop Aging (.xlsx / .xls / .csv) ke sini</strong>
                            <span id="agingDropzoneMeta">Mendukung multi-sheet bulanan (misal Oktober 2026, November 2026, Desember 2026)</span>
                        </div>
                        <button type="button" class="btn btn-outline btn-sm" id="btnPickAgingExcel">Pilih File</button>
                    </div>

                    <div class="form-row hidden" id="agingSheetSelectorWrap">
                        <div class="form-group">
                            <label for="agingSheetSelect">Sheet yang Akan Di-upload</label>
                            <select id="agingSheetSelect" class="form-control"></select>
                        </div>
                        <div class="form-group">
                            <label>Status Pembacaan Excel</label>
                            <div class="status-pill-box" id="agingParseStatus">-</div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Strategi Update Data Laptop Aging</label>
                        <div class="sync-mode-grid">
                            <label class="radio-card radio-card-featured">
                                <input type="radio" name="aging_sync_mode" value="replace_periode" checked>
                                <div>
                                    <strong>Update per Periode / Sheet <span class="pct-pill pill-emerald">Direkomendasikan</span></strong>
                                    <span>Mengganti data khusus sheet/bulan yang dipilih; periode bulan lain tetap tersimpan aman.</span>
                                </div>
                            </label>
                            <label class="radio-card">
                                <input type="radio" name="aging_sync_mode" value="upsert_sn">
                                <div>
                                    <strong>Gabung / Update per SN</strong>
                                    <span>Memperbarui unit dengan SN yang sama pada periode tersebut dan menambahkan SN baru tanpa menghapus baris lama.</span>
                                </div>
                            </label>
                            <label class="radio-card" style="grid-column: 1 / -1;">
                                <input type="radio" name="aging_sync_mode" value="replace_all">
                                <div>
                                    <strong>Ganti Seluruh Data Laptop Aging</strong>
                                    <span>Menghapus seluruh isi tabel Laptop Aging lama lalu menggantinya 100% dengan isi file ini (data penjualan utama tetap aman).</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="sync-preview-panel hidden" id="agingPreviewPanel">
                        <div class="sync-preview-head">
                            <strong>Preview Data Laptop Aging (Cek Sebelum Simpan)</strong>
                            <span id="agingPreviewBadge" class="badge-h badge-h1">-</span>
                        </div>
                        <div class="sync-stats-grid" id="agingPreviewStats"></div>
                        <div class="table-responsive" style="max-height: 210px; overflow-y: auto;">
                            <table class="data-table data-table-compact">
                                <thead>
                                    <tr>
                                        <th>Periode</th>
                                        <th>Nama Barang</th>
                                        <th>Brand</th>
                                        <th>SN</th>
                                        <th class="text-right">Umur SN</th>
                                        <th class="text-right">Harga</th>
                                        <th>Sales / Tgl Terjual</th>
                                    </tr>
                                </thead>
                                <tbody id="agingPreviewSampleBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <details class="mapping-details" id="agingLogsDetails">
                        <summary>
                            <span>Riwayat Upload Laptop Aging</span>
                            <span class="mapping-badge badge-neutral" id="agingLogsCount">0 riwayat</span>
                        </summary>
                        <div class="table-responsive" style="margin-top: 10px;">
                            <table class="data-table data-table-compact">
                                <thead>
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Nama File</th>
                                        <th>Periode / Sheet</th>
                                        <th class="text-right">Diganti</th>
                                        <th class="text-right">Masuk</th>
                                    </tr>
                                </thead>
                                <tbody id="agingLogsBody">
                                    <tr><td colspan="5" class="empty-cell">Belum ada riwayat upload Laptop Aging.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close-modal="agingImportModal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSubmitAgingImport" disabled>Simpan Data Laptop Aging</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Unit & Status Laptop Aging -->
    <div class="modal-overlay hidden" id="agingEditModal" role="dialog" aria-modal="true" aria-labelledby="agingEditTitle">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 id="agingEditTitle">Edit Status &amp; Unit Laptop Aging</h3>
                    <p class="modal-subtitle">Ubah status menjadi Terjual / Stok Aging serta input Sales &amp; Tanggal Terjual</p>
                </div>
                <button type="button" class="modal-close" data-close-modal="agingEditModal">&times;</button>
            </div>
            <form id="agingEditForm">
                <input type="hidden" id="agEditId">
                <div class="modal-body modal-body-scroll">
                    <!-- Panel Status Penjualan -->
                    <div class="aging-status-box">
                        <div class="form-group">
                            <label>Status Unit <span class="req">*</span></label>
                            <div class="aging-status-toggle" role="radiogroup" aria-label="Status Unit Laptop Aging">
                                <label class="aging-status-opt">
                                    <input type="radio" name="ag_edit_status" id="agStatusAvailable" value="available">
                                    <span class="aging-status-pill pill-stock">Stok Aging</span>
                                </label>
                                <label class="aging-status-opt">
                                    <input type="radio" name="ag_edit_status" id="agStatusSold" value="sold">
                                    <span class="aging-status-pill pill-sold">Terjual</span>
                                </label>
                            </div>
                        </div>

                        <div class="form-row" id="agEditSoldFields" style="margin-top: 10px;">
                            <div class="form-group">
                                <label for="agEditSales">Nama Sales <span class="req" id="agSalesReq">*</span></label>
                                <input type="text" id="agEditSales" class="form-control" list="agingSalesDatalist" placeholder="Pilih atau ketik nama sales">
                                <datalist id="agingSalesDatalist"></datalist>
                            </div>
                            <div class="form-group">
                                <label for="agEditTglTerjual">Tanggal Terjual <span class="req" id="agTglReq">*</span></label>
                                <input type="date" id="agEditTglTerjual" class="form-control">
                            </div>
                        </div>
                        <span class="field-help" id="agStatusHint">Jika dipilih <strong>Stok Aging</strong>, data Sales &amp; Tanggal Terjual akan dikosongkan otomatis.</span>
                    </div>

                    <div class="target-subdivider">Detail Informasi Unit</div>

                    <div class="form-group">
                        <label for="agEditNama">Nama Barang <span class="req">*</span></label>
                        <input type="text" id="agEditNama" class="form-control" required>
                    </div>
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label for="agEditBrand">Brand</label>
                            <input type="text" id="agEditBrand" class="form-control" placeholder="ASUS / ACER / LENOVO">
                        </div>
                        <div class="form-group">
                            <label for="agEditKategori">Kategori</label>
                            <input type="text" id="agEditKategori" class="form-control" value="Laptop">
                        </div>
                        <div class="form-group">
                            <label for="agEditUmur">Umur SN (Hari)</label>
                            <input type="number" id="agEditUmur" class="form-control" min="0" step="1">
                        </div>
                    </div>
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label for="agEditSn">Serial Number (SN)</label>
                            <input type="text" id="agEditSn" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="agEditHarga">Harga (Rp)</label>
                            <input type="number" id="agEditHarga" class="form-control" min="0" step="1">
                        </div>
                        <div class="form-group">
                            <label for="agEditTglMasuk">Tanggal Masuk</label>
                            <input type="date" id="agEditTglMasuk" class="form-control">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="agEditSpek">Spesifikasi</label>
                        <textarea id="agEditSpek" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close-modal="agingEditModal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveAgingEdit">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Modal: Pilih Tier Harga & Download Price List PDF (Super Admin: HD, H1, H2) -->
    <div class="modal-overlay hidden" id="plDownloadPdfModal" role="dialog" aria-modal="true" aria-labelledby="plPdfModalTitle">
        <div class="modal-card modal-card-sm">
            <div class="modal-header">
                <div>
                    <h3 id="plPdfModalTitle">Download Price List (.PDF)</h3>
                    <p class="modal-subtitle">Pilih tier harga yang ingin ditampilkan di dokumen PDF</p>
                </div>
                <button type="button" class="modal-close" data-close-modal="plDownloadPdfModal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="pl-pdf-tier-grid">
                    <label class="pl-pdf-tier-option">
                        <input type="checkbox" id="plPdfOptHd" value="hd" checked>
                        <div class="pl-pdf-tier-body">
                            <strong>Price List HD</strong>
                            <span>Harga Dasar / Dealer</span>
                        </div>
                    </label>
                    <label class="pl-pdf-tier-option">
                        <input type="checkbox" id="plPdfOptH1" value="h1" checked>
                        <div class="pl-pdf-tier-body">
                            <strong>Price List H1</strong>
                            <span>Harga Tengah</span>
                        </div>
                    </label>
                    <label class="pl-pdf-tier-option">
                        <input type="checkbox" id="plPdfOptH2" value="h2" checked>
                        <div class="pl-pdf-tier-body">
                            <strong>Price List H2</strong>
                            <span>Harga Pricetag / Tinggi</span>
                        </div>
                    </label>
                </div>
                <div class="modal-hint" id="plPdfFilterSummary">
                    Mengunduh seluruh produk sesuai filter aktif pada menu Price List.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal="plDownloadPdfModal">Batal</button>
                <button type="button" class="btn btn-primary" id="btnConfirmDownloadPlPdf">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span id="btnConfirmDownloadPlPdfText">Download .PDF</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <script>
        window.APP_CONFIG = <?= json_encode(getBranchPublicConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        window.CURRENT_USER = <?= json_encode($currentUser, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="assets/js/app.js?v=<?= filemtime(__DIR__ . '/assets/js/app.js') ?>"></script>
    <?php if ($isSuperAdmin): ?>
    <script src="assets/js/aging.js?v=<?= filemtime(__DIR__ . '/assets/js/aging.js') ?>"></script>
    <script src="assets/js/preview_reports.js?v=<?= filemtime(__DIR__ . '/assets/js/preview_reports.js') ?>"></script>
    <script src="assets/js/penjualan_lsi.js?v=<?= filemtime(__DIR__ . '/assets/js/penjualan_lsi.js') ?>"></script>
    <script src="assets/js/price_list_pdf.js?v=<?= filemtime(__DIR__ . '/assets/js/price_list_pdf.js') ?>"></script>
    <script src="assets/js/price_list.js?v=<?= filemtime(__DIR__ . '/assets/js/price_list.js') ?>"></script>
    <script src="assets/js/rekap_google_review.js?v=<?= filemtime(__DIR__ . '/assets/js/rekap_google_review.js') ?>"></script>
    <script src="assets/js/convertion_leads.js?v=<?= filemtime(__DIR__ . '/assets/js/convertion_leads.js') ?>"></script>
    <script src="assets/js/shift_handover.js?v=<?= filemtime(__DIR__ . '/assets/js/shift_handover.js') ?>"></script>
    <script src="assets/js/report_soa.js?v=<?= filemtime(__DIR__ . '/assets/js/report_soa.js') ?>"></script>
    <script src="assets/js/wa_crm.js?v=<?= filemtime(__DIR__ . '/assets/js/wa_crm.js') ?>"></script>

    <!-- Modal: Koneksi Chrome Extension Mini-CRM WhatsApp -->
    <div class="modal-overlay hidden" id="waCrmSetupModal" role="dialog" aria-modal="true" aria-labelledby="waCrmSetupTitle">
        <div class="modal-card modal-card-md">
            <div class="modal-header">
                <div>
                    <h3 id="waCrmSetupTitle">Koneksi Chrome Extension — Mini-CRM WhatsApp</h3>
                    <p class="modal-subtitle">Salin URL Server &amp; API Key berikut ke pengaturan Side Panel Chrome Extension</p>
                </div>
                <button type="button" class="modal-close" id="btnCloseWaCrmSetup">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Server URL</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" id="waCrmSetupUrl" class="form-control" readonly>
                        <button type="button" class="btn btn-outline btn-sm" id="btnCopyWaCrmUrl">Salin</button>
                    </div>
                </div>
                <div class="form-group" style="margin-top:12px;">
                    <label>API Key Extension</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" id="waCrmSetupKey" class="form-control" readonly style="font-family:monospace;font-weight:700;">
                        <button type="button" class="btn btn-primary btn-sm" id="btnCopyWaCrmKey">Salin Key</button>
                    </div>
                </div>
                <div class="wacrm-setup-steps">
                    <strong>Cara Pasang Extension di Google Chrome:</strong>
                    <ol>
                        <li>Buka <code>chrome://extensions</code> di Google Chrome lalu aktifkan <strong>Developer mode</strong> (pojok kanan atas).</li>
                        <li>Klik <strong>Load unpacked</strong> dan pilih folder <code>chrome-extension-wa-crm</code> di dalam proyek ini.</li>
                        <li>Buka <code>https://web.whatsapp.com</code>, klik ikon extension <strong>KLA WA Mini-CRM</strong>, tekan ikon gir (Pengaturan), lalu tempel <strong>Server URL</strong> dan <strong>API Key</strong> di atas.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="btnOkWaCrmSetup">Selesai</button>
            </div>
        </div>
    </div>

    <!-- Modal: Tambah / Edit Lead CRM WhatsApp -->
    <div class="modal-overlay hidden" id="waCrmEditModal" role="dialog" aria-modal="true" aria-labelledby="waCrmEditTitle">
        <div class="modal-card modal-card-md">
            <div class="modal-header">
                <div>
                    <h3 id="waCrmEditTitle">Edit Lead CRM WhatsApp</h3>
                    <p class="modal-subtitle">Kelola status prospek, jadwal follow-up, dan catatan percakapan</p>
                </div>
                <button type="button" class="modal-close" id="btnCloseWaCrmEdit">&times;</button>
            </div>
            <form id="waCrmEditForm">
                <div class="modal-body">
                    <input type="hidden" id="waCrmFormId" value="">
                    <div class="sh-meta-grid">
                        <div class="form-group">
                            <label for="waCrmFormNama">Nama Pelanggan <span class="req">*</span></label>
                            <input type="text" id="waCrmFormNama" class="form-control" required maxlength="150">
                        </div>
                        <div class="form-group">
                            <label for="waCrmFormNoWa">Nomor WA</label>
                            <input type="text" id="waCrmFormNoWa" class="form-control" placeholder="6281234567890" maxlength="40">
                        </div>
                        <div class="form-group">
                            <label for="waCrmFormKategori">Kategori</label>
                            <select id="waCrmFormKategori" class="form-control">
                                <option value="Laptop">Laptop</option>
                                <option value="Aksesoris">Aksesoris</option>
                                <option value="PC Rakitan">PC Rakitan</option>
                                <option value="Lainnya / Servis">Lainnya / Servis</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="waCrmFormStatus">Status</label>
                            <select id="waCrmFormStatus" class="form-control">
                                <option value="Chat Masuk">Chat Masuk</option>
                                <option value="Pending">Pending</option>
                                <option value="Follow-Up">Follow-Up</option>
                                <option value="Deal">Deal</option>
                                <option value="Loss">Loss / Batal</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="waCrmFormCs">Nama CS</label>
                            <input type="text" id="waCrmFormCs" list="waCrmCsDatalist" class="form-control" placeholder="Nama CS penanggung jawab">
                            <datalist id="waCrmCsDatalist"></datalist>
                        </div>
                        <div class="form-group">
                            <label for="waCrmFormJadwal">Jadwal Follow-Up</label>
                            <input type="datetime-local" id="waCrmFormJadwal" class="form-control">
                        </div>
                    </div>

                    <label class="sh-confirm-check" style="margin-top:10px;">
                        <input type="checkbox" id="waCrmFormPrio">
                        <span><strong>Prioritas Follow-Up</strong> (tandai untuk diprioritaskan oleh tim CS)</span>
                    </label>

                    <!-- Conditional Deal -->
                    <div id="waCrmDealFields" class="sh-meta-grid hidden" style="margin-top:12px;padding:12px;border-radius:10px;background:var(--emerald-soft);border:1px solid var(--emerald-border);">
                        <div class="form-group">
                            <label for="waCrmFormItem">Item Terjual</label>
                            <input type="text" id="waCrmFormItem" class="form-control" placeholder="Contoh: Lenovo IdeaPad Slim 3">
                        </div>
                        <div class="form-group">
                            <label for="waCrmFormNominal">Nominal Deal (Rp)</label>
                            <input type="text" inputmode="numeric" id="waCrmFormNominal" class="form-control sh-currency-input" placeholder="0">
                        </div>
                    </div>

                    <!-- Conditional Loss / Batal -->
                    <div id="waCrmLossFields" class="form-group hidden" style="margin-top:12px;padding:12px;border-radius:10px;background:var(--rose-soft);border:1px solid var(--rose-border);">
                        <label for="waCrmFormAlasan">Alasan Batal / Loss</label>
                        <select id="waCrmFormAlasan" class="form-control">
                            <option value="">-- Pilih Alasan Batal --</option>
                            <option value="Stok Kosong">Stok Kosong</option>
                            <option value="Harga/Budget">Harga/Budget</option>
                            <option value="Cari Merek Lain">Cari Merek Lain</option>
                            <option value="No Respon">No Respon</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-top:12px;">
                        <label for="waCrmFormCatatan">Catatan Singkat</label>
                        <textarea id="waCrmFormCatatan" class="form-control" rows="2" placeholder="Contoh: cari laptop 6jt buat kuliah"></textarea>
                    </div>

                    <div id="waCrmMsgPreviewWrap" class="hidden" style="margin-top:12px;">
                        <div class="sh-section-label" style="margin:0 0 6px;">Cuplikan Chat Terakhir (dari WA Web)</div>
                        <div id="waCrmMsgPreviewList" class="wacrm-msg-log"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" id="btnCancelWaCrmEdit">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveWaCrmEdit">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>
    <?php
    $shRenderPart = 'modal';
    require __DIR__ . '/includes/shift_handover_view.php';
    ?>
    <?php endif; ?>
</body>
</html>
