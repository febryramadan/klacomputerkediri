/**
 * Target Store Management — KLA Computer Kediri
 * Mengatur target bulanan store (Revenue Store, Revenue Laptop, Revenue Aksesoris, Margin Store, Qty Laptop)
 * dan langsung menyinkronkan ke Ringkasan Dashboard.
 */
(() => {
    const API_TS = 'api/target_store.php';
    const $ = (id) => document.getElementById(id);

    const now = new Date();
    const tsState = {
        activeView: false,
        bulan: now.getMonth() + 1,
        tahun: now.getFullYear(),
        savedMainSubtitle: '',
    };

    const fmtRp = (v) => 'Rp ' + Math.round(Number(v) || 0).toLocaleString('id-ID');
    const fmtInt = (v) => Math.round(Number(v) || 0).toLocaleString('id-ID');
    const parseDigits = (v) => {
        const clean = String(v ?? '').replace(/[^0-9]/g, '');
        return clean ? Number(clean) : 0;
    };
    const fmtInputThousands = (v) => {
        const num = parseDigits(v);
        return num > 0 ? num.toLocaleString('id-ID') : '';
    };
    const esc = (s) =>
        String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

    const notify = (msg, type = 'success') => {
        if (typeof showToast === 'function') {
            showToast(msg, type);
        }
    };

    function populatePeriodControls() {
        const bEl = $('tsFilterBulan');
        const tEl = $('tsFilterTahun');
        if (bEl) bEl.value = String(tsState.bulan);
        if (tEl) {
            const cy = new Date().getFullYear();
            const years = [];
            for (let y = cy + 1; y >= Math.min(2024, cy - 2); y--) years.push(y);
            tEl.innerHTML = years
                .map((y) => `<option value="${y}" ${y === tsState.tahun ? 'selected' : ''}>${y}</option>`)
                .join('');
        }
    }

    function applyAutoBreakdownFromRevStore(revStoreNum) {
        const rev = Math.max(0, Number(revStoreNum) || 0);
        const revLap = Math.round(rev * 0.92);
        const revAks = Math.max(0, rev - revLap);
        const margin = Math.round(rev * 0.12);
        if ($('tsInputRevLaptop')) $('tsInputRevLaptop').value = revLap > 0 ? revLap.toLocaleString('id-ID') : '';
        if ($('tsInputRevAks')) $('tsInputRevAks').value = revAks > 0 ? revAks.toLocaleString('id-ID') : '';
        if ($('tsInputMargin')) $('tsInputMargin').value = margin > 0 ? margin.toLocaleString('id-ID') : '';
    }

    function bindMoneyFormatting(inputId, onAfterFormat = null) {
        const el = $(inputId);
        if (!el) return;
        el.addEventListener('input', () => {
            const raw = parseDigits(el.value);
            el.value = raw > 0 ? raw.toLocaleString('id-ID') : '';
            if (typeof onAfterFormat === 'function') {
                onAfterFormat(raw);
            }
        });
    }

    async function loadTargetStore() {
        try {
            const res = await fetch(`${API_TS}?action=get&bulan=${tsState.bulan}&tahun=${tsState.tahun}`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat Target Store.');
            }

            const t = data.target || {};
            const r = data.realisasi || {};

            const formTitle = $('tsFormTitle');
            if (formTitle) formTitle.textContent = `Pengaturan Target Store — ${t.periode_label || ''}`;
            const pill = $('tsStatusPill');
            if (pill) {
                pill.textContent = t.is_configured
                    ? `Tersimpan (${t.periode_label})`
                    : `Default (${t.periode_label} belum diatur)`;
            }

            $('tsInputRevStore').value = fmtInputThousands(t.revenue_store);
            if (!t.is_configured && Number(t.revenue_store) > 0) {
                applyAutoBreakdownFromRevStore(Number(t.revenue_store));
            } else {
                $('tsInputRevLaptop').value = fmtInputThousands(t.revenue_laptop);
                $('tsInputRevAks').value = fmtInputThousands(t.revenue_aksesoris);
                $('tsInputMargin').value = fmtInputThousands(t.margin_store);
            }
            $('tsInputQtyLaptop').value = Number(t.qty_laptop) > 0 ? String(Math.round(Number(t.qty_laptop))) : '';

            const pct = (real, tgt) => (tgt > 0 ? ((real / tgt) * 100).toFixed(1) + '%' : '-');
            $('tsPrevRevStore').textContent = fmtRp(t.revenue_store);
            $('tsPrevRevStoreSub').textContent = `Realisasi: ${fmtRp(r.revenue_store)} (${pct(r.revenue_store, t.revenue_store)})`;

            $('tsPrevRevLaptop').textContent = fmtRp(t.revenue_laptop);
            $('tsPrevRevLaptopSub').textContent = `Realisasi: ${fmtRp(r.revenue_laptop)} (${pct(r.revenue_laptop, t.revenue_laptop)})`;

            $('tsPrevRevAks').textContent = fmtRp(t.revenue_aksesoris);
            $('tsPrevRevAksSub').textContent = `Realisasi: ${fmtRp(r.revenue_aksesoris)} (${pct(r.revenue_aksesoris, t.revenue_aksesoris)})`;

            $('tsPrevMargin').textContent = fmtRp(t.margin_store);
            const marginPctRev = t.revenue_store > 0 && t.margin_store > 0
                ? ((t.margin_store / t.revenue_store) * 100).toFixed(1) + '% dari Revenue Store'
                : 'Target margin bulanan store';
            $('tsPrevMarginSub').textContent = marginPctRev;

            $('tsPrevQtyLaptop').textContent = `${fmtInt(t.qty_laptop)} Unit`;
            $('tsPrevQtyLaptopSub').textContent = `Realisasi: ${fmtInt(r.qty_laptop)} Unit (${pct(r.qty_laptop, t.qty_laptop)})`;

            renderHistory(data.history || []);
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function renderHistory(rows) {
        const tbody = $('tsHistoryBody');
        if (!tbody) return;
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="empty-cell">Belum ada Target Store yang disimpan. Silakan isi form di atas.</td></tr>';
            return;
        }
        tbody.innerHTML = rows
            .map(
                (h) => `
                <tr>
                    <td><strong>${esc(h.periode_label)}</strong></td>
                    <td class="text-right num-acct"><strong>${fmtRp(h.revenue_store)}</strong></td>
                    <td class="text-right num-acct">${fmtRp(h.revenue_laptop)}</td>
                    <td class="text-right num-acct">${fmtRp(h.revenue_aksesoris)}</td>
                    <td class="text-right num-acct">${fmtRp(h.margin_store)}</td>
                    <td class="text-right num-acct">${fmtInt(h.qty_laptop)} Unit</td>
                    <td class="text-center">
                        <div class="action-group">
                            <button type="button" class="btn btn-outline btn-sm" data-ts-edit-m="${h.periode_bulan}" data-ts-edit-y="${h.periode_tahun}">Edit</button>
                            <button type="button" class="btn btn-ghost btn-sm cl-btn-del" data-ts-del="${h.id}" data-ts-lbl="${esc(h.periode_label)}">Hapus</button>
                        </div>
                    </td>
                </tr>`
            )
            .join('');

        tbody.querySelectorAll('[data-ts-edit-m]').forEach((btn) => {
            btn.addEventListener('click', () => {
                tsState.bulan = Number(btn.getAttribute('data-ts-edit-m'));
                tsState.tahun = Number(btn.getAttribute('data-ts-edit-y'));
                populatePeriodControls();
                loadTargetStore();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        tbody.querySelectorAll('[data-ts-del]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = Number(btn.getAttribute('data-ts-del'));
                const lbl = btn.getAttribute('data-ts-lbl') || '';
                if (!confirm(`Hapus Target Store periode ${lbl}?`)) return;
                try {
                    const res = await fetch(`${API_TS}?action=delete`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id }),
                    });
                    const d = await res.json();
                    if (!res.ok || !d.success) throw new Error(d.message || 'Gagal menghapus Target Store.');
                    notify(d.message, 'success');
                    await loadTargetStore();
                    if (typeof loadDashboard === 'function') loadDashboard();
                } catch (err) {
                    notify(err.message, 'error');
                }
            });
        });
    }

    async function handleSave(e) {
        e.preventDefault();
        const btn = $('btnTsSave');
        if (btn) btn.disabled = true;
        try {
            const payload = {
                periode_bulan: tsState.bulan,
                periode_tahun: tsState.tahun,
                revenue_store: parseDigits($('tsInputRevStore')?.value),
                revenue_laptop: parseDigits($('tsInputRevLaptop')?.value),
                revenue_aksesoris: parseDigits($('tsInputRevAks')?.value),
                margin_store: parseDigits($('tsInputMargin')?.value),
                qty_laptop: Math.max(0, parseInt($('tsInputQtyLaptop')?.value || '0', 10) || 0),
            };
            const res = await fetch(`${API_TS}?action=save`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menyimpan Target Store.');
            notify(data.message, 'success');
            await loadTargetStore();
            if (typeof loadDashboard === 'function') {
                loadDashboard();
            }
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function setTargetStoreView(active) {
        const view = $('viewTargetStore');
        if (!view) return;
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');

        if (active) {
            if (!tsState.activeView && subEl && subEl.textContent) {
                tsState.savedMainSubtitle = subEl.textContent;
            }
            tsState.activeView = true;
            document.querySelectorAll('.dashboard-view').forEach((v) => v.classList.add('hidden'));
            document.querySelectorAll('.topbar-action-group').forEach((g) => g.classList.add('hidden'));
            view.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Target Store';
            if (subEl) subEl.textContent = 'Pengaturan Target Bulanan Store (Revenue, Margin & Qty Laptop)';
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadTargetStore();
        } else if (tsState.activeView) {
            tsState.activeView = false;
            view.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (!$('viewTargetStore')) return;
        populatePeriodControls();
        bindMoneyFormatting('tsInputRevStore', applyAutoBreakdownFromRevStore);
        bindMoneyFormatting('tsInputRevLaptop');
        bindMoneyFormatting('tsInputRevAks');
        bindMoneyFormatting('tsInputMargin');

        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'target-store') {
                    e.preventDefault();
                    document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
                    link.classList.add('active');
                    setTargetStoreView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#target-store');
                    }
                } else {
                    const wasTs = tsState.activeView;
                    setTargetStoreView(false);
                    if (wasTs && ['overview', 'sales', 'h2-rate', 'cross-selling', 'transactions', 'users'].includes(sec)) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && tsState.savedMainSubtitle) subEl.textContent = tsState.savedMainSubtitle;
                    }
                }
            });
        });

        $('tsFilterBulan')?.addEventListener('change', (e) => {
            tsState.bulan = parseInt(e.target.value, 10) || tsState.bulan;
            loadTargetStore();
        });
        $('tsFilterTahun')?.addEventListener('change', (e) => {
            tsState.tahun = parseInt(e.target.value, 10) || tsState.tahun;
            loadTargetStore();
        });
        $('btnTsCurrentMonth')?.addEventListener('click', () => {
            const d = new Date();
            tsState.bulan = d.getMonth() + 1;
            tsState.tahun = d.getFullYear();
            populatePeriodControls();
            loadTargetStore();
        });
        $('btnTsAutoSplit')?.addEventListener('click', () => {
            const rev = parseDigits($('tsInputRevStore')?.value);
            if (rev <= 0) {
                notify('Isi Revenue Store terlebih dahulu.', 'error');
                return;
            }
            applyAutoBreakdownFromRevStore(rev);
        });
        $('tsTargetForm')?.addEventListener('submit', handleSave);

        if (window.location.hash === '#target-store') {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            const navEl = $('navTargetStore');
            if (navEl) navEl.classList.add('active');
            setTargetStoreView(true);
        }
    });
})();
