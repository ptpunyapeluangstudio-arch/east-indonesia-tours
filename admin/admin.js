const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

const make = (tag, options = {}, ...children) => {
  const node = Object.assign(document.createElement(tag), options);
  node.append(...children);
  return node;
};
const icon = (name) => {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', 'icon');
  svg.setAttribute('aria-hidden', 'true');
  const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
  use.setAttribute('href', `/admin/icons.svg#${name}`);
  svg.append(use);
  return svg;
};

const toast = $('.toast');
let toastTimer;
const say = (text, bad = false) => {
  toast.textContent = text;
  toast.classList.toggle('bad', bad);
  toast.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { toast.hidden = true; }, bad ? 7000 : 2500);
};

// Sends one action to the server; the answer is JSON or an error message
const send = async (action, data = {}) => {
  const form = data instanceof FormData;
  let response;
  try {
    response = await fetch(`/admin/?p=${action}`, {
      method: 'POST',
      headers: { 'X-Dashboard': '1', ...(form ? {} : { 'Content-Type': 'application/json' }) },
      body: form ? data : JSON.stringify(data),
    });
  } catch {
    throw new Error('Tidak ada koneksi internet. Coba lagi.');
  }
  const result = await response.json().catch(() => ({ error: `Server tidak menjawab dengan benar (kode ${response.status}). Coba lagi.` }));
  if (result.error) throw new Error(result.error);
  if (result.go) location.href = result.go;
  return result;
};
const attempt = async (work) => {
  try { return await work(); } catch (error) { say(error.message, true); return null; }
};

// ---------- Menu, simple forms and buttons ----------
const menuButton = $('.menu-button');
const openMenu = (open) => {
  document.body.classList.toggle('menu-open', open);
  menuButton.setAttribute('aria-expanded', String(open));
};
menuButton?.addEventListener('click', () => openMenu(menuButton.getAttribute('aria-expanded') !== 'true'));
document.addEventListener('click', (event) => {
  if (document.body.classList.contains('menu-open') && !event.target.closest('.side, .menu-button')) openMenu(false);
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && document.body.classList.contains('menu-open')) openMenu(false);
});

// A button to see what was typed, and a warning for spaces that were copied along
$$('input[type=password]').forEach((input) => {
  input.ariaLabel = input.parentElement.firstChild.textContent.trim();
  const toggle = make('button', { type: 'button', className: 'reveal' }, icon('eye'));
  const spaces = make('small', { className: 'spaces', textContent: 'Ada spasi di awal atau akhir. Hapus kalau tidak sengaja ikut tersalin.', hidden: true });
  const show = (visible) => {
    input.type = visible ? 'text' : 'password';
    toggle.ariaPressed = String(visible);
    toggle.title = visible ? 'Sembunyikan password' : 'Lihat password';
    toggle.ariaLabel = toggle.title;
  };
  const box = make('span', { className: 'secret' });
  input.replaceWith(box);
  box.append(input, toggle);
  box.after(spaces);
  show(false);
  toggle.addEventListener('click', () => { show(input.type === 'password'); input.focus(); });
  input.addEventListener('input', () => { spaces.hidden = input.value === input.value.trim(); });
  input.form.addEventListener('submit', () => show(false));
});

$$('[data-form]').forEach((form) => form.addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = $('[type=submit]', form);
  const error = $('.error', form);
  button.disabled = true;
  error.hidden = true;
  try {
    const result = await send(form.dataset.form, Object.fromEntries(new FormData(form)));
    if (!result.go) { form.reset(); say('Tersimpan'); button.disabled = false; }
  } catch (problem) {
    error.textContent = problem.message;
    error.hidden = false;
    button.disabled = false;
  }
}));

$$('[data-post]').forEach((button) => button.addEventListener('click', () => {
  if (button.dataset.ask && !confirm(button.dataset.ask)) return;
  leaving = true;
  const { post, ask, ...data } = button.dataset;
  attempt(() => send(post, data));
}));

