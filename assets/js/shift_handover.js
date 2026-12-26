/**
 * Modul Serah Terima Setoran Shift — Portal CS KLA Computer Kediri
 * Mengelola pencatatan serah terima setoran tunai Shift Pagi -> Shift Siang,
 * tarik otomatis Saldo Sistem (Total CASH Offline dari ERP Report Kasir),
 * rekonsiliasi selisih real-time, pratinjau/salin WhatsApp, dan ekspor PDF Berita Acara.
 */

(function () {
    const API_SHIFT_HANDOVER = 'api/shift_handover.php';

    const shState = {
        initialized: false,
        items: [],
        penerimaUsers: [],
        activeDetailItem: null,
        lastErpMeta: null,
        filters: {
            date_from: '',
            date_to: '',
            status: 'ALL',
            search: '',
        },
    };

    const fmtRp = (val) => {
        const n = Math.round(Number(val) || 0);
        const sign = n < 0 ? '-' : '';
        return sign + 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.abs(n));
    };

    const fmtRpSigned = (val) => {
        const n = Math.round(Number(val) || 0);
        if (n > 0) return '+Rp ' + new Intl.NumberFormat('id-ID').format(n);
        if (n < 0) return '-Rp ' + new Intl.NumberFormat('id-ID').format(Math.abs(n));
        return 'Rp 0';
    };

    const fmtInt = (val) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(Number(val) || 0));

    const parseMoneyInput = (str) => {
        const digits = String(str || '').replace(/[^\d]/g, '');
        return digits ? parseInt(digits, 10) : 0;
    };

    const esc = (str) =>
        String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

    const fmtDateFullID = (iso) => {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '-';
        const [y, m, d] = iso.split('-').map((v) => parseInt(v, 10));
        const hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const bulan = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        const dt = new Date(y, m - 1, d);
        return `${hari[dt.getDay()]}, ${d} ${bulan[m - 1] || m} ${y}`;
    };

    const fmtDateShort = (iso) => {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '-';
        const [y, m, d] = iso.split('-').map((v) => parseInt(v, 10));
        const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${d} ${bulan[m - 1] || m} ${y}`;
    };

    const getNowDateIso = () => {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    };

    const getNowTimeHm = () => {
        const d = new Date();
        return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
    };

    const getMonthRangeIso = () => {
        const now = new Date();
        const y = now.getFullYear();
        const m = now.getMonth() + 1;
        const lastDay = new Date(y, m, 0).getDate();
        const mm = String(m).padStart(2, '0');
        return {
            from: `${y}-${mm}-01`,
            to: `${y}-${mm}-${String(lastDay).padStart(2, '0')}`,
        };
    };

    const notify = (msg, type = 'success') => {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
            return;
        }
        const container = document.getElementById('toastContainer');
        if (!container) return;
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.textContent = msg;
        container.appendChild(el);
        setTimeout(() => el.remove(), 3400);
    };

    async function shFetchJson(url, options = {}) {
        const res = await fetch(url, options);
        if (res.status === 401) {
            window.location.href = 'login.php';
            throw new Error('Sesi login telah berakhir.');
        }
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal memproses permintaan.');
        }
        return data;
    }

    function readFormData() {
        const totalFisik = parseMoneyInput(document.getElementById('shTotalFisik')?.value);
        const saldoSistem = parseMoneyInput(document.getElementById('shSaldoSistem')?.value);
        const modalKasir = parseMoneyInput(document.getElementById('shModalKasir')?.value);
        const selisih = totalFisik - saldoSistem;

        const editId = parseInt(document.getElementById('shEditId')?.value || '0', 10) || 0;
        const editNoBa = document.getElementById('shEditNoBa')?.textContent?.trim() || '';

        return {
            id: editId,
            no_berita_acara: editId > 0 && editNoBa !== '-' ? editNoBa : 'DRAFT',
            tanggal: document.getElementById('shTanggal')?.value || getNowDateIso(),
            waktu_serah_terima: document.getElementById('shWaktu')?.value || getNowTimeHm(),
            shift_asal: 'Shift Pagi',
            shift_tujuan: 'Shift Siang',
            cs_penyerah: (document.getElementById('shCsPenyerah')?.value || '').trim(),
            cs_penerima: (document.getElementById('shCsPenerima')?.value || '').trim(),
            total_fisik: totalFisik,
            saldo_sistem: saldoSistem,
            modal_kasir: modalKasir,
            selisih,
            catatan: (document.getElementById('shCatatan')?.value || '').trim(),
            langsung_konfirmasi: Boolean(document.getElementById('shLangsungKonfirmasi')?.checked),
            status_konfirmasi: document.getElementById('shLangsungKonfirmasi')?.checked ? 'confirmed' : 'pending',
        };
    }

    function getDiffMeta(selisih) {
        const diff = Math.round(Number(selisih) || 0);
        if (diff === 0) {
            return { cls: 'is-klop', label: 'SESUAI / KLOP', waText: 'SESUAI / KLOP (Rp 0)' };
        }
        if (diff > 0) {
            return { cls: 'is-lebih', label: 'LEBIH', waText: `LEBIH (${fmtRpSigned(diff)})` };
        }
        return { cls: 'is-kurang', label: 'KURANG', waText: `KURANG (${fmtRpSigned(diff)})` };
    }

    function buildWhatsAppText(record) {
        const branchName = (window.APP_CONFIG && window.APP_CONFIG.full_name) || 'KLA Computer Kediri';
        const diffMeta = getDiffMeta(record.selisih);
        const lines = [
            `*SERAH TERIMA SETORAN SHIFT*`,
            `*${branchName.toUpperCase()}*`,
            `--------------------------------`,
        ];

        if (record.no_berita_acara && record.no_berita_acara !== 'DRAFT') {
            lines.push(`No. BA  : ${record.no_berita_acara}`);
        }
        lines.push(`Tanggal : ${fmtDateFullID(record.tanggal)}`);
        lines.push(`Pukul   : ${record.waktu_serah_terima || '-'} WIB`);
        lines.push(`Shift   : ${record.shift_asal || 'Shift Pagi'} -> ${record.shift_tujuan || 'Shift Siang'}`);
        lines.push(`CS Pagi : ${record.cs_penyerah || '-'}`);
        lines.push(`CS Siang: ${record.cs_penerima || '-'}`);
        lines.push('');
        lines.push('*Rekonsiliasi Setoran Tunai:*');
        lines.push(`Total Fisik Tunai : *${fmtRp(record.total_fisik)}*`);
        lines.push(`Saldo Sistem (ERP): ${fmtRp(record.saldo_sistem)}`);
        lines.push(`Selisih           : *${diffMeta.waText}*`);
        if ((Number(record.modal_kasir) || 0) > 0) {
            lines.push(`Modal Kasir/Kembali: ${fmtRp(record.modal_kasir)}`);
        }
        lines.push(
            `Status            : ${record.status_konfirmasi === 'confirmed' ? 'DITERIMA & SESUAI' : 'MENUNGGU KONFIRMASI'}`
        );

        if (record.catatan) {
            lines.push('');
            lines.push(`*Catatan:* ${record.catatan}`);
        }

        return lines.join('\n');
    }

    function recalcFormState() {
        const data = readFormData();

        const diffFisikEl = document.getElementById('shDiffFisik');
        const diffSistemEl = document.getElementById('shDiffSistem');
        const diffValEl = document.getElementById('shDiffValue');
        const diffBadgeEl = document.getElementById('shDiffStatusBadge');
        const diffPanelEl = document.getElementById('shDiffPanel');

        if (diffFisikEl) diffFisikEl.textContent = fmtRp(data.total_fisik);
        if (diffSistemEl) diffSistemEl.textContent = fmtRp(data.saldo_sistem);
        if (diffValEl) diffValEl.textContent = fmtRpSigned(data.selisih);

        const meta = getDiffMeta(data.selisih);
        if (diffBadgeEl) {
            diffBadgeEl.textContent = meta.label;
            diffBadgeEl.className = `sh-status-badge ${meta.cls}`;
        }
        if (diffPanelEl) {
            diffPanelEl.className = `sh-diff-panel ${meta.cls}`;
        }

        const waPreviewEl = document.getElementById('shWaPreviewBox');
        if (waPreviewEl) {
            waPreviewEl.textContent = buildWhatsAppText(data);
        }
    }

    async function fetchErpCashSaldo(tanggal, showNotif = false) {
        const targetDate = tanggal || document.getElementById('shTanggal')?.value || getNowDateIso();
        const btn = document.getElementById('btnShSyncErpCash');
        const btnTxt = document.getElementById('btnShSyncErpCashText');
        const metaEl = document.getElementById('shErpStatusMeta');
        const saldoEl = document.getElementById('shSaldoSistem');

        if (btn) {
            btn.disabled = true;
            btn.classList.add('is-loading');
        }
        if (btnTxt) btnTxt.textContent = 'Menarik ERP...';
        if (metaEl) {
            metaEl.className = 'field-help sh-erp-meta is-loading';
            metaEl.textContent = `Menarik Total CASH Offline ERP tanggal ${fmtDateShort(targetDate)}...`;
        }

        try {
            const res = await shFetchJson(`${API_SHIFT_HANDOVER}?action=erp_cash&tanggal=${encodeURIComponent(targetDate)}`);
            const erp = res.data || {};
            shState.lastErpMeta = erp;
            const totalCash = Math.round(Number(erp.total_cash) || 0);
            if (saldoEl) {
                saldoEl.value = totalCash > 0 ? fmtInt(totalCash) : '0';
            }
            if (metaEl) {
                metaEl.className = 'field-help sh-erp-meta is-ok';
                metaEl.textContent = `ERP Report Kasir (Offline) · ${fmtDateShort(erp.tanggal || targetDate)} · ${fmtInt(erp.records_total || 0)} transaksi · Update ${erp.fetched_at || '-'}`;
            }
            recalcFormState();
            if (showNotif) {
                notify(`Saldo Sistem CASH Offline ERP diperbarui: ${fmtRp(totalCash)}`, 'success');
            }
        } catch (err) {
            if (metaEl) {
                metaEl.className = 'field-help sh-erp-meta is-error';
                metaEl.textContent = `Gagal tarik ERP: ${err.message}`;
            }
            if (showNotif) {
                notify(`Gagal tarik ERP: ${err.message}`, 'error');
            }
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('is-loading');
            }
            if (btnTxt) btnTxt.textContent = 'Tarik Saldo ERP';
        }
    }

    function resetForm(keepUser = true, autoFetchErp = false) {
        const editIdEl = document.getElementById('shEditId');
        const editBanner = document.getElementById('shEditBanner');
        const heading = document.getElementById('shFormHeading');
        const submitText = document.getElementById('btnShSubmitText');

        if (editIdEl) editIdEl.value = '';
        if (editBanner) editBanner.classList.add('hidden');
        if (heading) heading.textContent = 'Buat Berita Acara Serah Terima';
        if (submitText) submitText.textContent = 'Simpan Berita Acara';

        const tglEl = document.getElementById('shTanggal');
        const waktuEl = document.getElementById('shWaktu');
        const penyerahEl = document.getElementById('shCsPenyerah');
        const penerimaEl = document.getElementById('shCsPenerima');
        const fisikEl = document.getElementById('shTotalFisik');
        const modalEl = document.getElementById('shModalKasir');
        const catatanEl = document.getElementById('shCatatan');
        const confirmChk = document.getElementById('shLangsungKonfirmasi');

        const today = getNowDateIso();
        if (tglEl) tglEl.value = today;
        if (waktuEl) waktuEl.value = getNowTimeHm();
        if (penyerahEl && keepUser) {
            penyerahEl.value = (window.CURRENT_USER && window.CURRENT_USER.nama_lengkap) || '';
        }
        if (penerimaEl) penerimaEl.value = '';
        if (fisikEl) fisikEl.value = '';
        if (modalEl) modalEl.value = '';
        if (catatanEl) catatanEl.value = '';
        if (confirmChk) confirmChk.checked = true;

        if (autoFetchErp) {
            fetchErpCashSaldo(today, false);
        } else if (shState.lastErpMeta && shState.lastErpMeta.tanggal === today) {
            const saldoEl = document.getElementById('shSaldoSistem');
            const totalCash = Math.round(Number(shState.lastErpMeta.total_cash) || 0);
            if (saldoEl) saldoEl.value = totalCash > 0 ? fmtInt(totalCash) : '0';
        }

        recalcFormState();
    }

    function loadItemIntoForm(item) {
        if (!item) return;
        document.getElementById('shEditId').value = String(item.id);
        document.getElementById('shEditNoBa').textContent = item.no_berita_acara;
        document.getElementById('shEditBanner').classList.remove('hidden');
        document.getElementById('shFormHeading').textContent = 'Edit Berita Acara Serah Terima';
        document.getElementById('btnShSubmitText').textContent = 'Perbarui Berita Acara';

        document.getElementById('shTanggal').value = item.tanggal || getNowDateIso();
        document.getElementById('shWaktu').value = item.waktu_serah_terima || getNowTimeHm();
        document.getElementById('shCsPenyerah').value = item.cs_penyerah || '';
        populatePenerimaSelect(shState.penerimaUsers, item.cs_penerima || '');
        document.getElementById('shTotalFisik').value = item.total_fisik > 0 ? fmtInt(item.total_fisik) : '';
        document.getElementById('shSaldoSistem').value = item.saldo_sistem > 0 ? fmtInt(item.saldo_sistem) : '0';
        document.getElementById('shModalKasir').value = item.modal_kasir > 0 ? fmtInt(item.modal_kasir) : '';
        document.getElementById('shCatatan').value = item.catatan || '';
        document.getElementById('shLangsungKonfirmasi').checked = item.status_konfirmasi === 'confirmed';

        const metaEl = document.getElementById('shErpStatusMeta');
        if (metaEl) {
            metaEl.className = 'field-help sh-erp-meta';
            metaEl.textContent = 'Nilai tersimpan dari berita acara. Klik "Tarik Saldo ERP" untuk memperbarui.';
        }

        recalcFormState();
        document.getElementById('viewShiftHandover')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function copyTextToClipboard(text) {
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
            notify('Format laporan WhatsApp berhasil disalin.', 'success');
        } catch (err) {
            notify('Gagal menyalin ke clipboard.', 'error');
        }
    }

    function exportBeritaAcaraPdf(record) {
        if (!window.jspdf || !window.jspdf.jsPDF) {
            notify('Library PDF belum siap. Silakan muat ulang halaman.', 'error');
            return;
        }
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
        const branchName = (window.APP_CONFIG && window.APP_CONFIG.full_name) || 'KLA Computer Kediri';
        const diffMeta = getDiffMeta(record.selisih);

        // Header banner
        doc.setFillColor(54, 9, 93);
        doc.rect(0, 0, 210, 28, 'F');
        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(14);
        doc.text('BERITA ACARA SERAH TERIMA SETORAN SHIFT', 14, 12);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9.5);
        doc.text(`${branchName}  |  ${record.shift_asal || 'Shift Pagi'} ke ${record.shift_tujuan || 'Shift Siang'}`, 14, 19);
        doc.setFont('helvetica', 'bold');
        doc.text(record.no_berita_acara && record.no_berita_acara !== 'DRAFT' ? record.no_berita_acara : 'DRAFT', 196, 12, { align: 'right' });

        // Metadata box
        doc.setTextColor(30, 22, 51);
        doc.setFontSize(9.5);
        let y = 38;
        const metaRows = [
            ['Tanggal', fmtDateFullID(record.tanggal), 'Jam Serah Terima', `${record.waktu_serah_terima || '-'} WIB`],
            ['CS Menyerahkan (Pagi)', record.cs_penyerah || '-', 'CS Menerima (Siang)', record.cs_penerima || '-'],
            ['Status Konfirmasi', record.status_konfirmasi === 'confirmed' ? 'Diterima & Sesuai' : 'Menunggu Konfirmasi', 'Status Saldo', diffMeta.label],
        ];
        doc.autoTable({
            startY: y,
            body: metaRows,
            theme: 'grid',
            styles: { fontSize: 9.2, cellPadding: 3.2, textColor: [30, 22, 51] },
            columnStyles: {
                0: { fontStyle: 'bold', fillColor: [245, 240, 255], cellWidth: 44 },
                1: { cellWidth: 48 },
                2: { fontStyle: 'bold', fillColor: [245, 240, 255], cellWidth: 42 },
                3: { cellWidth: 48 },
            },
            margin: { left: 14, right: 14 },
        });

        y = doc.lastAutoTable.finalY + 10;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10.5);
        doc.text('Ringkasan Rekonsiliasi Setoran Tunai', 14, y);

        const reconBody = [
            ['Total Uang Tunai Diserahterimakan', fmtRp(record.total_fisik)],
            ['Saldo Sistem (ERP Report Kasir — CASH Offline)', fmtRp(record.saldo_sistem)],
            ['Selisih (Fisik - Saldo Sistem)', `${fmtRpSigned(record.selisih)} (${diffMeta.label})`],
        ];
        if ((Number(record.modal_kasir) || 0) > 0) {
            reconBody.push(['Modal Awal Kasir / Uang Kembalian (Terpisah)', fmtRp(record.modal_kasir)]);
        }
        reconBody.push(['Catatan / Keterangan', record.catatan || '-']);

        doc.autoTable({
            startY: y + 4,
            body: reconBody,
            theme: 'grid',
            styles: { fontSize: 9.5, cellPadding: 3.5, textColor: [30, 22, 51] },
            columnStyles: {
                0: { fontStyle: 'bold', fillColor: [248, 244, 255], cellWidth: 88 },
                1: { halign: 'left', fontStyle: 'bold' },
            },
            margin: { left: 14, right: 14 },
        });

        // Signature block
        let sigY = doc.lastAutoTable.finalY + 20;
        if (sigY > 250) {
            doc.addPage();
            sigY = 24;
        }
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9.2);
        doc.text('Yang Menyerahkan (CS Shift Pagi)', 38, sigY, { align: 'center' });
        doc.text('Yang Menerima (CS Shift Siang)', 105, sigY, { align: 'center' });
        doc.text('Mengetahui (Store Manager)', 172, sigY, { align: 'center' });

        doc.line(16, sigY + 24, 60, sigY + 24);
        doc.line(83, sigY + 24, 127, sigY + 24);
        doc.line(150, sigY + 24, 194, sigY + 24);

        doc.setFont('helvetica', 'bold');
        doc.text(record.cs_penyerah || '( ........................ )', 38, sigY + 29, { align: 'center' });
        doc.text(record.cs_penerima || '( ........................ )', 105, sigY + 29, { align: 'center' });
        doc.text('( ........................ )', 172, sigY + 29, { align: 'center' });

        const safeNo = (record.no_berita_acara && record.no_berita_acara !== 'DRAFT' ? record.no_berita_acara : `DRAFT-${record.tanggal}`).replace(/[^A-Za-z0-9_-]/g, '');
        doc.save(`Serah-Terima-Setoran-Shift_${safeNo}.pdf`);
        notify('PDF Berita Acara berhasil diunduh.', 'success');
    }

    function renderSummaryKpis(summary) {
        const s = summary || {};
        const elTotal = document.getElementById('shKpiTotalRecords');
        const elFisik = document.getElementById('shKpiTotalFisik');
        const elKlop = document.getElementById('shKpiKlop');
        const elSelisihSub = document.getElementById('shKpiSelisihSub');
        const elConfirmed = document.getElementById('shKpiConfirmed');
        const elPendingSub = document.getElementById('shKpiPendingSub');

        if (elTotal) elTotal.textContent = fmtInt(s.total_records || 0);
        if (elFisik) elFisik.textContent = fmtRp(s.total_fisik || 0);
        if (elKlop) elKlop.textContent = `${fmtInt(s.total_klop || 0)} Klop`;
        if (elSelisihSub) elSelisihSub.textContent = `${fmtInt(s.total_selisih || 0)} ada selisih`;
        if (elConfirmed) elConfirmed.textContent = `${fmtInt(s.total_confirmed || 0)} Diterima`;
        if (elPendingSub) elPendingSub.textContent = `${fmtInt(s.total_pending || 0)} menunggu konfirmasi`;
    }

    function populateCsDatalist(names) {
        const dl = document.getElementById('shCsNameList');
        if (!dl) return;
        const unique = Array.isArray(names) ? names : [];
        dl.innerHTML = unique.map((n) => `<option value="${esc(n)}"></option>`).join('');
    }

    function populatePenerimaSelect(users, selectedVal = null) {
        const sel = document.getElementById('shCsPenerima');
        if (!sel) return;
        const currentVal = selectedVal !== null ? String(selectedVal) : String(sel.value || '');
        const list = Array.isArray(users) ? users : [];

        const options = ['<option value="">-- Pilih Penerima (Admin / CS) --</option>'];
        let foundCurrent = false;

        list.forEach((u) => {
            const nama = String(u.nama_lengkap || '').trim();
            if (!nama) return;
            const roleLabel = u.role_label || (u.role === 'super_admin' ? 'Admin' : 'CS');
            const isSel = currentVal !== '' && nama.toLowerCase() === currentVal.toLowerCase();
            if (isSel) foundCurrent = true;
            options.push(`<option value="${esc(nama)}"${isSel ? ' selected' : ''}>${esc(nama)} (${esc(roleLabel)})</option>`);
        });

        if (currentVal !== '' && !foundCurrent) {
            options.push(`<option value="${esc(currentVal)}" selected>${esc(currentVal)}</option>`);
        }

        sel.innerHTML = options.join('');
    }

    function renderHistoryTable(items) {
        const tbody = document.getElementById('shHistoryBody');
        if (!tbody) return;

        if (!items || items.length === 0) {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">Belum ada data serah terima setoran shift pada periode ini.</td></tr>`;
            return;
        }

        tbody.innerHTML = items
            .map((item) => {
                const diffMeta = getDiffMeta(item.selisih);
                const isConfirmed = item.status_konfirmasi === 'confirmed';
                return `
                    <tr>
                        <td>
                            <div class="sh-ba-code">${esc(item.no_berita_acara)}</div>
                            <div class="sh-ba-time">${esc(fmtDateShort(item.tanggal))} · ${esc(item.waktu_serah_terima)} WIB</div>
                        </td>
                        <td>
                            <div><strong>${esc(item.cs_penyerah)}</strong> &rarr; <strong>${esc(item.cs_penerima)}</strong></div>
                            ${item.catatan ? `<div class="sh-ba-time">${esc(item.catatan.slice(0, 70))}${item.catatan.length > 70 ? '...' : ''}</div>` : ''}
                        </td>
                        <td class="text-right"><strong>${fmtRp(item.total_fisik)}</strong></td>
                        <td class="text-right">${fmtRp(item.saldo_sistem)}</td>
                        <td class="text-right">
                            <span class="sh-status-badge ${diffMeta.cls}">${esc(fmtRpSigned(item.selisih))} · ${esc(diffMeta.label)}</span>
                        </td>
                        <td class="text-center">
                            <span class="sh-confirm-pill ${isConfirmed ? 'is-confirmed' : 'is-pending'}">
                                ${isConfirmed ? 'Diterima' : 'Menunggu'}
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="sh-table-actions">
                                <button type="button" class="btn btn-outline btn-sm" data-sh-action="detail" data-sh-id="${item.id}">Detail / WA</button>
                                <button type="button" class="btn btn-ghost btn-sm" data-sh-action="pdf" data-sh-id="${item.id}" title="Download PDF">PDF</button>
                                ${!isConfirmed ? `<button type="button" class="btn btn-primary btn-sm" data-sh-action="confirm" data-sh-id="${item.id}">Konfirmasi</button>` : ''}
                                <button type="button" class="btn btn-ghost btn-sm" data-sh-action="edit" data-sh-id="${item.id}">Edit</button>
                                <button type="button" class="btn btn-ghost btn-sm" data-sh-action="delete" data-sh-id="${item.id}" style="color:var(--rose);">Hapus</button>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join('');
    }

    function openDetailModal(item) {
        if (!item) return;
        shState.activeDetailItem = item;
        const modal = document.getElementById('shDetailModal');
        const sub = document.getElementById('shDetailModalSub');
        const body = document.getElementById('shDetailModalBody');
        const btnConfirm = document.getElementById('btnShDetailConfirm');
        if (!modal || !body) return;

        const diffMeta = getDiffMeta(item.selisih);
        const isConfirmed = item.status_konfirmasi === 'confirmed';
        if (sub) sub.textContent = `${item.no_berita_acara} · ${fmtDateFullID(item.tanggal)} (${item.waktu_serah_terima} WIB)`;

        body.innerHTML = `
            <div class="sh-detail-grid">
                <div class="sh-detail-item">
                    <span>CS Menyerahkan (Shift Pagi)</span>
                    <strong>${esc(item.cs_penyerah)}</strong>
                </div>
                <div class="sh-detail-item">
                    <span>CS Menerima (Shift Siang)</span>
                    <strong>${esc(item.cs_penerima)}</strong>
                </div>
                <div class="sh-detail-item">
                    <span>Total Fisik / Saldo Sistem (ERP)</span>
                    <strong>${fmtRp(item.total_fisik)} / ${fmtRp(item.saldo_sistem)}</strong>
                </div>
                <div class="sh-detail-item">
                    <span>Selisih &amp; Status</span>
                    <div style="margin-top:4px;display:flex;gap:6px;flex-wrap:wrap;">
                        <span class="sh-status-badge ${diffMeta.cls}">${esc(fmtRpSigned(item.selisih))} · ${esc(diffMeta.label)}</span>
                        <span class="sh-confirm-pill ${isConfirmed ? 'is-confirmed' : 'is-pending'}">${isConfirmed ? 'Diterima' : 'Menunggu'}</span>
                    </div>
                </div>
            </div>
            ${item.modal_kasir > 0 ? `<p style="margin:0 0 12px;font-size:13px;color:var(--text-secondary);">Modal Awal Kasir / Kembalian: <strong>${fmtRp(item.modal_kasir)}</strong></p>` : ''}
            ${item.catatan ? `<p style="margin:0 0 12px;font-size:13px;color:var(--text-secondary);"><strong>Catatan:</strong> ${esc(item.catatan)}</p>` : ''}
            <div class="sh-section-label" style="margin-top:6px;">Format Teks WhatsApp</div>
            <pre class="sh-wa-preview" style="max-height:240px;">${esc(buildWhatsAppText(item))}</pre>
        `;

        if (btnConfirm) {
            btnConfirm.classList.toggle('hidden', isConfirmed);
        }
        modal.classList.remove('hidden');
    }

    function closeDetailModal() {
        const modal = document.getElementById('shDetailModal');
        if (modal) modal.classList.add('hidden');
        shState.activeDetailItem = null;
    }

    async function loadShiftHandovers() {
        const params = new URLSearchParams({ action: 'list' });
        if (shState.filters.date_from) params.set('date_from', shState.filters.date_from);
        if (shState.filters.date_to) params.set('date_to', shState.filters.date_to);
        if (shState.filters.status && shState.filters.status !== 'ALL') params.set('status', shState.filters.status);
        if (shState.filters.search) params.set('search', shState.filters.search);

        try {
            const res = await shFetchJson(`${API_SHIFT_HANDOVER}?${params.toString()}`);
            shState.items = Array.isArray(res.items) ? res.items : [];
            shState.penerimaUsers = Array.isArray(res.penerima_users) ? res.penerima_users : [];
            renderSummaryKpis(res.summary);
            populateCsDatalist(res.cs_users);
            populatePenerimaSelect(shState.penerimaUsers);
            renderHistoryTable(shState.items);
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    async function handleFormSubmit(e) {
        e.preventDefault();
        const data = readFormData();

        if (!data.cs_penyerah) {
            notify('Nama CS yang menyerahkan (Shift Pagi) wajib diisi.', 'error');
            return;
        }
        if (!data.cs_penerima) {
            notify('Nama CS yang menerima (Shift Siang) wajib diisi.', 'error');
            return;
        }
        if (data.total_fisik <= 0 && data.saldo_sistem <= 0) {
            notify('Masukkan Total Uang Tunai yang diserahterimakan atau tarik Saldo Sistem dari ERP.', 'error');
            return;
        }

        const btn = document.getElementById('btnShSubmit');
        if (btn) btn.disabled = true;
        try {
            const res = await shFetchJson(`${API_SHIFT_HANDOVER}?action=save`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data),
            });
            notify(res.message || 'Berita acara berhasil disimpan.', 'success');
            resetForm(true, false);
            await loadShiftHandovers();
            if (res.data) {
                openDetailModal(res.data);
            }
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function handleConfirmItem(id) {
        try {
            const res = await shFetchJson(`${API_SHIFT_HANDOVER}?action=confirm`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id }),
            });
            notify(res.message || 'Setoran shift telah dikonfirmasi diterima.', 'success');
            closeDetailModal();
            await loadShiftHandovers();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    async function handleDeleteItem(id, noBa) {
        if (!window.confirm(`Hapus berita acara ${noBa || ''}? Tindakan ini tidak dapat dibatalkan.`)) {
            return;
        }
        try {
            const res = await shFetchJson(`${API_SHIFT_HANDOVER}?action=delete`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id }),
            });
            notify(res.message || 'Berita acara berhasil dihapus.', 'success');
            await loadShiftHandovers();
        } catch (err) {
            notify(err.message, 'error');
        }
    }

    function bindCurrencyFormatter(inputId) {
        const el = document.getElementById(inputId);
        if (!el) return;
        el.addEventListener('input', () => {
            const val = parseMoneyInput(el.value);
            el.value = val > 0 ? fmtInt(val) : '';
            recalcFormState();
        });
    }

    function initShiftHandoverModule() {
        if (shState.initialized) {
            loadShiftHandovers();
            fetchErpCashSaldo(document.getElementById('shTanggal')?.value || getNowDateIso(), false);
            return;
        }
        shState.initialized = true;

        const range = getMonthRangeIso();
        shState.filters.date_from = range.from;
        shState.filters.date_to = range.to;
        const fFrom = document.getElementById('shFilterFrom');
        const fTo = document.getElementById('shFilterTo');
        if (fFrom) fFrom.value = range.from;
        if (fTo) fTo.value = range.to;

        resetForm(true, true);

        bindCurrencyFormatter('shTotalFisik');
        bindCurrencyFormatter('shModalKasir');

        document.getElementById('shTanggal')?.addEventListener('change', (e) => {
            recalcFormState();
            fetchErpCashSaldo(e.target.value, false);
        });

        ['shWaktu', 'shCsPenyerah', 'shCsPenerima', 'shCatatan', 'shLangsungKonfirmasi'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', recalcFormState);
                el.addEventListener('change', recalcFormState);
            }
        });

        document.getElementById('btnShSyncErpCash')?.addEventListener('click', () => {
            fetchErpCashSaldo(document.getElementById('shTanggal')?.value || getNowDateIso(), true);
        });

        document.getElementById('btnShResetForm')?.addEventListener('click', () => resetForm(true, true));
        document.getElementById('btnShCancelEdit')?.addEventListener('click', () => resetForm(true, true));
        document.getElementById('shiftHandoverForm')?.addEventListener('submit', handleFormSubmit);

        const copyFromForm = () => copyTextToClipboard(buildWhatsAppText(readFormData()));
        const pdfFromForm = () => exportBeritaAcaraPdf(readFormData());

        document.getElementById('btnShCopyWaForm')?.addEventListener('click', copyFromForm);
        document.getElementById('btnShCopyWaSide')?.addEventListener('click', copyFromForm);
        document.getElementById('btnShDownloadPdfForm')?.addEventListener('click', pdfFromForm);
        document.getElementById('btnShDownloadPdfSide')?.addEventListener('click', pdfFromForm);

        // Filter riwayat
        const onFilterChange = () => {
            shState.filters.date_from = document.getElementById('shFilterFrom')?.value || '';
            shState.filters.date_to = document.getElementById('shFilterTo')?.value || '';
            shState.filters.status = document.getElementById('shFilterStatus')?.value || 'ALL';
            loadShiftHandovers();
        };
        ['shFilterFrom', 'shFilterTo', 'shFilterStatus'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', onFilterChange);
        });

        let searchTimer = null;
        document.getElementById('shFilterSearch')?.addEventListener('input', (e) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                shState.filters.search = e.target.value.trim();
                loadShiftHandovers();
            }, 260);
        });

        document.getElementById('btnShFilterReset')?.addEventListener('click', () => {
            const def = getMonthRangeIso();
            shState.filters = { date_from: def.from, date_to: def.to, status: 'ALL', search: '' };
            if (document.getElementById('shFilterFrom')) document.getElementById('shFilterFrom').value = def.from;
            if (document.getElementById('shFilterTo')) document.getElementById('shFilterTo').value = def.to;
            if (document.getElementById('shFilterStatus')) document.getElementById('shFilterStatus').value = 'ALL';
            if (document.getElementById('shFilterSearch')) document.getElementById('shFilterSearch').value = '';
            loadShiftHandovers();
        });

        // Delegasi aksi tabel riwayat
        document.getElementById('shHistoryBody')?.addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-sh-action]');
            if (!btn) return;
            const action = btn.getAttribute('data-sh-action');
            const id = parseInt(btn.getAttribute('data-sh-id') || '0', 10);
            const item = shState.items.find((x) => x.id === id);
            if (!item) return;

            if (action === 'detail') openDetailModal(item);
            else if (action === 'pdf') exportBeritaAcaraPdf(item);
            else if (action === 'confirm') handleConfirmItem(item.id);
            else if (action === 'edit') loadItemIntoForm(item);
            else if (action === 'delete') handleDeleteItem(item.id, item.no_berita_acara);
        });

        // Modal detail
        document.getElementById('btnCloseShDetailModal')?.addEventListener('click', closeDetailModal);
        document.getElementById('shDetailModal')?.addEventListener('click', (e) => {
            if (e.target.id === 'shDetailModal') closeDetailModal();
        });
        document.getElementById('btnShDetailCopyWa')?.addEventListener('click', () => {
            if (shState.activeDetailItem) copyTextToClipboard(buildWhatsAppText(shState.activeDetailItem));
        });
        document.getElementById('btnShDetailPdf')?.addEventListener('click', () => {
            if (shState.activeDetailItem) exportBeritaAcaraPdf(shState.activeDetailItem);
        });
        document.getElementById('btnShDetailConfirm')?.addEventListener('click', () => {
            if (shState.activeDetailItem) handleConfirmItem(shState.activeDetailItem.id);
        });

        loadShiftHandovers();
    }

    function setAdminShiftHandoverView(show) {
        const shView = document.getElementById('viewShiftHandover');
        if (!shView) return;

        const mainView = document.getElementById('viewMainDashboard');
        const agingView = document.getElementById('viewLaptopAging');
        const prView = document.getElementById('viewPreviewReports');
        const targetView = document.getElementById('viewTargetSales');
        const plView = document.getElementById('viewPriceList');
        const clView = document.getElementById('viewConvertionLeads');
        const grView = document.getElementById('viewRekapGoogleReview');
        const lsiView = document.getElementById('viewPenjualanLsi');
        const soaView = document.getElementById('viewReportSoa');
        const waCrmView = document.getElementById('viewWaCrm');
        const mainAct = document.getElementById('topbarMainActions');
        const agingAct = document.getElementById('topbarAgingActions');
        const plAct = document.getElementById('topbarPriceListActions');
        const titleEl = document.getElementById('mainPageTitle');
        const subEl = document.getElementById('activePeriodLabel');

        if (show) {
            if (!shState.adminActive && subEl && mainView && !mainView.classList.contains('hidden')) {
                shState.savedMainSubtitle = subEl.textContent;
            }
            shState.adminActive = true;
            [mainView, agingView, prView, targetView, plView, clView, grView, lsiView, soaView, waCrmView].forEach((el) => {
                if (el) el.classList.add('hidden');
            });
            [mainAct, agingAct, plAct].forEach((el) => {
                if (el) el.classList.add('hidden');
            });
            shView.classList.remove('hidden');
            if (titleEl) titleEl.textContent = 'Serah Terima Setoran Shift';
            if (subEl) {
                const branchLabel = (window.APP_CONFIG && window.APP_CONFIG.branch_label) || 'Cabang Kediri';
                subEl.textContent = `Monitoring & Berita Acara Serah Terima Setoran Shift · ${branchLabel}`;
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
            initShiftHandoverModule();
        } else if (shState.adminActive) {
            shState.adminActive = false;
            shView.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const shView = document.getElementById('viewShiftHandover');
        if (!shView || !shView.classList.contains('dashboard-view')) {
            return;
        }

        document.querySelectorAll('.sidebar-nav a.nav-item').forEach((link) => {
            link.addEventListener('click', (e) => {
                const sec = link.getAttribute('data-section');
                if (sec === 'shift-handover') {
                    e.preventDefault();
                    setAdminShiftHandoverView(true);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#shift-handover');
                    }
                } else if (
                    sec !== 'laptop-aging' &&
                    sec !== 'preview-report-sales' &&
                    sec !== 'penjualan-lsi' &&
                    sec !== 'target-sales' &&
                    sec !== 'price-list' &&
                    sec !== 'convertion-leads' &&
                    sec !== 'rekap-google-review' &&
                    sec !== 'report-soa' &&
                    sec !== 'wa-crm'
                ) {
                    const wasSh = shState.adminActive;
                    setAdminShiftHandoverView(false);
                    if (wasSh) {
                        const mainView = document.getElementById('viewMainDashboard');
                        const mainAct = document.getElementById('topbarMainActions');
                        const titleEl = document.getElementById('mainPageTitle');
                        const subEl = document.getElementById('activePeriodLabel');
                        if (mainView) mainView.classList.remove('hidden');
                        if (mainAct) mainAct.classList.remove('hidden');
                        if (titleEl) titleEl.textContent = 'Dashboard Penjualan';
                        if (subEl && shState.savedMainSubtitle) subEl.textContent = shState.savedMainSubtitle;

                        const href = link.getAttribute('href');
                        if (href && href.startsWith('#')) {
                            const target = document.querySelector(href);
                            if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 30);
                        }
                    }
                } else {
                    setAdminShiftHandoverView(false);
                }
            });
        });

        if (window.location.hash === '#shift-handover') {
            document.querySelectorAll('.sidebar-nav .nav-item').forEach((n) => n.classList.remove('active'));
            const navSh = document.getElementById('navShiftHandover');
            if (navSh) navSh.classList.add('active');
            setAdminShiftHandoverView(true);
        }
    });

    window.initShiftHandoverView = initShiftHandoverModule;
})();
