<?php
/**
 * View Menu PL Komponen PC (Digunakan oleh Super Admin, CS, dan Sales)
 * Menampilkan seluruh produk kategori Komponen PC dari tabel `price_list` ERP.
 */
$plPcIsAdmin = isset($isSuperAdmin) && $isSuperAdmin;
$plPcCanViewHd = $plPcIsAdmin || (isset($isCsUser) && $isCsUser);
$plPcViewClass = $plPcIsAdmin ? 'dashboard-view hidden' : 'sales-view hidden';
?>
<!-- VIEW: PL KOMPONEN PC -->
<div id="viewPlKomponenPc" class="<?= $plPcViewClass ?>" data-can-view-hd="<?= $plPcCanViewHd ? '1' : '0' ?>" data-is-admin="<?= $plPcIsAdmin ? '1' : '0' ?>">
    <section class="dashboard-section">
        <div class="cl-hero-banner">
            <div class="cl-hero-eyebrow">
                <span class="cl-hero-dot"></span>
                <span><?= strtoupper($brandNameEsc) ?> &middot; PC COMPONENTS PRICE LIST</span>
            </div>
            <h2 class="cl-hero-title">PL Komponen PC — <?= $branchLabelEsc ?></h2>
            <div class="cl-hero-rule" aria-hidden="true"></div>
            <div class="cl-period-bar">
                <span class="cl-team-pill" id="plPcSyncInfo">Memuat data Komponen PC...</span>
                <?php if ($plPcIsAdmin): ?>
                <button type="button" class="btn btn-sm cl-btn-current" id="btnPlPcSyncErp">Sync Price List ERP</button>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- 4 Kartu KPI Komponen PC -->
    <section class="dashboard-section">
        <div class="kpi-grid">
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Total Produk Komponen</span>
                    <span class="kpi-icon icon-blue">PC</span>
                </div>
                <div class="kpi-value" id="plPcKpiItems">0</div>
                <div class="kpi-sub">Item komponen PC sesuai filter</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Kategori Komponen</span>
                    <span class="kpi-icon icon-indigo">KT</span>
                </div>
                <div class="kpi-value" id="plPcKpiKategori">0</div>
                <div class="kpi-sub">Processor, Mobo, RAM, VGA, SSD, PSU, dll.</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Total Brand</span>
                    <span class="kpi-icon icon-amber">BR</span>
                </div>
                <div class="kpi-value" id="plPcKpiBrand">0</div>
                <div class="kpi-sub">Merek komponen tersedia</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Total Stok Ready</span>
                    <span class="kpi-icon icon-emerald">ST</span>
                </div>
                <div class="kpi-value" id="plPcKpiStok">0</div>
                <div class="kpi-sub" id="plPcKpiPromo">0 item promo</div>
            </article>
        </div>
    </section>

    <!-- Tab Switcher: Daftar Komponen vs Paket PC Rakitan Otomatis -->
    <section class="dashboard-section">
        <div class="plpc-tab-bar" role="tablist" aria-label="Mode tampilan PL Komponen PC">
            <button type="button" class="plpc-tab-btn active" data-plpc-tab="list" id="btnPlPcTabList" role="tab" aria-selected="true">
                Daftar Komponen PC
            </button>
            <button type="button" class="plpc-tab-btn" data-plpc-tab="builder" id="btnPlPcTabBuilder" role="tab" aria-selected="false">
                Paket PC Rakitan (Otomatis)
            </button>
        </div>
    </section>

    <div id="plPcPanelList">
    <!-- Filter Bar & Pill Kategori Komponen -->
    <section class="dashboard-section">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Daftar Harga Komponen PC</h3>
                    <p class="card-desc">Filter berdasarkan kategori komponen PC, brand, atau cari spesifikasi</p>
                </div>
                <div class="card-header-actions">
                    <button type="button" class="btn btn-ghost btn-sm" id="btnPlPcResetFilter">Reset Filter</button>
                </div>
            </div>

            <div class="plpc-cat-pills" id="plPcCatPills"></div>

            <div class="plpc-filter-grid">
                <div class="form-group">
                    <label for="plPcFilterKategori">Kategori Komponen</label>
                    <select id="plPcFilterKategori" class="form-control form-control-sm">
                        <option value="ALL">Semua Kategori Komponen PC</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="plPcFilterBrand">Brand</label>
                    <select id="plPcFilterBrand" class="form-control form-control-sm">
                        <option value="ALL">Semua Brand</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="plPcFilterSearch">Cari Komponen / Spesifikasi</label>
                    <input type="text" id="plPcFilterSearch" class="form-control form-control-sm" placeholder="Contoh: Ryzen, B550, DDR5, RTX, NVMe, 650W...">
                </div>
                <div class="form-group">
                    <label for="plPcPerPage">Tampilkan</label>
                    <select id="plPcPerPage" class="form-control form-control-sm">
                        <option value="25">25 baris</option>
                        <option value="50" selected>50 baris</option>
                        <option value="100">100 baris</option>
                        <option value="ALL">Semua</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table" id="plPcTable">
                    <thead>
                        <tr>
                            <th style="width:48px">No</th>
                            <th>Kategori</th>
                            <th>Brand</th>
                            <th>Nama Barang &amp; Spesifikasi</th>
                            <th class="text-right">Stok</th>
                            <?php if ($plPcCanViewHd): ?>
                            <th class="text-right">HD</th>
                            <?php endif; ?>
                            <th class="text-right">H1</th>
                            <th class="text-right">H2</th>
                        </tr>
                    </thead>
                    <tbody id="plPcTableBody">
                        <tr><td colspan="<?= $plPcCanViewHd ? '8' : '7' ?>" class="empty-cell">Memuat daftar komponen PC...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="pagination-bar">
                <div class="pagination-info" id="plPcPaginationInfo">Menampilkan 0 produk</div>
                <div class="pagination-controls" id="plPcPaginationControls"></div>
            </div>
        </div>
    </section>
    </div><!-- /#plPcPanelList -->

    <!-- PANEL: PAKET PC RAKITAN OTOMATIS (TERMURAH -> TERMAHAL) -->
    <div id="plPcPanelBuilder" class="hidden">
        <section class="dashboard-section">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Paket PC Rakitan Siap Pakai (Stok Live ERP)</h3>
                        <p class="card-desc">Disusun otomatis dari komponen PC ready stock (<code>Stok &gt; 0</code>) sesuai kompatibilitas hardware, diurutkan dari <strong>Termurah</strong> hingga <strong>Termahal</strong>.</p>
                    </div>
                    <div class="card-header-actions plpc-builder-controls">
                        <label class="plpc-toggle-wrap">
                            <input type="checkbox" id="plPcIncludeMonitor">
                            <span>Sertakan Monitor</span>
                        </label>
                        <select id="plPcPriceTier" class="form-control form-control-sm" aria-label="Pilih Tier Harga Paket">
                            <option value="h2" selected>Harga H2 (Default)</option>
                            <option value="h1">Harga H1</option>
                            <?php if ($plPcCanViewHd): ?>
                            <option value="hd">Harga HD</option>
                            <?php endif; ?>
                        </select>
                        <button type="button" class="btn btn-outline btn-sm" id="btnPlPcRebuild">Refresh Paket</button>
                    </div>
                </div>

                <div class="plpc-stock-strip" id="plPcStockStrip"></div>
                <div id="plPcMissingAlert" class="plpc-missing-alert hidden"></div>
                <div class="plpc-packages-grid" id="plPcPackagesGrid">
                    <div class="empty-cell">Menyusun paket PC rakitan otomatis...</div>
                </div>
            </div>
        </section>
    </div><!-- /#plPcPanelBuilder -->
</div><!-- /#viewPlKomponenPc -->
