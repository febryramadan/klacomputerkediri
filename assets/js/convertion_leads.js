/**
 * Convertion Leads Sales — KLA Computer Kediri
 * Mengukur persentase Deal & Loss per sales, grafik Line (Loss per Sales),
 * grafik Bar (Loss per Jenis), tabel ranking jenis loss & porsi terhadap total tim.
 */

(() => {
    const API_CL = 'api/convertion_leads.php';
    const APP_CFG = window.APP_CONFIG || { branch_name: 'Kediri', branch_label: 'Cabang Kediri' };
    const $ = (id) => document.getElementById(id);

    const now = new Date();
    const clState = {
        activeView: false,
        savedMainSubtitle: '',
        tanggal: 'ALL',
        bulan: String(now.getMonth() + 1),
        tahun: now.getFullYear(),
        today: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`,
        salesDropdown: [],
        lossCategories: [],
        selectedAnalyticsSales: 'ALL',
        salesCards: [],
        lineChartData: { labels: [], values: [] },
        barChartData: { labels: [], values: [] },
        lossRanking: [],
        entries: [],
        teamSummary: { total_leads: 0, total_deal: 0, total_loss: 0, convertion_pct: 0 },
        search: '',
        lineChartObj: null,
        barChartObj: null,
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
            throw new Error(`Respons server kosong (HTTP ${res.status}).`);
        }
        try {
            return JSON.parse(text);
        } catch (_) {
            throw new Error(`Respons server bukan JSON valid (HTTP ${res.status}).`);
        }
    }

    function formatDateId(dateStr) {
        const m = String(dateStr || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return dateStr || '-';
        const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${parseInt(m[3], 10)} ${shortMonths[parseInt(m[2], 10) - 1] || m[2]} ${m[1]}`;
    }

    function populateTanggalOptions() {
        const dEl = $('clFilterTanggal');
        if (!dEl) return;
        if (String(clState.bulan).toUpperCase() === 'ALL') {
            clState.tanggal = 'ALL';
            dEl.innerHTML = '<option value="ALL">Semua Tanggal</option>';
            dEl.value = 'ALL';
            dEl.disabled = true;
            return;
        }
        dEl.disabled = false;
        const mInt = parseInt(clState.bulan, 10) || (new Date().getMonth() + 1);
        const yInt = parseInt(clState.tahun, 10) || new Date().getFullYear();
        const maxDay = new Date(yInt, mInt, 0).getDate();
        if (clState.tanggal !== 'ALL' && Number(clState.tanggal) > maxDay) {
            clState.tanggal = String(maxDay);
        }
        const opts = ['<option value="ALL">Semua Tanggal</option>'];
        for (let day = 1; day <= maxDay; day++) {
            opts.push(`<option value="${day}">Tgl ${day}</option>`);
        }
        dEl.innerHTML = opts.join('');
        dEl.value = String(clState.tanggal);
    }

    function populatePeriodControls() {
        const bEl = $('clFilterBulan');
        const tEl = $('clFilterTahun');
        if (bEl) bEl.value = String(clState.bulan);
        if (tEl) {
            const cy = new Date().getFullYear();
            const years = [];
            for (let y = cy + 1; y >= Math.min(2024, cy - 2); y--) {
                years.push(y);
            }
            tEl.innerHTML = years
                .map((y) => `<option value="${y}" ${y === clState.tahun ? 'selected' : ''}>${y}</option>`)
                .join('');
        }
        populateTanggalOptions();
    }

    function populateSalesDropdown() {
        const sel = $('clInputSales');
        if (sel) {
            const prev = sel.value;
            const opts = ['<option value="">-- Pilih Nama Sales --</option>'];
            clState.salesDropdown.forEach((name) => {
                opts.push(`<option value="${esc(name)}">${esc(name)}</option>`);
            });
            sel.innerHTML = opts.join('');
            if (prev && clState.salesDropdown.includes(prev)) {
                sel.value = prev;
            }
        }

        const filterSel = $('clFilterAnalyticsSales');
        if (filterSel) {
            const prevFilter = clState.selectedAnalyticsSales || 'ALL';
            const fOpts = ['<option value="ALL">Semua Sales Aktif (Global)</option>'];
            clState.salesDropdown.forEach((name) => {
                fOpts.push(`<option value="${esc(name)}">${esc(name)}</option>`);
            });
            filterSel.innerHTML = fOpts.join('');
            if (prevFilter !== 'ALL' && clState.salesDropdown.includes(prevFilter)) {
                filterSel.value = prevFilter;
                clState.selectedAnalyticsSales = prevFilter;
            } else {
                filterSel.value = 'ALL';
                clState.selectedAnalyticsSales = 'ALL';
            }
        }
    }

    function renderGlassSalesCards() {
        const grid = $('clSalesCardsGrid');
        const pill = $('clTeamSummaryPill');
        const ts = clState.teamSummary || {};
        const totalLeads = Number(ts.total_leads) || 0;
        const totalDeal = Number(ts.total_deal) || 0;
        const totalLoss = Number(ts.total_loss) || 0;
        const pctStr = (Number(ts.convertion_pct) || 0).toFixed(1);

        if (pill) {
            pill.textContent = `Tim: ${totalLeads} Leads · ${totalDeal} Deal · ${totalLoss} Loss (${pctStr}%)`;
        }
        const gLeads = $('clGlobalTotalLeads');
        const gDeal = $('clGlobalTotalDeal');
        const gLoss = $('clGlobalTotalLoss');
        const gConv = $('clGlobalConvBadge');
        if (gLeads) gLeads.textContent = String(totalLeads);
        if (gDeal) gDeal.textContent = String(totalDeal);
        if (gLoss) gLoss.textContent = String(totalLoss);
        if (gConv) gConv.textContent = `Convertion Rate: ${pctStr}%`;

        if (!grid) return;
        if (!clState.salesCards || clState.salesCards.length === 0) {
            grid.innerHTML = '<div class="cl-empty-card">Belum ada akun sales aktif di database.</div>';
            return;
        }

        grid.innerHTML = clState.salesCards
            .map((c) => {
                const pct = Number(c.convertion_pct) || 0;
                const pctLabel = `${pct.toFixed(1)}%`;
                const barWidth = Math.max(0, Math.min(100, pct));
                const toneClass = pct >= 70 ? 'is-high' : pct >= 40 ? 'is-mid' : 'is-low';
                return `
                    <article class="cl-glass-card ${toneClass}">
                        <div class="cl-glass-top">
                            <div class="cl-sales-name">${esc(c.nama_sales)}</div>
                            <span class="cl-conv-badge">${pctLabel}</span>
                        </div>
                        <div class="cl-glass-metrics">
                            <div class="cl-metric">
                                <span class="cl-metric-lbl">Total Leads</span>
                                <strong class="cl-metric-val">${Number(c.total_leads) || 0}</strong>
                            </div>
                            <div class="cl-metric">
                                <span class="cl-metric-lbl">Total Deal</span>
                                <strong class="cl-metric-val is-deal">${Number(c.total_deal) || 0}</strong>
                            </div>
                            <div class="cl-metric">
                                <span class="cl-metric-lbl">Total Loss</span>
                                <strong class="cl-metric-val is-loss">${Number(c.total_loss) || 0}</strong>
                            </div>
                        </div>
                        <div class="cl-glass-foot">
                            <div class="cl-conv-row">
                                <span>% Convertion Deal</span>
                                <strong>${pctLabel}</strong>
                            </div>
                            <div class="cl-progress-track">
                                <div class="cl-progress-fill" style="width:${barWidth}%"></div>
                            </div>
                        </div>
                    </article>
                `;
            })
            .join('');
    }

    function getFilteredLossAnalytics() {
        const selSales = clState.selectedAnalyticsSales || 'ALL';
        if (selSales === 'ALL') {
            return {
                isFiltered: false,
                salesName: 'Semua Sales Aktif',
                totalLoss: Number(clState.teamSummary?.total_loss) || 0,
                lineData: clState.lineChartData || { labels: [], values: [] },
                barData: clState.barChartData || { labels: [], values: [] },
                ranking: clState.lossRanking || [],
            };
        }

        const normSel = selSales.trim().toLowerCase();
        const lossEntries = (clState.entries || []).filter(
            (e) =>
                String(e.status || '').toLowerCase() !== 'deal' &&
                String(e.nama_sales || '').trim().toLowerCase() === normSel
        );

        const byJenis = {};
        const cats =
            Array.isArray(clState.lossCategories) && clState.lossCategories.length > 0
                ? clState.lossCategories
                : (clState.barChartData?.labels || []);
        cats.forEach((cat) => {
            byJenis[cat] = 0;
        });

        const byDate = {};
        let totalLoss = 0;
        lossEntries.forEach((e) => {
            const qty = Math.max(1, Number(e.qty) || 1);
            totalLoss += qty;
            const jenis = String(e.jenis_loss || '').trim() || 'Lainnya';
            if (!(jenis in byJenis)) byJenis[jenis] = 0;
            byJenis[jenis] += qty;

            const tgl = String(e.tanggal || '').trim();
            if (tgl) {
                byDate[tgl] = (byDate[tgl] || 0) + qty;
            }
        });

        const sortedDates = Object.keys(byDate).sort();
        const lineData =
            sortedDates.length > 0
                ? {
                      labels: sortedDates.map((d) => formatDateId(d)),
                      values: sortedDates.map((d) => byDate[d]),
                  }
                : {
                      labels: [selSales],
                      values: [0],
                  };

        const barData = {
            labels: Object.keys(byJenis),
            values: Object.values(byJenis),
        };

        const ranking = Object.keys(byJenis)
            .map((jenis) => ({
                jenis_loss: jenis,
                total_loss: byJenis[jenis],
                share_pct: totalLoss > 0 ? Math.round((byJenis[jenis] / totalLoss) * 1000) / 10 : 0,
            }))
            .sort((a, b) => (b.total_loss !== a.total_loss ? b.total_loss - a.total_loss : a.jenis_loss.localeCompare(b.jenis_loss)));

        return {
            isFiltered: true,
            salesName: selSales,
            totalLoss,
            lineData,
            barData,
            ranking,
        };
    }

    function renderCharts() {
        if (typeof Chart === 'undefined') return;
        const analytics = getFilteredLossAnalytics();

        const lossPill = $('clAnalyticsLossTotalPill');
        if (lossPill) {
            lossPill.textContent = analytics.isFiltered
                ? `Total Loss (${analytics.salesName}): ${analytics.totalLoss}`
                : `Total Loss Global: ${analytics.totalLoss}`;
        }
        const lineTitle = $('clLineChartTitle');
        const lineDesc = $('clLineChartDesc');
        const barTitle = $('clBarChartTitle');
        const barDesc = $('clBarChartDesc');
        if (lineTitle) {
            lineTitle.textContent = analytics.isFiltered
                ? `Total Loss — ${analytics.salesName}`
                : 'Total Loss per Sales';
        }
        if (lineDesc) {
            lineDesc.textContent = analytics.isFiltered
                ? `Tren jumlah Loss harian untuk ${analytics.salesName} (Total: ${analytics.totalLoss} Loss)`
                : 'Grafik garis perbandingan jumlah Loss masing-masing sales';
        }
        if (barTitle) {
            barTitle.textContent = analytics.isFiltered
                ? `Total Loss per Jenis — ${analytics.salesName}`
                : 'Total Loss per Jenis';
        }
        if (barDesc) {
            barDesc.textContent = analytics.isFiltered
                ? `Distribusi 8 kategori Loss khusus ${analytics.salesName}`
                : 'Grafik batang distribusi Loss berdasarkan 8 kategori';
        }

        // 1. Line Graph: Total Loss per Sales (atau Tren Harian Sales Terpilih)
        const lineCanvas = $('clChartLossBySales');
        if (lineCanvas) {
            if (clState.lineChartObj) {
                clState.lineChartObj.destroy();
            }
            const labels = analytics.lineData.labels || [];
            const values = analytics.lineData.values || [];
            clState.lineChartObj = new Chart(lineCanvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Total Loss',
                            data: values,
                            borderColor: '#7c3aed',
                            backgroundColor: 'rgba(124, 58, 237, 0.16)',
                            borderWidth: 2.5,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#7c3aed',
                            pointBorderWidth: 2,
                            pointRadius: 4.5,
                            pointHoverRadius: 6,
                            tension: 0.32,
                            fill: true,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0 },
                            grid: { color: 'rgba(148, 163, 184, 0.18)' },
                        },
                        x: {
                            grid: { display: false },
                        },
                    },
                },
            });
        }

        // 2. Bar Graph: Total Loss per Jenis
        const barCanvas = $('clChartLossByJenis');
        if (barCanvas) {
            if (clState.barChartObj) {
                clState.barChartObj.destroy();
            }
            const rawLabels = analytics.barData.labels || [];
            const shortLabels = rawLabels.map((lbl) => (lbl.length > 20 ? `${lbl.slice(0, 18)}…` : lbl));
            const values = analytics.barData.values || [];
            clState.barChartObj = new Chart(barCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: shortLabels,
                    datasets: [
                        {
                            label: 'Jumlah Loss',
                            data: values,
                            backgroundColor: [
                                'rgba(107, 33, 168, 0.85)',
                                'rgba(124, 58, 237, 0.82)',
                                'rgba(219, 39, 119, 0.82)',
                                'rgba(234, 88, 12, 0.82)',
                                'rgba(245, 158, 11, 0.82)',
                                'rgba(14, 165, 233, 0.82)',
                                'rgba(16, 185, 129, 0.82)',
                                'rgba(100, 116, 139, 0.82)',
                            ],
                            borderRadius: 8,
                            maxBarThickness: 38,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: (items) => {
                                    const idx = items && items[0] ? items[0].dataIndex : 0;
                                    return rawLabels[idx] || '';
                                },
                            },
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0 },
                            grid: { color: 'rgba(148, 163, 184, 0.18)' },
                        },
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 10.5 } },
                        },
                    },
                },
            });
        }
    }

    function renderRankingTable() {
        const tbody = $('clRankingBody');
        const tfoot = $('clRankingFoot');
        if (!tbody) return;
        const analytics = getFilteredLossAnalytics();
        const rows = analytics.ranking || [];
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">Belum ada data Loss.</td></tr>';
            if (tfoot) tfoot.innerHTML = '';
            return;
        }
        let sumLoss = 0;
        tbody.innerHTML = rows
            .map((r, idx) => {
                const cnt = Number(r.total_loss) || 0;
                sumLoss += cnt;
                const share = Number(r.share_pct) || 0;
                const shareStr = `${share.toFixed(1)}%`;
                const rankBadge = idx === 0 && cnt > 0 ? 'is-top' : '';
                return `
                    <tr>
                        <td class="col-no"><span class="cl-rank-num ${rankBadge}">${idx + 1}</span></td>
                        <td><strong>${esc(r.jenis_loss)}</strong></td>
                        <td class="text-right num-acct"><strong>${cnt}</strong></td>
                        <td>
                            <div class="cl-share-wrap">
                                <div class="cl-share-track"><div class="cl-share-fill" style="width:${Math.min(100, share)}%"></div></div>
                                <span class="cl-share-pct">${shareStr}</span>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join('');

        if (tfoot) {
            const totalPct = sumLoss > 0 ? '100.0%' : '0.0%';
            const activeSalesCount = (clState.salesCards || []).length;
            const footLabel = analytics.isFiltered
                ? `Total Jenis Loss (${esc(analytics.salesName)})`
                : `Total Jenis Loss (${activeSalesCount} Sales Aktif)`;
            tfoot.innerHTML = `
                <tr class="table-total-row">
                    <td class="col-no"><strong>&Sigma;</strong></td>
                    <td><strong>${footLabel}</strong></td>
                    <td class="text-right num-acct"><strong>${sumLoss}</strong></td>
                    <td>
                        <div class="cl-share-wrap">
                            <div class="cl-share-track"><div class="cl-share-fill" style="width:${sumLoss > 0 ? 100 : 0}%"></div></div>
                            <span class="cl-share-pct"><strong>${totalPct}</strong></span>
                        </div>
                    </td>
                </tr>
            `;
        }
    }

    function renderEntriesTable() {
        const tbody = $('clEntriesBody');
        const summary = $('clEntriesSummary');
        if (!tbody) return;

        const q = clState.search.trim().toLowerCase();
        const filtered = (clState.entries || []).filter((e) => {
            if (!q) return true;
            return (
                String(e.nama_sales || '').toLowerCase().includes(q) ||
                String(e.jenis_loss || '').toLowerCase().includes(q) ||
                String(e.keterangan || '').toLowerCase().includes(q)
            );
        });

        if (summary) {
            summary.textContent = `Menampilkan ${filtered.length} dari ${(clState.entries || []).length} catatan`;
        }

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="empty-cell">Belum ada catatan Deal/Loss pada periode ini.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered
            .map((e, idx) => {
                const isDeal = String(e.status || '').toLowerCase() === 'deal';
                const statusBadge = isDeal
                    ? '<span class="cl-status-deal">Deal</span>'
                    : '<span class="cl-loss-chip">Loss</span>';
                const jenisCell = isDeal
                    ? '<span class="text-muted">-</span>'
                    : `<span class="cl-loss-chip">${esc(e.jenis_loss)}</span>`;
                return `
                <tr>
                    <td class="col-no">${idx + 1}</td>
                    <td>${esc(formatDateId(e.tanggal))}</td>
                    <td><strong>${esc(e.nama_sales)}</strong></td>
                    <td>${statusBadge}</td>
                    <td class="text-right num-acct"><strong>${Number(e.qty) || 1}</strong></td>
                    <td>${jenisCell}</td>
                    <td>${e.keterangan ? esc(e.keterangan) : '<span class="text-muted">-</span>'}</td>
                    <td class="text-center col-actions">
                        <button type="button" class="btn btn-ghost btn-sm cl-btn-del" data-cl-id="${Number(e.id)}" data-cl-sales="${esc(e.nama_sales)}">Hapus</button>
                    </td>
                </tr>
            `;
            })
            .join('');

        tbody.querySelectorAll('.cl-btn-del').forEach((btn) => {
            btn.addEventListener('click', () => {
                deleteLossEntry(Number(btn.getAttribute('data-cl-id') || 0), btn.getAttribute('data-cl-sales') || '');
            });
        });
    }

    async function loadConvertionLeadsData() {
        try {
            const params = new URLSearchParams({
                action: 'rekap',
                tanggal: String(clState.tanggal),
                bulan: String(clState.bulan),
                tahun: String(clState.tahun),
            });
            const res = await fetch(`${API_CL}?${params.toString()}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat data Convertion Leads Sales.');
            }

            clState.today = data.today || clState.today;
            clState.salesDropdown = Array.isArray(data.sales_dropdown) ? data.sales_dropdown : [];
            clState.lossCategories = Array.isArray(data.loss_categories) ? data.loss_categories : [];
            clState.salesCards = Array.isArray(data.sales_cards) ? data.sales_cards : [];
            clState.lineChartData = data.line_chart || { labels: [], values: [] };
            clState.barChartData = data.bar_chart || { labels: [], values: [] };
            clState.lossRanking = Array.isArray(data.loss_ranking) ? data.loss_ranking : [];
            clState.entries = Array.isArray(data.entries) ? data.entries : [];
            clState.teamSummary = data.team_summary || clState.teamSummary;

            const dateEl = $('clInputTanggal');
            if (dateEl && !dateEl.value) {
                dateEl.value = clState.today;
            }

            populateSalesDropdown();
            renderGlassSalesCards();
            renderCharts();
            renderRankingTable();
            renderEntriesTable();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function toggleJenisLossField() {
        const status = ($('clInputStatus')?.value || 'Loss').trim();
        const jenisSel = $('clInputJenisLoss');
        const jenisGroup = $('clJenisLossGroup');
        const isDeal = status === 'Deal';
        if (jenisSel) {
            jenisSel.required = !isDeal;
            jenisSel.disabled = isDeal;
            if (isDeal) jenisSel.value = '';
        }
        if (jenisGroup) {
            jenisGroup.style.opacity = isDeal ? '0.55' : '1';
        }
    }

    async function handleSaveLoss(ev) {
        ev.preventDefault();
        if (clState.isSaving) return;

        const tanggal = ($('clInputTanggal')?.value || '').trim();
        const namaSales = ($('clInputSales')?.value || '').trim();
        const status = ($('clInputStatus')?.value || 'Loss').trim();
        const qty = Math.max(1, parseInt($('clInputQty')?.value || '1', 10) || 1);
        const jenisLoss = ($('clInputJenisLoss')?.value || '').trim();
        const keterangan = ($('clInputKeterangan')?.value || '').trim();

        if (!tanggal || !namaSales) {
            notify('Lengkapi Tanggal dan Nama Sales.', 'error');
            return;
        }
        if (status === 'Loss' && !jenisLoss) {
            notify('Pilih Jenis Loss terlebih dahulu.', 'error');
            return;
        }

        const btn = $('btnClSaveLoss');
        const lbl = $('btnClSaveLossLabel');
        clState.isSaving = true;
        if (btn) btn.disabled = true;
        if (lbl) lbl.textContent = 'Menyimpan...';

        try {
            const res = await fetch(`${API_CL}?action=create`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ tanggal, nama_sales: namaSales, status, qty, jenis_loss: jenisLoss, keterangan }),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menyimpan data.');
            }
            notify(data.message || 'Data berhasil disimpan.', 'success');
            if ($('clInputKeterangan')) $('clInputKeterangan').value = '';
            if ($('clInputQty')) $('clInputQty').value = '1';

            // Sesuaikan periode filter ke bulan tanggal yang diinput agar langsung terlihat
            const m = tanggal.match(/^(\d{4})-(\d{2})-\d{2}$/);
            if (m && clState.bulan !== 'ALL') {
                clState.tahun = parseInt(m[1], 10);
                clState.bulan = String(parseInt(m[2], 10));
                populatePeriodControls();
            }
            await loadConvertionLeadsData();
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            clState.isSaving = false;
            if (btn) btn.disabled = false;
            if (lbl) lbl.textContent = 'Simpan';
        }
    }

    async function handleResetPeriod() {
        if (!window.confirm('Reset seluruh angka Deal & Loss pada periode ini menjadi 0?')) {
            return;
        }
        try {
            const res = await fetch(`${API_CL}?action=reset_period`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ bulan: clState.bulan, tahun: clState.tahun }),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await readJsonSafe(res);
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal mereset data.');
            }
            notify(data.message || 'Seluruh angka berhasil di-reset ke 0.', 'success');
            await loadConvertionLeadsData();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    async function deleteLossEntry(id, salesName) {
        if (!id) return;
        if (!window.confirm(`Hapus catatan Loss untuk ${salesName || 'sales ini'}?`)) {
            return;
        }
        try {
            const res = await fetch(`${API_CL}?action=delete`, {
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
                throw new Error(data.message || 'Gagal menghapus catatan Loss.');
            }
            notify(data.message || 'Catatan Loss dihapus.', 'success');
            await loadConvertionLeadsData();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function setConvertionLeadsView(show) {
        const mainView = $('viewMainDashboard');
        const agingView = $('viewLaptopAging');
        const prView = $('viewPreviewReports');
        const lsiView = $('viewPenjualanLsi');
        const targetView = $('viewTargetSales');
        const plView = $('viewPriceList');
        const grView = $('viewRekapGoogleReview');
        const clView = $('viewConvertionLeads');
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainAct = $('topbarMainActions');
        const agingAct = $('topbarAgingActions');
        const plAct = $('topbarPriceListActions');

        if (!clView) return;

        if (show) {
            if (!clState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                clState.savedMainSubtitle = subEl.textContent;
            }
            clState.activeView = true;
            if (mainView) mainView.classList.add('hidden');
            if (agingView) agingView.classList.add('hidden');
            if (prView) prView.classList.add('hidden');
            if (lsiView) lsiView.classList.add('hidden');
            if (targetView) targetView.classList.add('hidden');
            if (plView) plView.classList.add('hidden');
            if (grView) grView.classList.add('hidden');
            if (mainAct) mainAct.classList.add('hidden');
            if (agingAct) agingAct.classList.add('hidden');
            if (plAct) plAct.classList.add('hidden');
            clView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Convertion Leads Sales';
            if (subEl) subEl.textContent = `Convertion Leads Sales Store ${APP_CFG.branch_name || 'Kediri'} · Deal & Loss Analytics`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadConvertionLeadsData();
        } else if (clState.activeView) {
            clState.activeView = false;
            clView.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        populatePeriodControls();
        const initDateEl = $('clInputTanggal');
        if (initDateEl && !initDateEl.value) {
            initDateEl.value = clState.today;
        }

        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'convertion-leads') {
                    e.preventDefault();
                    setConvertionLeadsView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#convertion-leads');
                    }
                } else if (
                    sec !== 'laptop-aging' &&
                    sec !== 'preview-report-sales' &&
                    sec !== 'penjualan-lsi' &&
                    sec !== 'target-sales' &&
                    sec !== 'price-list' &&
                    sec !== 'rekap-google-review'
                ) {
                    const wasCl = clState.activeView;
                    setConvertionLeadsView(false);
                    if (wasCl) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && clState.savedMainSubtitle) subEl.textContent = clState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setConvertionLeadsView(false);
                }
            });
        });

        $('clFilterTanggal')?.addEventListener('change', (e) => {
            clState.tanggal = e.target.value || 'ALL';
            loadConvertionLeadsData();
        });

        $('clFilterBulan')?.addEventListener('change', (e) => {
            clState.bulan = e.target.value || clState.bulan;
            populateTanggalOptions();
            loadConvertionLeadsData();
        });

        $('clFilterTahun')?.addEventListener('change', (e) => {
            clState.tahun = parseInt(e.target.value, 10) || clState.tahun;
            populateTanggalOptions();
            loadConvertionLeadsData();
        });

        $('btnClToday')?.addEventListener('click', () => {
            const d = new Date();
            clState.tanggal = String(d.getDate());
            clState.bulan = String(d.getMonth() + 1);
            clState.tahun = d.getFullYear();
            populatePeriodControls();
            loadConvertionLeadsData();
        });

        $('btnClCurrentMonth')?.addEventListener('click', () => {
            const d = new Date();
            clState.tanggal = 'ALL';
            clState.bulan = String(d.getMonth() + 1);
            clState.tahun = d.getFullYear();
            populatePeriodControls();
            loadConvertionLeadsData();
        });

        $('clFilterAnalyticsSales')?.addEventListener('change', (e) => {
            clState.selectedAnalyticsSales = e.target.value || 'ALL';
            renderCharts();
            renderRankingTable();
        });

        $('clInputStatus')?.addEventListener('change', toggleJenisLossField);
        toggleJenisLossField();
        $('clInputForm')?.addEventListener('submit', handleSaveLoss);
        $('btnClResetPeriod')?.addEventListener('click', handleResetPeriod);
        $('clSearchEntries')?.addEventListener('input', (e) => {
            clState.search = e.target.value || '';
            renderEntriesTable();
        });

        if (window.location.hash === '#convertion-leads') {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            const navCl = $('navConvertionLeads');
            if (navCl) navCl.classList.add('active');
            setConvertionLeadsView(true);
        }
    });
})();
