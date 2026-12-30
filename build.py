#!/usr/bin/env python3
"""Builds the static site in public/ from the content in src/.

Usage: python3 build.py   (standard library only)

src/layout.html   header, footer and <head> shared by every page
src/pages/*.html  one file per page: "key: value" lines, a blank line, then HTML
src/tours/*.md    one file per tour, see the README for the format
src/shared/*.html blocks used on more than one page
src/photos.json   caption, alt text and size of every photo
src/reviews.json  testimonials and partner logos
src/places.json   coordinates for the route maps, src/land.json holds the coastlines
src/site.json     launch switch, Google Analytics ID and Search Console token
"""
import json
import re
from html import escape
from pathlib import Path
from urllib.parse import quote

import maps
import texts

ROOT = Path(__file__).parent
SRC, OUT = ROOT / 'src', ROOT / 'public'
ADMIN = ROOT / 'admin/data'  # what the dashboard needs to know about the site
SITE = 'https://eastindonesiatours.com'
WHATSAPP = 'https://wa.me/628114616461'
VERSION = '48'  # raise after every change to the CSS, JS or icons

REGIONS = {
    'sulawesi': 'Sulawesi',
    'kalimantan': 'Kalimantan',
    'moluccas': 'Moluccas',
    'papua': 'Papua',
    'combination': 'Island combinations',
}
MEALS = {'B': 'Breakfast', 'L': 'Lunch', 'D': 'Dinner'}
PHOTOS = json.loads((SRC / 'photos.json').read_text())
REVIEWS = json.loads((SRC / 'reviews.json').read_text())
CONFIG = json.loads((SRC / 'site.json').read_text())


# ---------- Content ----------

def read_fields(text):
    """Splits a file into its "key: value" lines and the body below them."""
    head, _, body = text.partition('\n\n')
    fields = dict(line.split(': ', 1) for line in head.strip().split('\n') if ': ' in line)
    return fields, body.strip()


def read_tour(path):
    head, *days = re.split(r'^## ', path.read_text(), flags=re.M)
    tour, _ = read_fields(head)
    tour['slug'] = path.stem
    tour['url'] = f'/tours/{path.stem}/'
    for key, separator in (('highlights', '; '), ('route', ', '), ('photos', ', '), ('islands', ', '), ('included', '; ')):
        tour[key] = tour[key].split(separator) if key in tour else []
    for key in ('difficulty', 'season', 'faq'):
        tour[key] = tuple(part.strip() for part in tour[key].split('|', 1))
    tour['itinerary'] = []
    for day in days:
        first, text = day.strip().split('\n', 1)
        number, title, meals, stay = (part.strip() for part in first.split('|'))
        tour['itinerary'].append({'day': number, 'title': title, 'meals': meals, 'stay': stay, 'text': text.strip()})
    return tour


TOURS = sorted((read_tour(p) for p in (SRC / 'tours').glob('*.md')), key=lambda t: (int(t['days']), t['title']))
TOUR = {tour['slug']: tour for tour in TOURS}


# ---------- Components (used in pages as {{name argument}}) ----------

def icon(name):
    brand = ' icon-brand' if name.startswith('b-') else ''
    return f'<svg class="icon{brand}" aria-hidden="true"><use href="/assets/icons.svg?v={VERSION}#{name}"/></svg>'


def photo(name, sizes='(min-width: 900px) 560px, 92vw', css='', eager=False):
    p = PHOTOS[name]
    base = f'/assets/img/photos/{name}'
    avif, webp = (', '.join(f'{base}-{w}.{kind} {w}w' for w in p['widths']) for kind in ('avif', 'webp'))
    loading = 'fetchpriority="high"' if eager else 'loading="lazy" decoding="async"'
    css = f' class="{css}"' if css else ''
    return (f'<picture{css}><source type="image/avif" srcset="{avif}" sizes="{sizes}">'
            f'<img src="{base}-{p["widths"][-1]}.webp" srcset="{webp}" sizes="{sizes}" '
            f'width="{p["w"]}" height="{p["h"]}" alt="{escape(p["alt"])}" {loading}></picture>')


