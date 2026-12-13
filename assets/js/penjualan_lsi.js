/**
 * Penjualan LSI (Laptop Second Indonesia) — Modul Khusus Super Admin
 * Input transaksi langsung tanpa nomor faktur + rekap & tabel manajemen.
 */

(function () {
    'use strict';

    if (!window.CURRENT_USER || window.CURRENT_USER.role !== 'super_admin') {
        return;
    }

    const API_LSI = 'api/penjualan_lsi.php';

    const lsiState = {
        rows: [],
        salesOptions: [],
        filters: {
            date_from: '',
            date_to: '',
            sales: 'ALL',
            tier_harga: 'ALL',
            search: '',
        },
        pagination: {
            page: 1,
            per_page: 20,
            total: 0,
            total_pages: 1,
        },
        editingId: null,
        loadedOnce: false,
        isLoading: false,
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

    function getTodayIso() {
        const d = new Date();
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function fmtIDR(val) {
        const n = Math.round(Number(val) || 0);
        return 'Rp ' + n.toLocaleString('id-ID');
    }

    function fmtNum(val) {
        return (Number(val) || 0).toLocaleString('id-ID');
    }

    function formatFinanceInput(val) {
        const digits = String(val ?? '').replace(/\D+/g, '');
        if (!digits) return '';
        return Number(digits).toLocaleString('id-ID');
    }

    function parseFinanceInput(val) {
        const digits = String(val ?? '').replace(/\D+/g, '');
        return digits ? Number(digits) : 0;
    }

    function normalizeWaLocal(val) {
        let digits = String(val ?? '').replace(/\D+/g, '');
        if (digits.startsWith('62')) {
            digits = digits.slice(2);
        }
        digits = digits.replace(/^0+/, '');
        return digits.slice(0, 15);
    }

    function fmtDateID(iso) {
        if (!iso) return '-';
        const parts = String(iso).split('-');
        if (parts.length !== 3) return iso;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const mIdx = Number(parts[1]) - 1;
        return `${Number(parts[2])} ${months[mIdx] || parts[1]} ${parts[0]}`;
    }

    function notify(msg, type = 'info') {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
            return;
        }
        const container = $('toastContainer');
        if (!container) return;
        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.textContent = msg;
        container.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 250);
        }, 3200);
    }

    async function apiRequest(url, options = {}) {
        const res = await fetch(url, options);
        if (res.status === 401) {
            window.location.href = 'login.php';
            throw new Error('Sesi login berakhir.');
        }
        const data = await res.json().catch(() => ({ success: false, message: 'Respons server tidak valid.' }));
        if (!res.ok || !data.success) {
            throw new Error(data.message || `Permintaan gagal (${res.status})`);
        }
        return data;
    }

    function populateSalesDropdowns(options) {
        lsiState.salesOptions = Array.isArray(options) ? options : [];

        const formSelect = $('lsiNamaSales');
        if (formSelect) {
            const currentVal = formSelect.value;
            formSelect.innerHTML = '<option value="">-- Pilih Nama Sales --</option>';
            lsiState.salesOptions.forEach((name) => {
                const opt = document.createElement('option');
                opt.value = name;
                opt.textContent = name;
                formSelect.appendChild(opt);
            });
            if (currentVal) {
                ensureOptionExists(formSelect, currentVal);
                formSelect.value = currentVal;
            }
        }

        const filterSelect = $('lsiFilterSales');
        if (filterSelect) {
            const currentFilter = lsiState.filters.sales;
            filterSelect.innerHTML = '<option value="ALL">Semua Sales</option>';
            lsiState.salesOptions.forEach((name) => {
                const opt = document.createElement('option');
                opt.value = name;
                opt.textContent = name;
                filterSelect.appendChild(opt);
            });
            filterSelect.value = lsiState.salesOptions.includes(currentFilter) ? currentFilter : 'ALL';
        }
    }

    function ensureOptionExists(selectEl, val) {
        if (!selectEl || !val) return;
        const exists = Array.from(selectEl.options).some((o) => o.value === val);
        if (!exists) {
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = val;
            selectEl.appendChild(opt);
        }
    }

    function resetLsiForm(keepSales = false) {
        const prevSales = keepSales && $('lsiNamaSales') ? $('lsiNamaSales').value : '';
        lsiState.editingId = null;

        if ($('lsiTxId')) $('lsiTxId').value = '';
        if ($('lsiNamaSales')) $('lsiNamaSales').value = prevSales;
        if ($('lsiTanggal')) $('lsiTanggal').value = getTodayIso();
        if ($('lsiTierHarga')) $('lsiTierHarga').value = '';
        if ($('lsiNamaBarang')) $('lsiNamaBarang').value = '';
        if ($('lsiQty')) $('lsiQty').value = '1';
        if ($('lsiJumlah')) $('lsiJumlah').value = '';
        if ($('lsiNamaCustomer')) $('lsiNamaCustomer').value = '';
        if ($('lsiNoWhatsapp')) $('lsiNoWhatsapp').value = '';

        if ($('lsiFormTitle')) $('lsiFormTitle').textContent = 'Input Transaksi Penjualan LSI (Laptop Second Indonesia)';
        if ($('btnSaveLsiTxLabel')) $('btnSaveLsiTxLabel').textContent = 'Simpan Transaksi';
        if ($('lsiEditBadge')) $('lsiEditBadge').classList.add('hidden');
        if ($('btnCancelLsiEdit')) $('btnCancelLsiEdit').classList.add('hidden');
    }

    function startEditLsiRow(row) {
        if (!row) return;
        lsiState.editingId = row.id;

        if ($('lsiTxId')) $('lsiTxId').value = String(row.id);
        if ($('lsiNamaSales')) {
            ensureOptionExists($('lsiNamaSales'), row.nama_sales);
            $('lsiNamaSales').value = row.nama_sales;
        }
        if ($('lsiTanggal')) $('lsiTanggal').value = row.tanggal_transaksi || getTodayIso();
        if ($('lsiTierHarga')) $('lsiTierHarga').value = row.tier_harga || '';
        if ($('lsiNamaBarang')) $('lsiNamaBarang').value = row.nama_barang || '';
        if ($('lsiQty')) $('lsiQty').value = String(row.qty || 1);
        if ($('lsiJumlah')) $('lsiJumlah').value = formatFinanceInput(Math.round(row.jumlah || 0));
        if ($('lsiNamaCustomer')) $('lsiNamaCustomer').value = row.nama_customer || '';
        if ($('lsiNoWhatsapp')) $('lsiNoWhatsapp').value = normalizeWaLocal(row.no_whatsapp || '');

        if ($('lsiFormTitle')) $('lsiFormTitle').textContent = `Edit Transaksi Penjualan LSI #${row.id}`;
        if ($('btnSaveLsiTxLabel')) $('btnSaveLsiTxLabel').textContent = 'Simpan Perubahan';
        if ($('lsiEditBadge')) $('lsiEditBadge').classList.remove('hidden');
        if ($('btnCancelLsiEdit')) $('btnCancelLsiEdit').classList.remove('hidden');

        const formEl = $('lsiTransactionForm');
        if (formEl) {
            formEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function renderKpi(kpi) {
        const totalTx = Number(kpi?.total_transaksi || 0);
        const totalQty = Number(kpi?.total_qty || 0);
        const totalJumlah = Number(kpi?.total_jumlah || 0);
        const avgPerUnit = totalQty > 0 ? totalJumlah / totalQty : 0;

        // Kartu Harian LSI: Revenue LSI Hari Ini & Unit LSI Terjual Hari Ini
        const todayDateEl = $('lsiTodayDatePill');
        const todayRevEl = $('lsiTodayRevenue');
        const todayRevMetaEl = $('lsiTodayRevenueMeta');
        const todayUnitEl = $('lsiTodayUnit');
        const todayUnitDetailEl = $('lsiTodayUnitDetail');

        if (todayDateEl) {
            const salesTag = lsiState.filters.sales && lsiState.filters.sales !== 'ALL'
                ? ` · ${lsiState.filters.sales}`
                : '';
            const tDate = kpi?.today_date ? fmtDateID(kpi.today_date) : fmtDateID(getTodayIso());
            todayDateEl.textContent = `Hari Ini · ${tDate}${salesTag}`;
        }
        if (todayRevEl) todayRevEl.textContent = fmtIDR(kpi?.today_revenue || 0);
        if (todayRevMetaEl) {
            todayRevMetaEl.textContent = `${fmtNum(kpi?.today_transaksi || 0)} transaksi LSI hari ini`;
        }
        if (todayUnitEl) todayUnitEl.textContent = `${fmtNum(kpi?.today_unit || 0)} Unit`;
        if (todayUnitDetailEl) {
            todayUnitDetailEl.textContent = `${fmtNum(kpi?.today_pricetag_qty || 0)} Pricetag · ${fmtNum(kpi?.today_nett_qty || 0)} Nett`;
        }

        if ($('lsiKpiOmzet')) $('lsiKpiOmzet').textContent = fmtIDR(totalJumlah);
        if ($('lsiKpiTransaksi')) $('lsiKpiTransaksi').textContent = `${fmtNum(totalTx)} transaksi tercatat`;

        if ($('lsiKpiQty')) $('lsiKpiQty').textContent = `${fmtNum(totalQty)} Unit`;
        if ($('lsiKpiAvg')) $('lsiKpiAvg').textContent = `Rata-rata ${fmtIDR(avgPerUnit)} / unit`;
    }

    function renderTable(rows, pagination, kpi) {
        const tbody = $('lsiTableBody');
        const tfoot = $('lsiTableFoot');
        if (!tbody) return;

        lsiState.rows = Array.isArray(rows) ? rows : [];

        if (lsiState.rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="empty-cell">Belum ada data transaksi Penjualan LSI yang sesuai filter.</td></tr>';
            if (tfoot) tfoot.innerHTML = '';
        } else {
            const startNo = ((pagination.page - 1) * pagination.per_page) + 1;
            tbody.innerHTML = lsiState.rows.map((r, idx) => {
                const tierCls = r.tier_harga === 'Pricetag' ? 'badge-tier-pricetag' : 'badge-tier-nett';
                const waDigits = '62' + normalizeWaLocal(r.no_whatsapp);
                const waDisplay = r.no_whatsapp || ('+' + waDigits);
                return `
                    <tr>
                        <td class="col-no">${startNo + idx}</td>
                        <td class="nowrap">${esc(fmtDateID(r.tanggal_transaksi))}</td>
                        <td><strong>${esc(r.nama_sales)}</strong></td>
                        <td>${esc(r.nama_barang)}</td>
                        <td class="text-right num-acct">${fmtNum(r.qty)}</td>
                        <td class="text-right num-acct"><strong>${esc(fmtIDR(r.jumlah))}</strong></td>
                        <td><span class="badge-tier ${tierCls}">${esc(r.tier_harga)}</span></td>
                        <td>${esc(r.nama_customer)}</td>
                        <td>
                            <a href="https://wa.me/${esc(waDigits)}" target="_blank" rel="noopener noreferrer" class="lsi-wa-link" title="Buka WhatsApp">
                                ${esc(waDisplay)}
                            </a>
                        </td>
                        <td class="text-center nowrap">
                            <div class="action-btns">
                                <button type="button" class="btn-icon btn-edit-lsi" data-id="${r.id}" title="Edit Transaksi">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                </button>
                                <button type="button" class="btn-icon btn-danger btn-delete-lsi" data-id="${r.id}" title="Hapus Transaksi">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');

            if (tfoot) {
                tfoot.innerHTML = `
                    <tr>
                        <td colspan="4"><strong>Total (Sesuai Filter)</strong></td>
                        <td class="text-right num-acct"><strong>${fmtNum(kpi?.total_qty || 0)}</strong></td>
                        <td class="text-right num-acct"><strong>${esc(fmtIDR(kpi?.total_jumlah || 0))}</strong></td>
                        <td colspan="4"></td>
                    </tr>
                `;
            }

            tbody.querySelectorAll('.btn-edit-lsi').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const target = lsiState.rows.find((item) => item.id === id);
                    if (target) startEditLsiRow(target);
                });
            });

            tbody.querySelectorAll('.btn-delete-lsi').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const target = lsiState.rows.find((item) => item.id === id);
                    if (target) handleDeleteLsi(target);
                });
            });
        }

        renderPagination(pagination);
    }

    function renderPagination(pag) {
        const infoEl = $('lsiPaginationInfo');
        const ctrlEl = $('lsiPaginationControls');
        if (!infoEl || !ctrlEl) return;

        const total = Number(pag?.total || 0);
        const page = Number(pag?.page || 1);
        const perPage = Number(pag?.per_page || 20);
        const totalPages = Math.max(1, Number(pag?.total_pages || 1));

        if (total === 0) {
            infoEl.textContent = 'Menampilkan 0 transaksi';
            ctrlEl.innerHTML = '';
            return;
        }

        const from = ((page - 1) * perPage) + 1;
        const to = Math.min(total, page * perPage);
        infoEl.textContent = `Menampilkan ${fmtNum(from)}–${fmtNum(to)} dari ${fmtNum(total)} transaksi`;

        const btns = [];
        btns.push(`<button type="button" class="page-btn" data-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&laquo;</button>`);
        const start = Math.max(1, page - 2);
        const end = Math.min(totalPages, page + 2);
        for (let p = start; p <= end; p++) {
            btns.push(`<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-page="${p}">${p}</button>`);
        }
        btns.push(`<button type="button" class="page-btn" data-page="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&raquo;</button>`);
        ctrlEl.innerHTML = btns.join('');

        ctrlEl.querySelectorAll('.page-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetPage = Number(btn.getAttribute('data-page'));
                if (targetPage >= 1 && targetPage <= totalPages && targetPage !== lsiState.pagination.page) {
                    lsiState.pagination.page = targetPage;
                    loadLsiData();
                }
            });
        });
    }

    async function loadLsiData() {
        lsiState.isLoading = true;
        const params = new URLSearchParams({
            action: 'list',
            page: String(lsiState.pagination.page),
            per_page: String(lsiState.pagination.per_page),
        });
        if (lsiState.filters.date_from) params.set('date_from', lsiState.filters.date_from);
        if (lsiState.filters.date_to) params.set('date_to', lsiState.filters.date_to);
        if (lsiState.filters.sales && lsiState.filters.sales !== 'ALL') params.set('sales', lsiState.filters.sales);
        if (lsiState.filters.tier_harga && lsiState.filters.tier_harga !== 'ALL') params.set('tier_harga', lsiState.filters.tier_harga);
        if (lsiState.filters.search) params.set('search', lsiState.filters.search);

        try {
            const res = await apiRequest(`${API_LSI}?${params.toString()}`);
            lsiState.loadedOnce = true;
            lsiState.pagination = res.pagination || lsiState.pagination;
            populateSalesDropdowns(res.sales_options || []);
            renderKpi(res.kpi || {});
            renderTable(res.data || [], lsiState.pagination, res.kpi || {});
        } catch (err) {
            const tbody = $('lsiTableBody');
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="10" class="empty-cell">${esc(err.message)}</td></tr>`;
            }
            notify(err.message, 'error');
        } finally {
            lsiState.isLoading = false;
        }
    }

    async function handleLsiSubmit(e) {
        e.preventDefault();

        const namaSales = ($('lsiNamaSales')?.value || '').trim();
        const tanggal = ($('lsiTanggal')?.value || '').trim() || getTodayIso();
        const tierHarga = ($('lsiTierHarga')?.value || '').trim();
        const namaBarang = ($('lsiNamaBarang')?.value || '').trim();
        const qtyRaw = ($('lsiQty')?.value || '').trim();
        const qty = parseInt(qtyRaw, 10);
        const jumlah = parseFinanceInput($('lsiJumlah')?.value || '');
        const namaCustomer = ($('lsiNamaCustomer')?.value || '').trim();
        const waLocal = normalizeWaLocal($('lsiNoWhatsapp')?.value || '');

        if (!namaSales) {
            notify('Nama Sales wajib dipilih.', 'error');
            $('lsiNamaSales')?.focus();
            return;
        }
        if (!namaBarang) {
            notify('Nama Barang wajib diisi.', 'error');
            $('lsiNamaBarang')?.focus();
            return;
        }
        if (!/^\d+$/.test(qtyRaw) || Number.isNaN(qty) || qty < 1) {
            notify('Qty wajib berupa angka minimal 1.', 'error');
            $('lsiQty')?.focus();
            return;
        }
        if (jumlah <= 0) {
            notify('Jumlah (Rp) wajib diisi nominal lebih dari 0.', 'error');
            $('lsiJumlah')?.focus();
            return;
        }
        if (tierHarga !== 'Pricetag' && tierHarga !== 'Nett') {
            notify('Tier Harga wajib dipilih (Pricetag atau Nett).', 'error');
            $('lsiTierHarga')?.focus();
            return;
        }
        if (!namaCustomer) {
            notify('Nama Customer wajib diisi.', 'error');
            $('lsiNamaCustomer')?.focus();
            return;
        }
        if (waLocal.length < 8) {
            notify('No. WhatsApp wajib diisi minimal 8 digit angka setelah +62.', 'error');
            $('lsiNoWhatsapp')?.focus();
            return;
        }

        const isEdit = Boolean(lsiState.editingId);
        const payload = {
            nama_sales: namaSales,
            tanggal_transaksi: tanggal,
            nama_barang: namaBarang,
            qty,
            jumlah,
            tier_harga: tierHarga,
            nama_customer: namaCustomer,
            no_whatsapp: '+62' + waLocal,
        };
        if (isEdit) {
            payload.id = lsiState.editingId;
        }

        const btnSave = $('btnSaveLsiTx');
        if (btnSave) btnSave.disabled = true;

        try {
            const action = isEdit ? 'update' : 'create';
            const res = await apiRequest(`${API_LSI}?action=${action}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            notify(res.message || 'Transaksi Penjualan LSI berhasil disimpan.', 'success');
            resetLsiForm(false);
            lsiState.pagination.page = 1;
            await loadLsiData();
            if (typeof window.refreshDashboardAfterLsiChange === 'function') {
                window.refreshDashboardAfterLsiChange();
            }
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            if (btnSave) btnSave.disabled = false;
        }
    }

    async function handleDeleteLsi(row) {
        const ok = window.confirm(
            `Hapus transaksi Penjualan LSI ini?\n\nBarang: ${row.nama_barang}\nSales: ${row.nama_sales}\nCustomer: ${row.nama_customer}\nJumlah: ${fmtIDR(row.jumlah)}`
        );
        if (!ok) return;

        try {
            const res = await apiRequest(`${API_LSI}?action=delete`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: row.id }),
            });
            notify(res.message || 'Transaksi berhasil dihapus.', 'success');
            if (lsiState.editingId === row.id) {
                resetLsiForm(false);
            }
            await loadLsiData();
            if (typeof window.refreshDashboardAfterLsiChange === 'function') {
                window.refreshDashboardAfterLsiChange();
            }
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    // Ekspos loader agar app.js bisa memanggil saat berpindah ke tab Penjualan LSI
    window.loadPenjualanLsiData = loadLsiData;

    document.addEventListener('DOMContentLoaded', () => {
        // Set default Tanggal Transaksi = hari ini
        if ($('lsiTanggal') && !$('lsiTanggal').value) {
            $('lsiTanggal').value = getTodayIso();
        }

        // Qty wajib numeric (hanya angka positif)
        const qtyInput = $('lsiQty');
        if (qtyInput) {
            qtyInput.addEventListener('input', (e) => {
                const digits = e.target.value.replace(/\D+/g, '');
                e.target.value = digits;
            });
            qtyInput.addEventListener('blur', (e) => {
                const n = parseInt(e.target.value, 10);
                if (Number.isNaN(n) || n < 1) {
                    e.target.value = '1';
                }
            });
        }

        // Jumlah Rp otomatis format finance (contoh: 4.500.000)
        const jumlahInput = $('lsiJumlah');
        if (jumlahInput) {
            jumlahInput.addEventListener('input', (e) => {
                e.target.value = formatFinanceInput(e.target.value);
            });
        }

        // No. WhatsApp otomatis normalisasi setelah prefix +62
        const waInput = $('lsiNoWhatsapp');
        if (waInput) {
            waInput.addEventListener('input', (e) => {
                e.target.value = normalizeWaLocal(e.target.value);
            });
            waInput.addEventListener('paste', (e) => {
                e.preventDefault();
                const pasted = (e.clipboardData || window.clipboardData)?.getData('text') || '';
                e.target.value = normalizeWaLocal(pasted);
            });
        }

        // Submit & Reset Form
        const form = $('lsiTransactionForm');
        if (form) {
            form.addEventListener('submit', handleLsiSubmit);
        }

        const btnReset = $('btnResetLsiForm');
        if (btnReset) {
            btnReset.addEventListener('click', () => resetLsiForm(false));
        }

        const btnCancelEdit = $('btnCancelLsiEdit');
        if (btnCancelEdit) {
            btnCancelEdit.addEventListener('click', () => resetLsiForm(false));
        }

        const btnRefresh = $('btnRefreshLsi');
        if (btnRefresh) {
            btnRefresh.addEventListener('click', () => loadLsiData());
        }

        // Filter daftar transaksi LSI
        const onFilterChange = () => {
            lsiState.filters.date_from = $('lsiFilterDateFrom')?.value || '';
            lsiState.filters.date_to = $('lsiFilterDateTo')?.value || '';
            lsiState.filters.sales = $('lsiFilterSales')?.value || 'ALL';
            lsiState.filters.tier_harga = $('lsiFilterTier')?.value || 'ALL';
            lsiState.pagination.page = 1;
            loadLsiData();
        };

        ['lsiFilterDateFrom', 'lsiFilterDateTo', 'lsiFilterSales', 'lsiFilterTier'].forEach((id) => {
            const el = $(id);
            if (el) el.addEventListener('change', onFilterChange);
        });

        let searchTimer = null;
        const searchEl = $('lsiFilterSearch');
        if (searchEl) {
            searchEl.addEventListener('input', (e) => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    lsiState.filters.search = e.target.value.trim();
                    lsiState.pagination.page = 1;
                    loadLsiData();
                }, 260);
            });
        }

        const btnResetFilters = $('btnResetLsiFilters');
        if (btnResetFilters) {
            btnResetFilters.addEventListener('click', () => {
                lsiState.filters = {
                    date_from: '',
                    date_to: '',
                    sales: 'ALL',
                    tier_harga: 'ALL',
                    search: '',
                };
                if ($('lsiFilterDateFrom')) $('lsiFilterDateFrom').value = '';
                if ($('lsiFilterDateTo')) $('lsiFilterDateTo').value = '';
                if ($('lsiFilterSales')) $('lsiFilterSales').value = 'ALL';
                if ($('lsiFilterTier')) $('lsiFilterTier').value = 'ALL';
                if ($('lsiFilterSearch')) $('lsiFilterSearch').value = '';
                lsiState.pagination.page = 1;
                loadLsiData();
            });
        }

        // Jika langsung dibuka lewat hash #penjualan-lsi (hindari double fetch)
        if (window.location.hash === '#penjualan-lsi' && !lsiState.isLoading && !lsiState.loadedOnce) {
            loadLsiData();
        }
    });
})();
