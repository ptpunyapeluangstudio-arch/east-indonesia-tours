"""Finds the texts and photos of a finished page that can be changed in the dashboard.

A slot is {id, tag, text, at, html}: "html" is found at byte "at" of the page, "text" is what people edit.
In "text" a new line is <br>, **bold** is <strong> and [jumlah paket] the number of tours. admin/lib/texts.php writes
the new HTML. The id comes from the original text, so an edit never ends up at another text when a page changes.
"""
import re
from hashlib import md5
from html import unescape

BLOCK = r'<(h[1-3]|p|li|dt|dd|summary)\b([^>]*)>(.*?)</\1>'
COUNT = re.compile(r'<!--count-->\d+<!--/count-->')
# What has its own place in the dashboard, or belongs to the design
LOCKED = [r'<nav\b.*?</nav>', r'<form\b.*?</form>', r'<svg class="island-map".*?</svg>', r'<ul class="(?:contact-list|link-list|partners)">.*?</ul>',
          r'<h2 class="(?:partners-title|visually-hidden)">.*?</h2>', r'<figure class="quote.*?</figure>', r'<p class="link-row">.*?</p>', r'<p class="more">.*?</p>',
          r'<!--(tours|picked|gallery) .*?<!--/\1-->', r'<p class="center"><a class="btn.*?</p>', r'<ol class="crumbs">.*?</ol>', r'<time.*?</time>']
PHOTO = r'<picture\b.*?</picture>'
FIGURE = r'<li(?: class="[^"]*")?><figure>.*?</figure></li>'


def plain(html):
    """The text to edit, or None when there is more in it than text."""
    text = COUNT.sub('[jumlah paket]', re.sub(r'\s+', ' ', html.strip()))
    text = re.sub(r'<span class="nowrap">(.*?)</span>', r'\1', re.sub(r'\s*<br>\s*', '\n', text))
    text = re.sub(r'<strong>(.*?)</strong>', r'**\1**', text)
    return None if '<' in text else unescape(text)


def leaf(inner):
    """Start, end and text of the words in a block: without the icon before them or the link around them."""
    start, end = 0, len(inner)
    for wrap in (r'\s*<svg.*?</svg>\s*', r'<(span|a)(?: [^>]*)?>(?=[^\n]*</\1>\s*$)'):
        if found := re.match(wrap, inner[start:end], re.S):
            start += found.end()
            if found.re.groups:
                end = inner.rindex(f'</{found[1]}>')
    return start, end, plain(inner[start:end])


def slots(html, skip=()):
    """All slots in document order, with their place as character positions."""
    locked = [m.span() for rule in LOCKED for m in re.finditer(rule, html, re.S)] + list(skip)
    free = lambda at: not any(a <= at < b for a, b in locked)
    found = []

    def texts_in(start, end):
        for m in re.compile(BLOCK, re.S).finditer(html, start, end):
            if not free(m.start()):
                continue
            a, b, text = leaf(m[3])
            if text is None:
                texts_in(m.start(3), m.end(3))
            elif text and free(m.start(3) + a):
                css = re.search(r'class="([\w-]+)', m[2])
                found.append({'tag': css[1] if css and css[1] != 'center' else m[1], 'text': text, 'span': (m.start(3) + a, m.start(3) + b)})

    figures = [m.span() for m in re.finditer(FIGURE, html, re.S) if free(m.start())]
    locked += figures
    texts_in(0, len(html))
    for m in re.finditer(r'<section class="(?:hero|band)[^>]*>\s*' + PHOTO, html, re.S):
        found.append({'tag': 'hero', 'span': m.span()})
        locked.append(m.span())
    found += [{'tag': 'figure', 'span': span} for span in figures]
    found += [{'tag': 'photo', 'span': m.span()} for m in re.finditer(PHOTO, html, re.S) if free(m.start())]

    seen = {}
    for slot in sorted(found, key=lambda s: s['span']):
        a, b = slot.pop('span')
        slot['html'] = html[a:b]
        if 'text' not in slot:
            slot['photo'] = re.search(r'/photos/([\w-]+?)-\d+\.avif', slot['html'])[1]
        key = f"{slot['tag']} {slot.get('text') or slot['photo']}"
        seen[key] = seen.get(key, 0) + 1
        slot['id'] = 't' + md5(f'{key} {seen[key]}'.encode()).hexdigest()[:9]
        slot['at'] = a
        yield slot


def page(html, common):
    """Slots of a page by section. Texts that are in shared() are left out."""
    first, last = html.index('<main'), html.index('</main>')
    main = html[first:last]
    skip = []
    for group in common['groups']:
        for slot in group['slots']:
            whole = slot['before'] + slot['html'] + slot['after']
            skip += [(m.start(), m.end()) for m in re.finditer(re.escape(whole), main)]
    groups = []
    starts = [m.start() for m in re.finditer(r'<section\b|<div class="section', main)] + [len(main)]
    for slot in slots(main, skip):
        number = max((n for n, start in enumerate(starts) if start <= slot['at']), default=-1)
        if not groups or groups[-1]['number'] != number:
            groups.append({'number': number, 'slots': []})
        slot['at'] = len(html[:first + slot['at']].encode())
        groups[-1]['slots'].append(slot)
    for group in groups:
        del group['number']
        group['title'] = next((s['text'].replace('\n', ' ') for s in group['slots'] if s['tag'] in ('h1', 'h2')), '')
        if not group['title']:
            group['title'] = 'Ajakan di bawah halaman' if group['slots'][0]['tag'] == 'hero' else 'Angka penting'
    title = unescape(re.search('<title>(.*?)</title>', html)[1])
    description = unescape(re.search('name="description" content="(.*?)"', html)[1])
    return {'seo_title': title, 'seo_text': description, 'groups': groups}


def shared(blocks, layout):
    """Texts that are the same on several pages. They are found by their HTML."""
    footer = re.search(r'<p class="footer-about">.*?</p>', layout)[0]
    groups = []
    for title, html in {**blocks, 'Kaki halaman': footer}.items():
        html = tidy(html)
        found = []
        for slot in slots(html):
            if slot['tag'] == 'hero':
                continue
            at = slot.pop('at')
            end = at + len(slot['html'])
            # With a bit of the page around it, it is found only there. Around a photo: until the link of its card
            a, b = (html.rfind('<', 0, at), html.index('>', end)) if 'text' in slot else (at, html.index('>', html.index('<a ', end)))
            slot.update(before=html[a:at], after=html[end:b + 1])
            found.append(slot)
        groups.append({'title': title, 'slots': found})
    return {'title': 'Bagian bersama', 'groups': groups}


def tidy(html):
    return '\n'.join(line.rstrip() for line in html.strip().split('\n'))
