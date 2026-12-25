/**
 * Modul Serah Terima Setoran Shift — Portal CS KLA Computer Kediri
 * Mengelola kalkulator pecahan uang tunai, rekonsiliasi saldo Shift Pagi -> Shift Siang,
 * penyimpanan berita acara, pratinjau/salin WhatsApp, dan ekspor PDF Berita Acara.
 */

(function () {
    const API_SHIFT_HANDOVER = 'api/shift_handover.php';

    const SH_DENOMS = [
        { key: 'k100000', nominal: 100000, label: 'Rp 100.000', jenis: 'kertas' },
        { key: 'k50000',  nominal: 50000,  label: 'Rp 50.000',  jenis: 'kertas' },
        { key: 'k20000',  nominal: 20000,  label: 'Rp 20.000',  jenis: 'kertas' },
        { key: 'k10000',  nominal: 10000,  label: 'Rp 10.000',  jenis: 'kertas' },
        { key: 'k5000',   nominal: 5000,   label: 'Rp 5.000',   jenis: 'kertas' },
        { key: 'k2000',   nominal: 2000,   label: 'Rp 2.000',   jenis: 'kertas' },
        { key: 'k1000',   nominal: 1000,   label: 'Rp 1.000',   jenis: 'kertas' },
        { key: 'c1000',   nominal: 1000,   label: 'Rp 1.000 (Koin)', jenis: 'koin' },
        { key: 'c500',    nominal: 500,    label: 'Rp 500',     jenis: 'koin' },
        { key: 'c200',    nominal: 200,    label: 'Rp 200',     jenis: 'koin' },
        { key: 'c100',    nominal: 100,    label: 'Rp 100',     jenis: 'koin' },
    ];

    const shState = {
        initialized: false,
        items: [],
        activeDetailItem: null,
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

    function renderDenomTables() {
        const kertasBody = document.getElementById('shDenomKertasBody');
        const koinBody = document.getElementById('shDenomKoinBody');
        if (!kertasBody || !koinBody) return;

        const buildRows = (jenis) =>
            SH_DENOMS.filter((d) => d.jenis === jenis)
                .map(
                    (d) => `
                    <tr>
                        <td class="sh-denom-label">${esc(d.label)}</td>
                        <td class="text-center">
                            <input
                                type="number"
                                min="0"
                                step="1"
                                inputmode="numeric"
                                class="sh-denom-qty"
                                data-denom-key="${d.key}"
                                data-denom-nominal="${d.nominal}"
                                value="0"
                                aria-label="Jumlah ${esc(d.label)}"
                            >
                        </td>
                        <td class="text-right sh-denom-sub" id="shSub_${d.key}">Rp 0</td>
                    </tr>`
                )
                .join('');

        kertasBody.innerHTML = buildRows('kertas');
        koinBody.innerHTML = buildRows('koin');

        document.querySelectorAll('.sh-denom-qty').forEach((input) => {
            input.addEventListener('focus', () => {
                if (input.value === '0') input.select();
            });
            input.addEventListener('input', () => {
                const raw = parseInt(input.value, 10);
                if (Number.isNaN(raw) || raw < 0) {
                    input.value = '';
                }
                recalcFormState();
            });
            input.addEventListener('blur', () => {
                const raw = parseInt(input.value, 10);
                input.value = Number.isNaN(raw) || raw < 0 ? '0' : String(raw);
                recalcFormState();
            });
        });
    }

    function readFormData() {
        const pecahan = {};
        let totalFisik = 0;

        SH_DENOMS.forEach((d) => {
            const inp = document.querySelector(`.sh-denom-qty[data-denom-key="${d.key}"]`);
            const qty = Math.max(0, parseInt(inp?.value || '0', 10) || 0);
            pecahan[d.key] = qty;
            totalFisik += qty * d.nominal;
        });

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
            pecahan,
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
        lines.push('*Rincian Uang Tunai Fisik:*');

        const activeDenoms = SH_DENOMS.filter((d) => (Number(record.pecahan?.[d.key]) || 0) > 0);
        if (activeDenoms.length === 0) {
            lines.push('- (Belum ada pecahan diinput)');
        } else {
            activeDenoms.forEach((d) => {
                const qty = Number(record.pecahan[d.key]) || 0;
                const unit = d.jenis === 'kertas' ? 'lbr' : 'kpg';
                lines.push(`- ${d.label} x ${fmtInt(qty)} ${unit} = ${fmtRp(qty * d.nominal)}`);
            });
        }

        lines.push('');
        lines.push('*Rekonsiliasi Setoran:*');
        lines.push(`Total Fisik Tunai : *${fmtRp(record.total_fisik)}*`);
        lines.push(`Saldo Sistem/Nota : ${fmtRp(record.saldo_sistem)}`);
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

        SH_DENOMS.forEach((d) => {
            const qty = data.pecahan[d.key] || 0;
            const sub = qty * d.nominal;
            const subEl = document.getElementById(`shSub_${d.key}`);
            if (subEl) {
                subEl.textContent = fmtRp(sub);
                subEl.classList.toggle('has-val', sub > 0);
            }
        });

        const liveTotalEl = document.getElementById('shLiveTotalFisik');
        if (liveTotalEl) liveTotalEl.textContent = fmtRp(data.total_fisik);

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

    function resetForm(keepUser = true) {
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
        const saldoEl = document.getElementById('shSaldoSistem');
        const modalEl = document.getElementById('shModalKasir');
        const catatanEl = document.getElementById('shCatatan');
        const confirmChk = document.getElementById('shLangsungKonfirmasi');

        if (tglEl) tglEl.value = getNowDateIso();
        if (waktuEl) waktuEl.value = getNowTimeHm();
        if (penyerahEl && keepUser) {
            penyerahEl.value = (window.CURRENT_USER && window.CURRENT_USER.nama_lengkap) || '';
        }
        if (penerimaEl) penerimaEl.value = '';
        if (saldoEl) saldoEl.value = '';
        if (modalEl) modalEl.value = '';
        if (catatanEl) catatanEl.value = '';
        if (confirmChk) confirmChk.checked = true;

        document.querySelectorAll('.sh-denom-qty').forEach((inp) => {
            inp.value = '0';
        });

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
        document.getElementById('shCsPenerima').value = item.cs_penerima || '';
        document.getElementById('shSaldoSistem').value = item.saldo_sistem > 0 ? fmtInt(item.saldo_sistem) : '';
        document.getElementById('shModalKasir').value = item.modal_kasir > 0 ? fmtInt(item.modal_kasir) : '';
        document.getElementById('shCatatan').value = item.catatan || '';
        document.getElementById('shLangsungKonfirmasi').checked = item.status_konfirmasi === 'confirmed';

        SH_DENOMS.forEach((d) => {
            const inp = document.querySelector(`.sh-denom-qty[data-denom-key="${d.key}"]`);
            if (inp) inp.value = String(Number(item.pecahan?.[d.key]) || 0);
        });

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
        let y = 36;
        const metaRows = [
            ['Tanggal', fmtDateFullID(record.tanggal), 'Jam Serah Terima', `${record.waktu_serah_terima || '-'} WIB`],
            ['CS Menyerahkan (Pagi)', record.cs_penyerah || '-', 'CS Menerima (Siang)', record.cs_penerima || '-'],
            ['Status Konfirmasi', record.status_konfirmasi === 'confirmed' ? 'Diterima & Sesuai' : 'Menunggu Konfirmasi', 'Status Saldo', diffMeta.label],
        ];
        doc.autoTable({
            startY: y,
            body: metaRows,
            theme: 'grid',
            styles: { fontSize: 9, cellPadding: 2.8, textColor: [30, 22, 51] },
            columnStyles: {
                0: { fontStyle: 'bold', fillColor: [245, 240, 255], cellWidth: 42 },
                1: { cellWidth: 50 },
                2: { fontStyle: 'bold', fillColor: [245, 240, 255], cellWidth: 40 },
                3: { cellWidth: 50 },
            },
            margin: { left: 14, right: 14 },
        });

        y = doc.lastAutoTable.finalY + 7;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10.5);
        doc.text('1. Rincian Fisik Uang Tunai', 14, y);

        const denomRows = SH_DENOMS.map((d) => {
            const qty = Number(record.pecahan?.[d.key]) || 0;
            const unit = d.jenis === 'kertas' ? 'Lembar' : 'Keping';
            return [d.label, d.jenis === 'kertas' ? 'Uang Kertas' : 'Uang Logam', `${fmtInt(qty)} ${unit}`, fmtRp(qty * d.nominal)];
        });

        doc.autoTable({
            startY: y + 3,
            head: [['Pecahan', 'Jenis', 'Jumlah', 'Subtotal']],
            body: denomRows,
            foot: [['', '', 'TOTAL FISIK TUNAI', fmtRp(record.total_fisik)]],
            theme: 'striped',
            headStyles: { fillColor: [107, 33, 168], textColor: 255, fontStyle: 'bold', fontSize: 9 },
            footStyles: { fillColor: [54, 9, 93], textColor: 255, fontStyle: 'bold', fontSize: 9.5 },
            styles: { fontSize: 8.8, cellPadding: 2.4 },
            columnStyles: {
                2: { halign: 'right' },
                3: { halign: 'right', fontStyle: 'bold' },
            },
            margin: { left: 14, right: 14 },
        });

        y = doc.lastAutoTable.finalY + 7;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10.5);
        doc.text('2. Rekonsiliasi & Catatan', 14, y);

        const reconBody = [
            ['Total Fisik Uang Tunai Dihitung', fmtRp(record.total_fisik)],
            ['Saldo Sistem / Nota Tunai Shift Pagi', fmtRp(record.saldo_sistem)],
            ['Selisih (Fisik - Saldo Sistem)', `${fmtRpSigned(record.selisih)} (${diffMeta.label})`],
        ];
        if ((Number(record.modal_kasir) || 0) > 0) {
            reconBody.push(['Modal Awal Kasir / Uang Kembalian (Terpisah)', fmtRp(record.modal_kasir)]);
        }
        reconBody.push(['Catatan / Keterangan', record.catatan || '-']);

        doc.autoTable({
            startY: y + 3,
            body: reconBody,
            theme: 'grid',
            styles: { fontSize: 9, cellPadding: 2.8 },
            columnStyles: {
                0: { fontStyle: 'bold', fillColor: [248, 244, 255], cellWidth: 78 },
                1: { halign: 'left' },
            },
            margin: { left: 14, right: 14 },
        });

        // Signature block
        let sigY = doc.lastAutoTable.finalY + 14;
        if (sigY > 250) {
            doc.addPage();
            sigY = 24;
        }
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.text('Yang Menyerahkan (CS Shift Pagi)', 38, sigY, { align: 'center' });
        doc.text('Yang Menerima (CS Shift Siang)', 105, sigY, { align: 'center' });
        doc.text('Mengetahui (Store Manager)', 172, sigY, { align: 'center' });

        doc.line(16, sigY + 22, 60, sigY + 22);
        doc.line(83, sigY + 22, 127, sigY + 22);
        doc.line(150, sigY + 22, 194, sigY + 22);

        doc.setFont('helvetica', 'bold');
        doc.text(record.cs_penyerah || '( ........................ )', 38, sigY + 27, { align: 'center' });
        doc.text(record.cs_penerima || '( ........................ )', 105, sigY + 27, { align: 'center' });
        doc.text('( ........................ )', 172, sigY + 27, { align: 'center' });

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

        const activeDenoms = SH_DENOMS.filter((d) => (Number(item.pecahan?.[d.key]) || 0) > 0);
        const denomRowsHtml =
            activeDenoms.length > 0
                ? activeDenoms
                      .map((d) => {
                          const qty = Number(item.pecahan[d.key]) || 0;
                          return `<tr>
                              <td>${esc(d.label)}</td>
                              <td class="text-center">${fmtInt(qty)} ${d.jenis === 'kertas' ? 'lbr' : 'kpg'}</td>
                              <td class="text-right"><strong>${fmtRp(qty * d.nominal)}</strong></td>
                          </tr>`;
                      })
                      .join('')
                : `<tr><td colspan="3" class="empty-cell">Tidak ada rincian pecahan tercatat.</td></tr>`;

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
                    <span>Total Fisik / Saldo Sistem</span>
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
            <div class="table-responsive" style="margin-bottom:14px;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Pecahan</th>
                            <th class="text-center">Jumlah</th>
                            <th class="text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>${denomRowsHtml}</tbody>
                </table>
            </div>
            <div class="sh-section-label" style="margin-top:6px;">Format Teks WhatsApp</div>
            <pre class="sh-wa-preview" style="max-height:220px;">${esc(buildWhatsAppText(item))}</pre>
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
            renderSummaryKpis(res.summary);
            populateCsDatalist(res.cs_users);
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
            notify('Masukkan minimal satu pecahan uang tunai atau nominal saldo sistem.', 'error');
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
            resetForm(true);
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
            return;
        }
        shState.initialized = true;

        renderDenomTables();

        const range = getMonthRangeIso();
        shState.filters.date_from = range.from;
        shState.filters.date_to = range.to;
        const fFrom = document.getElementById('shFilterFrom');
        const fTo = document.getElementById('shFilterTo');
        if (fFrom) fFrom.value = range.from;
        if (fTo) fTo.value = range.to;

        resetForm(true);

        bindCurrencyFormatter('shSaldoSistem');
        bindCurrencyFormatter('shModalKasir');

        ['shTanggal', 'shWaktu', 'shCsPenyerah', 'shCsPenerima', 'shCatatan', 'shLangsungKonfirmasi'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', recalcFormState);
                el.addEventListener('change', recalcFormState);
            }
        });

        document.getElementById('btnShClearDenom')?.addEventListener('click', () => {
            document.querySelectorAll('.sh-denom-qty').forEach((inp) => {
                inp.value = '0';
            });
            recalcFormState();
        });

        document.getElementById('btnShResetForm')?.addEventListener('click', () => resetForm(true));
        document.getElementById('btnShCancelEdit')?.addEventListener('click', () => resetForm(true));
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

    window.initShiftHandoverView = initShiftHandoverModule;
})();
