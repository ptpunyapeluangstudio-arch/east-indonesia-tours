// Mobile menu
const toggle = document.querySelector('.nav-toggle');
const nav = document.getElementById('site-nav');

const setMenu = (open) => {
  toggle.setAttribute('aria-expanded', String(open));
  nav.classList.toggle('is-open', open);
};

toggle.addEventListener('click', () => setMenu(toggle.getAttribute('aria-expanded') !== 'true'));
nav.addEventListener('click', (event) => {
  if (event.target.closest('a')) setMenu(false);
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && nav.classList.contains('is-open')) {
    setMenu(false);
    toggle.focus();
  }
});

// Solid header background once the page is scrolled
const header = document.querySelector('.site-header');
new IntersectionObserver(([entry]) => {
  header.classList.toggle('is-stuck', !entry.isIntersecting);
}).observe(document.getElementById('top'));

// Tour pages: print, or save as PDF from the print dialog
document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

// Contact form: join all fields into one WhatsApp message
document.querySelector('[data-whatsapp-form]')?.addEventListener('submit', (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  const lines = [...form.querySelectorAll('[data-label]')]
    .filter((field) => field.value.trim())
    .map((field) => `${field.dataset.label}: ${field.value.trim()}`);
  location.href = `${form.action}?text=${encodeURIComponent(lines.join('\n'))}`;
});

// Language switch, powered by Google Translate.
// Google's script is only loaded once a visitor chooses Indonesian; the choice
// is kept in the "googtrans" cookie that Google's script reads.
const langButtons = document.querySelectorAll('.lang button');
const isIndonesian = () => /(^|; )googtrans=\/en\/id/.test(document.cookie);

const markLanguage = (lang) => langButtons.forEach((button) => {
  button.setAttribute('aria-pressed', String(button.dataset.lang === lang));
});

const loadTranslator = () => {
  window.initTranslate = () => new google.translate.TranslateElement(
    { pageLanguage: 'en', includedLanguages: 'id', autoDisplay: false },
    'google-translate',
  );
  const script = document.createElement('script');
  script.src = 'https://translate.google.com/translate_a/element.js?cb=initTranslate';
  script.onerror = () => markLanguage('en');
  document.head.append(script);
  markLanguage('id');
};

const clearTranslateCookie = () => {
  const expired = 'googtrans=; path=/; max-age=0';
  document.cookie = expired;
  // Google also stores a copy on the parent domains
  const parts = location.hostname.split('.');
  while (parts.length > 1) {
    document.cookie = `${expired}; domain=.${parts.join('.')}`;
    parts.shift();
  }
};

document.querySelector('.lang').addEventListener('click', (event) => {
  const lang = event.target.dataset.lang;
  if (!lang || (lang === 'id') === isIndonesian()) return;
  if (lang === 'id') {
    document.cookie = 'googtrans=/en/id; path=/; max-age=31536000; samesite=lax';
    loadTranslator();
  } else {
    clearTranslateCookie();
    location.reload();
  }
});

if (isIndonesian()) loadTranslator();
