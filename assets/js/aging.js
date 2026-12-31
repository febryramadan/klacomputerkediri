/**
 * Modul Khusus: List Laptop Aging (Super Admin Only)
 * Terpisah sepenuhnya dari data transaksi penjualan utama & upload Excel utama.
 */

(function () {
    'use strict';

    if (!window.CURRENT_USER || window.CURRENT_USER.role !== 'super_admin') {
        return;
    }

    const API_AGING = 'api/laptop_aging.php';

    const agingState = {
        activeView: false,
        savedMainSubtitle: '',
        loadedOnce: false,
        filters: {
            periode: 'LATEST',
            brand: 'ALL',
            status: 'ALL',
            search: '',
        },
        table: {
            page: 1,
            per_page: '25',
            sort_by: 'umur_hari',
            sort_dir: 'DESC',
        },
        lastRows: [],
        activePeriode: 'ALL',
        upload: {
            filename: '',
            sheets: [], // [{ periode, rows }]
            selectedKey: '__ALL__',
        },
    };

    // Helpers lokal agar independen dari app.js
    const $ = (id) => document.getElementById(id);

    const esc = (str) =>
        String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

    const fmtRp = (val) => {
        const n = Number(val) || 0;
        if (n <= 0) return '-';
        return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(n);
    };

    const fmtRpZero = (val) =>
        'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(val) || 0);

    const fmtInt = (val) => new Intl.NumberFormat('id-ID').format(Number(val) || 0);

    const fmtPct2 = (val) => (Number(val) || 0).toFixed(2).replace('.', ',') + '%';

    const fmtDateShort = (iso) => {
        if (!iso) return '';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const m = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${parseInt(p[2], 10)} ${m[parseInt(p[1], 10) - 1] || p[1]} ${p[0]}`;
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
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(8px)';
            el.style.transition = 'all 0.2s ease';
            setTimeout(() => el.remove(), 220);
        }, 3500);
    };

    const openAgingModal = (id) => {
        const m = $(id);
        if (m) m.classList.remove('hidden');
    };

    const closeAgingModal = (id) => {
        const m = $(id);
        if (m) m.classList.add('hidden');
    };

    async function apiFetch(url, options = {}) {
        const res = await fetch(url, options);
        const data = await res.json().catch(() => ({}));
        if (res.status === 401) {
            window.location.href = 'login.php';
            throw new Error('Sesi berakhir.');
        }
        if (!res.ok || data.success === false) {
            throw new Error(data.message || `HTTP Error ${res.status}`);
        }
        return data;
    }

    // =========================================================================
    // View Switching: Dashboard Utama <-> List Laptop Aging
    // =========================================================================

    function setAgingView(showAging) {
        const mainView = $('viewMainDashboard');
        const agingView = $('viewLaptopAging');
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainAct = $('topbarMainActions');
        const agingAct = $('topbarAgingActions');

        if (!mainView || !agingView) return;

        if (showAging) {
            if (!agingState.activeView && subEl) {
                agingState.savedMainSubtitle = subEl.textContent;
            }
            agingState.activeView = true;
            mainView.classList.add('hidden');
            agingView.classList.remove('hidden');
            if (mainAct) mainAct.classList.add('hidden');
            if (agingAct) agingAct.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'List Laptop Aging';
            if (subEl) subEl.textContent = 'Monitoring stok laptop aging terpisah · Khusus Super Admin';
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadAgingData();
        } else {
            if (agingState.activeView) {
                agingState.activeView = false;
                agingView.classList.add('hidden');
                mainView.classList.remove('hidden');
                if (agingAct) agingAct.classList.add('hidden');
                if (mainAct) mainAct.classList.remove('hidden');
                if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                if (subEl && agingState.savedMainSubtitle) {
                    subEl.textContent = agingState.savedMainSubtitle;
                }
            }
        }
    }

    // =========================================================================
    // Load & Render Data Tabel Laptop Aging
    // =========================================================================

    async function loadAgingData() {
        const params = new URLSearchParams({
            action: 'list',
            periode: agingState.filters.periode,
            brand: agingState.filters.brand,
            status: agingState.filters.status,
            search: agingState.filters.search,
            sort_by: agingState.table.sort_by,
            sort_dir: agingState.table.sort_dir,
            page: String(agingState.table.page),
            per_page: String(agingState.table.per_page),
        });

        try {
            const data = await apiFetch(`${API_AGING}?${params.toString()}`);
            agingState.loadedOnce = true;
            agingState.activePeriode = data.active_periode || 'ALL';
            agingState.lastRows = data.rows || [];

            renderAgingPeriods(data.periods || [], data.active_periode);
            renderAgingBrands(data.brands || []);
            renderAgingSalesDatalist(data.sales_options || []);
            renderAgingSummary(data.summary || {}, data.active_periode, data.periods || []);
            renderAgingTable(data.rows || [], data.pagination || {});
            renderAgingPagination(data.pagination || {});
            renderAgingLogs(data.recent_imports || []);
            updateAgingSortIcons();

            const subEl = $('activePeriodLabel');
            if (agingState.activeView && subEl) {
                const perTxt =
                    data.active_periode && data.active_periode !== 'ALL'
                        ? `Periode ${data.active_periode}`
                        : 'Semua Periode';
                subEl.textContent = `${perTxt} · ${fmtInt(data.summary?.total_unit || 0)} Unit Laptop Aging · Cabang Kediri`;
            }
        } catch (err) {
            const tbody = $('agingTableBody');
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">Gagal memuat data Laptop Aging: ${esc(err.message)}</td></tr>`;
            }
            toast(err.message, 'error');
        }
    }

    function renderAgingPeriods(periods, activePeriode) {
        const sel = $('agingFilterPeriode');
        const btnDel = $('btnAgingDeletePeriode');
        if (!sel) return;

        sel.innerHTML = '<option value="ALL">Semua Periode</option>';
        periods.forEach((p) => {
            const opt = document.createElement('option');
            opt.value = p.periode;
            opt.textContent = `${p.periode} (${fmtInt(p.total_rows)} unit)`;
            sel.appendChild(opt);
        });

        if (activePeriode && (activePeriode === 'ALL' || periods.some((p) => p.periode === activePeriode))) {
            sel.value = activePeriode;
            agingState.filters.periode = activePeriode;
        } else {
            sel.value = 'ALL';
            agingState.filters.periode = 'ALL';
        }

        if (btnDel) {
            const showDel = agingState.filters.periode !== 'ALL' && periods.length > 0;
            btnDel.classList.toggle('hidden', !showDel);
        }
    }

    function renderAgingBrands(brands) {
        const sel = $('agingFilterBrand');
        if (!sel) return;
        const cur = agingState.filters.brand;
        sel.innerHTML = '<option value="ALL">Semua Brand</option>';
        brands.forEach((b) => {
            const opt = document.createElement('option');
            opt.value = b;
            opt.textContent = b;
            sel.appendChild(opt);
        });
        sel.value = brands.includes(cur) ? cur : 'ALL';
        agingState.filters.brand = sel.value;
    }

    function renderAgingSalesDatalist(salesOptions) {
        const dl = $('agingSalesDatalist');
        if (!dl) return;
        dl.innerHTML = '';
        salesOptions.forEach((name) => {
            const opt = document.createElement('option');
            opt.value = name;
            dl.appendChild(opt);
        });
    }

    function renderAgingSummary(sum, activePeriode, periods) {
        const total = sum.total_unit || 0;
        const tersedia = sum.tersedia_unit || 0;
        const terjual = sum.terjual_unit || 0;
        const pctTerjual = total > 0 ? (terjual / total) * 100 : 0;

        $('agingKpiTotal').textContent = `${fmtInt(total)} Unit`;
        $('agingKpiPeriodeInfo').textContent =
            periods.length === 0
                ? 'Belum ada data — klik Upload Excel Laptop Aging'
                : activePeriode === 'ALL'
                ? `Gabungan ${periods.length} periode/sheet tersimpan`
                : `Periode aktif: ${activePeriode}`;

        $('agingKpiTersedia').textContent = `${fmtInt(tersedia)} Unit`;
        $('agingKpiNilaiTersedia').textContent = `Nilai Stok: ${fmtRpZero(sum.total_nilai_tersedia || 0)}`;

        $('agingKpiTerjual').textContent = `${fmtInt(terjual)} Unit`;
        $('agingKpiTerjualPct').textContent = `${fmtPct2(pctTerjual)} terjual dari filter aktif`;

        const prioritasUnit = sum.prioritas_unit || 0;
        $('agingKpiAvgUmur').textContent = `${fmtInt(sum.avg_umur_hari || 0)} Hari`;
        $('agingKpiMaxUmur').textContent = prioritasUnit > 0
            ? `Tertua: ${fmtInt(sum.max_umur_hari || 0)} Hari · ${fmtInt(prioritasUnit)} Aging Prioritas (>150 Hr)`
            : `Umur Tertua: ${fmtInt(sum.max_umur_hari || 0)} Hari`;

        // Kartu Best Sell Out Aging (1 nama sales dengan penjualan aging terbanyak)
        const best = sum.best_sell_out;
        const bestNameEl = $('agingKpiBestName');
        const bestSubEl = $('agingKpiBestSub');
        if (bestNameEl && bestSubEl) {
            if (best && best.nama_sales) {
                bestNameEl.textContent = best.nama_sales;
                bestNameEl.title = best.nama_sales;
                const nilaiPart = best.total_nilai > 0 ? ` · ${fmtRpZero(best.total_nilai)}` : '';
                bestSubEl.textContent = `${fmtInt(best.total_unit)} Unit Terjual${nilaiPart}`;
            } else {
                bestNameEl.textContent = '-';
                bestNameEl.title = '';
                bestSubEl.textContent = 'Belum ada penjualan aging';
            }
        }

        // Brand breakdown chips (klik untuk filter brand cepat)
        const chipsWrap = $('agingBrandSummaryChips');
        const breakdown = sum.brand_breakdown || [];
        if (!chipsWrap) return;

        if (breakdown.length === 0) {
            chipsWrap.innerHTML = '<span class="filter-chip-muted">Belum ada data laptop aging yang tampil</span>';
            return;
        }

        chipsWrap.innerHTML = breakdown
            .map((b) => {
                const activeCls = agingState.filters.brand === b.brand ? ' aging-brand-chip-active' : '';
                return `<button type="button" class="filter-chip aging-brand-chip${activeCls}" data-aging-brand="${esc(b.brand)}" title="Klik untuk filter brand ${esc(b.brand)}">${esc(b.brand)}: <strong>${fmtInt(b.total)}</strong></button>`;
            })
            .join('');

        chipsWrap.querySelectorAll('[data-aging-brand]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const picked = btn.getAttribute('data-aging-brand');
                agingState.filters.brand = agingState.filters.brand === picked ? 'ALL' : picked;
                agingState.table.page = 1;
                loadAgingData();
            });
        });
    }

    function getUmurBadgeClass(days) {
        if (days > 150) return 'badge-aging-red';
        if (days >= 120) return 'badge-aging-orange';
        return 'badge-h1';
    }

    function renderAgingTable(rows, pg) {
        const tbody = $('agingTableBody');
        const info = $('agingTableCountInfo');
        if (!tbody) return;

        if (info) {
            const perLabel =
                agingState.activePeriode && agingState.activePeriode !== 'ALL'
                    ? `Periode ${agingState.activePeriode}`
                    : 'Semua Periode';
            info.textContent = `${perLabel} · Total ${fmtInt(pg.total_rows || 0)} unit (terpisah dari data penjualan utama)`;
        }

        if (!rows || rows.length === 0) {
            tbody.innerHTML =
                '<tr><td colspan="8" class="empty-cell">Belum ada data Laptop Aging pada filter ini. Klik <strong>Upload Excel Laptop Aging</strong> untuk mengunggah data.</td></tr>';
            return;
        }

        const showPeriodeBadge = agingState.activePeriode === 'ALL';
        const offset =
            pg.per_page === 'ALL' ? 0 : ((pg.page || 1) - 1) * (Number(pg.per_page) || 25);

        tbody.innerHTML = rows
            .map((r, i) => {
                const noDisplay = r.no_urut !== null && r.no_urut !== undefined ? r.no_urut : offset + i + 1;
                const umurCls = getUmurBadgeClass(r.umur_hari);
                const isPrioritas = Boolean(r.is_prioritas) || Number(r.umur_hari) >= 150;
                const prioritasBadge = isPrioritas
                    ? ' <span class="badge-aging-prioritas" title="Umur SN >= 150 hari — Aging Prioritas"><span class="aging-prioritas-dot"></span>Aging Prioritas</span>'
                    : '';
                const rowCls = r.is_sold
                    ? 'aging-row-sold'
                    : isPrioritas
                    ? 'aging-row-prioritas'
                    : '';
                const hargaH2 = Number(r.harga_h2 || r.harga || 0);
                const hargaH1 = Number(r.harga_h1 || 0);
                const hargaHd = Number(r.harga_hd || 0);
                const priceCellHtml = `
                    <span class="aging-price-trigger" tabindex="0" data-hd="${hargaHd}" data-h1="${hargaH1}" data-h2="${hargaH2}">
                        <strong>${fmtRp(hargaH2)}</strong>
                        ${hargaH2 > 0 ? '<span class="aging-price-tier-tag">H2</span>' : ''}
                    </span>
                `;
                const statusHtml = r.is_sold
                    ? `<button type="button" class="badge-h badge-h2 aging-status-clickable" data-aging-status-edit="${r.id}" title="Klik untuk ubah status / Sales / Tanggal Terjual">Terjual &#9998;</button>
                       <div class="aging-sold-meta">${esc(r.sales || '-')}${r.tanggal_terjual ? ' · ' + esc(fmtDateShort(r.tanggal_terjual)) : ''}</div>`
                    : `<button type="button" class="badge-h badge-aging-stock aging-status-clickable" data-aging-status-edit="${r.id}" title="Klik untuk tandai Terjual dan isi Sales & Tanggal Terjual">Stok Aging &#9998;</button>`;

                return `
                    <tr class="${rowCls}">
                        <td><strong>${esc(noDisplay)}</strong></td>
                        <td>
                            <div class="item-title">
                                ${esc(r.nama_barang)}${prioritasBadge}
                                ${showPeriodeBadge ? `<span class="badge-bonus">${esc(r.periode)}</span>` : ''}
                            </div>
                            ${r.spesifikasi ? `<div class="aging-spec-text" title="${esc(r.spesifikasi)}">${esc(r.spesifikasi)}</div>` : `<div class="item-meta">${esc(r.kategori || 'Laptop')}</div>`}
                        </td>
                        <td>
                            <span class="aging-brand-pill">${esc(r.brand || '-')}</span>
                        </td>
                        <td>
                            ${r.sn ? `<code class="aging-sn-code">${esc(r.sn)}</code>` : '<span class="item-meta">-</span>'}
                        </td>
                        <td class="text-right num-acct">
                            <span class="badge-h ${umurCls}">${fmtInt(r.umur_hari)} Hari</span>
                            ${r.tanggal_masuk ? `<div class="item-meta">Masuk: ${esc(fmtDateShort(r.tanggal_masuk))}</div>` : ''}
                        </td>
                        <td class="text-right num-acct">
                            ${priceCellHtml}
                        </td>
                        <td>${statusHtml}</td>
                        <td class="text-center">
                            <div class="action-group">
                                <button type="button" class="btn-icon" data-aging-edit="${r.id}" title="Edit Unit / Tandai Terjual">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                </button>
                                <button type="button" class="btn-icon btn-danger" data-aging-del="${r.id}" title="Hapus Unit">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join('');

        bindAgingPriceTooltips(tbody);

        tbody.querySelectorAll('[data-aging-status-edit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-aging-status-edit'));
                const row = agingState.lastRows.find((x) => x.id === id);
                if (row) openEditRowModal(row, { quickToggleToSold: !row.is_sold });
            });
        });

        tbody.querySelectorAll('[data-aging-edit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-aging-edit'));
                const row = agingState.lastRows.find((x) => x.id === id);
                if (row) openEditRowModal(row, { quickToggleToSold: false });
            });
        });

        tbody.querySelectorAll('[data-aging-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-aging-del'));
                const row = agingState.lastRows.find((x) => x.id === id);
                if (row) handleDeleteAgingRow(row);
            });
        });
    }

    function renderAgingPagination(pg) {
        const info = $('agingPaginationInfo');
        const ctrl = $('agingPaginationControls');
        if (!info || !ctrl) return;

        const totalRows = pg.total_rows || 0;
        const page = pg.page || 1;
        const totalPages = pg.total_pages || 1;

        if (totalRows === 0) {
            info.textContent = 'Menampilkan 0 unit';
            ctrl.innerHTML = '';
            return;
        }

        if (pg.per_page === 'ALL') {
            info.textContent = `Menampilkan semua ${fmtInt(totalRows)} unit`;
            ctrl.innerHTML = '';
            return;
        }

        const perPage = Number(pg.per_page) || 25;
        const start = (page - 1) * perPage + 1;
        const end = Math.min(page * perPage, totalRows);
        info.textContent = `Menampilkan ${fmtInt(start)}–${fmtInt(end)} dari ${fmtInt(totalRows)} unit (Hal ${page}/${totalPages})`;

        const btns = [];
        btns.push(`<button type="button" class="page-btn" data-apage="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&laquo;</button>`);
        const startP = Math.max(1, page - 2);
        const endP = Math.min(totalPages, page + 2);
        for (let p = startP; p <= endP; p++) {
            btns.push(`<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-apage="${p}">${p}</button>`);
        }
        btns.push(`<button type="button" class="page-btn" data-apage="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&raquo;</button>`);
        ctrl.innerHTML = btns.join('');

        ctrl.querySelectorAll('[data-apage]').forEach((b) => {
            b.addEventListener('click', () => {
                const target = Number(b.getAttribute('data-apage'));
                if (target >= 1 && target <= totalPages && target !== page) {
                    agingState.table.page = target;
                    loadAgingData();
                }
            });
        });
    }

    function updateAgingSortIcons() {
        document.querySelectorAll('#agingTable th[data-aging-sort]').forEach((th) => {
            th.classList.remove('sort-asc', 'sort-desc');
            const col = th.getAttribute('data-aging-sort');
            if (col === agingState.table.sort_by) {
                th.classList.add(agingState.table.sort_dir === 'ASC' ? 'sort-asc' : 'sort-desc');
            }
        });
    }

    function renderAgingLogs(logs) {
        const tbody = $('agingLogsBody');
        const badge = $('agingLogsCount');
        if (badge) badge.textContent = `${logs.length} riwayat`;
        if (!tbody) return;
        if (!logs || logs.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="empty-cell">Belum ada riwayat upload Laptop Aging.</td></tr>';
            return;
        }
        tbody.innerHTML = logs
            .map(
                (l) => `
                <tr>
                    <td class="num-acct">${esc(l.created_at)}</td>
                    <td><strong>${esc(l.filename)}</strong></td>
                    <td>${esc(l.periode)}</td>
                    <td class="text-right num-acct">${fmtInt(l.rows_replaced)}</td>
                    <td class="text-right num-acct"><strong>${fmtInt(l.rows_inserted)}</strong></td>
                </tr>`
            )
            .join('');
    }

    // =========================================================================
    // Upload & Parser Excel Khusus List Laptop Aging
    // =========================================================================

    function resetAgingImportModal() {
        agingState.upload = { filename: '', sheets: [], selectedKey: '__ALL__' };
        if ($('agingFileInput')) $('agingFileInput').value = '';
        if ($('agingDropzoneName')) {
            $('agingDropzoneName').textContent = 'Klik atau tarik file Excel Laptop Aging (.xlsx / .xls / .csv) ke sini';
        }
        if ($('agingDropzoneMeta')) {
            $('agingDropzoneMeta').textContent = 'Mendukung multi-sheet bulanan (misal Oktober 2026, November 2026, Desember 2026)';
        }
        if ($('agingSheetSelectorWrap')) $('agingSheetSelectorWrap').classList.add('hidden');
        if ($('agingPreviewPanel')) $('agingPreviewPanel').classList.add('hidden');
        if ($('btnSubmitAgingImport')) $('btnSubmitAgingImport').disabled = true;
    }

    function openAgingImportModal() {
        resetAgingImportModal();
        openAgingModal('agingImportModal');
    }

    function normalizeHeader(h) {
        return String(h ?? '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, ' ')
            .trim();
    }

    function detectAgingColumns(headerRow) {
        const map = {
            no_urut: -1,
            nama_barang: -1,
            kategori: -1,
            brand: -1,
            sn: -1,
            tanggal_masuk: -1,
            umur_sn: -1,
            spesifikasi: -1,
            sales: -1,
            tanggal_terjual: -1,
            harga: -1,
        };

        headerRow.forEach((cell, idx) => {
            const h = normalizeHeader(cell);
            if (!h) return;

            if (map.no_urut === -1 && (h === 'no' || h === 'nomor' || h === 'no urut')) {
                map.no_urut = idx;
            } else if (map.nama_barang === -1 && (h.includes('nama barang') || h.includes('nama produk') || h === 'barang' || h === 'tipe' || h === 'model')) {
                map.nama_barang = idx;
            } else if (map.kategori === -1 && (h === 'kategori' || h === 'category' || h === 'kelompok')) {
                map.kategori = idx;
            } else if (map.brand === -1 && (h === 'brand' || h === 'merk' || h === 'merek')) {
                map.brand = idx;
            } else if (map.sn === -1 && (h === 'sn' || h === 'serial number' || h === 'no sn' || h === 'serial')) {
                map.sn = idx;
            } else if (map.tanggal_masuk === -1 && (h.includes('tanggal masuk') || h.includes('tgl masuk') || h === 'date in')) {
                map.tanggal_masuk = idx;
            } else if (map.umur_sn === -1 && (h.includes('umur') || h.includes('aging') || h.includes('lama stok') || h.includes('lama di gudang') || h.includes('lama gudang') || h.includes('lama di toko'))) {
                map.umur_sn = idx;
            } else if (map.spesifikasi === -1 && (h.includes('spesifikasi') || h === 'spek' || h.includes('spec'))) {
                map.spesifikasi = idx;
            } else if (map.sales === -1 && (h === 'sales' || h === 'nama sales' || h === 'promotor')) {
                map.sales = idx;
            } else if (map.tanggal_terjual === -1 && (h.includes('tanggal terjual') || h.includes('tgl terjual') || h.includes('tgl jual') || h.includes('sold'))) {
                map.tanggal_terjual = idx;
            } else if (map.harga === -1 && (h === 'harga' || h === 'price' || h === 'hrg' || h === 'harga jual')) {
                map.harga = idx;
            }
        });

        return map;
    }

    function parseAgingSheet(ws, sheetName) {
        const matrix = XLSX.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '' });
        if (!matrix || matrix.length < 2) return [];

        // Cari baris header dalam 10 baris pertama
        let headerIdx = -1;
        let colMap = null;
        const maxScan = Math.min(10, matrix.length);
        for (let i = 0; i < maxScan; i++) {
            const candidate = detectAgingColumns(matrix[i] || []);
            const hasCore =
                candidate.nama_barang !== -1 &&
                (candidate.brand !== -1 || candidate.sn !== -1 || candidate.umur_sn !== -1);
            if (hasCore) {
                headerIdx = i;
                colMap = candidate;
                break;
            }
        }

        if (headerIdx === -1 || !colMap) return [];

        const cellVal = (row, idx) => (idx >= 0 && idx < row.length ? String(row[idx] ?? '').trim() : '');
        const rows = [];

        for (let r = headerIdx + 1; r < matrix.length; r++) {
            const row = matrix[r] || [];
            const namaBarang = cellVal(row, colMap.nama_barang);
            if (!namaBarang) continue;

            const upperNama = namaBarang.toUpperCase();
            if (['BRAND/MERK', 'BRAND', 'TOTAL', 'GRAND TOTAL', 'NAMA BARANG'].includes(upperNama)) {
                continue;
            }

            const noUrutRaw = cellVal(row, colMap.no_urut);
            const brand = cellVal(row, colMap.brand);
            const sn = cellVal(row, colMap.sn);
            const umurSn = cellVal(row, colMap.umur_sn);
            const tglMasuk = cellVal(row, colMap.tanggal_masuk);
            const spesifikasi = cellVal(row, colMap.spesifikasi);
            const kategori = cellVal(row, colMap.kategori);
            const sales = cellVal(row, colMap.sales);
            const tglTerjual = cellVal(row, colMap.tanggal_terjual);
            const harga = cellVal(row, colMap.harga);

            // Lewati baris rekap bawah (contoh: No kosong, Brand kosong, SN kosong, Umur SN kosong)
            if (!noUrutRaw && !brand && !sn && !umurSn && !tglMasuk) {
                continue;
            }

            rows.push({
                no_urut: /^\d+$/.test(noUrutRaw) ? Number(noUrutRaw) : null,
                nama_barang: namaBarang,
                kategori: kategori || 'Laptop',
                brand: brand.toUpperCase(),
                sn,
                tanggal_masuk: tglMasuk,
                umur_sn: umurSn,
                spesifikasi,
                sales,
                tanggal_terjual: tglTerjual,
                harga,
            });
        }

        return rows;
    }

    function handleAgingFileSelected(file) {
        if (!file) return;
        if (typeof XLSX === 'undefined') {
            toast('Library pembaca Excel (SheetJS) belum siap. Pastikan koneksi internet aktif.', 'error');
            return;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            try {
                const wb = XLSX.read(new Uint8Array(e.target.result), { type: 'array' });
                const parsedSheets = [];
                wb.SheetNames.forEach((name) => {
                    const ws = wb.Sheets[name];
                    const rows = parseAgingSheet(ws, name);
                    if (rows.length > 0) {
                        parsedSheets.push({ periode: name.trim(), rows });
                    }
                });

                if (parsedSheets.length === 0) {
                    toast(
                        'Format kolom Laptop Aging tidak ditemukan (minimal butuh kolom Nama Barang + Brand/SN/Umur SN).',
                        'error'
                    );
                    resetAgingImportModal();
                    return;
                }

                agingState.upload.filename = file.name;
                agingState.upload.sheets = parsedSheets;

                $('agingDropzoneName').textContent = file.name;
                const totalAll = parsedSheets.reduce((acc, s) => acc + s.rows.length, 0);
                $('agingDropzoneMeta').textContent = `Terbaca ${parsedSheets.length} sheet valid · Total ${fmtInt(totalAll)} unit laptop aging`;

                const sel = $('agingSheetSelect');
                sel.innerHTML = '';
                if (parsedSheets.length > 1) {
                    const allOpt = document.createElement('option');
                    allOpt.value = '__ALL__';
                    allOpt.textContent = `Semua Sheet sekaligus (${parsedSheets.length} sheet · ${fmtInt(totalAll)} unit)`;
                    sel.appendChild(allOpt);
                }
                parsedSheets.forEach((s, idx) => {
                    const opt = document.createElement('option');
                    opt.value = String(idx);
                    opt.textContent = `${s.periode} (${fmtInt(s.rows.length)} unit)`;
                    sel.appendChild(opt);
                });

                agingState.upload.selectedKey = parsedSheets.length > 1 ? '__ALL__' : '0';
                sel.value = agingState.upload.selectedKey;
                $('agingSheetSelectorWrap').classList.remove('hidden');

                renderAgingUploadPreview();
            } catch (err) {
                toast('Gagal membaca file Excel: ' + err.message, 'error');
                resetAgingImportModal();
            }
        };
        reader.readAsArrayBuffer(file);
    }

    function getSelectedUploadSheets() {
        const key = agingState.upload.selectedKey;
        if (key === '__ALL__') return agingState.upload.sheets;
        const idx = Number(key);
        return agingState.upload.sheets[idx] ? [agingState.upload.sheets[idx]] : [];
    }

    function renderAgingUploadPreview() {
        const selected = getSelectedUploadSheets();
        const panel = $('agingPreviewPanel');
        const submitBtn = $('btnSubmitAgingImport');
        const statusEl = $('agingParseStatus');

        if (!selected.length) {
            panel.classList.add('hidden');
            submitBtn.disabled = true;
            return;
        }

        let totalUnits = 0;
        let soldUnits = 0;
        const brandSet = new Set();
        const samples = [];

        selected.forEach((s) => {
            s.rows.forEach((r) => {
                totalUnits++;
                if (r.sales || r.tanggal_terjual) soldUnits++;
                if (r.brand) brandSet.add(r.brand);
                if (samples.length < 8) {
                    samples.push({ periode: s.periode, ...r });
                }
            });
        });

        const availUnits = totalUnits - soldUnits;
        if (statusEl) {
            statusEl.textContent = `Siap di-upload: ${selected.length} sheet (${fmtInt(totalUnits)} unit)`;
        }

        $('agingPreviewBadge').textContent = selected.map((s) => s.periode).join(' · ');
        $('agingPreviewStats').innerHTML = `
            <div class="sync-stat-box">
                <div class="sync-stat-label">Total Unit Terbaca</div>
                <div class="sync-stat-value">${fmtInt(totalUnits)}</div>
                <div class="sync-stat-sub">${selected.length} sheet dipilih</div>
            </div>
            <div class="sync-stat-box">
                <div class="sync-stat-label">Stok Belum Terjual</div>
                <div class="sync-stat-value">${fmtInt(availUnits)}</div>
                <div class="sync-stat-sub">Unit aktif aging</div>
            </div>
            <div class="sync-stat-box">
                <div class="sync-stat-label">Sudah Terjual</div>
                <div class="sync-stat-value">${fmtInt(soldUnits)}</div>
                <div class="sync-stat-sub">Ada Sales / Tgl Terjual</div>
            </div>
            <div class="sync-stat-box">
                <div class="sync-stat-label">Jumlah Brand</div>
                <div class="sync-stat-value">${fmtInt(brandSet.size)}</div>
                <div class="sync-stat-sub">${esc(Array.from(brandSet).slice(0, 4).join(', '))}</div>
            </div>
        `;

        $('agingPreviewSampleBody').innerHTML = samples
            .map(
                (r) => `
                <tr>
                    <td>${esc(r.periode)}</td>
                    <td><strong>${esc(r.nama_barang)}</strong></td>
                    <td>${esc(r.brand || '-')}</td>
                    <td><code>${esc(r.sn || '-')}</code></td>
                    <td class="text-right">${esc(r.umur_sn || '-')}</td>
                    <td class="text-right">${esc(r.harga || '-')}</td>
                    <td>${esc(r.sales || '-')}${r.tanggal_terjual ? ' (' + esc(r.tanggal_terjual) + ')' : ''}</td>
                </tr>`
            )
            .join('');

        panel.classList.remove('hidden');
        submitBtn.disabled = false;
    }

    async function handleAgingImportSubmit(e) {
        e.preventDefault();
        const selected = getSelectedUploadSheets();
        if (!selected.length) {
            toast('Pilih file Excel Laptop Aging terlebih dahulu.', 'error');
            return;
        }

        const modeEl = document.querySelector('#agingImportForm input[name="aging_sync_mode"]:checked');
        const mode = modeEl ? modeEl.value : 'replace_periode';

        if (mode === 'replace_all') {
            const ok = confirm(
                'Yakin ingin mengganti SELURUH data di tabel List Laptop Aging dengan file ini? (Data penjualan utama tidak terpengaruh.)'
            );
            if (!ok) return;
        }

        const btn = $('btnSubmitAgingImport');
        const oldTxt = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Menyimpan Data Aging...';

        try {
            const res = await apiFetch(`${API_AGING}?action=sync_excel`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    filename: agingState.upload.filename,
                    mode,
                    sheets: selected,
                }),
            });

            toast(res.message || 'Data Laptop Aging berhasil diperbarui.', 'success');
            closeAgingModal('agingImportModal');

            // Tampilkan periode terbaru dari hasil upload
            if (res.latest_periode) {
                agingState.filters.periode = res.latest_periode;
            }
            agingState.filters.brand = 'ALL';
            agingState.filters.status = 'ALL';
            agingState.filters.search = '';
            if ($('agingFilterSearch')) $('agingFilterSearch').value = '';
            if ($('agingFilterStatus')) $('agingFilterStatus').value = 'ALL';
            agingState.table.page = 1;

            await loadAgingData();
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = oldTxt;
        }
    }

    // =========================================================================
    // Edit Cepat & Hapus Unit / Periode Laptop Aging
    // =========================================================================

    function getTodayIso() {
        const d = new Date();
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function syncEditStatusFields(status, { autoFillToday = false } = {}) {
        const isSold = status === 'sold';
        const salesEl = $('agEditSales');
        const tglEl = $('agEditTglTerjual');
        const wrap = $('agEditSoldFields');
        const reqSales = $('agSalesReq');
        const reqTgl = $('agTglReq');
        const hint = $('agStatusHint');

        if (salesEl) {
            salesEl.disabled = !isSold;
            salesEl.required = isSold;
        }
        if (tglEl) {
            tglEl.disabled = !isSold;
            tglEl.required = isSold;
            if (isSold && autoFillToday && !tglEl.value) {
                tglEl.value = getTodayIso();
            }
        }
        if (wrap) wrap.classList.toggle('aging-sold-fields-disabled', !isSold);
        if (reqSales) reqSales.classList.toggle('hidden', !isSold);
        if (reqTgl) reqTgl.classList.toggle('hidden', !isSold);
        if (hint) {
            hint.innerHTML = isSold
                ? 'Isi <strong>Nama Sales</strong> dan <strong>Tanggal Terjual</strong> untuk menandai unit ini sebagai <strong>Terjual</strong>.'
                : 'Jika dipilih <strong>Stok Aging</strong>, data Sales &amp; Tanggal Terjual akan dikosongkan otomatis saat disimpan.';
        }
    }

    function openEditRowModal(row, { quickToggleToSold = false } = {}) {
        $('agEditId').value = row.id;
        $('agEditNama').value = row.nama_barang || '';
        $('agEditBrand').value = row.brand || '';
        $('agEditKategori').value = row.kategori || 'Laptop';
        $('agEditUmur').value = row.umur_hari || 0;
        $('agEditSn').value = row.sn || '';
        $('agEditHarga').value = row.harga > 0 ? Math.round(row.harga) : '';
        $('agEditTglMasuk').value = row.tanggal_masuk || '';
        $('agEditSales').value = row.sales || '';
        $('agEditTglTerjual').value = row.tanggal_terjual || '';
        $('agEditSpek').value = row.spesifikasi || '';

        const initialStatus = quickToggleToSold ? 'sold' : (row.is_sold ? 'sold' : 'available');
        const radioAvailable = $('agStatusAvailable');
        const radioSold = $('agStatusSold');
        if (radioAvailable) radioAvailable.checked = initialStatus === 'available';
        if (radioSold) radioSold.checked = initialStatus === 'sold';

        syncEditStatusFields(initialStatus, { autoFillToday: quickToggleToSold || initialStatus === 'sold' });
        openAgingModal('agingEditModal');

        if (quickToggleToSold && $('agEditSales')) {
            setTimeout(() => $('agEditSales').focus(), 60);
        }
    }

    async function handleAgingEditSubmit(e) {
        e.preventDefault();
        const statusChecked = document.querySelector('#agingEditForm input[name="ag_edit_status"]:checked');
        const status = statusChecked ? statusChecked.value : 'available';
        const salesVal = status === 'sold' ? $('agEditSales').value.trim() : '';
        const tglTerjualVal = status === 'sold' ? ($('agEditTglTerjual').value || null) : null;

        if (status === 'sold' && !salesVal) {
            toast('Nama Sales wajib diisi jika status diubah menjadi Terjual.', 'error');
            $('agEditSales').focus();
            return;
        }
        if (status === 'sold' && !tglTerjualVal) {
            toast('Tanggal Terjual wajib diisi jika status diubah menjadi Terjual.', 'error');
            $('agEditTglTerjual').focus();
            return;
        }

        const btn = $('btnSaveAgingEdit');
        btn.disabled = true;
        try {
            const res = await apiFetch(`${API_AGING}?action=update_row`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: Number($('agEditId').value),
                    status,
                    nama_barang: $('agEditNama').value.trim(),
                    brand: $('agEditBrand').value.trim(),
                    kategori: $('agEditKategori').value.trim(),
                    umur_hari: Number($('agEditUmur').value) || 0,
                    sn: $('agEditSn').value.trim(),
                    harga: Number($('agEditHarga').value) || 0,
                    tanggal_masuk: $('agEditTglMasuk').value || null,
                    sales: salesVal,
                    tanggal_terjual: tglTerjualVal,
                    spesifikasi: $('agEditSpek').value.trim(),
                }),
            });
            toast(res.message, 'success');
            closeAgingModal('agingEditModal');
            await loadAgingData();
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    }

    async function handleDeleteAgingRow(row) {
        const ok = confirm(`Hapus unit "${row.nama_barang}" (SN: ${row.sn || '-'}) dari List Laptop Aging?`);
        if (!ok) return;
        try {
            const res = await apiFetch(`${API_AGING}?action=delete_row`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: row.id }),
            });
            toast(res.message, 'success');
            await loadAgingData();
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    async function handleDeleteAgingPeriode() {
        const per = agingState.filters.periode;
        if (!per || per === 'ALL') return;
        const ok = confirm(`Hapus seluruh data List Laptop Aging pada periode "${per}"?`);
        if (!ok) return;
        try {
            const res = await apiFetch(`${API_AGING}?action=delete_periode`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ periode: per }),
            });
            toast(res.message, 'success');
            agingState.filters.periode = 'LATEST';
            agingState.table.page = 1;
            await loadAgingData();
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    // =========================================================================
    // Event Wiring
    // =========================================================================

    document.addEventListener('DOMContentLoaded', () => {
        // Intercept sidebar nav links untuk switch antara Dashboard Utama <-> List Laptop Aging
        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'laptop-aging') {
                    e.preventDefault();
                    const prView = $('viewPreviewReports');
                    if (prView) prView.classList.add('hidden');
                    const lsiView = $('viewPenjualanLsi');
                    if (lsiView) lsiView.classList.add('hidden');
                    const targetView = $('viewTargetSales');
                    if (targetView) targetView.classList.add('hidden');
                    const plView = $('viewPriceList');
                    if (plView) plView.classList.add('hidden');
                    const clView = $('viewConvertionLeads');
                    if (clView) clView.classList.add('hidden');
                    const grView = $('viewRekapGoogleReview');
                    if (grView) grView.classList.add('hidden');
                    const plAct = $('topbarPriceListActions');
                    if (plAct) plAct.classList.add('hidden');
                    setAgingView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#laptop-aging');
                    }
                } else if (sec === 'preview-report-sales' || sec === 'penjualan-lsi' || sec === 'target-sales' || sec === 'price-list' || sec === 'convertion-leads' || sec === 'rekap-google-review') {
                    // Ditangani oleh view handler masing-masing — cukup sembunyikan tampilan aging tanpa membuka mainView
                    agingState.activeView = false;
                    const agingView = $('viewLaptopAging');
                    const agingAct = $('topbarAgingActions');
                    if (agingView) agingView.classList.add('hidden');
                    if (agingAct) agingAct.classList.add('hidden');
                } else {
                    const wasAging = agingState.activeView;
                    setAgingView(false);
                    if (wasAging) {
                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) {
                                setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                            }
                        }
                    }
                }
            });
        });

        // Tombol buka modal upload khusus Laptop Aging (topbar & card header)
        ['btnTopAgingImport', 'btnCardAgingImport'].forEach((id) => {
            const btn = $(id);
            if (btn) btn.addEventListener('click', openAgingImportModal);
        });

        // Filter Laptop Aging
        const onAgingFilter = () => {
            agingState.filters.periode = $('agingFilterPeriode').value;
            agingState.filters.brand = $('agingFilterBrand').value;
            agingState.filters.status = $('agingFilterStatus').value;
            agingState.table.page = 1;
            loadAgingData();
        };

        ['agingFilterPeriode', 'agingFilterBrand', 'agingFilterStatus'].forEach((id) => {
            const el = $(id);
            if (el) el.addEventListener('change', onAgingFilter);
        });

        let agingSearchTimer = null;
        const searchEl = $('agingFilterSearch');
        if (searchEl) {
            searchEl.addEventListener('input', (e) => {
                clearTimeout(agingSearchTimer);
                agingSearchTimer = setTimeout(() => {
                    agingState.filters.search = e.target.value.trim();
                    agingState.table.page = 1;
                    loadAgingData();
                }, 260);
            });
        }

        const btnReset = $('btnAgingResetFilter');
        if (btnReset) {
            btnReset.addEventListener('click', () => {
                agingState.filters.brand = 'ALL';
                agingState.filters.status = 'ALL';
                agingState.filters.search = '';
                if ($('agingFilterBrand')) $('agingFilterBrand').value = 'ALL';
                if ($('agingFilterStatus')) $('agingFilterStatus').value = 'ALL';
                if ($('agingFilterSearch')) $('agingFilterSearch').value = '';
                agingState.table.page = 1;
                loadAgingData();
            });
        }

        const perPageEl = $('agingPerPage');
        if (perPageEl) {
            perPageEl.addEventListener('change', (e) => {
                agingState.table.per_page = e.target.value;
                agingState.table.page = 1;
                loadAgingData();
            });
        }

        const btnDelPer = $('btnAgingDeletePeriode');
        if (btnDelPer) btnDelPer.addEventListener('click', handleDeleteAgingPeriode);

        // Sortable headers
        document.querySelectorAll('#agingTable th[data-aging-sort]').forEach((th) => {
            th.addEventListener('click', () => {
                const col = th.getAttribute('data-aging-sort');
                if (agingState.table.sort_by === col) {
                    agingState.table.sort_dir = agingState.table.sort_dir === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    agingState.table.sort_by = col;
                    agingState.table.sort_dir = col === 'nama_barang' || col === 'brand' || col === 'no_urut' ? 'ASC' : 'DESC';
                }
                agingState.table.page = 1;
                loadAgingData();
            });
        });

        // Dropzone khusus Excel Laptop Aging
        const dz = $('agingDropzone');
        const fi = $('agingFileInput');
        const pick = $('btnPickAgingExcel');
        if (dz && fi && pick) {
            pick.addEventListener('click', (e) => {
                e.stopPropagation();
                fi.click();
            });
            dz.addEventListener('click', () => fi.click());
            dz.addEventListener('dragover', (e) => {
                e.preventDefault();
                dz.classList.add('drag-over');
            });
            dz.addEventListener('dragleave', () => dz.classList.remove('drag-over'));
            dz.addEventListener('drop', (e) => {
                e.preventDefault();
                dz.classList.remove('drag-over');
                if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    handleAgingFileSelected(e.dataTransfer.files[0]);
                }
            });
            fi.addEventListener('change', (e) => {
                if (e.target.files && e.target.files.length > 0) {
                    handleAgingFileSelected(e.target.files[0]);
                }
            });
        }

        const sheetSel = $('agingSheetSelect');
        if (sheetSel) {
            sheetSel.addEventListener('change', (e) => {
                agingState.upload.selectedKey = e.target.value;
                renderAgingUploadPreview();
            });
        }

        const importForm = $('agingImportForm');
        if (importForm) importForm.addEventListener('submit', handleAgingImportSubmit);

        const editForm = $('agingEditForm');
        if (editForm) {
            editForm.addEventListener('submit', handleAgingEditSubmit);
            editForm.querySelectorAll('input[name="ag_edit_status"]').forEach((radio) => {
                radio.addEventListener('change', (e) => {
                    syncEditStatusFields(e.target.value, { autoFillToday: e.target.value === 'sold' });
                    if (e.target.value === 'sold' && $('agEditSales')) {
                        $('agEditSales').focus();
                    }
                });
            });
        }

        const btnSyncSn = $('btnAgingSyncSn');
        if (btnSyncSn) {
            btnSyncSn.addEventListener('click', async () => {
                const origHtml = btnSyncSn.innerHTML;
                btnSyncSn.disabled = true;
                btnSyncSn.textContent = 'Menyinkronkan SN...';
                try {
                    const res = await fetch(`${API_AGING}?action=sync_sn`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({}),
                    });
                    const rawText = await res.text();
                    let data = null;
                    try {
                        data = rawText ? JSON.parse(rawText) : null;
                    } catch (_) {
                        throw new Error(`Respons server bukan JSON valid (HTTP ${res.status}).`);
                    }
                    if (!res.ok || !data || !data.success) {
                        throw new Error((data && data.message) || `Gagal menyinkronkan SN Laptop Aging (HTTP ${res.status}).`);
                    }
                    notify(data.message, 'success');
                    await loadAgingData();
                } catch (err) {
                    notify(err.message, 'error');
                } finally {
                    btnSyncSn.disabled = false;
                    btnSyncSn.innerHTML = origHtml;
                }
            });
        }

        // Jika langsung buka URL dengan hash #laptop-aging
        if (window.location.hash === '#laptop-aging') {
            const navAging = $('navLaptopAging');
            if (navAging) {
                document.querySelectorAll('.sidebar-nav a.nav-item').forEach((l) => l.classList.remove('active'));
                navAging.classList.add('active');
            }
            setAgingView(true);
        }
    });

    function getAgingPriceTooltipEl() {
        let el = document.getElementById('agingPriceHoverTooltip');
        if (!el) {
            el = document.createElement('div');
            el.id = 'agingPriceHoverTooltip';
            el.className = 'aging-price-tooltip hidden';
            document.body.appendChild(el);
        }
        return el;
    }

    function bindAgingPriceTooltips(container) {
        if (!container) return;
        const tip = getAgingPriceTooltipEl();
        const showTip = (trigger) => {
            const hd = Number(trigger.getAttribute('data-hd') || 0);
            const h1 = Number(trigger.getAttribute('data-h1') || 0);
            const h2 = Number(trigger.getAttribute('data-h2') || 0);
            tip.innerHTML = `
                <div class="aging-price-tooltip-title">Informasi Harga</div>
                <div class="aging-price-tooltip-row is-hd"><span class="apt-lbl">HD</span><span class="apt-val">${hd > 0 ? fmtRp(hd) : '-'}</span></div>
                <div class="aging-price-tooltip-row is-h1"><span class="apt-lbl">H1</span><span class="apt-val">${h1 > 0 ? fmtRp(h1) : '-'}</span></div>
                <div class="aging-price-tooltip-row is-h2"><span class="apt-lbl">H2</span><span class="apt-val">${h2 > 0 ? fmtRp(h2) : '-'}</span></div>
            `;
            tip.classList.remove('hidden');
            const rect = trigger.getBoundingClientRect();
            const tw = tip.offsetWidth || 210;
            const th = tip.offsetHeight || 110;
            let left = rect.right - tw;
            if (left < 10) left = 10;
            if (left + tw > window.innerWidth - 10) left = window.innerWidth - tw - 10;
            let top = rect.top - th - 8;
            if (top < 10) top = rect.bottom + 8;
            tip.style.left = `${Math.round(left)}px`;
            tip.style.top = `${Math.round(top)}px`;
        };
        const hideTip = () => tip.classList.add('hidden');

        container.querySelectorAll('.aging-price-trigger').forEach((el) => {
            el.addEventListener('mouseenter', () => showTip(el));
            el.addEventListener('focus', () => showTip(el));
            el.addEventListener('mouseleave', hideTip);
            el.addEventListener('blur', hideTip);
        });
    }
})();
