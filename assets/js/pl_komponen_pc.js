/**
 * PL Komponen PC — KLA Computer Kediri
 *  1. Daftar Komponen PC (semua role)
 *  2. List Paket PC Siap Jual (semua role; tabel paket buatan Admin)
 *  3. Buat Paket PC Rakitan (khusus Super Admin; filter harga HD/H1/H2 per komponen & Part Lainnya dinamis)
 */
(() => {
    const API_PL = 'api/price_list.php';
    const API_PCP = 'api/pc_packages.php';
    const $ = (id) => document.getElementById(id);

    const CORE_SLOTS = [
        { key: 'processor', label: 'Prosesor', hint: 'PROCESSOR' },
        { key: 'motherboard', label: 'Motherboard', hint: 'MOTHERBOARD' },
        { key: 'ram', label: 'RAM Longdimm', hint: 'RAM LONGDIMM' },
        { key: 'ssd', label: 'SSD', hint: 'SSD INTERNAL' },
        { key: 'gpu', label: 'GPU', hint: 'GRAPHIC CARD' },
        { key: 'fan', label: 'Fan Prosesor', hint: 'FAN PROCESSOR' },
        { key: 'psu', label: 'PSU', hint: 'POWER SUPPLY' },
        { key: 'casing', label: 'Casing', hint: 'CASING PC' },
        { key: 'monitor', label: 'Monitor', hint: 'MONITOR OFFICE / GAMING' },
    ];

    const state = {
        activeView: false,
        activeTab: 'list',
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
        pcpOptions: null,
        pcpReadyPackages: [],
        pcpOtherSeq: 0,
    };

    const esc = (v) =>
        String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

    const fmtRp = (v) => {
        const n = Number(v) || 0;
        return n > 0 ? 'Rp ' + Math.round(n).toLocaleString('id-ID') : 'Rp 0';
    };
    const fmtRpDash = (v) => {
        const n = Number(v) || 0;
        return n > 0 ? 'Rp ' + Math.round(n).toLocaleString('id-ID') : '-';
    };
    const fmtInt = (v) => Math.round(Number(v) || 0).toLocaleString('id-ID');
    const parseDigits = (v) => {
        const clean = String(v ?? '').replace(/[^0-9]/g, '');
        return clean ? Number(clean) : 0;
    };

    const notify = (msg, type = 'success') => {
        if (typeof showToast === 'function') showToast(msg, type);
    };

    function renderPriceCell(price, coret, extraCls = '') {
        const main = `<strong class="${extraCls}">${fmtRpDash(price)}</strong>`;
        if (coret && Number(coret) > Number(price)) {
            return `<div class="pl-price-stack"><span class="pl-price-old">${fmtRpDash(coret)}</span>${main}</div>`;
        }
        return main;
    }

    // =========================================================================
    // Tab Switcher
    // =========================================================================
    function switchTab(tab) {
        if (tab === 'create' && !state.isAdmin) tab = 'list';
        if (!['list', 'ready', 'create'].includes(tab)) tab = 'list';
        state.activeTab = tab;

        const pList = $('plPcPanelList');
        const pReady = $('plPcPanelReady');
        const pCreate = $('plPcPanelCreate');
        const bList = $('btnPlPcTabList');
        const bReady = $('btnPlPcTabReady');
        const bCreate = $('btnPlPcTabCreate');

        if (pList) pList.classList.toggle('hidden', tab !== 'list');
        if (pReady) pReady.classList.toggle('hidden', tab !== 'ready');
        if (pCreate) pCreate.classList.toggle('hidden', tab !== 'create');

        [
            [bList, tab === 'list'],
            [bReady, tab === 'ready'],
            [bCreate, tab === 'create'],
        ].forEach(([btn, isAct]) => {
            if (!btn) return;
            btn.classList.toggle('active', isAct);
            btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
        });

        if (tab === 'ready') {
            loadReadyPackages();
        } else if (tab === 'create' && state.isAdmin) {
            ensureBuilderOptionsLoaded();
            loadReadyPackages(false);
        }
    }

    // =========================================================================
    // TAB 1: Daftar Komponen PC
    // =========================================================================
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
            btn.addEventListener('click', () => copyTextToClipboard(btn.getAttribute('data-plpc-copy') || '', btn, 'Salin', 'Tersalin'));
        });
    }

    async function copyTextToClipboard(txt, btnEl, idleLabel, doneLabel) {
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
            if (btnEl) {
                const sp = btnEl.querySelector('span');
                btnEl.classList.add('is-copied');
                if (sp) sp.textContent = doneLabel;
                else btnEl.textContent = doneLabel;
                setTimeout(() => {
                    btnEl.classList.remove('is-copied');
                    if (sp) sp.textContent = idleLabel;
                    else btnEl.textContent = idleLabel;
                }, 1600);
            }
            notify('Teks berhasil disalin ke clipboard.', 'success');
        } catch (_) {
            notify('Gagal menyalin teks.', 'error');
        }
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

    // =========================================================================
    // TAB 2: List Paket PC Siap Jual (Semua Role)
    // =========================================================================
    function buildWaOfferFromSaved(pkg) {
        const lines = [
            `*PENAWARAN PAKET PC RAKITAN — KLA COMPUTER KEDIRI*`,
            `*${pkg.nama_paket}*`,
            `--------------------------------`,
        ];
        (pkg.components || []).forEach((c) => {
            const slotNote = c.slot === 'ram' && Number(c.qty) === 2 ? ' (2 Slot)' : (Number(c.qty) > 1 ? ` x${c.qty}` : '');
            lines.push(`• ${c.label}${slotNote}: ${c.nama_barang} (${fmtRp(c.harga)})`);
        });
        lines.push(`--------------------------------`);
        if (pkg.harga_coret && Number(pkg.harga_coret) > Number(pkg.harga_total)) {
            lines.push(`Harga Normal: ~${fmtRp(pkg.harga_coret)}~`);
        }
        lines.push(`*Harga Paket: ${fmtRp(pkg.harga_total)}*`);
        lines.push(`_Siap rakit & instalasi. Stok & harga dapat berubah sewaktu-waktu._`);
        return lines.join('\n');
    }

    function renderReadyPackages() {
        const grid = $('plPcReadyGrid');
        if (!grid) return;
        const pkgs = state.pcpReadyPackages || [];
        if (pkgs.length === 0) {
            grid.innerHTML = state.isAdmin
                ? '<div class="empty-cell">Belum ada paket PC rakitan tersimpan. Klik tab <strong>Buat Paket PC Rakitan</strong> untuk mulai membuat paket.</div>'
                : '<div class="empty-cell">Belum ada paket PC rakitan siap jual yang dibuat oleh Admin.</div>';
            return;
        }

        grid.innerHTML = pkgs
            .map((pkg, idx) => {
                const rowsHtml = (pkg.components || [])
                    .map((c) => {
                        const stokTxt =
                            c.stok_live !== null && c.stok_live !== undefined
                                ? `<span class="badge-h ${c.stok_live > 0 ? 'badge-h2' : 'badge-under-hd'}">${fmtInt(c.stok_live)}</span>`
                                : '<span class="item-meta">-</span>';
                        const slotBadge =
                            c.slot === 'ram' && Number(c.qty) === 2
                                ? ' <span class="badge-h badge-h1">2 Slot</span>'
                                : (Number(c.qty) > 1 ? ` <span class="badge-h badge-h1">x${Number(c.qty)}</span>` : '');
                        return `
                            <tr>
                                <td><strong>${esc(c.label)}</strong>${slotBadge}</td>
                                <td>
                                    <div class="pcp-ready-item-name">${esc(c.nama_barang)}</div>
                                    ${c.kategori ? `<div class="item-meta">${esc(c.kategori)}${c.brand ? ' · ' + esc(c.brand) : ''}</div>` : ''}
                                </td>
                                <td class="text-center">${stokTxt}</td>
                                <td class="text-right num-acct"><strong>${fmtRp(c.harga)}</strong></td>
                            </tr>
                        `;
                    })
                    .join('');

                const coretHtml =
                    pkg.harga_coret && Number(pkg.harga_coret) > 0
                        ? `<div class="pcp-ready-coret">${fmtRp(pkg.harga_coret)}</div>`
                        : '';

                const adminBtns = state.isAdmin
                    ? `<button type="button" class="btn btn-outline btn-sm" data-pcp-dup="${idx}" title="Salin semua komponen ke form Buat Paket baru">Duplicate</button>
                       <button type="button" class="btn btn-outline btn-sm" data-pcp-edit="${idx}">Edit</button>
                       <button type="button" class="btn btn-ghost btn-sm cl-btn-del" data-pcp-del="${pkg.id}" data-pcp-name="${esc(pkg.nama_paket)}">Hapus</button>`
                    : '';

                return `
                    <article class="pcp-ready-card">
                        <div class="pcp-ready-head">
                            <div>
                                <h4 class="pcp-ready-title">${esc(pkg.nama_paket)}</h4>
                                <div class="item-meta">${(pkg.components || []).length} komponen · Update: ${esc(pkg.updated_at || '-')}</div>
                            </div>
                            <div class="pcp-ready-price-box">
                                ${coretHtml}
                                <strong class="pcp-ready-total">${fmtRp(pkg.harga_total)}</strong>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table pcp-ready-table">
                                <thead>
                                    <tr>
                                        <th style="width:120px">Komponen</th>
                                        <th>Nama Barang</th>
                                        <th style="width:68px" class="text-center">Stok</th>
                                        <th style="width:130px" class="text-right">Harga</th>
                                    </tr>
                                </thead>
                                <tbody>${rowsHtml}</tbody>
                            </table>
                        </div>
                        <div class="pcp-ready-foot">
                            <button type="button" class="btn btn-primary btn-sm" data-pcp-wa="${idx}">Salin Penawaran WA</button>
                            <div class="pcp-ready-admin-btns">${adminBtns}</div>
                        </div>
                    </article>
                `;
            })
            .join('');

        grid.querySelectorAll('[data-pcp-wa]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const pkg = pkgs[Number(btn.getAttribute('data-pcp-wa'))];
                if (!pkg) return;
                copyTextToClipboard(buildWaOfferFromSaved(pkg), btn, 'Salin Penawaran WA', '✓ Tersalin');
            });
        });

        if (state.isAdmin) {
            grid.querySelectorAll('[data-pcp-dup]').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const pkg = pkgs[Number(btn.getAttribute('data-pcp-dup'))];
                    if (!pkg) return;
                    switchTab('create');
                    await ensureBuilderOptionsLoaded();
                    populateBuilderForDuplicate(pkg);
                });
            });
            grid.querySelectorAll('[data-pcp-edit]').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const pkg = pkgs[Number(btn.getAttribute('data-pcp-edit'))];
                    if (!pkg) return;
                    switchTab('create');
                    await ensureBuilderOptionsLoaded();
                    populateBuilderForEdit(pkg);
                });
            });
            grid.querySelectorAll('[data-pcp-del]').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.getAttribute('data-pcp-del'));
                    const name = btn.getAttribute('data-pcp-name') || '';
                    if (!confirm(`Hapus paket "${name}" dari List Paket PC Siap Jual?`)) return;
                    try {
                        const res = await fetch(`${API_PCP}?action=delete`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ id }),
                        });
                        const d = await res.json();
                        if (!res.ok || !d.success) throw new Error(d.message || 'Gagal menghapus paket.');
                        notify(d.message, 'success');
                        await loadReadyPackages();
                    } catch (err) {
                        notify(err.message, 'error');
                    }
                });
            });
        }
    }

    function populateDuplicateDropdown() {
        const sel = $('pcpDuplicateSelect');
        if (!sel) return;
        const cur = sel.value;
        const pkgs = state.pcpReadyPackages || [];
        let html = '<option value="">-- Pilih paket untuk diduplicate --</option>';
        pkgs.forEach((p, idx) => {
            html += `<option value="${idx}">${esc(p.nama_paket)} (${fmtRp(p.harga_total)})</option>`;
        });
        sel.innerHTML = html;
        if (cur && pkgs[Number(cur)]) {
            sel.value = cur;
        }
    }

    async function loadReadyPackages(renderGrid = true) {
        const grid = $('plPcReadyGrid');
        if (renderGrid && grid) grid.innerHTML = '<div class="empty-cell">Memuat list paket PC siap jual...</div>';
        try {
            const res = await fetch(`${API_PCP}?action=list`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Gagal memuat list paket PC.');
            state.pcpReadyPackages = Array.isArray(data.packages) ? data.packages : [];
            populateDuplicateDropdown();
            if (renderGrid) renderReadyPackages();
        } catch (err) {
            if (renderGrid && grid) grid.innerHTML = `<div class="empty-cell">${esc(err.message)}</div>`;
            notify(err.message, 'error');
        }
    }

    // =========================================================================
    // TAB 3: Buat Paket PC Rakitan (Khusus Super Admin)
    // =========================================================================
    function buildProductOptionsHtml(slotKey) {
        const items = (state.pcpOptions && state.pcpOptions[slotKey]) || [];
        let html = '<option value="">-- Tidak Dipilih --</option>';
        items.forEach((it) => {
            const stokTag = it.stok > 0 ? `Stok ${it.stok}` : 'Kosong';
            html += `<option value="${it.id}">${esc(it.nama_barang)} (${stokTag})</option>`;
        });
        return html;
    }

    function createBuilderRowHtml(slotKey, label, hint, isOther = false, otherRowId = '') {
        const trAttr = isOther ? `data-pcp-row="other" data-other-id="${otherRowId}"` : `data-pcp-row="${slotKey}"`;
        const hintHtml = hint ? `<div class="item-meta">${esc(hint)}</div>` : '';
        const selectControl =
            slotKey === 'ram'
                ? `<div class="pcp-ram-wrap">
                        <select class="form-control form-control-sm pcp-part-select" data-slot="${slotKey}">
                            ${buildProductOptionsHtml(slotKey)}
                        </select>
                        <select class="form-control form-control-sm pcp-slot-qty" data-slot-qty="ram" aria-label="Jumlah slot RAM Longdimm">
                            <option value="1" selected>1 Slot</option>
                            <option value="2">2 Slot</option>
                        </select>
                   </div>`
                : `<select class="form-control form-control-sm pcp-part-select" data-slot="${slotKey}">
                        ${buildProductOptionsHtml(slotKey)}
                   </select>`;
        return `
            <tr ${trAttr}>
                <td>
                    <strong>${esc(label)}</strong>
                    ${hintHtml}
                </td>
                <td>${selectControl}</td>
                <td class="text-center">
                    <div class="pcp-tier-group" role="group" aria-label="Filter harga ${esc(label)}">
                        <button type="button" class="pcp-tier-btn" data-tier="HD">HD</button>
                        <button type="button" class="pcp-tier-btn" data-tier="H1">H1</button>
                        <button type="button" class="pcp-tier-btn active" data-tier="H2">H2</button>
                    </div>
                </td>
                <td class="text-right num-acct">
                    <strong class="pcp-row-price" data-price="0">Rp 0</strong>
                </td>
            </tr>
        `;
    }

    function getProductById(slotKey, productId) {
        const items = (state.pcpOptions && state.pcpOptions[slotKey]) || [];
        return items.find((x) => Number(x.id) === Number(productId)) || null;
    }

    function updateBuilderRowPrice(tr) {
        const sel = tr.querySelector('.pcp-part-select');
        const activeBtn = tr.querySelector('.pcp-tier-btn.active');
        const priceEl = tr.querySelector('.pcp-row-price');
        if (!sel || !priceEl) return;

        const slotKey = sel.getAttribute('data-slot') || 'other';
        const prod = getProductById(slotKey, sel.value);
        const tier = (activeBtn && activeBtn.getAttribute('data-tier')) || 'H2';
        const qtySel = tr.querySelector('.pcp-slot-qty');
        const qty = qtySel ? Math.max(1, parseInt(qtySel.value || '1', 10) || 1) : 1;

        let unitPrice = 0;
        if (prod) {
            if (tier === 'HD') unitPrice = Number(prod.harga_hd) || 0;
            else if (tier === 'H1') unitPrice = Number(prod.harga_h1) || 0;
            else unitPrice = Number(prod.harga_h2) || 0;
        }
        const price = unitPrice * qty;
        priceEl.setAttribute('data-price', String(price));
        priceEl.textContent = fmtRp(price);
        recalcBuilderTotal();
    }

    function recalcBuilderTotal() {
        let total = 0;
        document.querySelectorAll('#pcpBuilderForm .pcp-row-price').forEach((el) => {
            total += Number(el.getAttribute('data-price') || 0);
        });
        const disp = $('pcpHargaTotalDisplay');
        if (disp) disp.textContent = fmtRp(total);
    }

    function bindBuilderRowEvents(tr) {
        const sel = tr.querySelector('.pcp-part-select');
        if (sel) {
            sel.addEventListener('change', () => {
                updateBuilderRowPrice(tr);
                if (tr.getAttribute('data-pcp-row') === 'other') {
                    ensureTrailingEmptyOtherRow();
                }
            });
        }
        const qtySel = tr.querySelector('.pcp-slot-qty');
        if (qtySel) {
            qtySel.addEventListener('change', () => updateBuilderRowPrice(tr));
        }
        tr.querySelectorAll('.pcp-tier-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                tr.querySelectorAll('.pcp-tier-btn').forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                updateBuilderRowPrice(tr);
            });
        });
    }

    function appendOtherRow() {
        const body = $('pcpOtherRowsBody');
        if (!body) return null;
        state.pcpOtherSeq++;
        const oid = `o_${state.pcpOtherSeq}`;
        const wrap = document.createElement('tbody');
        wrap.innerHTML = createBuilderRowHtml('other', 'Part Lainnya', 'RECEIVER / MOUSE / KEYBOARD', true, oid);
        const tr = wrap.firstElementChild;
        body.appendChild(tr);
        bindBuilderRowEvents(tr);
        return tr;
    }

    function ensureTrailingEmptyOtherRow() {
        const body = $('pcpOtherRowsBody');
        if (!body) return;
        const rows = Array.from(body.querySelectorAll('tr[data-pcp-row="other"]'));
        if (rows.length === 0) {
            appendOtherRow();
            return;
        }
        const lastSel = rows[rows.length - 1].querySelector('.pcp-part-select');
        if (lastSel && lastSel.value !== '') {
            appendOtherRow();
        }
    }

    function renderBuilderFormRows() {
        const coreBody = $('pcpCoreRowsBody');
        const otherBody = $('pcpOtherRowsBody');
        if (!coreBody || !otherBody) return;

        coreBody.innerHTML = CORE_SLOTS.map((s) => createBuilderRowHtml(s.key, s.label, s.hint, false)).join('');
        coreBody.querySelectorAll('tr').forEach((tr) => bindBuilderRowEvents(tr));

        otherBody.innerHTML = '';
        state.pcpOtherSeq = 0;
        appendOtherRow();
        recalcBuilderTotal();
    }

    function resetBuilderForm() {
        if ($('pcpEditId')) $('pcpEditId').value = '0';
        if ($('pcpNamaPaket')) $('pcpNamaPaket').value = '';
        if ($('pcpHargaCoret')) $('pcpHargaCoret').value = '';
        if ($('pcpFormTitle')) $('pcpFormTitle').textContent = 'Buat Paket PC Rakitan';
        if ($('btnPcpSaveLabel')) $('btnPcpSaveLabel').textContent = 'Simpan Paket';
        if ($('pcpEditModeBadge')) $('pcpEditModeBadge').classList.add('hidden');
        renderBuilderFormRows();
    }

    function populateBuilderComponents(pkg) {
        (pkg.components || []).forEach((c) => {
            const tier = c.raw_tier || (['HD', 'H1', 'H2'].includes(c.tier) ? c.tier : 'H2');
            if (c.slot === 'other') {
                ensureTrailingEmptyOtherRow();
                const otherRows = Array.from(document.querySelectorAll('#pcpOtherRowsBody tr[data-pcp-row="other"]'));
                const targetTr = otherRows.find((r) => !r.querySelector('.pcp-part-select')?.value) || appendOtherRow();
                if (!targetTr) return;
                const sel = targetTr.querySelector('.pcp-part-select');
                if (sel) sel.value = String(c.product_id || '');
                targetTr.querySelectorAll('.pcp-tier-btn').forEach((b) => {
                    b.classList.toggle('active', b.getAttribute('data-tier') === tier);
                });
                updateBuilderRowPrice(targetTr);
            } else {
                const tr = document.querySelector(`#pcpCoreRowsBody tr[data-pcp-row="${c.slot}"]`);
                if (!tr) return;
                const sel = tr.querySelector('.pcp-part-select');
                if (sel) sel.value = String(c.product_id || '');
                const qtySel = tr.querySelector('.pcp-slot-qty');
                if (qtySel) qtySel.value = String(Math.max(1, Math.min(2, Number(c.qty) || 1)));
                tr.querySelectorAll('.pcp-tier-btn').forEach((b) => {
                    b.classList.toggle('active', b.getAttribute('data-tier') === tier);
                });
                updateBuilderRowPrice(tr);
            }
        });
        ensureTrailingEmptyOtherRow();
        recalcBuilderTotal();
    }

    function populateBuilderForDuplicate(pkg) {
        resetBuilderForm();
        if ($('pcpEditId')) $('pcpEditId').value = '0';
        if ($('pcpNamaPaket')) $('pcpNamaPaket').value = `${pkg.nama_paket || 'Paket PC'} (Copy)`;
        if ($('pcpHargaCoret')) {
            $('pcpHargaCoret').value = pkg.harga_coret && Number(pkg.harga_coret) > 0
                ? Math.round(Number(pkg.harga_coret)).toLocaleString('id-ID')
                : '';
        }
        if ($('pcpFormTitle')) $('pcpFormTitle').textContent = `Buat Paket PC Rakitan (Duplicate: ${pkg.nama_paket || ''})`;
        if ($('btnPcpSaveLabel')) $('btnPcpSaveLabel').textContent = 'Simpan Paket Baru';
        if ($('pcpEditModeBadge')) $('pcpEditModeBadge').classList.add('hidden');
        populateBuilderComponents(pkg);
        notify(`Komponen dari "${pkg.nama_paket}" berhasil diduplicate. Silakan sesuaikan lalu simpan.`, 'success');
    }

    function populateBuilderForEdit(pkg) {
        resetBuilderForm();
        if ($('pcpEditId')) $('pcpEditId').value = String(pkg.id || 0);
        if ($('pcpNamaPaket')) $('pcpNamaPaket').value = pkg.nama_paket || '';
        if ($('pcpHargaCoret')) {
            $('pcpHargaCoret').value = pkg.harga_coret && Number(pkg.harga_coret) > 0
                ? Math.round(Number(pkg.harga_coret)).toLocaleString('id-ID')
                : '';
        }
        if ($('pcpFormTitle')) $('pcpFormTitle').textContent = `Edit Paket — ${pkg.nama_paket || ''}`;
        if ($('btnPcpSaveLabel')) $('btnPcpSaveLabel').textContent = 'Update Paket';
        if ($('pcpEditModeBadge')) $('pcpEditModeBadge').classList.remove('hidden');
        populateBuilderComponents(pkg);
    }

    async function ensureBuilderOptionsLoaded(force = false) {
        if (!state.isAdmin) return;
        const coreBody = $('pcpCoreRowsBody');
        if (coreBody && coreBody.children.length === 0) {
            renderBuilderFormRows();
        }
        if (state.pcpOptions && !force) return;
        try {
            const res = await fetch(`${API_PCP}?action=options`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const rawText = await res.text();
            let data = null;
            try {
                data = rawText ? JSON.parse(rawText) : null;
            } catch (_) {
                throw new Error(`Respons server tidak valid (HTTP ${res.status}).`);
            }
            if (!res.ok || !data || !data.success) {
                throw new Error((data && data.message) || 'Gagal memuat daftar komponen PC.');
            }
            state.pcpOptions = data.groups || {};
            renderBuilderFormRows();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    async function handleSavePackage(e) {
        e.preventDefault();
        const namaPaket = ($('pcpNamaPaket')?.value || '').trim();
        if (!namaPaket) {
            notify('Nama Paket wajib diisi.', 'error');
            return;
        }

        const components = [];
        document.querySelectorAll('#pcpBuilderForm tr[data-pcp-row]').forEach((tr) => {
            const sel = tr.querySelector('.pcp-part-select');
            if (!sel || !sel.value) return;
            const slotKey = sel.getAttribute('data-slot') || 'other';
            const prod = getProductById(slotKey, sel.value);
            if (!prod) return;
            const activeBtn = tr.querySelector('.pcp-tier-btn.active');
            const tier = (activeBtn && activeBtn.getAttribute('data-tier')) || 'H2';
            const qtySel = tr.querySelector('.pcp-slot-qty');
            const qty = qtySel ? Math.max(1, Math.min(2, parseInt(qtySel.value || '1', 10) || 1)) : 1;
            const unitHarga = tier === 'HD' ? prod.harga_hd : tier === 'H1' ? prod.harga_h1 : prod.harga_h2;
            const harga = (Number(unitHarga) || 0) * qty;
            const label = slotKey === 'other'
                ? 'Part Lainnya'
                : (CORE_SLOTS.find((s) => s.key === slotKey)?.label || slotKey);

            components.push({
                slot: slotKey,
                label,
                product_id: prod.id,
                nama_barang: prod.nama_barang,
                kategori: prod.kategori,
                brand: prod.brand,
                qty,
                tier,
                harga: Number(harga) || 0,
            });
        });

        if (components.length === 0) {
            notify('Pilih minimal 1 komponen PC untuk membuat paket.', 'error');
            return;
        }

        const btn = $('btnPcpSave');
        if (btn) btn.disabled = true;
        try {
            const payload = {
                id: Number($('pcpEditId')?.value || 0),
                nama_paket: namaPaket,
                harga_coret: parseDigits($('pcpHargaCoret')?.value || 0),
                components,
            };
            const res = await fetch(`${API_PCP}?action=save`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menyimpan paket PC rakitan.');
            notify(data.message, 'success');
            resetBuilderForm();
            switchTab('ready');
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    // =========================================================================
    // View Switching & Init
    // =========================================================================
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
            if (subEl) subEl.textContent = 'Daftar Harga Komponen PC & Paket PC Rakitan Siap Jual';
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadPlKomponenPc();
            if (state.activeTab === 'ready') loadReadyPackages();
            if (state.activeTab === 'create') ensureBuilderOptionsLoaded();
        } else if (state.activeView) {
            state.activeView = false;
            view.classList.add('hidden');
        }
    }

    window.loadPlKomponenPcView = () => {
        loadPlKomponenPc();
        if (state.activeTab === 'ready') loadReadyPackages();
    };

    document.addEventListener('DOMContentLoaded', () => {
        const view = $('viewPlKomponenPc');
        if (!view) return;
        state.canViewHd = view.getAttribute('data-can-view-hd') === '1';
        state.isAdmin = view.getAttribute('data-is-admin') === '1';

        if (state.isAdmin) {
            renderBuilderFormRows();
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
                if (state.isAdmin) await ensureBuilderOptionsLoaded(true);
            } catch (err) {
                notify(err.message, 'error');
            } finally {
                btn.disabled = false;
                btn.textContent = oldTxt;
            }
        });

        $('btnPlPcTabList')?.addEventListener('click', () => switchTab('list'));
        $('btnPlPcTabReady')?.addEventListener('click', () => switchTab('ready'));
        $('btnPlPcTabCreate')?.addEventListener('click', () => switchTab('create'));
        $('btnPlPcReloadReady')?.addEventListener('click', () => loadReadyPackages());
        $('btnPlPcJumpCreate')?.addEventListener('click', () => switchTab('create'));

        $('pcpHargaCoret')?.addEventListener('input', (e) => {
            const raw = parseDigits(e.target.value);
            e.target.value = raw > 0 ? raw.toLocaleString('id-ID') : '';
        });
        $('btnPcpDuplicateLoad')?.addEventListener('click', async () => {
            const sel = $('pcpDuplicateSelect');
            if (!sel || sel.value === '') {
                notify('Pilih paket yang ingin diduplicate terlebih dahulu.', 'error');
                return;
            }
            const pkg = (state.pcpReadyPackages || [])[Number(sel.value)];
            if (!pkg) {
                notify('Data paket tidak ditemukan.', 'error');
                return;
            }
            await ensureBuilderOptionsLoaded();
            populateBuilderForDuplicate(pkg);
        });

        $('btnPcpReset')?.addEventListener('click', resetBuilderForm);
        $('pcpBuilderForm')?.addEventListener('submit', handleSavePackage);
    });
})();
