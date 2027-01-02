/**
 * Portal Akun Sales — KLA Computer Kediri
 * Menampilkan Pencapaian (Performa Sales, H2 Rate Laptop, Komitmen Cross-Selling) & Edit Profil (Nama & Password)
 */

const API_DASHBOARD = 'api/penjualan.php';
const API_PROFILE = 'api/profile.php';
const API_AGING = 'api/laptop_aging.php';
const API_PRICELIST = 'api/price_list.php';
const API_CONVERTION_LEADS = 'api/convertion_leads.php';
const API_GOOGLE_REVIEWS = 'api/google_reviews.php';
const REP_CL_LOSS_CATEGORIES = [
    'No stock / Tidak ada unit yang di cari',
    'Discontinue / EOL',
    'Reject lising / Cicilan mahal',
    'Budgeting',
    'Survey / Pikir-pikir',
    'Cari second',
    'Tukar tambah tidak cocok',
    'Lainnya',
];
let repLossDraftRows = [];
const CURRENT_USER = window.CURRENT_USER || {};
const IS_CS_USER = CURRENT_USER.role === 'cs';
const APP_CONFIG = window.APP_CONFIG || {
    branch_name: 'Kediri',
    branch_label: 'Cabang Kediri',
    full_name: 'KLA Computer Kediri',
    store_monthly_target: 2050000000,
};

const salesState = {
    date_from: '',
    date_to: '',
    initializedDates: false,
    cardDates: {
        sales_summary: null,
        h2_rate: null,
        cs_kla: null,
        cs_norton: null,
        cs_sg: null,
    },
    lsi_mode: 'with_lsi',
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

function applyDefaultCurrentMonthSalesDates() {
    const { from, to } = getCurrentMonthRange();
    salesState.date_from = from;
    salesState.date_to = to;
    salesState.initializedDates = true;
    const df = document.getElementById('filterDateFrom');
    const dt = document.getElementById('filterDateTo');
    if (df) df.value = from;
    if (dt) dt.value = to;
}

const salesAgingState = {
    loadedOnce: false,
    activePeriode: 'ALL',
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
};

const fmtIDR = (val) => 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(val) || 0);
const fmtIDRCompact = (val) => 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(val) || 0);
const fmtNum = (val) => new Intl.NumberFormat('id-ID').format(Number(val) || 0);
const fmtPct = (val) => (Number(val) || 0).toFixed(2).replace('.', ',') + '%';

