/**
 * Price List Cabang Kediri — Modul Super Admin
 * Menarik & menyimpan data Export [Price List] dari ERP KLA (Cabang Kediri / C14).
 */

(function () {
    'use strict';

    if (!window.CURRENT_USER || window.CURRENT_USER.role !== 'super_admin') {
        return;
    }

    const API_PL = 'api/price_list.php';
    const APP_CFG = window.APP_CONFIG || {
        branch_name: 'Kediri',
        branch_label: 'Cabang Kediri',
        brand_name: 'KLA Computer',
        kode_cabang: 'C14',
    };

    const plState = {
        activeView: false,
        savedMainSubtitle: '',
        isSyncing: false,
        filters: {
            kategori: 'ALL',
            brand: 'ALL',
            laptop_aging: 'all',
            search: '',
            promo_only: false,
        },
        table: {
            page: 1,
            per_page: '50',
            sort_by: 'urutan',
            sort_dir: 'ASC',
        },
    };

    const $ = (id) => document.getElementById(id);

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtIDR(val) {
        const n = Math.round(Number(val) || 0);
        if (n <= 0) return '-';
        return 'Rp ' + n.toLocaleString('id-ID');
    }

    function fmtNum(val) {
        return (Number(val) || 0).toLocaleString('id-ID');
    }

    function fmtDateTime(dtStr) {
        if (!dtStr) return 'Belum Sync';
        const d = new Date(String(dtStr).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(dtStr);
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const hh = String(d.getHours()).padStart(2, '0');
        const mm = String(d.getMinutes()).padStart(2, '0');
        return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()} · ${hh}:${mm}`;
    }

    function notify(msg, type = 'info') {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
            return;
        }
        const container = $('toastContainer');
        if (!container) return;
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.textContent = msg;
        container.appendChild(el);
        setTimeout(() => el.remove(), 3500);
    }

    async function apiFetch(url, options = {}) {
        const res = await fetch(url, options);
        if (res.status === 401) {
            window.location.href = 'login.php';
            throw new Error('Sesi login berakhir.');
        }
        const data = await res.json().catch(() => ({ success: false, message: 'Respons server tidak valid.' }));
        if (!res.ok || !data.success) {
            throw new Error(data.message || `Gagal memuat data (${res.status})`);
        }
        return data;
    }

    function renderPriceCell(price, strike, extraClass = '') {
        const main = fmtIDR(price);
        if (strike && Number(strike) > Number(price)) {
            return `
                <div class="pl-price-cell">
                    <span class="pl-price-strike">${esc(fmtIDR(strike))}</span>
                    <span class="pl-price-main is-promo ${extraClass}">${esc(main)}</span>
                </div>
            `;
        }
        return `<div class="pl-price-cell"><span class="pl-price-main ${extraClass}">${esc(main)}</span></div>`;
    }

    function populateFilterSelect(el, options, defaultLabel, currentVal) {
        if (!el) return;
        el.innerHTML = `<option value="ALL">${defaultLabel}</option>`;
        (options || []).forEach((item) => {
            const opt = document.createElement('option');
            opt.value = item;
            opt.textContent = item;
            el.appendChild(opt);
        });
        el.value = (options || []).includes(currentVal) ? currentVal : 'ALL';
    }

    function setSyncButtonsLoading(loading) {
        plState.isSyncing = loading;
        const topBtn = $('btnTopSyncPriceList');
        const cardBtn = $('btnCardSyncPriceList');
        const topTxt = $('btnTopSyncPriceListText');
        const cardTxt = $('btnCardSyncPriceListText');

        [topBtn, cardBtn].forEach((b) => {
            if (!b) return;
            b.disabled = loading;
            b.classList.toggle('is-syncing', loading);
        });
        if (topTxt) topTxt.textContent = loading ? 'Menarik ERP...' : 'Sync Price List ERP';
        if (cardTxt) cardTxt.textContent = loading ? 'Menarik ERP...' : 'Sync dari ERP';
    }

    async function loadPriceListData() {
        const tbody = $('plTableBody');
        if (tbody && tbody.children.length === 0) {
            tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">Memuat data Price List ${esc(APP_CFG.branch_label)}...</td></tr>`;
        }

        const params = new URLSearchParams({
            action: 'list',
            kategori: plState.filters.kategori,
            brand: plState.filters.brand,
            laptop_aging: plState.filters.laptop_aging,
            search: plState.filters.search,
            promo_only: plState.filters.promo_only ? '1' : '0',
            sort_by: plState.table.sort_by,
            sort_dir: plState.table.sort_dir,
            page: String(plState.table.page),
            per_page: String(plState.table.per_page),
        });

        try {
            const res = await apiFetch(`${API_PL}?${params.toString()}`);
            const kpi = res.kpi || {};
            const pag = res.pagination || {};
            const rows = res.data || [];

            if ($('plKpiTotal')) $('plKpiTotal').textContent = `${fmtNum(kpi.total_items || 0)} Item`;
            if ($('plKpiStok')) $('plKpiStok').textContent = `Total stok tersedia: ${fmtNum(kpi.total_stok || 0)} unit`;
            if ($('plKpiKategori')) $('plKpiKategori').textContent = `${fmtNum(kpi.total_kategori || 0)} Kategori`;
            if ($('plKpiBrand')) $('plKpiBrand').textContent = `${fmtNum(kpi.total_brand || 0)} brand terdaftar`;
            if ($('plKpiPromo')) $('plKpiPromo').textContent = `${fmtNum(kpi.promo_count || 0)} Item`;
            if ($('plKpiLastSync')) $('plKpiLastSync').textContent = fmtDateTime(kpi.synced_at);
            if ($('plKpiLastSyncMeta')) {
                const by = res.last_sync?.synced_by ? ` · oleh ${res.last_sync.synced_by}` : '';
                $('plKpiLastSyncMeta').textContent = `${APP_CFG.branch_label} (${res.kode_cabang || APP_CFG.kode_cabang})${by}`;
            }

            populateFilterSelect($('plFilterKategori'), res.filters?.kategori || [], 'Semua Kategori', plState.filters.kategori);
            populateFilterSelect($('plFilterBrand'), res.filters?.brand || [], 'Semua Brand', plState.filters.brand);

            if (res.auto_sync_error && rows.length === 0) {
                notify(`Auto-sync awal ERP gagal: ${res.auto_sync_error}`, 'error');
            }

            if (tbody) {
                if (rows.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">Belum ada data Price List yang sesuai filter. Klik <strong>Sync dari ERP</strong> untuk menarik data ${esc(APP_CFG.branch_label)}.</td></tr>`;
                } else {
                    const perNum = pag.per_page === 'ALL' ? rows.length : Number(pag.per_page || 50);
                    const startNo = ((Number(pag.page || 1) - 1) * perNum) + 1;

                    tbody.innerHTML = rows.map((r, idx) => {
                        const stokNum = Number(r.stok || 0);
                        const stokCls = stokNum > 0 ? '' : 'is-zero';
                        const specHtml = r.spesifikasi
                            ? `<div class="pl-item-spec">${esc(r.spesifikasi)}</div>`
                            : '';
                        const jenisTag = r.jenis
                            ? ` <span class="badge-mini">${esc(r.jenis)}</span>`
                            : '';
                        const agingDaysTxt = Number(r.aging_max_days || 0) > 0 ? ` · ${fmtNum(r.aging_max_days)} hr` : '';
                        const agingTitle = r.is_aging
                            ? `Status Aging · ${fmtNum(r.aging_qty || 1)} unit${r.aging_periode ? ` (${r.aging_periode})` : ''}`
                            : '';
                        const agingMark = r.is_aging
                            ? ` <span class="pl-aging-badge" title="${esc(agingTitle)}"><span class="pl-aging-badge-dot"></span>AGING${esc(agingDaysTxt)}</span>`
                            : '';
                        const rowCls = r.is_aging ? ' class="pl-row-aging"' : '';
                        const copyText = [String(r.nama_barang || '').trim(), String(r.spesifikasi || '').trim()]
                            .filter(Boolean)
                            .join('\n');
                        return `
                            <tr${rowCls}>
                                <td class="col-no">${startNo + idx}</td>
                                <td><span class="pl-cat-badge">${esc(r.kategori)}</span></td>
                                <td>${r.brand ? `<span class="pl-brand-badge">${esc(r.brand)}</span>` : '-'}</td>
                                <td>
                                    <div class="pl-item-cell">
                                        <div class="pl-item-main">
                                            <div class="pl-item-name">${esc(r.nama_barang)}${jenisTag}${agingMark}</div>
                                            ${specHtml}
                                        </div>
                                        <button type="button" class="pl-copy-btn" data-pl-copy="${esc(copyText)}" title="Salin Nama Barang &amp; Spesifikasi">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <span>Salin</span>
                                        </button>
                                    </div>
                                </td>
                                <td class="text-center"><span class="pl-stok-badge ${stokCls}">${fmtNum(stokNum)}</span></td>
                                <td class="text-right">${renderPriceCell(r.harga_hd, r.harga_hd_coret)}</td>
                                <td class="text-right">${renderPriceCell(r.harga_h1, r.harga_h1_coret)}</td>
                                <td class="text-right">${renderPriceCell(r.harga_h2, r.harga_h2_coret, 'pl-price-h2')}</td>
                            </tr>
                        `;
                    }).join('');
                }
            }

            renderPagination(pag, rows.length);
            updateSortIcons();
        } catch (err) {
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">Gagal memuat Price List: ${esc(err.message)}</td></tr>`;
            }
            notify(err.message, 'error');
        }
    }

    function renderPagination(pag, shownCount) {
        const infoEl = $('plPaginationInfo');
        const ctrlEl = $('plPaginationControls');
        if (!infoEl || !ctrlEl) return;

        const total = Number(pag.total || 0);
        const page = Number(pag.page || 1);
        const totalPages = Math.max(1, Number(pag.total_pages || 1));

        if (total === 0) {
            infoEl.textContent = 'Menampilkan 0 item';
            ctrlEl.innerHTML = '';
            return;
        }
        if (pag.per_page === 'ALL') {
            infoEl.textContent = `Menampilkan semua ${fmtNum(total)} item Price List`;
            ctrlEl.innerHTML = '';
            return;
        }

        const perPage = Number(pag.per_page || 50);
        const from = ((page - 1) * perPage) + 1;
        const to = Math.min(total, from + shownCount - 1);
        infoEl.textContent = `Menampilkan ${fmtNum(from)}–${fmtNum(to)} dari ${fmtNum(total)} item`;

        const btns = [];
        btns.push(`<button type="button" class="page-btn" data-pl-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&laquo;</button>`);
        const start = Math.max(1, page - 2);
        const end = Math.min(totalPages, page + 2);
        for (let p = start; p <= end; p++) {
            btns.push(`<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-pl-page="${p}">${p}</button>`);
        }
        btns.push(`<button type="button" class="page-btn" data-pl-page="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&raquo;</button>`);
        ctrlEl.innerHTML = btns.join('');

        ctrlEl.querySelectorAll('[data-pl-page]').forEach((b) => {
            b.addEventListener('click', () => {
                const target = Number(b.getAttribute('data-pl-page'));
                if (target >= 1 && target <= totalPages && target !== plState.table.page) {
                    plState.table.page = target;
                    loadPriceListData();
                }
            });
        });
    }

    function updateSortIcons() {
        document.querySelectorAll('#plTable th[data-pl-sort]').forEach((th) => {
            th.classList.remove('sort-asc', 'sort-desc');
            if (th.getAttribute('data-pl-sort') === plState.table.sort_by) {
                th.classList.add(plState.table.sort_dir === 'ASC' ? 'sort-asc' : 'sort-desc');
            }
        });
    }

    async function handleSyncPriceListFromErp() {
        if (plState.isSyncing) return;
        setSyncButtonsLoading(true);
        notify(`Sedang menarik Export Price List ${APP_CFG.branch_label} dari ERP KLA...`, 'info');
        try {
            const res = await apiFetch(`${API_PL}?action=sync`, { method: 'POST' });
            notify(res.message || 'Price List berhasil disinkronkan dari ERP.', 'success');
            plState.table.page = 1;
            await loadPriceListData();
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            setSyncButtonsLoading(false);
        }
    }

    function buildActivePlFilterSummary() {
        const parts = [];
        if (plState.filters.kategori && plState.filters.kategori !== 'ALL') {
            parts.push(`Kategori: ${plState.filters.kategori}`);
        }
        if (plState.filters.brand && plState.filters.brand !== 'ALL') {
            parts.push(`Brand: ${plState.filters.brand}`);
        }
        if (plState.filters.laptop_aging === 'aging') {
            parts.push('Laptop: Aging');
        } else if (plState.filters.laptop_aging === 'non_aging') {
            parts.push('Laptop: Non-Aging');
        }
        if (plState.filters.promo_only) {
            parts.push('Hanya Promo');
        }
        if (plState.filters.search) {
            parts.push(`Cari: "${plState.filters.search}"`);
        }
        return parts.length > 0 ? parts.join(' · ') : 'Semua Produk';
    }

    function openPlPdfModal() {
        const modal = $('plDownloadPdfModal');
        if (!modal) return;
        const sumEl = $('plPdfFilterSummary');
        if (sumEl) {
            sumEl.textContent = `Filter aktif yang akan diunduh: ${buildActivePlFilterSummary()}`;
        }
        modal.classList.remove('hidden');
    }

    function closePlPdfModal() {
        const modal = $('plDownloadPdfModal');
        if (modal) modal.classList.add('hidden');
    }

    async function handleConfirmDownloadPlPdf() {
        const tiers = [];
        if ($('plPdfOptHd')?.checked) tiers.push('hd');
        if ($('plPdfOptH1')?.checked) tiers.push('h1');
        if ($('plPdfOptH2')?.checked) tiers.push('h2');

        if (tiers.length === 0) {
            notify('Pilih minimal satu tier harga (HD, H1, atau H2).', 'error');
            return;
        }

        const btn = $('btnConfirmDownloadPlPdf');
        const btnTxt = $('btnConfirmDownloadPlPdfText');
        if (btn) btn.disabled = true;
        if (btnTxt) btnTxt.textContent = 'Menyiapkan PDF...';

        try {
            const params = new URLSearchParams({
                action: 'list',
                kategori: plState.filters.kategori,
                brand: plState.filters.brand,
                laptop_aging: plState.filters.laptop_aging,
                search: plState.filters.search,
                promo_only: plState.filters.promo_only ? '1' : '0',
                sort_by: plState.table.sort_by,
                sort_dir: plState.table.sort_dir,
                per_page: 'ALL',
                auto_sync: '0',
            });
            const res = await apiFetch(`${API_PL}?${params.toString()}`);
            const filename = window.generatePriceListPdf({
                items: res.data || [],
                tiers,
                branchConfig: APP_CFG,
                filterLabel: buildActivePlFilterSummary(),
                isSuperAdmin: true,
            });
            closePlPdfModal();
            notify(`File PDF berhasil diunduh: ${filename}`, 'success');
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
            if (btnTxt) btnTxt.textContent = 'Download .PDF';
        }
    }

    function setPriceListView(show) {
        const mainView = $('viewMainDashboard');
        const agingView = $('viewLaptopAging');
        const prView = $('viewPreviewReports');
        const lsiView = $('viewPenjualanLsi');
        const targetView = $('viewTargetSales');
        const plView = $('viewPriceList');
        const clView = $('viewConvertionLeads');
        const grView = $('viewRekapGoogleReview');
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainAct = $('topbarMainActions');
        const agingAct = $('topbarAgingActions');
        const plAct = $('topbarPriceListActions');

        if (!plView) return;

        if (show) {
            if (!plState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                plState.savedMainSubtitle = subEl.textContent;
            }
            plState.activeView = true;
            if (mainView) mainView.classList.add('hidden');
            if (agingView) agingView.classList.add('hidden');
            if (prView) prView.classList.add('hidden');
            if (lsiView) lsiView.classList.add('hidden');
            if (targetView) targetView.classList.add('hidden');
            if (clView) clView.classList.add('hidden');
            if (grView) grView.classList.add('hidden');
            if (mainAct) mainAct.classList.add('hidden');
            if (agingAct) agingAct.classList.add('hidden');
            if (plAct) plAct.classList.remove('hidden');
            plView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Price List';
            if (subEl) subEl.textContent = `Price List ${APP_CFG.branch_label} (${APP_CFG.kode_cabang}) · Sinkronisasi ERP ${APP_CFG.brand_name}`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadPriceListData();
        } else if (plState.activeView) {
            plState.activeView = false;
            plView.classList.add('hidden');
            if (plAct) plAct.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'price-list') {
                    e.preventDefault();
                    setPriceListView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#price-list');
                    }
                } else if (sec !== 'laptop-aging' && sec !== 'preview-report-sales' && sec !== 'penjualan-lsi' && sec !== 'target-sales' && sec !== 'convertion-leads' && sec !== 'rekap-google-review') {
                    const wasPl = plState.activeView;
                    setPriceListView(false);
                    if (wasPl) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && plState.savedMainSubtitle) subEl.textContent = plState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setPriceListView(false);
                }
            });
        });

        ['btnTopSyncPriceList', 'btnCardSyncPriceList'].forEach((id) => {
            const btn = $(id);
            if (btn) btn.addEventListener('click', handleSyncPriceListFromErp);
        });

        ['btnTopDownloadPlPdf', 'btnCardDownloadPlPdf'].forEach((id) => {
            const btn = $(id);
            if (btn) btn.addEventListener('click', openPlPdfModal);
        });

        const btnConfirmPdf = $('btnConfirmDownloadPlPdf');
        if (btnConfirmPdf) {
            btnConfirmPdf.addEventListener('click', handleConfirmDownloadPlPdf);
        }

        const onFilter = () => {
            plState.filters.kategori = $('plFilterKategori')?.value || 'ALL';
            plState.filters.brand = $('plFilterBrand')?.value || 'ALL';
            plState.filters.laptop_aging = $('plFilterLaptopAging')?.value || 'all';
            plState.filters.promo_only = Boolean($('plFilterPromoOnly')?.checked);
            plState.table.page = 1;
            loadPriceListData();
        };

        ['plFilterKategori', 'plFilterBrand', 'plFilterLaptopAging', 'plFilterPromoOnly'].forEach((id) => {
            const el = $(id);
            if (el) el.addEventListener('change', onFilter);
        });

        let searchTimer = null;
        const searchEl = $('plFilterSearch');
        if (searchEl) {
            searchEl.addEventListener('input', (e) => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    plState.filters.search = e.target.value.trim();
                    plState.table.page = 1;
                    loadPriceListData();
                }, 260);
            });
        }

        const btnReset = $('btnPlResetFilters');
        if (btnReset) {
            btnReset.addEventListener('click', () => {
                plState.filters = { kategori: 'ALL', brand: 'ALL', laptop_aging: 'all', search: '', promo_only: false };
                if ($('plFilterKategori')) $('plFilterKategori').value = 'ALL';
                if ($('plFilterBrand')) $('plFilterBrand').value = 'ALL';
                if ($('plFilterLaptopAging')) $('plFilterLaptopAging').value = 'all';
                if ($('plFilterSearch')) $('plFilterSearch').value = '';
                if ($('plFilterPromoOnly')) $('plFilterPromoOnly').checked = false;
                plState.table.page = 1;
                loadPriceListData();
            });
        }

        const perPageEl = $('plPerPage');
        if (perPageEl) {
            perPageEl.addEventListener('change', (e) => {
                plState.table.per_page = e.target.value;
                plState.table.page = 1;
                loadPriceListData();
            });
        }

        document.querySelectorAll('#plTable th[data-pl-sort]').forEach((th) => {
            th.addEventListener('click', () => {
                const col = th.getAttribute('data-pl-sort');
                if (plState.table.sort_by === col) {
                    plState.table.sort_dir = plState.table.sort_dir === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    plState.table.sort_by = col;
                    plState.table.sort_dir = (col === 'stok' || col.startsWith('harga_')) ? 'DESC' : 'ASC';
                }
                plState.table.page = 1;
                loadPriceListData();
            });
        });

        $('plTableBody')?.addEventListener('click', async (e) => {
            const btn = e.target.closest('button.pl-copy-btn[data-pl-copy]');
            if (!btn) return;
            const text = btn.getAttribute('data-pl-copy') || '';
            if (!text) return;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    ta.remove();
                }
                const lbl = btn.querySelector('span');
                btn.classList.add('is-copied');
                if (lbl) lbl.textContent = 'Tersalin';
                if (typeof showToast === 'function') showToast('Nama barang & spesifikasi berhasil disalin.', 'success');
                setTimeout(() => {
                    btn.classList.remove('is-copied');
                    if (lbl) lbl.textContent = 'Salin';
                }, 1600);
            } catch (_) {
                if (typeof showToast === 'function') showToast('Gagal menyalin teks.', 'error');
            }
        });

        if (window.location.hash === '#price-list') {
            const navPl = $('navPriceList');
            if (navPl) {
                document.querySelectorAll('.sidebar-nav a.nav-item').forEach((l) => l.classList.remove('active'));
                navPl.classList.add('active');
                const parentGroup = navPl.closest('.nav-group[data-nav-group]');
                if (parentGroup && parentGroup.classList.contains('collapsed')) {
                    parentGroup.classList.remove('collapsed');
                    const btn = parentGroup.querySelector('.nav-group-toggle');
                    if (btn) btn.setAttribute('aria-expanded', 'true');
                }
            }
            setPriceListView(true);
        }
    });
})();
