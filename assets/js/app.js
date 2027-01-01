/**
 * Dashboard Penjualan KLA Computer Kediri — Frontend Application
 * Vanilla JavaScript + Chart.js + PHP/MySQL REST API
 */

const API_BASE = 'api/penjualan.php';
const API_USERS = 'api/users.php';
const API_ERP_SYNC = 'api/erp_sync.php';
const CURRENT_USER = window.CURRENT_USER || { role: 'sales' };
const APP_CONFIG = window.APP_CONFIG || {
    branch_name: 'Kediri',
    branch_label: 'Cabang Kediri',
    brand_name: 'KLA Computer',
    full_name: 'KLA Computer Kediri',
    kode_cabang: 'C14',
    store_monthly_target: 2050000000,
};
const IS_SUPER_ADMIN = CURRENT_USER.role === 'super_admin';

const state = {
    filters: {
        date_from: '',
        date_to: '',
        sales: 'ALL',
        lsi_mode: 'with_lsi',
        harga_h: 'ALL',
        tipe: 'all',
        search: '',
    },
    table: {
        page: 1,
        per_page: 20,
        sort_by: 'tanggal_transaksi',
        sort_dir: 'DESC',
    },
    hargaChartMetric: 'omzet',
    lastHargaSummary: [],
    allSalesOptions: [],
    savedTargets: [],
    charts: {
        daily: null,
        harga: null,
        sales: null,
        topProducts: null,
    },
    initializedFilters: false,
    mainPeriodSubtitle: '',
    lsiActiveView: false,
    targetActiveView: false,
    targetFilter: {
        bulan: String(new Date().getMonth() + 1),
        tahun: String(new Date().getFullYear()),
    },
    targetAvailableYears: [],
    cardDates: {
        sales_summary: null,
        h2_rate: null,
        cs_kla: null,
        cs_norton: null,
        cs_sg: null,
    },
};

function getLocalTodayIso() {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function getCurrentMonthRange() {
    const now = new Date();
    const y = now.getFullYear();
    const m = now.getMonth() + 1;
    const lastDay = new Date(y, m, 0).getDate();
    const mm = String(m).padStart(2, '0');
    return {
        from: `${y}-${mm}-01`,
        to: `${y}-${mm}-${String(lastDay).padStart(2, '0')}`,
    };
}

function applyDefaultCurrentMonthFilters() {
    const { from, to } = getCurrentMonthRange();
    state.filters.date_from = from;
    state.filters.date_to = to;
    state.initializedFilters = true;
    const df = document.getElementById('filterDateFrom');
    const dt = document.getElementById('filterDateTo');
    if (df) df.value = from;
    if (dt) dt.value = to;
}

// =========================================================================
// Formatters & Helpers
// =========================================================================

const fmtIDR = (val) => {
    const num = Number(val) || 0;
    return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num);
};

const fmtNum = (val) => new Intl.NumberFormat('id-ID').format(Number(val) || 0);

const fmtPct = (val) => (Number(val) || 0).toFixed(2).replace('.', ',') + '%';

const formatAccounting = (val) => {
    const n = Math.round(Number(val) || 0);
    if (n <= 0) return '';
    return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(n);
};

const parseAccounting = (str) => {
    const digits = String(str ?? '').replace(/[^\d]/g, '');
    return digits ? Number(digits) : 0;
};

const fmtShortIDR = (val) => {
    const n = Number(val) || 0;
    if (n >= 1_000_000_000) return 'Rp ' + (n / 1_000_000_000).toFixed(1) + ' M';
    if (n >= 1_000_000) return 'Rp ' + (n / 1_000_000).toFixed(1) + ' Jt';
    if (n >= 1_000) return 'Rp ' + (n / 1_000).toFixed(0) + ' Rb';
    return 'Rp ' + n;
};

const fmtDateID = (iso) => {
    if (!iso) return '-';
    const parts = iso.split('-');
    if (parts.length !== 3) return iso;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const mIdx = parseInt(parts[1], 10) - 1;
    return `${parseInt(parts[2], 10)} ${months[mIdx] || parts[1]} ${parts[0]}`;
};

const escHtml = (str) =>
    String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

const getInitials = (name) => {
    const clean = String(name || '').replace(/-.*$/, '').trim();
    const parts = clean.split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
};

const getHargaStyle = (h) => {
    switch (h) {
        case 'H2':
            return { cls: 'badge-h2', color: '#10b981', label: 'H2 (Harga Normal / Atas)' };
        case 'H1':
            return { cls: 'badge-h1', color: '#2563eb', label: 'H1 (Harga Menengah)' };
        case 'HD':
            return { cls: 'badge-hd', color: '#f59e0b', label: 'HD (Harga Dealer)' };
        case '< HD':
            return { cls: 'badge-under-hd', color: '#ef4444', label: '< HD (Di Bawah HD / Bonus)' };
        default:
            return { cls: 'badge-other', color: '#64748b', label: h || '-' };
    }
};

const renderHargaBadge = (h) => {
    const s = getHargaStyle(h);
    return `<span class="badge-h ${s.cls}">${escHtml(h)}</span>`;
};

const showToast = (message, type = 'success') => {
    const container = document.getElementById('toastContainer');
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(8px)';
        el.style.transition = 'all 0.2s ease';
        setTimeout(() => el.remove(), 220);
    }, 3400);
};

const buildQueryParams = (extra = {}) => {
    const params = new URLSearchParams();
    Object.entries({ ...state.filters, ...extra }).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined) {
            params.set(k, v);
        }
    });
    return params.toString();
};

// =========================================================================
// API Calls
// =========================================================================

async function fetchJson(url, options = {}) {
    const res = await fetch(url, options);
    if (res.status === 401) {
        window.location.href = 'login.php';
        throw new Error('Sesi login telah berakhir.');
    }
    const data = await res.json();
    if (!res.ok || !data.success) {
        const err = new Error(data.message || 'Terjadi kesalahan saat memuat data.');
        err.errorType = data.error_type || 'general';
        throw err;
    }
    return data;
}

function setDbStatus(connected, message = '') {
    const badge = document.getElementById('dbStatusBadge');
    const text = document.getElementById('dbStatusText');
    const banner = document.getElementById('dbErrorBanner');
    const bannerMsg = document.getElementById('dbErrorMessage');

    badge.classList.remove('connected', 'error');
    if (connected) {
        badge.classList.add('connected');
        text.textContent = 'MySQL Terhubung';
        banner.classList.add('hidden');
    } else {
        badge.classList.add('error');
        text.textContent = 'MySQL Terputus';
        bannerMsg.textContent = message || 'Pastikan MySQL di XAMPP Control Panel sedang berjalan.';
        banner.classList.remove('hidden');
    }
}

async function loadErpSyncStatus() {
    if (!IS_SUPER_ADMIN) return;
    const metaEl = document.getElementById('erpSyncStatusMeta');
    const btnEl = document.getElementById('btnSyncErp');
    if (!metaEl) return;
    try {
        const res = await fetchJson(`${API_ERP_SYNC}?action=status`);
        if (!res.configured) {
            metaEl.innerHTML = 'Auto-Sync ERP: <code>Belum dikonfig</code>';
            return;
        }
        const last = res.last_sync;
        if (last && last.created_at) {
            const hhmm = String(last.created_at).slice(11, 16);
            metaEl.innerHTML = `Sync ERP: <code>${escHtml(hhmm)} WIB</code> (${fmtNum(last.total_faktur || 0)} fkt)`;
            if (btnEl) {
                btnEl.title = `Sync terakhir: ${last.created_at} (${last.rows_inserted} baris / ${last.total_faktur} faktur). Klik untuk sync sekarang.`;
            }
        } else {
            metaEl.innerHTML = `Auto-Sync ERP: <code>${escHtml(res.kode_cabang)} · ${escHtml(res.kode_marketplace)}</code>`;
        }
    } catch (_) {
        // Abaikan jika endpoint belum siap
    }
}

async function handleSyncErpNow() {
    const btn = document.getElementById('btnSyncErp');
    const navBtn = document.getElementById('navBtnSyncErp');
    const txt = document.getElementById('btnSyncErpText');
    if (btn && btn.disabled) return;

    if (btn) {
        btn.disabled = true;
        btn.classList.add('is-syncing');
    }
    if (navBtn) navBtn.disabled = true;
    if (txt) txt.textContent = 'Syncing ERP...';

    try {
        const res = await fetchJson(`${API_ERP_SYNC}?action=sync_now`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({}),
        });
        showToast(res.message || 'Sync ERP berhasil.', 'success');
        // Tetap tampilkan bulan berjalan terbaru setelah sinkronisasi ERP
        applyDefaultCurrentMonthFilters();
        await loadAllData();
        await loadErpSyncStatus();
    } catch (err) {
        showToast('Sync ERP gagal: ' + err.message, 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('is-syncing');
        }
        if (navBtn) navBtn.disabled = false;
        if (txt) txt.textContent = 'Sync ERP';
    }
}

async function loadAllData() {
    try {
        // Jalankan berurutan agar hemat Entry Processes pada shared hosting & bebas session lock
        await loadDashboardData();
        await loadTableData();
        if (IS_SUPER_ADMIN) {
            await loadUsersData();
            loadErpSyncStatus();
        }
        setDbStatus(true);
    } catch (err) {
        if (err.errorType === 'database') {
            setDbStatus(false, err.message);
        }
        showToast(err.message, 'error');
    }
}

async function loadDashboardData() {
    const qs = buildQueryParams({ action: 'dashboard' });
    const data = await fetchJson(`${API_BASE}?${qs}`);

    populateFilterOptions(data.filters);
    if (!state.targetActiveView) {
        state.savedTargets = data.targets || [];
        populateTargetSalesDropdown(data.filters?.sales || []);
    }

    renderKPI(data.kpi, data.filters, data.store_target);
    renderActiveFilterChips();

    renderDailyTrendChart(data.daily_trend);
    renderSalesBarChart(data.sales_summary);

    if (!state.cardDates.sales_summary) {
        renderSalesSummaryTable(data.sales_summary || [], data.kpi?.total_omzet || 0);
    }
    if (!state.cardDates.h2_rate) {
        renderH2RateTable(data.h2_rate_laptop || []);
    }
    if (!state.cardDates.cs_kla) {
        renderSingleCrossSellingTable('csKlaBody', 'csKlaFoot', data.cross_selling || [], 'kla_care_target', 'kla_care_real', 'kla_care_pct');
    }
    if (!state.cardDates.cs_norton) {
        renderSingleCrossSellingTable('csNortonBody', 'csNortonFoot', data.cross_selling || [], 'norton_target', 'norton_real', 'norton_pct');
    }
    if (!state.cardDates.cs_sg) {
        renderSingleCrossSellingTable('csScreenGuardBody', 'csScreenGuardFoot', data.cross_selling || [], 'screen_guard_target', 'screen_guard_real', 'screen_guard_pct');
    }

    syncRecapCardDateUI(
        state.filters.date_from || data.filters?.min_date || '',
        state.filters.date_to || data.filters?.max_date || ''
    );

    // Reload kartu yang sedang menggunakan tanggal kalender khusus agar tetap sinkron dengan filter Sales/Search global
    for (const key of Object.keys(state.cardDates)) {
        if (state.cardDates[key]) {
            await loadSingleRecapCard(key);
        }
    }
}

function syncRecapCardDateUI(globalFrom, globalTo) {
    document.querySelectorAll('.card-date-filter[data-recap-card]').forEach((wrap) => {
        const key = wrap.getAttribute('data-recap-card');
        const fromEl = wrap.querySelector('.cdf-from');
        const toEl = wrap.querySelector('.cdf-to');
        const resetBtn = wrap.querySelector('.cdf-reset');
        const custom = state.cardDates[key];

        if (custom) {
            if (fromEl) fromEl.value = custom.from || '';
            if (toEl) toEl.value = custom.to || '';
            wrap.classList.add('is-custom');
            if (resetBtn) resetBtn.classList.remove('hidden');
        } else {
            if (fromEl) fromEl.value = globalFrom || '';
            if (toEl) toEl.value = globalTo || '';
            wrap.classList.remove('is-custom');
            if (resetBtn) resetBtn.classList.add('hidden');
        }
    });
}

async function loadSingleRecapCard(cardKey) {
    const wrap = document.querySelector(`.card-date-filter[data-recap-card="${cardKey}"]`);
    if (wrap) wrap.classList.add('is-loading');

    const custom = state.cardDates[cardKey];
    const params = new URLSearchParams({ action: 'dashboard' });
    const df = custom ? custom.from : state.filters.date_from;
    const dt = custom ? custom.to : state.filters.date_to;
    if (df) params.set('date_from', df);
    if (dt) params.set('date_to', dt);
    if (state.filters.sales && state.filters.sales !== 'ALL') params.set('sales', state.filters.sales);
    if (state.filters.lsi_mode) params.set('lsi_mode', state.filters.lsi_mode);
    if (state.filters.harga_h && state.filters.harga_h !== 'ALL') params.set('harga_h', state.filters.harga_h);
    if (state.filters.tipe && state.filters.tipe !== 'all') params.set('tipe', state.filters.tipe);
    if (state.filters.search) params.set('search', state.filters.search);

    try {
        const data = await fetchJson(`${API_BASE}?${params.toString()}`);
        if (cardKey === 'sales_summary') {
            renderSalesSummaryTable(data.sales_summary || [], data.kpi?.total_omzet || 0);
        } else if (cardKey === 'h2_rate') {
            renderH2RateTable(data.h2_rate_laptop || []);
        } else if (cardKey === 'cs_kla') {
            renderSingleCrossSellingTable('csKlaBody', 'csKlaFoot', data.cross_selling || [], 'kla_care_target', 'kla_care_real', 'kla_care_pct');
        } else if (cardKey === 'cs_norton') {
            renderSingleCrossSellingTable('csNortonBody', 'csNortonFoot', data.cross_selling || [], 'norton_target', 'norton_real', 'norton_pct');
        } else if (cardKey === 'cs_sg') {
            renderSingleCrossSellingTable('csScreenGuardBody', 'csScreenGuardFoot', data.cross_selling || [], 'screen_guard_target', 'screen_guard_real', 'screen_guard_pct');
        }
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        if (wrap) wrap.classList.remove('is-loading');
    }
}

