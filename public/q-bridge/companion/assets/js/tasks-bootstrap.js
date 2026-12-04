import { createShell } from './shell/create-shell.js';

const boot = window.__COMPANION_BOOT__ || {};
const title = boot.title || 'Q. Vernal';
const brandName = boot.brandName || title;
createShell({
  apiBase: boot.apiBase || '/q-bridge/api/v1/',
  useSessionAuth: true,
  csrfToken: boot.csrfToken || null,
  theme: boot.theme || 'dark',
  title,
  brandName,
  uiLabel: boot.uiLabel || 'Ask Q',
  avatarUrl: boot.avatarUrl || '/q-bridge/widget/assets/icons/q-vernal.png',
  greeting: boot.greeting || ('Hi — I\'m ' + title + '. Ask me anything about your tasks.'),
  sessionId: null,
  pageContext: boot.pageContext || null,
  pollIntervalMs: 3000,
  historyLimit: 40
}).catch((err) => {
  const el = document.getElementById('companion-app');
  if (el) el.textContent = String(err && err.message || err);
});
