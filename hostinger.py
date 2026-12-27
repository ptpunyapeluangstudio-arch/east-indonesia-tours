"""Copies public/ into a folder that Hostinger (LiteSpeed or Apache) can serve.

    python3 hostinger.py FOLDER

This is the version for the real domain: Google may index it. Hostinger ignores
_headers and _redirects, so this script writes the same rules to .htaccess.
"""
import re
import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).parent
DOMAIN = 'eastindonesiatours.com'

HTACCESS = r'''# Written by hostinger.py. Do not edit here.
DirectoryIndex index.html index.php
ErrorDocument 404 /admin/page.php
Options -Indexes

<IfModule mod_rewrite.c>
RewriteEngine On

# Never show repository files
RewriteRule ^\.git - [R=404,L]

# Addresses of the previous WordPress site
{redirects}

# Page addresses end with a slash
RewriteCond %{{REQUEST_FILENAME}} -d
RewriteRule ^(.*[^/])$ https://{domain}/$1/ [R=301,L,NE]

# One address for the site: https, without www
RewriteCond %{{HTTP_HOST}} ^www\. [NC]
RewriteRule ^(.*)$ https://{domain}/$1 [R=301,L,NE]
RewriteCond %{{HTTPS}} !=on
RewriteCond %{{HTTP:X-Forwarded-Proto}} !=https
RewriteCond %{{REQUEST_URI}} !^/\.well-known/
RewriteRule ^(.*)$ https://{domain}/$1 [R=301,L,NE]

# The inner files of the dashboard are not for visitors
RewriteRule ^admin/(lib|views|data|config\.example\.php)(/|$) - [F,L]

# admin/page.php gives the finished pages, with the changes of the dashboard in them
RewriteRule ^(({pages})/|(tours|travel-info)/[a-z0-9-]+/|sitemap\.xml)?$ admin/page.php [L]
RewriteRule ^((tours|travel-info)/[a-z0-9-]+)$ https://{domain}/$1/ [R=301,L]
RewriteRule ^media/[a-z0-9-]+\.(avif|webp|jpg|png)$ admin/media.php [L]
</IfModule>

AddType image/avif .avif
AddType image/webp .webp
AddType font/woff2 .woff2
AddDefaultCharset utf-8

<IfModule mod_deflate.c>
AddOutputFilterByType DEFLATE text/html text/css text/javascript application/javascript application/json application/xml text/xml image/svg+xml
</IfModule>

# Pages are checked on every visit, so updates show up straight away.
# CSS and JavaScript have a version number in their address and can stay for a year.
<IfModule mod_headers.c>
Header set X-Content-Type-Options "nosniff"
Header set Referrer-Policy "strict-origin-when-cross-origin"
<FilesMatch "\.(html|xml|txt)$">
Header set Cache-Control "public, max-age=0, must-revalidate"
</FilesMatch>
<FilesMatch "\.(css|js)$">
Header set Cache-Control "public, max-age=31536000"
</FilesMatch>
<FilesMatch "\.(avif|webp|jpg|png|svg|ico|woff2)$">
Header set Cache-Control "public, max-age=2592000"
</FilesMatch>
</IfModule>
'''

out = Path(sys.argv[1])
shutil.copytree(ROOT / 'public', out, dirs_exist_ok=True, ignore=shutil.ignore_patterns('_headers', '_redirects'))
shutil.copytree(ROOT / 'admin', out / 'admin', dirs_exist_ok=True)

rules = []
for line in (ROOT / 'public/_redirects').read_text().splitlines():
    if line.startswith('/') and '*' not in line:
        old, target = line.split()[:2]
        rules.append(f"RewriteRule ^{re.escape(old.strip('/'))}/?$ https://{DOMAIN}{target} [R=301,L]")
# Every page, except the tours and articles, which have a rule of their own
pages = sorted(str(p.parent.relative_to(ROOT / 'public')) for p in (ROOT / 'public').rglob('index.html') if p.parent.parent.name not in ('tours', 'travel-info') and p.parent != ROOT / 'public')
(out / '.htaccess').write_text(HTACCESS.format(domain=DOMAIN, redirects='\n'.join(rules), pages='|'.join(pages)))
print(f'{len(rules)} old addresses forwarded')
