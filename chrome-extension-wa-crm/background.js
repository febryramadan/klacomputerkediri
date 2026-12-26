/**
 * Background Service Worker — KLA Kediri WA Mini-CRM
 * Memastikan Side Panel hanya aktif pada https://web.whatsapp.com/*
 */

const WA_ORIGIN = 'https://web.whatsapp.com';

async function updateSidePanelForTab(tabId, url) {
  if (!tabId) return;
  const isWhatsApp = typeof url === 'string' && url.startsWith(WA_ORIGIN);
  try {
    await chrome.sidePanel.setOptions({
      tabId,
      path: 'sidepanel.html',
      enabled: isWhatsApp,
    });
  } catch (_) {
    // Abaikan jika tab sudah ditutup
  }
}

chrome.runtime.onInstalled.addListener(async () => {
  try {
    await chrome.sidePanel.setPanelBehavior({ openPanelOnActionClick: true });
  } catch (_) {}

  const tabs = await chrome.tabs.query({});
  for (const tab of tabs) {
    if (tab.id) {
      await updateSidePanelForTab(tab.id, tab.url || '');
    }
  }
});

chrome.tabs.onUpdated.addListener((tabId, changeInfo, tab) => {
  if (changeInfo.url || changeInfo.status === 'complete') {
    updateSidePanelForTab(tabId, changeInfo.url || tab.url || '');
  }
});

chrome.tabs.onActivated.addListener(async ({ tabId }) => {
  try {
    const tab = await chrome.tabs.get(tabId);
    updateSidePanelForTab(tabId, tab.url || '');
  } catch (_) {}
});
