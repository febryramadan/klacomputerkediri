<?php
/**
 * Partial View & Modal: Serah Terima Setoran Shift
 * Digunakan bersama oleh Portal CS (`sales.php`) dan Super Admin / Store Manager (`index.php`).
 *
 * Parameter opsional sebelum `require`:
 *   $shViewClass  (default: 'sales-view hidden') — kelas container utama
 *   $shRenderPart (default: 'view')              — 'view' atau 'modal'
 */

$shPart = $shRenderPart ?? 'view';
if ($shPart === 'modal'):
?>
<!-- Modal: Detail Berita Acara Serah Terima Setoran Shift -->
<div class="modal-overlay hidden" id="shDetailModal" role="dialog" aria-modal="true" aria-labelledby="shDetailModalTitle">
    <div class="modal-card modal-card-md">
        <div class="modal-header">
            <div>
                <h3 id="shDetailModalTitle">Detail Berita Acara Serah Terima</h3>
                <p class="modal-subtitle" id="shDetailModalSub">-</p>
            </div>
            <button type="button" class="modal-close" id="btnCloseShDetailModal">&times;</button>
        </div>
        <div class="modal-body" id="shDetailModalBody"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" id="btnShDetailCopyWa">Salin Teks WA</button>
            <button type="button" class="btn btn-outline" id="btnShDetailPdf">Download PDF</button>
            <button type="button" class="btn btn-primary hidden" id="btnShDetailConfirm">Konfirmasi Diterima</button>
        </div>
    </div>
</div>
<?php
    return;
endif;

