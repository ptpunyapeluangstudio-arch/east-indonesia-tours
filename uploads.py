#!/usr/bin/env python3
"""Prepares the photos that articles use. Run it before build.py (needs Pillow).

Every photo in src/uploads/ that is used in an article gets the same small AVIF and
WebP files as the other photos, without the location and camera data of the original.
Files that already exist are not made again; files that are no longer used are removed.
"""
import hashlib
import json
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from PIL import Image, ImageOps

import articles

ROOT = Path(__file__).parent
SOURCE, PHOTOS, SHARE = ROOT / 'src/uploads', ROOT / 'public/assets/img/photos', ROOT / 'public/assets/img/og'
Image.MAX_IMAGE_PIXELS = 80_000_000


def prepare(name):
    source = SOURCE / name
    key = f'up-{articles.slug(source.stem)[:40]}-{hashlib.sha256(source.read_bytes()).hexdigest()[:8]}'
    image = ImageOps.exif_transpose(Image.open(source))
    if image.mode != 'RGB':  # transparent parts become white
        image = image.convert('RGBA')
        image = Image.alpha_composite(Image.new('RGBA', image.size, 'white'), image).convert('RGB')
    widths = []
    for width in (400, 800, 1200, 1600):
        width = min(width, image.width)
        if not widths or width >= widths[-1] * 1.15:
            widths.append(width)
    height = round(widths[-1] * image.height / image.width)
    for width in widths:
        webp, avif = (PHOTOS / f'{key}-{width}.{kind}' for kind in ('webp', 'avif'))
        if not (webp.exists() and avif.exists()):
            small = image.resize((width, max(1, round(width * image.height / image.width))), Image.LANCZOS)
            small.info.clear()
            small.save(webp, quality=66 if width < 1000 else 58, method=6)
            small.save(avif, quality=52 if width < 1000 else 46, speed=6)
    share = SHARE / f'{key}.jpg'
    if not share.exists():
        width = min(1200, image.width)
        cover = ImageOps.fit(image, (width, max(1, round(width * .525))))
        cover.info.clear()
        cover.save(share, quality=72, optimize=True)
    return key, {'caption': '', 'alt': '', 'w': widths[-1], 'h': height, 'widths': widths}


def attempt(name):
    try:
        return name, prepare(name)
    except Exception as error:  # one broken photo must not stop the website
        print(f'::error::Photo {name} skipped: {error}')
        return name, None


used = sorted(set().union(*(articles.images(p) for p in (ROOT / 'src/articles').glob('*.json'))))
with ThreadPoolExecutor(3) as pool:
    done = {name: result for name, result in pool.map(attempt, used) if result}
(ROOT / 'src/uploads.json').write_text(json.dumps({n: {'name': k, **v} for n, (k, v) in done.items()}, indent=1) + '\n')

keep = {f"{key}-{width}" for key, photo in done.values() for width in photo['widths']}
for file in PHOTOS.glob('up-*'):
    if file.stem not in keep:
        file.unlink()
for file in SHARE.glob('up-*'):
    if file.stem not in {key for key, _ in done.values()}:
        file.unlink()
print(f'{len(done)} of {len(used)} article photos ready')