const fmtDateID = (iso) => {
    if (!iso) return '-';
    const parts = iso.split('-');
    if (parts.length !== 3) return iso;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${parseInt(parts[2], 10)} ${months[parseInt(parts[1], 10) - 1] || parts[1]} ${parts[0]}`;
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

const renderAchBadge = (pct) => {
    if (pct === null || pct === undefined) return '';
    const num = Number(pct);
    const cls = num >= 100 ? 'ach-high' : num >= 70 ? 'ach-mid' : 'ach-low';
    return `<span class="ach-badge ${cls}">${fmtPct(num)}</span>`;
};

const isMyRow = (namaSales) =>
    Boolean(CURRENT_USER.nama_sales) &&
    String(namaSales || '').trim().toLowerCase() === String(CURRENT_USER.nama_sales).trim().toLowerCase();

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

async function fetchJson(url, options = {}) {
    const res = await fetch(url, options);
    if (res.status === 401) {
        window.location.href = 'login.php';
        throw new Error('Sesi login telah berakhir.');
    }
    const data = await res.json();
    if (!res.ok || !data.success) {
        throw new Error(data.message || 'Terjadi kesalahan saat memuat data.');
    }
    return data;
}

function setStatusBadge(connected) {
    const badge = document.getElementById('dbStatusBadge');
    const text = document.getElementById('dbStatusText');
    badge.classList.remove('connected', 'error');
    if (connected) {
        badge.classList.add('connected');
        text.textContent = 'Terhubung';
    } else {
        badge.classList.add('error');
        text.textContent = 'Koneksi Terputus';
    }
}

async function loadSalesPencapaian() {
    const params = new URLSearchParams({ action: 'dashboard', lsi_mode: salesState.lsi_mode || 'with_lsi' });
    if (salesState.date_from) params.set('date_from', salesState.date_from);
    if (salesState.date_to) params.set('date_to', salesState.date_to);

    try {
        const data = await fetchJson(`${API_DASHBOARD}?${params.toString()}`);
        setStatusBadge(true);

        if (!salesState.initializedDates) {
            applyDefaultCurrentMonthSalesDates();
        }

        const fromTxt = salesState.date_from || data.filters?.min_date;
        const toTxt = salesState.date_to || data.filters?.max_date;
        const periodLabelEl = document.getElementById('activePeriodLabel');
        if (periodLabelEl) {
            periodLabelEl.textContent =
                fromTxt && toTxt
                    ? `Periode ${fmtDateID(fromTxt)} — ${fmtDateID(toTxt)} · ${APP_CONFIG.branch_label}`
                    : `${IS_CS_USER ? 'Portal User CS' : 'Portal Pencapaian Sales'} · ${APP_CONFIG.full_name}`;
        }

        const kpi = data.kpi || {};

        if (IS_CS_USER) {
            renderSalesTodayLuxuryCard(kpi);
            renderStoreOnTrackCard(kpi.total_omzet || 0, data.store_target);
            return;
        }

        const myToday = data.my_today || kpi;
        const myAch = data.my_achievement || {};
        renderSalesTodayLuxuryCard(myToday);
        renderSalesOmzetBannerCard({
            total_omzet: myAch.total_omzet ?? 0,
            estimasi_akhir_bulan: myAch.estimasi_akhir_bulan ?? 0,
            hari_berjalan: myAch.hari_berjalan ?? kpi.hari_berjalan ?? 0,
            total_hari_bulan: myAch.total_hari_bulan ?? kpi.total_hari_bulan ?? 0,
        });
        renderSalesPersonalInsights(
            myAch,
            myToday,
            data.sales_summary || [],
            data.h2_rate_laptop || [],
            data.cross_selling || []
        );
        renderSalesOnTrackCard(myAch || null, data.sales_summary || []);

        if (!salesState.cardDates.sales_summary) {
            renderSalesSummaryTable(data.sales_summary || []);
        }
        if (!salesState.cardDates.h2_rate) {
            renderH2RateTable(data.h2_rate_laptop || []);
        }
        if (!salesState.cardDates.cs_kla) {
            renderSingleCrossSellingTable('csKlaBody', 'csKlaFoot', data.cross_selling || [], 'kla_care_target', 'kla_care_real', 'kla_care_pct');
        }
        if (!salesState.cardDates.cs_norton) {
            renderSingleCrossSellingTable('csNortonBody', 'csNortonFoot', data.cross_selling || [], 'norton_target', 'norton_real', 'norton_pct');
        }
        if (!salesState.cardDates.cs_sg) {
            renderSingleCrossSellingTable('csScreenGuardBody', 'csScreenGuardFoot', data.cross_selling || [], 'screen_guard_target', 'screen_guard_real', 'screen_guard_pct');
        }

        syncSalesRecapCardDateUI(fromTxt || '', toTxt || '');

        // Reload kartu yang sedang menggunakan tanggal kalender khusus agar ikut sinkron dengan filter LSI
        for (const key of Object.keys(salesState.cardDates)) {
            if (salesState.cardDates[key]) {
                await loadSalesSingleRecapCard(key);
            }
        }
    } catch (err) {
        setStatusBadge(false);
        showToast(err.message, 'error');
    }
}

function renderSalesTodayLuxuryCard(kpi) {
    if (!kpi) return;
    const sTodayDateEl = document.getElementById('salesTodayDatePill');
    const sTodayRevEl = document.getElementById('salesTodayRevenue');
    const sTodayRevMetaEl = document.getElementById('salesTodayRevenueMeta');
    const sTodayH2RateEl = document.getElementById('salesTodayH2Rate');
    const sTodayH2DetailEl = document.getElementById('salesTodayH2Detail');
    const sTodayUnitEl = document.getElementById('salesTodayUnit');
    const sTodayUnitDetailEl = document.getElementById('salesTodayUnitDetail');

    if (sTodayDateEl) {
        sTodayDateEl.textContent = kpi.today_date ? `Hari Ini · ${fmtDateID(kpi.today_date)}` : 'Hari Ini';
    }
    if (sTodayRevEl) sTodayRevEl.textContent = fmtIDR(kpi.today_revenue || 0);
    if (sTodayRevMetaEl) {
        const lsiTxNote = (kpi.today_lsi_tx || 0) > 0 ? ` · ${fmtNum(kpi.today_lsi_tx)} LSI` : '';
        sTodayRevMetaEl.textContent = `${fmtNum(kpi.today_faktur_count || 0)} faktur transaksi${lsiTxNote} · ${fmtNum(kpi.today_qty_all || 0)} total item`;
    }
    if (sTodayH2RateEl) sTodayH2RateEl.textContent = fmtPct(kpi.today_h2_rate_pct || 0);
    if (sTodayH2DetailEl) {
        sTodayH2DetailEl.textContent = `H2: ${fmtNum(kpi.today_h2_qty || 0)} · H1: ${fmtNum(kpi.today_h1_qty || 0)} · HD: ${fmtNum(kpi.today_hd_qty || 0)}`;
    }
    if (sTodayUnitEl) sTodayUnitEl.textContent = `${fmtNum(kpi.today_unit_laptop_tablet || 0)} Unit`;
    if (sTodayUnitDetailEl) {
        const lsiUnitNote = (kpi.today_lsi_qty || 0) > 0 ? ` (${fmtNum(kpi.today_lsi_qty)} LSI)` : '';
        sTodayUnitDetailEl.textContent = `${fmtNum(kpi.today_qty_laptop || 0)} Laptop${lsiUnitNote} · ${fmtNum(kpi.today_qty_tablet || 0)} Tablet · ${fmtNum(kpi.today_qty_prosesor || 0)} Prosesor · ${fmtNum(kpi.today_qty_pc_aio || 0)} PC/AIO`;
    }
}

function renderSalesOmzetBannerCard(kpi) {
    if (!kpi) return;
    const totalOmzetEl = document.getElementById('salesTotalOmzet');
    const estEl = document.getElementById('salesEstimasiAkhirBulan');
    const estHariEl = document.getElementById('salesEstimasiHari');
    if (totalOmzetEl) totalOmzetEl.textContent = fmtIDR(kpi.total_omzet || 0);
    if (estEl) estEl.textContent = fmtIDR(kpi.estimasi_akhir_bulan || 0);
    if (estHariEl) {
        estHariEl.textContent =
            `Berdasarkan ${fmtNum(kpi.hari_berjalan || 0)} / ${fmtNum(kpi.total_hari_bulan || 0)} hari berjalan`;
    }
}

function renderSalesPersonalInsights(myAch, myToday, salesSummary, h2RateList, crossSellingList) {
    const listEl = document.getElementById('salesInsightList');
    const pillEl = document.getElementById('salesInsightStatusPill');
    const subEl = document.getElementById('salesInsightSubtitle');
    if (!listEl) return;

    const MONTHS_ID = [
        '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    const myName = String(myAch?.nama_sales || CURRENT_USER.nama_sales || CURRENT_USER.nama_lengkap || '').trim();
    const myKey = myName.toLowerCase();
    const findMine = (arr) => (arr || []).find((r) => String(r.nama_sales || '').trim().toLowerCase() === myKey) || null;

    const mySummary = findMine(salesSummary);
    const myH2 = findMine(h2RateList);
    const myCs = findMine(crossSellingList);

    const bulanIdx = Number(myAch?.periode_bulan || (new Date().getMonth() + 1));
    const tahunNum = Number(myAch?.periode_tahun || new Date().getFullYear());
    const periodName = `${MONTHS_ID[bulanIdx] || ''} ${tahunNum}`.trim();

    const omzet = Number(myAch?.total_omzet ?? mySummary?.total_omzet ?? 0);
    const estimasiBulan = Number(myAch?.estimasi_akhir_bulan ?? 0);
    const targetAll = Number(myAch?.target_all_revenue ?? mySummary?.target_all_revenue ?? 0);
    const hariBerjalan = Math.max(1, Number(myAch?.hari_berjalan || 1));
    const totalHari = Math.max(hariBerjalan, Number(myAch?.total_hari_bulan || 30));
    const timePct = (hariBerjalan / totalHari) * 100;
    const pctAll = targetAll > 0 ? (omzet / targetAll) * 100 : 0;

    if (subEl) {
        const who = myName ? `untuk ${myName}` : 'Anda';
        subEl.textContent = `Analisa periode ${periodName} ${who} · Progres waktu ${hariBerjalan}/${totalHari} hari (${timePct.toFixed(1).replace('.', ',')}%)`;
    }

    if (pillEl) {
        if (targetAll > 0 && pctAll >= 100) {
            pillEl.textContent = 'Target Bulan Tercapai';
            pillEl.className = 'sales-insight-pill is-good';
        } else if (targetAll > 0 && pctAll >= timePct) {
            pillEl.textContent = 'On-Track Bulan Ini';
            pillEl.className = 'sales-insight-pill is-good';
        } else if (targetAll > 0 && pctAll >= timePct - 15) {
            pillEl.textContent = 'Sedikit Tertinggal';
            pillEl.className = 'sales-insight-pill is-mid';
        } else {
            pillEl.textContent = 'Tertinggal dari Pro-Rata';
            pillEl.className = 'sales-insight-pill is-warn';
        }
    }

    const points = [];

    // POIN 1: Analisa Presisi Target Bulanan (All Revenue, Laptop 90%, Aksesoris 10%, Qty Laptop & Pro-Rata)
    const omzetLap = Number(mySummary?.omzet_laptop || 0);
    const targetLap = Number(mySummary?.target_laptop || 0);
    const omzetAcc = Number(mySummary?.omzet_aksesoris || 0);
    const targetAcc = Number(mySummary?.target_aksesoris || 0);
    const qtyLap = Number(mySummary?.qty_laptop || 0);
    const targetQtyLap = Number(mySummary?.target_qty_laptop || 0);

    if (targetAll > 0) {
        const gapAll = Math.max(0, targetAll - omzet);
        const gapQtyLap = Math.max(0, targetQtyLap - qtyLap);
        const proRataTarget = (targetAll * hariBerjalan) / totalHari;
        const proRataDiff = omzet - proRataTarget;
        const pctLap = targetLap > 0 ? (omzetLap / targetLap) * 100 : null;
        const pctAcc = targetAcc > 0 ? (omzetAcc / targetAcc) * 100 : null;

        let weakestSeg = '';
        if (pctLap !== null && pctAcc !== null) {
            weakestSeg = pctAcc < pctLap
                ? ` Segmen paling tertinggal: <strong>Aksesoris (${fmtPct(pctAcc)})</strong> vs Laptop (${fmtPct(pctLap)}).`
                : ` Segmen paling tertinggal: <strong>Laptop (${fmtPct(pctLap)})</strong> vs Aksesoris (${fmtPct(pctAcc)}).`;
        }

        if (gapAll > 0) {
            const qtyInfo = targetQtyLap > 0
                ? (gapQtyLap > 0
                    ? ` &amp; kurang <strong>${fmtNum(gapQtyLap)} unit laptop</strong> (${fmtNum(qtyLap)}/${fmtNum(targetQtyLap)} unit)`
                    : ` (target ${fmtNum(targetQtyLap)} unit laptop sudah tercapai)`)
                : '';
            const proRataStatus = proRataDiff < 0
                ? `tertinggal <strong>${fmtIDR(Math.abs(proRataDiff))}</strong> dari pro-rata waktu (${fmtPct(timePct)})`
                : `sudah di atas pro-rata waktu (${fmtPct(timePct)})`;
            points.push(
                `<strong>Target Omzet ${escHtml(periodName)} (${fmtPct(pctAll)}):</strong> Masih kurang <strong>${fmtIDR(gapAll)}</strong>${qtyInfo} dan ${proRataStatus} (estimasi akhir bulan ${fmtIDR(estimasiBulan)}).${weakestSeg}`
            );
        } else {
            const surplus = omzet - targetAll;
            points.push(
                `<strong>Target Omzet ${escHtml(periodName)} Tercapai (${fmtPct(pctAll)}):</strong> Surplus <strong>${fmtIDR(surplus)}</strong> di atas target bulanan dengan realisasi <strong>${fmtNum(qtyLap)} unit laptop</strong>. Pertahankan ritme closing hingga tutup bulan.`
            );
        }
    } else {
        points.push(
            `<strong>Akumulasi ${escHtml(periodName)}:</strong> Total omzet bulan berjalan <strong>${fmtIDR(omzet)}</strong> (${fmtNum(qtyLap)} unit laptop, estimasi akhir bulan ${fmtIDR(estimasiBulan)}). Koordinasikan penetapan target bulanan dengan Admin agar progres pro-rata terukur.`
        );
    }

    // POIN 2: Analisa Presisi H2 Rate Laptop Bulan Berjalan (menggunakan field aktual: h2, h1, hd, qty, pct_h2, pct_h1, pct_hd)
    const h2Qty = Number(myH2?.h2 || 0);
    const h1Qty = Number(myH2?.h1 || 0);
    const hdQty = Number(myH2?.hd || 0);
    const totalH2Qty = Number(myH2?.qty || (h2Qty + h1Qty + hdQty));
    const pctH2 = Number(myH2?.pct_h2 ?? (totalH2Qty > 0 ? (h2Qty / totalH2Qty) * 100 : 0));
    const pctH1 = Number(myH2?.pct_h1 ?? (totalH2Qty > 0 ? (h1Qty / totalH2Qty) * 100 : 0));
    const pctHd = Number(myH2?.pct_hd ?? (totalH2Qty > 0 ? (hdQty / totalH2Qty) * 100 : 0));

    if (totalH2Qty === 0) {
        points.push(
            `<strong>H2 Rate Laptop (${escHtml(periodName)}):</strong> Belum ada unit laptop terjual pada bulan ini. Mulai penawaran dari harga pricetag (<strong>H2</strong>) dengan menonjolkan garansi resmi &amp; layanan purna jual.`
        );
    } else if (pctH2 < 60) {
        const neededH2 = Math.max(1, Math.ceil((0.6 * totalH2Qty - h2Qty) / 0.4));
        const leakSource = hdQty >= h1Qty
            ? `kebocoran terbesar di <strong>HD (${fmtNum(hdQty)} unit / ${fmtPct(pctHd)})</strong>`
            : `kebocoran terbesar di <strong>H1 (${fmtNum(h1Qty)} unit / ${fmtPct(pctH1)})</strong>`;
        points.push(
            `<strong>Perbaiki H2 Rate Bulan Ini (${fmtPct(pctH2)}):</strong> Dari ${fmtNum(totalH2Qty)} unit laptop (H2: ${fmtNum(h2Qty)}, H1: ${fmtNum(h1Qty)}, HD: ${fmtNum(hdQty)}), ${leakSource}. Butuh minimal <strong>+${fmtNum(neededH2)} unit H2 berturut-turut</strong> untuk tembus &ge; 60%.`
        );
    } else {
        points.push(
            `<strong>Kualitas Margin H2 Terjaga (${fmtPct(pctH2)}):</strong> Bulan ini tercatat <strong>${fmtNum(h2Qty)} unit H2</strong> dari ${fmtNum(totalH2Qty)} laptop (H1: ${fmtNum(h1Qty)}, HD: ${fmtNum(hdQty)}). Pertahankan disiplin penawaran harga H2 hingga akhir bulan.`
        );
    }

    // POIN 3: Analisa Presisi Cross-Selling Bulan Berjalan (KLA Care, Norton, Screen Guard) & Aksesoris 10%
    const csItems = [];
    if (myCs) {
        [
            { name: 'KLA Care', target: Number(myCs.kla_care_target || 0), real: Number(myCs.kla_care_real || 0) },
            { name: 'Norton', target: Number(myCs.norton_target || 0), real: Number(myCs.norton_real || 0) },
            { name: 'Screen Guard', target: Number(myCs.screen_guard_target || 0), real: Number(myCs.screen_guard_real || 0) },
        ].forEach((it) => {
            if (it.target > 0) {
                csItems.push({
                    ...it,
                    gap: Math.max(0, it.target - it.real),
                    pct: (it.real / it.target) * 100,
                });
            }
        });
    }

    const laggingCs = csItems.filter((it) => it.gap > 0).sort((a, b) => a.pct - b.pct);
    const gapAcc = Math.max(0, targetAcc - omzetAcc);

    if (laggingCs.length > 0) {
        const summaryParts = laggingCs.map(
            (it) => `<strong>${escHtml(it.name)}</strong> (${fmtNum(it.real)}/${fmtNum(it.target)}, kurang ${fmtNum(it.gap)})`
        );
        const accNote = gapAcc > 0 ? ` dan target Aksesoris kurang <strong>${fmtIDR(gapAcc)}</strong>` : '';
        points.push(
            `<strong>Kejar Komitmen Cross-Selling (${escHtml(periodName)}):</strong> Masih tertinggal di ${summaryParts.join(', ')}${accNote}. Wajib tawarkan bundling proteksi &amp; aksesoris pada setiap transaksi laptop.`
        );
    } else if (gapAcc > 0) {
        const pctAccNow = targetAcc > 0 ? (omzetAcc / targetAcc) * 100 : 0;
        points.push(
            `<strong>Kejar Target Aksesoris 10% (${fmtPct(pctAccNow)}):</strong> Komitmen KLA Care/Norton/SG sudah aman, namun omzet aksesoris bulan ini masih kurang <strong>${fmtIDR(gapAcc)}</strong>. Maksimalkan upselling mouse, tas, printer, &amp; RAM/SSD.`
        );
    } else {
        points.push(
            `<strong>Cross-Selling &amp; Aksesoris On-Target:</strong> Seluruh target cross-selling bulan ${escHtml(periodName)} sudah tercapai. Terus maksimalkan upselling &amp; arahkan setiap pembeli mengisi Google Review.`
        );
    }

    // Maksimal 3 poin
    const topThree = points.slice(0, 3);
    listEl.innerHTML = topThree
        .map(
            (html, idx) => `
            <li class="sales-insight-item">
                <span class="sales-insight-num">${idx + 1}</span>
                <div class="sales-insight-text">${html}</div>
            </li>
        `
        )
        .join('');
}

function renderStoreOnTrackCard(totalOmzet, storeTarget) {
    const STORE_TARGET = Number(storeTarget?.revenue_store) || Number(APP_CONFIG.store_monthly_target) || 2050000000;
    const MONTHS_FULL = [
        '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    const fillEl = document.getElementById('salesOnTrackBarFill');
    if (!fillEl) return;

    const now = new Date();
    const monthName = MONTHS_FULL[now.getMonth() + 1] || '';
    const yearNum = now.getFullYear();

    const omzet = Math.max(0, Number(totalOmzet) || 0);
    const pct = STORE_TARGET > 0 ? (omzet / STORE_TARGET) * 100 : 0;
    const clampedWidth = omzet > 0 ? Math.min(100, Math.max(2.5, pct)) : 0;
    const diff = STORE_TARGET - omzet;

    const titleEl = document.getElementById('salesOnTrackTitle');
    const subEl = document.getElementById('salesOnTrackSubtitle');
    const currentEl = document.getElementById('salesOnTrackCurrentOmzet');
    const targetEl = document.getElementById('salesOnTrackTargetOmzet');
    const gapLabelEl = document.getElementById('salesOnTrackGapLabel');
    const gapValEl = document.getElementById('salesOnTrackGapValue');
    const pctEl = document.getElementById('salesOnTrackPct');
    const pillEl = document.getElementById('salesOnTrackStatusPill');
    const roleEl = document.getElementById('salesOnTrackProgressRole');
    const cardEl = document.getElementById('salesOnTrackCard');

    if (titleEl) titleEl.textContent = `On Track Achievement ${monthName} ${yearNum}`;
    if (subEl) subEl.textContent = `Pencapaian total omzet menuju target toko ${fmtIDR(STORE_TARGET)}`;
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
}

function renderSalesOnTrackCard(myAchievement, salesSummary) {
    const MONTHS_FULL = [
        '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    const fillEl = document.getElementById('salesOnTrackBarFill');
    if (!fillEl) return;

    const now = new Date();
    const bulanNum = Number(myAchievement?.periode_bulan) || (now.getMonth() + 1);
    const yearNum = Number(myAchievement?.periode_tahun) || now.getFullYear();
    const monthName = MONTHS_FULL[bulanNum] || '';

    const myName = (myAchievement?.nama_sales || CURRENT_USER.nama_sales || CURRENT_USER.nama_lengkap || 'Sales').trim();
    const myKey = myName.toLowerCase();
    const matchedRow = (salesSummary || []).find(
        (r) => String(r.nama_sales || '').trim().toLowerCase() === myKey
    );

    const omzet = myAchievement && myAchievement.total_omzet !== undefined
        ? Math.max(0, Number(myAchievement.total_omzet) || 0)
        : Math.max(0, Number(matchedRow?.total_omzet || 0));

    const target = myAchievement && Number(myAchievement.target_all_revenue || 0) > 0
        ? Number(myAchievement.target_all_revenue)
        : Math.max(0, Number(matchedRow?.target_all_revenue || 0));

    const pct = target > 0 ? (omzet / target) * 100 : 0;
    const clampedWidth = target > 0 && omzet > 0 ? Math.min(100, Math.max(2.5, pct)) : 0;
    const diff = target - omzet;

    const titleEl = document.getElementById('salesOnTrackTitle');
    const subEl = document.getElementById('salesOnTrackSubtitle');
    const currentEl = document.getElementById('salesOnTrackCurrentOmzet');
    const targetEl = document.getElementById('salesOnTrackTargetOmzet');
    const gapLabelEl = document.getElementById('salesOnTrackGapLabel');
    const gapValEl = document.getElementById('salesOnTrackGapValue');
    const pctEl = document.getElementById('salesOnTrackPct');
    const pillEl = document.getElementById('salesOnTrackStatusPill');
    const roleEl = document.getElementById('salesOnTrackProgressRole');
    const cardEl = document.getElementById('salesOnTrackCard');

    if (titleEl) {
        titleEl.textContent = `On Track Achievement ${monthName} ${yearNum}`;
    }
    if (subEl) {
        subEl.textContent = target > 0
            ? `Pencapaian omzet ${myName} menuju target pribadi ${fmtIDR(target)}`
            : `Target pribadi ${myName} belum diatur untuk periode ini`;
    }
    if (currentEl) currentEl.textContent = fmtIDR(omzet);
    if (targetEl) targetEl.textContent = target > 0 ? fmtIDR(target) : 'Belum diatur';

    if (target <= 0) {
        if (gapLabelEl) gapLabelEl.textContent = 'Sisa Menuju Target';
        if (gapValEl) {
            gapValEl.textContent = '-';
            gapValEl.classList.remove('is-surplus');
        }
    } else if (diff > 0) {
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
        if (target <= 0) {
            pillEl.textContent = 'Menunggu Target';
        } else if (pct >= 100) {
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
        cardEl.classList.toggle('is-achieved', target > 0 && pct >= 100);
        cardEl.classList.toggle('is-empty', target <= 0 || omzet <= 0);
    }

    fillEl.style.width = `${clampedWidth.toFixed(2)}%`;
    if (roleEl) {
        roleEl.setAttribute('aria-valuenow', Math.min(100, Math.round(pct)).toString());
    }
}

function syncSalesRecapCardDateUI(globalFrom, globalTo) {
    document.querySelectorAll('.card-date-filter[data-recap-card]').forEach((wrap) => {
        const key = wrap.getAttribute('data-recap-card');
        const fromEl = wrap.querySelector('.cdf-from');
        const toEl = wrap.querySelector('.cdf-to');
        const resetBtn = wrap.querySelector('.cdf-reset');
        const custom = salesState.cardDates[key];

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

async function loadSalesSingleRecapCard(cardKey) {
    const wrap = document.querySelector(`.card-date-filter[data-recap-card="${cardKey}"]`);
    if (wrap) wrap.classList.add('is-loading');

    const custom = salesState.cardDates[cardKey];
    const params = new URLSearchParams({ action: 'dashboard', lsi_mode: salesState.lsi_mode || 'with_lsi' });
    const df = custom ? custom.from : salesState.date_from;
    const dt = custom ? custom.to : salesState.date_to;
    if (df) params.set('date_from', df);
    if (dt) params.set('date_to', dt);

    try {
        const data = await fetchJson(`${API_DASHBOARD}?${params.toString()}`);
        if (cardKey === 'sales_summary') {
            renderSalesSummaryTable(data.sales_summary || []);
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

function wireSalesRecapCardDateFilters() {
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
            salesState.cardDates[key] = { from: fromVal, to: toVal };
            wrap.classList.add('is-custom');
            if (resetBtn) resetBtn.classList.remove('hidden');
            loadSalesSingleRecapCard(key);
        };

        fromEl.addEventListener('change', () => applyCardDate('from'));
        toEl.addEventListener('change', () => applyCardDate('to'));

        if (todayBtn) {
            todayBtn.addEventListener('click', () => {
                const today = getLocalTodayIso();
                fromEl.value = today;
                toEl.value = today;
                salesState.cardDates[key] = { from: today, to: today };
                wrap.classList.add('is-custom');
                if (resetBtn) resetBtn.classList.remove('hidden');
                loadSalesSingleRecapCard(key);
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                salesState.cardDates[key] = null;
                syncSalesRecapCardDateUI(salesState.date_from, salesState.date_to);
                loadSalesSingleRecapCard(key);
            });
        }
    });
}

function renderSalesSummaryTable(salesSummary) {
    const tbody = document.getElementById('salesSummaryBody');
    const tfoot = document.getElementById('salesSummaryFoot');

    if (!salesSummary || salesSummary.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="empty-cell">Tidak ada data sales pada periode ini.</td></tr>';
        tfoot.innerHTML = '';
        return;
    }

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
            const hasTarget = s.target_all_revenue > 0;
            const hasQtyTarget = (s.target_qty_laptop || 0) > 0;
            const mine = isMyRow(s.nama_sales);

            sumQtyLaptop += s.qty_laptop || 0;
            sumTargetQtyLaptop += s.target_qty_laptop || 0;
            sumOmzet += s.total_omzet;
            sumOmzetLaptop += s.omzet_laptop || 0;
            sumOmzetAksesoris += s.omzet_aksesoris || 0;
            sumTargetAll += s.target_all_revenue || 0;
            sumTargetLaptop += s.target_laptop || 0;
            sumTargetAksesoris += s.target_aksesoris || 0;

            return `
                <tr class="${mine ? 'row-highlight-me' : ''}">
                    <td><strong>${idx + 1}</strong></td>
                    <td>
                        <div class="sales-cell">
                            <span class="avatar-circle">${escHtml(getInitials(s.nama_sales))}</span>
                            <div class="item-title">
                                ${escHtml(s.nama_sales)}
                                ${mine ? '<span class="pct-pill pill-blue">Anda</span>' : ''}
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
                            ? `<div class="target-sub-val">Target: ${fmtIDR(s.target_all_revenue)} ${renderAchBadge(s.pencapaian_all_pct)}</div>`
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

function renderH2RateTable(rows) {
    const tbody = document.getElementById('h2RateBody');
    const tfoot = document.getElementById('h2RateFoot');

    if (!rows || rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="empty-cell">Tidak ada transaksi kategori Laptop pada periode ini.</td></tr>';
        tfoot.innerHTML = '';
        return;
    }

    let totHd = 0, totHdOnly = 0, totUnderHd = 0, totH1 = 0, totH2 = 0, totQty = 0;

    tbody.innerHTML = rows
        .map((r, idx) => {
            totHd += r.hd;
            totHdOnly += r.hd_only || 0;
            totUnderHd += r.under_hd || 0;
            totH1 += r.h1;
            totH2 += r.h2;
            totQty += r.qty;
            const mine = isMyRow(r.nama_sales);

            return `
                <tr class="${mine ? 'row-highlight-me' : ''}">
                    <td><strong>${idx + 1}</strong></td>
                    <td>
                        <div class="sales-cell">
                            <span class="avatar-circle">${escHtml(getInitials(r.nama_sales))}</span>
                            <div class="item-title">
                                ${escHtml(r.nama_sales)}
                                ${mine ? '<span class="pct-pill pill-blue">Anda</span>' : ''}
                            </div>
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

function renderSingleCrossSellingTable(bodyId, footId, rows, targetKey, realKey, pctKey) {
    const tbody = document.getElementById(bodyId);
    const tfoot = document.getElementById(footId);
    if (!tbody) return;

    if (!rows || rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">Tidak ada data pada periode ini.</td></tr>';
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
            const mine = isMyRow(r.nama_sales);
            totTarget += target;
            totReal += real;

            const shortName = r.nama_sales.replace(' - Promotor', '');
            return `
                <tr class="${mine ? 'row-highlight-me' : ''}">
                    <td>
                        <div class="item-title" title="${escHtml(r.nama_sales)}">
                            ${escHtml(shortName)}
                            ${mine ? '<span class="pct-pill pill-blue">Anda</span>' : ''}
                        </div>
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

function renderCrossSellingCards(rows) {
    renderSingleCrossSellingTable('csKlaBody', 'csKlaFoot', rows, 'kla_care_target', 'kla_care_real', 'kla_care_pct');
    renderSingleCrossSellingTable('csNortonBody', 'csNortonFoot', rows, 'norton_target', 'norton_real', 'norton_pct');
    renderSingleCrossSellingTable('csScreenGuardBody', 'csScreenGuardFoot', rows, 'screen_guard_target', 'screen_guard_real', 'screen_guard_pct');
}

const fmtDateFullID = (iso) => {
    if (!iso) return '-';
    const parts = iso.split('-');
    if (parts.length !== 3) return iso;
    const months = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    return `${parts[2]} ${months[parseInt(parts[1], 10) - 1] || parts[1]} ${parts[0]}`;
};

let dailyReportData = null;

function formatItemNameForReport(item) {
    const name = String(item.nama_barang || '').trim();
    const merk = String(item.merk || '').trim();
    if (
        item.is_laptop &&
        merk &&
        merk.toUpperCase() !== 'NO BRAND' &&
        /^\d/.test(name) &&
        !name.toUpperCase().startsWith(merk.toUpperCase())
    ) {
        return `${merk} ${name}`;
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

        // Pastikan kelompok LAPTOP selalu di atas
        const sorted = [...items].sort((a, b) => {
            if (a.is_laptop !== b.is_laptop) return a.is_laptop ? -1 : 1;
            return b.jumlah - a.jumlah;
        });

        const invSoa = String(inv.soa || '').trim() || 'SOA';
        const blockLines = [inv.no_faktur];
        sorted.forEach((it, idx) => {
            const label = formatItemNameForReport(it);
            const prefix = idx === 0 ? '' : '+ ';
            const itemSoa = String(it.soa || '').trim() || invSoa;
            blockLines.push(`${prefix}${it.qty} Unit ${label} / ${it.harga_h || '-'} / [${itemSoa}]`);
        });
        blocks.push(blockLines.join('\n'));
    });
    return blocks;
}

function buildDailyReportText() {
    const outEl = document.getElementById('repOutputText');
    if (!outEl || !dailyReportData) return;

    const r = dailyReportData;
    const includeBonus = document.getElementById('repIncludeBonus').checked;

    const leadsLap = document.getElementById('repLeads').value.trim();
    const dealLap = document.getElementById('repDeal').value.trim();
    const noDealLap = document.getElementById('repNoDeal').value.trim();
    const reasonLap = document.getElementById('repReasonNoDeal').value.trim();

    const leadsAcc = document.getElementById('repLeadsAcc').value.trim();
    const dealAcc = document.getElementById('repDealAcc').value.trim();
    const noDealAcc = document.getElementById('repNoDealAcc').value.trim();
    const reasonAcc = document.getElementById('repReasonNoDealAcc').value.trim();

    const grToday = Math.max(0, parseInt(document.getElementById('repGrToday')?.value || '0', 10) || 0);
    const grPrev = Math.max(0, Number(r.google_review_prev || 0));
    const grTotal = grPrev + grToday;
    const grTotalEl = document.getElementById('repGrTotal');
    if (grTotalEl) grTotalEl.value = String(grTotal);

    const laptopInvoices = (r.invoices || []).filter((inv) => inv.has_laptop);
    const accInvoices = (r.invoices || []).filter((inv) => !inv.has_laptop);

    const laptopBlocks = formatInvoiceBlocks(laptopInvoices, includeBonus);
    const accBlocks = formatInvoiceBlocks(accInvoices, includeBonus);

    const agingItems = r.sell_out_aging || [];
    const sellOutAgingLines =
        agingItems.length > 0
            ? agingItems.map((ag, idx) => {
                  const tglStr = ag.tanggal_terjual ? fmtDateID(ag.tanggal_terjual) : '-';
                  return `${idx + 1}. ${ag.nama_barang} / ${tglStr}`;
              })
            : ['-'];

    const lsiItems = r.lsi_sales_today || [];
    const lsiLines =
        lsiItems.length > 0
            ? lsiItems.map((it) => {
                  const qty = Number(it.qty) || 1;
                  const nama = String(it.nama_barang || '-').trim();
                  const tier = String(it.tier_harga || 'Pricetag').trim();
                  return `${qty} Unit ${nama} / Harga ${tier} / ${fmtIDRCompact(it.jumlah || 0)}`;
              })
            : ['-'];

    const lines = [
        'REPORT PENJUALAN',
        `${fmtDateFullID(r.report_date)} ${r.nama_sales}`,
        '',
        `TARGET REVENUE : ${r.target_all_revenue > 0 ? fmtIDR(r.target_all_revenue) : 'Rp 0'}`,
        `TARGET ESTIMASI : ${fmtIDR(r.estimasi_realisasi)}`,
        `TOTAL REVENUE : ${fmtIDR(r.total_revenue_mtd)}`,
        `REVENUE HARI INI : ${fmtIDR(r.revenue_hari_ini)}`,
        '',
        'REKAP PENJUALAN HARI INI :',
        '',
        '*SELL OUT AGING*',
        ...sellOutAgingLines,
        '',
        '*LAPTOP*',
        `LEADS LAPTOP : ${leadsLap !== '' ? leadsLap : '0'}`,
        `- DEAL : ${dealLap !== '' ? dealLap : '0'}`,
        `- NO DEAL : ${noDealLap !== '' ? noDealLap : '0'}`,
        '',
        'REASON NO DEAL LAPTOP :',
        reasonLap !== '' ? reasonLap : '-',
        '',
        `H2 : ${fmtNum(r.laptop_h2_today || 0)}`,
        `H1 : ${fmtNum(r.laptop_h1_today || 0)}`,
        `HD : ${fmtNum(r.laptop_hd_today || 0)}`,
        '',
        '',
        laptopBlocks.length > 0 ? laptopBlocks.join('\n\n') : '-',
        '',
        '*AKSESORIS*',
        `LEADS AKSESORIS : ${leadsAcc !== '' ? leadsAcc : '0'}`,
        `- DEAL : ${dealAcc !== '' ? dealAcc : '0'}`,
        `- NO DEAL : ${noDealAcc !== '' ? noDealAcc : '0'}`,
        '',
        'REASON NO DEAL AKSESORIS :',
        reasonAcc !== '' ? reasonAcc : '-',
        '',
        accBlocks.length > 0 ? accBlocks.join('\n\n') : '-',
        '',
        '',
        '*LAPTOP SECOND INDONESIA (LSI)*',
        ...lsiLines,
        '',
        '',
        `GOOGLE REVIEW HARI INI : ${grToday}`,
        `TOTAL GOOGLE REVIEW : ${grTotal}`,
    ];

    outEl.value = lines.join('\n');
}

async function loadDailyReport(opts = {}) {
    const dateInput = document.getElementById('repDate');
    const salesSelect = document.getElementById('repSalesSelect');
    const infoEl = document.getElementById('repSummaryInfo');

    const params = new URLSearchParams({ action: 'daily_report' });
    if (opts.date || dateInput.value) params.set('date', opts.date || dateInput.value);
    if (opts.sales || salesSelect.value) params.set('sales', opts.sales || salesSelect.value);

    try {
        const res = await fetchJson(`${API_DASHBOARD}?${params.toString()}`);
        const r = res.report;
        dailyReportData = r;

        dateInput.value = r.report_date;

        salesSelect.innerHTML = '';
        (r.sales_list || []).forEach((name) => {
            const opt = document.createElement('option');
            opt.value = name;
            opt.textContent = name;
            salesSelect.appendChild(opt);
        });
        salesSelect.value = r.nama_sales;
        salesSelect.disabled = Boolean(r.locked_sales);

        // DEAL Laptop otomatis dari total penjualan laptop hari ini; Aksesoris & Google Review dari DB
        if (opts.autoFillDeal !== false) {
            const dealLap = r.deal_laptop_hari_ini || 0;
            const dealLapEl = document.getElementById('repDeal');
            if (dealLapEl) dealLapEl.value = String(dealLap);

            const dealAcc = r.deal_aksesoris_hari_ini || 0;
            const noDealAcc = parseInt(document.getElementById('repNoDealAcc').value || '0', 10) || 0;
            document.getElementById('repDealAcc').value = String(dealAcc);
            document.getElementById('repLeadsAcc').value = String(dealAcc + noDealAcc);

            document.getElementById('repGrToday').value = String(r.google_review_today || 0);
        }

        const paidInvoiceCount = (r.invoices || []).filter((inv) =>
            inv.items.some((it) => Number(it.jumlah) > 0)
        ).length;
        infoEl.textContent =
            `${fmtDateFullID(r.report_date)} · ${paidInvoiceCount} faktur berbayar · Estimasi ${r.hari_berjalan}/${r.total_hari_bulan} hari`;

        await loadSalesDailyConvertionLeads();
        buildDailyReportText();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function readDynamicLossRowsFromDom() {
    const cards = document.querySelectorAll('#repLossRowsContainer .rep-loss-row-card');
    const rows = [];
    cards.forEach((card) => {
        const jenis = card.querySelector('.rep-loss-jenis')?.value || '';
        const ket = card.querySelector('.rep-loss-ket')?.value || '';
        rows.push({ jenis_loss: jenis, keterangan: ket });
    });
    return rows;
}

function syncLossReasonPreview() {
    const rows = readDynamicLossRowsFromDom();
    repLossDraftRows = rows;
    const reasonLines = rows
        .map((row) => String(row.keterangan || '').trim())
        .filter(Boolean)
        .map((txt) => `- ${txt}`);
    const reasonEl = document.getElementById('repReasonNoDeal');
    if (reasonEl) reasonEl.value = reasonLines.join('\n');
    buildDailyReportText();
}

function renderDynamicLossRows(count, prefillRows = null) {
    const wrap = document.getElementById('repLossRowsWrap');
    const container = document.getElementById('repLossRowsContainer');
    const countLabel = document.getElementById('repLossCountLabel');
    if (!wrap || !container) return;

    const targetCount = Math.max(0, Math.min(50, parseInt(count || '0', 10) || 0));
    if (countLabel) countLabel.textContent = String(targetCount);

    if (targetCount === 0) {
        wrap.classList.add('hidden');
        container.innerHTML = '';
        repLossDraftRows = [];
        const reasonEl = document.getElementById('repReasonNoDeal');
        if (reasonEl) reasonEl.value = '';
        buildDailyReportText();
        return;
    }

    const existing = Array.isArray(prefillRows) ? prefillRows : readDynamicLossRowsFromDom();
    const nextRows = [];
    for (let i = 0; i < targetCount; i++) {
        const prev = existing[i] || repLossDraftRows[i] || { jenis_loss: '', keterangan: '' };
        nextRows.push({
            jenis_loss: prev.jenis_loss || '',
            keterangan: prev.keterangan || '',
        });
    }
    repLossDraftRows = nextRows;

    const optsHtml = (selected) =>
        '<option value="">-- Pilih Jenis Loss --</option>' +
        REP_CL_LOSS_CATEGORIES.map(
            (cat) => `<option value="${escHtml(cat)}"${cat === selected ? ' selected' : ''}>${escHtml(cat)}</option>`
        ).join('');

    container.innerHTML = nextRows
        .map(
            (row, idx) => `
            <div class="rep-loss-row-card" data-loss-idx="${idx}">
                <div class="rep-loss-row-num">Loss #${idx + 1}</div>
                <div class="rep-loss-row-grid">
                    <div class="form-group">
                        <label>Jenis Loss <span class="req">*</span></label>
                        <select class="form-control rep-loss-jenis" required>
                            ${optsHtml(row.jenis_loss)}
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Keterangan Loss <span class="req">*</span></label>
                        <input type="text" class="form-control rep-loss-ket" value="${escHtml(row.keterangan)}" placeholder="Wajib diisi: alasan / unit yang dicari..." required maxlength="300">
                    </div>
                </div>
            </div>
        `
        )
        .join('');

    wrap.classList.remove('hidden');
    syncLossReasonPreview();
}

async function loadSalesDailyConvertionLeads() {
    if (!dailyReportData) return;
    const params = new URLSearchParams({
        action: 'sales_daily',
        tanggal: dailyReportData.report_date,
        nama_sales: dailyReportData.nama_sales,
    });
    try {
        const res = await fetchJson(`${API_CONVERTION_LEADS}?${params.toString()}`);
        const entries = Array.isArray(res.entries) ? res.entries : [];

        // Pecah entri Loss tersimpan menjadi 1 baris per unit loss
        const savedLosses = [];
        entries
            .filter((e) => e.status === 'Loss')
            .reverse()
            .forEach((e) => {
                const q = Math.max(1, parseInt(e.qty || 1, 10) || 1);
                for (let k = 0; k < q; k++) {
                    savedLosses.push({
                        jenis_loss: e.jenis_loss && e.jenis_loss !== '-' ? e.jenis_loss : '',
                        keterangan: e.keterangan || '',
                    });
                }
            });

        const noDealEl = document.getElementById('repNoDeal');
        if (noDealEl) noDealEl.value = String(savedLosses.length);
        renderDynamicLossRows(savedLosses.length, savedLosses);

        // Isi awal Leads Laptop hanya bila masih kosong (tetap bebas diubah manual oleh sales)
        const leadsEl = document.getElementById('repLeads');
        const dealVal = parseInt(document.getElementById('repDeal')?.value || '0', 10) || 0;
        if (leadsEl && (leadsEl.value === '' || leadsEl.dataset.manualEdited !== '1')) {
            leadsEl.value = String(dealVal + savedLosses.length);
        }
    } catch (err) {
        showToast(err.message || 'Gagal memuat Convertion Leads harian.', 'error');
    }
}

async function handleSalesSyncConvertionLeads() {
    if (!dailyReportData) {
        showToast('Data report harian belum dimuat.', 'error');
        return;
    }

    const dealQty = Math.max(0, parseInt(document.getElementById('repDeal')?.value || '0', 10) || 0);
    const lossCount = Math.max(0, parseInt(document.getElementById('repNoDeal')?.value || '0', 10) || 0);
    const lossRows = readDynamicLossRowsFromDom();

    if (lossCount !== lossRows.length) {
        renderDynamicLossRows(lossCount);
    }

    for (let i = 0; i < lossRows.length; i++) {
        if (!lossRows[i].jenis_loss) {
            showToast(`Loss #${i + 1}: Jenis Loss wajib dipilih.`, 'error');
            document.querySelectorAll('#repLossRowsContainer .rep-loss-jenis')[i]?.focus();
            return;
        }
        if (!String(lossRows[i].keterangan || '').trim()) {
            showToast(`Loss #${i + 1}: Keterangan Loss wajib diisi.`, 'error');
            document.querySelectorAll('#repLossRowsContainer .rep-loss-ket')[i]?.focus();
            return;
        }
    }

    const btn = document.getElementById('btnRepClSaveAll');
    const txt = document.getElementById('btnRepClSaveAllText');
    if (btn) btn.disabled = true;
    if (txt) txt.textContent = 'Menyimpan...';

    try {
        const res = await fetchJson(`${API_CONVERTION_LEADS}?action=sync_daily`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                tanggal: dailyReportData.report_date,
                nama_sales: dailyReportData.nama_sales,
                deal_qty: dealQty,
                losses: lossRows.map((r) => ({
                    jenis_loss: r.jenis_loss,
                    keterangan: String(r.keterangan || '').trim(),
                })),
            }),
        });
        showToast(res.message || 'Convertion Leads berhasil disimpan ke Rekap Admin.', 'success');
        syncLossReasonPreview();
    } catch (err) {
        showToast(err.message || 'Gagal menyimpan Convertion Leads.', 'error');
    } finally {
        if (btn) btn.disabled = false;
        if (txt) txt.textContent = 'Simpan Convertion Leads Laptop';
    }
}

async function saveDailyGoogleReview(showFeedback = true) {
    if (!dailyReportData) {
        if (showFeedback) showToast('Data report harian belum dimuat.', 'error');
        return;
    }
    const grTodayVal = Math.max(0, parseInt(document.getElementById('repGrToday')?.value || '0', 10) || 0);
    const btn = document.getElementById('btnSaveGrToday');
    const btnLabel = document.getElementById('btnSaveGrTodayText');
    if (showFeedback) {
        if (btn) btn.disabled = true;
        if (btnLabel) btnLabel.textContent = 'Menyimpan...';
    }
    try {
        const res = await fetchJson(`${API_GOOGLE_REVIEWS}?action=save`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                nama_sales: dailyReportData.nama_sales,
                tanggal: dailyReportData.report_date,
                review_count: grTodayVal,
            }),
        });
        dailyReportData.google_review_today = Number(res.review_today ?? grTodayVal);
        if (typeof res.month_prev === 'number') {
            dailyReportData.google_review_prev = res.month_prev;
        }
        buildDailyReportText();
        if (showFeedback) {
            showToast(res.message || 'Review hari ini berhasil disimpan ke Rekap Google Review.', 'success');
        }
    } catch (err) {
        if (showFeedback) {
            showToast(err.message || 'Gagal menyimpan Google Review.', 'error');
        }
    } finally {
        if (showFeedback) {
            if (btn) btn.disabled = false;
            if (btnLabel) btnLabel.textContent = 'Simpan Google Review';
        }
    }
}

