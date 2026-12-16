/**
 * Modul Khusus Super Admin: Preview Report Sales
 * Menampilkan kartu Preview Report Harian untuk semua sales aktif
 * dengan Mark Juara bagi peraih Revenue Hari Ini terbanyak.
 */

(function () {
    'use strict';

    if (!window.CURRENT_USER || window.CURRENT_USER.role !== 'super_admin') {
        return;
    }

    const API_PENJUALAN = 'api/penjualan.php';
    const BRANCH_LABEL = (window.APP_CONFIG && window.APP_CONFIG.branch_label) ? window.APP_CONFIG.branch_label : 'Cabang Kediri';

    const prState = {
        activeView: false,
        savedMainSubtitle: '',
        reportDate: '',
        includeBonus: false,
        search: '',
        meta: null,
        reports: [],
    };

    const $ = (id) => document.getElementById(id);

    const esc = (str) =>
        String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

    const fmtRp = (val) =>
        'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(val) || 0);

    const fmtInt = (val) => new Intl.NumberFormat('id-ID').format(Number(val) || 0);

    const fmtDateShort = (iso) => {
        if (!iso) return '-';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const m = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${parseInt(p[2], 10)} ${m[parseInt(p[1], 10) - 1] || p[1]} ${p[0]}`;
    };

    const fmtDateFull = (iso) => {
        if (!iso) return '-';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const m = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        return `${parseInt(p[2], 10)} ${m[parseInt(p[1], 10) - 1] || p[1]} ${p[0]}`;
    };

    const getTodayIso = () => {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    };

    const shiftIsoDate = (iso, deltaDays) => {
        const base = iso && /^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso : getTodayIso();
        const [y, m, day] = base.split('-').map((n) => parseInt(n, 10));
        const d = new Date(y, m - 1, day + deltaDays);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    };

    const getInitials = (name) => {
        const clean = String(name || '').replace(/-.*$/, '').trim();
        const parts = clean.split(/\s+/).filter(Boolean);
        if (parts.length === 0) return '?';
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0][0] + parts[1][0]).toUpperCase();
    };

    const toast = (msg, type = 'success') => {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
            return;
        }
        const c = $('toastContainer');
        if (!c) return;
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.textContent = msg;
        c.appendChild(el);
        setTimeout(() => el.remove(), 3200);
    };

    function formatItemName(it) {
        const name = String(it.nama_barang || '').trim();
        const merk = String(it.merk || '').trim();
        if (it.is_laptop && merk && merk.toUpperCase() !== 'NO BRAND') {
            if (!name.toUpperCase().startsWith(merk.toUpperCase())) {
                return `${merk} ${name}`;
            }
        }
        return name;
    }

    function formatInvoiceBlocks(invoices, includeBonus) {
        const blocks = [];
        (invoices || []).forEach((inv) => {
            const items = includeBonus
                ? inv.items
                : inv.items.filter((it) => Number(it.jumlah) > 0);
            if (items.length === 0) return;

            const sorted = [...items].sort((a, b) => {
                if (a.is_laptop !== b.is_laptop) return a.is_laptop ? -1 : 1;
                return b.jumlah - a.jumlah;
            });

            const blockLines = [inv.no_faktur];
            sorted.forEach((it, idx) => {
                const label = formatItemName(it);
                const prefix = idx === 0 ? '' : '+ ';
                const itemSoa = String(it.soa || '').trim() || 'SOA';
                blockLines.push(`${prefix}${it.qty} Unit ${label} / ${it.harga_h || '-'} / [${itemSoa}]`);
            });
            blocks.push(blockLines.join('\n'));
        });
        return blocks;
    }

    function buildSalesReportText(r, includeBonus) {
        const laptopInvoices = (r.invoices || []).filter((inv) => inv.has_laptop);
        const accInvoices = (r.invoices || []).filter((inv) => !inv.has_laptop);
        const laptopBlocks = formatInvoiceBlocks(laptopInvoices, includeBonus);
        const accBlocks = formatInvoiceBlocks(accInvoices, includeBonus);

        const agingItems = r.sell_out_aging || [];
        const sellOutAgingLines =
            agingItems.length > 0
                ? agingItems.map((ag, idx) => {
                      const tglStr = ag.tanggal_terjual ? fmtDateShort(ag.tanggal_terjual) : '-';
                      return `${idx + 1}. ${ag.nama_barang} / ${tglStr}`;
                  })
                : ['-'];

        const lsiItems = r.lsi_sales_today || [];
        const fmtRpCompact = (v) =>
            'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(v) || 0);
        const lsiLines =
            lsiItems.length > 0
                ? lsiItems.map((it) => {
                      const qty = Number(it.qty) || 1;
                      const nama = String(it.nama_barang || '-').trim();
                      const tier = String(it.tier_harga || 'Pricetag').trim();
                      return `${qty} Unit ${nama} / Harga ${tier} / ${fmtRpCompact(it.jumlah || 0)}`;
                  })
                : ['-'];

        const grToday = Number(r.google_review_today) || 0;
        const grPrev = Number(r.google_review_prev) || 0;
        const grTotal = grPrev + grToday;

        return [
            'REPORT PENJUALAN',
            `${fmtDateFull(r.report_date)} ${r.nama_sales}`,
            '',
            `TARGET REVENUE : ${r.target_all_revenue > 0 ? fmtRp(r.target_all_revenue) : 'Rp 0'}`,
            `TARGET ESTIMASI : ${fmtRp(r.estimasi_realisasi)}`,
            `TOTAL REVENUE : ${fmtRp(r.total_revenue_mtd)}`,
            `REVENUE HARI INI : ${fmtRp(r.revenue_hari_ini)}`,
            '',
            'REKAP PENJUALAN HARI INI :',
            '',
            '*SELL OUT AGING*',
            ...sellOutAgingLines,
            '',
            '*LAPTOP*',
            `LEADS LAPTOP : ${fmtInt(r.deal_laptop_hari_ini || 0)}`,
            `- DEAL : ${fmtInt(r.deal_laptop_hari_ini || 0)}`,
            '- NO DEAL : 0',
            '',
            'REASON NO DEAL LAPTOP :',
            '-',
            '',
            `H2 : ${fmtInt(r.laptop_h2_today || 0)}`,
            `H1 : ${fmtInt(r.laptop_h1_today || 0)}`,
            `HD : ${fmtInt(r.laptop_hd_today || 0)}`,
            '',
            laptopBlocks.length > 0 ? laptopBlocks.join('\n\n') : '-',
            '',
            '*AKSESORIS*',
            `LEADS AKSESORIS : ${fmtInt(r.deal_aksesoris_hari_ini || 0)}`,
            `- DEAL : ${fmtInt(r.deal_aksesoris_hari_ini || 0)}`,
            '- NO DEAL : 0',
            '',
            'REASON NO DEAL AKSESORIS :',
            '-',
            '',
            accBlocks.length > 0 ? accBlocks.join('\n\n') : '-',
            '',
            '*LAPTOP SECOND INDONESIA (LSI)*',
            ...lsiLines,
            '',
            `GOOGLE REVIEW HARI INI : ${grToday}`,
            `TOTAL GOOGLE REVIEW : ${grTotal}`,
        ].join('\n');
    }

    function setPreviewReportsView(show) {
        const mainView = $('viewMainDashboard');
        const agingView = $('viewLaptopAging');
        const prView = $('viewPreviewReports');
        const lsiView = $('viewPenjualanLsi');
        const targetView = $('viewTargetSales');
        const plView = $('viewPriceList');
        const smrView = $('viewStoreManagerReport');
        const grView = $('viewRekapGoogleReview');
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainAct = $('topbarMainActions');
        const agingAct = $('topbarAgingActions');
        const plAct = $('topbarPriceListActions');

        if (!prView) return;

        if (show) {
            if (!prState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                prState.savedMainSubtitle = subEl.textContent;
            }
            prState.activeView = true;
            if (mainView) mainView.classList.add('hidden');
            if (agingView) agingView.classList.add('hidden');
            if (lsiView) lsiView.classList.add('hidden');
            if (targetView) targetView.classList.add('hidden');
            if (plView) plView.classList.add('hidden');
            if (smrView) smrView.classList.add('hidden');
            if (grView) grView.classList.add('hidden');
            if (plAct) plAct.classList.add('hidden');
            if (mainAct) mainAct.classList.add('hidden');
            if (agingAct) agingAct.classList.add('hidden');
            prView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Preview Report Sales';
            if (subEl) subEl.textContent = `Pantau preview report harian seluruh sales aktif · ${BRANCH_LABEL}`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadAllPreviewReports();
        } else {
            if (prState.activeView) {
                prState.activeView = false;
                prView.classList.add('hidden');
            }
        }
    }

    async function loadAllPreviewReports() {
        const grid = $('prCardsGrid');
        if (grid) {
            grid.innerHTML = '<div class="card empty-cell">Memuat Preview Report Harian semua sales aktif...</div>';
        }

        const params = new URLSearchParams({ action: 'daily_report_all' });
        if (prState.reportDate) params.set('date', prState.reportDate);

        try {
            const res = await fetch(`${API_PENJUALAN}?${params.toString()}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat Preview Report Sales.');
            }

            prState.meta = data.meta || {};
            prState.reports = data.reports || [];
            if (prState.meta.report_date) {
                prState.reportDate = prState.meta.report_date;
                const dateEl = $('prDateInput');
                if (dateEl) dateEl.value = prState.meta.report_date;
            }

            renderSummaryKpi();
            renderReportCards();

            const subEl = $('activePeriodLabel');
            if (prState.activeView && subEl && prState.meta.report_date) {
                subEl.textContent = `Report Harian ${fmtDateFull(prState.meta.report_date)} · ${fmtInt(prState.meta.active_sales_count || 0)} Sales Aktif · ${BRANCH_LABEL}`;
            }
        } catch (err) {
            if (grid) {
                grid.innerHTML = `<div class="card empty-cell">Gagal memuat Preview Report Sales: ${esc(err.message)}</div>`;
            }
            toast(err.message, 'error');
        }
    }

    async function loadSingleSalesCardReport(salesName, pickedDate, cardEl) {
        if (cardEl) cardEl.classList.add('is-loading');
        try {
            const params = new URLSearchParams({
                action: 'daily_report',
                sales: salesName,
                date: pickedDate,
            });
            const res = await fetch(`${API_PENJUALAN}?${params.toString()}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success || !data.report) {
                throw new Error(data.message || 'Gagal memuat report untuk tanggal tersebut.');
            }

            const idx = prState.reports.findIndex((r) => r.nama_sales === salesName);
            if (idx !== -1) {
                const prev = prState.reports[idx];
                prState.reports[idx] = {
                    ...data.report,
                    rank: prev.rank,
                    is_champion: prev.is_champion,
                };
            }
            renderReportCards();
        } catch (err) {
            if (cardEl) cardEl.classList.remove('is-loading');
            toast(err.message, 'error');
        }
    }

    function renderSummaryKpi() {
        const m = prState.meta || {};
        $('prKpiTeamRev').textContent = fmtRp(m.team_revenue_today || 0);
        $('prKpiDateLabel').textContent = m.report_date
            ? `Tanggal ${fmtDateFull(m.report_date)}`
            : 'Belum ada tanggal report';

        const champName = $('prKpiChampName');
        const champRev = $('prKpiChampRev');
        if (m.champion_sales && Number(m.champion_revenue) > 0) {
            champName.textContent = m.champion_sales;
            champName.title = m.champion_sales;
            champRev.textContent = `Revenue Hari Ini: ${fmtRp(m.champion_revenue)}`;
        } else {
            champName.textContent = '-';
            champName.title = '';
            champRev.textContent = 'Belum ada transaksi pada tanggal ini';
        }

        $('prKpiTeamLaptop').textContent = `${fmtInt(m.team_laptop_today || 0)} Unit`;
        $('prKpiEstimasiHari').textContent = `Hari ke-${fmtInt(m.hari_berjalan || 0)} / ${fmtInt(m.total_hari_bulan || 0)} bulan berjalan`;
        $('prKpiSalesCount').textContent = `${fmtInt(m.active_sales_count || 0)} Sales`;
    }

    function renderReportCards() {
        const grid = $('prCardsGrid');
        if (!grid) return;

        const q = prState.search.toLowerCase();
        const filtered = prState.reports.filter((r) =>
            !q || String(r.nama_sales || '').toLowerCase().includes(q)
        );

        if (filtered.length === 0) {
            grid.innerHTML = '<div class="card empty-cell">Tidak ada sales aktif yang cocok dengan pencarian.</div>';
            return;
        }

        grid.innerHTML = filtered
            .map((r, idx) => {
                const reportText = buildSalesReportText(r, prState.includeBonus);
                const isCustomDate = Boolean(prState.reportDate && r.report_date && r.report_date !== prState.reportDate);
                const isChamp = Boolean(r.is_champion) && !isCustomDate;
                const rankCls = isChamp ? 'pr-rank-pill pr-rank-champion' : 'pr-rank-pill';
                const champBadge = isChamp
                    ? `<span class="pr-champion-badge" title="Revenue Hari Ini Terbanyak">
                           <svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6V2h12v2h1.5a2.5 2.5 0 0 1 0 5H18a6 6 0 0 1-5 5.91V17h3v2H8v-2h3v-2.09A6 6 0 0 1 6 9zm-1.5-3a.5.5 0 0 0 0 1H6V6H4.5zm15 1a.5.5 0 0 0 0-1H18v1h1.5z"/></svg>
                           Juara Revenue Hari Ini
                       </span>`
                    : '';

                return `
                    <article class="card pr-card ${isChamp ? 'pr-card-champion' : ''}" data-pr-sales="${esc(r.nama_sales)}">
                        <div class="pr-card-head">
                            <div class="pr-sales-ident">
                                <span class="${rankCls}">#${r.rank}</span>
                                <span class="avatar-circle">${esc(getInitials(r.nama_sales))}</span>
                                <div class="pr-sales-title-wrap">
                                    <h3 class="card-title pr-sales-name">${esc(r.nama_sales)}</h3>
                                    <div class="pr-badges-row">
                                        ${champBadge}
                                        <span class="pr-sub-meta">${fmtInt(r.deal_laptop_hari_ini || 0)} Unit · ${(r.sell_out_aging || []).length} Aging${isCustomDate ? ` · ${fmtDateShort(r.report_date)}` : ''}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="pr-card-actions">
                                <label class="pr-card-date-wrap ${isCustomDate ? 'is-custom' : ''}" title="Filter tanggal kalender khusus ${esc(r.nama_sales)}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <input type="date" class="pr-card-date-input" data-pr-card-sales="${esc(r.nama_sales)}" value="${esc(r.report_date || prState.reportDate)}" aria-label="Tanggal kalender ${esc(r.nama_sales)}">
                                </label>
                                <button type="button" class="btn btn-outline btn-sm pr-copy-btn" data-pr-copy-idx="${idx}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                    <span>Copy Text</span>
                                </button>
                            </div>
                        </div>

                        <div class="pr-metrics-strip">
                            <div class="pr-metric-box ${isChamp ? 'pr-metric-champ' : ''}">
                                <span class="pr-metric-label">Revenue ${isCustomDate ? fmtDateShort(r.report_date) : 'Hari Ini'}</span>
                                <strong class="pr-metric-val">${fmtRp(r.revenue_hari_ini)}</strong>
                            </div>
                            <div class="pr-metric-box">
                                <span class="pr-metric-label">Total Revenue (MTD)</span>
                                <strong class="pr-metric-val">${fmtRp(r.total_revenue_mtd)}</strong>
                            </div>
                            <div class="pr-metric-box">
                                <span class="pr-metric-label">Target Estimasi</span>
                                <strong class="pr-metric-val">${fmtRp(r.estimasi_realisasi)}</strong>
                            </div>
                            <div class="pr-metric-box">
                                <span class="pr-metric-label">H2 / H1 / HD ${isCustomDate ? fmtDateShort(r.report_date) : 'Hari Ini'}</span>
                                <strong class="pr-metric-val">H2:${fmtInt(r.laptop_h2_today)} · H1:${fmtInt(r.laptop_h1_today)} · HD:${fmtInt(r.laptop_hd_today)}</strong>
                            </div>
                        </div>

                        <pre class="pr-report-pre" data-pr-text-idx="${idx}">${esc(reportText)}</pre>
                    </article>
                `;
            })
            .join('');

        grid.querySelectorAll('.pr-card-date-input').forEach((input) => {
            input.addEventListener('change', async (e) => {
                const salesName = input.getAttribute('data-pr-card-sales');
                const pickedDate = e.target.value;
                if (!salesName || !pickedDate) return;
                await loadSingleSalesCardReport(salesName, pickedDate, input.closest('.pr-card'));
            });
        });

        grid.querySelectorAll('[data-pr-copy-idx]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const idx = btn.getAttribute('data-pr-copy-idx');
                const pre = grid.querySelector(`[data-pr-text-idx="${idx}"]`);
                if (!pre) return;
                const text = pre.textContent || '';
                try {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        await navigator.clipboard.writeText(text);
                    } else {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        ta.remove();
                    }
                    const span = btn.querySelector('span');
                    if (span) {
                        span.textContent = 'Tersalin!';
                        setTimeout(() => { span.textContent = 'Copy Text'; }, 1800);
                    }
                    toast('Preview report harian berhasil disalin.', 'success');
                } catch (_) {
                    toast('Gagal menyalin teks report.', 'error');
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'preview-report-sales') {
                    e.preventDefault();
                    setPreviewReportsView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#preview-report-sales');
                    }
                } else if (sec !== 'laptop-aging' && sec !== 'penjualan-lsi' && sec !== 'target-sales' && sec !== 'price-list' && sec !== 'report-store-manager' && sec !== 'rekap-google-review') {
                    const wasPr = prState.activeView;
                    setPreviewReportsView(false);
                    if (wasPr) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && prState.savedMainSubtitle) subEl.textContent = prState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setPreviewReportsView(false);
                }
            });
        });

        const dateEl = $('prDateInput');
        if (dateEl) {
            dateEl.addEventListener('change', (e) => {
                prState.reportDate = e.target.value;
                loadAllPreviewReports();
            });
        }

        const searchEl = $('prSearchSales');
        if (searchEl) {
            searchEl.addEventListener('input', (e) => {
                prState.search = e.target.value.trim();
                renderReportCards();
            });
        }

        const bonusEl = $('prIncludeBonus');
        if (bonusEl) {
            bonusEl.addEventListener('change', (e) => {
                prState.includeBonus = Boolean(e.target.checked);
                renderReportCards();
            });
        }

        const btnRefresh = $('btnPrRefresh');
        if (btnRefresh) {
            btnRefresh.addEventListener('click', () => loadAllPreviewReports());
        }

        const btnPrev = $('btnPrPrevDay');
        if (btnPrev) {
            btnPrev.addEventListener('click', () => {
                prState.reportDate = shiftIsoDate(prState.reportDate, -1);
                if (dateEl) dateEl.value = prState.reportDate;
                loadAllPreviewReports();
            });
        }

        const btnNext = $('btnPrNextDay');
        if (btnNext) {
            btnNext.addEventListener('click', () => {
                prState.reportDate = shiftIsoDate(prState.reportDate, 1);
                if (dateEl) dateEl.value = prState.reportDate;
                loadAllPreviewReports();
            });
        }

        const btnToday = $('btnPrToday');
        if (btnToday) {
            btnToday.addEventListener('click', () => {
                prState.reportDate = getTodayIso();
                if (dateEl) dateEl.value = prState.reportDate;
                loadAllPreviewReports();
            });
        }

        if (window.location.hash === '#preview-report-sales') {
            const navPr = $('navPreviewReports');
            if (navPr) {
                document.querySelectorAll('.sidebar-nav a.nav-item').forEach((l) => l.classList.remove('active'));
                navPr.classList.add('active');
            }
            setPreviewReportsView(true);
        }
    });
})();