def figure(name, css='', sizes=''):
    if not sizes:  # width at which the photo fills its place in the gallery, also when it is cropped
        width, height = (620, 430) if css == 'big' else (620, 210) if css == 'wide' else (300, 210)
        width = max(width, round(height * PHOTOS[name]['w'] / PHOTOS[name]['h']))
        sizes = f'(min-width: 900px) {width}px, (min-width: 640px) 46vw, 92vw'
    if css == 'wide' and PHOTOS[name].get('face_high'):
        css = 'wide face-high'
    css = f' class="{css}"' if css else ''
    return f'<li{css}><figure>{photo(name, sizes)}<figcaption>{escape(PHOTOS[name]["caption"])}</figcaption></figure></li>\n'


def best_first(names):
    """Moves the photo that can be shown largest to the front."""
    best = max(names, key=lambda n: (not PHOTOS[n].get('soft'), PHOTOS[n]['widths'][-1] >= 1200))
    return [best, *(n for n in names if n != best)]


# Blocks that each fill whole rows of the four-column gallery, by number of photos
BLOCKS = [('big', '', '', 'wide'), ('wide', '', ''), ('', '', 'big', 'wide'), ('', 'wide', '')]


def figures(names):
    """A gallery without holes: takes blocks in turn and never leaves a single photo over."""
    names, html, turn = names.split(), '', 0
    while names:
        block = BLOCKS[turn % 4]
        if len(names) - len(block) in (1, -1, -2):
            block = {2: ('wide', 'wide'), 3: BLOCKS[1], 4: BLOCKS[0], 5: BLOCKS[1]}[len(names)]
        chosen, names, turn = names[:len(block)], names[len(block):], turn + 1
        large = max(block)  # "wide" sorts after "big"
        large = 'big' if 'big' in block else large
        first, *rest = best_first(chosen)
        if block[-1] == 'wide' and PHOTOS[rest[-1]]['widths'][-1] < 800:
            rest.reverse()  # too small for the wide place
        rest = iter(rest)
        spot = block.index(large)
        html += ''.join(figure(first if i == spot else next(rest), css) for i, css in enumerate(block))
    return html


def tour_figures(names):
    return ''.join(figure(n, sizes='(min-width: 900px) 500px, 92vw') for n in best_first(names))


def tour_card(tour):
    label = ' + '.join(tour['islands']) or REGIONS[tour['region']]
    return f'''<li class="card">
  {photo(tour['photo'], '(min-width: 1000px) 380px, (min-width: 640px) 46vw, 92vw')}
  <p class="card-days">{tour['days']} days</p>
  <div class="card-body">
    <p class="card-label">{escape(label)} <span>{tour['difficulty'][0]}</span></p>
    <h3><a href="{tour['url']}">{escape(tour['title'])}</a></h3>
    <p>{escape(tour['summary'])}</p>
  </div>
</li>
'''


# The comments show the dashboard where the tours are, see fill_page() in admin/lib/site.php
def region_tours(region):
    return f'<!--tours {region}-->\n' + ''.join(tour_card(t) for t in TOURS if t['region'] == region) + '<!--/tours-->'


def picked_tours(slugs):
    return f'<!--picked {slugs}-->\n' + ''.join(tour_card(TOUR[s]) for s in slugs.split()) + '<!--/picked-->'


def article_card(url, name, title, text):
    return f'''<li class="card">
  {photo(name, '(min-width: 1000px) 380px, (min-width: 640px) 46vw, 92vw')}
  <div class="card-body">
    <h3><a href="{url}">{escape(title)}</a></h3>
    <p>{escape(text)}</p>
  </div>
</li>
'''


