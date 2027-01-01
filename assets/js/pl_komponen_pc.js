/**
 * PL Komponen PC — KLA Computer Kediri
 * Menampilkan daftar harga khusus barang kategori Komponen PC dari Price List ERP.
 * Mendukung role Super Admin, CS (tampil HD/H1/H2), dan Sales (tampil H1/H2).
 */
(() => {
    const API_PL = 'api/price_list.php';
    const $ = (id) => document.getElementById(id);

    const state = {
        activeView: false,
        activeTab: 'list',
        includeMonitor: false,
        priceTier: 'h2',
        packagesData: null,
        savedMainSubtitle: '',
        canViewHd: false,
        isAdmin: false,
        filters: {
            kategori: 'ALL',
            brand: 'ALL',
            search: '',
        },
        page: 1,
        per_page: '50',
        kategoriOptions: [],
        brandOptions: [],
        rows: [],
        searchTimer: null,
    };

    const esc = (v) =>
        String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

    const fmtRp = (v) => {
        const n = Number(v) || 0;
        return n > 0 ? 'Rp ' + Math.round(n).toLocaleString('id-ID') : '-';
    };
    const fmtInt = (v) => Math.round(Number(v) || 0).toLocaleString('id-ID');

    const notify = (msg, type = 'success') => {
        if (typeof showToast === 'function') showToast(msg, type);
    };

    function renderPriceCell(price, coret, extraCls = '') {
        const main = `<strong class="${extraCls}">${fmtRp(price)}</strong>`;
        if (coret && Number(coret) > Number(price)) {
            return `<div class="pl-price-stack"><span class="pl-price-old">${fmtRp(coret)}</span>${main}</div>`;
        }
        return main;
    }

    function renderCategoryPills() {
        const wrap = $('plPcCatPills');
        if (!wrap) return;
        const cats = state.kategoriOptions || [];
        const pills = [
            `<button type="button" class="plpc-pill ${state.filters.kategori === 'ALL' ? 'active' : ''}" data-plpc-cat="ALL">Semua Komponen</button>`,
        ];
        cats.forEach((cat) => {
            const active = state.filters.kategori === cat ? 'active' : '';
            pills.push(`<button type="button" class="plpc-pill ${active}" data-plpc-cat="${esc(cat)}">${esc(cat)}</button>`);
        });
        wrap.innerHTML = pills.join('');
        wrap.querySelectorAll('[data-plpc-cat]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.filters.kategori = btn.getAttribute('data-plpc-cat') || 'ALL';
                const sel = $('plPcFilterKategori');
                if (sel) sel.value = state.filters.kategori;
                state.page = 1;
                loadPlKomponenPc();
            });
        });
    }

    function populateFilterSelects() {
        const kSel = $('plPcFilterKategori');
        if (kSel) {
            const cur = state.filters.kategori;
            kSel.innerHTML =
                '<option value="ALL">Semua Kategori Komponen PC</option>' +
                state.kategoriOptions.map((c) => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
            kSel.value = state.kategoriOptions.includes(cur) ? cur : 'ALL';
        }
        const bSel = $('plPcFilterBrand');
        if (bSel) {
            const curB = state.filters.brand;
            bSel.innerHTML =
                '<option value="ALL">Semua Brand</option>' +
                state.brandOptions.map((b) => `<option value="${esc(b)}">${esc(b)}</option>`).join('');
            bSel.value = state.brandOptions.includes(curB) ? curB : 'ALL';
        }
    }

    function renderTable(rows, pg) {
        const tbody = $('plPcTableBody');
        if (!tbody) return;
        const colSpan = state.canViewHd ? 8 : 7;

        if (!rows || rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${colSpan}" class="empty-cell">Tidak ada produk Komponen PC yang cocok dengan filter ini.</td></tr>`;
            return;
        }

        const offset = pg.per_page === 'ALL' ? 0 : ((pg.page || 1) - 1) * (Number(pg.per_page) || 50);

        tbody.innerHTML = rows
            .map((r, i) => {
                const no = offset + i + 1;
                const copyText = [r.nama_barang, r.spesifikasi].filter((x) => x && String(x).trim() !== '').join(' — ');
                const stokCls = Number(r.stok) > 0 ? 'badge-h2' : 'badge-under-hd';
                const hdCell = state.canViewHd
                    ? `<td class="text-right num-acct">${renderPriceCell(r.harga_hd, r.harga_hd_coret)}</td>`
                    : '';

                return `
                    <tr>
                        <td><strong>${no}</strong></td>
                        <td><span class="aging-brand-pill">${esc(r.kategori)}</span></td>
                        <td>${r.brand ? `<span class="pl-brand-tag">${esc(r.brand)}</span>` : '<span class="item-meta">-</span>'}</td>
                        <td>
                            <div class="pl-item-row">
                                <div class="pl-item-text">
                                    <div class="item-title">${esc(r.nama_barang)}</div>
                                    ${r.spesifikasi ? `<div class="aging-spec-text" title="${esc(r.spesifikasi)}">${esc(r.spesifikasi)}</div>` : ''}
                                </div>
                                <button type="button" class="pl-copy-btn" data-plpc-copy="${esc(copyText)}" title="Salin nama barang & spesifikasi">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                    <span>Salin</span>
                                </button>
                            </div>
                        </td>
                        <td class="text-right num-acct"><span class="badge-h ${stokCls}">${fmtInt(r.stok)}</span></td>
                        ${hdCell}
                        <td class="text-right num-acct">${renderPriceCell(r.harga_h1, r.harga_h1_coret)}</td>
                        <td class="text-right num-acct">${renderPriceCell(r.harga_h2, r.harga_h2_coret, 'pl-price-h2')}</td>
                    </tr>
                `;
            })
            .join('');

        tbody.querySelectorAll('[data-plpc-copy]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const txt = btn.getAttribute('data-plpc-copy') || '';
                if (!txt) return;
                try {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        await navigator.clipboard.writeText(txt);
                    } else {
                        const ta = document.createElement('textarea');
                        ta.value = txt;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        ta.remove();
                    }
                    const sp = btn.querySelector('span');
                    btn.classList.add('is-copied');
                    if (sp) sp.textContent = 'Tersalin';
                    setTimeout(() => {
                        btn.classList.remove('is-copied');
                        if (sp) sp.textContent = 'Salin';
                    }, 1500);
                } catch (_) {
                    notify('Gagal menyalin teks.', 'error');
                }
            });
        });
    }

    function renderPagination(pg) {
        const info = $('plPcPaginationInfo');
        const ctrl = $('plPcPaginationControls');
        const total = Number(pg.total || 0);
        const page = Number(pg.page || 1);
        const totalPages = Number(pg.total_pages || 1);

        if (info) {
            if (total === 0) info.textContent = 'Menampilkan 0 produk Komponen PC';
            else if (pg.per_page === 'ALL') info.textContent = `Menampilkan semua ${fmtInt(total)} produk Komponen PC`;
            else {
                const per = Number(pg.per_page) || 50;
                const start = (page - 1) * per + 1;
                const end = Math.min(total, page * per);
                info.textContent = `Menampilkan ${fmtInt(start)}–${fmtInt(end)} dari ${fmtInt(total)} produk Komponen PC`;
            }
        }
        if (!ctrl) return;
        if (pg.per_page === 'ALL' || totalPages <= 1) {
            ctrl.innerHTML = '';
            return;
        }

        const btns = [];
        btns.push(`<button type="button" class="page-btn" data-plpc-p="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&laquo;</button>`);
        const s = Math.max(1, page - 2);
        const e = Math.min(totalPages, page + 2);
        for (let p = s; p <= e; p++) {
            btns.push(`<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-plpc-p="${p}">${p}</button>`);
        }
        btns.push(`<button type="button" class="page-btn" data-plpc-p="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&raquo;</button>`);
        ctrl.innerHTML = btns.join('');
        ctrl.querySelectorAll('[data-plpc-p]').forEach((b) => {
            b.addEventListener('click', () => {
                const target = Number(b.getAttribute('data-plpc-p'));
                if (target >= 1 && target <= totalPages && target !== page) {
                    state.page = target;
                    loadPlKomponenPc();
                }
            });
        });
    }

    function switchTab(tab) {
        state.activeTab = tab === 'builder' ? 'builder' : 'list';
        const isBuilder = state.activeTab === 'builder';
        const pList = $('plPcPanelList');
        const pBuild = $('plPcPanelBuilder');
        const bList = $('btnPlPcTabList');
        const bBuild = $('btnPlPcTabBuilder');
        if (pList) pList.classList.toggle('hidden', isBuilder);
        if (pBuild) pBuild.classList.toggle('hidden', !isBuilder);
        if (bList) {
            bList.classList.toggle('active', !isBuilder);
            bList.setAttribute('aria-selected', !isBuilder ? 'true' : 'false');
        }
        if (bBuild) {
            bBuild.classList.toggle('active', isBuilder);
            bBuild.setAttribute('aria-selected', isBuilder ? 'true' : 'false');
        }
        if (isBuilder) {
            loadPcPackages();
        }
    }

    function renderStockStrip(summary) {
        const wrap = $('plPcStockStrip');
        if (!wrap || !summary) return;
        const labels = [
            ['cpu', 'CPU'],
            ['mobo', 'Motherboard'],
            ['ram', 'RAM'],
            ['storage', 'SSD / HDD'],
            ['vga', 'VGA'],
            ['psu', 'PSU'],
            ['casing', 'Casing'],
            ['monitor', 'Monitor'],
        ];
        wrap.innerHTML = labels
            .map(([key, label]) => {
                const cnt = Number(summary[key] || 0);
                const cls = cnt > 0 ? 'is-ready' : key === 'vga' || key === 'monitor' ? 'is-opt' : 'is-empty';
                return `<div class="plpc-stock-chip ${cls}"><span>${label}</span><strong>${fmtInt(cnt)} ready</strong></div>`;
            })
            .join('');
    }

    function getTierPrice(obj) {
        if (state.priceTier === 'hd' && state.canViewHd) {
            return Number(obj.harga_hd ?? obj.total_hd ?? 0);
        }
        if (state.priceTier === 'h1') {
            return Number(obj.harga_h1 ?? obj.total_h1 ?? 0);
        }
        return Number(obj.harga_h2 ?? obj.total_h2 ?? 0);
    }

    function buildWaOfferText(pkg) {
        const tierLabel = state.priceTier.toUpperCase();
        const slotName = {
            cpu: 'Processor',
            mobo: 'Motherboard',
            ram: 'RAM',
            storage: 'Storage',
            vga: 'VGA',
            psu: 'PSU',
            casing: 'Casing',
            monitor: 'Monitor',
        };
        const lines = [
            `*PENAWARAN PC RAKITAN — KLA COMPUTER KEDIRI*`,
            `*${pkg.label}* (${pkg.badge})`,
            `--------------------------------`,
        ];
        (pkg.components || []).forEach((c) => {
            const p = getTierPrice(c);
            lines.push(`• ${slotName[c.slot] || c.kategori}: ${c.nama_barang} (${fmtRp(p)})`);
        });
        lines.push(`--------------------------------`);
        lines.push(`*Total Harga (${tierLabel}): ${fmtRp(getTierPrice(pkg))}*`);
        lines.push(`Kompatibilitas: ${(pkg.compatibility_checks || []).join(' · ')}`);
        lines.push(`_Harga & stok mengikuti ketersediaan hari ini. Siap rakit & instalasi._`);
        return lines.join('\n');
    }

    function renderPcPackages() {
        const data = state.packagesData;
        const grid = $('plPcPackagesGrid');
        const alertBox = $('plPcMissingAlert');
        if (!grid || !data) return;

        renderStockStrip(data.stock_summary || {});

        const missing = Array.isArray(data.missing_slots) ? data.missing_slots : [];
        if (missing.length > 0) {
            if (alertBox) {
                alertBox.innerHTML = `<strong>Stok Belum Lengkap untuk Rakitan Penuh:</strong> Komponen berikut sedang kosong (<code>stok = 0</code>) di Price List ERP: <strong>${esc(missing.join(', '))}</strong>. Setelah stok di-sync ulang dari ERP, paket otomatis terbentuk.`;
                alertBox.classList.remove('hidden');
            }
            grid.innerHTML = '<div class="empty-cell">Belum bisa menyusun paket rakitan karena ada komponen inti yang stoknya kosong.</div>';
            return;
        }
        if (alertBox) alertBox.classList.add('hidden');

        const pkgs = Array.isArray(data.packages) ? data.packages : [];
        if (pkgs.length === 0) {
            grid.innerHTML = '<div class="empty-cell">Belum ada kombinasi komponen PC kompatibel yang siap dirakit dari stok saat ini.</div>';
            return;
        }

        const slotTitle = {
            cpu: 'CPU',
            mobo: 'Mobo',
            ram: 'RAM',
            storage: 'Storage',
            vga: 'VGA',
            psu: 'PSU',
            casing: 'Casing',
            monitor: 'Monitor',
        };

        grid.innerHTML = pkgs
            .map((pkg, idx) => {
                const total = getTierPrice(pkg);
                const compatBadge = pkg.is_compatible
                    ? '<span class="badge-h badge-h2">✓ Kompatibel</span>'
                    : '<span class="badge-h badge-hd">Cek Manual</span>';
                const compsHtml = (pkg.components || [])
                    .map(
                        (c) => `
                        <li class="plpc-comp-row">
                            <span class="plpc-comp-slot">${esc(slotTitle[c.slot] || c.slot)}</span>
                            <div class="plpc-comp-main">
                                <div class="plpc-comp-name">${esc(c.nama_barang)}</div>
                                <div class="plpc-comp-meta">Stok: ${fmtInt(c.stok)} · ${esc(c.brand || '-')}</div>
                            </div>
                            <strong class="plpc-comp-price">${fmtRp(getTierPrice(c))}</strong>
                        </li>`
                    )
                    .join('');
                const checksHtml = (pkg.compatibility_checks || [])
                    .map((chk) => `<span class="plpc-chk-pill">${esc(chk)}</span>`)
                    .join('');

                return `
                    <article class="plpc-pkg-card">
                        <div class="plpc-pkg-head">
                            <div>
                                <div class="plpc-pkg-badges">
                                    <span class="plpc-tier-badge">${esc(pkg.badge)}</span>
                                    ${compatBadge}
                                </div>
                                <h4 class="plpc-pkg-title">${esc(pkg.label)}</h4>
                            </div>
                            <div class="plpc-pkg-total-box">
                                <span class="plpc-pkg-total-lbl">Total (${esc(state.priceTier.toUpperCase())})</span>
                                <strong class="plpc-pkg-total-val">${fmtRp(total)}</strong>
                            </div>
                        </div>
                        <div class="plpc-checks-row">${checksHtml}</div>
                        <ul class="plpc-comp-list">${compsHtml}</ul>
                        <div class="plpc-pkg-foot">
                            <button type="button" class="btn btn-primary btn-sm" data-plpc-copy-pkg="${idx}">
                                Salin Penawaran WA
                            </button>
                        </div>
                    </article>
                `;
            })
            .join('');

        grid.querySelectorAll('[data-plpc-copy-pkg]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const idx = Number(btn.getAttribute('data-plpc-copy-pkg'));
                const pkg = pkgs[idx];
                if (!pkg) return;
                const txt = buildWaOfferText(pkg);
                try {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        await navigator.clipboard.writeText(txt);
                    } else {
                        const ta = document.createElement('textarea');
                        ta.value = txt;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        ta.remove();
                    }
                    const old = btn.textContent;
                    btn.textContent = '✓ Tersalin ke Clipboard';
                    notify(`Penawaran ${pkg.label} siap ditempel ke WhatsApp.`, 'success');
                    setTimeout(() => {
                        btn.textContent = old;
                    }, 1800);
                } catch (_) {
                    notify('Gagal menyalin penawaran.', 'error');
                }
            });
        });
    }

    async function loadPcPackages() {
        const grid = $('plPcPackagesGrid');
        if (grid) grid.innerHTML = '<div class="empty-cell">Menyusun paket PC rakitan otomatis dari stok ERP terbaru...</div>';
        try {
            const params = new URLSearchParams({
                action: 'pc_packages',
                include_monitor: state.includeMonitor ? '1' : '0',
            });
            const res = await fetch(`${API_PL}?${params.toString()}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menyusun paket PC rakitan.');
            }
            state.canViewHd = Boolean(data.can_view_hd);
            state.packagesData = data;
            renderPcPackages();
        } catch (err) {
            if (grid) grid.innerHTML = `<div class="empty-cell">${esc(err.message)}</div>`;
            notify(err.message, 'error');
        }
    }

    async function loadPlKomponenPc() {
        try {
            const params = new URLSearchParams({
                action: 'list',
                group: 'komponen_pc',
                kategori: state.filters.kategori,
                brand: state.filters.brand,
                search: state.filters.search,
                page: String(state.page),
                per_page: String(state.per_page),
            });
            const res = await fetch(`${API_PL}?${params.toString()}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat PL Komponen PC.');
            }

            state.canViewHd = Boolean(data.can_view_hd);
            state.kategoriOptions = Array.isArray(data.filters?.kategori) ? data.filters.kategori : [];
            state.brandOptions = Array.isArray(data.filters?.brand) ? data.filters.brand : [];
            state.rows = Array.isArray(data.data) ? data.data : [];

            const kpi = data.kpi || {};
            if ($('plPcKpiItems')) $('plPcKpiItems').textContent = fmtInt(kpi.total_items || 0);
            if ($('plPcKpiKategori')) $('plPcKpiKategori').textContent = fmtInt(kpi.total_kategori || 0);
            if ($('plPcKpiBrand')) $('plPcKpiBrand').textContent = fmtInt(kpi.total_brand || 0);
            if ($('plPcKpiStok')) $('plPcKpiStok').textContent = fmtInt(kpi.total_stok || 0);
            if ($('plPcKpiPromo')) $('plPcKpiPromo').textContent = `${fmtInt(kpi.promo_count || 0)} item promo`;
            if ($('plPcSyncInfo')) {
                const syncAt = kpi.synced_at ? `Update ERP: ${kpi.synced_at}` : 'Sinkron dari Price List ERP';
                $('plPcSyncInfo').textContent = `${fmtInt(kpi.total_items || 0)} Komponen PC · ${syncAt}`;
            }

            populateFilterSelects();
            renderCategoryPills();
            renderTable(state.rows, data.pagination || { page: 1, per_page: 50, total: 0, total_pages: 1 });
            renderPagination(data.pagination || { page: 1, per_page: 50, total: 0, total_pages: 1 });
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function setAdminPlKomponenPcView(active) {
        const view = $('viewPlKomponenPc');
        if (!view || !state.isAdmin) return;
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');

        if (active) {
            if (!state.activeView && subEl && subEl.textContent) {
                state.savedMainSubtitle = subEl.textContent;
            }
            state.activeView = true;
            document.querySelectorAll('.dashboard-view').forEach((v) => v.classList.add('hidden'));
            document.querySelectorAll('.topbar-action-group').forEach((g) => g.classList.add('hidden'));
            view.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'PL Komponen PC';
            if (subEl) subEl.textContent = 'Daftar Harga Khusus Kategori Komponen PC (Sinkron ERP)';
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadPlKomponenPc();
        } else if (state.activeView) {
            state.activeView = false;
            view.classList.add('hidden');
        }
    }

    window.loadPlKomponenPcView = loadPlKomponenPc;

    document.addEventListener('DOMContentLoaded', () => {
        const view = $('viewPlKomponenPc');
        if (!view) return;
        state.canViewHd = view.getAttribute('data-can-view-hd') === '1';
        state.isAdmin = view.getAttribute('data-is-admin') === '1';

        if (state.isAdmin) {
            document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
                link.addEventListener('click', (e) => {
                    const sec = link.getAttribute('data-section');
                    if (sec === 'pl-komponen-pc') {
                        e.preventDefault();
                        document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
                        link.classList.add('active');
                        setAdminPlKomponenPcView(true);
                        if (window.history && window.history.replaceState) {
                            window.history.replaceState(null, '', '#pl-komponen-pc');
                        }
                    } else {
                        const wasActive = state.activeView;
                        setAdminPlKomponenPcView(false);
                        if (wasActive && ['overview', 'sales', 'h2-rate', 'cross-selling', 'transactions', 'users'].includes(sec)) {
                            const mainView = $('viewMainDashboard');
                            const mainAct = $('topbarMainActions');
                            const titleEl = $('mainPageTitle');
                            const subEl = $('activePeriodLabel');
                            if (mainView) mainView.classList.remove('hidden');
                            if (mainAct) mainAct.classList.remove('hidden');
                            if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                            if (subEl && state.savedMainSubtitle) subEl.textContent = state.savedMainSubtitle;
                        }
                    }
                });
            });

            if (window.location.hash === '#pl-komponen-pc') {
                document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
                const navEl = $('navPlKomponenPc');
                if (navEl) navEl.classList.add('active');
                setAdminPlKomponenPcView(true);
            }
        }

        $('plPcFilterKategori')?.addEventListener('change', (e) => {
            state.filters.kategori = e.target.value || 'ALL';
            state.page = 1;
            loadPlKomponenPc();
        });
        $('plPcFilterBrand')?.addEventListener('change', (e) => {
            state.filters.brand = e.target.value || 'ALL';
            state.page = 1;
            loadPlKomponenPc();
        });
        $('plPcFilterSearch')?.addEventListener('input', (e) => {
            clearTimeout(state.searchTimer);
            state.searchTimer = setTimeout(() => {
                state.filters.search = (e.target.value || '').trim();
                state.page = 1;
                loadPlKomponenPc();
            }, 250);
        });
        $('plPcPerPage')?.addEventListener('change', (e) => {
            state.per_page = e.target.value || '50';
            state.page = 1;
            loadPlKomponenPc();
        });
        $('btnPlPcResetFilter')?.addEventListener('click', () => {
            state.filters = { kategori: 'ALL', brand: 'ALL', search: '' };
            state.page = 1;
            if ($('plPcFilterSearch')) $('plPcFilterSearch').value = '';
            loadPlKomponenPc();
        });
        $('btnPlPcSyncErp')?.addEventListener('click', async () => {
            const btn = $('btnPlPcSyncErp');
            if (!btn) return;
            const oldTxt = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Menyinkronkan ERP...';
            try {
                const res = await fetch(`${API_PL}?action=sync`, { method: 'POST' });
                const d = await res.json();
                if (!res.ok || !d.success) throw new Error(d.message || 'Gagal sinkronisasi Price List ERP.');
                notify(d.message || 'Price List ERP berhasil diperbarui.', 'success');
                await loadPlKomponenPc();
                if (state.activeTab === 'builder') {
                    await loadPcPackages();
                }
            } catch (err) {
                notify(err.message, 'error');
            } finally {
                btn.disabled = false;
                btn.textContent = oldTxt;
            }
        });

        $('btnPlPcTabList')?.addEventListener('click', () => switchTab('list'));
        $('btnPlPcTabBuilder')?.addEventListener('click', () => switchTab('builder'));
        $('plPcIncludeMonitor')?.addEventListener('change', (e) => {
            state.includeMonitor = Boolean(e.target.checked);
            loadPcPackages();
        });
        $('plPcPriceTier')?.addEventListener('change', (e) => {
            state.priceTier = e.target.value || 'h2';
            renderPcPackages();
        });
        $('btnPlPcRebuild')?.addEventListener('click', () => loadPcPackages());
    });
})();