function wireRecapCardDateFilters() {
    document.querySelectorAll('.card-date-filter[data-recap-card]').forEach((wrap) => {
        const key = wrap.getAttribute('data-recap-card');
        const fromEl = wrap.querySelector('.cdf-from');
        const toEl = wrap.querySelector('.cdf-to');
        const todayBtn = wrap.querySelector('.cdf-today');
        const resetBtn = wrap.querySelector('.cdf-reset');
        if (!key || !fromEl || !toEl) return;

        const applyCardDate = (changedField) => {
            let fromVal = fromEl.value;
            let toVal = toEl.value;
            if (changedField === 'from' && fromVal && toVal && fromVal > toVal) {
                toVal = fromVal;
                toEl.value = toVal;
            } else if (changedField === 'to' && fromVal && toVal && toVal < fromVal) {
                fromVal = toVal;
                fromEl.value = fromVal;
            }
            state.cardDates[key] = { from: fromVal, to: toVal };
            wrap.classList.add('is-custom');
            if (resetBtn) resetBtn.classList.remove('hidden');
            loadSingleRecapCard(key);
        };

        fromEl.addEventListener('change', () => applyCardDate('from'));
        toEl.addEventListener('change', () => applyCardDate('to'));

        if (todayBtn) {
            todayBtn.addEventListener('click', () => {
                const today = getLocalTodayIso();
                fromEl.value = today;
                toEl.value = today;
                state.cardDates[key] = { from: today, to: today };
                wrap.classList.add('is-custom');
                if (resetBtn) resetBtn.classList.remove('hidden');
                loadSingleRecapCard(key);
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                state.cardDates[key] = null;
                syncRecapCardDateUI(state.filters.date_from, state.filters.date_to);
                loadSingleRecapCard(key);
            });
        }
    });
}

async function loadTableData() {
    const qs = buildQueryParams({
        action: 'list',
        page: state.table.page,
        per_page: state.table.per_page,
        sort_by: state.table.sort_by,
        sort_dir: state.table.sort_dir,
    });
    const res = await fetchJson(`${API_BASE}?${qs}`);
    renderTransactionsTable(res.data, res.pagination, res.totals);
    updateSortIndicators();
}

// =========================================================================
// Renderers: Filters, KPI, Harga Strip
// =========================================================================

function populateFilterOptions(filters) {
    if (!filters) return;
    state.allSalesOptions = filters.sales || [];

    const salesSelect = document.getElementById('filterSales');
    const prevSales = state.filters.sales;
    salesSelect.innerHTML = '<option value="ALL">Semua Sales</option>';
    state.allSalesOptions.forEach((name) => {
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = name;
        salesSelect.appendChild(opt);
    });
    salesSelect.value = state.allSalesOptions.includes(prevSales) ? prevSales : 'ALL';

    const datalist = document.getElementById('salesDatalist');
    datalist.innerHTML = '';
    state.allSalesOptions.forEach((name) => {
        const opt = document.createElement('option');
        opt.value = name;
        datalist.appendChild(opt);
    });

    if (!state.initializedFilters) {
        applyDefaultCurrentMonthFilters();
    }
}

function renderKPI(kpi, filters, storeTarget) {
    // Kartu Ungu Mewah: Revenue Hari Ini, H2 Rate Hari Ini & Total Unit Hari Ini
    const todayDateEl = document.getElementById('kpiTodayDatePill');
    const todayRevEl = document.getElementById('kpiTodayRevenue');
    const todayRevMetaEl = document.getElementById('kpiTodayRevenueMeta');
    const todayH2RateEl = document.getElementById('kpiTodayH2Rate');
    const todayH2DetailEl = document.getElementById('kpiTodayH2Detail');
    const todayUnitEl = document.getElementById('kpiTodayUnit');
    const todayUnitDetailEl = document.getElementById('kpiTodayUnitDetail');

    if (todayDateEl) {
        const salesTag = state.filters.sales !== 'ALL' ? ` · ${state.filters.sales}` : '';
        todayDateEl.textContent = `Hari Ini · ${fmtDateID(kpi.today_date)}${salesTag}`;
    }
    if (todayRevEl) todayRevEl.textContent = fmtIDR(kpi.today_revenue || 0);
    if (todayRevMetaEl) {
        const lsiTxNote = (kpi.today_lsi_tx || 0) > 0 ? ` · ${fmtNum(kpi.today_lsi_tx)} LSI` : '';
        todayRevMetaEl.textContent = `${fmtNum(kpi.today_faktur_count || 0)} faktur transaksi${lsiTxNote} · ${fmtNum(kpi.today_qty_all || 0)} total item`;
    }
    if (todayH2RateEl) todayH2RateEl.textContent = fmtPct(kpi.today_h2_rate_pct || 0);
    if (todayH2DetailEl) {
        todayH2DetailEl.textContent = `H2: ${fmtNum(kpi.today_h2_qty || 0)} · H1: ${fmtNum(kpi.today_h1_qty || 0)} · HD: ${fmtNum(kpi.today_hd_qty || 0)}`;
    }
    if (todayUnitEl) todayUnitEl.textContent = `${fmtNum(kpi.today_unit_laptop_tablet || 0)} Unit`;
    if (todayUnitDetailEl) {
        const lsiUnitNote = (kpi.today_lsi_qty || 0) > 0 ? ` (${fmtNum(kpi.today_lsi_qty)} LSI)` : '';
        todayUnitDetailEl.textContent = `${fmtNum(kpi.today_qty_laptop || 0)} Laptop${lsiUnitNote} · ${fmtNum(kpi.today_qty_tablet || 0)} Tablet · ${fmtNum(kpi.today_qty_prosesor || 0)} Prosesor · ${fmtNum(kpi.today_qty_pc_aio || 0)} PC/AIO`;
    }

    document.getElementById('kpiTotalOmzet').textContent = fmtIDR(kpi.total_omzet);
    document.getElementById('kpiEstimasiAkhirBulan').textContent =
        `Estimasi Akhir Bulan: ${fmtIDR(kpi.estimasi_akhir_bulan)} (${fmtNum(kpi.hari_berjalan)}/${fmtNum(kpi.total_hari_bulan)} hari)`;

    renderOnTrackAchievementCard(kpi.total_omzet || 0, storeTarget);

    document.getElementById('kpiTotalQty').textContent = fmtNum(kpi.qty_laptop_tablet) + ' Unit';
    const totalLsiNote = (kpi.lsi_qty || 0) > 0 ? ` (${fmtNum(kpi.lsi_qty)} LSI)` : '';
    const qtyDetailBase =
        `${fmtNum(kpi.qty_laptop)} Laptop${totalLsiNote} · ${fmtNum(kpi.qty_tablet)} Tablet · ${fmtNum(kpi.qty_prosesor || 0)} Prosesor · ${fmtNum(kpi.qty_pc_aio || 0)} PC/AIO`;
    const tgtQtyLap = Number(storeTarget?.qty_laptop || 0);
    document.getElementById('kpiQtyDetail').textContent =
        tgtQtyLap > 0
            ? `Target: ${fmtNum(tgtQtyLap)} Unit (${((Number(kpi.qty_laptop_tablet || 0) / tgtQtyLap) * 100).toFixed(1)}%) · ${qtyDetailBase}`
            : `${qtyDetailBase} (Semua kategori: ${fmtNum(kpi.total_qty)} qty)`;

    document.getElementById('kpiKlaServiceQty').textContent = fmtNum(kpi.kla_service_qty) + ' Unit';
    document.getElementById('kpiKlaServiceDetail').textContent =
        `${fmtIDR(kpi.kla_service_omzet)} (${fmtNum(kpi.kla_care_qty)} KLA Care · ${fmtNum(kpi.kla_protect_qty)} KLA Protect)`;

    document.getElementById('kpiTotalSales').textContent = fmtNum(kpi.total_sales) + ' Sales';
    document.getElementById('kpiTotalHari').textContent = `Dalam ${fmtNum(kpi.total_hari)} hari transaksi`;

    const fromTxt = state.filters.date_from || filters?.min_date;
    const toTxt = state.filters.date_to || filters?.max_date;
    state.mainPeriodSubtitle =
        fromTxt && toTxt
            ? `Periode ${fmtDateID(fromTxt)} — ${fmtDateID(toTxt)} · ${APP_CONFIG.branch_label}`
            : `Laporan Penjualan ${APP_CONFIG.full_name}`;
    const mainViewEl = document.getElementById('viewMainDashboard');
    if (!mainViewEl || !mainViewEl.classList.contains('hidden')) {
        document.getElementById('activePeriodLabel').textContent = state.mainPeriodSubtitle;
    }
}

function renderOnTrackAchievementCard(totalOmzet, storeTarget) {
    const STORE_TARGET = Number(storeTarget?.revenue_store) || Number(APP_CONFIG.store_monthly_target) || 2050000000;
    const now = new Date();
    const monthNum = Number(storeTarget?.periode_bulan) || (now.getMonth() + 1);
    const monthName = MONTH_NAMES_ID[monthNum] || '';
    const yearNum = Number(storeTarget?.periode_tahun) || now.getFullYear();

    const titleEl = document.getElementById('onTrackTitle');
    const subtitleEl = document.getElementById('onTrackSubtitle');
    const currentEl = document.getElementById('onTrackCurrentOmzet');
    const targetEl = document.getElementById('onTrackTargetOmzet');
    const gapLabelEl = document.getElementById('onTrackGapLabel');
    const gapValEl = document.getElementById('onTrackGapValue');
    const pctEl = document.getElementById('onTrackPct');
    const pillEl = document.getElementById('onTrackStatusPill');
    const fillEl = document.getElementById('onTrackBarFill');
    const roleEl = document.getElementById('onTrackProgressRole');
    const cardEl = document.getElementById('onTrackAchievementCard');

    if (!fillEl) return;

    const omzet = Math.max(0, Number(totalOmzet) || 0);
    const pct = STORE_TARGET > 0 ? (omzet / STORE_TARGET) * 100 : 0;
    const clampedWidth = omzet > 0 ? Math.min(100, Math.max(2.5, pct)) : 0;
    const diff = STORE_TARGET - omzet;

    if (titleEl) {
        titleEl.textContent = `On Track Achievement ${monthName} ${yearNum}`;
    }
    if (subtitleEl) {
        subtitleEl.textContent = `Pencapaian total omzet menuju target toko ${fmtIDR(STORE_TARGET)}`;
    }
    if (currentEl) currentEl.textContent = fmtIDR(omzet);
    if (targetEl) targetEl.textContent = fmtIDR(STORE_TARGET);

    if (diff > 0) {
        if (gapLabelEl) gapLabelEl.textContent = 'Sisa Menuju Target';
        if (gapValEl) {
            gapValEl.textContent = fmtIDR(diff);
            gapValEl.classList.remove('is-surplus');
        }
    } else {
        if (gapLabelEl) gapLabelEl.textContent = 'Target Tercapai · Surplus';
        if (gapValEl) {
            gapValEl.textContent = '+' + fmtIDR(Math.abs(diff));
            gapValEl.classList.add('is-surplus');
        }
    }

    if (pctEl) {
        pctEl.textContent = pct.toLocaleString('id-ID', {
            minimumFractionDigits: 1,
            maximumFractionDigits: 1,
        }) + '%';
    }

    if (pillEl) {
        pillEl.classList.remove('is-achieved', 'is-hot', 'is-warming');
        if (pct >= 100) {
            pillEl.textContent = 'Target Achieved!';
            pillEl.classList.add('is-achieved');
        } else if (pct >= 75) {
            pillEl.textContent = 'Blazing On Track';
            pillEl.classList.add('is-hot');
        } else if (pct >= 40) {
            pillEl.textContent = 'Keep Pushing';
            pillEl.classList.add('is-warming');
        } else {
            pillEl.textContent = 'Gaspol Target!';
        }
    }

    if (cardEl) {
        cardEl.classList.toggle('is-achieved', pct >= 100);
        cardEl.classList.toggle('is-empty', omzet <= 0);
    }

    fillEl.style.width = `${clampedWidth.toFixed(2)}%`;
    if (roleEl) {
        roleEl.setAttribute('aria-valuenow', Math.min(100, Math.round(pct)).toString());
    }

    const targetsWrap = document.getElementById('onTrackStoreTargets');
    if (targetsWrap) {
        const revLapTgt = Number(storeTarget?.revenue_laptop || 0);
        const revAksTgt = Number(storeTarget?.revenue_aksesoris || 0);
        const marginTgt = Number(storeTarget?.margin_store || 0);
        const qtyLapTgt = Number(storeTarget?.qty_laptop || 0);
        const hasExtraTargets = revLapTgt > 0 || revAksTgt > 0 || marginTgt > 0 || qtyLapTgt > 0;

        if (!hasExtraTargets) {
            targetsWrap.classList.add('hidden');
            targetsWrap.innerHTML = '';
        } else {
            const realLap = Number(storeTarget?.real_revenue_laptop || 0);
            const realAks = Number(storeTarget?.real_revenue_aksesoris || 0);
            const realQty = Number(storeTarget?.real_qty_laptop || 0);
            const pctTxt = (real, tgt) => (tgt > 0 ? ((real / tgt) * 100).toFixed(1) + '%' : '-');
            const pills = [];
            if (revLapTgt > 0) {
                pills.push(`
                    <div class="ost-pill">
                        <span class="ost-lbl">Rev. Laptop</span>
                        <strong class="ost-val">${fmtShortIDR(realLap)} / ${fmtShortIDR(revLapTgt)}</strong>
                        <span class="ost-pct">${pctTxt(realLap, revLapTgt)}</span>
                    </div>
                `);
            }
            if (revAksTgt > 0) {
                pills.push(`
                    <div class="ost-pill">
                        <span class="ost-lbl">Rev. Aksesoris</span>
                        <strong class="ost-val">${fmtShortIDR(realAks)} / ${fmtShortIDR(revAksTgt)}</strong>
                        <span class="ost-pct">${pctTxt(realAks, revAksTgt)}</span>
                    </div>
                `);
            }
            if (qtyLapTgt > 0) {
                pills.push(`
                    <div class="ost-pill">
                        <span class="ost-lbl">Qty Laptop</span>
                        <strong class="ost-val">${fmtNum(realQty)} / ${fmtNum(qtyLapTgt)} Unit</strong>
                        <span class="ost-pct">${pctTxt(realQty, qtyLapTgt)}</span>
                    </div>
                `);
            }
            if (marginTgt > 0) {
                pills.push(`
                    <div class="ost-pill is-margin">
                        <span class="ost-lbl">Target Margin</span>
                        <strong class="ost-val">${fmtShortIDR(marginTgt)}</strong>
                        <span class="ost-pct">${STORE_TARGET > 0 ? ((marginTgt / STORE_TARGET) * 100).toFixed(1) + '%' : '-'}</span>
                    </div>
                `);
            }
            targetsWrap.innerHTML = pills.join('');
            targetsWrap.classList.remove('hidden');
        }
    }
}