async function handleCopyReportText() {
    const textarea = document.getElementById('repOutputText');
    const btnText = document.getElementById('btnCopyReportText');
    const text = textarea.value;
    if (!text.trim()) {
        showToast('Belum ada teks report untuk disalin.', 'error');
        return;
    }

    // Simpan Google Review hari ini ke database secara otomatis agar terakumulasi
    if (dailyReportData) {
        const grToday = Math.max(0, parseInt(document.getElementById('repGrToday').value || '0', 10) || 0);
        fetchJson(`${API_GOOGLE_REVIEWS}?action=save`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                nama_sales: dailyReportData.nama_sales,
                tanggal: dailyReportData.report_date,
                review_count: grToday,
            }),
        }).catch(() => {});
    }

    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(text);
        } else {
            textarea.focus();
            textarea.select();
            document.execCommand('copy');
        }
        btnText.textContent = 'Tersalin!';
        showToast('Report harian berhasil disalin ke clipboard.', 'success');
        setTimeout(() => {
            btnText.textContent = 'Copy Text';
        }, 2000);
    } catch (err) {
        textarea.focus();
        textarea.select();
        document.execCommand('copy');
        showToast('Report harian berhasil disalin.', 'success');
    }
}

// =========================================================================
// List Laptop Aging (Read-Only: Lihat Daftar & Filter Saja)
// =========================================================================

