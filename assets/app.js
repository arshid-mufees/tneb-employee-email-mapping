'use strict';
const root = document.documentElement;
try {
  if (localStorage.getItem('eems-theme') === 'dark') root.dataset.theme = 'dark';
} catch {}
const toggle = document.getElementById('theme-toggle');
toggle?.addEventListener('click', () => {
  const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
  root.dataset.theme = next;
  try { localStorage.setItem('eems-theme', next); } catch {}
});
const menu = document.getElementById('menu-toggle');
const sidebar = document.getElementById('portal-sidebar');
function setMenu(open) {
  sidebar?.classList.toggle('open', open);
  menu?.setAttribute('aria-expanded', String(open));
}
menu?.addEventListener('click', () => setMenu(!sidebar?.classList.contains('open')));
sidebar?.querySelectorAll('a').forEach(a => a.addEventListener('click', () => setMenu(false)));
document.addEventListener('keydown', event => { if(event.key === 'Escape') setMenu(false); });