function setPenjualanLsiView(show) {
    const mainView = document.getElementById('viewMainDashboard');
    const agingView = document.getElementById('viewLaptopAging');
    const prView = document.getElementById('viewPreviewReports');
    const targetView = document.getElementById('viewTargetSales');
    const plView = document.getElementById('viewPriceList');
    const clView = document.getElementById('viewConvertionLeads');
    const grView = document.getElementById('viewRekapGoogleReview');
    const shView = document.getElementById('viewShiftHandover');
    const soaView = document.getElementById('viewReportSoa');
    const waCrmView = document.getElementById('viewWaCrm');
    const lsiView = document.getElementById('viewPenjualanLsi');
    const titleEl = document.getElementById('mainPageTitle');
    const subEl = document.getElementById('activePeriodLabel');
    const mainAct = document.getElementById('topbarMainActions');
    const agingAct = document.getElementById('topbarAgingActions');
    const plAct = document.getElementById('topbarPriceListActions');

    if (!lsiView) return;

    if (show) {
        if (!state.lsiActiveView && subEl && mainView && !mainView.classList.contains('hidden')) {
            state.mainPeriodSubtitle = subEl.textContent;
        }
        state.lsiActiveView = true;
        state.targetActiveView = false;
        if (mainView) mainView.classList.add('hidden');
        if (agingView) agingView.classList.add('hidden');
        if (prView) prView.classList.add('hidden');
        if (targetView) targetView.classList.add('hidden');
        if (plView) plView.classList.add('hidden');
        if (clView) clView.classList.add('hidden');
        if (grView) grView.classList.add('hidden');
        if (shView) shView.classList.add('hidden');
        if (soaView) soaView.classList.add('hidden');
        if (waCrmView) waCrmView.classList.add('hidden');
        if (mainAct) mainAct.classList.add('hidden');
        if (agingAct) agingAct.classList.add('hidden');
        if (plAct) plAct.classList.add('hidden');
        lsiView.classList.remove('hidden');
        if (titleEl) titleEl.textContent = 'Penjualan LSI (Laptop Second Indonesia)';
        if (subEl) subEl.textContent = `Input & Rekap Transaksi Penjualan LSI (Laptop Second Indonesia) · ${APP_CONFIG.branch_label}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        if (typeof window.loadPenjualanLsiData === 'function') {
            window.loadPenjualanLsiData();
        }
    } else if (state.lsiActiveView) {
        state.lsiActiveView = false;
        lsiView.classList.add('hidden');
    }
}

function setTargetSalesView(show) {
    const mainView = document.getElementById('viewMainDashboard');
    const agingView = document.getElementById('viewLaptopAging');
    const prView = document.getElementById('viewPreviewReports');
    const lsiView = document.getElementById('viewPenjualanLsi');
    const plView = document.getElementById('viewPriceList');
    const clView = document.getElementById('viewConvertionLeads');
    const grView = document.getElementById('viewRekapGoogleReview');
    const shView = document.getElementById('viewShiftHandover');
    const soaView = document.getElementById('viewReportSoa');
    const waCrmView = document.getElementById('viewWaCrm');
    const targetView = document.getElementById('viewTargetSales');
    const titleEl = document.getElementById('mainPageTitle');
    const subEl = document.getElementById('activePeriodLabel');
    const mainAct = document.getElementById('topbarMainActions');
    const agingAct = document.getElementById('topbarAgingActions');
    const plAct = document.getElementById('topbarPriceListActions');

    if (!targetView) return;

    if (show) {
        if (!state.targetActiveView && subEl && mainView && !mainView.classList.contains('hidden')) {
            state.mainPeriodSubtitle = subEl.textContent;
        }
        state.targetActiveView = true;
        state.lsiActiveView = false;
        if (mainView) mainView.classList.add('hidden');
        if (agingView) agingView.classList.add('hidden');
        if (prView) prView.classList.add('hidden');
        if (lsiView) lsiView.classList.add('hidden');
        if (plView) plView.classList.add('hidden');
        if (clView) clView.classList.add('hidden');
        if (grView) grView.classList.add('hidden');
        if (shView) shView.classList.add('hidden');
        if (soaView) soaView.classList.add('hidden');
        if (waCrmView) waCrmView.classList.add('hidden');
        if (mainAct) mainAct.classList.add('hidden');
        if (agingAct) agingAct.classList.add('hidden');
        if (plAct) plAct.classList.add('hidden');
        targetView.classList.remove('hidden');
        if (titleEl) titleEl.textContent = 'Isi Target Sales';
        if (subEl) subEl.textContent = 'Kelola Target Revenue & Komitmen Cross-Selling per Periode Bulan & Tahun';
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return loadTargetSalesData();
    } else if (state.targetActiveView) {
        state.targetActiveView = false;
        targetView.classList.add('hidden');
    }
    return Promise.resolve();
}

function openTargetSalesPage(preselectSalesName = '') {
    const navTarget = document.getElementById('navTargetSales');
    if (navTarget) {
        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((l) => l.classList.remove('active'));
        navTarget.classList.add('active');
        const parentGroup = navTarget.closest('.nav-group[data-nav-group]');
        if (parentGroup && parentGroup.classList.contains('collapsed')) {
            parentGroup.classList.remove('collapsed');
            const btn = parentGroup.querySelector('.nav-group-toggle');
            if (btn) btn.setAttribute('aria-expanded', 'true');
        }
    }
    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', '#target-sales');
    }
    const loadPromise = setTargetSalesView(true);
    if (preselectSalesName) {
        loadPromise.then(() => {
            const select = document.getElementById('targetNamaSales');
            if (select) {
                const exists = Array.from(select.options).some((o) => o.value === preselectSalesName);
                if (!exists) {
                    const opt = document.createElement('option');
                    opt.value = preselectSalesName;
                    opt.textContent = preselectSalesName;
                    select.appendChild(opt);
                }
                select.value = preselectSalesName;
                syncTargetFormFromSales(preselectSalesName);
            }
            const inputAll = document.getElementById('targetAllRevenue');
            if (inputAll) inputAll.focus();
        });
    }
}

function renderActiveFilterChips() {
    const wrap = document.getElementById('activeFilterChips');
    const chips = [];

    if (state.filters.sales !== 'ALL') chips.push(`Sales: ${state.filters.sales}`);
    if (state.filters.lsi_mode === 'without_lsi') chips.push('Penjualan LSI: Without LSI');
    if (state.filters.harga_h !== 'ALL') chips.push(`Harga [H]: ${state.filters.harga_h}`);
    if (state.filters.tipe === 'paid') chips.push('Tipe: Hanya Berbayar');
    if (state.filters.tipe === 'bonus') chips.push('Tipe: Hanya Bonus');
    if (state.filters.search) chips.push(`Cari: "${state.filters.search}"`);

    if (chips.length === 0) {
        wrap.innerHTML = '<span class="filter-chip-muted">Menampilkan seluruh kategori sales &amp; harga</span>';
    } else {
        wrap.innerHTML = chips.map((c) => `<span class="filter-chip">${escHtml(c)}</span>`).join('');
    }
}

// =========================================================================
// Renderers: Charts (Chart.js)
// =========================================================================

function destroyChart(key) {
    if (state.charts[key]) {
        state.charts[key].destroy();
        state.charts[key] = null;
    }
}

function renderDailyTrendChart(dailyTrend) {
    destroyChart('daily');
    const ctx = document.getElementById('chartDailyTrend');

    const labels = dailyTrend.map((d) => fmtDateID(d.tanggal_transaksi));
    const omzetData = dailyTrend.map((d) => d.total_omzet);
    const qtyLaptopTabletData = dailyTrend.map((d) => d.qty_laptop_tablet ?? 0);

    state.charts.daily = new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    type: 'bar',
                    label: 'Jumlah Omzet (Rp)',
                    data: omzetData,
                    backgroundColor: 'rgba(107, 33, 168, 0.80)',
                    hoverBackgroundColor: '#581c87',
                    borderRadius: 7,
                    maxBarThickness: 46,
                    yAxisID: 'y',
                },
                {
                    type: 'line',
                    label: 'Qty Laptop, Tablet, Prosesor & PC/AIO',
                    data: qtyLaptopTabletData,
                    borderColor: '#059669',
                    backgroundColor: '#059669',
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    tension: 0.3,
                    yAxisID: 'y1',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8 } },
                tooltip: {
                    callbacks: {
                        label: (ctxItem) =>
                            ctxItem.dataset.yAxisID === 'y'
                                ? ` Omzet: ${fmtIDR(ctxItem.raw)}`
                                : ` Qty Laptop, Tablet, Prosesor & PC/AIO: ${fmtNum(ctxItem.raw)} unit`,
                    },
                },
            },
            scales: {
                y: {
                    position: 'left',
                    beginAtZero: true,
                    grid: { color: '#f2eef9' },
                    ticks: { callback: (v) => fmtShortIDR(v) },
                },
                y1: {
                    position: 'right',
                    beginAtZero: true,
                    grid: { drawOnChartArea: false },
                    ticks: { precision: 0, callback: (v) => v + ' unit' },
                },
                x: { grid: { display: false } },
            },
        },
    });
}

function renderSalesBarChart(salesSummary) {
    destroyChart('sales');
    const ctx = document.getElementById('chartSalesBar');

    const labels = salesSummary.map((s) => s.nama_sales.replace(' - Promotor', ''));
    const data = salesSummary.map((s) => s.total_omzet);
    const palette = ['#6b21a8', '#9333ea', '#b83b9a', '#059669', '#4f46e5', '#d97706'];

    state.charts.sales = new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Total Jumlah (Rp)',
                    data,
                    backgroundColor: labels.map((_, i) => palette[i % palette.length]),
                    borderRadius: 7,
                    maxBarThickness: 36,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctxItem) => {
                            const item = salesSummary[ctxItem.dataIndex];
                            return ` Omzet: ${fmtIDR(item.total_omzet)}`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grid: { color: '#f2eef9' },
                    ticks: { callback: (v) => fmtShortIDR(v) },
                },
                y: { grid: { display: false } },
            },
        },
    });
}

// =========================================================================
// Renderers: Tables
// =========================================================================

const renderAchBadge = (pct) => {
    if (pct === null || pct === undefined) return '';
    const num = Number(pct);
    const cls = num >= 100 ? 'ach-high' : num >= 70 ? 'ach-mid' : 'ach-low';
    return `<span class="ach-badge ${cls}">${fmtPct(num)}</span>`;
};

function renderSalesSummaryTable(salesSummary, grandTotalOmzet) {
    const tbody = document.getElementById('salesSummaryBody');
    const tfoot = document.getElementById('salesSummaryFoot');
    if (!salesSummary || salesSummary.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="empty-cell">Tidak ada data sales pada filter ini.</td></tr>';
        if (tfoot) tfoot.innerHTML = '';
        return;
    }

    const totalBase = grandTotalOmzet > 0 ? grandTotalOmzet : 1;

    let sumQty = 0;
    let sumQtyLaptop = 0;
    let sumTargetQtyLaptop = 0;
    let sumOmzet = 0;
    let sumOmzetLaptop = 0;
    let sumOmzetAksesoris = 0;
    let sumTargetAll = 0;
    let sumTargetLaptop = 0;
    let sumTargetAksesoris = 0;

    tbody.innerHTML = salesSummary
        .map((s, idx) => {
            const share = ((s.total_omzet / totalBase) * 100).toFixed(1);
            const hasTarget = s.target_all_revenue > 0;
            const hasQtyTarget = (s.target_qty_laptop || 0) > 0;
            const hasAnyTarget = hasTarget || hasQtyTarget;
            const pctAll = s.pencapaian_all_pct;
            const fillClass = pctAll !== null && pctAll >= 100 ? 'fill-emerald' : pctAll !== null && pctAll < 70 ? 'fill-amber' : '';

            sumQty += s.total_qty;
            sumQtyLaptop += s.qty_laptop || 0;
            sumTargetQtyLaptop += s.target_qty_laptop || 0;
            sumOmzet += s.total_omzet;
            sumOmzetLaptop += s.omzet_laptop || 0;
            sumOmzetAksesoris += s.omzet_aksesoris || 0;
            sumTargetAll += s.target_all_revenue || 0;
            sumTargetLaptop += s.target_laptop || 0;
            sumTargetAksesoris += s.target_aksesoris || 0;

            return `
                <tr>
                    <td><strong>${idx + 1}</strong></td>
                    <td>
                        <div class="sales-cell">
                            <span class="avatar-circle">${escHtml(getInitials(s.nama_sales))}</span>
                            <div>
                                <div class="item-title">${escHtml(s.nama_sales)}</div>
                                ${IS_SUPER_ADMIN ? `
                                <div class="item-meta">
                                    <button type="button" class="btn-link-sm" data-pick-target="${escHtml(s.nama_sales)}">
                                        ${hasAnyTarget ? 'Ubah Target' : '+ Isi Target'}
                                    </button>
                                </div>` : ''}
                            </div>
                        </div>
                    </td>
                    <td class="text-right num-acct">
                        <strong>${fmtNum(s.qty_laptop || 0)} Unit</strong>
                        ${hasQtyTarget
                            ? `<div class="target-sub-val">Target: ${fmtNum(s.target_qty_laptop)} Unit ${renderAchBadge(s.pencapaian_qty_laptop_pct)}</div>`
                            : `<div class="target-sub-val">Target Qty belum diisi</div>`}
                    </td>
                    <td class="text-right num-acct">
                        <strong>${fmtIDR(s.total_omzet)}</strong>
                        ${hasTarget
                            ? `<div class="target-sub-val">Target: ${fmtIDR(s.target_all_revenue)} ${renderAchBadge(pctAll)}</div>`
                            : `<div class="target-sub-val">Target belum diisi</div>`}
                    </td>
                    <td class="text-right num-acct">
                        ${hasTarget
                            ? `<strong>${fmtIDR(s.target_laptop)}</strong>
                               <div class="target-sub-val">Real: ${fmtIDR(s.omzet_laptop)} ${renderAchBadge(s.pencapaian_laptop_pct)}</div>`
                            : `<span style="color:#94a3b8">-</span>
                               <div class="target-sub-val">Real: ${fmtIDR(s.omzet_laptop)}</div>`}
                    </td>
                    <td class="text-right num-acct">
                        ${hasTarget
                            ? `<strong>${fmtIDR(s.target_aksesoris)}</strong>
                               <div class="target-sub-val">Real: ${fmtIDR(s.omzet_aksesoris)} ${renderAchBadge(s.pencapaian_aksesoris_pct)}</div>`
                            : `<span style="color:#94a3b8">-</span>
                               <div class="target-sub-val">Real: ${fmtIDR(s.omzet_aksesoris)}</div>`}
                    </td>
                </tr>
            `;
        })
        .join('');

    tbody.querySelectorAll('[data-pick-target]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const name = btn.getAttribute('data-pick-target');
            focusTargetSalesForm(name);
        });
    });

    if (tfoot) {
        const teamPctQtyLap = sumTargetQtyLaptop > 0 ? (sumQtyLaptop / sumTargetQtyLaptop) * 100 : null;
        const teamPctAll = sumTargetAll > 0 ? (sumOmzet / sumTargetAll) * 100 : null;
        const teamPctLap = sumTargetLaptop > 0 ? (sumOmzetLaptop / sumTargetLaptop) * 100 : null;
        const teamPctAcc = sumTargetAksesoris > 0 ? (sumOmzetAksesoris / sumTargetAksesoris) * 100 : null;

        tfoot.innerHTML = `
            <tr class="summary-row">
                <td colspan="2"><strong>Total Tim Sales</strong></td>
                <td class="text-right num-acct">
                    <strong>${fmtNum(sumQtyLaptop)} Unit</strong>
                    ${sumTargetQtyLaptop > 0 ? `<div class="target-sub-val">Target: ${fmtNum(sumTargetQtyLaptop)} Unit ${renderAchBadge(teamPctQtyLap)}</div>` : ''}
                </td>
                <td class="text-right num-acct">
                    <strong>${fmtIDR(sumOmzet)}</strong>
                    ${sumTargetAll > 0 ? `<div class="target-sub-val">Target: ${fmtIDR(sumTargetAll)} ${renderAchBadge(teamPctAll)}</div>` : ''}
                </td>
                <td class="text-right num-acct">
                    <strong>${sumTargetLaptop > 0 ? fmtIDR(sumTargetLaptop) : '-'}</strong>
                    <div class="target-sub-val">Real: ${fmtIDR(sumOmzetLaptop)} ${teamPctLap !== null ? renderAchBadge(teamPctLap) : ''}</div>
                </td>
                <td class="text-right num-acct">
                    <strong>${sumTargetAksesoris > 0 ? fmtIDR(sumTargetAksesoris) : '-'}</strong>
                    <div class="target-sub-val">Real: ${fmtIDR(sumOmzetAksesoris)} ${teamPctAcc !== null ? renderAchBadge(teamPctAcc) : ''}</div>
                </td>
            </tr>
        `;
    }
}

function renderH2RateTable(rows) {
    const tbody = document.getElementById('h2RateBody');
    const tfoot = document.getElementById('h2RateFoot');
    if (!tbody) return;

    if (!rows || rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="empty-cell">Tidak ada transaksi kategori Laptop pada filter ini.</td></tr>';
        if (tfoot) tfoot.innerHTML = '';
        return;
    }

    let totHd = 0;
    let totHdOnly = 0;
    let totUnderHd = 0;
    let totH1 = 0;
    let totH2 = 0;
    let totQty = 0;

    tbody.innerHTML = rows
        .map((r, idx) => {
            totHd += r.hd;
            totHdOnly += r.hd_only || 0;
            totUnderHd += r.under_hd || 0;
            totH1 += r.h1;
            totH2 += r.h2;
            totQty += r.qty;

            const hdTitle = r.under_hd > 0 ? `HD: ${r.hd_only} · < HD: ${r.under_hd}` : `HD: ${r.hd_only}`;
            return `
                <tr>
                    <td><strong>${idx + 1}</strong></td>
                    <td>
                        <div class="sales-cell">
                            <span class="avatar-circle">${escHtml(getInitials(r.nama_sales))}</span>
                            <div class="item-title">${escHtml(r.nama_sales)}</div>
                        </div>
                    </td>
                    <td class="text-right num-acct"><strong>${fmtNum(r.hd)}</strong></td>
                    <td class="text-right num-acct"><strong>${fmtNum(r.h1)}</strong></td>
                    <td class="text-right num-acct"><strong>${fmtNum(r.h2)}</strong></td>
                    <td class="text-right num-acct"><strong>${fmtNum(r.qty)}</strong></td>
                    <td class="text-right num-acct"><span class="badge-h badge-hd">${fmtPct(r.pct_hd)}</span></td>
                    <td class="text-right num-acct"><span class="badge-h badge-h1">${fmtPct(r.pct_h1)}</span></td>
                    <td class="text-right num-acct"><span class="badge-h badge-h2">${fmtPct(r.pct_h2)}</span></td>
                </tr>
            `;
        })
        .join('');

    if (tfoot) {
        const totPctHd = totQty > 0 ? (totHd / totQty) * 100 : 0;
        const totPctH1 = totQty > 0 ? (totH1 / totQty) * 100 : 0;
        const totPctH2 = totQty > 0 ? (totH2 / totQty) * 100 : 0;

        tfoot.innerHTML = `
            <tr class="summary-row">
                <td colspan="2"><strong>Total Keseluruhan</strong></td>
                <td class="text-right num-acct"><strong>${fmtNum(totHd)}</strong></td>
                <td class="text-right num-acct"><strong>${fmtNum(totH1)}</strong></td>
                <td class="text-right num-acct"><strong>${fmtNum(totH2)}</strong></td>
                <td class="text-right num-acct"><strong>${fmtNum(totQty)}</strong></td>
                <td class="text-right num-acct"><span class="badge-h badge-hd">${fmtPct(totPctHd)}</span></td>
                <td class="text-right num-acct"><span class="badge-h badge-h1">${fmtPct(totPctH1)}</span></td>
                <td class="text-right num-acct"><span class="badge-h badge-h2">${fmtPct(totPctH2)}</span></td>
            </tr>
        `;
    }
}

function renderSingleCrossSellingTable(bodyId, footId, rows, targetKey, realKey, pctKey) {
    const tbody = document.getElementById(bodyId);
    const tfoot = document.getElementById(footId);
    if (!tbody) return;

    if (!rows || rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">Tidak ada data sales pada filter ini.</td></tr>';
        if (tfoot) tfoot.innerHTML = '';
        return;
    }

    let totTarget = 0;
    let totReal = 0;

    tbody.innerHTML = rows
        .map((r) => {
            const target = Number(r[targetKey]) || 0;
            const real = Number(r[realKey]) || 0;
            const pct = r[pctKey];
            totTarget += target;
            totReal += real;

            const shortName = r.nama_sales.replace(' - Promotor', '');
            return `
                <tr>
                    <td>
                        <div class="item-title" title="${escHtml(r.nama_sales)}">${escHtml(shortName)}</div>
                    </td>
                    <td class="text-right num-acct">
                        ${target > 0 ? `<strong>${fmtNum(target)}</strong>` : '<span style="color:#94a3b8">-</span>'}
                    </td>
                    <td class="text-right num-acct"><strong>${fmtNum(real)}</strong></td>
                    <td class="text-right num-acct">
                        ${target > 0 && pct !== null ? renderAchBadge(pct) : '<span style="color:#94a3b8">-</span>'}
                    </td>
                </tr>
            `;
        })
        .join('');

    if (tfoot) {
        const totPct = totTarget > 0 ? (totReal / totTarget) * 100 : null;
        tfoot.innerHTML = `
            <tr class="summary-row">
                <td><strong>Total</strong></td>
                <td class="text-right num-acct">${totTarget > 0 ? `<strong>${fmtNum(totTarget)}</strong>` : '<span style="color:#94a3b8">-</span>'}</td>
                <td class="text-right num-acct"><strong>${fmtNum(totReal)}</strong></td>
                <td class="text-right num-acct">${totPct !== null ? renderAchBadge(totPct) : '<span style="color:#94a3b8">-</span>'}</td>
            </tr>
        `;
    }
}

function renderCrossSellingCards(rows) {
    renderSingleCrossSellingTable('csKlaBody', 'csKlaFoot', rows, 'kla_care_target', 'kla_care_real', 'kla_care_pct');
    renderSingleCrossSellingTable('csNortonBody', 'csNortonFoot', rows, 'norton_target', 'norton_real', 'norton_pct');
    renderSingleCrossSellingTable('csScreenGuardBody', 'csScreenGuardFoot', rows, 'screen_guard_target', 'screen_guard_real', 'screen_guard_pct');
}

// =========================================================================
// Menu: Isi Target Sales (Standalone View + Filter Periode Bulan & Tahun)
// =========================================================================

const MONTH_NAMES_ID = [
    '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];
const MONTH_SHORT_ID = [
    '', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

function getTargetPeriodLabel(bulan, tahun) {
    const bAll = String(bulan) === 'ALL';
    const tAll = String(tahun) === 'ALL';
    if (!bAll && !tAll) {
        return `${MONTH_NAMES_ID[Number(bulan)] || bulan} ${tahun}`;
    }
    if (bAll && !tAll) {
        return `Semua Bulan · ${tahun}`;
    }
    if (!bAll && tAll) {
        return `${MONTH_NAMES_ID[Number(bulan)] || bulan} · Semua Tahun`;
    }
    return 'Semua Periode';
}

function populateTargetYearSelects(yearsList) {
    const nowYear = new Date().getFullYear();
    const yearSet = new Set([nowYear - 1, nowYear, nowYear + 1]);
    (yearsList || []).forEach((y) => {
        const yi = Number(y);
        if (yi >= 2000 && yi <= 2100) yearSet.add(yi);
    });
    if (state.targetFilter.tahun !== 'ALL') {
        const fy = Number(state.targetFilter.tahun);
        if (fy >= 2000 && fy <= 2100) yearSet.add(fy);
    }
    const sortedYears = Array.from(yearSet).sort((a, b) => b - a);
    state.targetAvailableYears = sortedYears;

    const filterYearEl = document.getElementById('targetFilterTahun');
    if (filterYearEl) {
        filterYearEl.innerHTML = sortedYears.map((y) => `<option value="${y}">${y}</option>`).join('')
            + '<option value="ALL">Semua Tahun</option>';
        filterYearEl.value = String(state.targetFilter.tahun);
    }

    const formYearEl = document.getElementById('targetPeriodeTahun');
    if (formYearEl) {
        const prevFormYear = formYearEl.value || (state.targetFilter.tahun !== 'ALL' ? String(state.targetFilter.tahun) : String(nowYear));
        formYearEl.innerHTML = sortedYears.map((y) => `<option value="${y}">${y}</option>`).join('');
        formYearEl.value = sortedYears.includes(Number(prevFormYear)) ? String(prevFormYear) : String(nowYear);
    }
}

function updateTargetPeriodLabels() {
    const label = getTargetPeriodLabel(state.targetFilter.bulan, state.targetFilter.tahun);
    const pill = document.getElementById('targetActivePeriodPill');
    const badge = document.getElementById('targetListPeriodBadge');
    if (pill) pill.textContent = `Periode: ${label}`;
    if (badge) badge.textContent = label;
}

function syncFormPeriodWithFilter() {
    const now = new Date();
    const formBulanEl = document.getElementById('targetPeriodeBulan');
    const formTahunEl = document.getElementById('targetPeriodeTahun');
    if (formBulanEl) {
        formBulanEl.value = state.targetFilter.bulan !== 'ALL'
            ? String(state.targetFilter.bulan)
            : String(now.getMonth() + 1);
    }
    if (formTahunEl) {
        const targetY = state.targetFilter.tahun !== 'ALL'
            ? String(state.targetFilter.tahun)
            : String(now.getFullYear());
        if (!Array.from(formTahunEl.options).some((o) => o.value === targetY)) {
            const opt = document.createElement('option');
            opt.value = targetY;
            opt.textContent = targetY;
            formTahunEl.appendChild(opt);
        }
        formTahunEl.value = targetY;
    }
}

async function loadTargetSalesData() {
    if (!IS_SUPER_ADMIN) return;
    const params = new URLSearchParams({
        action: 'targets',
        bulan: String(state.targetFilter.bulan),
        tahun: String(state.targetFilter.tahun),
    });
    try {
        const res = await fetchJson(`${API_BASE}?${params.toString()}`);
        state.savedTargets = res.data || [];
        populateTargetYearSelects(res.available_years || []);
        populateTargetSalesDropdown(res.sales || state.allSalesOptions || []);
        updateTargetPeriodLabels();
        renderSavedTargetsTable(state.savedTargets);

        const selSales = document.getElementById('targetNamaSales')?.value || '';
        if (selSales) {
            syncTargetFormFromSales(selSales);
        }
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function populateTargetSalesDropdown(salesList) {
    const select = document.getElementById('targetNamaSales');
    if (!select) return;
    const prevVal = select.value;
    select.innerHTML = '<option value="">-- Pilih Nama Sales --</option>';
    (salesList || []).forEach((name) => {
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = name;
        select.appendChild(opt);
    });
    if (prevVal && (salesList || []).includes(prevVal)) {
        select.value = prevVal;
    }
}

function updateTargetSplitDisplay(rawNumericValue) {
    const val = Math.max(0, Math.round(Number(rawNumericValue) || 0));
    const laptop = Math.round(val * 0.90);
    const aksesoris = Math.round(val * 0.10);

    document.getElementById('targetLaptop').value = val > 0 ? formatAccounting(laptop) : '0';
    document.getElementById('targetAksesoris').value = val > 0 ? formatAccounting(aksesoris) : '0';
}

function syncTargetFormFromSales(namaSales) {
    const inputAll = document.getElementById('targetAllRevenue');
    const inputQtyLap = document.getElementById('targetQtyLaptop');
    const inputKla = document.getElementById('targetKlaCare');
    const inputNorton = document.getElementById('targetNorton');
    const inputSg = document.getElementById('targetScreenGuard');
    const formBulan = Number(document.getElementById('targetPeriodeBulan')?.value || 0);
    const formTahun = Number(document.getElementById('targetPeriodeTahun')?.value || 0);

    const found = state.savedTargets.find(
        (t) => t.nama_sales === namaSales
            && (!formBulan || Number(t.periode_bulan) === formBulan)
            && (!formTahun || Number(t.periode_tahun) === formTahun)
    );
    if (found) {
        if (found.target_all_revenue > 0) {
            inputAll.value = formatAccounting(found.target_all_revenue);
            updateTargetSplitDisplay(found.target_all_revenue);
        } else {
            inputAll.value = '';
            updateTargetSplitDisplay(0);
        }
        if (inputQtyLap) inputQtyLap.value = found.target_qty_laptop > 0 ? found.target_qty_laptop : '';
        inputKla.value = found.target_kla_care > 0 ? found.target_kla_care : '';
        inputNorton.value = found.target_norton > 0 ? found.target_norton : '';
        inputSg.value = found.target_screen_guard > 0 ? found.target_screen_guard : '';
    } else {
        inputAll.value = '';
        updateTargetSplitDisplay(0);
        if (inputQtyLap) inputQtyLap.value = '';
        inputKla.value = '';
        inputNorton.value = '';
        inputSg.value = '';
    }
}

function focusTargetSalesForm(namaSales) {
    // Sinkronkan filter periode target dengan filter tanggal dashboard aktif jika tersedia
    const refDate = state.filters.date_from || state.filters.date_to;
    if (refDate && /^\d{4}-\d{2}-\d{2}$/.test(refDate)) {
        const [y, m] = refDate.split('-');
        state.targetFilter.bulan = String(Number(m));
        state.targetFilter.tahun = String(Number(y));
        const fb = document.getElementById('targetFilterBulan');
        const ft = document.getElementById('targetFilterTahun');
        if (fb) fb.value = state.targetFilter.bulan;
        if (ft) ft.value = state.targetFilter.tahun;
        syncFormPeriodWithFilter();
    }
    openTargetSalesPage(namaSales || '');
}

function renderSavedTargetsTable(targets) {
    const tbody = document.getElementById('savedTargetsBody');
    const tfoot = document.getElementById('savedTargetsFoot');
    if (!tbody) return;

    if (!targets || targets.length === 0) {
        const lbl = getTargetPeriodLabel(state.targetFilter.bulan, state.targetFilter.tahun);
        tbody.innerHTML = `<tr><td colspan="10" class="empty-cell">Belum ada target sales untuk periode ${escHtml(lbl)}. Pilih sales dan isi target di samping.</td></tr>`;
        if (tfoot) tfoot.innerHTML = '';
        return;
    }

    let sumAll = 0;
    let sumLap = 0;
    let sumAcc = 0;
    let sumQtyLap = 0;
    let sumKla = 0;
    let sumNorton = 0;
    let sumSg = 0;

    tbody.innerHTML = targets
        .map((t) => {
            sumAll += t.target_all_revenue;
            sumLap += t.target_laptop;
            sumAcc += t.target_aksesoris;
            sumQtyLap += t.target_qty_laptop || 0;
            sumKla += t.target_kla_care || 0;
            sumNorton += t.target_norton || 0;
            sumSg += t.target_screen_guard || 0;
            const periodeShort = `${MONTH_SHORT_ID[Number(t.periode_bulan)] || t.periode_bulan} ${t.periode_tahun}`;
            return `
                <tr>
                    <td class="nowrap"><span class="badge-target-period">${escHtml(periodeShort)}</span></td>
                    <td><span class="item-title">${escHtml(t.nama_sales)}</span></td>
                    <td class="text-right num-acct"><strong>${t.target_all_revenue > 0 ? fmtIDR(t.target_all_revenue) : '-'}</strong></td>
                    <td class="text-right num-acct">${t.target_laptop > 0 ? fmtIDR(t.target_laptop) : '-'}</td>
                    <td class="text-right num-acct">${t.target_aksesoris > 0 ? fmtIDR(t.target_aksesoris) : '-'}</td>
                    <td class="text-right num-acct">${t.target_qty_laptop > 0 ? `${fmtNum(t.target_qty_laptop)} Unit` : '-'}</td>
                    <td class="text-right num-acct">${t.target_kla_care > 0 ? fmtNum(t.target_kla_care) : '-'}</td>
                    <td class="text-right num-acct">${t.target_norton > 0 ? fmtNum(t.target_norton) : '-'}</td>
                    <td class="text-right num-acct">${t.target_screen_guard > 0 ? fmtNum(t.target_screen_guard) : '-'}</td>
                    <td class="text-center">
                        <div class="action-group">
                            <button type="button" class="btn-icon" title="Edit Target" data-edit-target-id="${t.id}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            </button>
                            <button type="button" class="btn-icon btn-danger" title="Hapus Target" data-delete-target="${t.id}" data-delete-name="${escHtml(t.nama_sales)}" data-delete-period="${escHtml(periodeShort)}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        })
        .join('');

    tbody.querySelectorAll('[data-edit-target-id]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = Number(btn.getAttribute('data-edit-target-id'));
            const row = targets.find((item) => item.id === id);
            if (!row) return;

            const formBulanEl = document.getElementById('targetPeriodeBulan');
            const formTahunEl = document.getElementById('targetPeriodeTahun');
            const salesEl = document.getElementById('targetNamaSales');

            if (formBulanEl) formBulanEl.value = String(row.periode_bulan);
            if (formTahunEl) {
                const yStr = String(row.periode_tahun);
                if (!Array.from(formTahunEl.options).some((o) => o.value === yStr)) {
                    const opt = document.createElement('option');
                    opt.value = yStr;
                    opt.textContent = yStr;
                    formTahunEl.appendChild(opt);
                }
                formTahunEl.value = yStr;
            }
            if (salesEl) {
                if (!Array.from(salesEl.options).some((o) => o.value === row.nama_sales)) {
                    const opt = document.createElement('option');
                    opt.value = row.nama_sales;
                    opt.textContent = row.nama_sales;
                    salesEl.appendChild(opt);
                }
                salesEl.value = row.nama_sales;
            }
            syncTargetFormFromSales(row.nama_sales);
            document.getElementById('targetAllRevenue')?.focus();
        });
    });

    tbody.querySelectorAll('[data-delete-target]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = Number(btn.getAttribute('data-delete-target'));
            const name = btn.getAttribute('data-delete-name');
            const periodTxt = btn.getAttribute('data-delete-period') || '';
            if (!confirm(`Hapus target sales untuk ${name} (${periodTxt})?`)) return;
            try {
                const res = await fetchJson(`${API_BASE}?action=delete_target`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id }),
                });
                showToast(res.message, 'success');
                if (document.getElementById('targetNamaSales').value === name) {
                    document.getElementById('targetAllRevenue').value = '';
                    const qtyLapEl = document.getElementById('targetQtyLaptop');
                    if (qtyLapEl) qtyLapEl.value = '';
                    document.getElementById('targetKlaCare').value = '';
                    document.getElementById('targetNorton').value = '';
                    document.getElementById('targetScreenGuard').value = '';
                    updateTargetSplitDisplay(0);
                }
                await loadTargetSalesData();
                loadDashboardData();
            } catch (err) {
                showToast(err.message, 'error');
            }
        });
    });

    if (tfoot) {
        tfoot.innerHTML = `
            <tr class="summary-row">
                <td colspan="2"><strong>Total (${targets.length} Target)</strong></td>
                <td class="text-right num-acct"><strong>${sumAll > 0 ? fmtIDR(sumAll) : '-'}</strong></td>
                <td class="text-right num-acct"><strong>${sumLap > 0 ? fmtIDR(sumLap) : '-'}</strong></td>
                <td class="text-right num-acct"><strong>${sumAcc > 0 ? fmtIDR(sumAcc) : '-'}</strong></td>
                <td class="text-right num-acct"><strong>${sumQtyLap > 0 ? `${fmtNum(sumQtyLap)} Unit` : '-'}</strong></td>
                <td class="text-right num-acct"><strong>${sumKla > 0 ? fmtNum(sumKla) : '-'}</strong></td>
                <td class="text-right num-acct"><strong>${sumNorton > 0 ? fmtNum(sumNorton) : '-'}</strong></td>
                <td class="text-right num-acct"><strong>${sumSg > 0 ? fmtNum(sumSg) : '-'}</strong></td>
                <td></td>
            </tr>
        `;
    }
}