function getAgingUmurBadgeClass(days) {
    if (days > 150) return 'badge-aging-red';
    if (days >= 120) return 'badge-aging-orange';
    return 'badge-h1';
}

async function loadSalesLaptopAging() {
    const params = new URLSearchParams({
        action: 'list',
        periode: salesAgingState.filters.periode,
        brand: salesAgingState.filters.brand,
        status: salesAgingState.filters.status,
        search: salesAgingState.filters.search,
        sort_by: salesAgingState.table.sort_by,
        sort_dir: salesAgingState.table.sort_dir,
        page: String(salesAgingState.table.page),
        per_page: String(salesAgingState.table.per_page),
    });

    try {
        const data = await fetchJson(`${API_AGING}?${params.toString()}`);
        salesAgingState.loadedOnce = true;
        salesAgingState.activePeriode = data.active_periode || 'ALL';
        const periods = data.periods || [];

        // Dropdown Brand
        const brandSel = document.getElementById('salesAgingFilterBrand');
        const brands = data.brands || [];
        const curBrand = salesAgingState.filters.brand;
        brandSel.innerHTML = '<option value="ALL">Semua Brand</option>';
        brands.forEach((b) => {
            const opt = document.createElement('option');
            opt.value = b;
            opt.textContent = b;
            brandSel.appendChild(opt);
        });
        brandSel.value = brands.includes(curBrand) ? curBrand : 'ALL';
        salesAgingState.filters.brand = brandSel.value;

        // 3 KPI Cards: Total Unit Aging, Stok Belum Terjual, Stok Sudah Terjual
        const sum = data.summary || {};
        const total = sum.total_unit || 0;
        const tersedia = sum.tersedia_unit || 0;
        const terjual = sum.terjual_unit || 0;
        const pctTersedia = total > 0 ? (tersedia / total) * 100 : 0;
        const pctTerjual = total > 0 ? (terjual / total) * 100 : 0;

        document.getElementById('salesAgingKpiTotal').textContent = `${fmtNum(total)} Unit`;
        document.getElementById('salesAgingKpiPeriodeInfo').textContent =
            periods.length === 0
                ? 'Belum ada data laptop aging'
                : salesAgingState.activePeriode === 'ALL'
                ? `Gabungan ${periods.length} periode tersimpan`
                : `Periode aktif: ${salesAgingState.activePeriode}`;

        document.getElementById('salesAgingKpiTersedia').textContent = `${fmtNum(tersedia)} Unit`;
        document.getElementById('salesAgingKpiTersediaPct').textContent = `${fmtPct(pctTersedia)} dari total aging`;

        document.getElementById('salesAgingKpiTerjual').textContent = `${fmtNum(terjual)} Unit`;
        document.getElementById('salesAgingKpiTerjualPct').textContent = `${fmtPct(pctTerjual)} dari total aging`;

        // Kartu Best Sell Out Aging (1 nama sales dengan penjualan aging terbanyak, tanpa nominal Rp)
        const best = sum.best_sell_out;
        const bestNameEl = document.getElementById('salesAgingKpiBestName');
        const bestSubEl = document.getElementById('salesAgingKpiBestSub');
        if (bestNameEl && bestSubEl) {
            if (best && best.nama_sales) {
                bestNameEl.textContent = best.nama_sales;
                bestNameEl.title = best.nama_sales;
                bestSubEl.textContent = `${fmtNum(best.total_unit)} Unit Terjual`;
            } else {
                bestNameEl.textContent = '-';
                bestNameEl.title = '';
                bestSubEl.textContent = 'Belum ada penjualan aging';
            }
        }

        // Brand Summary Chips (klik untuk filter cepat)
        const chipsWrap = document.getElementById('salesAgingBrandChips');
        const breakdown = sum.brand_breakdown || [];
        if (breakdown.length === 0) {
            chipsWrap.innerHTML = '<span class="filter-chip-muted">Tidak ada unit pada filter ini</span>';
        } else {
            chipsWrap.innerHTML = breakdown
                .map((b) => {
                    const activeCls = salesAgingState.filters.brand === b.brand ? ' aging-brand-chip-active' : '';
                    return `<button type="button" class="filter-chip aging-brand-chip${activeCls}" data-saging-brand="${escHtml(b.brand)}" title="Filter brand ${escHtml(b.brand)}">${escHtml(b.brand)}: <strong>${fmtNum(b.total)}</strong></button>`;
                })
                .join('');

            chipsWrap.querySelectorAll('[data-saging-brand]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const picked = btn.getAttribute('data-saging-brand');
                    salesAgingState.filters.brand = salesAgingState.filters.brand === picked ? 'ALL' : picked;
                    salesAgingState.table.page = 1;
                    loadSalesLaptopAging();
                });
            });
        }

        // Tabel Read-Only
        const rows = data.rows || [];
        const pg = data.pagination || {};
        const perLabel =
            salesAgingState.activePeriode && salesAgingState.activePeriode !== 'ALL'
                ? `Periode ${salesAgingState.activePeriode}`
                : 'Semua Periode';
        const prioritasUnit = sum.prioritas_unit || 0;
        const prioritasNote = prioritasUnit > 0 ? ` · ${fmtNum(prioritasUnit)} Aging Prioritas (>150 Hari)` : '';
        document.getElementById('salesAgingCountInfo').textContent =
            `${perLabel} · Total ${fmtNum(pg.total_rows || 0)} unit${prioritasNote} (hanya lihat & filter)`;

        const tbody = document.getElementById('salesAgingTableBody');
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="empty-cell">Tidak ada data Laptop Aging pada filter ini.</td></tr>';
        } else {
            const showPeriodeBadge = salesAgingState.activePeriode === 'ALL';
            const offset = pg.per_page === 'ALL' ? 0 : ((pg.page || 1) - 1) * (Number(pg.per_page) || 25);

            tbody.innerHTML = rows
                .map((r, idx) => {
                    const noDisplay = r.no_urut !== null && r.no_urut !== undefined ? r.no_urut : offset + idx + 1;
                    const umurCls = getAgingUmurBadgeClass(r.umur_hari);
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
                    const hargaStr = hargaH2 > 0 ? fmtIDR(hargaH2) : '-';
                    const priceCellHtml = `
                        <span class="aging-price-trigger" tabindex="0" data-hd="${hargaHd}" data-h1="${hargaH1}" data-h2="${hargaH2}">
                            <strong>${hargaStr}</strong>
                            ${hargaH2 > 0 ? '<span class="aging-price-tier-tag">H2</span>' : ''}
                        </span>
                    `;
                    const statusHtml = r.is_sold
                        ? `<span class="badge-h badge-h2">Sudah Terjual</span>
                           <div class="aging-sold-meta">${escHtml(r.sales || '-')}${r.tanggal_terjual ? ' · ' + escHtml(fmtDateID(r.tanggal_terjual)) : ''}</div>`
                        : `<span class="badge-h badge-aging-stock">Belum Terjual</span>`;

                    return `
                        <tr class="${rowCls}">
                            <td><strong>${escHtml(noDisplay)}</strong></td>
                            <td>
                                <div class="item-title">
                                    ${escHtml(r.nama_barang)}${prioritasBadge}
                                    ${showPeriodeBadge ? `<span class="badge-bonus">${escHtml(r.periode)}</span>` : ''}
                                </div>
                                ${r.spesifikasi ? `<div class="aging-spec-text" title="${escHtml(r.spesifikasi)}">${escHtml(r.spesifikasi)}</div>` : `<div class="item-meta">${escHtml(r.kategori || 'Laptop')}</div>`}
                            </td>
                            <td><span class="aging-brand-pill">${escHtml(r.brand || '-')}</span></td>
                            <td>${r.sn ? `<code class="aging-sn-code">${escHtml(r.sn)}</code>` : '<span class="item-meta">-</span>'}</td>
                            <td class="text-right num-acct">
                                <span class="badge-h ${umurCls}">${fmtNum(r.umur_hari)} Hari</span>
                                ${r.tanggal_masuk ? `<div class="item-meta">Masuk: ${escHtml(fmtDateID(r.tanggal_masuk))}</div>` : ''}
                            </td>
                            <td class="text-right num-acct">${priceCellHtml}</td>
                            <td>${statusHtml}</td>
                        </tr>
                    `;
                })
                .join('');
            bindSalesAgingPriceTooltips(tbody);
        }

        // Pagination
        const pgInfo = document.getElementById('salesAgingPaginationInfo');
        const pgCtrl = document.getElementById('salesAgingPaginationControls');
        const totalRows = pg.total_rows || 0;
        const page = pg.page || 1;
        const totalPages = pg.total_pages || 1;

        if (totalRows === 0) {
            pgInfo.textContent = 'Menampilkan 0 unit';
            pgCtrl.innerHTML = '';
        } else if (pg.per_page === 'ALL') {
            pgInfo.textContent = `Menampilkan semua ${fmtNum(totalRows)} unit`;
            pgCtrl.innerHTML = '';
        } else {
            const perPage = Number(pg.per_page) || 25;
            const start = (page - 1) * perPage + 1;
            const end = Math.min(page * perPage, totalRows);
            pgInfo.textContent = `Menampilkan ${fmtNum(start)}–${fmtNum(end)} dari ${fmtNum(totalRows)} unit (Hal ${page}/${totalPages})`;

            const btns = [];
            btns.push(`<button type="button" class="page-btn" data-sapage="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&laquo;</button>`);
            const startP = Math.max(1, page - 2);
            const endP = Math.min(totalPages, page + 2);
            for (let p = startP; p <= endP; p++) {
                btns.push(`<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-sapage="${p}">${p}</button>`);
            }
            btns.push(`<button type="button" class="page-btn" data-sapage="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&raquo;</button>`);
            pgCtrl.innerHTML = btns.join('');

            pgCtrl.querySelectorAll('[data-sapage]').forEach((b) => {
                b.addEventListener('click', () => {
                    const target = Number(b.getAttribute('data-sapage'));
                    if (target >= 1 && target <= totalPages && target !== page) {
                        salesAgingState.table.page = target;
                        loadSalesLaptopAging();
                    }
                });
            });
        }

        // Update sort icons
        document.querySelectorAll('#salesAgingTable th[data-saging-sort]').forEach((th) => {
            th.classList.remove('sort-asc', 'sort-desc');
            const col = th.getAttribute('data-saging-sort');
            if (col === salesAgingState.table.sort_by) {
                th.classList.add(salesAgingState.table.sort_dir === 'ASC' ? 'sort-asc' : 'sort-desc');
            }
        });
    } catch (err) {
        document.getElementById('salesAgingTableBody').innerHTML =
            `<tr><td colspan="7" class="empty-cell">Gagal memuat List Laptop Aging: ${escHtml(err.message)}</td></tr>`;
        showToast(err.message, 'error');
    }
}