$shContainerClass = $shViewClass ?? 'sales-view hidden';
?>
<!-- VIEW: SERAH TERIMA SETORAN SHIFT (CS & STORE MANAGER / ADMIN) -->
<div id="viewShiftHandover" class="<?= htmlspecialchars($shContainerClass, ENT_QUOTES, 'UTF-8') ?>">
    <!-- KPI Ringkasan -->
    <section class="dashboard-section">
        <div class="kpi-grid">
            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Total Berita Acara</span>
                    <span class="kpi-icon icon-indigo">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="shKpiTotalRecords">0</div>
                <div class="kpi-sub" id="shKpiPeriodeSub">Shift Pagi ke Shift Siang</div>
            </article>

            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Akumulasi Setoran Tunai</span>
                    <span class="kpi-icon icon-emerald">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="shKpiTotalFisik">Rp 0</div>
                <div class="kpi-sub">Total uang fisik diserahterimakan</div>
            </article>

            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Kesesuaian Saldo</span>
                    <span class="kpi-icon icon-blue">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="shKpiKlop">0 Klop</div>
                <div class="kpi-sub" id="shKpiSelisihSub">0 ada selisih</div>
            </article>

            <article class="kpi-card">
                <div class="kpi-head">
                    <span class="kpi-label">Status Konfirmasi</span>
                    <span class="kpi-icon icon-amber">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </span>
                </div>
                <div class="kpi-value" id="shKpiConfirmed">0 Diterima</div>
                <div class="kpi-sub" id="shKpiPendingSub">0 menunggu konfirmasi</div>
            </article>
        </div>
    </section>

    <!-- Workspace Form & Live Preview WhatsApp -->
    <section class="dashboard-section">
        <div class="sh-workspace-grid">
            <!-- Kolom Kiri: Form Input Berita Acara -->
            <div class="card sh-form-card">
                <div class="card-header">
                    <div>
                        <div class="sh-title-row">
                            <h3 class="card-title" id="shFormHeading">Buat Berita Acara Serah Terima</h3>
                            <span class="sh-shift-pill">Shift Pagi &rarr; Shift Siang</span>
                        </div>
                        <p class="card-desc">Tarik otomatis Total CASH Offline dari ERP Report Kasir, input total fisik uang tunai, lalu simpan &amp; bagikan laporan</p>
                    </div>
                    <div class="card-header-actions">
                        <button type="button" class="btn btn-ghost btn-sm" id="btnShResetForm" title="Kosongkan form dan mulai berita acara baru">
                            <span>Reset Form</span>
                        </button>
                    </div>
                </div>

                <div id="shEditBanner" class="sh-edit-banner hidden">
                    <span>Sedang mengedit Berita Acara <strong id="shEditNoBa">-</strong></span>
                    <button type="button" class="btn btn-ghost btn-sm" id="btnShCancelEdit">Batal Edit</button>
                </div>

                <form id="shiftHandoverForm" class="sh-form" autocomplete="off">
                    <input type="hidden" id="shEditId" value="">
                    <datalist id="shCsNameList"></datalist>

                    <!-- 1. Identitas & Petugas -->
                    <div class="sh-section-label">1. Waktu &amp; Petugas Serah Terima</div>
                    <div class="sh-meta-grid">
                        <div class="form-group">
                            <label for="shTanggal">Tanggal <span class="req">*</span></label>
                            <input type="date" id="shTanggal" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="shWaktu">Jam Serah Terima <span class="req">*</span></label>
                            <input type="time" id="shWaktu" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="shCsPenyerah">CS Menyerahkan (Shift Pagi) <span class="req">*</span></label>
                            <input type="text" id="shCsPenyerah" list="shCsNameList" class="form-control" placeholder="Nama CS Shift Pagi" required maxlength="150">
                        </div>
                        <div class="form-group">
                            <label for="shCsPenerima">CS Menerima (Shift Siang) <span class="req">*</span></label>
                            <select id="shCsPenerima" class="form-control" required>
                                <option value="">-- Pilih Penerima (Admin / CS) --</option>
                            </select>
                        </div>
                    </div>

                    <!-- 2. Nominal Setoran & Rekonsiliasi -->
                    <div class="sh-section-head">
                        <span class="sh-section-label">2. Rekonsiliasi Saldo &amp; Setoran</span>
                        <button type="button" class="btn btn-outline btn-sm" id="btnShSyncErpCash" title="Tarik ulang Total kolom CASH Offline dari ERP Report Kasir">
                            <svg class="erp-sync-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                            <span id="btnShSyncErpCashText">Tarik Saldo ERP</span>
                        </button>
                    </div>
                    <div class="sh-recon-inputs">
                        <div class="form-group">
                            <label for="shSaldoSistem">Saldo Sistem — CASH Offline ERP (Rp) <span class="req">*</span></label>
                            <input type="text" inputmode="numeric" id="shSaldoSistem" class="form-control sh-currency-input" placeholder="0" readonly>
                            <span class="field-help sh-erp-meta" id="shErpStatusMeta">Sumber: erp.kla.co.id &rarr; Finance &rarr; Report Kasir &rarr; Offline &rarr; Total CASH</span>
                        </div>
                        <div class="form-group">
                            <label for="shTotalFisik">Total Uang Tunai Diserahterimakan (Rp) <span class="req">*</span></label>
                            <input type="text" inputmode="numeric" id="shTotalFisik" class="form-control sh-currency-input" placeholder="0" required>
                            <span class="field-help">Jumlah uang tunai fisik yang dihitung &amp; diserahterimakan</span>
                        </div>
                    </div>

                    <div class="form-group" style="margin-top: 8px;">
                        <label for="shModalKasir">Modal Awal Kasir / Uang Kembalian (Rp)</label>
                        <input type="text" inputmode="numeric" id="shModalKasir" class="form-control sh-currency-input" placeholder="0">
                        <span class="field-help">Opsional — dicatat terpisah dari setoran tunai penjualan</span>
                    </div>

                    <!-- Status Selisih Real-time -->
                    <div class="sh-diff-panel is-klop" id="shDiffPanel">
                        <div class="sh-diff-col">
                            <span class="sh-diff-label">Total Fisik</span>
                            <strong id="shDiffFisik">Rp 0</strong>
                        </div>
                        <div class="sh-diff-col">
                            <span class="sh-diff-label">Saldo Sistem</span>
                            <strong id="shDiffSistem">Rp 0</strong>
                        </div>
                        <div class="sh-diff-col sh-diff-result">
                            <span class="sh-diff-label">Selisih (Fisik &minus; Sistem)</span>
                            <div class="sh-diff-val-wrap">
                                <strong id="shDiffValue">Rp 0</strong>
                                <span class="sh-status-badge is-klop" id="shDiffStatusBadge">SESUAI / KLOP</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group" style="margin-top: 14px;">
                        <label for="shCatatan">Catatan / Keterangan (Opsional)</label>
                        <textarea id="shCatatan" class="form-control" rows="2" placeholder="Contoh: Termasuk titipan DP customer a.n. Budi Rp 500.000, atau penjelasan jika ada selisih..."></textarea>
                    </div>

                    <label class="sh-confirm-check">
                        <input type="checkbox" id="shLangsungKonfirmasi" checked>
                        <span><strong>Langsung tandai Diterima &amp; Sesuai</strong> (CS Shift Siang sudah menghitung bersama di lokasi)</span>
                    </label>

                    <div class="sh-form-actions">
                        <button type="submit" class="btn btn-primary" id="btnShSubmit">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                            <span id="btnShSubmitText">Simpan Berita Acara</span>
                        </button>
                        <button type="button" class="btn btn-outline" id="btnShCopyWaForm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span>Salin Teks WA</span>
                        </button>
                        <button type="button" class="btn btn-outline" id="btnShDownloadPdfForm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            <span>Download PDF</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Kolom Kanan: Live Preview Laporan WhatsApp -->
            <div class="card sh-preview-card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Preview Laporan WhatsApp</h3>
                        <p class="card-desc">Format ringkas siap kirim ke grup operasional toko</p>
                    </div>
                </div>
                <pre class="sh-wa-preview" id="shWaPreviewBox">Memuat pratinjau laporan...</pre>
                <div class="sh-preview-actions">
                    <button type="button" class="btn btn-primary btn-sm" id="btnShCopyWaSide" style="flex:1;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                        <span>Salin untuk WhatsApp</span>
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" id="btnShDownloadPdfSide" title="Download Berita Acara PDF bertanda tangan">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span>PDF</span>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- Riwayat Serah Terima Setoran Shift -->
    <section class="dashboard-section">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Riwayat Serah Terima Setoran Shift</h3>
                    <p class="card-desc">Arsip seluruh berita acara serah terima uang tunai Shift Pagi ke Shift Siang</p>
                </div>
                <div class="card-header-actions sh-history-filters">
                    <input type="date" id="shFilterFrom" class="form-control form-control-sm" aria-label="Dari tanggal">
                    <span class="cdf-sep">&ndash;</span>
                    <input type="date" id="shFilterTo" class="form-control form-control-sm" aria-label="Sampai tanggal">
                    <select id="shFilterStatus" class="form-control form-control-sm" aria-label="Filter status konfirmasi">
                        <option value="ALL">Semua Status</option>
                        <option value="confirmed">Diterima</option>
                        <option value="pending">Menunggu Konfirmasi</option>
                    </select>
                    <input type="text" id="shFilterSearch" class="form-control form-control-sm" placeholder="Cari No. BA / nama CS..." style="min-width:170px;">
                    <button type="button" class="btn btn-ghost btn-sm" id="btnShFilterReset">Reset</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table" id="shHistoryTable">
                    <thead>
                        <tr>
                            <th>No. Berita Acara &amp; Waktu</th>
                            <th>CS Pagi &rarr; CS Siang</th>
                            <th class="text-right">Total Fisik</th>
                            <th class="text-right">Saldo Sistem</th>
                            <th class="text-right">Selisih</th>
                            <th class="text-center">Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="shHistoryBody">
                        <tr><td colspan="7" class="empty-cell">Memuat riwayat serah terima setoran shift...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div><!-- /#viewShiftHandover -->
