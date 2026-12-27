"""Reads the articles that are written in the admin panel (Pages CMS).

One JSON file per article in src/articles/. The text comes from an online editor,
so only the HTML in ALLOWED reaches the website.
"""
import json
import re
import unicodedata
from datetime import date
from html import escape
from html.parser import HTMLParser

ALLOWED = {'p', 'h2', 'h3', 'strong', 'em', 'a', 'ul', 'ol', 'li', 'blockquote', 'br',
           'table', 'thead', 'tbody', 'tr', 'th', 'td'}
RENAME = {'h1': 'h2', 'h4': 'h3', 'h5': 'h3', 'h6': 'h3', 'b': 'strong', 'i': 'em'}
SKIP = {'script', 'style', 'iframe', 'object', 'svg', 'template', 'noscript', 'textarea', 'select'}
SAFE_LINK = re.compile(r'(https?://|mailto:|tel:|/(?!/)|#)', re.I)


def plain(text):
    """The build fills in {{...}} and [[...]], so an article may not contain them."""
    return re.sub(r'\{(?=\{)|\[(?=\[)', '', str(text)).strip()


class Cleaner(HTMLParser):
    def __init__(self, picture):
        super().__init__(convert_charrefs=True)
        self.picture, self.html, self.open, self.skip = picture, [], [], 0

    def handle_starttag(self, tag, attrs):
        tag, attrs = RENAME.get(tag, tag), dict(attrs)
        if tag in SKIP:
            self.skip += 1
        elif self.skip:
            return
        elif tag == 'img':
            self.html.append(self.picture(attrs.get('src') or '', plain(attrs.get('alt') or '')))
        elif tag == 'br':
            self.html.append('<br>')
        elif tag == 'a':
            href = (attrs.get('href') or '').strip()
            if SAFE_LINK.match(href):
                self.html.append(f'<a href="{escape(plain(href))}">')
                self.open.append(tag)
        elif tag in ALLOWED:
            if tag not in ('strong', 'em') and 'p' in self.open:  # a new block ends the paragraph
                self.handle_endtag('p')
            self.html.append(f'<{tag}>')
            self.open.append(tag)

    def handle_endtag(self, tag):
        tag = RENAME.get(tag, tag)
        if tag in SKIP:
            self.skip = max(0, self.skip - 1)
        elif not self.skip and tag in self.open:
            while self.open:
                last = self.open.pop()
                self.html.append(f'</{last}>')
                if last == tag:
                    break

    def handle_data(self, text):
        if not self.skip:
            self.html.append(escape(text, quote=False))

    def result(self):
        self.close()
        html = ''.join(self.html) + ''.join(f'</{tag}>' for tag in reversed(self.open))
        html = re.sub(r'<(p|h2|h3|li|blockquote)>(\s|&nbsp;|\xa0|<br>)*</\1>', '', plain(html))
        return re.sub(r'(</(?:p|h2|h3|ul|ol|li|blockquote|table)>)(?=<)', r'\1\n', html)


def slug(text):
    text = unicodedata.normalize('NFKD', text).encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', '-', text).strip('-')


def images(path):
    """Names of the uploaded photos that an article on the website uses. Drafts stay private."""
    text = path.read_text()
    try:
        if json.loads(text).get('published') is not True:
            return set()
    except (ValueError, AttributeError):  # build.py reports the broken file
        return set()
    return {name for name in re.findall(r'/uploads/([^"\\?#<>]+?\.(?:jpe?g|png|webp))', text, re.I)}


def read_article(path, photo_name, picture):
    """photo_name turns "/uploads/x.jpg" into the name of a prepared photo, picture into HTML."""
    data = json.loads(path.read_text())
    if data.get('published') is not True:
        return None
    title, summary = plain(data['title']), plain(data['summary'])
    day = date.fromisoformat(str(data['date'])[:10])
    cleaner = Cleaner(picture)
    cleaner.feed(data['text'])
    text = cleaner.result()
    if not (title and summary and text):
        raise ValueError('title, summary or text is empty')
    return {'slug': slug(path.stem), 'title': title, 'summary': summary, 'date': day, 'text': text,
            'photo': photo_name(data.get('photo') or ''), 'alt': plain(data.get('photo_alt') or title)}