async function handleTargetSalesSubmit(e) {
    e.preventDefault();
    const namaSales = document.getElementById('targetNamaSales').value.trim();
    const periodeBulan = parseInt(document.getElementById('targetPeriodeBulan')?.value || '0', 10);
    const periodeTahun = parseInt(document.getElementById('targetPeriodeTahun')?.value || '0', 10);
    const targetAll = parseAccounting(document.getElementById('targetAllRevenue').value);
    const targetQtyLaptop = Math.max(0, parseInt(document.getElementById('targetQtyLaptop')?.value || '0', 10) || 0);
    const targetKlaCare = Math.max(0, parseInt(document.getElementById('targetKlaCare').value || '0', 10) || 0);
    const targetNorton = Math.max(0, parseInt(document.getElementById('targetNorton').value || '0', 10) || 0);
    const targetScreenGuard = Math.max(0, parseInt(document.getElementById('targetScreenGuard').value || '0', 10) || 0);

    if (!namaSales) {
        showToast('Silakan pilih Nama Sales terlebih dahulu.', 'error');
        return;
    }
    if (!periodeBulan || periodeBulan < 1 || periodeBulan > 12 || !periodeTahun || periodeTahun < 2000) {
        showToast('Silakan pilih Periode Bulan dan Tahun yang valid.', 'error');
        return;
    }
    if (targetAll <= 0 && targetQtyLaptop <= 0 && targetKlaCare <= 0 && targetNorton <= 0 && targetScreenGuard <= 0) {
        showToast('Masukkan minimal satu nilai target lebih dari 0.', 'error');
        return;
    }

    const btn = document.getElementById('btnSaveTarget');
    btn.disabled = true;
    try {
        const res = await fetchJson(`${API_BASE}?action=save_target`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                nama_sales: namaSales,
                periode_bulan: periodeBulan,
                periode_tahun: periodeTahun,
                target_all_revenue: targetAll,
                target_qty_laptop: targetQtyLaptop,
                target_kla_care: targetKlaCare,
                target_norton: targetNorton,
                target_screen_guard: targetScreenGuard,
            }),
        });
        showToast(res.message, 'success');
        // Pastikan filter daftar menampilkan periode yang baru disimpan jika filter spesifik berbeda
        if (state.targetFilter.bulan !== 'ALL' && Number(state.targetFilter.bulan) !== periodeBulan) {
            state.targetFilter.bulan = String(periodeBulan);
            const fb = document.getElementById('targetFilterBulan');
            if (fb) fb.value = state.targetFilter.bulan;
        }
        if (state.targetFilter.tahun !== 'ALL' && Number(state.targetFilter.tahun) !== periodeTahun) {
            state.targetFilter.tahun = String(periodeTahun);
            const ft = document.getElementById('targetFilterTahun');
            if (ft) ft.value = state.targetFilter.tahun;
        }
        await loadTargetSalesData();
        loadDashboardData();
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.disabled = false;
    }
}

