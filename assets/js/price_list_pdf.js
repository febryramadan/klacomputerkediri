/**
 * Shared Price List .PDF Generator (Client-Side via jsPDF + jsPDF-AutoTable)
 * Digunakan oleh Super Admin (opsi HD / H1 / H2) dan Sales (khusus H1 / H2).
 */

(function () {
    'use strict';

    function fmtIDR(val) {
        const n = Math.round(Number(val) || 0);
        if (n <= 0) return '-';
        return 'Rp ' + n.toLocaleString('id-ID');
    }

    function fmtPriceCell(price, strike) {
        const p = Math.round(Number(price) || 0);
        if (p <= 0) return '-';
        const main = fmtIDR(p);
        const s = Math.round(Number(strike) || 0);
        if (s > p) {
            return `${main}\n(Normal: ${fmtIDR(s)})`;
        }
        return main;
    }

    function fmtDateNowID() {
        const now = new Date();
        const months = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        const hh = String(now.getHours()).padStart(2, '0');
        const mm = String(now.getMinutes()).padStart(2, '0');
        return `${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()} · ${hh}:${mm} WIB`;
    }

    function getIsoDateToday() {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    }

    /**
     * Membuat dan mengunduh file .PDF Price List.
     *
     * @param {Object} opts
     * @param {Array}  opts.items         Daftar produk hasil query api/price_list.php
     * @param {Array}  opts.tiers         Array subset dari ['hd', 'h1', 'h2']
     * @param {Object} opts.branchConfig  window.APP_CONFIG
     * @param {string} opts.filterLabel   Ringkasan filter aktif
     * @param {boolean} opts.isSuperAdmin Hak akses Super Admin (hanya super_admin boleh cetak HD)
     */
    window.generatePriceListPdf = function generatePriceListPdf(opts) {
        const jsPDFCtor = window.jspdf && window.jspdf.jsPDF;
        if (typeof jsPDFCtor !== 'function') {
            throw new Error('Library PDF (jsPDF) belum termuat. Periksa koneksi internet lalu muat ulang halaman.');
        }

        const allowHd = Boolean(opts?.allowHd || opts?.isSuperAdmin);
        const allowed = allowHd ? ['hd', 'h1', 'h2'] : ['h1', 'h2'];
        const tiers = (Array.isArray(opts?.tiers) ? opts.tiers : [])
            .map((t) => String(t).toLowerCase())
            .filter((t, idx, arr) => allowed.includes(t) && arr.indexOf(t) === idx);

        if (tiers.length === 0) {
            throw new Error('Pilih minimal satu tier harga terlebih dahulu.');
        }

        const items = Array.isArray(opts?.items) ? opts.items : [];
        if (items.length === 0) {
            throw new Error('Tidak ada data Price List untuk diunduh sesuai filter saat ini.');
        }

        const cfg = opts?.branchConfig || window.APP_CONFIG || {};
        const branchName = cfg.branch_name || 'Kediri';
        const branchLabel = cfg.branch_label || ('Cabang ' + branchName);
        const fullName = cfg.full_name || ('KLA Computer ' + branchName);
        const systemTitle = cfg.system_title || ('Sistem Informasi Store ' + fullName);
        const filterLabel = (opts?.filterLabel || 'Semua Produk').trim();

        const doc = new jsPDFCtor({
            orientation: 'landscape',
            unit: 'mm',
            format: 'a4',
        });

        const pageWidth = doc.internal.pageSize.getWidth();
        const pageHeight = doc.internal.pageSize.getHeight();
        const marginX = 11;

        // Header Banner Ungu KLA
        doc.setFillColor(59, 7, 100);
        doc.roundedRect(marginX, 9, pageWidth - marginX * 2, 22, 3, 3, 'F');

        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(14);
        doc.text(`PRICE LIST — ${branchLabel.toUpperCase()}`, marginX + 5, 17.5);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(233, 213, 255);
        doc.text(`${fullName}  ·  Dicetak: ${fmtDateNowID()}`, marginX + 5, 23.2);
        doc.text(`Filter: ${filterLabel}`, marginX + 5, 28);

        // Info Tier & Jumlah Item di kanan banner
        const tierUpper = tiers.map((t) => t.toUpperCase()).join(' / ');
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10);
        doc.setTextColor(254, 240, 138);
        doc.text(`Tier Harga: ${tierUpper}`, pageWidth - marginX - 5, 17.5, { align: 'right' });

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(255, 255, 255);
        doc.text(`Total ${items.length.toLocaleString('id-ID')} Produk`, pageWidth - marginX - 5, 23.5, { align: 'right' });

        // Susun kolom dinamis sesuai tier terpilih
        const headRow = ['#', 'Kategori', 'Brand', 'Nama Barang & Spesifikasi', 'Stok'];
        if (tiers.includes('hd')) headRow.push('HD');
        if (tiers.includes('h1')) headRow.push('H1');
        if (tiers.includes('h2')) headRow.push('H2');

        const agingRowFlags = [];
        const bodyRows = items.map((r, idx) => {
            const isAging = Boolean(r.is_aging);
            agingRowFlags.push(isAging);

            let nameBlock = String(r.nama_barang || '-');
            if (r.jenis) {
                nameBlock += ` [${r.jenis}]`;
            }
            if (isAging) {
                const days = Number(r.aging_max_days || 0);
                nameBlock += days > 0 ? `  [AGING · ${days} hr]` : '  [AGING]';
            }
            if (r.spesifikasi) {
                nameBlock += `\n${r.spesifikasi}`;
            }

            const row = [
                String(idx + 1),
                String(r.kategori || '-'),
                String(r.brand || '-'),
                nameBlock,
                String(Number(r.stok || 0)),
            ];
            if (tiers.includes('hd')) row.push(fmtPriceCell(r.harga_hd, r.harga_hd_coret));
            if (tiers.includes('h1')) row.push(fmtPriceCell(r.harga_h1, r.harga_h1_coret));
            if (tiers.includes('h2')) row.push(fmtPriceCell(r.harga_h2, r.harga_h2_coret));
            return row;
        });

        const priceColWidth = tiers.length === 3 ? 31 : tiers.length === 2 ? 35 : 40;
        const columnStyles = {
            0: { cellWidth: 9, halign: 'center' },
            1: { cellWidth: 28 },
            2: { cellWidth: 22 },
            3: { cellWidth: 'auto' },
            4: { cellWidth: 12, halign: 'center' },
        };
        let colIdx = 5;
        tiers.forEach(() => {
            columnStyles[colIdx] = { cellWidth: priceColWidth, halign: 'right', fontStyle: 'bold' };
            colIdx++;
        });

        doc.autoTable({
            startY: 34,
            margin: { left: marginX, right: marginX, bottom: 13 },
            head: [headRow],
            body: bodyRows,
            theme: 'grid',
            styles: {
                font: 'helvetica',
                fontSize: 7.5,
                cellPadding: 2.2,
                textColor: [30, 22, 51],
                lineColor: [226, 212, 245],
                lineWidth: 0.2,
                valign: 'middle',
                overflow: 'linebreak',
            },
            headStyles: {
                fillColor: [88, 28, 135],
                textColor: [255, 255, 255],
                fontStyle: 'bold',
                fontSize: 8,
                halign: 'left',
            },
            alternateRowStyles: {
                fillColor: [250, 247, 255],
            },
            columnStyles,
            didParseCell: (hookData) => {
                if (hookData.section === 'head' && hookData.column.index >= 5) {
                    hookData.cell.styles.halign = 'right';
                }
                if (hookData.section === 'head' && (hookData.column.index === 0 || hookData.column.index === 4)) {
                    hookData.cell.styles.halign = 'center';
                }
                if (hookData.section === 'body' && agingRowFlags[hookData.row.index]) {
                    hookData.cell.styles.fillColor = [255, 251, 235];
                }
            },
            didDrawPage: () => {
                const pageNum = doc.internal.getCurrentPageInfo().pageNumber;
                doc.setFont('helvetica', 'normal');
                doc.setFontSize(7.5);
                doc.setTextColor(115, 102, 138);
                doc.text(
                    `${systemTitle}  ·  Stock dan harga dapat berubah sewaktu-waktu`,
                    marginX,
                    pageHeight - 6
                );
                doc.text(`Halaman ${pageNum}`, pageWidth - marginX, pageHeight - 6, { align: 'right' });
            },
        });

        // Perbarui total halaman pada footer ("Halaman X dari Y")
        const totalPages = doc.getNumberOfPages();
        for (let p = 1; p <= totalPages; p++) {
            doc.setPage(p);
            doc.setFillColor(255, 255, 255);
            doc.rect(pageWidth - marginX - 30, pageHeight - 10, 31, 6, 'F');
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(7.5);
            doc.setTextColor(115, 102, 138);
            doc.text(`Halaman ${p} dari ${totalPages}`, pageWidth - marginX, pageHeight - 6, { align: 'right' });
        }

        const safeBranch = branchName.replace(/[^A-Za-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'KLA';
        const tierSlug = tiers.map((t) => t.toUpperCase()).join('-');
        const filename = `Price-List-${safeBranch}-${tierSlug}-${getIsoDateToday()}.pdf`;
        doc.save(filename);
        return filename;
    };
})();
