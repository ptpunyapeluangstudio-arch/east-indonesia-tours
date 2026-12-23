"""Copies public/ into a folder that GitHub Pages can serve.

    python3 pages.py FOLDER

GitHub Pages ignores _headers and _redirects, so this script puts noindex in the
pages and writes a small forwarding page for every old address. Until "live" is
true in src/site.json the site sits in a subfolder, so links get that prefix.
"""
import json
import re
import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).parent
DOMAIN = 'eastindonesiatours.com'
LIVE = json.loads((ROOT / 'src/site.json').read_text())['live']
BASE = '' if LIVE else '/east-indonesia-tours'
NOINDEX = '<meta name="robots" content="noindex">'


def prefix(text):
    """Puts BASE in front of every address that starts with one slash."""
    def attribute(match):
        name, value = match.groups()
        return f'{name}="' + re.sub(r'(^|, )/(?!/)', rf'\1{BASE}/', value) + '"'
    return re.sub(r'\b(href|src|srcset|imagesrcset)="(/[^"]*)"', attribute, text)


def forward(target):
    return (f'<!DOCTYPE html>\n<html lang="en">\n<head>\n<meta charset="utf-8">\n<title>This page has moved</title>\n'
            f'<link rel="canonical" href="https://{DOMAIN}{target}">\n'
            f'<meta http-equiv="refresh" content="0; url={BASE}{target}">\n{"" if LIVE else NOINDEX}\n</head>\n'
            f'<body><a href="{BASE}{target}">This page has moved</a></body>\n</html>\n')


out = Path(sys.argv[1])
shutil.copytree(ROOT / 'public', out, dirs_exist_ok=True, ignore=shutil.ignore_patterns('_headers', '_redirects'))
(out / '.nojekyll').touch()
if LIVE:
    (out / 'CNAME').write_text(DOMAIN + '\n')

for page in out.rglob('*.html'):
    text = prefix(page.read_text())
    if not LIVE:
        text = text.replace('</title>', f'</title>\n  {NOINDEX}', 1)
    page.write_text(text)
script = out / 'assets/js/main.js'
script.write_text(prefix(script.read_text()))

for line in (ROOT / 'public/_redirects').read_text().splitlines():
    if line.startswith('/') and '*' not in line:
        old, target = line.split()[:2]
        page = out / old.strip('/') / 'index.html'
        page.parent.mkdir(parents=True, exist_ok=True)
        page.write_text(forward(target))
