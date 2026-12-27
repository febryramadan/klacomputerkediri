/**
 * Side Panel Controller — KLA Kediri WA Mini-CRM
 * - Auto-Kategori berbasis kata kunci dari 5-10 pesan terakhir
 * - Smart Auto-Fill otomatis: Status, Prioritas, Jadwal Follow-Up, Catatan Singkat,
 *   Item Terjual & Nominal (saat Deal), serta Alasan Batal (saat Loss)
 * - Sinkron otomatis dengan chat aktif di web.whatsapp.com
 * - Lookup & Simpan/Update ke Backend Dashboard Admin (`api/wa_crm.php`)
 */

(() => {
  const $ = (id) => document.getElementById(id);

  // Aturan Auto-Kategori sesuai spesifikasi Store Kediri
  // "pc aio" & "mini pc" dicek di kategori Laptop sebelum keyword "pc" di PC Rakitan
  const KEYWORD_RULES = [
    {
      category: 'Laptop',
      keywords: [
        'laptop', 'notebook', 'thinkpad', 'asus', 'lenovo', 'acer', 'hp',
        'macbook', 'tab', 'pc aio', 'mini pc', 'budget', 'cicilan', 'kredit',
      ],
    },
    {
      category: 'Aksesoris',
      keywords: [
        'mouse', 'keyboard', 'charger', 'adaptor', 'tas', 'headset', 'kabel',
        'flashdisk', 'cooling pad', 'printer', 'thermal', 'mousepad',
      ],
    },
    {
      category: 'PC Rakitan',
      keywords: ['pc', 'rakit', 'vga', 'monitor', 'casing', 'psu', 'motherboard'],
    },
  ];

  // Kamus kata kunci untuk Smart Auto-Fill Status, Alasan Batal, Urgensi & Keperluan
  const DEAL_KEYWORDS = [
    'sudah transfer', 'udah transfer', 'sudah tf', 'udah tf', 'bukti transfer', 'bukti tf',
    'fix ambil', 'jadi ambil', 'saya ambil', 'aku ambil', 'bungkus', 'deal', 'lunas',
    'otw toko', 'meluncur', 'siap diambil', 'checkout', 'nota', 'faktur', 'terima kasih sudah belanja',
  ];

  const LOSS_RULES = [
    { reason: 'Stok Kosong', keywords: ['stok kosong', 'stock kosong', 'barang kosong', 'habis', 'sold out', 'kosong kak', 'belum ready'] },
    { reason: 'Harga/Budget', keywords: ['kemahalan', 'terlalu mahal', 'over budget', 'budget kurang', 'gak masuk budget', 'ga masuk budget', 'cari lebih murah'] },
    { reason: 'Cari Merek Lain', keywords: ['sudah beli di', 'udah beli di', 'beli tempat lain', 'pilih merek lain', 'merk lain', 'pindah merek'] },
    { reason: 'No Respon', keywords: ['tidak jadi', 'gak jadi', 'ga jadi', 'batal', 'cancel', 'gajadi', 'gakjadi'] },
  ];

  const FOLLOWUP_KEYWORDS = [
    'besok', 'lusa', 'nanti', 'minggu depan', 'gajian', 'awal bulan', 'akhir bulan',
    'kabari', 'kabar-kabar', 'info lagi', 'tanya dulu', 'runding', 'diskusi',
    'pikir-pikir', 'pikir dulu', 'cek stok dulu', 'tunggu konfirmasi', 'ke toko nanti', 'rencana ke toko',
  ];

  const URGENT_KEYWORDS = [
    'urgent', 'hari ini', 'sekarang', 'buru-buru', 'cepat', 'segera', 'besok pagi', 'siap transfer', 'fix',
  ];

  const USAGE_KEYWORDS = [
    'kuliah', 'sekolah', 'kerja', 'kantor', 'desain', 'editing', 'gaming', 'game',
    'coding', 'programming', 'skripsi', 'online', 'anak', 'mahasiswa', 'guru', 'bisnis',
  ];

  const DEFAULT_CS_LIST = ['Admin Kediri', 'CS Shift Pagi', 'CS Shift Siang'];

  const state = {
    serverUrl: 'http://localhost/klacomputer-kediri',
    apiKey: '',
    customCsList: [],
    serverCsList: [],
    lastSelectedCs: '',
    activeChat: { active: false, nama: '', no_wa: '', messages: [] },
    autoCategory: 'Lainnya / Servis',
    matchedKeywords: [],
    currentChatSignature: '',
    currentRecordExists: false,
    userDirty: false,
    lastMsgCount: 0,
  };

  let toastTimer = null;
  function showToast(msg, type = 'ok') {
    const el = $('toastBox');
    if (!el) return;
    el.textContent = msg;
    el.className = `sp-toast ${type === 'err' ? 'is-err' : 'is-ok'}`;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.add('hidden'), 3200);
  }

  function escapeRegex(s) {
    return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  function detectAutoCategory(messages, contactName = '') {
    const combined = [
      String(contactName || ''),
      ...(messages || []).map((m) => String(m.text || '')),
    ]
      .join(' ')
      .toLowerCase();

    if (!combined.trim()) {
      return { category: 'Lainnya / Servis', matched: [] };
    }

    const scores = {};
    const matchedByCat = {};
    let textForPc = combined;

    for (const rule of KEYWORD_RULES) {
      scores[rule.category] = 0;
      matchedByCat[rule.category] = [];
      const targetText = rule.category === 'PC Rakitan' ? textForPc : combined;

      for (const kw of rule.keywords) {
        const rx = new RegExp(`(?:^|[^a-z0-9])${escapeRegex(kw)}(?:$|[^a-z0-9])`, 'i');
        if (rx.test(targetText)) {
          scores[rule.category] += 1;
          matchedByCat[rule.category].push(kw);
          if (kw === 'pc aio' || kw === 'mini pc') {
            textForPc = textForPc.replace(new RegExp(escapeRegex(kw), 'gi'), ' ');
          }
        }
      }
    }

    let bestCat = 'Lainnya / Servis';
    let bestScore = 0;
    for (const rule of KEYWORD_RULES) {
      if (scores[rule.category] > bestScore) {
        bestScore = scores[rule.category];
        bestCat = rule.category;
      }
    }

    return {
      category: bestCat,
      matched: bestScore > 0 ? matchedByCat[bestCat] : [],
    };
  }

  function extractNominalFromText(text) {
    const src = String(text || '');
    // Format "Rp 6.500.000" atau "6.500.000"
    const fullMatches = [...src.matchAll(/(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3}){1,3})(?!\d)/gi)];
    if (fullMatches.length > 0) {
      const nums = fullMatches
        .map((m) => parseInt(m[1].replace(/\./g, ''), 10))
        .filter((n) => n >= 50000 && n <= 200000000);
      if (nums.length > 0) return nums[nums.length - 1];
    }

    // Format "6,5jt" / "6.5 jt" / "6jt" / "6 juta"
    const jtMatches = [...src.matchAll(/(\d+(?:[.,]\d{1,2})?)\s*(?:jt|juta)\b/gi)];
    if (jtMatches.length > 0) {
      const val = parseFloat(jtMatches[jtMatches.length - 1][1].replace(',', '.'));
      if (!Number.isNaN(val) && val > 0 && val <= 200) return Math.round(val * 1000000);
    }

    // Format "750rb" / "750k" / "750 ribu"
    const rbMatches = [...src.matchAll(/(\d+(?:[.,]\d{1,2})?)\s*(?:rb|ribu|k)\b/gi)];
    if (rbMatches.length > 0) {
      const val = parseFloat(rbMatches[rbMatches.length - 1][1].replace(',', '.'));
      if (!Number.isNaN(val) && val >= 10 && val <= 50000) return Math.round(val * 1000);
    }

    return 0;
  }

  function extractItemHint(text, matchedKeywords) {
    const brandPatterns = [
      /\b(lenovo\s+[a-z0-9\-/ ]{3,28})/i,
      /\b(thinkpad\s+[a-z0-9\-/ ]{2,22})/i,
      /\b(asus\s+[a-z0-9\-/ ]{3,28})/i,
      /\b(acer\s+[a-z0-9\-/ ]{3,28})/i,
      /\b(hp\s+[a-z0-9\-/ ]{2,24})/i,
      /\b(macbook\s+[a-z0-9\-/ ]{2,22})/i,
      /\b(advan\s+[a-z0-9\-/ ]{3,24})/i,
      /\b(axioo\s+[a-z0-9\-/ ]{3,24})/i,
      /\b(msi\s+[a-z0-9\-/ ]{3,24})/i,
    ];
    for (const rx of brandPatterns) {
      const m = String(text || '').match(rx);
      if (m) {
        return m[1].replace(/[,.!?]+$/, '').trim().slice(0, 60);
      }
    }
    return matchedKeywords.length > 0 ? matchedKeywords.slice(0, 2).join(' ') : '';
  }

  function toDatetimeLocalValue(dateObj) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${dateObj.getFullYear()}-${pad(dateObj.getMonth() + 1)}-${pad(dateObj.getDate())}T${pad(dateObj.getHours())}:${pad(dateObj.getMinutes())}`;
  }

  function suggestFollowUpDate(combinedLower) {
    const dt = new Date();
    if (combinedLower.includes('lusa')) {
      dt.setDate(dt.getDate() + 2);
      dt.setHours(10, 0, 0, 0);
      return toDatetimeLocalValue(dt);
    }
    if (combinedLower.includes('minggu depan')) {
      dt.setDate(dt.getDate() + 7);
      dt.setHours(10, 0, 0, 0);
      return toDatetimeLocalValue(dt);
    }
    if (combinedLower.includes('gajian') || combinedLower.includes('awal bulan')) {
      dt.setDate(dt.getDate() + 3);
      dt.setHours(10, 0, 0, 0);
      return toDatetimeLocalValue(dt);
    }
    if (combinedLower.includes('nanti sore') || combinedLower.includes('sore ini')) {
      dt.setHours(15, 30, 0, 0);
      return toDatetimeLocalValue(dt);
    }
    if (combinedLower.includes('hari ini')) {
      dt.setHours(Math.min(20, dt.getHours() + 2), 0, 0, 0);
      return toDatetimeLocalValue(dt);
    }
    // Default besok jam 10:00
    dt.setDate(dt.getDate() + 1);
    dt.setHours(10, 0, 0, 0);
    return toDatetimeLocalValue(dt);
  }

  function analyzeConversation(messages, contactName = '') {
    // Gunakan hanya 2 pesan terakhir untuk auto-fill agar fokus pada konteks terbaru
    const msgs = Array.isArray(messages) ? messages.slice(-2) : [];
    const catResult = detectAutoCategory(msgs, contactName);
    const combinedText = msgs.map((m) => String(m.text || '')).join(' \n ');
    const combinedLower = combinedText.toLowerCase();
    const custMsgs = msgs.filter((m) => m.sender !== 'CS');
    const lastMsg = msgs.length > 0 ? msgs[msgs.length - 1] : null;
    const lastCustMsg = custMsgs.length > 0 ? custMsgs[custMsgs.length - 1] : null;

    // 1. Deteksi Status
    let status = 'Chat Masuk';
    let alasanBatal = '';

    if (DEAL_KEYWORDS.some((kw) => combinedLower.includes(kw))) {
      status = 'Deal';
    } else {
      for (const rule of LOSS_RULES) {
        if (rule.keywords.some((kw) => combinedLower.includes(kw))) {
          status = 'Loss';
          alasanBatal = rule.reason;
          break;
        }
      }
      if (status === 'Chat Masuk') {
        if (FOLLOWUP_KEYWORDS.some((kw) => combinedLower.includes(kw))) {
          status = 'Follow-Up';
        } else if (lastMsg && lastMsg.sender !== 'CS' && msgs.length >= 2) {
          status = 'Pending';
        }
      }
    }

    // 2. Prioritas & Jadwal Follow-Up
    const isUrgent = URGENT_KEYWORDS.some((kw) => combinedLower.includes(kw));
    const isHighTicket = catResult.category === 'Laptop' || catResult.category === 'PC Rakitan';
    const prioritas =
      status === 'Follow-Up'
        ? isUrgent || isHighTicket
        : status === 'Pending' && isHighTicket && isUrgent;
    const jadwal = status === 'Follow-Up' ? suggestFollowUpDate(combinedLower) : '';

    // 3. Nominal & Item
    const nominal = extractNominalFromText(combinedText);
    const itemHint = extractItemHint(combinedText, catResult.matched);

    // 4. Keperluan
    const usages = USAGE_KEYWORDS.filter((kw) => combinedLower.includes(kw));

    // 5. Ringkasan Catatan Singkat otomatis
    const noteParts = [];
    if (catResult.matched.length > 0) {
      noteParts.push(`Minat: ${catResult.matched.slice(0, 4).join(', ')}`);
    }
    if (nominal > 0) {
      noteParts.push(`Budget/Harga: Rp ${new Intl.NumberFormat('id-ID').format(nominal)}`);
    }
    if (usages.length > 0) {
      noteParts.push(`Keperluan: ${usages.slice(0, 3).join(', ')}`);
    }
    if (lastCustMsg && lastCustMsg.text) {
      const snippet = lastCustMsg.text.trim().slice(0, 110);
      noteParts.push(`Chat terakhir: "${snippet}${lastCustMsg.text.length > 110 ? '...' : ''}"`);
    }

    return {
      category: catResult.category,
      matched: catResult.matched,
      status,
      alasanBatal,
      prioritas,
      jadwal,
      nominal,
      itemHint,
      catatan: noteParts.join(' | '),
    };
  }

  function applySmartAutoFill(analysis, snapshot) {
    $('inpNama').value = snapshot.nama || $('inpNama').value;
    $('inpNoWa').value = snapshot.no_wa || $('inpNoWa').value;
    $('inpKategori').value = analysis.category;
    $('inpStatus').value = analysis.status;
    $('inpPrioritas').checked = Boolean(analysis.prioritas);
    $('inpJadwal').value = analysis.jadwal || '';
    $('inpCatatan').value = analysis.catatan || '';

    if (analysis.status === 'Deal') {
      $('inpItemTerjual').value = analysis.itemHint || '';
      $('inpNominal').value = analysis.nominal > 0 ? formatMoneyInput(analysis.nominal) : '';
      $('inpAlasanBatal').value = '';
    } else if (analysis.status === 'Loss') {
      $('inpAlasanBatal').value = analysis.alasanBatal || '';
      $('inpItemTerjual').value = '';
      $('inpNominal').value = '';
    } else {
      $('inpItemTerjual').value = '';
      $('inpNominal').value = '';
      $('inpAlasanBatal').value = '';
    }

    syncConditionalFields();
  }

  function formatMoneyInput(raw) {
    const digits = String(raw || '').replace(/[^\d]/g, '');
    if (!digits) return '';
    return new Intl.NumberFormat('id-ID').format(parseInt(digits, 10));
  }

  function parseMoney(raw) {
    const digits = String(raw || '').replace(/[^\d]/g, '');
    return digits ? parseInt(digits, 10) : 0;
  }

  function syncConditionalFields() {
    const status = $('inpStatus').value;
    $('dealSection').classList.toggle('hidden', status !== 'Deal');
    $('lossSection').classList.toggle('hidden', status !== 'Loss');
  }

  function renderCsDropdown(selectedVal = '') {
    const sel = $('inpNamaCs');
    const merged = new Map();
    [...state.serverCsList, ...state.customCsList, ...DEFAULT_CS_LIST].forEach((nm) => {
      const clean = String(nm || '').trim();
      if (!clean) return;
      const k = clean.toLowerCase();
      if (!merged.has(k)) merged.set(k, clean);
    });

    const target = selectedVal || state.lastSelectedCs || sel.value || '';
    const opts = ['<option value="">-- Pilih Nama CS --</option>'];
    let found = false;

    Array.from(merged.values()).forEach((name) => {
      const isSel = target && name.toLowerCase() === target.toLowerCase();
      if (isSel) found = true;
      opts.push(`<option value="${escapeHtml(name)}"${isSel ? ' selected' : ''}>${escapeHtml(name)}</option>`);
    });

    if (target && !found) {
      opts.push(`<option value="${escapeHtml(target)}" selected>${escapeHtml(target)}</option>`);
    }
    sel.innerHTML = opts.join('');
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function renderDetectedMessages(messages, autoCat, matched) {
    $('autoCatBadge').textContent = `Auto: ${autoCat}`;
    $('msgCountSummary').textContent = `Lihat pesan terakhir (${Math.min(messages.length, 2)} dari ${messages.length} pesan)`;

    const kwWrap = $('matchedKeywordsWrap');
    if (matched.length > 0) {
      kwWrap.innerHTML = matched.map((k) => `<span class="sp-kw-tag">#${escapeHtml(k)}</span>`).join('');
    } else {
      kwWrap.innerHTML = `<span class="sp-hint" style="margin:0;">Belum ada kata kunci spesifik terdeteksi.</span>`;
    }

    const box = $('lastMessagesBox');
    const previewMsgs = messages.slice(-2);
    if (previewMsgs.length === 0) {
      box.innerHTML = `<div class="sp-hint" style="margin:0;">Tidak ada pesan terbaca.</div>`;
    } else {
      box.innerHTML = previewMsgs
        .map(
          (m) => `
          <div class="sp-msg-item ${m.sender === 'CS' ? 'is-cs' : 'is-cust'}">
            <strong>${escapeHtml(m.sender)}:</strong> ${escapeHtml(m.text)}
          </div>`
        )
        .join('');
    }
  }

  function getApiBase() {
    return String(state.serverUrl || 'http://localhost/klacomputer-kediri').replace(/\/+$/, '');
  }

  async function apiRequest(query, options = {}) {
    if (!state.apiKey) {
      throw new Error('API Key belum diisi. Klik ikon gir untuk mengatur koneksi.');
    }
    const url = `${getApiBase()}/api/wa_crm.php${query}`;
    const headers = Object.assign(
      { 'X-WA-CRM-Key': state.apiKey },
      options.headers || {}
    );
    const res = await fetch(url, Object.assign({}, options, { headers }));
    const data = await res.json();
    if (!res.ok || !data.success) {
      throw new Error(data.message || `HTTP ${res.status}`);
    }
    return data;
  }

  async function applyChatSnapshot(snapshot, forceAutoFill = false) {
    state.activeChat = snapshot || { active: false, nama: '', no_wa: '', messages: [] };
    const banner = $('chatStatusBanner');

    if (!state.activeChat.active) {
      banner.className = 'sp-banner is-idle';
      banner.textContent = 'Buka salah satu chat di WhatsApp Web untuk membaca kontak & pesan otomatis.';
      renderDetectedMessages([], 'Lainnya / Servis', []);
      return;
    }

    const analysis = analyzeConversation(state.activeChat.messages, state.activeChat.nama);
    state.autoCategory = analysis.category;
    state.matchedKeywords = analysis.matched;

    banner.className = 'sp-banner is-ok';
    banner.textContent = `Chat aktif: ${state.activeChat.nama || '-'} ${state.activeChat.no_wa ? '(' + state.activeChat.no_wa + ')' : ''}`;
    renderDetectedMessages(state.activeChat.messages, analysis.category, analysis.matched);

    const chatSig = `${state.activeChat.no_wa || ''}|${state.activeChat.nama || ''}`;
    const isSameChat = chatSig === state.currentChatSignature;
    const msgCountChanged = state.activeChat.messages.length !== state.lastMsgCount;
    state.currentChatSignature = chatSig;
    state.lastMsgCount = state.activeChat.messages.length;

    // Jika chat sama dan sudah tersimpan/diedit manual, jangan timpa input kecuali user klik Auto-Isi
    if (isSameChat && !forceAutoFill) {
      if (!state.currentRecordExists && !state.userDirty && msgCountChanged) {
        applySmartAutoFill(analysis, state.activeChat);
      }
      return;
    }

    if (forceAutoFill) {
      state.userDirty = false;
      applySmartAutoFill(analysis, state.activeChat);
      renderCsDropdown(state.lastSelectedCs);
      showToast('Data form diisi otomatis dari 2 pesan terakhir.', 'ok');
      return;
    }

    // Chat baru dibuka: reset & jalankan Auto-Fill penuh dari pesan
    state.currentRecordExists = false;
    state.userDirty = false;
    $('leadId').value = '';
    applySmartAutoFill(analysis, state.activeChat);
    renderCsDropdown(state.lastSelectedCs);

    const modeBadge = $('recordModeBadge');
    modeBadge.textContent = 'Auto-Fill (Baru)';
    modeBadge.className = 'sp-pill is-new';

    // Lookup existing CRM record dari server jika API key sudah diatur
    if (state.apiKey) {
      try {
        const q = `?action=lookup&no_wa=${encodeURIComponent(state.activeChat.no_wa || '')}&nama=${encodeURIComponent(state.activeChat.nama || '')}`;
        const res = await apiRequest(q);
        if (Array.isArray(res.cs_list)) {
          state.serverCsList = res.cs_list;
        }
        if (res.found && res.data) {
          state.currentRecordExists = true;
          const d = res.data;
          $('leadId').value = String(d.id || '');
          $('inpNama').value = d.nama_pelanggan || state.activeChat.nama || '';
          $('inpNoWa').value = d.no_wa || state.activeChat.no_wa || '';
          $('inpKategori').value = d.kategori || analysis.category;
          $('inpStatus').value = d.status || analysis.status;
          $('inpPrioritas').checked = Boolean(d.prioritas_followup);
          $('inpJadwal').value = d.jadwal_input || '';
          $('inpCatatan').value = d.catatan || analysis.catatan || '';
          $('inpItemTerjual').value = d.item_terjual || '';
          $('inpNominal').value = d.nominal_deal > 0 ? formatMoneyInput(d.nominal_deal) : '';
          $('inpAlasanBatal').value = d.alasan_batal || '';
          renderCsDropdown(d.nama_cs || state.lastSelectedCs);
          syncConditionalFields();
          modeBadge.textContent = 'Tersimpan di CRM';
          modeBadge.className = 'sp-pill is-existing';
        } else {
          renderCsDropdown(state.lastSelectedCs);
        }
      } catch (_) {
        // Offline / API key belum cocok; data auto-fill tetap terisi
      }
    }
  }

  async function requestActiveChatFromTab(forceAutoFill = false) {
    try {
      const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
      if (!tab || !tab.id || !String(tab.url || '').startsWith('https://web.whatsapp.com')) {
        applyChatSnapshot({ active: false, nama: '', no_wa: '', messages: [] }, false);
        return;
      }
      chrome.tabs.sendMessage(tab.id, { type: 'GET_ACTIVE_CHAT' }, (resp) => {
        if (chrome.runtime.lastError || !resp || !resp.ok) {
          applyChatSnapshot({ active: false, nama: '', no_wa: '', messages: [] }, false);
          return;
        }
        if (!forceAutoFill) state.currentChatSignature = '';
        applyChatSnapshot(resp.payload, forceAutoFill);
      });
    } catch (_) {}
  }

  async function loadStoredSettings() {
    const stored = await chrome.storage.local.get([
      'kla_crm_server_url',
      'kla_crm_api_key',
      'kla_crm_custom_cs',
      'kla_crm_last_cs',
    ]);
    if (stored.kla_crm_server_url) state.serverUrl = stored.kla_crm_server_url;
    if (stored.kla_crm_api_key) state.apiKey = stored.kla_crm_api_key;
    if (Array.isArray(stored.kla_crm_custom_cs)) state.customCsList = stored.kla_crm_custom_cs;
    if (stored.kla_crm_last_cs) state.lastSelectedCs = stored.kla_crm_last_cs;

    $('cfgServerUrl').value = state.serverUrl;
    $('cfgApiKey').value = state.apiKey;
    renderCsDropdown(state.lastSelectedCs);

    if (!state.apiKey) {
      $('settingsPanel').classList.remove('hidden');
      $('settingsStatus').textContent = 'Tempel API Key dari Dashboard Admin / CS -> CRM WhatsApp -> Koneksi Extension.';
    } else {
      try {
        const res = await apiRequest('?action=ping');
        if (Array.isArray(res.cs_list)) {
          state.serverCsList = res.cs_list;
          renderCsDropdown(state.lastSelectedCs);
        }
      } catch (_) {}
    }
  }

  document.addEventListener('DOMContentLoaded', async () => {
    await loadStoredSettings();
    syncConditionalFields();
    requestActiveChatFromTab(false);

    // Tandai jika CS mulai mengedit form secara manual agar tidak tertimpa otomatis
    ['inpNama', 'inpNoWa', 'inpKategori', 'inpStatus', 'inpPrioritas', 'inpJadwal', 'inpCatatan', 'inpItemTerjual', 'inpNominal', 'inpAlasanBatal'].forEach((id) => {
      const el = $(id);
      if (el) {
        el.addEventListener('input', () => { state.userDirty = true; });
        el.addEventListener('change', () => { state.userDirty = true; });
      }
    });

    // Terima update real-time dari content.js saat CS ganti chat
    chrome.runtime.onMessage.addListener((msg) => {
      if (msg && msg.type === 'WA_CHAT_SNAPSHOT') {
        applyChatSnapshot(msg.payload, false);
      }
    });

    $('btnScanChat').addEventListener('click', () => {
      requestActiveChatFromTab(true);
    });

    $('btnSmartAutoFill')?.addEventListener('click', () => {
      requestActiveChatFromTab(true);
    });

    $('btnToggleSettings').addEventListener('click', () => {
      $('settingsPanel').classList.toggle('hidden');
    });
    $('btnCloseSettings').addEventListener('click', () => {
      $('settingsPanel').classList.add('hidden');
    });

    $('btnSaveSettings').addEventListener('click', async () => {
      state.serverUrl = ($('cfgServerUrl').value || '').trim().replace(/\/+$/, '') || 'http://localhost/klacomputer-kediri';
      state.apiKey = ($('cfgApiKey').value || '').trim();
      await chrome.storage.local.set({
        kla_crm_server_url: state.serverUrl,
        kla_crm_api_key: state.apiKey,
      });

      const statusEl = $('settingsStatus');
      statusEl.textContent = 'Menguji koneksi ke server...';
      try {
        const res = await apiRequest('?action=ping');
        if (Array.isArray(res.cs_list)) {
          state.serverCsList = res.cs_list;
          renderCsDropdown(state.lastSelectedCs);
        }
        statusEl.textContent = 'Berhasil terhubung ke Dashboard KLA Kediri!';
        showToast('Koneksi server berhasil!', 'ok');
        $('settingsPanel').classList.add('hidden');
        requestActiveChatFromTab(false);
      } catch (err) {
        statusEl.textContent = `Gagal terhubung: ${err.message}`;
        showToast(err.message, 'err');
      }
    });

    $('inpStatus').addEventListener('change', syncConditionalFields);

    $('inpNominal').addEventListener('input', (e) => {
      e.target.value = formatMoneyInput(e.target.value);
    });

    // Kustomisasi Nama CS
    $('btnAddCsToggle').addEventListener('click', () => {
      $('addCsBox').classList.toggle('hidden');
      $('inpNewCsName').focus();
    });
    $('btnConfirmAddCs').addEventListener('click', async () => {
      const nm = ($('inpNewCsName').value || '').trim();
      if (!nm) return;
      if (!state.customCsList.some((x) => x.toLowerCase() === nm.toLowerCase())) {
        state.customCsList.push(nm);
        await chrome.storage.local.set({ kla_crm_custom_cs: state.customCsList });
      }
      state.lastSelectedCs = nm;
      await chrome.storage.local.set({ kla_crm_last_cs: nm });
      renderCsDropdown(nm);
      $('inpNewCsName').value = '';
      $('addCsBox').classList.add('hidden');
      showToast(`CS "${nm}" ditambahkan.`, 'ok');
    });

    $('inpNamaCs').addEventListener('change', async (e) => {
      state.lastSelectedCs = e.target.value;
      await chrome.storage.local.set({ kla_crm_last_cs: state.lastSelectedCs });
    });

    // Simpan / Update Data
    $('crmForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const nama = ($('inpNama').value || '').trim();
      if (!nama) {
        showToast('Nama pelanggan wajib diisi.', 'err');
        return;
      }

      const btn = $('btnSaveLead');
      btn.disabled = true;
      btn.textContent = 'Menyimpan...';

      const payload = {
        id: parseInt($('leadId').value || '0', 10) || 0,
        nama_pelanggan: nama,
        no_wa: ($('inpNoWa').value || '').trim(),
        kategori: $('inpKategori').value,
        status: $('inpStatus').value,
        prioritas_followup: $('inpPrioritas').checked,
        jadwal_followup: $('inpJadwal').value,
        nama_cs: $('inpNamaCs').value,
        catatan: ($('inpCatatan').value || '').trim(),
        item_terjual: ($('inpItemTerjual').value || '').trim(),
        nominal_deal: parseMoney($('inpNominal').value),
        alasan_batal: $('inpAlasanBatal').value,
        auto_kategori: state.autoCategory,
        last_messages: (state.activeChat.messages || []).slice(-10),
      };

      try {
        const res = await apiRequest('?action=save', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        if (res.data && res.data.id) {
          $('leadId').value = String(res.data.id);
        }
        state.currentRecordExists = true;
        state.userDirty = false;
        const badge = $('recordModeBadge');
        badge.textContent = 'Tersimpan di CRM';
        badge.className = 'sp-pill is-existing';
        showToast(res.message || 'Data CRM berhasil disimpan!', 'ok');
      } catch (err) {
        showToast(err.message, 'err');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Simpan / Update Data';
      }
    });

    // Buka Dashboard Lengkap
    $('btnOpenDashboard').addEventListener('click', () => {
      const targetUrl = `${getApiBase()}/index.php#wa-crm`;
      chrome.tabs.create({ url: targetUrl });
    });
  });
})();
