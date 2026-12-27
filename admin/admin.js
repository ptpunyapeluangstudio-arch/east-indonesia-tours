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
  attempt(() => send(button.dataset.post, { id: button.dataset.id }));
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

const pickPhotos = (many) => new Promise((done) => {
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
  const dialog = openDialog(false, make('h2', { textContent: 'Pilih foto' }), area, list,
    make('div', { className: 'dialog-end' }, button('Batal', 'btn plain', () => dialog.close()), use));
  dialog.addEventListener('close', () => done([]));
  dropArea(area, (photo) => add(photo, true).click());
  attempt(async () => (await send('photo-list')).photos.forEach((photo) => add(photo)));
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

// ---------- Article ----------
let leaving = false;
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