function renderTransactionsTable(rows, pagination, totals) {
    const tbody = document.getElementById('transactionsBody');
    const startNo = (pagination.page - 1) * pagination.per_page;

    document.getElementById('tableCountInfo').textContent =
        `Total ${fmtNum(pagination.total_rows)} baris transaksi ditemukan`;
    document.getElementById('footerTotalQty').textContent = fmtNum(totals.qty);
    document.getElementById('footerTotalJumlah').textContent = fmtIDR(totals.jumlah);

    if (!rows || rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">Tidak ada transaksi yang cocok dengan filter pencarian.</td></tr>';
    } else {
        tbody.innerHTML = rows
            .map((r, idx) => {
                const subMeta = [r.no_faktur, r.nama_customer].filter(Boolean).join(' · ');
                const bonusBadge = r.jumlah <= 0 ? '<span class="badge-bonus">Bonus</span>' : '';
                const snClean = String(r.sn || '').trim();
                const snHtml = snClean && snClean !== '-'
                    ? `<div class="tx-sn-row"><span class="tx-sn-label">SN:</span> <code class="aging-sn-code tx-sn-code">${escHtml(snClean)}</code></div>`
                    : '';
                return `
                    <tr>
                        <td>${startNo + idx + 1}</td>
                        <td><span class="item-title">${escHtml(r.nama_sales)}</span></td>
                        <td style="white-space:nowrap">${fmtDateID(r.tanggal_transaksi)}</td>
                        <td>
                            <div class="item-title">${escHtml(r.nama_barang)} ${bonusBadge}</div>
                            ${snHtml}
                            ${subMeta ? `<div class="item-meta">${escHtml(subMeta)}</div>` : ''}
                        </td>
                        <td class="text-right"><strong>${fmtNum(r.qty)}</strong></td>
                        <td class="text-right" style="white-space:nowrap"><strong>${fmtIDR(r.jumlah)}</strong></td>
                        <td class="text-center">${renderHargaBadge(r.harga_h)}</td>
                        <td class="text-center">
                            ${IS_SUPER_ADMIN ? `
                            <div class="action-group">
                                <button type="button" class="btn-icon" title="Edit Transaksi" data-edit-id="${r.id}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                </button>
                                <button type="button" class="btn-icon btn-danger" title="Hapus Transaksi" data-delete-id="${r.id}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                                </button>
                            </div>` : '<span style="color:#94a3b8">-</span>'}
                        </td>
                    </tr>
                `;
            })
            .join('');

        // Bind edit/delete events
        const rowMap = new Map(rows.map((r) => [r.id, r]));
        tbody.querySelectorAll('[data-edit-id]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-edit-id'));
                openEditModal(rowMap.get(id));
            });
        });
        tbody.querySelectorAll('[data-delete-id]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-delete-id'));
                handleDeleteTransaction(rowMap.get(id));
            });
        });
    }

    renderPagination(pagination);
}

function renderPagination(p) {
    const startItem = p.total_rows === 0 ? 0 : (p.page - 1) * p.per_page + 1;
    const endItem = Math.min(p.total_rows, p.page * p.per_page);
    document.getElementById('paginationInfo').textContent =
        `Menampilkan ${fmtNum(startItem)}–${fmtNum(endItem)} dari ${fmtNum(p.total_rows)} data (Hal. ${p.page}/${p.total_pages})`;

    const wrap = document.getElementById('paginationControls');
    const buttons = [];

    buttons.push(`<button class="page-btn" data-page="${p.page - 1}" ${p.page <= 1 ? 'disabled' : ''}>&laquo; Prev</button>`);

    const maxVisible = 5;
    let start = Math.max(1, p.page - Math.floor(maxVisible / 2));
    let end = Math.min(p.total_pages, start + maxVisible - 1);
    start = Math.max(1, end - maxVisible + 1);

    for (let i = start; i <= end; i++) {
        buttons.push(`<button class="page-btn ${i === p.page ? 'active' : ''}" data-page="${i}">${i}</button>`);
    }

    buttons.push(`<button class="page-btn" data-page="${p.page + 1}" ${p.page >= p.total_pages ? 'disabled' : ''}>Next &raquo;</button>`);
    wrap.innerHTML = buttons.join('');

    wrap.querySelectorAll('[data-page]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = Number(btn.getAttribute('data-page'));
            if (target >= 1 && target <= p.total_pages && target !== state.table.page) {
                state.table.page = target;
                loadTableData();
            }
        });
    });
}

function updateSortIndicators() {
    document.querySelectorAll('#transactionsTable th.sortable').forEach((th) => {
        th.classList.remove('sort-asc', 'sort-desc');
        if (th.getAttribute('data-sort') === state.table.sort_by) {
            th.classList.add(state.table.sort_dir === 'ASC' ? 'sort-asc' : 'sort-desc');
        }
    });
}

// =========================================================================
// Modals & CRUD Handlers
// =========================================================================

function openModal(id) {
    document.getElementById(id).classList.remove('hidden');
}

function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
}

function openCreateModal() {
    document.getElementById('modalTitle').textContent = 'Tambah Data Transaksi';
    document.getElementById('transactionForm').reset();
    document.getElementById('txId').value = '';
    document.getElementById('txTanggal').value = state.filters.date_to || new Date().toISOString().slice(0, 10);
    document.getElementById('txQty').value = 1;
    document.getElementById('txJumlah').value = 0;
    document.getElementById('txHargaH').value = 'H2';
    document.getElementById('txKelompok').value = 'LAP - LAPTOP';
    openModal('transactionModal');
}

function openEditModal(row) {
    if (!row) return;
    document.getElementById('modalTitle').textContent = 'Edit Data Transaksi';
    document.getElementById('txId').value = row.id;
    document.getElementById('txNamaSales').value = row.nama_sales;
    document.getElementById('txTanggal').value = row.tanggal_transaksi;
    document.getElementById('txNamaBarang').value = row.nama_barang;
    const txSnEl = document.getElementById('txSn');
    if (txSnEl) txSnEl.value = row.sn || '';
    document.getElementById('txQty').value = row.qty;
    document.getElementById('txJumlah').value = Math.round(row.jumlah);
    document.getElementById('txHargaH').value = row.harga_h;
    document.getElementById('txKelompok').value = row.kelompok || '';
    document.getElementById('txNoFaktur').value = row.no_faktur || '';
    document.getElementById('txCustomer').value = row.nama_customer || '';
    openModal('transactionModal');
}

