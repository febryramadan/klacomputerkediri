/**
 * Content Script — KLA Kediri WA Mini-CRM
 * Berjalan HANYA di https://web.whatsapp.com/*
 * Membaca:
 *   1. Nama kontak & nomor telepon dari header chat aktif (serta JID dari data-id pesan)
 *   2. 5–10 pesan terakhir pada layar chat yang sedang dibuka
 */

(() => {
  let lastSignature = '';
  let observeTimer = null;

  function cleanText(str) {
    return String(str || '')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function extractPhoneFromText(text) {
    if (!text) return '';
    const match = String(text).match(/(?:\+?62|0)[\s\-]?8[0-9\s\-]{7,14}/);
    if (!match) return '';
    let digits = match[0].replace(/[^\d]/g, '');
    if (digits.startsWith('0')) digits = '62' + digits.slice(1);
    return digits.length >= 10 && digits.length <= 15 ? digits : '';
  }

  function extractPhoneFromJid(dataId) {
    if (!dataId) return '';
    // Format umum WA Web: "true_6281234567890@c.us_3EB0..." atau "false_6281234567890@c.us_..."
    const m = String(dataId).match(/(?:true|false)_(\d{9,15})@c\.us/i);
    return m ? m[1] : '';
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
        if (txt && txt.length >= 1) {
          nama = txt;
          break;
        }
      }

      // Cek apakah nama itu sendiri adalah nomor telepon atau ada nomor di subtitle header
      noWa = extractPhoneFromText(nama);
      if (!noWa) {
        const headerTexts = Array.from(header.querySelectorAll('span[dir="auto"], span[title]'))
          .map((el) => cleanText(el.getAttribute('title') || el.textContent))
          .join(' ');
        noWa = extractPhoneFromText(headerTexts);
      }
    }

    // Baca pesan terakhir di #main (5-10 pesan terakhir)
    const msgNodes = Array.from(main.querySelectorAll('div[data-id]')).filter((el) => {
      const id = el.getAttribute('data-id') || '';
      return id.startsWith('true_') || id.startsWith('false_');
    });

    const parsedMessages = [];
    for (const node of msgNodes) {
      const dataId = node.getAttribute('data-id') || '';
      if (!noWa) {
        const jidPhone = extractPhoneFromJid(dataId);
        if (jidPhone) noWa = jidPhone;
      }

      const textEls = node.querySelectorAll('span.selectable-text, span[data-testid="selectable-text"]');
      let msgText = Array.from(textEls)
        .map((s) => cleanText(s.textContent))
        .filter(Boolean)
        .join(' ');

      if (!msgText) {
        // Fallback jika pesan memakai struktur teks lain
        const copyable = node.querySelector('.copyable-text');
        if (copyable) msgText = cleanText(copyable.textContent);
      }
      if (!msgText) continue;

      const isOutgoing = dataId.startsWith('true_') || Boolean(node.querySelector('.message-out'));
      parsedMessages.push({
        sender: isOutgoing ? 'CS' : 'Customer',
        text: msgText.slice(0, 300),
      });
    }

    const lastMessages = parsedMessages.slice(-10);

    // Jika nama masih kosong namun noWa ketemu, pakai noWa sebagai nama awal
    if (!nama && noWa) {
      nama = noWa;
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

  // Pantau pergantian chat / pesan baru pada WhatsApp Web
  const observer = new MutationObserver(() => {
    clearTimeout(observeTimer);
    observeTimer = setTimeout(() => broadcastIfChanged(false), 350);
  });

  function startObserver() {
    const root = document.querySelector('#app') || document.body;
    if (root) {
      observer.observe(root, { childList: true, subtree: true });
      broadcastIfChanged(true);
    }
  }

  if (document.readyState === 'complete' || document.readyState === 'interactive') {
    startObserver();
  } else {
    window.addEventListener('DOMContentLoaded', startObserver);
  }
})();
