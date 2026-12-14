/**
 * Rekap Google Review — KLA Computer Kediri
 * Mengelola input & rekap Google Review per sales per bulan berjalan.
 */

(() => {
    const API_GR = 'api/google_reviews.php';
    const APP_CFG = window.APP_CONFIG || { branch_label: 'Cabang Kediri' };
    const MONTH_NAMES = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    const $ = (id) => document.getElementById(id);

    const now = new Date();
    const grState = {
        activeView: false,
        savedMainSubtitle: '',
        bulan: now.getMonth() + 1,
        tahun: now.getFullYear(),
        today: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`,
        salesList: [],
        summary: [],
        dailyEntries: [],
        totals: {
            grand_total: 0,
            today_total: 0,
            sales_count: 0,
            avg_per_sales: 0,
            top_sales: '-',
            top_count: 0,
        },
        search: '',
        activeTab: 'rekap', // 'rekap' | 'harian'
        isSaving: false,
    };

    const esc = (str) =>
        String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

    const notify = (msg, type = 'success') => {
        if (typeof showToast === 'function') {
            showToast(msg, type);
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

    async function readJsonSafe(res) {
        const text = await res.text();
        if (!text || !text.trim()) {
            throw new Error(`Respons server kosong (HTTP ${res.status}). Silakan muat ulang halaman.`);
        }
        try {
            return JSON.parse(text);
        } catch (_) {
            throw new Error(`Respons server bukan JSON valid (HTTP ${res.status}).`);
        }
    }

    function getPeriodLabel() {
        return `${MONTH_NAMES[grState.bulan - 1] || 'Bulan'} ${grState.tahun}`;
    }

    function formatDateId(dateStr) {
        const m = String(dateStr || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return dateStr || '-';
        const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${parseInt(m[3], 10)} ${shortMonths[parseInt(m[2], 10) - 1] || m[2]} ${m[1]}`;
    }

    function populatePeriodSelectors() {
        const bulanEl = $('grFilterBulan');
        const tahunEl = $('grFilterTahun');
        if (bulanEl) {
            bulanEl.value = String(grState.bulan);
        }
        if (tahunEl) {
            const currentYear = new Date().getFullYear();
            const years = [];
            for (let y = currentYear + 1; y >= Math.min(2024, currentYear - 2); y--) {
                years.push(y);
            }
            tahunEl.innerHTML = years
                .map((y) => `<option value="${y}" ${y === grState.tahun ? 'selected' : ''}>${y}</option>`)
                .join('');
        }
    }

    function populateSalesDropdown() {
        const sel = $('grInputSales');
        if (!sel) return;
        const prev = sel.value;
        const opts = ['<option value="">-- Pilih Sales --</option>'];
        grState.salesList.forEach((name) => {
            opts.push(`<option value="${esc(name)}">${esc(name)}</option>`);
        });
        sel.innerHTML = opts.join('');
        if (prev && grState.salesList.includes(prev)) {
            sel.value = prev;
        }
    }

    function renderHeaderAndKpi() {
        const label = getPeriodLabel();
        const titleEl = $('grPageTitle');
        if (titleEl) {
            titleEl.textContent = `Rekap Google Review ${label}`;
        }
        document.querySelectorAll('.gr-period-label').forEach((el) => {
            el.textContent = label;
        });

        const t = grState.totals || {};
        if ($('grKpiTotal')) $('grKpiTotal').textContent = String(t.grand_total ?? 0);
        if ($('grKpiTodaySub')) $('grKpiTodaySub').textContent = `+${t.today_total ?? 0} review hari ini`;
        if ($('grKpiAvg')) $('grKpiAvg').textContent = String(t.avg_per_sales ?? 0);
        if ($('grKpiSalesCount')) $('grKpiSalesCount').textContent = `Dari ${t.sales_count ?? 0} sales aktif`;
        if ($('grKpiTopName')) $('grKpiTopName').textContent = t.top_sales || '-';
        if ($('grKpiTopCount')) $('grKpiTopCount').textContent = `${t.top_count ?? 0} Review`;
    }

    function renderTables() {
        const q = grState.search.trim().toLowerCase();
        const rekapBody = $('grRekapBody');
        const harianBody = $('grHarianBody');

        if (rekapBody) {
            const filtered = grState.summary.filter((r) => !q || String(r.nama_sales || '').toLowerCase().includes(q));
            if (filtered.length === 0) {
                rekapBody.innerHTML = '<tr><td colspan="6" class="empty-cell">Belum ada data sales pada periode ini.</td></tr>';
            } else {
                rekapBody.innerHTML = filtered
                    .map((r, idx) => {
                        const pct = Math.max(0, Math.min(100, Number(r.share_pct) || 0));
                        return `
                            <tr>
                                <td class="col-no">${idx + 1}</td>
                                <td><strong>${esc(r.nama_sales)}</strong></td>
                                <td class="text-right num-acct">${Number(r.today_count) || 0}</td>
                                <td class="text-right num-acct"><strong>${Number(r.month_total) || 0}</strong></td>
                                <td>
                                    <div class="gr-share-wrap">
                                        <div class="gr-share-track"><div class="gr-share-fill" style="width:${pct}%"></div></div>
                                        <span class="gr-share-pct">${pct}%</span>
                                    </div>
                                </td>
                                <td class="text-center col-actions">
                                    <div class="gr-row-actions">
                                        <button type="button" class="btn btn-outline btn-sm gr-btn-edit" data-gr-sales="${esc(r.nama_sales)}" data-gr-date="${esc(grState.today)}" data-gr-count="${Number(r.today_count) || 0}">
                                            Input Harian
                                        </button>
                                        <button type="button" class="btn btn-primary btn-sm gr-btn-edit-total" data-gr-sales="${esc(r.nama_sales)}" data-gr-total="${Number(r.month_total) || 0}">
                                            Edit Total
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    })
                    .join('');

                rekapBody.querySelectorAll('.gr-btn-edit').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        prefillForm(
                            btn.getAttribute('data-gr-sales') || '',
                            btn.getAttribute('data-gr-date') || grState.today,
                            Number(btn.getAttribute('data-gr-count') || 0)
                        );
                    });
                });

                rekapBody.querySelectorAll('.gr-btn-edit-total').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        openEditTotalModal(
                            btn.getAttribute('data-gr-sales') || '',
                            Number(btn.getAttribute('data-gr-total') || 0)
                        );
                    });
                });
            }
        }

        if (harianBody) {
            const filteredDaily = grState.dailyEntries.filter(
                (e) => !q || String(e.nama_sales || '').toLowerCase().includes(q)
            );
            if (filteredDaily.length === 0) {
                harianBody.innerHTML = '<tr><td colspan="4" class="empty-cell">Belum ada catatan Google Review harian pada periode ini.</td></tr>';
            } else {
                harianBody.innerHTML = filteredDaily
                    .map(
                        (e) => `
                        <tr>
                            <td>${esc(formatDateId(e.tanggal))}</td>
                            <td><strong>${esc(e.nama_sales)}</strong></td>
                            <td class="text-right num-acct"><strong>${Number(e.review_count) || 0}</strong></td>
                            <td class="text-center col-actions">
                                <div class="gr-row-actions">
                                    <button type="button" class="btn btn-outline btn-sm gr-btn-daily-edit" data-gr-sales="${esc(e.nama_sales)}" data-gr-date="${esc(e.tanggal)}" data-gr-count="${Number(e.review_count) || 0}">Edit</button>
                                    <button type="button" class="btn btn-ghost btn-sm gr-btn-daily-del" data-gr-id="${Number(e.id)}" data-gr-sales="${esc(e.nama_sales)}" data-gr-date="${esc(e.tanggal)}">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    `
                    )
                    .join('');

                harianBody.querySelectorAll('.gr-btn-daily-edit').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        prefillForm(
                            btn.getAttribute('data-gr-sales') || '',
                            btn.getAttribute('data-gr-date') || grState.today,
                            Number(btn.getAttribute('data-gr-count') || 0)
                        );
                    });
                });

                harianBody.querySelectorAll('.gr-btn-daily-del').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const id = Number(btn.getAttribute('data-gr-id') || 0);
                        const sales = btn.getAttribute('data-gr-sales') || '';
                        const tgl = btn.getAttribute('data-gr-date') || '';
                        deleteGoogleReviewEntry(id, sales, tgl);
                    });
                });
            }
        }
    }

    let editingTotalSales = '';

    function openEditTotalModal(sales, currentTotal) {
        const modal = $('grEditTotalModal');
        if (!modal) return;
        editingTotalSales = sales;
        if ($('grModalSalesName')) $('grModalSalesName').textContent = sales || '-';
        if ($('grModalPeriodLabel')) $('grModalPeriodLabel').textContent = getPeriodLabel();
        const input = $('grModalTotalInput');
        if (input) {
            input.value = String(Math.max(0, Number(currentTotal) || 0));
        }
        modal.classList.remove('hidden');
        if (input) {
            setTimeout(() => {
                input.focus();
                input.select();
            }, 30);
        }
    }

    function closeEditTotalModal() {
        const modal = $('grEditTotalModal');
        if (modal) modal.classList.add('hidden');
        editingTotalSales = '';
    }

    async function saveManualTotal(ev) {
        ev.preventDefault();
        if (!editingTotalSales) return;
        const totalCount = Math.max(0, parseInt($('grModalTotalInput')?.value || '0', 10) || 0);
        const btn = $('btnGrModalSaveTotal');
        const label = $('btnGrModalSaveTotalLabel');
        if (btn) btn.disabled = true;
        if (label) label.textContent = 'Menyimpan...';

        try {
            const res = await fetch(`${API_GR}?action=set_total`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    nama_sales: editingTotalSales,
                    bulan: grState.bulan,
                    tahun: grState.tahun,
                    total_count: totalCount,
                }),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menyimpan total Google Review.');
            }
            notify(data.message || 'Total Google Review berhasil diperbarui.', 'success');
            closeEditTotalModal();
            await loadRekapGoogleReview();
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
            if (label) label.textContent = 'Simpan Total';
        }
    }

    function prefillForm(sales, tanggal, count) {
        const sel = $('grInputSales');
        const dateEl = $('grInputTanggal');
        const countEl = $('grInputCount');
        if (sel) sel.value = sales;
        if (dateEl) dateEl.value = tanggal;
        if (countEl) {
            countEl.value = String(Math.max(0, Number(count) || 0));
            countEl.focus();
            countEl.select();
        }
        const form = $('grInputForm');
        if (form) form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    async function loadRekapGoogleReview() {
        const rekapBody = $('grRekapBody');
        if (rekapBody && grState.summary.length === 0) {
            rekapBody.innerHTML = '<tr><td colspan="6" class="empty-cell">Memuat rekap Google Review...</td></tr>';
        }

        try {
            const params = new URLSearchParams({
                action: 'rekap',
                bulan: String(grState.bulan),
                tahun: String(grState.tahun),
            });
            const res = await fetch(`${API_GR}?${params.toString()}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat data Rekap Google Review.');
            }

            grState.today = data.today || grState.today;
            grState.salesList = Array.isArray(data.sales_list) ? data.sales_list : [];
            grState.summary = Array.isArray(data.summary) ? data.summary : [];
            grState.dailyEntries = Array.isArray(data.daily_entries) ? data.daily_entries : [];
            grState.totals = data.totals || grState.totals;

            const dateEl = $('grInputTanggal');
            if (dateEl && !dateEl.value) {
                dateEl.value = grState.today;
            }

            populateSalesDropdown();
            renderHeaderAndKpi();
            renderTables();
        } catch (err) {
            if (rekapBody) {
                rekapBody.innerHTML = `<tr><td colspan="6" class="empty-cell">${esc(err.message)}</td></tr>`;
            }
            notify(err.message, 'error');
        }
    }

    async function saveGoogleReviewEntry(ev) {
        ev.preventDefault();
        if (grState.isSaving) return;

        const namaSales = ($('grInputSales')?.value || '').trim();
        const tanggal = ($('grInputTanggal')?.value || '').trim();
        const reviewCount = Math.max(0, parseInt($('grInputCount')?.value || '0', 10) || 0);

        if (!namaSales || !tanggal) {
            notify('Pilih nama sales dan tanggal terlebih dahulu.', 'error');
            return;
        }

        const btn = $('btnGrSave');
        const label = $('btnGrSaveLabel');
        grState.isSaving = true;
        if (btn) btn.disabled = true;
        if (label) label.textContent = 'Menyimpan...';

        try {
            const res = await fetch(`${API_GR}?action=save`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    nama_sales: namaSales,
                    tanggal,
                    review_count: reviewCount,
                }),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menyimpan Google Review.');
            }

            notify(data.message || 'Google Review berhasil disimpan.', 'success');

            // Jika tanggal yang diinput berada di bulan/tahun berbeda, ikuti periodenya agar langsung terlihat
            const m = tanggal.match(/^(\d{4})-(\d{2})-\d{2}$/);
            if (m) {
                grState.tahun = parseInt(m[1], 10);
                grState.bulan = parseInt(m[2], 10);
                populatePeriodSelectors();
            }
            await loadRekapGoogleReview();
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            grState.isSaving = false;
            if (btn) btn.disabled = false;
            if (label) label.textContent = 'Simpan Google Review';
        }
    }

    async function deleteGoogleReviewEntry(id, sales, tanggal) {
        if (!id) return;
        if (!window.confirm(`Hapus catatan Google Review ${sales} pada ${formatDateId(tanggal)}?`)) {
            return;
        }

        try {
            const res = await fetch(`${API_GR}?action=delete`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id }),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menghapus entri.');
            }
            notify(data.message || 'Entri dihapus.', 'success');
            await loadRekapGoogleReview();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function setActiveTab(tab) {
        grState.activeTab = tab;
        const btnRekap = $('btnGrTabRekap');
        const btnHarian = $('btnGrTabHarian');
        const panelRekap = $('grPanelRekap');
        const panelHarian = $('grPanelHarian');

        const isRekap = tab === 'rekap';
        if (panelRekap) panelRekap.classList.toggle('hidden', !isRekap);
        if (panelHarian) panelHarian.classList.toggle('hidden', isRekap);
        if (btnRekap) {
            btnRekap.className = `btn btn-sm ${isRekap ? 'btn-primary' : 'btn-outline'}`;
            btnRekap.setAttribute('aria-selected', isRekap ? 'true' : 'false');
        }
        if (btnHarian) {
            btnHarian.className = `btn btn-sm ${!isRekap ? 'btn-primary' : 'btn-outline'}`;
            btnHarian.setAttribute('aria-selected', !isRekap ? 'true' : 'false');
        }
    }

    function setRekapGoogleReviewView(show) {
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

        if (!grView) return;

        if (show) {
            if (!grState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                grState.savedMainSubtitle = subEl.textContent;
            }
            grState.activeView = true;
            if (mainView) mainView.classList.add('hidden');
            if (agingView) agingView.classList.add('hidden');
            if (prView) prView.classList.add('hidden');
            if (lsiView) lsiView.classList.add('hidden');
            if (targetView) targetView.classList.add('hidden');
            if (plView) plView.classList.add('hidden');
            if (smrView) smrView.classList.add('hidden');
            if (mainAct) mainAct.classList.add('hidden');
            if (agingAct) agingAct.classList.add('hidden');
            if (plAct) plAct.classList.add('hidden');
            grView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Rekap Google Review';
            if (subEl) subEl.textContent = `Input & Rekap Google Review per Sales · ${APP_CFG.branch_label}`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadRekapGoogleReview();
        } else if (grState.activeView) {
            grState.activeView = false;
            grView.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        populatePeriodSelectors();
        const initDateEl = $('grInputTanggal');
        if (initDateEl && !initDateEl.value) {
            initDateEl.value = grState.today;
        }

        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'rekap-google-review') {
                    e.preventDefault();
                    setRekapGoogleReviewView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#rekap-google-review');
                    }
                } else if (
                    sec !== 'laptop-aging' &&
                    sec !== 'preview-report-sales' &&
                    sec !== 'penjualan-lsi' &&
                    sec !== 'target-sales' &&
                    sec !== 'price-list' &&
                    sec !== 'report-store-manager'
                ) {
                    const wasGr = grState.activeView;
                    setRekapGoogleReviewView(false);
                    if (wasGr) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && grState.savedMainSubtitle) subEl.textContent = grState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setRekapGoogleReviewView(false);
                }
            });
        });

        $('grFilterBulan')?.addEventListener('change', (e) => {
            grState.bulan = parseInt(e.target.value, 10) || grState.bulan;
            loadRekapGoogleReview();
        });

        $('grFilterTahun')?.addEventListener('change', (e) => {
            grState.tahun = parseInt(e.target.value, 10) || grState.tahun;
            loadRekapGoogleReview();
        });

        $('btnGrCurrentMonth')?.addEventListener('click', () => {
            const d = new Date();
            grState.bulan = d.getMonth() + 1;
            grState.tahun = d.getFullYear();
            populatePeriodSelectors();
            loadRekapGoogleReview();
        });

        $('btnGrMinus')?.addEventListener('click', () => {
            const el = $('grInputCount');
            if (el) el.value = String(Math.max(0, (parseInt(el.value, 10) || 0) - 1));
        });

        $('btnGrPlus')?.addEventListener('click', () => {
            const el = $('grInputCount');
            if (el) el.value = String((parseInt(el.value, 10) || 0) + 1);
        });

        $('grInputForm')?.addEventListener('submit', saveGoogleReviewEntry);
        $('grEditTotalForm')?.addEventListener('submit', saveManualTotal);
        document.querySelectorAll('[data-close-modal="grEditTotalModal"]').forEach((btn) => {
            btn.addEventListener('click', closeEditTotalModal);
        });
        $('grEditTotalModal')?.addEventListener('click', (e) => {
            if (e.target && e.target.id === 'grEditTotalModal') {
                closeEditTotalModal();
            }
        });
        $('btnGrTabRekap')?.addEventListener('click', () => setActiveTab('rekap'));
        $('btnGrTabHarian')?.addEventListener('click', () => setActiveTab('harian'));
        $('btnGrRefresh')?.addEventListener('click', () => loadRekapGoogleReview());
        $('grSearchSales')?.addEventListener('input', (e) => {
            grState.search = e.target.value || '';
            renderTables();
        });

        if (window.location.hash === '#rekap-google-review') {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            const navGr = $('navRekapGoogleReview');
            if (navGr) navGr.classList.add('active');
            setRekapGoogleReviewView(true);
        }
    });
})();