// ---------- Uploads ----------
// Photos are made smaller in the browser first: faster, and camera and location data stay behind
const shrink = async (file) => {
  const image = await createImageBitmap(file, { imageOrientation: 'from-image' }).catch(() => {
    throw new Error(`${file.name} tidak bisa dibaca. Pakai JPG, PNG, atau WebP.`);
  });
  for (let size = 2000, quality = .9; ; size *= .85, quality -= .05) {
    const scale = Math.min(1, size / Math.max(image.width, image.height));
    const canvas = make('canvas', { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((done) => { canvas.toBlob(done, 'image/jpeg', quality); });
    if (blob && (blob.size < 1.8e6 || size < 1000)) return blob;
  }
};

const upload = async (files, done) => {
  const list = [...files];
  for (const [i, file] of list.entries()) {
    say(`Mengunggah foto ${i + 1} dari ${list.length}…`);
    clearTimeout(toastTimer);
    try {
      const data = new FormData();
      data.append('photo', await shrink(file), 'photo.jpg');
      data.append('title', file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').slice(0, 120));
      done((await send('photo-add', data)).photo);
    } catch (error) {
      say(error.message, true);
      return;
    }
  }
  if (list.length) say('Foto tersimpan');
};

const dropArea = (label, done) => {
  const input = $('input', label);
  input.addEventListener('change', async () => { const files = [...input.files]; input.value = ''; await upload(files, done); });
  label.addEventListener('dragover', (event) => { event.preventDefault(); label.classList.add('over'); });
  label.addEventListener('dragleave', () => label.classList.remove('over'));
  label.addEventListener('drop', (event) => {
    event.preventDefault();
    label.classList.remove('over');
    upload(event.dataTransfer.files, done);
  });
};

// ---------- Windows ----------
const openDialog = (small, ...children) => {
  const dialog = make('dialog', { className: small ? 'small' : '' }, ...children);
  dialog.addEventListener('close', () => dialog.remove());
  document.body.append(dialog);
  dialog.showModal();
  return dialog;
};
const button = (text, css, click) => {
  const node = make('button', { type: 'button', className: css, textContent: text });
  node.addEventListener('click', click);
  return node;
};

// Asks for two texts about a photo
const askTexts = (title, first, values) => new Promise((done) => {
  const name = make('input', { value: values[0], maxLength: 120, required: true });
  const alt = make('textarea', { value: values[1], maxLength: 200, rows: 3 });
  const form = make('form', {},
    make('h2', { textContent: title }),
    make('label', {}, first, name),
    make('label', {}, 'Keterangan foto', alt, make('small', { textContent: 'Apa yang terlihat di foto, dalam bahasa Inggris. Untuk Google dan pembaca tunanetra.' })),
    make('div', { className: 'dialog-end' }, button('Batal', 'btn plain', () => dialog.close()), make('button', { className: 'btn', textContent: 'Simpan' })));
  const dialog = openDialog(true, form);
  dialog.addEventListener('close', () => done(null));
  form.addEventListener('submit', (event) => { event.preventDefault(); done([name.value.trim(), alt.value.trim()]); dialog.close(); });
});

// The uploads, and with "site" also the photos that came with the website
const pickPhotos = (many, site = false) => new Promise((done) => {
  const chosen = new Map();
  const list = make('ul', { className: 'photos' });
  const use = button('Pakai foto', 'btn', () => { done([...chosen.values()]); dialog.close(); });
  use.disabled = true;
  const add = (photo, first) => {
    const pick = make('button', { type: 'button', className: 'pick' }, make('img', { src: photo.thumb, alt: photo.alt, loading: 'lazy' }), make('p', { textContent: photo.title }));
    pick.setAttribute('aria-pressed', 'false');
    pick.addEventListener('click', () => {
      const on = !chosen.has(photo.id);
      if (!many) { chosen.clear(); $$('.pick', list).forEach((other) => other.setAttribute('aria-pressed', 'false')); }
      if (on) chosen.set(photo.id, photo); else chosen.delete(photo.id);
      pick.setAttribute('aria-pressed', String(on));
      use.disabled = !chosen.size;
    });
    list[first ? 'prepend' : 'append'](make('li', {}, pick));
    return pick;
  };
  const area = make('label', { className: 'drop' }, make('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', multiple: true }), make('b', { textContent: 'Upload foto baru' }));
  const tabs = make('div', { className: 'pick-tabs' });
  const search = make('input', { type: 'search', className: 'search', placeholder: 'Cari foto, contoh Toraja', ariaLabel: 'Cari foto' });
  const show = async (source) => {
    $$('button', tabs).forEach((tab) => tab.setAttribute('aria-pressed', String(tab.value === source)));
    area.hidden = source !== 'photo-list';
    search.value = '';
    chosen.clear();
    use.disabled = true;
    list.replaceChildren();
    await attempt(async () => (await send(source)).photos.forEach((photo) => add(photo)));
  };
  [['photo-list', 'Foto upload'], ['site-photos', 'Foto website']].forEach(([value, text]) => {
    const tab = button(text, '', () => show(value));
    tab.value = value;
    tabs.append(tab);
  });
  tabs.hidden = !site;
  search.addEventListener('input', () => {
    $$('li', list).forEach((item) => { item.hidden = !`${item.textContent} ${$('img', item).alt}`.toLowerCase().includes(search.value.trim().toLowerCase()); });
  });
  const dialog = openDialog(false, make('h2', { textContent: 'Pilih foto' }), tabs, area, search, list,
    make('div', { className: 'dialog-end' }, button('Batal', 'btn plain', () => dialog.close()), use));
  dialog.addEventListener('close', () => done([]));
  dropArea(area, (photo) => add(photo, true).click());
  show(site ? 'site-photos' : 'photo-list');
});

// ---------- Photo library ----------
const library = $('[data-library]');
if (library) {
  const empty = $('[data-empty]');
  const count = () => { empty.hidden = library.children.length > 0; };
  const add = (photo, first) => {
    const title = make('p', { textContent: photo.title });
    const edit = make('button', { type: 'button', title: 'Ubah teks', ariaLabel: 'Ubah teks' }, icon('edit'));
    const remove = make('button', { type: 'button', title: 'Hapus foto', ariaLabel: 'Hapus foto' }, icon('trash'));
    const item = make('li', {}, make('img', { src: photo.thumb, alt: photo.alt, loading: 'lazy' }), title, make('div', {}, edit, remove));
    edit.addEventListener('click', async () => {
      const texts = await askTexts('Ubah teks foto', 'Nama foto', [photo.title, photo.alt]);
      if (texts && await attempt(() => send('photo-save', { id: photo.id, title: texts[0], alt: texts[1] }))) {
        [photo.title, photo.alt] = texts;
        title.textContent = texts[0];
        say('Tersimpan');
      }
    });
    remove.addEventListener('click', async () => {
      if (confirm(`Hapus foto "${photo.title}"?`) && await attempt(() => send('photo-delete', { id: photo.id }))) { item.remove(); count(); }
    });
    library[first ? 'prepend' : 'append'](item);
    count();
  };
  dropArea($('.drop'), (photo) => add(photo, true));
  attempt(async () => { (await send('photo-list')).photos.forEach((photo) => add(photo)); count(); });
}

// ---------- Gallery ----------
const gallery = $('.sortable');
if (gallery) {
  const { section } = gallery.dataset;
  const order = () => $$('li', gallery).map((item) => item.dataset.id);
  let saved = order().join();
  const saveOrder = async () => {
    const now = order();
    if (now.join() === saved) return;
    saved = now.join();
    if (await attempt(() => send('gallery-order', { section, order: now }))) say('Urutan tersimpan');
  };
  let dragged;
  let orderTimer;
  gallery.addEventListener('dragstart', (event) => {
    dragged = event.target.closest('li');
    dragged.classList.add('drag');
    event.dataTransfer.effectAllowed = 'move';
  });
  gallery.addEventListener('dragover', (event) => {
    const over = event.target.closest('li');
    if (!dragged) return;
    event.preventDefault();
    if (over && over !== dragged) {
      const box = over.getBoundingClientRect();
      over[event.clientX > box.left + box.width / 2 ? 'after' : 'before'](dragged);
    }
  });
  gallery.addEventListener('drop', (event) => event.preventDefault());
  gallery.addEventListener('dragend', () => { dragged.classList.remove('drag'); dragged = null; saveOrder(); });
  gallery.addEventListener('click', async (event) => {
    const pressed = event.target.closest('button');
    if (!pressed) return;
    const item = pressed.closest('li');
    const { id } = item.dataset;
    if (pressed.dataset.move) {
      const next = pressed.dataset.move === '1' ? item.nextElementSibling : item.previousElementSibling;
      next?.[pressed.dataset.move === '1' ? 'after' : 'before'](item);
      pressed.focus();
      clearTimeout(orderTimer);
      orderTimer = setTimeout(saveOrder, 700);
    } else if ('edit' in pressed.dataset) {
      const texts = await askTexts('Ubah teks foto', 'Judul foto', [$('p', item).textContent, item.dataset.alt]);
      if (texts && await attempt(() => send('gallery-save', { id, caption: texts[0], alt: texts[1] }))) {
        $('p', item).textContent = texts[0];
        [, item.dataset.alt] = texts;
        say('Tersimpan');
      }
    } else if ('hide' in pressed.dataset) {
      const hidden = !item.classList.contains('off');
      if (await attempt(() => send('gallery-hide', { id, hidden }))) {
        item.classList.toggle('off', hidden);
        say(hidden ? 'Foto disembunyikan' : 'Foto tampil lagi');
      }
    } else if ('remove' in pressed.dataset && confirm('Keluarkan foto ini dari galeri? Fotonya tetap ada di pustaka.')) {
      if (await attempt(() => send('gallery-remove', { id }))) { item.remove(); say('Foto dikeluarkan'); }
    }
  });
  $('[data-gallery-add]').addEventListener('click', async () => {
    const photos = await pickPhotos(true);
    if (photos.length && await attempt(() => send('gallery-add', { section, photos: photos.map((photo) => photo.id) }))) location.reload();
  });
  addEventListener('beforeunload', (event) => { if (order().join() !== saved) event.preventDefault(); });
}

// ---------- Tours and settings ----------
let leaving = false;
$('[data-search]')?.addEventListener('input', (event) => {
  const wanted = event.target.value.trim().toLowerCase();
  $$('[data-tour]').forEach((row) => { row.hidden = !row.dataset.tour.includes(wanted); });
  $$('[data-group]').forEach((group) => { group.hidden = !$('[data-tour]:not([hidden])', group); });
});

const itemForm = $('[data-item]');
if (itemForm) {
  const error = $('.error', itemForm);
  const collect = () => {
    const data = {};
    $$('[name]', itemForm).forEach((field) => { data[field.name] = field.value; });
    ['islands', 'highlights', 'included'].forEach((key) => { if (key in data) data[key] = data[key].split('\n'); });
    $$('[data-rows]', itemForm).forEach((list) => {
      data[list.dataset.rows] = $$('.row', list).map((row) => ({
        ...Object.fromEntries($$('[data-key]', row).map((field) => [field.dataset.key, field.value])),
        meals: $$('[data-meal]:checked', row).map((box) => box.dataset.meal).join(''),
      }));
    });
    const route = $('[data-route]', itemForm);
    if (route) {
      data.route = $$('[data-place]', route).map((stop) => stop.dataset.place);
      data.places = JSON.parse(route.dataset.places);
    }
    $$('[data-photo]', itemForm).forEach(({ dataset }) => {
      if (dataset.photo === 'photos') (data.photos ??= []).push(dataset.ref); else data[dataset.photo] = dataset.ref;
    });
    return data;
  };

  // Rows and places can move, and go away
  itemForm.addEventListener('click', (event) => {
    const pressed = event.target.closest('[data-up], [data-down], [data-drop]');
    if (!pressed) return;
    const row = pressed.closest('li');
    if ('up' in pressed.dataset) row.previousElementSibling?.before(row);
    else if ('down' in pressed.dataset) row.nextElementSibling?.after(row);
    else if (!row.matches('.row') || !$$('[data-key]:not([data-key=day])', row).some((field) => field.value) || confirm('Hapus baris ini?')) row.remove();
    if (row.isConnected) pressed.focus();
    checkDays();
  });
  const newRow = (key) => $(`[data-new=${key}]`, itemForm).content.firstElementChild.cloneNode(true);

  const days = $('[data-days]', itemForm);
  const checkDays = () => {
    if (!days) return;
    const last = $$('[data-rows=itinerary] [data-key=day]', itemForm).at(-1)?.value.split(/[-–]/).at(-1) ?? '';
    const total = itemForm.elements.days.value;
    days.textContent = last && last !== total ? `Program berakhir di hari ${last}, sedangkan lama paket ${total} hari.` : '';
  };
  $$('[data-add]', itemForm).forEach((add) => add.addEventListener('click', () => {
    const list = $(`[data-rows=${add.dataset.add}]`, itemForm);
    const last = $$('[data-key=day]', list).at(-1)?.value.split(/[-–]/).at(-1) ?? 0;
    const row = newRow(add.dataset.add);
    list.append(row);
    if (add.dataset.add === 'itinerary') $('[data-key=day]', row).value = Number(last) + 1;
    $('[data-key]:not([data-key=day])', row).focus();
    checkDays();
  }));
  itemForm.addEventListener('input', checkDays);
  checkDays();

  const region = itemForm.elements.region;
  if (region) {
    const showIslands = () => { $('[data-islands]', itemForm).hidden = region.value !== 'combination'; };
    region.addEventListener('change', showIslands);
    showIslands();

    const place = $('[data-place-name]', itemForm);
    const spot = $('[data-place-spot]', itemForm);
    const known = new Set($$('#places option').map((option) => option.value));
    const route = $('[data-route]', itemForm);
    const addPlace = () => {
      const typed = place.value.trim();
      if (!typed) return;
      const name = [...known].find((other) => other.toLowerCase() === typed.toLowerCase()) ?? typed;
      const places = JSON.parse(route.dataset.places);
      if (!known.has(name) && !places[name]) {
        const [lat, lon] = spot.value.split(',').map(Number);
        if (spot.value && lat >= -12 && lat <= 8 && lon >= 94 && lon <= 142) {
          route.dataset.places = JSON.stringify({ ...places, [name]: [lon, lat] });
        } else {
          if (spot.value) say('Koordinatnya bukan di Indonesia. Contoh: -4.130, 120.030', true);
          $('[data-spot]', itemForm).hidden = false;
          spot.focus();
          return;
        }
      }
      const stop = newRow('route');
      stop.dataset.place = name;
      $('span', stop).textContent = name;
      route.append(stop);
      place.value = '';
      spot.value = '';
      $('[data-spot]', itemForm).hidden = true;
      place.focus();
    };
    $('[data-place-add]', itemForm).addEventListener('click', addPlace);
    [place, spot].forEach((field) => field.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); addPlace(); } }));
  }

  $$('[data-photo]', itemForm).forEach((holder) => holder.addEventListener('click', async () => {
    const [chosen] = await pickPhotos(false, true);
    if (!chosen) return;
    holder.dataset.ref = chosen.ref;
    $('img', holder)?.remove();
    holder.prepend(make('img', { src: chosen.thumb, alt: '' }));
    if ((holder.dataset.photo === 'photo' || holder.matches('.wide-photo')) && chosen.w < 1200) say('Foto ini agak kecil. Untuk foto utama sebaiknya minimal 1200 piksel.', true);
  }));

  // Any picture as a PNG of at most 800 pixels, the server makes the final sizes
  const sendImage = async (file, use) => {
    const source = make('img', { src: URL.createObjectURL(file) });
    await source.decode().catch(() => { throw new Error('Gambar tidak bisa dibaca. Pakai PNG, JPG, WebP, atau SVG.'); });
    const [width, height] = [source.naturalWidth || 600, source.naturalHeight || 600];
    const scale = file.type === 'image/svg+xml' ? 800 / Math.max(width, height) : Math.min(1, 800 / Math.max(width, height));
    const canvas = make('canvas', { width: Math.round(width * scale), height: Math.round(height * scale) });
    canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
    const data = new FormData();
    data.append('photo', await new Promise((done) => { canvas.toBlob(done, 'image/png'); }), 'image.png');
    data.append('use', use);
    return (await send('logo-add', data)).logo;
  };
  const setImage = (field, src) => {
    const image = $('img', field);
    $('[data-key=photo]', field).value = src;
    image.src = src;
    image.hidden = !src;
    const off = $('[data-image-off]', field);
    if (off) off.hidden = !src;
  };
  itemForm.addEventListener('change', ({ target }) => {
    const [file] = (target.matches('[data-image]') && target.files) || [];
    if (!file) return;
    attempt(async () => { setImage(target.closest('.image-field'), await sendImage(file, target.dataset.image)); });
    target.value = '';
  });
  itemForm.addEventListener('click', ({ target }) => {
    if (target.closest('[data-image-off]')) setImage(target.closest('.image-field'), '');
  });

  const logoFile = $('[data-logo-file]', itemForm);
  if (logoFile) {
    const { logo } = itemForm.elements;
    const image = $('[data-logo]', itemForm);
    const old = $('[data-logo-old]', itemForm);
    logoFile.addEventListener('change', () => attempt(async () => {
      const [file] = logoFile.files;
      logoFile.value = '';
      if (!file) return;
      logo.value = await sendImage(file, 'logo');
      image.src = `/media/${logo.value}-208.webp`;
      old.hidden = false;
      say('Logo siap. Klik Terbitkan untuk memakainya.');
    }));
    old.addEventListener('click', () => { logo.value = ''; image.src = '/assets/img/logo-bird.webp'; old.hidden = true; });
  }

  let saved = JSON.stringify(collect());
  const save = async (published) => {
    const buttons = $$('[data-save], [data-look]', itemForm);
    buttons.forEach((node) => { node.disabled = true; });
    error.hidden = true;
    const data = collect();
    try {
      const { name } = await send('item-save', { kind: itemForm.dataset.item, name: itemForm.dataset.name, published, data });
      saved = JSON.stringify(data);
      itemForm.dataset.name = name;
      return true;
    } catch (problem) {
      error.textContent = problem.message;
      error.hidden = false;
      error.scrollIntoView({ block: 'nearest' });
      return false;
    } finally {
      buttons.forEach((node) => { node.disabled = false; });
    }
  };
  const { item } = itemForm.dataset;
  const address = () => `/admin/?p=${item}${itemForm.dataset.name === 'site' ? '' : `&name=${itemForm.dataset.name}`}`;
  $$('[data-save]', itemForm).forEach((node) => node.addEventListener('click', async () => {
    const published = node.dataset.save === '1';
    if (!await save(published)) return;
    sessionStorage.setItem('say', published ? 'Sudah tayang di website' : 'Draf tersimpan');
    location.href = address();
  }));
  $('[data-look]', itemForm).addEventListener('click', async () => {
    const view = window.open('', 'eit-preview');
    if (await save(false)) {
      history.replaceState(null, '', address());
      view.location = `/admin/?p=preview&kind=${item}&name=${itemForm.dataset.name}${item === 'reviews' ? '#reviews' : ''}`;
    } else view.close();
  });
  itemForm.addEventListener('submit', (event) => event.preventDefault());
  addEventListener('beforeunload', (event) => { if (!leaving && JSON.stringify(collect()) !== saved) event.preventDefault(); });
}
if (sessionStorage.getItem('say')) {
  say(sessionStorage.getItem('say'));
  sessionStorage.removeItem('say');
}