async function handleTransactionSubmit(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSaveTransaction');
    btn.disabled = true;

    const id = document.getElementById('txId').value;
    const payload = {
        id: id ? Number(id) : undefined,
        nama_sales: document.getElementById('txNamaSales').value.trim(),
        tanggal_transaksi: document.getElementById('txTanggal').value,
        nama_barang: document.getElementById('txNamaBarang').value.trim(),
        sn: (document.getElementById('txSn')?.value || '').trim(),
        qty: Number(document.getElementById('txQty').value),
        jumlah: Number(document.getElementById('txJumlah').value),
        harga_h: document.getElementById('txHargaH').value,
        kelompok: document.getElementById('txKelompok').value.trim(),
        no_faktur: document.getElementById('txNoFaktur').value.trim(),
        nama_customer: document.getElementById('txCustomer').value.trim(),
    };

    try {
        const action = id ? 'update' : 'create';
        const res = await fetchJson(`${API_BASE}?action=${action}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        closeModal('transactionModal');
        showToast(res.message, 'success');
        await loadAllData();
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.disabled = false;
    }
}

async function handleDeleteTransaction(row) {
    if (!row) return;
    const ok = confirm(`Hapus transaksi "${row.nama_barang}" oleh ${row.nama_sales} (${fmtIDR(row.jumlah)})?`);
    if (!ok) return;

    try {
        const res = await fetchJson(`${API_BASE}?action=delete`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: row.id }),
        });
        showToast(res.message, 'success');
        await loadAllData();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// =========================================================================
// Upload Excel / CSV (SheetJS) & Sinkronisasi Akurat (No. Faktur + Tanggal)
// =========================================================================

const excelState = {
    workbook: null,
    filename: '',
    rawMatrix: [],
    headerRowIndex: 0,
    headers: [],
    mapping: {},
    parsedRecords: [],
    lastPreview: null,
};

const COLUMN_ALIASES = {
    nama_sales: ['nama sales', 'sales', 'salesman', 'promotor', 'nama promotor'],
    tanggal_transaksi: ['tanggal', 'tanggal transaksi', 'tgl', 'tgl transaksi', 'date', 'tanggal nota'],
    no_faktur: ['no. faktur', 'no faktur', 'no_faktur', 'faktur', 'invoice', 'no nota', 'nota'],
    nama_barang: ['nama barang', 'barang', 'produk', 'nama produk', 'item', 'deskripsi'],
    qty: ['qty', 'kuantitas', 'jumlah unit', 'unit'],
    jumlah: ['jumlah', 'total', 'omzet', 'revenue', 'grand total', 'nilai', 'total penjualan'],
    harga_h: ['h', 'harga', 'harga [kolom h]', 'harga_h', 'kategori harga', 'tier harga', 'kolom h'],
    kelompok: ['kelompok', 'kategori', 'category', 'grup', 'group'],
    nama_customer: ['nama customer', 'customer', 'pelanggan', 'pembeli'],
    merk: ['merk', 'brand', 'merek'],
    sn: ['sn', 'serial number', 'no. sn', 'no sn', 'no_sn', 'serial'],
};

function decodeHtmlEntities(str) {
    if (!str || !String(str).includes('&')) return String(str ?? '');
    const txt = document.createElement('textarea');
    txt.innerHTML = String(str);
    return txt.value;
}

function normalizeExcelDate(val) {
    if (val === null || val === undefined || val === '') return '';

    if (typeof val === 'number' && typeof XLSX !== 'undefined' && XLSX.SSF && XLSX.SSF.parse_date_code) {
        const d = XLSX.SSF.parse_date_code(val);
        if (d && d.y && d.m && d.d) {
            return `${String(d.y).padStart(4, '0')}-${String(d.m).padStart(2, '0')}-${String(d.d).padStart(2, '0')}`;
        }
    }

    if (val instanceof Date && !isNaN(val.getTime())) {
        const y = val.getFullYear();
        const m = String(val.getMonth() + 1).padStart(2, '0');
        const d = String(val.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    const s = String(val).trim();
    if (!s || s.toUpperCase() === 'NAN') return '';

    // YYYY-MM-DD (atau dengan jam)
    const isoMatch = s.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})/);
    if (isoMatch) {
        return `${isoMatch[1]}-${isoMatch[2].padStart(2, '0')}-${isoMatch[3].padStart(2, '0')}`;
    }

    // DD/MM/YYYY atau DD-MM-YYYY
    const idMatch = s.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
    if (idMatch) {
        return `${idMatch[3]}-${idMatch[2].padStart(2, '0')}-${idMatch[1].padStart(2, '0')}`;
    }

    // Fallback parse Date
    const parsed = new Date(s);
    if (!isNaN(parsed.getTime())) {
        return `${parsed.getFullYear()}-${String(parsed.getMonth() + 1).padStart(2, '0')}-${String(parsed.getDate()).padStart(2, '0')}`;
    }

    return '';
}

function normalizeExcelNumber(val) {
    if (typeof val === 'number') return isFinite(val) ? val : 0;
    const s = String(val ?? '').trim();
    if (!s || s.toUpperCase() === 'NAN') return 0;

    let clean = s.replace(/[Rp\s]/gi, '');
    // Jika format Indonesia dengan titik ribuan dan koma desimal (misal 10.500.000,50)
    if (/^\-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(clean)) {
        clean = clean.replace(/\./g, '').replace(',', '.');
    } else if (/^\-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(clean)) {
        // Format US dengan koma ribuan (misal 10,500,000.00)
        clean = clean.replace(/,/g, '');
    } else {
        clean = clean.replace(/,/g, '');
    }

    const n = Number(clean);
    return isFinite(n) ? n : 0;
}

function detectHeaderRow(matrix) {
    let bestIdx = 0;
    let bestScore = -1;
    const scanLimit = Math.min(matrix.length, 15);

    for (let i = 0; i < scanLimit; i++) {
        const row = matrix[i];
        if (!Array.isArray(row)) continue;
        const cells = row.map((c) => String(c ?? '').replace(/^\uFEFF/, '').trim().toLowerCase());
        let score = 0;
        Object.values(COLUMN_ALIASES).forEach((aliases) => {
            if (aliases.some((a) => cells.includes(a))) {
                score++;
            }
        });
        if (score > bestScore) {
            bestScore = score;
            bestIdx = i;
        }
    }
    return bestIdx;
}

function autoMapColumns(headers) {
    const normalizedHeaders = headers.map((h) => String(h ?? '').replace(/^\uFEFF/, '').trim().toLowerCase());
    const mapping = {};

    Object.entries(COLUMN_ALIASES).forEach(([field, aliases]) => {
        let foundIdx = -1;
        for (const alias of aliases) {
            const idx = normalizedHeaders.indexOf(alias);
            if (idx !== -1) {
                foundIdx = idx;
                break;
            }
        }
        mapping[field] = foundIdx;
    });
    return mapping;
}

function populateMappingDropdowns() {
    const details = document.getElementById('columnMappingDetails');
    const badge = document.getElementById('mappingStatusBadge');
    details.classList.remove('hidden');

    const selects = document.querySelectorAll('#columnMappingGrid .map-select');
    const requiredFields = ['nama_sales', 'tanggal_transaksi', 'nama_barang', 'qty', 'jumlah'];
    let missingRequired = 0;

    selects.forEach((sel) => {
        const field = sel.getAttribute('data-field');
        sel.innerHTML = '<option value="-1">-- Tidak Dipetakan --</option>';
        excelState.headers.forEach((h, idx) => {
            const label = String(h ?? '').trim() || `Kolom ${idx + 1}`;
            const opt = document.createElement('option');
            opt.value = String(idx);
            opt.textContent = `${label} (Kol. ${idx + 1})`;
            sel.appendChild(opt);
        });
        const mappedIdx = excelState.mapping[field] ?? -1;
        sel.value = String(mappedIdx);
        if (requiredFields.includes(field) && mappedIdx === -1) {
            missingRequired++;
        }
    });

    if (missingRequired > 0) {
        badge.textContent = `${missingRequired} Kolom Wajib Belum Cocok — Pilih Manual`;
        badge.classList.add('badge-warn');
        details.open = true;
    } else {
        badge.textContent = 'Semua Kolom Otomatis Terdeteksi';
        badge.classList.remove('badge-warn');
        details.open = false;
    }
}

function extractRecordsFromMapping() {
    const m = excelState.mapping;
    const getCell = (row, idx) => (idx >= 0 && idx < row.length ? row[idx] : '');
    const records = [];

    for (let i = excelState.headerRowIndex + 1; i < excelState.rawMatrix.length; i++) {
        const row = excelState.rawMatrix[i];
        if (!Array.isArray(row) || row.every((c) => c === null || c === undefined || String(c).trim() === '')) {
            continue;
        }

        const sales = String(getCell(row, m.nama_sales) ?? '').replace(/\s+/g, ' ').trim();
        const barang = decodeHtmlEntities(String(getCell(row, m.nama_barang) ?? '').trim());
        const tanggal = normalizeExcelDate(getCell(row, m.tanggal_transaksi));

        if (!sales || sales.toUpperCase() === 'NAN' || !barang || barang.toUpperCase() === 'NAN' || !tanggal) {
            continue;
        }

        const qtyRaw = normalizeExcelNumber(getCell(row, m.qty));
        const jumlahRaw = normalizeExcelNumber(getCell(row, m.jumlah));
        const hargaH = String(getCell(row, m.harga_h) ?? '').trim() || '-';
        const noFaktur = String(getCell(row, m.no_faktur) ?? '').trim();
        const kelompok = String(getCell(row, m.kelompok) ?? '').trim();
        const customer = String(getCell(row, m.nama_customer) ?? '').trim();
        const merk = String(getCell(row, m.merk) ?? '').trim();
        const snRaw = String(getCell(row, m.sn) ?? '').trim();
        const snClean = snRaw && snRaw !== '-' && snRaw.toUpperCase() !== 'NAN' ? snRaw : '';

        records.push({
            nama_sales: sales,
            tanggal_transaksi: tanggal,
            nama_barang: barang,
            qty: qtyRaw > 0 ? Math.round(qtyRaw) : 1,
            jumlah: Math.max(0, Math.round(jumlahRaw * 100) / 100),
            harga_h: hargaH.toUpperCase() === 'NAN' ? '-' : hargaH,
            no_faktur: noFaktur && noFaktur.toUpperCase() !== 'NAN' ? noFaktur : '',
            kelompok: kelompok && kelompok.toUpperCase() !== 'NAN' ? kelompok : '',
            nama_customer: customer && customer.toUpperCase() !== 'NAN' ? customer : '',
            merk: merk && merk.toUpperCase() !== 'NAN' ? merk : '',
            sn: snClean,
        });
    }

    excelState.parsedRecords = records;
    return records;
}

function getSelectedSyncMode() {
    const checked = document.querySelector('#importForm input[name="sync_mode"]:checked');
    return checked ? checked.value : 'faktur_date';
}

async function runSyncPreview() {
    const panel = document.getElementById('syncPreviewPanel');
    const submitBtn = document.getElementById('btnSubmitImport');
    const parseStatus = document.getElementById('excelParseStatus');
    const records = extractRecordsFromMapping();

    if (records.length === 0) {
        panel.classList.add('hidden');
        submitBtn.disabled = true;
        if (parseStatus) parseStatus.textContent = '0 baris valid — cek pemetaan kolom';
        return;
    }

    if (parseStatus) parseStatus.textContent = `${fmtNum(records.length)} baris valid terbaca`;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Menganalisis data...';

    try {
        const res = await fetchJson(`${API_BASE}?action=preview_sync`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                sync_mode: getSelectedSyncMode(),
                rows: records,
            }),
        });

        excelState.lastPreview = res.preview;
        renderSyncPreview(res.preview, res.sample || []);
        panel.classList.remove('hidden');
        submitBtn.disabled = false;
        submitBtn.textContent = `Terapkan & Update (${fmtNum(res.preview.valid_rows)} Baris)`;
    } catch (err) {
        panel.classList.add('hidden');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Terapkan & Update Database';
        showToast(err.message, 'error');
    }
}

function renderSyncPreview(p, sampleRows) {
    const rangeBadge = document.getElementById('previewDateRangeBadge');
    rangeBadge.textContent =
        p.date_from && p.date_to
            ? `${fmtDateID(p.date_from)} — ${fmtDateID(p.date_to)} (${p.total_days} hari)`
            : '-';

    document.getElementById('syncStatsGrid').innerHTML = `
        <div class="sync-stat-box">
            <div class="sync-stat-label">Data di File Excel</div>
            <div class="sync-stat-value">${fmtNum(p.valid_rows)} Baris</div>
            <div class="sync-stat-sub">${fmtNum(p.total_faktur)} No. Faktur (${fmtNum(p.faktur_existing)} update · ${fmtNum(p.faktur_new)} baru)</div>
        </div>
        <div class="sync-stat-box">
            <div class="sync-stat-label">Dampak ke Database</div>
            <div class="sync-stat-value">${fmtNum(p.rows_to_replace)} Diperbarui</div>
            <div class="sync-stat-sub">${fmtNum(p.rows_untouched)} baris periode lain tetap aman</div>
        </div>
        <div class="sync-stat-box">
            <div class="sync-stat-label">Total Omzet File</div>
            <div class="sync-stat-value">${fmtIDR(p.total_omzet)}</div>
            <div class="sync-stat-sub">Cocokkan dengan total di Excel</div>
        </div>
        <div class="sync-stat-box">
            <div class="sync-stat-label">Qty Laptop, Tablet, Prosesor &amp; PC/AIO</div>
            <div class="sync-stat-value">${fmtNum(p.qty_laptop_tablet)} Unit</div>
            <div class="sync-stat-sub">Total semua item: ${fmtNum(p.total_qty_all)} qty</div>
        </div>
    `;

    const warnEl = document.getElementById('syncNewSalesWarning');
    if (p.new_sales && p.new_sales.length > 0) {
        warnEl.innerHTML = `<strong>Perhatian — Nama Sales Baru Terdeteksi:</strong> ${p.new_sales.map(escHtml).join(', ')}. Pastikan ejaan sudah sama dengan daftar sales agar Target Sales tetap terhubung.`;
        warnEl.classList.remove('hidden');
    } else {
        warnEl.classList.add('hidden');
    }

    const sampleBody = document.getElementById('syncSampleBody');
    sampleBody.innerHTML = sampleRows
        .map(
            (r) => `
            <tr>
                <td style="white-space:nowrap">${fmtDateID(r.tanggal_transaksi)}</td>
                <td style="white-space:nowrap">${escHtml(r.no_faktur || '-')}</td>
                <td>${escHtml(r.nama_sales)}</td>
                <td>${escHtml(r.nama_barang)}</td>
                <td class="text-right">${fmtNum(r.qty)}</td>
                <td class="text-right num-acct">${fmtIDR(r.jumlah)}</td>
                <td class="text-center">${renderHargaBadge(r.harga_h)}</td>
            </tr>
        `
        )
        .join('');
}

function loadSheetFromWorkbook(sheetName) {
    if (!excelState.workbook) return;
    const sheet = excelState.workbook.Sheets[sheetName];
    if (!sheet) return;

    const matrix = XLSX.utils.sheet_to_json(sheet, { header: 1, raw: true, defval: '' });
    excelState.rawMatrix = matrix;
    excelState.headerRowIndex = detectHeaderRow(matrix);
    excelState.headers = Array.isArray(matrix[excelState.headerRowIndex])
        ? matrix[excelState.headerRowIndex].map((h) => String(h ?? '').trim())
        : [];
    excelState.mapping = autoMapColumns(excelState.headers);

    populateMappingDropdowns();
    runSyncPreview();
}

async function handleExcelFileSelected(file) {
    if (!file) return;
    if (typeof XLSX === 'undefined') {
        showToast('Library pembaca Excel (SheetJS) gagal dimuat. Pastikan koneksi internet aktif saat membuka halaman.', 'error');
        return;
    }

    excelState.filename = file.name;
    document.getElementById('dropzoneFileName').textContent = file.name;
    document.getElementById('dropzoneFileMeta').textContent =
        `${(file.size / 1024).toFixed(1)} KB · Membaca file...`;

    try {
        const buffer = await file.arrayBuffer();
        const wb = XLSX.read(buffer, { type: 'array', cellDates: false });
        excelState.workbook = wb;

        const sheetNames = wb.SheetNames || [];
        if (sheetNames.length === 0) {
            throw new Error('File Excel tidak memiliki sheet yang dapat dibaca.');
        }

        const sheetWrap = document.getElementById('sheetSelectorWrap');
        const sheetSel = document.getElementById('excelSheetSelect');
        sheetSel.innerHTML = '';
        sheetNames.forEach((name) => {
            const opt = document.createElement('option');
            opt.value = name;
            opt.textContent = name;
            sheetSel.appendChild(opt);
        });
        sheetWrap.classList.remove('hidden');

        document.getElementById('dropzoneFileMeta').textContent =
            `${(file.size / 1024).toFixed(1)} KB · ${sheetNames.length} sheet ditemukan`;

        loadSheetFromWorkbook(sheetNames[0]);
    } catch (err) {
        showToast('Gagal membaca file Excel: ' + err.message, 'error');
    }
}

async function loadImportLogs() {
    try {
        const res = await fetchJson(`${API_BASE}?action=import_logs`);
        const logs = res.data || [];
        document.getElementById('importLogsCount').textContent = `${logs.length} riwayat`;
        const tbody = document.getElementById('importLogsBody');
        if (logs.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="empty-cell">Belum ada riwayat upload.</td></tr>';
            return;
        }
        tbody.innerHTML = logs
            .map(
                (l) => `
                <tr>
                    <td style="white-space:nowrap">${escHtml(l.created_at)}</td>
                    <td><strong>${escHtml(l.filename)}</strong></td>
                    <td style="white-space:nowrap">${l.date_from && l.date_to ? `${fmtDateID(l.date_from)} – ${fmtDateID(l.date_to)}` : '-'}</td>
                    <td class="text-right">${fmtNum(l.total_faktur)}</td>
                    <td class="text-right">${fmtNum(l.rows_replaced)} / <strong>${fmtNum(l.rows_inserted)}</strong></td>
                    <td class="text-right num-acct">${fmtIDR(l.total_omzet)}</td>
                </tr>
            `
            )
            .join('');
    } catch (_) {
        // abaikan jika DB belum terkoneksi
    }
}

function openExcelImportModal() {
    excelState.workbook = null;
    excelState.filename = '';
    excelState.rawMatrix = [];
    excelState.parsedRecords = [];
    excelState.lastPreview = null;

    document.getElementById('importForm').reset();
    document.getElementById('excelFileInput').value = '';
    document.getElementById('dropzoneFileName').textContent = 'Klik atau tarik file Excel (.xlsx / .xls / .csv) ke sini';
    document.getElementById('dropzoneFileMeta').innerHTML =
        'Mendukung format <code>report-laba-rugi-per-nota_*.xlsx</code> maupun file Excel dari sumber lain';
    document.getElementById('sheetSelectorWrap').classList.add('hidden');
    document.getElementById('columnMappingDetails').classList.add('hidden');
    document.getElementById('syncPreviewPanel').classList.add('hidden');
    const submitBtn = document.getElementById('btnSubmitImport');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Terapkan & Update Database';

    openModal('importModal');
    loadImportLogs();
}

async function handleImportSubmit(e) {
    e.preventDefault();
    if (!excelState.parsedRecords.length) {
        showToast('Pilih file Excel terlebih dahulu.', 'error');
        return;
    }

    const mode = getSelectedSyncMode();
    if (mode === 'replace_all') {
        const ok = confirm('Anda memilih "Ganti Seluruh Database". Semua data transaksi lama akan dihapus dan diganti dengan isi file ini. Lanjutkan?');
        if (!ok) return;
    }

    const btn = document.getElementById('btnSubmitImport');
    btn.disabled = true;
    btn.textContent = 'Menyinkronkan ke MySQL...';

    try {
        const res = await fetchJson(`${API_BASE}?action=sync_excel`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                filename: excelState.filename || 'upload-excel.xlsx',
                sync_mode: mode,
                rows: excelState.parsedRecords,
            }),
        });
        closeModal('importModal');
        state.initializedFilters = false;
        state.filters.date_from = '';
        state.filters.date_to = '';
        document.getElementById('filterDateFrom').value = '';
        document.getElementById('filterDateTo').value = '';
        state.table.page = 1;
        showToast(res.message, 'success');
        await loadAllData();
    } catch (err) {
        showToast(err.message, 'error');
        btn.disabled = false;
        btn.textContent = 'Terapkan & Update Database';
    }
}

async function handleResetSeed() {
    const ok = confirm('Kembalikan seluruh data database ke 210 baris awal dari file laporan CSV? Perubahan manual akan ditimpa.');
    if (!ok) return;

    try {
        const res = await fetchJson(`${API_BASE}?action=reset_seed`, { method: 'POST' });
        state.initializedFilters = false;
        resetFilters(false);
        showToast(res.message, 'success');
        await loadAllData();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function resetFilters(triggerReload = true) {
    const { from, to } = getCurrentMonthRange();
    state.filters.date_from = from;
    state.filters.date_to = to;
    state.filters.sales = 'ALL';
    state.filters.lsi_mode = 'with_lsi';
    state.filters.harga_h = 'ALL';
    state.filters.tipe = 'all';
    state.filters.search = '';
    state.table.page = 1;
    state.initializedFilters = true;

    document.getElementById('filterDateFrom').value = from;
    document.getElementById('filterDateTo').value = to;
    document.getElementById('filterSales').value = 'ALL';
    const lsiModeEl = document.getElementById('filterLsiMode');
    if (lsiModeEl) lsiModeEl.value = 'with_lsi';
    document.getElementById('filterSearch').value = '';

    Object.keys(state.cardDates).forEach((k) => {
        state.cardDates[k] = null;
    });
    syncRecapCardDateUI(from, to);

    if (triggerReload) loadAllData();
}

// =========================================================================
// Menu: Kelola User Sales (Khusus Super Admin)
// =========================================================================

let cachedUsersList = [];

function populateUserSalesDropdown(salesList) {
    const sel = document.getElementById('usrNamaSales');
    if (!sel) return;
    const prev = sel.value;
    sel.innerHTML = '<option value="">-- Tidak Dihubungkan --</option>';
    (salesList || []).forEach((name) => {
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = name;
        sel.appendChild(opt);
    });
    if ((salesList || []).includes(prev)) {
        sel.value = prev;
    }
}

async function loadUsersData() {
    if (!IS_SUPER_ADMIN) return;
    const tbody = document.getElementById('usersTableBody');
    if (!tbody) return;
    try {
        const res = await fetchJson(`${API_USERS}?action=list`);
        cachedUsersList = res.data || [];
        populateUserSalesDropdown(res.sales || state.allSalesOptions);
        renderUsersTable(cachedUsersList);
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="8" class="empty-cell">${escHtml(err.message)}</td></tr>`;
    }
}

function renderUsersTable(users) {
    const tbody = document.getElementById('usersTableBody');
    if (!tbody) return;
    if (!users || users.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">Belum ada data user.</td></tr>';
        return;
    }

    tbody.innerHTML = users
        .map((u, idx) => {
            const isAdmin = u.role === 'super_admin';
            const isCs = u.role === 'cs';
            const roleBadge = isAdmin
                ? '<span class="badge-h badge-role-admin">Super Admin</span>'
                : isCs
                ? '<span class="badge-h badge-role-cs">User CS</span>'
                : '<span class="badge-h badge-role-sales">User Sales</span>';
            const statusBadge = u.is_active
                ? '<span class="badge-h badge-h2">Aktif</span>'
                : '<span class="badge-h badge-under-hd">Nonaktif</span>';

            return `
                <tr>
                    <td><strong>${idx + 1}</strong></td>
                    <td><strong>@${escHtml(u.username)}</strong></td>
                    <td>${escHtml(u.nama_lengkap)}</td>
                    <td>${u.nama_sales ? escHtml(u.nama_sales) : '<span style="color:#94a3b8">-</span>'}</td>
                    <td class="text-center">${roleBadge}</td>
                    <td class="text-center">${statusBadge}</td>
                    <td style="white-space:nowrap">${u.last_login_at ? escHtml(u.last_login_at) : '<span style="color:#94a3b8">Belum pernah</span>'}</td>
                    <td class="text-center">
                        ${isAdmin ? '<span style="color:#94a3b8;font-size:11.5px">Terlindungi</span>' : `
                        <div class="action-group">
                            <button type="button" class="btn-icon" title="Edit Akun" data-edit-user="${u.id}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            </button>
                            <button type="button" class="btn-icon btn-danger" title="Hapus Akun" data-delete-user="${u.id}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                            </button>
                        </div>`}
                    </td>
                </tr>
            `;
        })
        .join('');

    const uMap = new Map(users.map((u) => [u.id, u]));
    tbody.querySelectorAll('[data-edit-user]').forEach((btn) => {
        btn.addEventListener('click', () => {
            openEditUserModal(uMap.get(Number(btn.getAttribute('data-edit-user'))));
        });
    });
    tbody.querySelectorAll('[data-delete-user]').forEach((btn) => {
        btn.addEventListener('click', () => {
            handleDeleteUser(uMap.get(Number(btn.getAttribute('data-delete-user'))));
        });
    });
}

function syncUserModalRoleFields(role) {
    const isCs = role === 'cs';
    const salesGroup = document.getElementById('usrNamaSalesGroup');
    const salesSel = document.getElementById('usrNamaSales');
    const helpEl = document.getElementById('usrRoleHelp');
    if (salesGroup) {
        salesGroup.classList.toggle('hidden', isCs);
    }
    if (isCs && salesSel) {
        salesSel.value = '';
    }
    if (helpEl) {
        helpEl.textContent = isCs
            ? 'User CS hanya dapat melihat Kartu Pencapaian Hari Ini, On Track Achievement Store, List Laptop Aging, dan Price List.'
            : 'User Sales dapat melihat Pencapaian Sales, Report Harian, List Laptop Aging, Price List, dan Edit Profil.';
    }
}

function openCreateUserModal() {
    document.getElementById('userModalTitle').textContent = 'Tambah Akun';
    document.getElementById('userForm').reset();
    document.getElementById('usrId').value = '';
    document.getElementById('usrIsActive').value = '1';
    const roleEl = document.getElementById('usrRole');
    if (roleEl) roleEl.value = 'sales';
    document.getElementById('usrPassword').required = true;
    document.getElementById('usrPwdReq').style.display = '';
    document.getElementById('usrPwdHelp').textContent = 'Minimal 6 karakter.';
    populateUserSalesDropdown(state.allSalesOptions);
    syncUserModalRoleFields('sales');
    openModal('userModal');
}

function openEditUserModal(user) {
    if (!user) return;
    const roleVal = user.role === 'cs' ? 'cs' : 'sales';
    document.getElementById('userModalTitle').textContent = roleVal === 'cs' ? 'Edit User CS' : 'Edit User Sales';
    document.getElementById('usrId').value = user.id;
    document.getElementById('usrUsername').value = user.username;
    document.getElementById('usrNamaLengkap').value = user.nama_lengkap;
    document.getElementById('usrIsActive').value = user.is_active ? '1' : '0';
    const roleEl = document.getElementById('usrRole');
    if (roleEl) roleEl.value = roleVal;
    populateUserSalesDropdown(state.allSalesOptions);
    document.getElementById('usrNamaSales').value = roleVal === 'cs' ? '' : (user.nama_sales || '');
    syncUserModalRoleFields(roleVal);
    document.getElementById('usrPassword').value = '';
    document.getElementById('usrPassword').required = false;
    document.getElementById('usrPwdReq').style.display = 'none';
    document.getElementById('usrPwdHelp').textContent = 'Kosongkan jika tidak ingin mengganti password.';
    openModal('userModal');
}

async function handleUserFormSubmit(e) {
    e.preventDefault();
    const id = document.getElementById('usrId').value;
    const roleVal = document.getElementById('usrRole')?.value || 'sales';
    const payload = {
        id: id ? Number(id) : undefined,
        username: document.getElementById('usrUsername').value.trim(),
        nama_lengkap: document.getElementById('usrNamaLengkap').value.trim(),
        role: roleVal,
        nama_sales: roleVal === 'cs' ? '' : document.getElementById('usrNamaSales').value,
        is_active: Number(document.getElementById('usrIsActive').value) === 1,
        password: document.getElementById('usrPassword').value,
    };

    const btn = document.getElementById('btnSaveUser');
    btn.disabled = true;
    try {
        const action = id ? 'update' : 'create';
        const res = await fetchJson(`${API_USERS}?action=${action}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        closeModal('userModal');
        showToast(res.message, 'success');
        await loadUsersData();
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.disabled = false;
    }
}

async function handleDeleteUser(user) {
    if (!user) return;
    const roleTxt = user.role === 'cs' ? 'User CS' : 'User Sales';
    const ok = confirm(`Hapus ${roleTxt} "${user.nama_lengkap}" (@${user.username})? Akun ini tidak akan bisa login lagi.`);
    if (!ok) return;

    try {
        const res = await fetchJson(`${API_USERS}?action=delete`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: user.id }),
        });
        showToast(res.message, 'success');
        await loadUsersData();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// =========================================================================
// Event Wiring & Bootstrap
// =========================================================================

window.refreshDashboardAfterLsiChange = () => {
    if (typeof loadDashboardData === 'function') {
        loadDashboardData();
    }
};

document.addEventListener('DOMContentLoaded', () => {
    // Sidebar mobile drawer
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleSidebar = (open) => {
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('show', open);
        document.body.classList.toggle('sidebar-open-lock', open);
    };
    document.getElementById('btnOpenSidebar').addEventListener('click', () => toggleSidebar(true));
    document.getElementById('btnCloseSidebar').addEventListener('click', () => toggleSidebar(false));
    backdrop.addEventListener('click', () => toggleSidebar(false));

    // Sidebar collapsible menu groups (persist state in localStorage)
    const SIDEBAR_GROUPS_KEY = 'kla_sidebar_groups';
    let savedGroupState = {};
    try {
        savedGroupState = JSON.parse(localStorage.getItem(SIDEBAR_GROUPS_KEY) || '{}') || {};
    } catch {
        savedGroupState = {};
    }

    const persistGroupState = () => {
        try {
            localStorage.setItem(SIDEBAR_GROUPS_KEY, JSON.stringify(savedGroupState));
        } catch {
            // Ignore storage quota / private mode errors
        }
    };

    document.querySelectorAll('.sidebar-nav .nav-group[data-nav-group]').forEach((group) => {
        const key = group.getAttribute('data-nav-group');
        const toggleBtn = group.querySelector('.nav-group-toggle');
        if (!key || !toggleBtn) return;

        const hasActive = Boolean(group.querySelector('.nav-item.active'));
        const isCollapsed = Boolean(savedGroupState[key]) && !hasActive;
        group.classList.toggle('collapsed', isCollapsed);
        toggleBtn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');

        toggleBtn.addEventListener('click', () => {
            const nowCollapsed = group.classList.toggle('collapsed');
            toggleBtn.setAttribute('aria-expanded', nowCollapsed ? 'false' : 'true');
            savedGroupState[key] = nowCollapsed;
            persistGroupState();
        });
    });

    // Sidebar section highlight & Penjualan LSI view switching
    document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
        link.addEventListener('click', (e) => {
            document.querySelectorAll('.sidebar-nav a.nav-item').forEach((l) => l.classList.remove('active'));
            link.classList.add('active');
            const parentGroup = link.closest('.nav-group[data-nav-group]');
            if (parentGroup && parentGroup.classList.contains('collapsed')) {
                parentGroup.classList.remove('collapsed');
                const btn = parentGroup.querySelector('.nav-group-toggle');
                if (btn) btn.setAttribute('aria-expanded', 'true');
                const key = parentGroup.getAttribute('data-nav-group');
                if (key) {
                    savedGroupState[key] = false;
                    persistGroupState();
                }
            }

            const sec = link.getAttribute('data-section');
            if (sec === 'penjualan-lsi') {
                e.preventDefault();
                setTargetSalesView(false);
                setPenjualanLsiView(true);
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', '#penjualan-lsi');
                }
            } else if (sec === 'target-sales') {
                e.preventDefault();
                setPenjualanLsiView(false);
                setTargetSalesView(true);
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', '#target-sales');
                }
            } else if (sec !== 'laptop-aging' && sec !== 'preview-report-sales' && sec !== 'price-list' && sec !== 'convertion-leads' && sec !== 'rekap-google-review' && sec !== 'shift-handover' && sec !== 'report-soa' && sec !== 'wa-crm' && sec !== 'target-store' && sec !== 'pl-komponen-pc') {
                const wasStandalone = state.lsiActiveView || state.targetActiveView;
                setPenjualanLsiView(false);
                setTargetSalesView(false);
                if (wasStandalone) {
                    const mainView = document.getElementById('viewMainDashboard');
                    const mainAct = document.getElementById('topbarMainActions');
                    const titleEl = document.getElementById('mainPageTitle');
                    const subEl = document.getElementById('activePeriodLabel');
                    if (mainView) mainView.classList.remove('hidden');
                    if (mainAct) mainAct.classList.remove('hidden');
                    if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                    if (subEl && state.mainPeriodSubtitle) subEl.textContent = state.mainPeriodSubtitle;

                    const href = link.getAttribute('href');
                    if (href && href.startsWith('#')) {
                        const target = document.querySelector(href);
                        if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                    }
                }
            } else {
                setPenjualanLsiView(false);
                setTargetSalesView(false);
            }

            toggleSidebar(false);
        });
    });

    // Filters
    const onFilterChange = () => {
        state.filters.date_from = document.getElementById('filterDateFrom').value;
        state.filters.date_to = document.getElementById('filterDateTo').value;
        state.filters.sales = document.getElementById('filterSales').value;
        state.filters.lsi_mode = document.getElementById('filterLsiMode')?.value || 'with_lsi';
        state.table.page = 1;
        loadAllData();
    };

    ['filterDateFrom', 'filterDateTo', 'filterSales', 'filterLsiMode'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', onFilterChange);
    });

    let searchTimer = null;
    document.getElementById('filterSearch').addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.filters.search = e.target.value.trim();
            state.table.page = 1;
            loadAllData();
        }, 280);
    });

    document.getElementById('btnResetFilters').addEventListener('click', () => resetFilters(true));
    document.getElementById('btnRetryConnect').addEventListener('click', () => loadAllData());

    // Table sorting
    document.querySelectorAll('#transactionsTable th.sortable').forEach((th) => {
        th.addEventListener('click', () => {
            const col = th.getAttribute('data-sort');
            if (state.table.sort_by === col) {
                state.table.sort_dir = state.table.sort_dir === 'ASC' ? 'DESC' : 'ASC';
            } else {
                state.table.sort_by = col;
                state.table.sort_dir = col === 'nama_sales' || col === 'nama_barang' ? 'ASC' : 'DESC';
            }
            state.table.page = 1;
            loadTableData();
        });
    });

    document.getElementById('perPageSelect').addEventListener('change', (e) => {
        state.table.per_page = Number(e.target.value);
        state.table.page = 1;
        loadTableData();
    });

    // Action buttons (topbar + sidebar — hanya ada untuk Super Admin)
    const btnAddTx = document.getElementById('btnAddTransaction');
    if (btnAddTx) btnAddTx.addEventListener('click', openCreateModal);

    const navBtnAdd = document.getElementById('navBtnAdd');
    if (navBtnAdd) {
        navBtnAdd.addEventListener('click', () => {
            toggleSidebar(false);
            openCreateModal();
        });
    }

    const btnImport = document.getElementById('btnImportCsv');
    if (btnImport) btnImport.addEventListener('click', openExcelImportModal);

    const navBtnImport = document.getElementById('navBtnImport');
    if (navBtnImport) {
        navBtnImport.addEventListener('click', () => {
            toggleSidebar(false);
            openExcelImportModal();
        });
    }

    const btnSyncErp = document.getElementById('btnSyncErp');
    if (btnSyncErp) btnSyncErp.addEventListener('click', handleSyncErpNow);

    const navBtnSyncErp = document.getElementById('navBtnSyncErp');
    if (navBtnSyncErp) {
        navBtnSyncErp.addEventListener('click', () => {
            toggleSidebar(false);
            handleSyncErpNow();
        });
    }

    // Dropzone & Excel Upload wiring
    const dropzone = document.getElementById('excelDropzone');
    const excelInput = document.getElementById('excelFileInput');
    const btnPickExcel = document.getElementById('btnPickExcel');
    if (dropzone && excelInput && btnPickExcel) {
        btnPickExcel.addEventListener('click', (e) => {
            e.stopPropagation();
            excelInput.click();
        });
        dropzone.addEventListener('click', () => excelInput.click());
        dropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropzone.classList.add('drag-over');
        });
        dropzone.addEventListener('dragleave', () => dropzone.classList.remove('drag-over'));
        dropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.classList.remove('drag-over');
            if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                handleExcelFileSelected(e.dataTransfer.files[0]);
            }
        });
        excelInput.addEventListener('change', (e) => {
            if (e.target.files && e.target.files.length > 0) {
                handleExcelFileSelected(e.target.files[0]);
            }
        });
    }

    const excelSheetSelect = document.getElementById('excelSheetSelect');
    if (excelSheetSelect) {
        excelSheetSelect.addEventListener('change', (e) => {
            loadSheetFromWorkbook(e.target.value);
        });
    }

    document.querySelectorAll('#importForm input[name="sync_mode"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (excelState.rawMatrix.length > 0) runSyncPreview();
        });
    });

    document.querySelectorAll('#columnMappingGrid .map-select').forEach((sel) => {
        sel.addEventListener('change', (e) => {
            const field = e.target.getAttribute('data-field');
            excelState.mapping[field] = Number(e.target.value);
            runSyncPreview();
        });
    });

    const btnResetSeed = document.getElementById('btnResetSeed');
    if (btnResetSeed) btnResetSeed.addEventListener('click', handleResetSeed);

    // Modals close buttons & backdrop click
    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => closeModal(btn.getAttribute('data-close-modal')));
    });
    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closeModal(overlay.id);
        });
    });

    const txForm = document.getElementById('transactionForm');
    if (txForm) txForm.addEventListener('submit', handleTransactionSubmit);

    const importForm = document.getElementById('importForm');
    if (importForm) importForm.addEventListener('submit', handleImportSubmit);

    // Menu Isi Target Sales events & Filter Periode Bulan/Tahun (Super Admin)
    const targetFilterBulan = document.getElementById('targetFilterBulan');
    const targetFilterTahun = document.getElementById('targetFilterTahun');
    const btnTargetCurrentPeriod = document.getElementById('btnTargetCurrentPeriod');
    const targetPeriodeBulan = document.getElementById('targetPeriodeBulan');
    const targetPeriodeTahun = document.getElementById('targetPeriodeTahun');
    const targetSalesSelect = document.getElementById('targetNamaSales');
    const targetAllInput = document.getElementById('targetAllRevenue');
    const targetForm = document.getElementById('targetSalesForm');
    const btnResetTarget = document.getElementById('btnResetTargetForm');

    if (targetFilterBulan && targetFilterTahun) {
        targetFilterBulan.value = String(state.targetFilter.bulan);
        populateTargetYearSelects([]);
        syncFormPeriodWithFilter();
        updateTargetPeriodLabels();

        const onTargetPeriodFilterChange = () => {
            state.targetFilter.bulan = targetFilterBulan.value;
            state.targetFilter.tahun = targetFilterTahun.value;
            syncFormPeriodWithFilter();
            updateTargetPeriodLabels();
            loadTargetSalesData();
        };

        targetFilterBulan.addEventListener('change', onTargetPeriodFilterChange);
        targetFilterTahun.addEventListener('change', onTargetPeriodFilterChange);

        if (btnTargetCurrentPeriod) {
            btnTargetCurrentPeriod.addEventListener('click', () => {
                const now = new Date();
                state.targetFilter.bulan = String(now.getMonth() + 1);
                state.targetFilter.tahun = String(now.getFullYear());
                targetFilterBulan.value = state.targetFilter.bulan;
                targetFilterTahun.value = state.targetFilter.tahun;
                syncFormPeriodWithFilter();
                updateTargetPeriodLabels();
                loadTargetSalesData();
            });
        }
    }

    if (targetPeriodeBulan) {
        targetPeriodeBulan.addEventListener('change', () => {
            const s = targetSalesSelect?.value || '';
            if (s) syncTargetFormFromSales(s);
        });
    }
    if (targetPeriodeTahun) {
        targetPeriodeTahun.addEventListener('change', () => {
            const s = targetSalesSelect?.value || '';
            if (s) syncTargetFormFromSales(s);
        });
    }

    if (targetSalesSelect && targetAllInput && targetForm) {
        targetSalesSelect.addEventListener('change', (e) => {
            syncTargetFormFromSales(e.target.value);
        });

        targetAllInput.addEventListener('input', (e) => {
            const numericVal = parseAccounting(e.target.value);
            e.target.value = numericVal > 0 ? formatAccounting(numericVal) : '';
            updateTargetSplitDisplay(numericVal);
        });

        if (btnResetTarget) {
            btnResetTarget.addEventListener('click', () => {
                targetForm.reset();
                syncFormPeriodWithFilter();
                updateTargetSplitDisplay(0);
            });
        }

        targetForm.addEventListener('submit', handleTargetSalesSubmit);
    }

    // Tombol pintas "Atur Target Sales" & "Isi Target Cross-Selling" di Dashboard Utama
    document.querySelectorAll('[data-open-target-view="true"]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            focusTargetSalesForm('');
        });
    });

    // Menu Kelola Akun events (Super Admin)
    const btnAddUser = document.getElementById('btnAddUser');
    if (btnAddUser) btnAddUser.addEventListener('click', openCreateUserModal);

    const usrRoleSelect = document.getElementById('usrRole');
    if (usrRoleSelect) {
        usrRoleSelect.addEventListener('change', (e) => {
            syncUserModalRoleFields(e.target.value);
        });
    }

    const userForm = document.getElementById('userForm');
    if (userForm) userForm.addEventListener('submit', handleUserFormSubmit);

    // Filter tanggal kalender mandiri di setiap kartu rekapitulasi
    wireRecapCardDateFilters();

    // Default tampilan awal: hanya bulan berjalan (tanggal 1 s/d akhir bulan ini)
    applyDefaultCurrentMonthFilters();
    syncRecapCardDateUI(state.filters.date_from, state.filters.date_to);

    // Jika langsung buka URL dengan hash #penjualan-lsi atau #target-sales
    if (window.location.hash === '#penjualan-lsi') {
        const navLsi = document.getElementById('navPenjualanLsi');
        if (navLsi) {
            document.querySelectorAll('.sidebar-nav a.nav-item').forEach((l) => l.classList.remove('active'));
            navLsi.classList.add('active');
            const parentGroup = navLsi.closest('.nav-group[data-nav-group]');
            if (parentGroup && parentGroup.classList.contains('collapsed')) {
                parentGroup.classList.remove('collapsed');
                const btn = parentGroup.querySelector('.nav-group-toggle');
                if (btn) btn.setAttribute('aria-expanded', 'true');
            }
        }
        setPenjualanLsiView(true);
    } else if (window.location.hash === '#target-sales') {
        openTargetSalesPage('');
    }

    // Initial Load
    initMidnightAutoLogout();
    loadAllData();
});

function initMidnightAutoLogout() {
    let expiresAtMs = Number(CURRENT_USER.session_expires_at || 0) * 1000;
    if (!expiresAtMs || Number.isNaN(expiresAtMs)) {
        const nextMidnight = new Date();
        nextMidnight.setHours(24, 0, 0, 0);
        expiresAtMs = nextMidnight.getTime();
    }

    let triggered = false;
    const checkExpired = () => {
        if (triggered) return;
        if (Date.now() >= expiresAtMs) {
            triggered = true;
            window.location.href = 'logout.php?expired=1';
        }
    };

    const remaining = expiresAtMs - Date.now();
    if (remaining <= 0) {
        checkExpired();
        return;
    }

    setTimeout(checkExpired, Math.min(remaining + 1000, 86400000));
    setInterval(checkExpired, 60000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) checkExpired();
    });
    window.addEventListener('focus', checkExpired);
}
