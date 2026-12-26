/**
 * Dashboard CRM WhatsApp — Super Admin KLA Computer Kediri
 * Menampilkan leads dari Chrome Extension Side Panel (web.whatsapp.com),
 * KPI, filter, edit/detail chat terakhir, serta modal koneksi API Key Extension.
 */

(() => {
    const API_WACRM = 'api/wa_crm.php';
    const APP_CFG = window.APP_CONFIG || { branch_label: 'Cabang Kediri' };
    const IS_ADMIN = (window.CURRENT_USER || {}).role === 'super_admin';
    const $ = (id) => document.getElementById(id);

    const crmState = {
        activeView: false,
        loadedOnce: false,
        savedMainSubtitle: '',
        items: [],
        csList: [],
        apiKey: '',
        filters: {
            date_from: '',
            date_to: '',
            kategori: 'ALL',
            status: 'ALL',
            nama_cs: 'ALL',
            prioritas: 'ALL',
            search: '',
        },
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
    const parseMoney = (str) => {
        const d = String(str || '').replace(/[^\d]/g, '');
        return d ? parseInt(d, 10) : 0;
    };

    const notify = (msg, type = 'success') => {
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
        setTimeout(() => el.remove(), 3400);
    };

    const fmtDateTimeShort = (sqlDt) => {
        if (!sqlDt) return '-';
        const m = String(sqlDt).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        if (!m) return sqlDt;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${parseInt(m[3], 10)} ${months[parseInt(m[2], 10) - 1] || m[2]} ${m[1]} · ${m[4]}:${m[5]}`;
    };

    const statusBadgeClass = (status) => {
        if (status === 'Deal') return 'wacrm-st-deal';
        if (status === 'Loss') return 'wacrm-st-loss';
        if (status === 'Follow-Up') return 'wacrm-st-followup';
        if (status === 'Pending') return 'wacrm-st-pending';
        return 'wacrm-st-masuk';
    };

    async function fetchJson(url, opts = {}) {
        const res = await fetch(url, opts);
        if (res.status === 401) {
            window.location.href = 'login.php';
            throw new Error('Sesi berakhir.');
        }
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal memuat data CRM.');
        }
        return data;
    }

    function populateCsControls(csList) {
        const list = Array.isArray(csList) ? csList : [];
        const sel = $('waCrmFilterCs');
        if (sel) {
            const cur = crmState.filters.nama_cs || 'ALL';
            sel.innerHTML =
                '<option value="ALL">Semua CS</option>' +
                list.map((c) => `<option value="${esc(c)}"${c === cur ? ' selected' : ''}>${esc(c)}</option>`).join('');
        }
        const dl = $('waCrmCsDatalist');
        if (dl) {
            dl.innerHTML = list.map((c) => `<option value="${esc(c)}"></option>`).join('');
        }
    }

    function renderSummary(s) {
        const d = s || {};
        if ($('waCrmKpiTotal')) $('waCrmKpiTotal').textContent = fmtInt(d.total || 0);
        if ($('waCrmKpiChatSub')) $('waCrmKpiChatSub').textContent = `${fmtInt(d.chat_masuk || 0)} Chat Masuk · ${fmtInt(d.pending || 0)} Pending`;
        if ($('waCrmKpiPrio')) $('waCrmKpiPrio').textContent = fmtInt(d.prioritas_count || 0);
        if ($('waCrmKpiOverdueSub')) $('waCrmKpiOverdueSub').textContent = `${fmtInt(d.overdue_followup || 0)} jatuh tempo / overdue`;
        if ($('waCrmKpiDeal')) $('waCrmKpiDeal').textContent = fmtInt(d.deal || 0);
        if ($('waCrmKpiConvSub')) $('waCrmKpiConvSub').textContent = `Konversi ${String(d.conversion_rate || 0).replace('.', ',')}%`;
        if ($('waCrmKpiOmzet')) $('waCrmKpiOmzet').textContent = fmtRp(d.total_nominal || 0);
        if ($('waCrmKpiLossSub')) $('waCrmKpiLossSub').textContent = `${fmtInt(d.loss || 0)} Loss / Batal`;
    }

    function renderTable(items) {
        const tbody = $('waCrmTableBody');
        if (!tbody) return;
        if (!items || items.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">Belum ada data leads WhatsApp yang sesuai filter.</td></tr>`;
            return;
        }

        const nowMs = Date.now();
        tbody.innerHTML = items
            .map((it) => {
                const waHref = it.no_wa ? `https://wa.me/${encodeURIComponent(it.no_wa)}` : '';
                let detailSub = '';
                if (it.status === 'Deal') {
                    detailSub = `<div class="wacrm-sub-deal">${esc(it.item_terjual || 'Deal')} &middot; <strong>${fmtRp(it.nominal_deal)}</strong></div>`;
                } else if (it.status === 'Loss' && it.alasan_batal) {
                    detailSub = `<div class="wacrm-sub-loss">Alasan: ${esc(it.alasan_batal)}</div>`;
                }

                let followupHtml = '<span class="soa-sub-meta">-</span>';
                if (it.prioritas_followup || it.jadwal_followup) {
                    const isClosed = it.status === 'Deal' || it.status === 'Loss';
                    const isOverdue = !isClosed && it.jadwal_followup && new Date(it.jadwal_followup.replace(' ', 'T')).getTime() <= nowMs;
                    followupHtml = `
                        ${it.prioritas_followup ? '<span class="wacrm-prio-pill">PRIORITAS</span>' : ''}
                        ${it.jadwal_followup ? `<div class="wacrm-jadwal${isOverdue ? ' is-overdue' : ''}">${esc(fmtDateTimeShort(it.jadwal_followup))}</div>` : ''}
                    `;
                }

                return `
                    <tr>
                        <td>
                            <div><strong>${esc(it.nama_pelanggan)}</strong></div>
                            ${waHref ? `<a href="${waHref}" target="_blank" rel="noopener" class="wacrm-wa-link">${esc(it.no_wa)}</a>` : '<span class="soa-sub-meta">Tanpa nomor</span>'}
                        </td>
                        <td><span class="soa-badge">${esc(it.kategori)}</span></td>
                        <td>
                            <span class="wacrm-status-pill ${statusBadgeClass(it.status)}">${esc(it.status === 'Loss' ? 'Loss / Batal' : it.status)}</span>
                            ${detailSub}
                        </td>
                        <td>${followupHtml}</td>
                        <td>
                            <div><strong>${esc(it.nama_cs || '-')}</strong></div>
                            <div class="soa-sub-meta">${esc((it.catatan || '-').slice(0, 90))}${(it.catatan || '').length > 90 ? '...' : ''}</div>
                        </td>
                        <td><span class="soa-sub-meta">${esc(fmtDateTimeShort(it.updated_at))}</span></td>
                        <td class="text-right">
                            <div class="sh-table-actions">
                                <button type="button" class="btn btn-outline btn-sm" data-wacrm-act="edit" data-wacrm-id="${it.id}">Edit</button>
                                ${IS_ADMIN ? `<button type="button" class="btn btn-ghost btn-sm" data-wacrm-act="delete" data-wacrm-id="${it.id}" style="color:var(--rose);">Hapus</button>` : ''}
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join('');
    }

    async function loadWaCrmData() {
        const p = new URLSearchParams({ action: 'list' });
        Object.entries(crmState.filters).forEach(([k, v]) => {
            if (v && v !== 'ALL') p.set(k, v);
        });
        try {
            const res = await fetchJson(`${API_WACRM}?${p.toString()}`);
            crmState.loadedOnce = true;
            crmState.items = Array.isArray(res.items) ? res.items : [];
            crmState.csList = Array.isArray(res.cs_list) ? res.cs_list : [];
            renderSummary(res.summary);
            populateCsControls(crmState.csList);
            renderTable(crmState.items);
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function syncConditionalModalFields() {
        const st = $('waCrmFormStatus')?.value || 'Chat Masuk';
        $('waCrmDealFields')?.classList.toggle('hidden', st !== 'Deal');
        $('waCrmLossFields')?.classList.toggle('hidden', st !== 'Loss');
    }

    function openEditModal(item = null) {
        const modal = $('waCrmEditModal');
        if (!modal) return;
        $('waCrmEditTitle').textContent = item ? 'Edit Lead CRM WhatsApp' : 'Tambah Lead CRM WhatsApp';
        $('waCrmFormId').value = item ? String(item.id) : '';
        $('waCrmFormNama').value = item ? item.nama_pelanggan || '' : '';
        $('waCrmFormNoWa').value = item ? item.no_wa || '' : '';
        $('waCrmFormKategori').value = item ? item.kategori || 'Laptop' : 'Laptop';
        $('waCrmFormStatus').value = item ? item.status || 'Chat Masuk' : 'Chat Masuk';
        $('waCrmFormCs').value = item ? item.nama_cs || '' : '';
        $('waCrmFormJadwal').value = item ? item.jadwal_input || '' : '';
        $('waCrmFormPrio').checked = Boolean(item && item.prioritas_followup);
        $('waCrmFormItem').value = item ? item.item_terjual || '' : '';
        $('waCrmFormNominal').value = item && item.nominal_deal > 0 ? fmtInt(item.nominal_deal) : '';
        $('waCrmFormAlasan').value = item ? item.alasan_batal || '' : '';
        $('waCrmFormCatatan').value = item ? item.catatan || '' : '';

        const msgWrap = $('waCrmMsgPreviewWrap');
        const msgList = $('waCrmMsgPreviewList');
        const msgs = item && Array.isArray(item.last_messages) ? item.last_messages : [];
        if (msgWrap && msgList) {
            if (msgs.length > 0) {
                msgWrap.classList.remove('hidden');
                msgList.innerHTML = msgs
                    .map(
                        (m) => `
                        <div class="wacrm-msg-item ${m.sender === 'CS' ? 'is-cs' : 'is-cust'}">
                            <span class="wacrm-msg-sender">${esc(m.sender || 'Chat')}:</span>
                            <span>${esc(m.text || '')}</span>
                        </div>`
                    )
                    .join('');
            } else {
                msgWrap.classList.add('hidden');
                msgList.innerHTML = '';
            }
        }

        syncConditionalModalFields();
        modal.classList.remove('hidden');
    }

    async function openSetupModal() {
        const modal = $('waCrmSetupModal');
        if (!modal) return;
        const basePath = window.location.pathname.replace(/\/[^/]*$/, '');
        const serverUrl = `${window.location.origin}${basePath}`;
        if ($('waCrmSetupUrl')) $('waCrmSetupUrl').value = serverUrl;
        if ($('waCrmSetupKey')) $('waCrmSetupKey').value = crmState.apiKey || 'Memuat API Key...';
        modal.classList.remove('hidden');

        if (!crmState.apiKey) {
            try {
                const res = await fetchJson(`${API_WACRM}?action=meta`);
                crmState.apiKey = res.api_key || '';
                if ($('waCrmSetupKey')) $('waCrmSetupKey').value = crmState.apiKey;
            } catch (err) {
                notify(err.message, 'error');
            }
        }
    }

    async function copyVal(inputId, label) {
        const val = $(inputId)?.value || '';
        if (!val) return;
        try {
            await navigator.clipboard.writeText(val);
            notify(`${label} berhasil disalin.`, 'success');
        } catch (_) {
            $(inputId)?.select();
            document.execCommand('copy');
            notify(`${label} berhasil disalin.`, 'success');
        }
    }

    function setWaCrmView(show) {
        const v = $('viewWaCrm');
        if (!v) return;
        const others = [
            'viewMainDashboard',
            'viewLaptopAging',
            'viewPreviewReports',
            'viewTargetSales',
            'viewPriceList',
            'viewConvertionLeads',
            'viewRekapGoogleReview',
            'viewPenjualanLsi',
            'viewShiftHandover',
            'viewReportSoa',
        ];
        const acts = ['topbarMainActions', 'topbarAgingActions', 'topbarPriceListActions'];
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainView = $('viewMainDashboard');

        if (show) {
            if (!crmState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                crmState.savedMainSubtitle = subEl.textContent;
            }
            crmState.activeView = true;
            others.forEach((id) => $(id)?.classList.add('hidden'));
            acts.forEach((id) => $(id)?.classList.add('hidden'));
            v.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'CRM WhatsApp';
            if (subEl) subEl.textContent = `Mini-CRM & Tracking Chat WhatsApp Web · ${APP_CFG.branch_label || 'Cabang Kediri'}`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadWaCrmData();
        } else if (crmState.activeView) {
            crmState.activeView = false;
            v.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (!$('viewWaCrm')) return;

        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'wa-crm') {
                    e.preventDefault();
                    setWaCrmView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#wa-crm');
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
                    sec !== 'report-soa'
                ) {
                    const wasCrm = crmState.activeView;
                    setWaCrmView(false);
                    if (wasCrm) {
                        $('viewMainDashboard')?.classList.remove('hidden');
                        $('topbarMainActions')?.classList.remove('hidden');
                        if ($('mainPageTitle')) $('mainPageTitle').textContent = 'Dashboard Penjualan';
                        if ($('activePeriodLabel') && crmState.savedMainSubtitle) {
                            $('activePeriodLabel').textContent = crmState.savedMainSubtitle;
                        }
                    }
                } else {
                    setWaCrmView(false);
                }
            });
        });

        // Filters
        const syncFilters = () => {
            crmState.filters.date_from = $('waCrmDateFrom')?.value || '';
            crmState.filters.date_to = $('waCrmDateTo')?.value || '';
            crmState.filters.kategori = $('waCrmFilterKategori')?.value || 'ALL';
            crmState.filters.status = $('waCrmFilterStatus')?.value || 'ALL';
            crmState.filters.nama_cs = $('waCrmFilterCs')?.value || 'ALL';
            crmState.filters.prioritas = $('waCrmFilterPrio')?.value || 'ALL';
            loadWaCrmData();
        };
        ['waCrmDateFrom', 'waCrmDateTo', 'waCrmFilterKategori', 'waCrmFilterStatus', 'waCrmFilterCs', 'waCrmFilterPrio'].forEach((id) => {
            $(id)?.addEventListener('change', syncFilters);
        });

        let stTimer = null;
        $('waCrmSearch')?.addEventListener('input', (e) => {
            clearTimeout(stTimer);
            stTimer = setTimeout(() => {
                crmState.filters.search = e.target.value.trim();
                loadWaCrmData();
            }, 240);
        });

        $('btnWaCrmReset')?.addEventListener('click', () => {
            crmState.filters = { date_from: '', date_to: '', kategori: 'ALL', status: 'ALL', nama_cs: 'ALL', prioritas: 'ALL', search: '' };
            ['waCrmDateFrom', 'waCrmDateTo', 'waCrmSearch'].forEach((id) => {
                if ($(id)) $(id).value = '';
            });
            ['waCrmFilterKategori', 'waCrmFilterStatus', 'waCrmFilterCs', 'waCrmFilterPrio'].forEach((id) => {
                if ($(id)) $(id).value = 'ALL';
            });
            loadWaCrmData();
        });

        $('btnWaCrmRefresh')?.addEventListener('click', loadWaCrmData);
        $('btnWaCrmAdd')?.addEventListener('click', () => openEditModal(null));
        $('btnWaCrmSetup')?.addEventListener('click', openSetupModal);

        // Setup modal
        $('btnCloseWaCrmSetup')?.addEventListener('click', () => $('waCrmSetupModal')?.classList.add('hidden'));
        $('btnOkWaCrmSetup')?.addEventListener('click', () => $('waCrmSetupModal')?.classList.add('hidden'));
        $('btnCopyWaCrmUrl')?.addEventListener('click', () => copyVal('waCrmSetupUrl', 'Server URL'));
        $('btnCopyWaCrmKey')?.addEventListener('click', () => copyVal('waCrmSetupKey', 'API Key'));

        // Edit modal
        $('btnCloseWaCrmEdit')?.addEventListener('click', () => $('waCrmEditModal')?.classList.add('hidden'));
        $('btnCancelWaCrmEdit')?.addEventListener('click', () => $('waCrmEditModal')?.classList.add('hidden'));
        $('waCrmFormStatus')?.addEventListener('change', syncConditionalModalFields);
        $('waCrmFormNominal')?.addEventListener('input', (e) => {
            const v = parseMoney(e.target.value);
            e.target.value = v > 0 ? fmtInt(v) : '';
        });

        $('waCrmEditForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = $('btnSaveWaCrmEdit');
            if (btn) btn.disabled = true;
            try {
                const payload = {
                    id: parseInt($('waCrmFormId').value || '0', 10) || 0,
                    nama_pelanggan: $('waCrmFormNama').value.trim(),
                    no_wa: $('waCrmFormNoWa').value.trim(),
                    kategori: $('waCrmFormKategori').value,
                    status: $('waCrmFormStatus').value,
                    nama_cs: $('waCrmFormCs').value.trim(),
                    jadwal_followup: $('waCrmFormJadwal').value,
                    prioritas_followup: $('waCrmFormPrio').checked,
                    item_terjual: $('waCrmFormItem').value.trim(),
                    nominal_deal: parseMoney($('waCrmFormNominal').value),
                    alasan_batal: $('waCrmFormAlasan').value,
                    catatan: $('waCrmFormCatatan').value.trim(),
                };
                const res = await fetchJson(`${API_WACRM}?action=save`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                notify(res.message || 'Data tersimpan.', 'success');
                $('waCrmEditModal')?.classList.add('hidden');
                loadWaCrmData();
            } catch (err) {
                notify(err.message, 'error');
            } finally {
                if (btn) btn.disabled = false;
            }
        });

        // Table actions
        $('waCrmTableBody')?.addEventListener('click', async (e) => {
            const btn = e.target.closest('button[data-wacrm-act]');
            if (!btn) return;
            const act = btn.getAttribute('data-wacrm-act');
            const id = parseInt(btn.getAttribute('data-wacrm-id') || '0', 10);
            const item = crmState.items.find((x) => x.id === id);
            if (!item) return;

            if (act === 'edit') {
                openEditModal(item);
            } else if (act === 'delete') {
                if (!window.confirm(`Hapus lead CRM "${item.nama_pelanggan}"?`)) return;
                try {
                    await fetchJson(`${API_WACRM}?action=delete`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id }),
                    });
                    notify('Lead CRM berhasil dihapus.', 'success');
                    loadWaCrmData();
                } catch (err) {
                    notify(err.message, 'error');
                }
            }
        });

        if (window.location.hash === '#wa-crm' && $('viewWaCrm')?.classList.contains('dashboard-view')) {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            $('navWaCrm')?.classList.add('active');
            setWaCrmView(true);
        }
    });

    window.initWaCrmView = loadWaCrmData;
})();