def expedition(title, length, route, name):
    """A route without a page of its own yet: the card opens the quote form with the title filled in."""
    wish = quote(f'{title} ({length})')
    return f'''<li class="card">
  {photo(name, '(min-width: 1100px) 300px, (min-width: 640px) 46vw, 80vw')}
  <p class="card-days">{length}</p>
  <div class="card-body">
    <h3><a href="/request-a-quote/?tour={wish}">{escape(title)}</a></h3>
    <p>{escape(route)}</p>
    <p class="more">Request this itinerary {icon("i-arrow-right")}</p>
  </div>
</li>'''


def quote_band(name, text='Share your dates and wishes. Get a custom route and honest quotation built by people who call these islands home.'):
    return expand((SRC / 'shared/quote-band.html').read_text().replace('[photo]', name).replace('[text]', text))


# review(), reviews() and partners() in admin/lib/reviews.php write the same HTML
def review(item, large=False):
    face = f'<img src="{item["photo"]}" width="56" height="56" alt="" loading="lazy" decoding="async">' if item['photo'] else ''
    return f'''<figure class="quote{' quote-large' if large else ''}">
  <blockquote><p>{escape(item['text'], quote=False)}</p></blockquote>
  <figcaption>{face}<span><strong class="notranslate">{escape(item['name'])}</strong> {escape(item['from'])}</span></figcaption>
</figure>'''


def reviews(_):
    return ('<div class="quotes swipe" tabindex="0" role="group" aria-label="Guest reviews">\n'
            + ''.join(review(item) + '\n' for item in REVIEWS['quotes']) + '</div>')


def partners(_):
    logos = ''.join(f'<li><img src="{p["logo"]}" width="{p["w"]}" height="{p["h"]}" alt="{escape(p["name"])}" loading="lazy" decoding="async"></li>\n'
                    for p in REVIEWS['partners'])
    return f'<h2 class="partners-title">Memberships and support</h2>\n<ul class="partners">\n{logos}</ul>'


def shared(name):
    """A block of HTML used on more than one page."""
    return lambda _: expand((SRC / 'shared' / f'{name}.html').read_text())


COMPONENTS = {
    'article': lambda arg: article_card(*arg.split('|')),
    'guides': shared('guides'),
    'reasons': shared('reasons'),
    'steps': shared('steps'),
    'articles': shared('articles'),
    'main_quote': lambda size: review(REVIEWS['main'], size == 'large'),
    'quotes': reviews,
    'partners': partners,
    'quote_form': shared('quote-form'),
    'quote_band': lambda arg: quote_band(*arg.split('|')),
    'expedition': lambda arg: expedition(*arg.split('|')),
    'agents': shared('agents'),
    'icon': icon,
    'photo': lambda arg: photo(*arg.split('|')),
    'figures': figures,
    'region_tours': region_tours,
    'picked_tours': picked_tours,
    'island_map': maps.island_map,
    'region_map': maps.region_map,
    'tour_count': lambda _: f'<!--count-->{len(TOURS)}<!--/count-->',
    'whatsapp': lambda text: WHATSAPP + (f'?text={quote(text)}' if text else ''),
}


def expand(html):
    return re.sub(r'\{\{(\w+)(?: ([^}]*))?\}\}', lambda m: COMPONENTS[m[1]](m[2] or ''), html)


# ---------- Page parts ----------

def breadcrumbs(trail):
    links = ''.join(f'<li><a href="{url}">{escape(name)}</a></li>' for name, url in trail[:-1])
    return f'<nav aria-label="Breadcrumb"><ol class="crumbs">{links}<li aria-current="page">{escape(trail[-1][0])}</li></ol></nav>'


def quote_url(tour):
    return f"/request-a-quote/?tour={quote(tour['title'])}"


