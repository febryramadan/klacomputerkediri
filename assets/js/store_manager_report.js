/**
 * Report Store Manager — Preview Dokumen Laporan Folder `report/`
 * Mendukung format: .xlsx, .xlsm, .xlsb, .xls, .csv, .xml, .ods, .pdf
 */

(() => {
    const API_SMR = 'api/store_manager_reports.php';
    const ALLOWED_EXT = ['xlsx', 'xlsm', 'xlsb', 'xls', 'csv', 'xml', 'ods', 'pdf'];
    const APP_CFG = window.APP_CONFIG || { branch_label: 'Cabang Kediri', branch_name: 'Kediri' };

    const $ = (id) => document.getElementById(id);

    const smrState = {
        activeView: false,
        savedMainSubtitle: '',
        loadedListOnce: false,
        files: [],
        fileSearch: '',
        activeFile: null, // { source: 'repo'|'local', path, name, ext, size_label, modified_at, localObjectUrl }
        workbook: null,
        activeSheetName: '',
        sheetSearch: '',
        zoom: 1,
        isFullscreen: false,
        autosync: null,
        isSyncingKasir: false,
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

    function formatBytes(bytes) {
        const b = Number(bytes) || 0;
        if (b < 1024) return `${b} B`;
        if (b < 1048576) return `${(b / 1024).toFixed(1).replace('.', ',')} KB`;
        return `${(b / 1048576).toFixed(2).replace('.', ',')} MB`;
    }

    function formatDateTimeId(dtStr) {
        if (!dtStr) return '-';
        const m = String(dtStr).match(/^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}:\d{2})/);
        if (!m) return dtStr;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${parseInt(m[3], 10)} ${months[parseInt(m[2], 10) - 1] || m[2]} ${m[1]} · ${m[4]}`;
    }

    function getExtColorClass(ext) {
        const e = String(ext || '').toLowerCase();
        if (e === 'pdf') return 'smr-ext-pdf';
        if (e === 'csv') return 'smr-ext-csv';
        if (e === 'xml') return 'smr-ext-xml';
        if (e === 'ods') return 'smr-ext-ods';
        return 'smr-ext-excel';
    }

    function getLocalTodayIso() {
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        const d = String(now.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function buildRepoFileUrl(relPath, download = false, cacheBust = '') {
        const params = new URLSearchParams({
            action: 'file',
            path: relPath,
            download: download ? '1' : '0',
        });
        if (cacheBust) {
            params.set('v', String(cacheBust));
        }
        return `${API_SMR}?${params.toString()}`;
    }

    function renderAutoSyncStatus(status) {
        const textEl = $('smrAutoSyncText');
        const badgeEl = $('smrAutoSyncBadge');
        const dateEl = $('smrSyncDateInput');

        if (dateEl && !dateEl.value) {
            dateEl.value = (status && status.today_date) ? status.today_date : getLocalTodayIso();
        }
        if (!status || !textEl) return;

        const branchLabel = status.branch_label || APP_CFG.branch_label || 'Cabang Kediri';
        const sched = `${status.schedule_time || '22:00'} ${status.timezone || 'WIB'}`;

        if (badgeEl) {
            badgeEl.classList.toggle('is-warning', !status.configured);
        }

        if (!status.configured) {
            textEl.innerHTML = `Kredensial ERP belum diatur di <code>config/config.local.php</code>. Jadwal otomatis: setiap ${esc(sched)}.`;
            return;
        }

        const parts = [`ERP Finance &rarr; Report Kasir (${esc(branchLabel)} &middot; ${esc(status.status_penjualan || 'Offline')})`];
        if (status.last_synced_at && status.last_sheet) {
            const sheetNote = `Sheet <strong>${esc(status.last_sheet)}</strong>`;
            parts.push(`Terakhir sync: <strong>${esc(formatDateTimeId(status.last_synced_at))}</strong> (${sheetNote})`);
        } else {
            parts.push(`Otomatis tambah sheet tanggal setiap hari pukul <strong>${esc(sched)}</strong>`);
        }
        if (status.last_error && status.last_error_at) {
            parts.push(`<span class="smr-autosync-err">Error terakhir: ${esc(status.last_error)}</span>`);
        }
        textEl.innerHTML = parts.join(' &middot; ');
    }

    function revokeLocalObjectUrl() {
        if (smrState.activeFile && smrState.activeFile.localObjectUrl) {
            try {
                URL.revokeObjectURL(smrState.activeFile.localObjectUrl);
            } catch (_) {
                // ignore
            }
            smrState.activeFile.localObjectUrl = null;
        }
    }

    function renderFileGrid() {
        const grid = $('smrFileGrid');
        const summary = $('smrFileListSummary');
        if (!grid) return;

        const q = smrState.fileSearch.toLowerCase();
        const filtered = smrState.files.filter((f) => {
            if (!q) return true;
            return (
                String(f.name || '').toLowerCase().includes(q) ||
                String(f.folder || '').toLowerCase().includes(q) ||
                String(f.ext || '').toLowerCase().includes(q)
            );
        });

        if (summary) {
            if (smrState.files.length === 0) {
                summary.innerHTML = 'Belum ada file laporan di folder <code>report/</code>. Anda juga bisa klik <strong>Preview File Lokal</strong>.';
            } else {
                const shownNote = filtered.length !== smrState.files.length ? ` (menampilkan ${filtered.length})` : '';
                summary.innerHTML = `Ditemukan <strong>${smrState.files.length}</strong> dokumen di folder <code>report/</code>${shownNote} — klik file untuk melihat preview.`;
            }
        }

        if (filtered.length === 0) {
            grid.innerHTML = smrState.files.length === 0
                ? '<div class="smr-empty-inline">Folder <code>report/</code> masih kosong. Tambahkan file (.xlsx, .xlsm, .xlsb, .xls, .csv, .xml, .ods, .pdf) ke folder <code>report/</code> di repository atau gunakan tombol <strong>Preview File Lokal</strong>.</div>'
                : '<div class="smr-empty-inline">Tidak ada file yang cocok dengan kata kunci pencarian.</div>';
            return;
        }

        const activeRepoPath = smrState.activeFile && smrState.activeFile.source === 'repo'
            ? smrState.activeFile.path
            : null;

        grid.innerHTML = filtered
            .map((f) => {
                const isActive = activeRepoPath === f.path;
                const extCls = getExtColorClass(f.ext);
                const folderTag = f.folder ? `<span class="smr-file-folder">${esc(f.folder)}/</span>` : '';
                return `
                    <button type="button" class="smr-file-item ${isActive ? 'is-active' : ''}" data-smr-path="${esc(f.path)}" title="Klik untuk preview ${esc(f.name)}">
                        <span class="smr-file-ext ${extCls}">${esc(String(f.ext || '').toUpperCase())}</span>
                        <div class="smr-file-info">
                            <div class="smr-file-name">${folderTag}${esc(f.name)}</div>
                            <div class="smr-file-meta">${esc(f.size_label || formatBytes(f.size))} &middot; ${esc(formatDateTimeId(f.modified_at))}</div>
                        </div>
                        <span class="smr-file-arrow" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
                        </span>
                    </button>
                `;
            })
            .join('');

        grid.querySelectorAll('[data-smr-path]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const path = btn.getAttribute('data-smr-path');
                const found = smrState.files.find((x) => x.path === path);
                if (found) {
                    openRepoReportFile(found);
                }
            });
        });
    }

    async function loadStoreManagerReportList(autoPreviewFirst = true, options = {}) {
        const grid = $('smrFileGrid');
        if (grid && !smrState.loadedListOnce) {
            grid.innerHTML = '<div class="smr-empty-inline">Memuat daftar file dari folder <code>report/</code>...</div>';
        }

        try {
            const res = await fetch(`${API_SMR}?action=list`);
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal memuat daftar file report.');
            }

            smrState.loadedListOnce = true;
            smrState.files = Array.isArray(data.files) ? data.files : [];
            if (data.autosync) {
                smrState.autosync = data.autosync;
                renderAutoSyncStatus(data.autosync);
            }
            if (data.auto_triggered && data.auto_triggered.sheet_name) {
                notify(
                    `Auto-Sync 22:00 WIB berhasil memperbarui sheet [${data.auto_triggered.sheet_name}] pada ${data.auto_triggered.file_name}.`,
                    'success'
                );
            }
            renderFileGrid();

            const targetFileName = options.openFileName || (data.auto_triggered && data.auto_triggered.file_name) || '';
            const targetSheetName = options.preferredSheetName || (data.auto_triggered && data.auto_triggered.sheet_name) || '';

            if (targetFileName) {
                const match = smrState.files.find(
                    (f) => String(f.name || '').toLowerCase() === String(targetFileName).toLowerCase()
                );
                if (match) {
                    await openRepoReportFile(match, targetSheetName);
                    return;
                }
            }

            if (autoPreviewFirst && smrState.files.length > 0 && !smrState.activeFile) {
                await openRepoReportFile(smrState.files[0]);
            }
        } catch (err) {
            if (grid) {
                grid.innerHTML = `<div class="smr-empty-inline">Gagal memuat daftar file: ${esc(err.message)}</div>`;
            }
            notify(err.message, 'error');
        }
    }

    async function syncReportKasirNow() {
        if (smrState.isSyncingKasir) return;
        const btn = $('btnSmrSyncKasir');
        const label = $('btnSmrSyncKasirText');
        const dateEl = $('smrSyncDateInput');
        const targetDate = (dateEl && dateEl.value) ? dateEl.value : getLocalTodayIso();

        smrState.isSyncingKasir = true;
        if (btn) {
            btn.disabled = true;
            btn.classList.add('is-syncing');
        }
        if (label) label.textContent = 'Menarik ERP...';

        try {
            const res = await fetch(`${API_SMR}?action=sync_kasir`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ date: targetDate }),
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await res.json();
            if (data.autosync) {
                smrState.autosync = data.autosync;
                renderAutoSyncStatus(data.autosync);
            }
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal sinkronisasi Report Kasir ERP.');
            }

            notify(data.message || 'Sinkronisasi Report Kasir berhasil.', 'success');
            const syncedFile = data.result && data.result.file_name ? data.result.file_name : '';
            const syncedSheet = data.result && data.result.sheet_name ? data.result.sheet_name : '';
            await loadStoreManagerReportList(false, {
                openFileName: syncedFile,
                preferredSheetName: syncedSheet,
            });
        } catch (err) {
            notify(err.message || 'Gagal sinkronisasi Report Kasir.', 'error');
        } finally {
            smrState.isSyncingKasir = false;
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-syncing');
            }
            if (label) label.textContent = 'Sync Report Kasir';
        }
    }

    function updatePreviewHeaderControls(fileMeta, mode) {
        const extBadge = $('smrActiveExtBadge');
        const nameEl = $('smrActiveFileName');
        const metaEl = $('smrActiveFileMeta');
        const searchWrap = $('smrSheetSearchWrap');
        const zoomSel = $('smrZoomSelect');
        const btnFs = $('btnSmrFullscreen');
        const btnTab = $('btnSmrOpenTab');
        const btnDl = $('btnSmrDownloadFile');
        const tabsBar = $('smrSheetTabsBar');

        if (extBadge) {
            extBadge.textContent = String(fileMeta.ext || '').toUpperCase();
            extBadge.className = `smr-active-ext-badge ${getExtColorClass(fileMeta.ext)}`;
        }
        if (nameEl) nameEl.textContent = fileMeta.name || 'Dokumen';
        if (metaEl) {
            const srcLabel = fileMeta.source === 'local' ? 'File Lokal (Pratinjau Browser)' : `Folder report/${fileMeta.folder ? fileMeta.folder + '/' : ''}`;
            const timePart = fileMeta.modified_at ? ` · Diperbarui ${formatDateTimeId(fileMeta.modified_at)}` : '';
            metaEl.textContent = `${srcLabel} · ${fileMeta.size_label || ''}${timePart}`;
        }

        const isSheetMode = mode === 'sheet';
        const isPdfMode = mode === 'pdf';

        if (searchWrap) searchWrap.classList.toggle('hidden', !isSheetMode);
        if (zoomSel) zoomSel.classList.toggle('hidden', !isSheetMode);
        if (btnFs) btnFs.classList.remove('hidden');

        if (btnTab) {
            if (isPdfMode && fileMeta.inlineUrl) {
                btnTab.href = fileMeta.inlineUrl;
                btnTab.classList.remove('hidden');
            } else {
                btnTab.classList.add('hidden');
            }
        }

        if (btnDl) {
            if (fileMeta.downloadUrl) {
                btnDl.href = fileMeta.downloadUrl;
                btnDl.setAttribute('download', fileMeta.name || 'report');
                btnDl.classList.remove('hidden');
            } else {
                btnDl.classList.add('hidden');
            }
        }

        if (tabsBar && !isSheetMode) {
            tabsBar.classList.add('hidden');
        }
    }

    function setPreviewLoading(fileName) {
        const vp = $('smrPreviewViewport');
        if (vp) {
            vp.innerHTML = `<div class="smr-empty-stage"><div class="smr-spinner"></div><p>Memuat preview <strong>${esc(fileName)}</strong>...</p></div>`;
        }
    }

    async function openRepoReportFile(fileObj, preferredSheetName = '') {
        revokeLocalObjectUrl();
        const bust = fileObj.modified_ts || Date.now();
        const inlineUrl = buildRepoFileUrl(fileObj.path, false, bust);
        const downloadUrl = buildRepoFileUrl(fileObj.path, true, bust);

        smrState.activeFile = {
            ...fileObj,
            source: 'repo',
            inlineUrl,
            downloadUrl,
        };
        smrState.workbook = null;
        smrState.activeSheetName = '';
        smrState.sheetSearch = '';
        if ($('smrSheetSearchInput')) $('smrSheetSearchInput').value = '';

        renderFileGrid();
        setPreviewLoading(fileObj.name);

        if (fileObj.ext === 'pdf') {
            renderPdfPreview(smrState.activeFile);
            return;
        }

        try {
            const res = await fetch(inlineUrl, { cache: 'no-store' });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            if (!res.ok) {
                throw new Error(`Gagal mengunduh file (HTTP ${res.status}).`);
            }
            const buffer = await res.arrayBuffer();
            renderBinaryBufferPreview(buffer, smrState.activeFile, preferredSheetName);
        } catch (err) {
            const vp = $('smrPreviewViewport');
            if (vp) {
                vp.innerHTML = `<div class="smr-empty-stage"><p>Gagal membuka preview: ${esc(err.message)}</p></div>`;
            }
            notify(err.message, 'error');
        }
    }

    function openLocalReportFile(file) {
        if (!file) return;
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!ALLOWED_EXT.includes(ext)) {
            notify(`Format .${ext || '?'} tidak didukung. Gunakan: ${ALLOWED_EXT.map((e) => '.' + e).join(', ')}.`, 'error');
            return;
        }

        revokeLocalObjectUrl();
        const objectUrl = URL.createObjectURL(file);
        smrState.activeFile = {
            source: 'local',
            path: file.name,
            name: file.name,
            folder: '',
            ext,
            size: file.size,
            size_label: formatBytes(file.size),
            modified_at: '',
            inlineUrl: objectUrl,
            downloadUrl: objectUrl,
            localObjectUrl: objectUrl,
        };
        smrState.workbook = null;
        smrState.activeSheetName = '';
        smrState.sheetSearch = '';
        if ($('smrSheetSearchInput')) $('smrSheetSearchInput').value = '';

        renderFileGrid();
        setPreviewLoading(file.name);

        if (ext === 'pdf') {
            renderPdfPreview(smrState.activeFile);
            return;
        }

        const reader = new FileReader();
        reader.onload = (ev) => {
            renderBinaryBufferPreview(ev.target.result, smrState.activeFile);
        };
        reader.onerror = () => {
            notify('Gagal membaca file lokal.', 'error');
        };
        reader.readAsArrayBuffer(file);
    }

    function renderPdfPreview(fileMeta) {
        updatePreviewHeaderControls(fileMeta, 'pdf');
        const vp = $('smrPreviewViewport');
        if (!vp) return;
        vp.innerHTML = `
            <div class="smr-pdf-wrap">
                <iframe class="smr-pdf-frame" src="${esc(fileMeta.inlineUrl)}" title="Preview PDF ${esc(fileMeta.name)}"></iframe>
            </div>
        `;
    }

    function pickInitialSheetName(sheetNames, preferredSheetName = '') {
        if (!Array.isArray(sheetNames) || sheetNames.length === 0) return '';
        if (preferredSheetName) {
            const exact = sheetNames.find((n) => String(n).trim().toLowerCase() === String(preferredSheetName).trim().toLowerCase());
            if (exact) return exact;
        }
        // Jika workbook harian bertanggal angka (1, 2, ..., 14), langsung buka tanggal terbaru di ujung kanan
        const allNumericDays = sheetNames.every((n) => /^\d{1,2}$/.test(String(n).trim()));
        if (allNumericDays && sheetNames.length > 1) {
            return sheetNames[sheetNames.length - 1];
        }
        return sheetNames[0];
    }

    function renderBinaryBufferPreview(arrayBuffer, fileMeta, preferredSheetName = '') {
        const ext = String(fileMeta.ext || '').toLowerCase();

        // Untuk file .xml, coba SheetJS terlebih dahulu (SpreadsheetML); jika bukan, tampilkan XML viewer terstruktur
        if (ext === 'xml') {
            try {
                if (typeof XLSX !== 'undefined') {
                    const wb = XLSX.read(new Uint8Array(arrayBuffer), { type: 'array', cellNF: true });
                    if (wb && Array.isArray(wb.SheetNames) && wb.SheetNames.length > 0) {
                        const firstWs = wb.Sheets[wb.SheetNames[0]];
                        const rows = XLSX.utils.sheet_to_json(firstWs, { header: 1, defval: '' });
                        if (rows.length > 0) {
                            smrState.workbook = wb;
                            smrState.activeSheetName = wb.SheetNames[0];
                            updatePreviewHeaderControls(fileMeta, 'sheet');
                            renderSheetTabs();
                            renderActiveSheet();
                            return;
                        }
                    }
                }
            } catch (_) {
                // Fallback ke parser XML generik
            }
            renderGenericXmlPreview(arrayBuffer, fileMeta);
            return;
        }

        if (typeof XLSX === 'undefined') {
            const vp = $('smrPreviewViewport');
            if (vp) {
                vp.innerHTML = '<div class="smr-empty-stage"><p>Library pembaca spreadsheet (SheetJS) gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.</p></div>';
            }
            return;
        }

        try {
            const wb = XLSX.read(new Uint8Array(arrayBuffer), {
                type: 'array',
                cellNF: true,
                cellDates: false,
            });
            if (!wb || !Array.isArray(wb.SheetNames) || wb.SheetNames.length === 0) {
                throw new Error('Dokumen tidak memiliki sheet/data yang dapat ditampilkan.');
            }
            smrState.workbook = wb;
            smrState.activeSheetName = pickInitialSheetName(wb.SheetNames, preferredSheetName);
            updatePreviewHeaderControls(fileMeta, 'sheet');
            renderSheetTabs();
            renderActiveSheet();
        } catch (err) {
            const vp = $('smrPreviewViewport');
            if (vp) {
                vp.innerHTML = `<div class="smr-empty-stage"><p>Gagal membaca isi file (${esc(fileMeta.ext.toUpperCase())}): ${esc(err.message)}</p></div>`;
            }
            notify(`Gagal membaca file: ${err.message}`, 'error');
        }
    }

    function renderGenericXmlPreview(arrayBuffer, fileMeta) {
        const text = new TextDecoder('utf-8').decode(arrayBuffer);
        const vp = $('smrPreviewViewport');
        if (!vp) return;

        try {
            const parser = new DOMParser();
            const doc = parser.parseFromString(text, 'application/xml');
            const parseErr = doc.querySelector('parsererror');
            if (!parseErr && doc.documentElement) {
                // Coba deteksi elemen anak berulang untuk ditampilkan sebagai tabel rapi
                const children = Array.from(doc.documentElement.children || []);
                if (children.length > 0) {
                    const colSet = new Set();
                    const rowObjs = [];
                    children.forEach((child) => {
                        const sub = Array.from(child.children || []);
                        if (sub.length > 0) {
                            const obj = {};
                            sub.forEach((leaf) => {
                                colSet.add(leaf.tagName);
                                obj[leaf.tagName] = (leaf.textContent || '').trim();
                            });
                            rowObjs.push(obj);
                        }
                    });
                    if (rowObjs.length > 0 && colSet.size > 0) {
                        const cols = Array.from(colSet);
                        const ws = XLSX.utils.json_to_sheet(rowObjs, { header: cols });
                        smrState.workbook = {
                            SheetNames: [doc.documentElement.tagName || 'XML Data'],
                            Sheets: { [doc.documentElement.tagName || 'XML Data']: ws },
                        };
                        smrState.activeSheetName = smrState.workbook.SheetNames[0];
                        updatePreviewHeaderControls(fileMeta, 'sheet');
                        renderSheetTabs();
                        renderActiveSheet();
                        return;
                    }
                }
            }
        } catch (_) {
            // fallback ke XML raw viewer
        }

        updatePreviewHeaderControls(fileMeta, 'xml');
        vp.innerHTML = `<pre class="smr-xml-code">${esc(text)}</pre>`;
    }

    function renderSheetTabs() {
        const bar = $('smrSheetTabsBar');
        const wrap = $('smrSheetTabs');
        if (!bar || !wrap || !smrState.workbook) return;

        const names = smrState.workbook.SheetNames || [];
        if (names.length === 0) {
            bar.classList.add('hidden');
            return;
        }

        bar.classList.remove('hidden');
        wrap.innerHTML = names
            .map((name) => {
                const active = name === smrState.activeSheetName;
                return `<button type="button" role="tab" aria-selected="${active ? 'true' : 'false'}" class="smr-sheet-tab ${active ? 'is-active' : ''}" data-smr-sheet="${esc(name)}">${esc(name)}</button>`;
            })
            .join('');

        wrap.querySelectorAll('[data-smr-sheet]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = btn.getAttribute('data-smr-sheet');
                if (target && target !== smrState.activeSheetName) {
                    smrState.activeSheetName = target;
                    renderSheetTabs();
                    renderActiveSheet();
                }
            });
        });
    }

    function isLikelyNumericText(txt) {
        const t = String(txt || '').trim();
        if (!t) return false;
        return /^(?:Rp\s?)?[-+]?\d[\d.,\s]*%?$/.test(t);
    }

    function renderActiveSheet() {
        const vp = $('smrPreviewViewport');
        const matchInfo = $('smrSheetMatchInfo');
        if (!vp || !smrState.workbook) return;

        const ws = smrState.workbook.Sheets[smrState.activeSheetName];
        if (!ws || !ws['!ref']) {
            vp.innerHTML = '<div class="smr-empty-stage"><p>Sheet ini kosong (tidak ada data sel).</p></div>';
            if (matchInfo) matchInfo.textContent = 'Sheet kosong';
            return;
        }

        // Gunakan SheetJS sheet_to_html agar merged cells (colspan/rowspan) & format nilai Excel terjaga persis
        const rawHtml = XLSX.utils.sheet_to_html(ws, { id: 'smrRenderedTable', editable: false });
        const parser = new DOMParser();
        const parsedDoc = parser.parseFromString(rawHtml, 'text/html');
        const table = parsedDoc.querySelector('table');

        if (!table) {
            vp.innerHTML = '<div class="smr-empty-stage"><p>Tidak dapat merender tabel dari sheet ini.</p></div>';
            return;
        }

        // Sanitasi ketat & tambahkan styling profesional per sel
        table.querySelectorAll('script, iframe, object, embed, style').forEach((n) => n.remove());
        table.className = 'smr-sheet-table';
        table.removeAttribute('style');

        const query = smrState.sheetSearch.trim().toLowerCase();
        let rowCount = 0;
        let maxCols = 0;
        let matchCount = 0;
        let firstMatchCell = null;

        const rows = Array.from(table.querySelectorAll('tr'));
        rows.forEach((tr) => {
            // Buang baris benar-benar kosong di paling akhir nanti; sementara tandai
            const cells = Array.from(tr.querySelectorAll('td, th'));
            let colCounter = 0;
            let hasAnyText = false;
            let rowJoinedUpper = '';

            cells.forEach((cell) => {
                // Hapus event handler inline jika ada
                Array.from(cell.attributes).forEach((attr) => {
                    if (attr.name.toLowerCase().startsWith('on')) {
                        cell.removeAttribute(attr.name);
                    }
                });
                const span = parseInt(cell.getAttribute('colspan') || '1', 10) || 1;
                colCounter += span;
                const txt = (cell.textContent || '').trim();
                if (txt !== '') {
                    hasAnyText = true;
                    rowJoinedUpper += ' ' + txt.toUpperCase();
                }
                if (isLikelyNumericText(txt)) {
                    cell.classList.add('smr-cell-num');
                }
                if (query && txt.toLowerCase().includes(query)) {
                    cell.classList.add('smr-cell-match');
                    matchCount++;
                    if (!firstMatchCell) firstMatchCell = cell;
                }
            });

            if (colCounter > maxCols) maxCols = colCounter;

            if (hasAnyText) {
                rowCount++;
                // Beri penekanan visual halus pada baris TOTAL / GRAND TOTAL / HEADER
                if (/\b(GRAND\s+TOTAL|TOTAL|SUBTOTAL|JUMLAH)\b/.test(rowJoinedUpper)) {
                    tr.classList.add('smr-row-total');
                }
            } else {
                tr.classList.add('smr-row-empty');
            }
        });

        // Pangkas baris kosong di bagian paling bawah agar tampilan rapi
        for (let i = rows.length - 1; i >= 0; i--) {
            if (rows[i].classList.contains('smr-row-empty')) {
                rows[i].remove();
            } else {
                break;
            }
        }

        const scaleWrap = document.createElement('div');
        scaleWrap.className = 'smr-sheet-scale-wrap';
        scaleWrap.style.fontSize = `${Math.round(smrState.zoom * 100)}%`;
        scaleWrap.appendChild(table);

        vp.innerHTML = '';
        vp.appendChild(scaleWrap);

        if (matchInfo) {
            const totalSheets = (smrState.workbook.SheetNames || []).length;
            const matchPart = query ? ` · ${matchCount} sel cocok` : '';
            matchInfo.textContent = `${totalSheets} sheet · ${rowCount} baris aktif · ${maxCols} kolom${matchPart}`;
        }

        if (firstMatchCell) {
            firstMatchCell.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
        }
    }

    function setStoreManagerReportView(show) {
        const mainView = $('viewMainDashboard');
        const agingView = $('viewLaptopAging');
        const prView = $('viewPreviewReports');
        const lsiView = $('viewPenjualanLsi');
        const targetView = $('viewTargetSales');
        const plView = $('viewPriceList');
        const smrView = $('viewStoreManagerReport');
        const titleEl = $('mainPageTitle');
        const subEl = $('activePeriodLabel');
        const mainAct = $('topbarMainActions');
        const agingAct = $('topbarAgingActions');
        const plAct = $('topbarPriceListActions');

        if (!smrView) return;

        if (show) {
            if (!smrState.activeView && subEl && mainView && !mainView.classList.contains('hidden')) {
                smrState.savedMainSubtitle = subEl.textContent;
            }
            smrState.activeView = true;
            if (mainView) mainView.classList.add('hidden');
            if (agingView) agingView.classList.add('hidden');
            if (prView) prView.classList.add('hidden');
            if (lsiView) lsiView.classList.add('hidden');
            if (targetView) targetView.classList.add('hidden');
            if (plView) plView.classList.add('hidden');
            if (mainAct) mainAct.classList.add('hidden');
            if (agingAct) agingAct.classList.add('hidden');
            if (plAct) plAct.classList.add('hidden');
            smrView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Report Store Manager';
            if (subEl) subEl.textContent = `Report Store Manager ${APP_CFG.branch_label} · Preview Folder report/`;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            loadStoreManagerReportList(true);
        } else if (smrState.activeView) {
            smrState.activeView = false;
            smrView.classList.add('hidden');
            if (smrState.isFullscreen) {
                toggleFullscreenPreview(false);
            }
        }
    }

    function toggleFullscreenPreview(forceState) {
        const card = $('smrPreviewCard');
        const label = $('btnSmrFullscreenLabel');
        if (!card) return;
        smrState.isFullscreen = typeof forceState === 'boolean' ? forceState : !smrState.isFullscreen;
        card.classList.toggle('smr-is-fullscreen', smrState.isFullscreen);
        document.body.classList.toggle('smr-fullscreen-lock', smrState.isFullscreen);
        if (label) {
            label.textContent = smrState.isFullscreen ? 'Keluar Penuh' : 'Layar Penuh';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'report-store-manager') {
                    e.preventDefault();
                    setStoreManagerReportView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#report-store-manager');
                    }
                } else if (
                    sec !== 'laptop-aging' &&
                    sec !== 'preview-report-sales' &&
                    sec !== 'penjualan-lsi' &&
                    sec !== 'target-sales' &&
                    sec !== 'price-list'
                ) {
                    const wasSmr = smrState.activeView;
                    setStoreManagerReportView(false);
                    if (wasSmr) {
                        const mainView = $('viewMainDashboard');
                        const mainAct = $('topbarMainActions');
                        const titleEl = $('mainPageTitle');
                        const subEl = $('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && smrState.savedMainSubtitle) subEl.textContent = smrState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setStoreManagerReportView(false);
                }
            });
        });

        const fileSearchEl = $('smrFileSearch');
        if (fileSearchEl) {
            fileSearchEl.addEventListener('input', (e) => {
                smrState.fileSearch = e.target.value.trim();
                renderFileGrid();
            });
        }

        const btnRefresh = $('btnSmrRefresh');
        if (btnRefresh) {
            btnRefresh.addEventListener('click', () => {
                loadStoreManagerReportList(false);
                notify('Daftar file folder report/ diperbarui.', 'success');
            });
        }

        const syncDateInput = $('smrSyncDateInput');
        if (syncDateInput && !syncDateInput.value) {
            syncDateInput.value = getLocalTodayIso();
        }

        const btnSyncKasir = $('btnSmrSyncKasir');
        if (btnSyncKasir) {
            btnSyncKasir.addEventListener('click', () => {
                syncReportKasirNow();
            });
        }

        const btnLocal = $('btnSmrOpenLocal');
        const localInput = $('smrLocalFileInput');
        if (btnLocal && localInput) {
            btnLocal.addEventListener('click', () => localInput.click());
            localInput.addEventListener('change', (e) => {
                const file = e.target.files && e.target.files[0];
                if (file) {
                    openLocalReportFile(file);
                    localInput.value = '';
                }
            });
        }

        let sheetSearchTimer = null;
        const sheetSearchEl = $('smrSheetSearchInput');
        if (sheetSearchEl) {
            sheetSearchEl.addEventListener('input', (e) => {
                clearTimeout(sheetSearchTimer);
                sheetSearchTimer = setTimeout(() => {
                    smrState.sheetSearch = e.target.value;
                    renderActiveSheet();
                }, 180);
            });
        }

        const zoomSel = $('smrZoomSelect');
        if (zoomSel) {
            zoomSel.addEventListener('change', (e) => {
                smrState.zoom = Number(e.target.value) || 1;
                const scaleWrap = document.querySelector('#smrPreviewViewport .smr-sheet-scale-wrap');
                if (scaleWrap) {
                    scaleWrap.style.fontSize = `${Math.round(smrState.zoom * 100)}%`;
                }
            });
        }

        const btnFs = $('btnSmrFullscreen');
        if (btnFs) {
            btnFs.addEventListener('click', () => toggleFullscreenPreview());
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && smrState.isFullscreen) {
                toggleFullscreenPreview(false);
            }
        });

        if (window.location.hash === '#report-store-manager') {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            const navSmr = $('navStoreManagerReport');
            if (navSmr) navSmr.classList.add('active');
            setStoreManagerReportView(true);
        }
    });
})();
