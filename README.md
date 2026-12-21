# East Indonesia Tours

Static homepage: HTML, CSS and a little JavaScript, with no build step.

- `index.html`: page content and SEO data
- `assets/`: styles, script, fonts and images
- `_headers`: Netlify headers. Remove the `X-Robots-Tag: noindex` rule at launch so search engines can index the site.

## Languages

The page is written in English. The EN/ID switch in the header translates it with Google Translate, which is loaded only when a visitor picks Indonesian. Add the `notranslate` class to text that must stay as it is.

## Preview locally

```bash
python3 -m http.server 8000
```

## Deploy on Netlify

Branch `main`, no build command, publish directory `.`