def hero(page, trail, actions=''):
    """Large photo behind the page title. Photos of 1200px and up fill the full width.
    "hero: people" in a page keeps people in the photo clear of the menu and the text,
    "hero: scene" does the same for something in the middle of the photo, such as a ship.
    "hero: scene hero-left" is for a photo with its subject on the left, which moves it out from behind the text."""
    wide = PHOTOS[page['photo']]['widths'][-1] >= 1200
    sizes = '100vw' if wide else '(min-width: 900px) 62vw, 100vw'
    if page.get('hero', '').startswith('scene'):  # taller than wide on a phone, so the photo is scaled up
        sizes = '(min-width: 900px) 73vw, 170vw'
    return f'''<section class="hero{' hero-wide' if wide else ''}{' hero-' + page['hero'] if page.get('hero') else ''}">
  {photo(page['photo'], sizes, 'hero-photo', eager=True)}
  <div class="container hero-copy">
    {breadcrumbs(trail)}
    <p class="eyebrow">{escape(page['eyebrow'])}</p>
    <h1>{escape(page.get('heading', page['title']))}</h1>
    <p class="lead">{escape(page['lead'])}</p>
    {actions}
  </div>
</section>
'''


def breadcrumb_data(trail):
    return {
        '@type': 'BreadcrumbList',
        'itemListElement': [{'@type': 'ListItem', 'position': i, 'name': name, 'item': SITE + url}
                            for i, (name, url) in enumerate(trail, 1)],
    }


def day_item(day):
    meals = ', '.join(MEALS[m] for m in day['meals'])
    facts = (f'<li>{icon("i-utensils")} {meals}</li>' if meals else '') + \
            (f'<li>{icon("i-bed")} {escape(day["stay"])}</li>' if day['stay'] else '')
    label = 'Days' if '-' in day['day'] else 'Day'
    return f'''<li>
  <p class="day-number">{label} {day['day'].replace('-', '&ndash;')}</p>
  <h3>{escape(day['title'])}</h3>
  <p>{escape(day['text'], quote=False)}</p>
  {f'<ul class="day-facts">{facts}</ul>' if facts else ''}
</li>
'''


def related(tour):
    """Three other tours from the same region, closest in length."""
    others = [t for t in TOURS if t['region'] == tour['region'] and t is not tour]
    others.sort(key=lambda t: abs(int(t['days']) - int(tour['days'])))
    return others[:3]


def meal_count(tour):
    """For example "6 breakfasts, 4 lunches and 3 dinners", counted from the itinerary."""
    total = dict.fromkeys(MEALS, 0)
    for day in tour['itinerary']:
        first, _, last = day['day'].partition('-')
        for meal in day['meals']:
            total[meal] += int(last or first) - int(first) + 1
    plural = {'B': 'breakfast', 'L': 'lunch', 'D': 'dinner'}
    parts = [f"{n} {plural[m]}{'' if n == 1 else 'es' if m == 'L' else 's'}" for m, n in total.items() if n]
    return ' and '.join([', '.join(parts[:-1]), parts[-1]] if len(parts) > 1 else parts)


def included(tour):
    meals = meal_count(tour)
    return ['Accommodation as described in the itinerary',
            f'Meals: {meals}' if meals else 'Meals as listed in your quotation',
            'Transport by road and water as described in the itinerary',
            'Local guide', *tour['included'], 'Trip planning and support from our local team']


def excluded(tour):
    flights = 'International flights'
    if 'flight' in tour['transport'].lower() or 'aircraft' in tour['transport'].lower():
        flights += ', and domestic flights unless your quotation lists them'
    return [flights, 'Visa and travel insurance', 'Meals and drinks that are not listed',
            'Optional activities', 'Personal expenses and tips']



