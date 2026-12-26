/**
 * Side Panel Controller — KLA Kediri WA Mini-CRM
 * - Auto-Kategori berbasis kata kunci dari 5-10 pesan terakhir
 * - Sinkron otomatis dengan chat aktif di web.whatsapp.com
 * - Lookup & Simpan/Update ke Backend Dashboard Admin (`api/wa_crm.php`)
 * - Dropdown Nama CS yang bisa dikustomisasi & tersimpan lokal
 */

(() => {
  const $ = (id) => document.getElementById(id);

  // Aturan Auto-Kategori sesuai spesifikasi Store Kediri
  // Catatan: "pc aio" & "mini pc" dicek pada kategori Laptop sebelum keyword "pc" pada PC Rakitan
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

  function detectAutoCategory(messages) {
    const combined = (messages || [])
      .map((m) => String(m.text || ''))
      .join(' ')
      .toLowerCase();

    if (!combined.trim()) {
      return { category: 'Lainnya / Servis', matched: [] };
    }

    const scores = {};
    const matchedByCat = {};

    // Hilangkan frasa "pc aio" / "mini pc" dari pengecekan "pc" rakitan agar tidak bentrok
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
    $('msgCountSummary').textContent = `Lihat pesan terakhir (${messages.length} pesan)`;

    const kwWrap = $('matchedKeywordsWrap');
    if (matched.length > 0) {
      kwWrap.innerHTML = matched.map((k) => `<span class="sp-kw-tag">#${escapeHtml(k)}</span>`).join('');
    } else {
      kwWrap.innerHTML = `<span class="sp-hint" style="margin:0;">Belum ada kata kunci spesifik terdeteksi.</span>`;
    }

    const box = $('lastMessagesBox');
    if (messages.length === 0) {
      box.innerHTML = `<div class="sp-hint" style="margin:0;">Tidak ada pesan terbaca.</div>`;
    } else {
      box.innerHTML = messages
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

  async function applyChatSnapshot(snapshot) {
    state.activeChat = snapshot || { active: false, nama: '', no_wa: '', messages: [] };
    const banner = $('chatStatusBanner');

    if (!state.activeChat.active) {
      banner.className = 'sp-banner is-idle';
      banner.textContent = 'Buka salah satu chat di WhatsApp Web untuk membaca kontak & pesan otomatis.';
      renderDetectedMessages([], 'Lainnya / Servis', []);
      return;
    }

    const { category, matched } = detectAutoCategory(state.activeChat.messages);
    state.autoCategory = category;
    state.matchedKeywords = matched;

    banner.className = 'sp-banner is-ok';
    banner.textContent = `Chat aktif: ${state.activeChat.nama || '-'} ${state.activeChat.no_wa ? '(' + state.activeChat.no_wa + ')' : ''}`;
    renderDetectedMessages(state.activeChat.messages, category, matched);

    const chatSig = `${state.activeChat.no_wa || ''}|${state.activeChat.nama || ''}`;
    const isSameChat = chatSig === state.currentChatSignature;
    state.currentChatSignature = chatSig;

    if (isSameChat) return;

    // Reset form untuk chat baru yang diklik
    $('leadId').value = '';
    $('inpNama').value = state.activeChat.nama || '';
    $('inpNoWa').value = state.activeChat.no_wa || '';
    $('inpKategori').value = category;
    $('inpStatus').value = 'Chat Masuk';
    $('inpPrioritas').checked = false;
    $('inpJadwal').value = '';
    $('inpCatatan').value = '';
    $('inpItemTerjual').value = '';
    $('inpNominal').value = '';
    $('inpAlasanBatal').value = '';
    renderCsDropdown(state.lastSelectedCs);
    syncConditionalFields();

    const modeBadge = $('recordModeBadge');
    modeBadge.textContent = 'Lead Baru';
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
          const d = res.data;
          $('leadId').value = String(d.id || '');
          $('inpNama').value = d.nama_pelanggan || state.activeChat.nama || '';
          $('inpNoWa').value = d.no_wa || state.activeChat.no_wa || '';
          $('inpKategori').value = d.kategori || category;
          $('inpStatus').value = d.status || 'Chat Masuk';
          $('inpPrioritas').checked = Boolean(d.prioritas_followup);
          $('inpJadwal').value = d.jadwal_input || '';
          $('inpCatatan').value = d.catatan || '';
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
        // Offline / API key belum cocok; tetap bisa isi form
      }
    }
  }

  async function requestActiveChatFromTab() {
    try {
      const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
      if (!tab || !tab.id || !String(tab.url || '').startsWith('https://web.whatsapp.com')) {
        applyChatSnapshot({ active: false, nama: '', no_wa: '', messages: [] });
        return;
      }
      chrome.tabs.sendMessage(tab.id, { type: 'GET_ACTIVE_CHAT' }, (resp) => {
        if (chrome.runtime.lastError || !resp || !resp.ok) {
          applyChatSnapshot({ active: false, nama: '', no_wa: '', messages: [] });
          return;
        }
        state.currentChatSignature = '';
        applyChatSnapshot(resp.payload);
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
      $('settingsStatus').textContent = 'Tempel API Key dari Dashboard Admin -> CRM WhatsApp -> Koneksi Extension.';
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
    requestActiveChatFromTab();

    // Terima update real-time dari content.js saat CS ganti chat
    chrome.runtime.onMessage.addListener((msg) => {
      if (msg && msg.type === 'WA_CHAT_SNAPSHOT') {
        applyChatSnapshot(msg.payload);
      }
    });

    $('btnScanChat').addEventListener('click', () => {
      requestActiveChatFromTab();
      showToast('Memindai chat aktif...', 'ok');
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
        statusEl.textContent = 'Berhasil terhubung ke Dashboard Admin KLA Kediri!';
        showToast('Koneksi server berhasil!', 'ok');
        $('settingsPanel').classList.add('hidden');
        requestActiveChatFromTab();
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