function bindSalesAgingPriceTooltips(container) {
    if (!container) return;
    let tip = document.getElementById('agingPriceHoverTooltip');
    if (!tip) {
        tip = document.createElement('div');
        tip.id = 'agingPriceHoverTooltip';
        tip.className = 'aging-price-tooltip hidden';
        document.body.appendChild(tip);
    }
    const showTip = (trigger) => {
        const hd = Number(trigger.getAttribute('data-hd') || 0);
        const h1 = Number(trigger.getAttribute('data-h1') || 0);
        const h2 = Number(trigger.getAttribute('data-h2') || 0);
        tip.innerHTML = `
            <div class="aging-price-tooltip-title">Informasi Harga</div>
            <div class="aging-price-tooltip-row is-hd"><span class="apt-lbl">HD</span><span class="apt-val">${hd > 0 ? fmtIDR(hd) : '-'}</span></div>
            <div class="aging-price-tooltip-row is-h1"><span class="apt-lbl">H1</span><span class="apt-val">${h1 > 0 ? fmtIDR(h1) : '-'}</span></div>
            <div class="aging-price-tooltip-row is-h2"><span class="apt-lbl">H2</span><span class="apt-val">${h2 > 0 ? fmtIDR(h2) : '-'}</span></div>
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

const salesPriceListState = {
    filters: {
        kategori: 'ALL',
        brand: 'ALL',
        laptop_aging: 'all',
        search: '',
    },
    table: {
        page: 1,
        per_page: '50',
        sort_by: 'urutan',
        sort_dir: 'ASC',
    },
};

function fmtPlDateTime(dtStr) {
    if (!dtStr) return '-';
    const d = new Date(String(dtStr).replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return String(dtStr);
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const hh = String(d.getHours()).padStart(2, '0');
    const mm = String(d.getMinutes()).padStart(2, '0');
    return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()} · ${hh}:${mm}`;
}

function renderSalesPlPriceCell(price, strike, extraCls = '') {
    const num = Math.round(Number(price) || 0);
    const mainTxt = num > 0 ? fmtIDR(num) : '-';
    if (strike && Number(strike) > num) {
        return `
            <div class="pl-price-cell">
                <span class="pl-price-strike">${escHtml(fmtIDR(strike))}</span>
                <span class="pl-price-main is-promo ${extraCls}">${escHtml(mainTxt)}</span>
            </div>
        `;
    }
    return `<div class="pl-price-cell"><span class="pl-price-main ${extraCls}">${escHtml(mainTxt)}</span></div>`;
}

async function loadSalesPriceList() {
    const tbody = document.getElementById('splTableBody');
    if (!tbody) return;

    const params = new URLSearchParams({
        action: 'list',
        kategori: salesPriceListState.filters.kategori,
        brand: salesPriceListState.filters.brand,
        laptop_aging: salesPriceListState.filters.laptop_aging,
        search: salesPriceListState.filters.search,
        sort_by: salesPriceListState.table.sort_by,
        sort_dir: salesPriceListState.table.sort_dir,
        page: String(salesPriceListState.table.page),
        per_page: String(salesPriceListState.table.per_page),
    });

    try {
        const res = await fetchJson(`${API_PRICELIST}?${params.toString()}`);
        const kpi = res.kpi || {};
        const pag = res.pagination || {};
        const rows = res.data || [];

        const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        setTxt('splKpiTotal', `${fmtNum(kpi.total_items || 0)} Item`);
        setTxt('splKpiStok', `Total stok tersedia: ${fmtNum(kpi.total_stok || 0)} unit`);
        setTxt('splKpiKategori', `${fmtNum(kpi.total_kategori || 0)} Kategori`);
        setTxt('splKpiBrand', `${fmtNum(kpi.total_brand || 0)} brand terdaftar`);
        setTxt('splKpiLastSync', fmtPlDateTime(kpi.synced_at));

        const fillSelect = (id, opts, defLabel, curVal) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.innerHTML = `<option value="ALL">${defLabel}</option>`;
            (opts || []).forEach((v) => {
                const o = document.createElement('option');
                o.value = v;
                o.textContent = v;
                el.appendChild(o);
            });
            el.value = (opts || []).includes(curVal) ? curVal : 'ALL';
        };
        fillSelect('splFilterKategori', res.filters?.kategori || [], 'Semua Kategori', salesPriceListState.filters.kategori);
        fillSelect('splFilterBrand', res.filters?.brand || [], 'Semua Brand', salesPriceListState.filters.brand);

        const colSpan = IS_CS_USER ? 8 : 7;

        if (rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${colSpan}" class="empty-cell">Belum ada data Price List yang sesuai filter.</td></tr>`;
        } else {
            const perNum = pag.per_page === 'ALL' ? rows.length : Number(pag.per_page || 50);
            const startNo = ((Number(pag.page || 1) - 1) * perNum) + 1;
            tbody.innerHTML = rows.map((r, idx) => {
                const stokNum = Number(r.stok || 0);
                const specHtml = r.spesifikasi ? `<div class="pl-item-spec">${escHtml(r.spesifikasi)}</div>` : '';
                const agingDaysTxt = Number(r.aging_max_days || 0) > 0 ? ` · ${fmtNum(r.aging_max_days)} hr` : '';
                const agingTitle = r.is_aging
                    ? `Status Aging · ${fmtNum(r.aging_qty || 1)} unit${r.aging_periode ? ` (${r.aging_periode})` : ''}`
                    : '';
                const agingMark = r.is_aging
                    ? ` <span class="pl-aging-badge" title="${escHtml(agingTitle)}"><span class="pl-aging-badge-dot"></span>AGING${escHtml(agingDaysTxt)}</span>`
                    : '';
                const rowCls = r.is_aging ? ' class="pl-row-aging"' : '';
                const hdCell = IS_CS_USER
                    ? `<td class="text-right">${renderSalesPlPriceCell(r.harga_hd, r.harga_hd_coret)}</td>`
                    : '';
                const copyText = [String(r.nama_barang || '').trim(), String(r.spesifikasi || '').trim()]
                    .filter(Boolean)
                    .join('\n');
                return `
                    <tr${rowCls}>
                        <td class="col-no">${startNo + idx}</td>
                        <td><span class="pl-cat-badge">${escHtml(r.kategori)}</span></td>
                        <td>${r.brand ? `<span class="pl-brand-badge">${escHtml(r.brand)}</span>` : '-'}</td>
                        <td>
                            <div class="pl-item-cell">
                                <div class="pl-item-main">
                                    <div class="pl-item-name">${escHtml(r.nama_barang)}${agingMark}</div>
                                    ${specHtml}
                                </div>
                                <button type="button" class="pl-copy-btn" data-pl-copy="${escHtml(copyText)}" title="Salin Nama Barang &amp; Spesifikasi">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                    <span>Salin</span>
                                </button>
                            </div>
                        </td>
                        <td class="text-center"><span class="pl-stok-badge ${stokNum > 0 ? '' : 'is-zero'}">${fmtNum(stokNum)}</span></td>
                        ${hdCell}
                        <td class="text-right">${renderSalesPlPriceCell(r.harga_h1, r.harga_h1_coret)}</td>
                        <td class="text-right">${renderSalesPlPriceCell(r.harga_h2, r.harga_h2_coret, 'pl-price-h2')}</td>
                    </tr>
                `;
            }).join('');
        }

        const pgInfo = document.getElementById('splPaginationInfo');
        const pgCtrl = document.getElementById('splPaginationControls');
        const total = Number(pag.total || 0);
        const page = Number(pag.page || 1);
        const totalPages = Math.max(1, Number(pag.total_pages || 1));

        if (pgInfo && pgCtrl) {
            if (total === 0) {
                pgInfo.textContent = 'Menampilkan 0 item';
                pgCtrl.innerHTML = '';
            } else if (pag.per_page === 'ALL') {
                pgInfo.textContent = `Menampilkan semua ${fmtNum(total)} item`;
                pgCtrl.innerHTML = '';
            } else {
                const perPage = Number(pag.per_page || 50);
                const from = ((page - 1) * perPage) + 1;
                const to = Math.min(total, from + rows.length - 1);
                pgInfo.textContent = `Menampilkan ${fmtNum(from)}–${fmtNum(to)} dari ${fmtNum(total)} item`;
                const btns = [];
                btns.push(`<button type="button" class="page-btn" data-splpage="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&laquo;</button>`);
                const start = Math.max(1, page - 2);
                const end = Math.min(totalPages, page + 2);
                for (let p = start; p <= end; p++) {
                    btns.push(`<button type="button" class="page-btn ${p === page ? 'active' : ''}" data-splpage="${p}">${p}</button>`);
                }
                btns.push(`<button type="button" class="page-btn" data-splpage="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&raquo;</button>`);
                pgCtrl.innerHTML = btns.join('');
                pgCtrl.querySelectorAll('[data-splpage]').forEach((b) => {
                    b.addEventListener('click', () => {
                        const target = Number(b.getAttribute('data-splpage'));
                        if (target >= 1 && target <= totalPages && target !== page) {
                            salesPriceListState.table.page = target;
                            loadSalesPriceList();
                        }
                    });
                });
            }
        }

        document.querySelectorAll('#splTable th[data-spl-sort]').forEach((th) => {
            th.classList.remove('sort-asc', 'sort-desc');
            if (th.getAttribute('data-spl-sort') === salesPriceListState.table.sort_by) {
                th.classList.add(salesPriceListState.table.sort_dir === 'ASC' ? 'sort-asc' : 'sort-desc');
            }
        });
    } catch (err) {
        const colSpan = IS_CS_USER ? 8 : 7;
        tbody.innerHTML = `<tr><td colspan="${colSpan}" class="empty-cell">Gagal memuat Price List: ${escHtml(err.message)}</td></tr>`;
        showToast(err.message, 'error');
    }
}