def questions(tour):
    level, effort = tour['difficulty']
    season, reason = tour['season']
    return [
        tour['faq'],
        ('How difficult is this tour?', f'We rate it as {level.lower()}. {effort}'),
        ("When is the best time for this tour?", f'{season}. {reason}'),
        ('Can you adapt this itinerary?', f"Yes. This {tour['days']}-day programme is a sample. We can make it shorter, longer, "
         'more active or more comfortable, and combine it with other islands.'),
        ('How do I get a price?', 'Send us your travel dates, group size and wishes through the quote form or WhatsApp. '
         'You receive a written quotation that lists exactly what is included.'),
    ]


def faq_html(items):
    return ''.join(f'<details><summary>{escape(q, quote=False)}</summary>\n<p>{escape(a, quote=False)}</p></details>\n' for q, a in items)


def faq_data(items):
    return {'@type': 'FAQPage', 'mainEntity': [
        {'@type': 'Question', 'name': q, 'acceptedAnswer': {'@type': 'Answer', 'text': a}} for q, a in items]}


def bullets(items, name):
    return ''.join(f'<li>{icon(name)} {escape(item, quote=False)}</li>' for item in items)


def tour_page(tour):
    region = tour['region']
    region_url = '/island-combinations/' if region == 'combination' else f'/destinations/{region}/'
    trail = [('Home', '/'), (REGIONS[region], region_url), (tour['title'], tour['url'])]
    length = f"{tour['days']} days, {tour['nights']} nights"
    chat = f'{WHATSAPP}?text=' + quote(f"Hello, I am interested in the {tour['title']} tour ({tour['days']} days).")
    where = ', '.join(tour['islands']) or f'{REGIONS[region]}, Indonesia'
    level, effort = tour['difficulty']
    season, reason = tour['season']
    note = f'<p class="note">{icon("i-info")} <span>{escape(tour["note"])}</span></p>' if 'note' in tour else ''
    faq = questions(tour)
    actions = f'''<div class="button-row">
      <a class="btn" href="{quote_url(tour)}">Request a quote {icon("i-arrow-right")}</a>
      <a class="btn btn-ghost" href="{chat}">{icon("b-whatsapp")} Ask on WhatsApp</a>
    </div>'''
    body = hero({**tour, 'eyebrow': f'{where} · {length}', 'lead': tour['summary']}, trail, actions) + f'''
<div class="container">
  <dl class="tour-facts">
    <div>{icon("i-clock")}<dt>Length</dt><dd>{length}</dd></div>
    <div>{icon("i-gauge")}<dt>Difficulty</dt><dd>{level}</dd></div>
    <div>{icon("i-sun")}<dt>Best season</dt><dd>{escape(season)}</dd></div>
    <div>{icon("i-route")}<dt>Travel style</dt><dd>Tailor-made for you</dd></div>
  </dl>
</div>
<nav class="jump no-print" aria-label="On this page"><ul><li><a href="#overview">Overview</a></li><li><a href="#itinerary">Itinerary</a></li><li><a href="#route">Route map</a></li><li><a href="#practical">Practical</a></li><li><a href="#included">Included</a></li><li><a href="#faq">FAQ</a></li></ul></nav>
<div class="container tour">
  <div class="tour-main">
    <section id="overview">
      <h2>About This Tour</h2>
      <p class="intro">{escape(tour['intro'])}</p>
      <h3>Highlights</h3>
      <ul class="checks">{bullets(tour['highlights'], 'i-check')}</ul>
      {note}
    </section>
    <section id="itinerary">
      <h2>Day-by-Day Itinerary</h2>
      <ol class="itinerary">
{''.join(day_item(d) for d in tour['itinerary'])}      </ol>
      <p class="small">Hotels are examples and depend on availability. If one is full, we book a similar place.</p>
    </section>
    <section id="route">
      <h2>Route Map</h2>
      {maps.route_map(tour['route'], tour['title'])}
    </section>
    <section id="practical">
      <h2>Practical Information</h2>
      <dl class="practical">
        <div>{icon("i-bed")}<dt>Accommodation</dt><dd>{escape(tour['stays'])}.</dd></div>
        <div>{icon("i-car")}<dt>Transportation</dt><dd>{escape(tour['transport'])}.</dd></div>
        <div>{icon("i-gauge")}<dt>Difficulty: {level}</dt><dd>{escape(effort)}</dd></div>
        <div>{icon("i-sun")}<dt>Best season: {escape(season)}</dt><dd>{escape(reason)}</dd></div>
      </dl>
    </section>
    <section id="included">
      <h2>What Is Included</h2>
      <div class="included">
        <div><h3>Included</h3><ul class="checks">{bullets(included(tour), 'i-check')}</ul></div>
        <div><h3>Not included</h3><ul class="checks crosses">{bullets(excluded(tour), 'i-x')}</ul></div>
      </div>
      <p class="small">This is the usual setup for this sample tour. Your quotation shows exactly what is included for your dates.</p>
    </section>
    <section id="faq">
      <h2>Questions About This Tour</h2>
      <div class="faq">
{faq_html(faq)}      </div>
    </section>
  </div>
  <aside class="tour-side" aria-label="Request a quote">
    <h2>Make It Your Own</h2>
    <p>Tell us your dates, group size and wishes. We adapt this route and send you a personal quotation.</p>
    <a class="btn" href="{quote_url(tour)}">Request a quote {icon("i-arrow-right")}</a>
    <a class="btn btn-whatsapp" href="{chat}">{icon("b-whatsapp")} WhatsApp us</a>
    <ul class="checks">
      <li>{icon("i-shield-check")} Licensed local operator since 2003</li>
      <li>{icon("i-users")} Planned by people who live here</li>
    </ul>
    <button class="text-button" type="button" data-print>{icon("i-download")} Print or save as PDF</button>
  </aside>
</div>
<section class="section section-forest no-print">
  <div class="container">
    <h2 class="center">What You Will See</h2>
    <ul class="tour-photos">
{tour_figures(tour['photos'][:3])}    </ul>
  </div>
</section>
<section class="section no-print">
  <div class="container">
    <h2 class="center">You May Also Like</h2>
    <ul class="cards swipe">
{''.join(tour_card(t) for t in related(tour))}    </ul>
  </div>
</section>
'''
    data = [breadcrumb_data(trail), {
        '@type': 'TouristTrip',
        'name': f"{tour['title']}, {tour['days']} days",
        'description': tour['summary'],
        'url': SITE + tour['url'],
        'image': f"{SITE}/assets/img/og/{tour['photo']}.jpg",
        'touristType': 'Adventure and culture travellers',
        'provider': {'@id': f'{SITE}/#organization'},
        'itinerary': {'@type': 'ItemList', 'itemListElement': [
            {'@type': 'ListItem', 'position': i, 'name': f"Day {d['day']}: {d['title']}"}
            for i, d in enumerate(tour['itinerary'], 1)]},
    }, faq_data(faq)]
    name = tour['title'] if 'Tour' in tour['title'] else f"{tour['title']} Tour"
    if len(name) > 50:
        name = name.removesuffix(' Tour')
    write(tour['url'], f"{name}, {tour['days']} Days",
          f"{tour['summary']} {tour['days']}-day itinerary with route map, best season and FAQ.", body, data, tour['photo'])


