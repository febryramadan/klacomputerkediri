<?php
/**
 * Partial View & Modal: Dashboard CRM WhatsApp
 * Digunakan bersama oleh Super Admin (`index.php`) dan Portal CS (`sales.php`).
 *
 * Parameter opsional sebelum `require`:
 *   $waCrmRenderPart (default: 'view') — 'view' atau 'modal'
 *   $waCrmViewClass  (default: 'dashboard-view hidden')
 *   $branchLabelEsc  (default: 'Cabang Kediri')
 */

$waPart = $waCrmRenderPart ?? 'view';
if ($waPart === 'modal'):
?>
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
                <strong>Cara Pasang Extension di Google Chrome / Microsoft Edge:</strong>
                <ol>
                    <li>Buka <code>chrome://extensions</code> (atau <code>edge://extensions</code>) lalu aktifkan <strong>Developer mode</strong>.</li>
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
    return;
endif;

$waContainerClass = $waCrmViewClass ?? 'dashboard-view hidden';
$waBranchLabel = $branchLabelEsc ?? 'Cabang Kediri';
?>
<!-- VIEW: CRM WHATSAPP (ADMIN & CS) -->
<div id="viewWaCrm" class="<?= htmlspecialchars($waContainerClass, ENT_QUOTES, 'UTF-8') ?>">
    <section class="dashboard-section">
        <div class="soa-glass-hero">
            <div class="soa-hero-top">
                <div>
                    <div class="soa-hero-eyebrow">
                        <span class="soa-live-dot"></span>
                        <span>Mini-CRM WhatsApp Web &middot; <?= $waBranchLabel ?></span>
                    </div>
                    <h2 class="soa-hero-title">Dashboard CRM WhatsApp</h2>
                    <p class="soa-hero-sub">Tracking leads chat WhatsApp, jadwal follow-up prioritas, dan realisasi Deal / Loss dari Side Panel Extension</p>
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
                    <p class="card-desc">Sinkron otomatis setiap kali CS menyimpan data dari Side Panel Extension di web.whatsapp.com</p>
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
