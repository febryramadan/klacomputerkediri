<?php
/**
 * View Menu Target Store (Khusus Super Admin)
 */
?>
<!-- VIEW KHUSUS SUPER ADMIN: TARGET STORE -->
<div id="viewTargetStore" class="dashboard-view hidden">
    <section class="dashboard-section">
        <div class="cl-hero-banner">
            <div class="cl-hero-eyebrow">
                <span class="cl-hero-dot"></span>
                <span><?= strtoupper($brandNameEsc) ?> &middot; STORE TARGET MANAGEMENT</span>
            </div>
            <h2 class="cl-hero-title">Target Store <?= $branchNameEsc ?></h2>
            <div class="cl-hero-rule" aria-hidden="true"></div>
            <div class="cl-period-bar">
                <select id="tsFilterBulan" class="form-control form-control-sm cl-period-select" aria-label="Pilih Bulan Target Store">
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
                <select id="tsFilterTahun" class="form-control form-control-sm cl-period-select" aria-label="Pilih Tahun Target Store"></select>
                <button type="button" class="btn btn-sm cl-btn-current" id="btnTsCurrentMonth">Bulan Ini</button>
                <span class="cl-team-pill" id="tsStatusPill">Status: Memuat...</span>
            </div>
        </div>
    </section>

    <!-- Ringkasan Live Target vs Realisasi Store -->
    <section class="dashboard-section">
        <div class="ts-preview-grid" id="tsPreviewGrid">
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Revenue Store</span>
                    <span class="kpi-icon icon-blue">Rp</span>
                </div>
                <div class="kpi-value" id="tsPrevRevStore">Rp 0</div>
                <div class="kpi-sub" id="tsPrevRevStoreSub">Realisasi: Rp 0 (0,0%)</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Revenue Laptop</span>
                    <span class="kpi-icon icon-indigo">LP</span>
                </div>
                <div class="kpi-value" id="tsPrevRevLaptop">Rp 0</div>
                <div class="kpi-sub" id="tsPrevRevLaptopSub">Realisasi: Rp 0 (0,0%)</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Revenue Aksesoris</span>
                    <span class="kpi-icon icon-emerald">AK</span>
                </div>
                <div class="kpi-value" id="tsPrevRevAks">Rp 0</div>
                <div class="kpi-sub" id="tsPrevRevAksSub">Realisasi: Rp 0 (0,0%)</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Margin Store</span>
                    <span class="kpi-icon icon-amber">%</span>
                </div>
                <div class="kpi-value" id="tsPrevMargin">Rp 0</div>
                <div class="kpi-sub" id="tsPrevMarginSub">Target margin bulanan store</div>
            </article>
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Qty Laptop</span>
                    <span class="kpi-icon icon-blue">QT</span>
                </div>
                <div class="kpi-value" id="tsPrevQtyLaptop">0 Unit</div>
                <div class="kpi-sub" id="tsPrevQtyLaptopSub">Realisasi: 0 Unit (0,0%)</div>
            </article>
        </div>
    </section>

    <!-- Form Input Target Store -->
    <section class="dashboard-section">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title" id="tsFormTitle">Pengaturan Target Store</h3>
                    <p class="card-desc">Target yang disimpan di sini otomatis diterapkan pada Ringkasan Dashboard &amp; On Track Achievement Store.</p>
                </div>
            </div>
            <form id="tsTargetForm" class="ts-form-body">
                <div class="ts-form-grid">
                    <div class="form-group">
                        <label for="tsInputRevStore">Revenue Store (Rp) <span class="req">*</span></label>
                        <input type="text" id="tsInputRevStore" class="form-control num-acct" inputmode="numeric" placeholder="Contoh: 2.050.000.000" required>
                    </div>
                    <div class="form-group">
                        <label for="tsInputRevLaptop">Revenue Laptop (92% · Otomatis)</label>
                        <input type="text" id="tsInputRevLaptop" class="form-control num-acct" inputmode="numeric" placeholder="Otomatis 92% dari Revenue Store">
                    </div>
                    <div class="form-group">
                        <label for="tsInputRevAks">Revenue Aksesoris (8% · Otomatis)</label>
                        <input type="text" id="tsInputRevAks" class="form-control num-acct" inputmode="numeric" placeholder="Otomatis 8% dari Revenue Store">
                    </div>
                    <div class="form-group">
                        <label for="tsInputMargin">Margin Store (12% · Otomatis)</label>
                        <input type="text" id="tsInputMargin" class="form-control num-acct" inputmode="numeric" placeholder="Otomatis 12% dari Revenue Store">
                    </div>
                    <div class="form-group">
                        <label for="tsInputQtyLaptop">Qty Laptop (Unit)</label>
                        <input type="number" id="tsInputQtyLaptop" class="form-control num-acct" min="0" step="1" inputmode="numeric" placeholder="Contoh: 250">
                    </div>
                </div>
                <div class="ts-form-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="btnTsAutoSplit" title="Hitung ulang otomatis: 92% Revenue Laptop, 8% Revenue Aksesoris, dan 12% Margin Store">Hitung Otomatis (92% / 8% / 12%)</button>
                    <button type="submit" class="btn btn-primary" id="btnTsSave">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                        <span>Simpan Target Store</span>
                    </button>
                </div>
            </form>
        </div>
    </section>

    <!-- Riwayat Target Store Tersimpan -->
    <section class="dashboard-section">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Riwayat Target Store per Periode</h3>
                    <p class="card-desc">Klik Edit untuk mengubah target periode tertentu</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th class="text-right">Revenue Store</th>
                            <th class="text-right">Revenue Laptop</th>
                            <th class="text-right">Revenue Aksesoris</th>
                            <th class="text-right">Margin Store</th>
                            <th class="text-right">Qty Laptop</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tsHistoryBody">
                        <tr><td colspan="7" class="empty-cell">Memuat riwayat target store...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div><!-- /#viewTargetStore -->