# ---------- Output ----------

LAYOUT = (SRC / 'layout.html').read_text()
WRITTEN = []


def write(url, title, description, body, data=(), photo_name='outrigger-sunset', filename='index.html'):
    if 'East Indonesia Tours' not in title and len(title) <= 38 and title != 'EIT-SEO-TITLE':
        title += ' | East Indonesia Tours'
    graph = json.dumps({'@context': 'https://schema.org', '@graph': list(data)}, ensure_ascii=False, indent=1) if data else ''
    values = {
        'title': escape(title), 'description': escape(description), 'canonical': SITE + url, 'body': body,
        'image': f'{SITE}/assets/img/og/{photo_name}.jpg', 'version': VERSION, 'ga4': CONFIG['ga4_id'],
        'verification': f'<meta name="google-site-verification" content="{CONFIG["search_console_token"]}">' if CONFIG['search_console_token'] else '',
        'data': f'<script type="application/ld+json">\n{graph}\n</script>' if graph else '',
    }
    html = re.sub(r'\[\[(\w+)\]\]', lambda m: values[m[1]], LAYOUT)
    section = '/' + url.strip('/').split('/')[0] + '/'
    current = 'page' if section == url else 'true'
    html = html.replace(f'<li><a href="{section}" data-nav>', f'<li><a href="{section}" aria-current="{current}">').replace(' data-nav>', '>')
    target = OUT / filename if filename != 'index.html' else OUT / url.strip('/') / filename
    target.parent.mkdir(parents=True, exist_ok=True)
    lines = (line.rstrip() for line in expand(html).split('\n'))
    target.write_text('\n'.join(lines))
    if filename == 'index.html':
        WRITTEN.append(url)


