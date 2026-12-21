# East Indonesia Tours

Static homepage: HTML, CSS and a little JavaScript, with no build step.

- `index.html`: page content and SEO data
- `assets/`: styles, script, fonts and images
- `_headers`: Netlify headers. Remove the `X-Robots-Tag: noindex` rule at launch so search engines can index the site.

## Preview locally

```bash
python3 -m http.server 8000
```

## Deploy on Netlify

Branch `main`, no build command, publish directory `.`
