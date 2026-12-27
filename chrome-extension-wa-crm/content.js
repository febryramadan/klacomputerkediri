/**
 * Content Script — KLA Kediri WA Mini-CRM
 * Berjalan HANYA di https://web.whatsapp.com/*
 * Membaca secara andal (kompatibel lintas versi WA Web):
 *   1. Nama kontak & nomor telepon (header chat, subtitle, JID data-id, data-pre-plain-text)
 *   2. Hingga 15 pesan terakhir (ditampilkan/disimpan 10 terakhir) lengkap dengan arah pengirim (CS / Customer)
 */

(() => {
  let lastSignature = '';
  let observeTimer = null;

  const IGNORED_HEADER_TEXTS = [
    'click here for contact info',
    'klik di sini untuk info kontak',
    'online',
    'typing...',
    'mengetik...',
    'recording audio...',
    'merekam audio...',
    'last seen',
    'terakhir dilihat',
    'business account',
    'akun bisnis',
  ];

  function cleanText(str) {
    return String(str || '')
      .replace(/[\u200e\u200f\u202a-\u202e]/g, '')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function isIgnoredHeaderText(txt) {
    const low = cleanText(txt).toLowerCase();
    if (!low) return true;
    return IGNORED_HEADER_TEXTS.some((bad) => low === bad || low.startsWith('last seen') || low.startsWith('terakhir dilihat'));
  }

  function normalizePhone(rawDigits) {
    let digits = String(rawDigits || '').replace(/[^\d]/g, '');
    if (!digits) return '';
    if (digits.startsWith('0')) digits = '62' + digits.slice(1);
    else if (digits.startsWith('8')) digits = '62' + digits;
    return digits.length >= 10 && digits.length <= 15 ? digits : '';
  }

  function extractPhoneFromText(text) {
    if (!text) return '';
    const s = String(text).replace(/[\u200e\u200f\u202a-\u202e]/g, '');
    const match = s.match(/(?:\+?62|0)[\s\-]?8[0-9\s\-]{7,15}/);
    if (!match) return '';
    return normalizePhone(match[0]);
  }

  function extractPhoneFromJid(dataId) {
    if (!dataId) return '';
    // Format WA Web: "true_6281234567890@c.us_..." / "false_6281234567890@s.whatsapp.net_..."
    const m = String(dataId).match(/(?:true|false)_(\d{9,15})@(?:c\.us|s\.whatsapp\.net)/i);
    if (m) return normalizePhone(m[1]);
    return '';
  }

  function extractMetaFromPrePlain(prePlain) {
    // Contoh: "[12:34, 27/12/2026] Budi Santoso: " atau "[12:34, 12/27/2026] +62 812-3456-7890: "
    if (!prePlain) return { time: '', senderName: '', phone: '' };
    const m = String(prePlain).match(/^\[([^\]]+)\]\s*([^:]+):/);
    if (!m) return { time: '', senderName: '', phone: extractPhoneFromText(prePlain) };
    const senderName = cleanText(m[2]);
    return {
      time: cleanText(m[1]),
      senderName,
      phone: extractPhoneFromText(senderName),
    };
  }

  function readActiveChat() {
    const main = document.querySelector('#main');
    if (!main) {
      return { active: false, nama: '', no_wa: '', messages: [] };
    }

    const header = main.querySelector('header');
    let nama = '';
    let noWa = '';

    if (header) {
      const titleCandidates = [
        header.querySelector('[data-testid="conversation-info-header-chat-title"]'),
        header.querySelector('span[dir="auto"][title]'),
        header.querySelector('div[role="button"] span[dir="auto"]'),
        header.querySelector('span[dir="auto"]'),
      ].filter(Boolean);

      for (const el of titleCandidates) {
        const txt = cleanText(el.getAttribute('title') || el.textContent);
        if (txt && !isIgnoredHeaderText(txt)) {
          nama = txt;
          break;
        }
      }

      // Cek apakah nama itu sendiri adalah nomor telepon atau ada nomor di subtitle header
      noWa = extractPhoneFromText(nama);
      if (!noWa) {
        const headerTexts = Array.from(header.querySelectorAll('span[dir="auto"], span[title], div[title]'))
          .map((el) => cleanText(el.getAttribute('title') || el.textContent))
          .join(' ');
        noWa = extractPhoneFromText(headerTexts);
      }
    }

    // Jika panel Info Kontak di sisi kanan terbuka, ambil nomor teleponnya juga
    if (!noWa) {
      const rightPane = document.querySelector('[data-testid="chat-info-drawer"], section');
      if (rightPane && rightPane !== main) {
        const txt = cleanText(rightPane.textContent.slice(0, 1200));
        const infoPhone = extractPhoneFromText(txt);
        if (infoPhone) noWa = infoPhone;
      }
    }

    // Multi-selector agar kompatibel dengan berbagai pembaruan DOM WhatsApp Web
    let msgNodes = Array.from(main.querySelectorAll('div[data-id]')).filter((el) => {
      const id = el.getAttribute('data-id') || '';
      return id.startsWith('true_') || id.startsWith('false_') || id.includes('@c.us') || id.includes('@lid');
    });

    if (msgNodes.length === 0) {
      msgNodes = Array.from(main.querySelectorAll('div.message-in, div.message-out, [data-testid="msg-container"]'));
    }
    if (msgNodes.length === 0) {
      msgNodes = Array.from(main.querySelectorAll('[data-pre-plain-text]'));
    }

    const parsedMessages = [];
    const seenKeys = new Set();

    for (const node of msgNodes) {
      const dataId = node.getAttribute('data-id') || node.closest('[data-id]')?.getAttribute('data-id') || '';
      if (!noWa && dataId) {
        const jidPhone = extractPhoneFromJid(dataId);
        if (jidPhone) noWa = jidPhone;
      }

      const preEl = node.hasAttribute('data-pre-plain-text')
        ? node
        : node.querySelector('[data-pre-plain-text]');
      const preMeta = extractMetaFromPrePlain(preEl?.getAttribute('data-pre-plain-text') || '');
      if (!noWa && preMeta.phone) {
        noWa = preMeta.phone;
      }

      const textEls = node.querySelectorAll('span.selectable-text, span[data-testid="selectable-text"]');
      let msgText = Array.from(textEls)
        .map((s) => cleanText(s.textContent))
        .filter(Boolean)
        .join(' ');

      if (!msgText) {
        const copyable = node.querySelector('.copyable-text');
        if (copyable) {
          msgText = cleanText(copyable.textContent);
        }
      }
      if (!msgText) continue;

      const isOutgoing =
        dataId.startsWith('true_') ||
        node.classList.contains('message-out') ||
        Boolean(node.closest('.message-out')) ||
        Boolean(node.querySelector('.message-out')) ||
        Boolean(node.querySelector('[data-icon="msg-dblcheck"], [data-icon="msg-check"], [data-icon="msg-time"]'));

      const dedupeKey = `${dataId}|${isOutgoing ? '1' : '0'}|${msgText.slice(0, 60)}`;
      if (seenKeys.has(dedupeKey)) continue;
      seenKeys.add(dedupeKey);

      parsedMessages.push({
        sender: isOutgoing ? 'CS' : 'Customer',
        text: msgText.slice(0, 320),
        time: preMeta.time || '',
        sender_name: !isOutgoing && preMeta.senderName ? preMeta.senderName : '',
      });
    }

    const lastMessages = parsedMessages.slice(-10);

    // Jika nama header terlihat generik atau kosong, ambil dari metadata pesan masuk
    if (!nama || isIgnoredHeaderText(nama)) {
      const lastCustNamed = [...lastMessages].reverse().find((m) => m.sender_name);
      nama = lastCustNamed?.sender_name || noWa || '';
    }

    return {
      active: Boolean(nama || noWa || lastMessages.length > 0),
      nama,
      no_wa: noWa,
      messages: lastMessages,
    };
  }

  function broadcastIfChanged(force = false) {
    const snapshot = readActiveChat();
    const sig = JSON.stringify([
      snapshot.active,
      snapshot.nama,
      snapshot.no_wa,
      snapshot.messages.map((m) => m.sender + ':' + m.text),
    ]);

    if (!force && sig === lastSignature) return;
    lastSignature = sig;

    try {
      chrome.runtime.sendMessage({
        type: 'WA_CHAT_SNAPSHOT',
        payload: snapshot,
      });
    } catch (_) {
      // Side panel belum terbuka; aman diabaikan
    }
  }

  // Dengarkan permintaan scan langsung dari Side Panel
  chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
    if (msg && msg.type === 'GET_ACTIVE_CHAT') {
      const data = readActiveChat();
      sendResponse({ ok: true, payload: data });
      return true;
    }
    return false;
  });

  // Pantau klik daftar chat di panel kiri (#pane-side) agar respons instan
  document.addEventListener('click', (e) => {
    if (e.target && e.target.closest && e.target.closest('#pane-side')) {
      setTimeout(() => broadcastIfChanged(true), 250);
      setTimeout(() => broadcastIfChanged(true), 750);
    }
  }, true);

  // Pantau pergantian chat / pesan baru pada WhatsApp Web
  const observer = new MutationObserver(() => {
    clearTimeout(observeTimer);
    observeTimer = setTimeout(() => broadcastIfChanged(false), 300);
  });

  function startObserver() {
    const root = document.querySelector('#app') || document.body;
    if (root) {
      observer.observe(root, { childList: true, subtree: true });
      broadcastIfChanged(true);
    }
  }

  // Polling ringan sebagai pengaman jika WA Web mengganti node React tanpa mutation yang diharapkan
  setInterval(() => broadcastIfChanged(false), 1800);

  if (document.readyState === 'complete' || document.readyState === 'interactive') {
    startObserver();
  } else {
    window.addEventListener('DOMContentLoaded', startObserver);
  }
})();