def content_page(page, body):
    url = page['url']
    organization = json.loads((SRC / 'organization.json').read_text())
    data = organization if url == '/' else organization[:1] if url in ('/about/', '/contact/') else []
    if 'eyebrow' in page:
        trail = [('Home', '/')]
        if 'parent' in page:
            trail.append(tuple(page['parent'].rsplit(' ', 1)))
        trail.append((page.get('crumb', page['title']), url))
        body = hero(page, trail, page.get('actions', '')) + body
        data.append(breadcrumb_data(trail))
    faq = re.findall(r'<summary>(.*?)</summary>\s*<p>(.*?)</p>', body, re.S)
    if faq:
        data.append(faq_data([(q, re.sub('<[^>]+>', '', a)) for q, a in faq]))
    if 'published' in page:
        data.append({'@type': 'Article', 'headline': page['title'], 'datePublished': page['published'],
                     'url': SITE + url, 'image': f"{SITE}/assets/img/og/{page['photo']}.jpg", 'author': {'@id': f'{SITE}/#organization'}, 'publisher': {'@id': f'{SITE}/#organization'}})
    write(url, page.get('seo_title', page['title']), page['description'], body, data,
          page.get('photo', 'outrigger-sunset'), page.get('filename', 'index.html'))


def article_template():
    """The page around an article. admin/lib/site.php fills in the words that start with EIT-."""
    PHOTOS['eit-photo'] = {'w': 1200, 'h': 800, 'widths': [1200], 'alt': '', 'caption': ''}
    page = {'url': '/travel-info/eit-slug/', 'parent': 'Travel info /travel-info/', 'title': 'EIT-TITLE',
            'seo_title': 'EIT-SEO-TITLE', 'description': 'EIT-SUMMARY', 'eyebrow': 'From our travel journal',
            'lead': 'EIT-SUMMARY', 'photo': 'eit-photo', 'hero': 'scene', 'published': 'EIT-DAY',
            'filename': '../admin/data/article.html'}
    content_page(page, (SRC / 'shared/article.html').read_text())


def gallery_data():
    """Sections and photos of the gallery page, for the dashboard."""
    page = (SRC / 'pages/gallery.html').read_text()
    menu = dict(re.findall(r'<a href="#(\w+)">(.*?)</a>', page))
    sections = {key: {'title': menu[key], 'photos': names.split()}
                for key, names in re.findall(r'<!--gallery (\w+)-->\s*\{\{figures ([^}]*)\}\}', page)}
    save_data('gallery', {'sections': sections})


def save_data(name, data):
    (ADMIN / f'{name}.json').write_text(json.dumps(data, ensure_ascii=False, indent=None if name == 'land' else 1))