function buildSalesPlFilterSummary() {
    const parts = [];
    if (salesPriceListState.filters.kategori && salesPriceListState.filters.kategori !== 'ALL') {
        parts.push(`Kategori: ${salesPriceListState.filters.kategori}`);
    }
    if (salesPriceListState.filters.brand && salesPriceListState.filters.brand !== 'ALL') {
        parts.push(`Brand: ${salesPriceListState.filters.brand}`);
    }
    if (salesPriceListState.filters.laptop_aging === 'aging') {
        parts.push('Laptop: Aging');
    } else if (salesPriceListState.filters.laptop_aging === 'non_aging') {
        parts.push('Laptop: Non-Aging');
    }
    if (salesPriceListState.filters.search) {
        parts.push(`Cari: "${salesPriceListState.filters.search}"`);
    }
    return parts.length > 0 ? parts.join(' · ') : 'Semua Produk';
}

function openSalesPlPdfModal() {
    const modal = document.getElementById('splDownloadPdfModal');
    if (!modal) return;
    const sumEl = document.getElementById('splPdfFilterSummary');
    if (sumEl) {
        sumEl.textContent = `Filter aktif yang akan diunduh: ${buildSalesPlFilterSummary()}`;
    }
    modal.classList.remove('hidden');
}

function closeSalesPlPdfModal() {
    const modal = document.getElementById('splDownloadPdfModal');
    if (modal) modal.classList.add('hidden');
}

