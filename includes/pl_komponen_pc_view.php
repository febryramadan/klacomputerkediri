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

    <!-- Tab Switcher: Daftar Komponen | List Paket PC Siap Jual | Buat Paket PC Rakitan (Admin) -->
    <section class="dashboard-section">
        <div class="plpc-tab-bar" role="tablist" aria-label="Mode tampilan PL Komponen PC">
            <button type="button" class="plpc-tab-btn active" data-plpc-tab="list" id="btnPlPcTabList" role="tab" aria-selected="true">
                Daftar Komponen PC
            </button>
            <button type="button" class="plpc-tab-btn" data-plpc-tab="ready" id="btnPlPcTabReady" role="tab" aria-selected="false">
                List Paket PC Siap Jual
            </button>
            <?php if ($plPcIsAdmin): ?>
            <button type="button" class="plpc-tab-btn" data-plpc-tab="create" id="btnPlPcTabCreate" role="tab" aria-selected="false">
                Buat Paket PC Rakitan
            </button>
            <?php endif; ?>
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

    <!-- PANEL: LIST PAKET PC SIAP JUAL (SEMUA ROLE) -->
    <div id="plPcPanelReady" class="hidden">
        <section class="dashboard-section">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">List Paket PC Siap Jual</h3>
                        <p class="card-desc">Daftar paket rakit PC resmi yang sudah dibuat oleh Admin dan siap ditawarkan ke customer.</p>
                    </div>
                    <div class="card-header-actions">
                        <button type="button" class="btn btn-outline btn-sm" id="btnPlPcReloadReady">Refresh List</button>
                        <?php if ($plPcIsAdmin): ?>
                        <button type="button" class="btn btn-primary btn-sm" id="btnPlPcJumpCreate">+ Buat Paket Baru</button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="plpc-ready-grid" id="plPcReadyGrid">
                    <div class="empty-cell">Memuat list paket PC siap jual...</div>
                </div>
            </div>
        </section>
    </div><!-- /#plPcPanelReady -->

    <?php if ($plPcIsAdmin): ?>
    <!-- PANEL: BUAT PAKET PC RAKITAN (KHUSUS SUPER ADMIN) -->
    <div id="plPcPanelCreate" class="hidden">
        <section class="dashboard-section">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title" id="pcpFormTitle">Buat Paket PC Rakitan</h3>
                        <p class="card-desc">Tentukan komponen dan pilih filter harga <strong>[HD]</strong>, <strong>[H1]</strong>, atau <strong>[H2]</strong> per komponen. Harga total dihitung otomatis.</p>
                    </div>
                    <span class="badge-h badge-h2 hidden" id="pcpEditModeBadge">Mode Edit Paket</span>
                </div>

                <form id="pcpBuilderForm" class="pcp-form">
                    <input type="hidden" id="pcpEditId" value="0">

                    <div class="pcp-name-row pcp-top-grid">
                        <div class="form-group">
                            <label for="pcpNamaPaket">NAMA PAKET <span class="req">*</span></label>
                            <input type="text" id="pcpNamaPaket" class="form-control" placeholder="Contoh: PC Rakitan Office i3 / PC Gaming RTX 4060" required>
                        </div>
                        <div class="form-group">
                            <label for="pcpDuplicateSelect">Duplicate dari List Paket PC Siap Jual</label>
                            <div class="pcp-dup-row">
                                <select id="pcpDuplicateSelect" class="form-control form-control-sm">
                                    <option value="">-- Pilih paket untuk diduplicate --</option>
                                </select>
                                <button type="button" class="btn btn-outline btn-sm" id="btnPcpDuplicateLoad">Duplicate</button>
                            </div>
                        </div>
                    </div>

                    <div class="pcp-parts-wrap">
                        <div class="table-responsive">
                            <table class="data-table pcp-builder-table">
                                <thead>
                                    <tr>
                                        <th style="width:160px">Komponen</th>
                                        <th>Pilih Barang</th>
                                        <th style="width:165px" class="text-center">Filter Harga</th>
                                        <th style="width:155px" class="text-right">Harga</th>
                                    </tr>
                                </thead>
                                <tbody id="pcpCoreRowsBody"></tbody>
                                <tbody id="pcpOtherRowsBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="pcp-summary-bar">
                        <div class="pcp-total-box">
                            <span class="pcp-total-lbl">Harga Total</span>
                            <strong class="pcp-total-val" id="pcpHargaTotalDisplay">Rp 0</strong>
                        </div>
                        <div class="pcp-coret-box">
                            <label for="pcpHargaCoret">Harga Coret (Rp · Opsional)</label>
                            <input type="text" id="pcpHargaCoret" class="form-control num-acct" inputmode="numeric" placeholder="Contoh: 8.500.000">
                        </div>
                        <div class="pcp-form-actions">
                            <button type="button" class="btn btn-outline" id="btnPcpReset">Reset</button>
                            <button type="submit" class="btn btn-primary" id="btnPcpSave">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                <span id="btnPcpSaveLabel">Simpan Paket</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </section>
    </div><!-- /#plPcPanelCreate -->
    <?php endif; ?>
</div><!-- /#viewPlKomponenPc -->
