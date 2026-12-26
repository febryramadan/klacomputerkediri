# KLA Kediri — WA Mini-CRM (Chrome Extension Side Panel)

Chrome Extension Manifest V3 dengan **Side Panel** khusus untuk `https://web.whatsapp.com/*` yang terhubung langsung ke Dashboard Admin **CRM WhatsApp** pada sistem informasi KLA Computer Kediri.

## Fitur Utama
- **Hanya Aktif di `https://web.whatsapp.com/*`** (Side Panel otomatis nonaktif di situs lain).
- **Auto-Baca Chat Aktif**: membaca nama kontak, nomor WA (dari header & JID pesan), serta 5–10 pesan terakhir secara real-time saat CS berpindah chat.
- **Auto-Kategori Berbasis Kata Kunci**:
  - **Laptop**: `laptop, notebook, thinkpad, asus, lenovo, acer, hp, macbook, tab, pc aio, mini pc, budget, cicilan, kredit`
  - **Aksesoris**: `mouse, keyboard, charger, adaptor, tas, headset, kabel, flashdisk, cooling pad, printer, thermal, mousepad`
  - **PC Rakitan**: `pc, rakit, vga, monitor, casing, psu, motherboard`
  - **Lainnya / Servis**: jika tidak masuk kriteria di atas
- **Form Input Cepat Side Panel**: Nama & No. WA, Kategori, Status (`Chat Masuk`, `Pending`, `Follow-Up`, `Deal`, `Loss`), Prioritas & Jadwal Follow-Up, Dropdown Nama CS yang bisa dikustomisasi, Catatan Singkat, input dinamis **Item Terjual & Nominal (Rp)** saat `Deal`, serta dropdown **Alasan Batal** saat `Loss / Batal`.
- **Sinkronisasi Langsung ke Dashboard Admin (`index.php#wa-crm`)** melalui tombol **Simpan / Update Data** dan **Buka Dashboard Lengkap**.

## Cara Install (Load Unpacked di Google Chrome)
1. Buka `chrome://extensions` di Google Chrome.
2. Aktifkan **Developer mode** (pojok kanan atas).
3. Klik **Load unpacked**, lalu pilih folder `chrome-extension-wa-crm`.
4. Login sebagai **Super Admin** di Dashboard KLA Kediri → buka menu **CRM WhatsApp** → klik **Koneksi Extension** untuk menyalin **Server URL** dan **API Key**.
5. Buka `https://web.whatsapp.com`, klik ikon extension **KLA Kediri — WA Mini-CRM**, tekan ikon **⚙ (Pengaturan)**, tempel **Server URL** & **API Key**, lalu klik **Simpan & Tes**.