async function handleConfirmSalesDownloadPlPdf() {
    // Akun CS boleh pilih HD, H1, H2; akun Sales hanya H1 dan H2
    const tiers = [];
    if (IS_CS_USER && document.getElementById('splPdfOptHd')?.checked) tiers.push('hd');
    if (document.getElementById('splPdfOptH1')?.checked) tiers.push('h1');
    if (document.getElementById('splPdfOptH2')?.checked) tiers.push('h2');

    if (tiers.length === 0) {
        showToast(
            IS_CS_USER
                ? 'Pilih minimal satu tier harga (HD, H1, atau H2).'
                : 'Pilih minimal satu tier harga (H1 atau H2).',
            'error'
        );
        return;
    }

    const btn = document.getElementById('btnConfirmSalesDownloadPlPdf');
    const btnTxt = document.getElementById('btnConfirmSalesDownloadPlPdfText');
    if (btn) btn.disabled = true;
    if (btnTxt) btnTxt.textContent = 'Menyiapkan PDF...';

    try {
        const params = new URLSearchParams({
            action: 'list',
            kategori: salesPriceListState.filters.kategori,
            brand: salesPriceListState.filters.brand,
            laptop_aging: salesPriceListState.filters.laptop_aging,
            search: salesPriceListState.filters.search,
            sort_by: salesPriceListState.table.sort_by,
            sort_dir: salesPriceListState.table.sort_dir,
            per_page: 'ALL',
            auto_sync: '0',
        });
        const res = await fetchJson(`${API_PRICELIST}?${params.toString()}`);
        const filename = window.generatePriceListPdf({
            items: res.data || [],
            tiers,
            branchConfig: APP_CONFIG,
            filterLabel: buildSalesPlFilterSummary(),
            isSuperAdmin: false,
            allowHd: IS_CS_USER,
        });
        closeSalesPlPdfModal();
        showToast(`File PDF berhasil diunduh: ${filename}`, 'success');
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        if (btn) btn.disabled = false;
        if (btnTxt) btnTxt.textContent = 'Download .PDF';
    }
}

function switchSalesView(viewName) {
    if (IS_CS_USER && !['pencapaian', 'aging', 'pricelist', 'shift-handover', 'wa-crm'].includes(viewName)) {
        viewName = 'pencapaian';
    }
    if (!IS_CS_USER && (viewName === 'shift-handover' || viewName === 'wa-crm')) {
        viewName = 'pencapaian';
    }

    const viewPencapaian = document.getElementById('viewPencapaian');
    const viewReport = document.getElementById('viewReport');
    const viewAging = document.getElementById('viewAging');
    const viewPriceList = document.getElementById('viewSalesPriceList');
    const viewPlKomponenPc = document.getElementById('viewPlKomponenPc');
    const viewShiftHandover = document.getElementById('viewShiftHandover');
    const viewWaCrm = document.getElementById('viewWaCrm');
    const viewProfil = document.getElementById('viewProfil');
    const navPencapaian = document.getElementById('navPencapaian');
    const navReport = document.getElementById('navReport');
    const navAging = document.getElementById('navAging');
    const navPriceList = document.getElementById('navSalesPriceList');
    const navPlKomponenPc = document.getElementById('navSalesPlKomponenPc');
    const navShiftHandover = document.getElementById('navShiftHandover');
    const navWaCrm = document.getElementById('navWaCrm');
    const navProfil = document.getElementById('navProfil');
    const pageTitle = document.getElementById('salesPageTitle');

    if (viewPencapaian) viewPencapaian.classList.toggle('hidden', viewName !== 'pencapaian');
    if (viewReport) viewReport.classList.toggle('hidden', viewName !== 'report');
    if (viewAging) viewAging.classList.toggle('hidden', viewName !== 'aging');
    if (viewPriceList) viewPriceList.classList.toggle('hidden', viewName !== 'pricelist');
    if (viewPlKomponenPc) viewPlKomponenPc.classList.toggle('hidden', viewName !== 'pl-komponen-pc');
    if (viewShiftHandover) viewShiftHandover.classList.toggle('hidden', viewName !== 'shift-handover');
    if (viewWaCrm) viewWaCrm.classList.toggle('hidden', viewName !== 'wa-crm');
    if (viewProfil) viewProfil.classList.toggle('hidden', viewName !== 'profil');

    if (navPencapaian) navPencapaian.classList.toggle('active', viewName === 'pencapaian');
    if (navReport) navReport.classList.toggle('active', viewName === 'report');
    if (navAging) navAging.classList.toggle('active', viewName === 'aging');
    if (navPriceList) navPriceList.classList.toggle('active', viewName === 'pricelist');
    if (navPlKomponenPc) navPlKomponenPc.classList.toggle('active', viewName === 'pl-komponen-pc');
    if (navShiftHandover) navShiftHandover.classList.toggle('active', viewName === 'shift-handover');
    if (navWaCrm) navWaCrm.classList.toggle('active', viewName === 'wa-crm');
    if (navProfil) navProfil.classList.toggle('active', viewName === 'profil');

    const globalLsiWrap = document.getElementById('salesGlobalLsiWrap');
    if (globalLsiWrap) globalLsiWrap.classList.toggle('hidden', viewName !== 'pencapaian');

    const titles = {
        pencapaian: IS_CS_USER ? 'Dashboard Store' : 'Pencapaian Sales',
        report: 'Report Harian',
        aging: 'List Laptop Aging',
        pricelist: 'Price List',
        'pl-komponen-pc': 'PL Komponen PC',
        'shift-handover': 'Serah Terima Setoran Shift',
        'wa-crm': 'CRM WhatsApp',
        profil: 'Edit Profil',
    };
    if (pageTitle) pageTitle.textContent = titles[viewName] || (IS_CS_USER ? 'Dashboard Store' : 'Pencapaian Sales');

    if (viewName === 'report' && !IS_CS_USER && !dailyReportData) {
        loadDailyReport({ autoFillDeal: true });
    }
    if (viewName === 'aging') {
        loadSalesLaptopAging();
    }
    if (viewName === 'pricelist') {
        loadSalesPriceList();
    }
    if (viewName === 'pl-komponen-pc' && typeof window.loadPlKomponenPcView === 'function') {
        window.loadPlKomponenPcView();
    }
    if (viewName === 'shift-handover' && IS_CS_USER && typeof window.initShiftHandoverView === 'function') {
        window.initShiftHandoverView();
    }
    if (viewName === 'wa-crm' && IS_CS_USER && typeof window.initWaCrmView === 'function') {
        window.initWaCrmView();
    }
}

