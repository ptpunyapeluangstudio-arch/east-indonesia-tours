# East Indonesia Tours

Static website: HTML, CSS and a little JavaScript. A small Python script (standard library only) puts the shared header and footer around the content and draws the route maps.

## Edit the site

1. Change the content in `src/`, or the design in `public/assets/`.
2. Run `python3 build.py`.
3. Commit everything, including the generated pages in `public/`, and push to `main`. Netlify publishes `public/` without a build step.

After changing CSS, JavaScript or icons, raise `VERSION` in `build.py` so visitors get the new files.

- `src/layout.html`: header, footer and SEO tags
- `src/pages/*.html`: one file per page
- `src/shared/*.html`: blocks used on several pages, such as the quote form
- `src/tours/*.md`: one file per tour
- `src/photos.json`: caption, alt text and sizes of the photos in `public/assets/img/photos/`. Photos marked `soft` are never shown at the largest size in a gallery
- `src/places.json`: coordinates of every stop, for the route maps
- `src/land.json`: coastlines from Natural Earth (public domain)
- `src/redirects.txt`: addresses of the old website and where they lead now
- `src/site.json`: launch switch, Google Analytics and Search Console

## Dashboard

`admin/` is a small PHP and MySQL dashboard at https://eastindonesiatours.com/admin/ for tours, page texts, articles, photos, the gallery, testimonials, the logo and the contact details. It is part of the Hostinger version only, not of the GitHub Pages demo. There is no build step and nothing to install besides PHP 8.1.

Set up once in hPanel:

1. Databases > MySQL databases: make a database and a user. Note the full names
2. File Manager: copy `admin/config.example.php` to `domains/eastindonesiatours.com/eit-config.php`, next to `public_html` and not inside it. Fill in the database and a `setup_key` of at least 16 characters
3. Open `/admin/` and make the first account with that key. A forgotten password is replaced with the same key

How it works:

- Everything that is changed is in the database, uploaded photos in `eit-data/` next to `public_html`, so a new deploy does not touch them. Back up both
- `.htaccess` sends every page through `admin/page.php`, which fills in the marks of the built pages (`<!--articles 3-->`, `<!--gallery name-->`, `<!--tours region-->`, `<!--picked ...-->`, `<!--count-->`) and keeps the result in `eit-data/cache/`. Without settings or database visitors get the page as built
- Tours: a tour that was changed in the dashboard replaces the one in `src/tours/`. The others still come from there. "Versi asli website" in the dashboard brings a tour back to the version in `src/tours/`
- Pages: `texts.py` lists every text and photo of the built pages in `admin/data/texts.json`, `admin/lib/texts.php` puts the changes in. A change belongs to the original text: when you change that text in `src/`, the change of the dashboard no longer applies and has to be made again
- Testimonials and partner logos come from `src/reviews.json` until they are changed in the dashboard
- Settings: the standard name, logo and contact details in the built pages are swapped for the new ones, see `admin/lib/settings.php`. When you change them in `src/`, change `DEFAULT_SETTINGS` too
- `build.py` writes `admin/data/`: the pages around articles and tours, and the lists of tours, photos and places
- `admin/lib/site.php`, `tours.php` and `maps.php` write the same HTML as `build.py` and `maps.py`. Change both together and run `python3 build.py && php check.php`, which compares all tours
- The guides on Toraja and adventure travel are designed pages in `src/pages/` and are not in the dashboard

## Add a tour

Copy a file in `src/tours/`. The file name becomes the address. After the fields, write one block per day:

```
## 2 | Lemo, Londa and Kete Kesu | BLD | Hotel in Rantepao
What happens on this day.
```

`BLD` stands for breakfast, lunch and dinner. Every stop in `route` needs coordinates in `src/places.json`. The tour shows up in all lists by itself.

## Featured expeditions on the homepage

The four cards are `{{expedition title|length|route|photo}}` lines in `src/pages/home.html`. They open the quote form, because these routes have no itinerary yet. Once a tour has its own file in `src/tours/`, link the card to that page.

## Launch on eastindonesiatours.com (Hostinger)

The `hostinger` branch holds the version for the real domain, ready for `public_html`. `hostinger.py` makes it: it leaves out the Netlify files and writes `.htaccess` with https, the forwarding of old addresses, the 404 page and caching. It has no `noindex`, so Google may index it. To publish a change, run `build.py`, then:

```bash
rm -rf /tmp/host && python3 hostinger.py /tmp/host
```

Commit the contents of `/tmp/host` to the `hostinger` branch and push. The domain and the email are both at Hostinger: leave the DNS and MX records as they are. After an update, clear the cache in hPanel if the old version still shows.

1. In hPanel, back up the old site, empty `public_html` and deploy the `hostinger` branch there (or upload the ZIP).
2. Leave `live` in `src/site.json` at `false` while the GitHub Pages demo is in use. It only controls the Netlify and GitHub Pages copies.
3. In Google Search Console, add the site. Put the code of the HTML tag method in `search_console_token`, build, push and verify. Then submit `https://eastindonesiatours.com/sitemap.xml`.
4. Create a GA4 property and put its ID (`G-...`) in `ga4_id`. Visitors are asked for permission first. Clicks on WhatsApp are counted as `whatsapp_click`, sent quote forms as `generate_lead`.

## GitHub Pages

The `gh-pages` branch holds a copy for https://ptpunyapeluangstudio-arch.github.io/east-indonesia-tours/. `pages.py` makes it: it adds the subfolder to every link, puts `noindex` in the pages and writes forwarding pages for the old addresses. To publish a change, run `build.py`, then:

```bash
rm -rf /tmp/pages && python3 pages.py /tmp/pages
```

Commit the contents of `/tmp/pages` to the `gh-pages` branch and push. To use the real domain here instead of on Hostinger, first set `live` to `true`; the script then leaves the subfolder out and adds the `CNAME` file.

## Languages

The pages are written in English. The language menu (Dutch, German, French, Russian) translates them with Google Translate, which is loaded only when a visitor picks another language. To add or remove a language, edit the `lang-list` in `src/layout.html` and add a `.flag-xx` colour rule in `style.css`. Add the `notranslate` class to text that must stay as it is.

## Preview locally

```bash
python3 -m http.server 8000 -d public
```