def tour_data():
    """All tours, with the page around a tour, for the dashboard."""
    keys = ('title', 'region', 'islands', 'route', 'photo', 'photos', 'summary', 'intro', 'highlights', 'transport', 'stays', 'included', 'itinerary', 'difficulty', 'season')
    save_data('reviews', REVIEWS)
    save_data('tours', {t['slug']: {**{key: t[key] for key in keys}, 'days': int(t['days']), 'nights': int(t['nights']),
                                    'note': t.get('note', ''), 'hero': t.get('hero', ''), 'faq': [t['faq']]} for t in TOURS})
    for name, data in (('places', maps.PLACES), ('land', maps.LAND), ('photos', PHOTOS), ('site', {'version': VERSION, 'tour_count': len(TOURS)})):
        save_data(name, data)
    write('/tours/eit-slug/', 'EIT-SEO-TITLE', 'EIT-SUMMARY', 'EIT-BODY', ['EIT-DATA'], 'eit-photo', '../admin/data/shell.html')
    shell = ADMIN / 'shell.html'
    shell.write_text(re.sub(r'(<script type="application/ld\+json">\n).*?(\n</script>)', r'\1EIT-DATA\2', shell.read_text(), flags=re.S))


def page_texts():
    """Every text and photo of the pages that can be changed in the dashboard."""
    blocks = {'Alasan memilih kami': COMPONENTS['reasons'](''), 'Cara memesan': COMPONENTS['steps'](''),
              'Untuk agen perjalanan': COMPONENTS['agents'](''), 'Kartu Travel info': COMPONENTS['articles'](''),
              'Ajakan di bawah halaman': quote_band('outrigger-sunset')}
    common = texts.shared(blocks, LAYOUT)
    pages = {}
    for path in (SRC / 'pages').glob('*.html'):
        page, _ = read_fields(path.read_text())
        if path.stem != '404':
            html = (OUT / page['url'].strip('/') / 'index.html').read_text()
            pages[path.stem.removeprefix('destination-')] = {'url': page['url'], 'title': page['title'] if page['url'] != '/' else 'Home', **texts.page(html, common)}
    save_data('texts', {'shared': common, 'pages': pages})


def main():
    for path in sorted((SRC / 'pages').glob('*.html')):
        content_page(*read_fields(path.read_text()))
    ADMIN.mkdir(exist_ok=True)
    gallery_data()
    tour_data()
    article_template()
    page_texts()
    for tour in TOURS:
        tour_page(tour)

    urls = ''.join(f'  <url><loc>{SITE}{url}</loc></url>\n' for url in sorted(WRITTEN))
    (OUT / 'sitemap.xml').write_text('<?xml version="1.0" encoding="UTF-8"?>\n'
                                     f'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n{urls}</urlset>\n')
    (OUT / 'robots.txt').write_text(f'User-agent: *\nAllow: /\n\nSitemap: {SITE}/sitemap.xml\n')
    # Old addresses: pages first, then the itinerary PDFs that are now tour pages
    pdf_paths = (SRC / 'old-pdf-paths.txt').read_text().split()
    by_name = {t['pdf']: t['url'] for t in TOURS}
    old_pdfs = ''.join(f"{p} {by_name[p.rsplit('/', 1)[1]]} 301\n" for p in pdf_paths if p.rsplit('/', 1)[1] in by_name)
    # Before launch the preview stays out of Google. After launch the preview address leads to the real domain.
    preview = f'https://east-indonesia-tours.netlify.app/* {SITE}/:splat 301!\n' if CONFIG['live'] else ''
    noindex = '' if CONFIG['live'] else '/*\n  X-Robots-Tag: noindex\n\n'
    (OUT / '_redirects').write_text(preview + (SRC / 'redirects.txt').read_text() + old_pdfs)
    (OUT / '_headers').write_text(noindex + (SRC / 'headers.txt').read_text())
    print(f'{len(WRITTEN)} pages written to {OUT.relative_to(ROOT)}/')


if __name__ == '__main__':
    main()
