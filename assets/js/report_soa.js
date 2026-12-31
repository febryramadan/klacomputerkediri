/**
 * Report SOA (Source of Awareness) — KLA Computer Kediri
 * Sumber: ERP -> Dashboard -> Report -> Report Penjualan (Kediri, Semua SOA, Offline)
 * Ketentuan:
 *   - 1 Nomor Faktur = 1 SOA & Total Transaksinya
 *   - Filter Kategori: [Semua], [Laptop] (Laptop, Tablet, Prosesor, PC/AIO), [Aksesoris] (selain Laptop)
 */

(() => {
    const API_SOA = 'api/report_soa.php';
    const APP_CFG = window.APP_CONFIG || { branch_name: 'Kediri', branch_label: 'Cabang Kediri' };
    const $ = (id) => document.getElementById(id);

    const SOA_PALETTE = [
        '#6b21a8',
        '#9333ea',
        '#c026d3',
        '#2563eb',
        '#0891b2',
        '#059669',
        '#d97706',
        '#e11d48',
        '#4f46e5',
        '#0d9488',
    ];

    const now = new Date();
    const soaState = {
        activeView: false,
        loadedOnce: false,
        savedMainSubtitle: '',
        bulan: now.getMonth() + 1,
        tahun: now.getFullYear(),
        category: 'ALL', // ALL | Laptop | Aksesoris
        channel: 'ALL',
        search: '',
        page: 1,
        perPage: '25',
        invoices: [],
        meta: null,
        chartObj: null,
        isLoading: false,
    };

    const esc = (str) =>
        String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

    const fmtRp = (val) => 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(Number(val) || 0));
    const fmtInt = (val) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(Number(val) || 0));
    const fmtPct = (val) => (Number(val) || 0).toFixed(1).replace('.', ',') + '%';

    const fmtDateShort = (iso) => {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '-';
        const [y, m, d] = iso.split('-').map((v) => parseInt(v, 10));
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${d} ${months[m - 1] || m} ${y}`;
    };

    const getMonthName = (m) => {
        const names = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        return names[(Number(m) || 1) - 1] || 'Bulan';
    };

    const notify = (msg, type = 'success') => {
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
        setTimeout(() => el.remove(), 3400);
    };

    function populatePeriodSelects() {
        const bEl = $('soaFilterBulan');
        const tEl = $('soaFilterTahun');
        if (bEl) bEl.value = String(soaState.bulan);
        if (tEl) {
            const cy = new Date().getFullYear();
            const years = [];
            for (let y = cy + 1; y >= Math.min(2024, cy - 2); y--) {
                years.push(y);
            }
            tEl.innerHTML = years.map((y) => `<option value="${y}"${y === soaState.tahun ? ' selected' : ''}>${y}</option>`).join('');
        }
    }

    function getCategoryFilteredInvoices() {
        if (soaState.category === 'ALL') return soaState.invoices;
        return soaState.invoices.filter((inv) => inv.kategori === soaState.category);
    }

    function getFullyFilteredInvoices() {
        let list = getCategoryFilteredInvoices();
        if (soaState.channel !== 'ALL') {
            list = list.filter((inv) => inv.soa === soaState.channel);
        }
        if (soaState.search) {
            const q = soaState.search.toLowerCase();
            list = list.filter(
                (inv) =>
                    String(inv.no_faktur || '').toLowerCase().includes(q) ||
                    String(inv.soa || '').toLowerCase().includes(q) ||
                    String(inv.nama_customer || '').toLowerCase().includes(q) ||
                    String(inv.nama_sales || '').toLowerCase().includes(q)
            );
        }
        return list;
    }

    function computeSoaBreakdown(invoices) {
        const map = new Map();
        invoices.forEach((inv) => {
            const key = inv.soa || 'Tanpa SOA';
            if (!map.has(key)) {
                map.set(key, { soa: key, count: 0, laptopQty: 0, aksesorisQty: 0, total: 0 });
            }
            const entry = map.get(key);
            entry.count += 1;
            entry.laptopQty += Number(inv.laptop_qty) || 0;
            entry.aksesorisQty += Number(inv.aksesoris_qty) || 0;
            entry.total += Number(inv.total_transaksi) || 0;
        });
        const list = Array.from(map.values()).sort((a, b) => {
            if (b.count !== a.count) return b.count - a.count;
            return b.total - a.total;
        });
        const totalCount = invoices.length || 1;
        return list.map((item, idx) => ({
            ...item,
            pct: (item.count / totalCount) * 100,
            color: SOA_PALETTE[idx % SOA_PALETTE.length],
        }));
    }

    function populateChannelDropdown(breakdown) {
        const sel = $('soaFilterChannel');
        if (!sel) return;
        const current = soaState.channel;
        const opts = ['<option value="ALL">Semua SOA</option>'];
        let exists = false;
        breakdown.forEach((b) => {
            const isSel = b.soa === current;
            if (isSel) exists = true;
            opts.push(`<option value="${esc(b.soa)}"${isSel ? ' selected' : ''}>${esc(b.soa)} (${fmtInt(b.count)})</option>`);
        });
        if (!exists && current !== 'ALL') {
            soaState.channel = 'ALL';
        }
        sel.innerHTML = opts.join('');
    }

    function renderAll() {
        const allCount = soaState.invoices.length;
        const lapCount = soaState.invoices.filter((x) => x.kategori === 'Laptop').length;
        const accCount = allCount - lapCount;

        if ($('soaCountAll')) $('soaCountAll').textContent = fmtInt(allCount);
        if ($('soaCountLaptop')) $('soaCountLaptop').textContent = fmtInt(lapCount);
        if ($('soaCountAksesoris')) $('soaCountAksesoris').textContent = fmtInt(accCount);

        const catFiltered = getCategoryFilteredInvoices();
        const breakdown = computeSoaBreakdown(catFiltered);
        populateChannelDropdown(breakdown);

        const finalInvoices = getFullyFilteredInvoices();
        const totalFaktur = finalInvoices.length;
        const totalOmzet = finalInvoices.reduce((acc, x) => acc + (Number(x.total_transaksi) || 0), 0);
        const avgOmzet = totalFaktur > 0 ? totalOmzet / totalFaktur : 0;
        const fLap = finalInvoices.filter((x) => x.kategori === 'Laptop').length;
        const fAcc = totalFaktur - fLap;

        const topSoa = breakdown[0] || null;

        if ($('soaKpiFaktur')) $('soaKpiFaktur').textContent = fmtInt(totalFaktur);
        if ($('soaKpiFakturSub')) $('soaKpiFakturSub').textContent = `${fmtInt(fLap)} Laptop · ${fmtInt(fAcc)} Aksesoris`;
        if ($('soaKpiOmzet')) $('soaKpiOmzet').textContent = fmtRp(totalOmzet);
        if ($('soaKpiAvgSub')) $('soaKpiAvgSub').textContent = `Rata-rata ${fmtRp(avgOmzet)} / faktur`;
        if ($('soaKpiTopName')) $('soaKpiTopName').textContent = topSoa ? topSoa.soa : '-';
        if ($('soaKpiTopSub')) {
            $('soaKpiTopSub').textContent = topSoa
                ? `${fmtInt(topSoa.count)} faktur (${fmtPct(topSoa.pct)})`
                : '0 faktur (0,0%)';
        }
        if ($('soaKpiChannelCount')) $('soaKpiChannelCount').textContent = fmtInt(breakdown.length);
        if ($('soaKpiSyncMeta') && soaState.meta) {
            $('soaKpiSyncMeta').textContent = `Sync ERP ${soaState.meta.fetched_at || '-'} · ${fmtInt(soaState.meta.raw_row_count || 0)} baris item`;
        }

        const btnClearCh = $('btnSoaClearChannel');
        if (btnClearCh) btnClearCh.classList.toggle('hidden', soaState.channel === 'ALL');

        renderRankList(breakdown);
        renderChart(breakdown);
        renderTable(finalInvoices, totalOmzet);
    }

    function renderRankList(breakdown) {
        const wrap = $('soaRankList');
        if (!wrap) return;
        if (!breakdown.length) {
            wrap.innerHTML = `<div class="empty-cell">Tidak ada transaksi SOA pada filter ini.</div>`;
            return;
        }

        const isAksesorisFilter = soaState.category === 'Aksesoris';
        wrap.innerHTML = breakdown
            .map((item) => {
                const isActive = soaState.channel === item.soa;
                const unitPill = isAksesorisFilter
                    ? `<span class="soa-rank-unit is-aksesoris">${fmtInt(item.aksesorisQty)} Unit Aksesoris</span>`
                    : `<span class="soa-rank-unit">${fmtInt(item.laptopQty)} Unit Laptop</span>`;
                return `
                    <button type="button" class="soa-rank-row${isActive ? ' active' : ''}" data-soa-pick="${esc(item.soa)}">
                        <div class="soa-rank-top">
                            <span class="soa-rank-name">
                                <span class="soa-rank-dot" style="background:${item.color};"></span>
                                <span>${esc(item.soa)}</span>
                            </span>
                            <span class="soa-rank-stats">
                                <strong>${fmtInt(item.count)} SO</strong>
                                ${unitPill}
                                <span>(${fmtPct(item.pct)})</span>
                                <span class="soa-rank-omzet">${fmtRp(item.total)}</span>
                            </span>
                        </div>
                        <div class="soa-rank-bar-track">
                            <div class="soa-rank-bar-fill" style="width:${Math.max(2, Math.min(100, item.pct)).toFixed(1)}%;background:${item.color};"></div>
                        </div>
                    </button>
                `;
            })
            .join('');
    }

    function renderChart(breakdown) {
        const canvas = $('soaDistributionChart');
        if (!canvas || typeof window.Chart === 'undefined') return;

        if (soaState.chartObj) {
            soaState.chartObj.destroy();
            soaState.chartObj = null;
        }

        const labels = breakdown.map((b) => b.soa);
        const dataVals = breakdown.map((b) => b.count);
        const colors = breakdown.map((b) => b.color);

        soaState.chartObj = new window.Chart(canvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels,
                datasets: [
                    {
                        data: dataVals,
                        backgroundColor: colors,
                        borderColor: 'rgba(255, 255, 255, 0.92)',
                        borderWidth: 2,
                        hoverOffset: 8,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 11,
                            boxHeight: 11,
                            padding: 12,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            font: { family: "'Plus Jakarta Sans', sans-serif", size: 11.5, weight: '600' },
                            color: '#3b2e55',
                        },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const item = breakdown[ctx.dataIndex];
                                if (!item) return '';
                                const unitText =
                                    soaState.category === 'Aksesoris'
                                        ? `${fmtInt(item.aksesorisQty)} Unit Aksesoris`
                                        : `${fmtInt(item.laptopQty)} Unit Laptop`;
                                return ` ${item.soa}: ${fmtInt(item.count)} faktur · ${unitText} (${fmtPct(item.pct)}) · ${fmtRp(item.total)}`;
                            },
                        },
                    },
                },
            },
        });
    }

    function renderTable(invoices, totalOmzetAll) {
        const tbody = $('soaInvoiceBody');
        const tfoot = $('soaInvoiceFoot');
        const infoEl = $('soaPaginationInfo');
        const ctrlEl = $('soaPaginationControls');
        if (!tbody) return;

        const total = invoices.length;
        if (total === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">Tidak ada nomor faktur yang sesuai filter.</td></tr>`;
            if (tfoot) tfoot.innerHTML = '';
            if (infoEl) infoEl.textContent = 'Menampilkan 0 faktur';
            if (ctrlEl) ctrlEl.innerHTML = '';
            return;
        }

        const perPage = soaState.perPage === 'ALL' ? total : Math.max(1, parseInt(soaState.perPage, 10) || 25);
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        if (soaState.page > totalPages) soaState.page = totalPages;

        const startIdx = (soaState.page - 1) * perPage;
        const pageSlice = invoices.slice(startIdx, startIdx + perPage);

        tbody.innerHTML = pageSlice
            .map((inv, idx) => {
                const isLaptop = inv.kategori === 'Laptop';
                return `
                    <tr>
                        <td class="col-no">${startIdx + idx + 1}</td>
                        <td>
                            <div class="soa-faktur-code">${esc(inv.no_faktur)}</div>
                            <div class="soa-sub-meta">${fmtInt(inv.item_count || 1)} item &middot; ${fmtInt(inv.total_qty || 0)} qty</div>
                        </td>
                        <td>${esc(fmtDateShort(inv.tanggal))}</td>
                        <td><span class="soa-badge">${esc(inv.soa)}</span></td>
                        <td class="text-center">
                            <span class="soa-cat-badge ${isLaptop ? 'is-laptop' : 'is-aksesoris'}">${esc(inv.kategori)}</span>
                        </td>
                        <td>
                            <div><strong>${esc(inv.nama_customer || '-')}</strong></div>
                            <div class="soa-sub-meta">${esc(inv.nama_sales || '-')}</div>
                        </td>
                        <td class="text-right"><strong>${fmtRp(inv.total_transaksi)}</strong></td>
                    </tr>
                `;
            })
            .join('');

        if (tfoot) {
            tfoot.innerHTML = `
                <tr class="table-total-row">
                    <td colspan="6" class="text-right"><strong>TOTAL (${fmtInt(total)} Nomor Faktur)</strong></td>
                    <td class="text-right"><strong>${fmtRp(totalOmzetAll)}</strong></td>
                </tr>
            `;
        }

        const endNum = Math.min(total, startIdx + pageSlice.length);
        if (infoEl) {
            infoEl.textContent = `Menampilkan ${fmtInt(startIdx + 1)}–${fmtInt(endNum)} dari ${fmtInt(total)} faktur`;
        }

        if (ctrlEl) {
            if (totalPages <= 1) {
                ctrlEl.innerHTML = '';
            } else {
                const btns = [];
                btns.push(
                    `<button type="button" class="page-btn" data-soa-page="${soaState.page - 1}"${soaState.page <= 1 ? ' disabled' : ''}>&lsaquo;</button>`
                );
                const maxVisible = 5;
                let pStart = Math.max(1, soaState.page - Math.floor(maxVisible / 2));
                let pEnd = Math.min(totalPages, pStart + maxVisible - 1);
                if (pEnd - pStart + 1 < maxVisible) pStart = Math.max(1, pEnd - maxVisible + 1);
                for (let p = pStart; p <= pEnd; p++) {
                    btns.push(
                        `<button type="button" class="page-btn${p === soaState.page ? ' active' : ''}" data-soa-page="${p}">${p}</button>`
                    );
                }
                btns.push(
                    `<button type="button" class="page-btn" data-soa-page="${soaState.page + 1}"${soaState.page >= totalPages ? ' disabled' : ''}>&rsaquo;</button>`
                );
                ctrlEl.innerHTML = btns.join('');
            }
        }
    }

    async function loadReportSoaData(showSuccessToast = false) {
        if (soaState.isLoading) return;
        soaState.isLoading = true;

        const btn = $('btnSoaRefreshErp');
        const btnTxt = $('btnSoaRefreshErpText');
        const tbody = $('soaInvoiceBody');
        const rankWrap = $('soaRankList');

        if (btn) {
            btn.disabled = true;
            btn.classList.add('is-loading');
        }
        if (btnTxt) btnTxt.textContent = 'Menarik ERP...';
        if (tbody) {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">Menarik data Report Penjualan ERP (${getMonthName(soaState.bulan)} ${soaState.tahun})...</td></tr>`;
        }
        if (rankWrap && !soaState.loadedOnce) {
            rankWrap.innerHTML = `<div class="empty-cell">Menarik data dari ERP...</div>`;
        }

        try {
            const url = `${API_SOA}?action=report&bulan=${encodeURIComponent(soaState.bulan)}&tahun=${encodeURIComponent(soaState.tahun)}`;
            const res = await fetch(url);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat Report SOA dari ERP.');
            }

            soaState.loadedOnce = true;
            soaState.invoices = Array.isArray(data.invoices) ? data.invoices : [];
            soaState.meta = data.meta || null;
            soaState.page = 1;

            if ($('soaHeroSub')) {
                $('soaHeroSub').textContent = `Periode ${getMonthName(soaState.bulan)} ${soaState.tahun} · Cabang ${APP_CFG.branch_name || 'Kediri'} · Transaksi Offline (1 Nomor Faktur = 1 SOA)`;
            }

            renderAll();

            if (showSuccessToast) {
                notify(`Report SOA berhasil disinkronkan (${fmtInt(soaState.invoices.length)} faktur).`, 'success');
            }
        } catch (err) {
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="7" class="empty-cell" style="color:var(--rose);">${esc(err.message)}</td></tr>`;
            }
            notify(err.message, 'error');
        } finally {
            soaState.isLoading = false;
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-loading');
            }
            if (btnTxt) btnTxt.textContent = 'Sync ERP';
        }
    }

    function setReportSoaView(show) {
        const soaView = $('viewReportSoa');
        if (!soaView) return;

        const otherViews = [
            'viewMainDashboard',
            'viewLaptopAging',
            'viewPreviewReports',
            'viewTargetSales',
            'viewPriceList',
            'viewConvertionLeads',
            'viewRekapGoogleReview',
            'viewPenjualanLsi',
            'viewShiftHandover',
            'viewWaCrm',
        ];
        const topbarActs = ['topbarMainActions', 'topbarAgingActions', 'topbarPriceListActions'];
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainView = $('viewMainDashboard');

        if (show) {
            if (!soaState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                soaState.savedMainSubtitle = subEl.textContent;
            }
            soaState.activeView = true;
            otherViews.forEach((id) => {
                const el = $(id);
                if (el) el.classList.add('hidden');
            });
            topbarActs.forEach((id) => {
                const el = $(id);
                if (el) el.classList.add('hidden');
            });
            soaView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Report SOA';
            if (subEl) subEl.textContent = `Source of Awareness ERP Report Penjualan Offline · ${APP_CFG.branch_label || 'Cabang Kediri'}`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            if (!soaState.loadedOnce) {
                loadReportSoaData(false);
            }
        } else if (soaState.activeView) {
            soaState.activeView = false;
            soaView.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (!$('viewReportSoa')) return;

        populatePeriodSelects();

        // Sidebar navigation hook
        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'report-soa') {
                    e.preventDefault();
                    setReportSoaView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#report-soa');
                    }
                } else if (
                    sec !== 'laptop-aging' &&
                    sec !== 'preview-report-sales' &&
                    sec !== 'penjualan-lsi' &&
                    sec !== 'target-sales' &&
                    sec !== 'price-list' &&
                    sec !== 'convertion-leads' &&
                    sec !== 'rekap-google-review' &&
                    sec !== 'shift-handover' &&
                    sec !== 'wa-crm'
                ) {
                    const wasSoa = soaState.activeView;
                    setReportSoaView(false);
                    if (wasSoa) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && soaState.savedMainSubtitle) subEl.textContent = soaState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setReportSoaView(false);
                }
            });
        });

        // Period filters
        $('soaFilterBulan')?.addEventListener('change', (e) => {
            soaState.bulan = parseInt(e.target.value, 10) || soaState.bulan;
            soaState.channel = 'ALL';
            loadReportSoaData(false);
        });
        $('soaFilterTahun')?.addEventListener('change', (e) => {
            soaState.tahun = parseInt(e.target.value, 10) || soaState.tahun;
            soaState.channel = 'ALL';
            loadReportSoaData(false);
        });
        $('btnSoaCurrentMonth')?.addEventListener('click', () => {
            const d = new Date();
            soaState.bulan = d.getMonth() + 1;
            soaState.tahun = d.getFullYear();
            soaState.channel = 'ALL';
            populatePeriodSelects();
            loadReportSoaData(false);
        });
        $('btnSoaRefreshErp')?.addEventListener('click', () => loadReportSoaData(true));

        // Segmented Category Filter (Semua / Laptop / Aksesoris)
        document.querySelectorAll('.soa-cat-pill[data-soa-cat]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const cat = btn.getAttribute('data-soa-cat') || 'ALL';
                soaState.category = cat;
                soaState.page = 1;
                document.querySelectorAll('.soa-cat-pill[data-soa-cat]').forEach((b) => {
                    const active = b.getAttribute('data-soa-cat') === cat;
                    b.classList.toggle('active', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                renderAll();
            });
        });

        // Channel filter & Search
        $('soaFilterChannel')?.addEventListener('change', (e) => {
            soaState.channel = e.target.value || 'ALL';
            soaState.page = 1;
            renderAll();
        });
        $('btnSoaClearChannel')?.addEventListener('click', () => {
            soaState.channel = 'ALL';
            soaState.page = 1;
            renderAll();
        });

        let searchTimer = null;
        $('soaSearchInput')?.addEventListener('input', (e) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                soaState.search = e.target.value.trim();
                soaState.page = 1;
                renderAll();
            }, 200);
        });

        $('soaPerPage')?.addEventListener('change', (e) => {
            soaState.perPage = e.target.value || '25';
            soaState.page = 1;
            renderAll();
        });

        // Klik ranking SOA untuk filter
        $('soaRankList')?.addEventListener('click', (e) => {
            const row = e.target.closest('.soa-rank-row[data-soa-pick]');
            if (!row) return;
            const picked = row.getAttribute('data-soa-pick') || 'ALL';
            soaState.channel = soaState.channel === picked ? 'ALL' : picked;
            soaState.page = 1;
            renderAll();
        });

        // Pagination clicks
        $('soaPaginationControls')?.addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-soa-page]');
            if (!btn || btn.disabled) return;
            const nextPage = parseInt(btn.getAttribute('data-soa-page') || '1', 10);
            if (!Number.isNaN(nextPage) && nextPage >= 1) {
                soaState.page = nextPage;
                renderAll();
            }
        });

        // Direct hash load #report-soa
        if (window.location.hash === '#report-soa') {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            const navSoa = $('navReportSoa');
            if (navSoa) navSoa.classList.add('active');
            setReportSoaView(true);
        }
    });
})();