async function handleProfileSubmit(e) {
    e.preventDefault();
    const namaLengkap = document.getElementById('profNamaLengkap').value.trim();
    const currentPassword = document.getElementById('profCurrentPassword').value;
    const newPassword = document.getElementById('profNewPassword').value;
    const confirmPassword = document.getElementById('profConfirmPassword').value;

    if (!namaLengkap) {
        showToast('Nama lengkap tidak boleh kosong.', 'error');
        return;
    }
    if (newPassword || confirmPassword) {
        if (!currentPassword) {
            showToast('Masukkan password lama untuk mengubah password.', 'error');
            return;
        }
        if (newPassword.length < 6) {
            showToast('Password baru minimal 6 karakter.', 'error');
            return;
        }
        if (newPassword !== confirmPassword) {
            showToast('Konfirmasi password baru tidak cocok.', 'error');
            return;
        }
    }

    const btn = document.getElementById('btnSaveProfile');
    btn.disabled = true;
    try {
        const res = await fetchJson(`${API_PROFILE}?action=update`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                nama_lengkap: namaLengkap,
                current_password: currentPassword,
                new_password: newPassword,
                confirm_password: confirmPassword,
            }),
        });
        document.getElementById('sidebarUserName').textContent = res.data.nama_lengkap;
        document.getElementById('topbarUserName').textContent = res.data.nama_lengkap;
        document.getElementById('profCurrentPassword').value = '';
        document.getElementById('profNewPassword').value = '';
        document.getElementById('profConfirmPassword').value = '';
        showToast(res.message, 'success');
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.disabled = false;
    }
}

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

    // Switch views
    const navPencapaianBtn = document.getElementById('navPencapaian');
    if (navPencapaianBtn) {
        navPencapaianBtn.addEventListener('click', () => {
            switchSalesView('pencapaian');
            toggleSidebar(false);
        });
    }
    const navReportBtn = document.getElementById('navReport');
    if (navReportBtn) {
        navReportBtn.addEventListener('click', () => {
            switchSalesView('report');
            toggleSidebar(false);
        });
    }
    const navAgingBtn = document.getElementById('navAging');
    if (navAgingBtn) {
        navAgingBtn.addEventListener('click', () => {
            switchSalesView('aging');
            toggleSidebar(false);
        });
    }
    const navSpl = document.getElementById('navSalesPriceList');
    if (navSpl) {
        navSpl.addEventListener('click', () => {
            switchSalesView('pricelist');
            toggleSidebar(false);
        });
    }
    const navPlPc = document.getElementById('navSalesPlKomponenPc');
    if (navPlPc) {
        navPlPc.addEventListener('click', () => {
            switchSalesView('pl-komponen-pc');
            toggleSidebar(false);
        });
    }
    const navShiftHandoverBtn = document.getElementById('navShiftHandover');
    if (navShiftHandoverBtn) {
        navShiftHandoverBtn.addEventListener('click', () => {
            switchSalesView('shift-handover');
            toggleSidebar(false);
        });
    }
    const navWaCrmBtn = document.getElementById('navWaCrm');
    if (navWaCrmBtn) {
        navWaCrmBtn.addEventListener('click', () => {
            switchSalesView('wa-crm');
            toggleSidebar(false);
        });
    }
    const navProfilBtn = document.getElementById('navProfil');
    if (navProfilBtn) {
        navProfilBtn.addEventListener('click', () => {
            switchSalesView('profil');
            toggleSidebar(false);
        });
    }

    // Price List (Sales Read-Only) Filter & Sort Events
    const onSplFilter = () => {
        salesPriceListState.filters.kategori = document.getElementById('splFilterKategori')?.value || 'ALL';
        salesPriceListState.filters.brand = document.getElementById('splFilterBrand')?.value || 'ALL';
        salesPriceListState.filters.laptop_aging = document.getElementById('splFilterLaptopAging')?.value || 'all';
        salesPriceListState.table.page = 1;
        loadSalesPriceList();
    };
    ['splFilterKategori', 'splFilterBrand', 'splFilterLaptopAging'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', onSplFilter);
    });
    let splSearchTimer = null;
    const splSearchEl = document.getElementById('splFilterSearch');
    if (splSearchEl) {
        splSearchEl.addEventListener('input', (e) => {
            clearTimeout(splSearchTimer);
            splSearchTimer = setTimeout(() => {
                salesPriceListState.filters.search = e.target.value.trim();
                salesPriceListState.table.page = 1;
                loadSalesPriceList();
            }, 260);
        });
    }
    const splResetBtn = document.getElementById('btnSplResetFilters');
    if (splResetBtn) {
        splResetBtn.addEventListener('click', () => {
            salesPriceListState.filters = { kategori: 'ALL', brand: 'ALL', laptop_aging: 'all', search: '' };
            if (document.getElementById('splFilterKategori')) document.getElementById('splFilterKategori').value = 'ALL';
            if (document.getElementById('splFilterBrand')) document.getElementById('splFilterBrand').value = 'ALL';
            if (document.getElementById('splFilterLaptopAging')) document.getElementById('splFilterLaptopAging').value = 'all';
            if (document.getElementById('splFilterSearch')) document.getElementById('splFilterSearch').value = '';
            salesPriceListState.table.page = 1;
            loadSalesPriceList();
        });
    }
    const splPerPage = document.getElementById('splPerPage');
    if (splPerPage) {
        splPerPage.addEventListener('change', (e) => {
            salesPriceListState.table.per_page = e.target.value;
            salesPriceListState.table.page = 1;
            loadSalesPriceList();
        });
    }

    // Download Price List PDF (Khusus Sales: H1 & H2)
    const btnSalesDlPdf = document.getElementById('btnSalesDownloadPlPdf');
    if (btnSalesDlPdf) btnSalesDlPdf.addEventListener('click', openSalesPlPdfModal);

    const btnCloseSplPdf = document.getElementById('btnCloseSplPdfModal');
    if (btnCloseSplPdf) btnCloseSplPdf.addEventListener('click', closeSalesPlPdfModal);

    const btnCancelSplPdf = document.getElementById('btnCancelSplPdfModal');
    if (btnCancelSplPdf) btnCancelSplPdf.addEventListener('click', closeSalesPlPdfModal);

    const splPdfOverlay = document.getElementById('splDownloadPdfModal');
    if (splPdfOverlay) {
        splPdfOverlay.addEventListener('click', (e) => {
            if (e.target === splPdfOverlay) closeSalesPlPdfModal();
        });
    }

    const btnConfirmSalesPdf = document.getElementById('btnConfirmSalesDownloadPlPdf');
    if (btnConfirmSalesPdf) btnConfirmSalesPdf.addEventListener('click', handleConfirmSalesDownloadPlPdf);
    document.querySelectorAll('#splTable th[data-spl-sort]').forEach((th) => {
        th.addEventListener('click', () => {
            const col = th.getAttribute('data-spl-sort');
            if (salesPriceListState.table.sort_by === col) {
                salesPriceListState.table.sort_dir = salesPriceListState.table.sort_dir === 'ASC' ? 'DESC' : 'ASC';
            } else {
                salesPriceListState.table.sort_by = col;
                salesPriceListState.table.sort_dir = (col === 'stok' || col.startsWith('harga_')) ? 'DESC' : 'ASC';
            }
            salesPriceListState.table.page = 1;
            loadSalesPriceList();
        });
    });

    document.getElementById('splTableBody')?.addEventListener('click', async (e) => {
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
            showToast('Nama barang & spesifikasi berhasil disalin.', 'success');
            setTimeout(() => {
                btn.classList.remove('is-copied');
                if (lbl) lbl.textContent = 'Salin';
            }, 1600);
        } catch (_) {
            showToast('Gagal menyalin teks.', 'error');
        }
    });

    // List Laptop Aging (Read-Only) Filter & Sort Events
    const onSalesAgingFilter = () => {
        salesAgingState.filters.brand = document.getElementById('salesAgingFilterBrand').value;
        salesAgingState.filters.status = document.getElementById('salesAgingFilterStatus').value;
        salesAgingState.table.page = 1;
        loadSalesLaptopAging();
    };
    ['salesAgingFilterBrand', 'salesAgingFilterStatus'].forEach((id) => {
        document.getElementById(id).addEventListener('change', onSalesAgingFilter);
    });

    let salesAgingSearchTimer = null;
    document.getElementById('salesAgingFilterSearch').addEventListener('input', (e) => {
        clearTimeout(salesAgingSearchTimer);
        salesAgingSearchTimer = setTimeout(() => {
            salesAgingState.filters.search = e.target.value.trim();
            salesAgingState.table.page = 1;
            loadSalesLaptopAging();
        }, 260);
    });

    document.getElementById('btnSalesAgingReset').addEventListener('click', () => {
        salesAgingState.filters.brand = 'ALL';
        salesAgingState.filters.status = 'ALL';
        salesAgingState.filters.search = '';
        document.getElementById('salesAgingFilterBrand').value = 'ALL';
        document.getElementById('salesAgingFilterStatus').value = 'ALL';
        document.getElementById('salesAgingFilterSearch').value = '';
        salesAgingState.table.page = 1;
        loadSalesLaptopAging();
    });

    document.getElementById('salesAgingPerPage').addEventListener('change', (e) => {
        salesAgingState.table.per_page = e.target.value;
        salesAgingState.table.page = 1;
        loadSalesLaptopAging();
    });

    document.querySelectorAll('#salesAgingTable th[data-saging-sort]').forEach((th) => {
        th.addEventListener('click', () => {
            const col = th.getAttribute('data-saging-sort');
            if (salesAgingState.table.sort_by === col) {
                salesAgingState.table.sort_dir = salesAgingState.table.sort_dir === 'ASC' ? 'DESC' : 'ASC';
            } else {
                salesAgingState.table.sort_by = col;
                salesAgingState.table.sort_dir = col === 'nama_barang' || col === 'brand' || col === 'no_urut' ? 'ASC' : 'DESC';
            }
            salesAgingState.table.page = 1;
            loadSalesLaptopAging();
        });
    });

    // Report Harian events (khusus User Sales)
    if (!IS_CS_USER) {
        document.getElementById('repDate')?.addEventListener('change', () => {
            loadDailyReport({ autoFillDeal: true });
        });
        document.getElementById('repSalesSelect')?.addEventListener('change', () => {
            loadDailyReport({ autoFillDeal: true });
        });
        document.getElementById('repIncludeBonus')?.addEventListener('change', buildDailyReportText);

        document.getElementById('repLeads')?.addEventListener('input', (e) => {
            e.target.dataset.manualEdited = '1';
            buildDailyReportText();
        });
        document.getElementById('repNoDeal')?.addEventListener('input', (e) => {
            const val = Math.max(0, Math.min(50, parseInt(e.target.value || '0', 10) || 0));
            renderDynamicLossRows(val);
        });
        document.getElementById('repLossRowsContainer')?.addEventListener('input', syncLossReasonPreview);
        document.getElementById('repLossRowsContainer')?.addEventListener('change', syncLossReasonPreview);
        document.getElementById('btnRepClSaveAll')?.addEventListener('click', handleSalesSyncConvertionLeads);

        const syncLeadsAccSum = () => {
            const d = parseInt(document.getElementById('repDealAcc')?.value || '0', 10) || 0;
            const nd = parseInt(document.getElementById('repNoDealAcc')?.value || '0', 10) || 0;
            const leadsAccEl = document.getElementById('repLeadsAcc');
            if (leadsAccEl) leadsAccEl.value = String(d + nd);
            buildDailyReportText();
        };

        document.getElementById('repDealAcc')?.addEventListener('input', syncLeadsAccSum);
        document.getElementById('repNoDealAcc')?.addEventListener('input', syncLeadsAccSum);
        document.getElementById('repLeadsAcc')?.addEventListener('input', buildDailyReportText);
        document.getElementById('repReasonNoDealAcc')?.addEventListener('input', buildDailyReportText);

        const stepGrToday = (delta) => {
            const el = document.getElementById('repGrToday');
            if (!el) return;
            const cur = Math.max(0, parseInt(el.value || '0', 10) || 0);
            el.value = String(Math.max(0, cur + delta));
            el.dispatchEvent(new Event('input', { bubbles: true }));
        };
        document.getElementById('btnRepGrMinus')?.addEventListener('click', () => stepGrToday(-1));
        document.getElementById('btnRepGrPlus')?.addEventListener('click', () => stepGrToday(1));

        let grSaveTimer = null;
        document.getElementById('repGrToday')?.addEventListener('input', () => {
            buildDailyReportText();
            if (!dailyReportData) return;
            clearTimeout(grSaveTimer);
            grSaveTimer = setTimeout(() => {
                saveDailyGoogleReview(false);
            }, 450);
        });
        document.getElementById('btnSaveGrToday')?.addEventListener('click', () => {
            clearTimeout(grSaveTimer);
            saveDailyGoogleReview(true);
        });

        document.getElementById('btnCopyReport')?.addEventListener('click', handleCopyReportText);

        // Filter tanggal kalender mandiri di setiap kartu rekapitulasi
        wireSalesRecapCardDateFilters();

        // Profile form
        document.getElementById('profileForm')?.addEventListener('submit', handleProfileSubmit);
    }

    // 1 Filter terpadu With LSI / Without LSI untuk seluruh kartu pencapaian (User Sales & User CS)
    const salesLsiSelect = document.getElementById('salesFilterLsiMode');
    if (salesLsiSelect) {
        salesLsiSelect.value = salesState.lsi_mode || 'with_lsi';
        salesLsiSelect.addEventListener('change', (e) => {
            salesState.lsi_mode = e.target.value === 'without_lsi' ? 'without_lsi' : 'with_lsi';
            loadSalesPencapaian();
        });
    }

    // Default tampilan awal: hanya bulan berjalan (tanggal 1 s/d akhir bulan ini)
    applyDefaultCurrentMonthSalesDates();
    if (!IS_CS_USER) {
        syncSalesRecapCardDateUI(salesState.date_from, salesState.date_to);
    }

    // Initial load
    initSalesMidnightAutoLogout();
    loadSalesPencapaian();
});

function initSalesMidnightAutoLogout() {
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
