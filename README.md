# East Indonesia Tours

Static website: HTML, CSS and a little JavaScript. A small Python script (standard library only) puts the shared header and footer around the content.

## Edit the site

1. Change the content in `src/`, or the design in `public/assets/`.
2. Run `python3 build.py`.
3. Commit everything, including the generated pages in `public/`, and push to `main`.

After changing CSS, JavaScript or icons, raise `VERSION` in `build.py` so visitors get the new files.

- `src/layout.html`: header, footer and SEO tags
- `src/pages/*.html`: one file per page
- `src/shared/*.html`: blocks used on several pages
- `src/tours/*.md`: one file per tour
- `src/photos.json`: caption, alt text and sizes of the photos in `public/assets/img/photos/`
- `src/redirects.txt`: addresses of the old website and where they lead now

## Add a tour

Copy a file in `src/tours/`. The file name becomes the address. After the fields, write one block per day:

```
## 2 | Lemo, Londa and Kete Kesu | BLD | Hotel in Rantepao
What happens on this day.
```

`BLD` stands for breakfast, lunch and dinner. The new tour shows up in all lists by itself.

## Languages

The pages are written in English. The EN/ID switch translates them with Google Translate, which is loaded only when a visitor picks Indonesian. Add the `notranslate` class to text that must stay as it is.

## Preview locally

```bash
python3 -m http.server 8000 -d public
```

## Deploy on Netlify

Every push to `main` goes live. `netlify.toml` publishes the `public/` folder without a build step.

At launch, remove the `X-Robots-Tag: noindex` rule from `public/_headers` so search engines can index the site.