// ---------- Article ----------
const editor = $('[data-article]');
if (editor) {
  const body = $('[data-body]');
  const { title, summary, photo, day } = editor.elements;
  const error = $('.error', editor);
  const state = () => JSON.stringify([title.value, summary.value, photo.value, day.value, body.innerHTML]);
  document.execCommand('defaultParagraphSeparator', false, 'p');
  if (!body.innerHTML.trim()) body.innerHTML = '<p><br></p>';
  let saved = state();

  const preview = $('[data-preview]');
  const showPreview = () => { preview.hidden = editor.dataset.article === '0' || !photo.value; };
  showPreview();

  let spot;  // the place of the cursor, kept while a window is open
  document.addEventListener('selectionchange', () => {
    const selection = getSelection();
    if (selection.rangeCount && body.contains(selection.anchorNode)) spot = selection.getRangeAt(0).cloneRange();
  });
  const back = () => {
    body.focus();
    if (spot) { const selection = getSelection(); selection.removeAllRanges(); selection.addRange(spot); }
  };
  const run = (command, value) => { back(); document.execCommand(command, false, value); };

  const tools = {
    h2: () => run('formatBlock', '<h2>'), h3: () => run('formatBlock', '<h3>'), p: () => run('formatBlock', '<p>'),
    quote: () => run('formatBlock', '<blockquote>'), bold: () => run('bold'), italic: () => run('italic'),
    ul: () => run('insertUnorderedList'), ol: () => run('insertOrderedList'), undo: () => run('undo'),
    link: () => {
      const old = spot?.startContainer.parentElement?.closest('a')?.getAttribute('href');
      if (!old && (!spot || spot.collapsed)) { say('Pilih dulu teks yang mau dijadikan tautan', true); return; }
      const address = prompt('Alamat tautan (kosongkan untuk menghapus tautan)', old || 'https://');
      if (address === null) return;
      if (!address.trim() || address === 'https://') run('unlink');
      else run('createLink', /^(https?:|mailto:|tel:|\/|#)/i.test(address.trim()) ? address.trim() : `https://${address.trim()}`);
    },
    image: async () => {
      const [chosen] = await pickPhotos(false);
      if (!chosen) return;
      const image = make('img', { src: chosen.thumb, alt: chosen.alt });
      const block = spot && [...body.children].find((child) => child.contains(spot.startContainer));
      if (block) block.after(image); else body.append(image);
      if (!image.nextElementSibling) image.after(make('p', {}, make('br')));
    },
  };
  $$('[data-tool]').forEach((tool) => {
    tool.addEventListener('mousedown', (event) => event.preventDefault());
    tool.addEventListener('click', () => tools[tool.dataset.tool]());
  });

  // Pasted text keeps headings, lists and links; the server removes all other formatting
  body.addEventListener('paste', (event) => {
    if (event.clipboardData.files.length && !event.clipboardData.types.includes('text/html')) {
      event.preventDefault();
      say('Pakai tombol Foto untuk menambah gambar', true);
      return;
    }
    const html = event.clipboardData.getData('text/html');
    if (!html) return;
    event.preventDefault();
    const page = new DOMParser().parseFromString(html, 'text/html');
    $$('script, style, meta, link, img, svg, iframe, title', page).forEach((node) => node.remove());
    $$('*', page).forEach((node) => [...node.attributes].forEach(({ name }) => { if (name !== 'href') node.removeAttribute(name); }));
    $$('span, font', page).forEach((node) => node.replaceWith(...node.childNodes));
    document.execCommand('insertHTML', false, page.body.innerHTML);
  });
  body.addEventListener('drop', (event) => { if (event.dataTransfer.files.length) event.preventDefault(); });

  $('[data-main-photo]').addEventListener('click', async (event) => {
    const [chosen] = await pickPhotos(false);
    if (!chosen) return;
    photo.value = chosen.id;
    const holder = $('[data-main-photo]');
    $('img', holder)?.remove();
    holder.prepend(make('img', { src: chosen.thumb, alt: '' }));
    if (chosen.w < 1200) say('Foto ini agak kecil. Untuk foto utama sebaiknya minimal 1200 piksel.', true);
  });

  const buttons = $$('[data-save]', editor);
  const save = async (published) => {
    buttons.forEach((node) => { node.disabled = true; });
    error.hidden = true;
    const sent = state();
    try {
      const result = await send('article-save', {
        id: editor.dataset.article, title: title.value, summary: summary.value, photo: photo.value, day: day.value, body: body.innerHTML, published,
      });
      saved = sent;
      editor.dataset.article = result.id;
      history.replaceState(null, '', `/admin/?p=article&id=${result.id}`);
      preview.href = `/admin/?p=preview&id=${result.id}`;
      showPreview();
      $('[data-state]').textContent = published ? 'Tayang' : 'Draf';
      $('[data-state]').classList.toggle('on', published);
      buttons[0].textContent = published ? 'Simpan perubahan' : 'Terbitkan';
      buttons[1].textContent = published ? 'Tarik jadi draf' : 'Simpan draf';
      const view = $('[data-view]');
      view.href = result.url;
      view.hidden = !published;
      say(published ? 'Artikel sudah tayang' : 'Draf tersimpan');
    } catch (problem) {
      error.textContent = problem.message;
      error.hidden = false;
      error.scrollIntoView({ block: 'nearest' });
    }
    buttons.forEach((node) => { node.disabled = false; });
  };
  buttons.forEach((node) => node.addEventListener('click', () => save(node.dataset.save === '1')));
  editor.addEventListener('submit', (event) => event.preventDefault());
  addEventListener('beforeunload', (event) => { if (!leaving && state() !== saved) event.preventDefault(); });
}
