// Google Analytics 4. Runs only when an ID is set in src/site.json, and only after the visitor agrees.
const analyticsId = document.body.dataset.ga4;

const track = (name, details = {}) => window.gtag?.('event', name, details);

const loadAnalytics = () => {
  window.dataLayer = window.dataLayer || [];
  window.gtag = function gtag() { window.dataLayer.push(arguments); };
  window.gtag('js', new Date());
  window.gtag('config', analyticsId);
  const script = document.createElement('script');
  script.src = `https://www.googletagmanager.com/gtag/js?id=${analyticsId}`;
  script.async = true;
  document.head.append(script);
};

const askConsent = () => {
  const box = document.createElement('section');
  box.className = 'consent';
  box.setAttribute('aria-label', 'Cookies');
  box.innerHTML = `
    <p>May we use Google Analytics cookies to see how our website is used? <a class="text-link" href="/east-indonesia-tours/privacy/">Privacy</a></p>
    <div class="button-row">
      <button class="btn btn-small" type="button" value="yes">Allow</button>
      <button class="btn btn-small btn-ghost" type="button" value="no">No, thanks</button>
    </div>`;
  box.addEventListener('click', (event) => {
    const answer = event.target.value;
    if (!answer) return;
    localStorage.setItem('analytics', answer);
    box.remove();
    if (answer === 'yes') loadAnalytics();
  });
  document.body.append(box);
};

if (analyticsId) {
  const answer = localStorage.getItem('analytics');
  if (answer === 'yes') loadAnalytics();
  else if (!answer) askConsent();
}

document.addEventListener('click', (event) => {
  if (event.target.closest?.('a[href*="wa.me"]')) track('whatsapp_click', { page: location.pathname });
});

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
window.addEventListener('beforeprint', () => {
  document.querySelectorAll('.faq details').forEach((item) => { item.open = true; });
});

// Quote form: join all fields into one message, for WhatsApp or email
const quoteForm = document.querySelector('[data-quote-form]');
if (quoteForm) {
  const query = new URLSearchParams(location.search);
  if (query.get('tour')) quoteForm.elements.destination.value = query.get('tour');
  if (query.get('type') === 'agent') quoteForm.elements.type.value = 'Travel agent or tour operator';

  quoteForm.addEventListener('submit', (event) => {
    event.preventDefault();
    const message = [...quoteForm.querySelectorAll('[data-label]')]
      .filter((field) => field.value.trim())
      .map((field) => `${field.dataset.label}: ${field.value.trim()}`)
      .join('\n');
    const byEmail = event.submitter?.value === 'email';
    track('generate_lead', { method: byEmail ? 'email' : 'whatsapp' });
    location.href = byEmail
      ? `mailto:${quoteForm.dataset.email}?subject=${encodeURIComponent('Quote request')}&body=${encodeURIComponent(message.replaceAll('\n', '\r\n'))}`
      : `${quoteForm.action}?text=${encodeURIComponent(message)}`;
  });
}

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
