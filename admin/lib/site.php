<?php
// Puts articles and gallery changes into the finished pages of the website.
// picture(), mosaic() and card() write the same HTML as photo(), figures() and article_card() in build.py.
declare(strict_types=1);

function photo_data(array $photo): array
{
    return ['base' => "/media/{$photo['name']}", 'avif' => (bool) $photo['avif'], 'w' => (int) $photo['w'], 'h' => (int) $photo['h'],
        'widths' => array_map('intval', explode(',', $photo['widths'])), 'alt' => $photo['alt'], 'caption' => $photo['title'], 'soft' => $photo['w'] < 800, 'face_high' => false];
}

function picture(array $p, string $sizes, string $css = '', bool $eager = false): string
{
    $set = fn($kind) => implode(', ', array_map(fn($w) => "{$p['base']}-$w.$kind {$w}w", $p['widths']));
    $css = $css ? " class=\"$css\"" : '';
    $avif = $p['avif'] ? "<source type=\"image/avif\" srcset=\"{$set('avif')}\" sizes=\"$sizes\">" : '';
    $loading = $eager ? 'fetchpriority="high"' : 'loading="lazy" decoding="async"';
    $last = $p['widths'][count($p['widths']) - 1];
    $alt = str_replace('&#039;', '&#x27;', h($p['alt']));
    return "<picture$css>$avif<img src=\"{$p['base']}-$last.webp\" srcset=\"{$set('webp')}\" sizes=\"$sizes\" width=\"{$p['w']}\" height=\"{$p['h']}\" alt=\"$alt\" $loading></picture>";
}

function figure(array $p, string $css): string
{
    [$width, $height] = ['big' => [620, 430], 'wide' => [620, 210]][$css] ?? [300, 210];
    $width = max($width, (int) round($height * $p['w'] / $p['h'], 0, PHP_ROUND_HALF_EVEN));
    if ($css === 'wide' && $p['face_high']) $css = 'wide face-high';
    $class = $css ? " class=\"$css\"" : '';
    $caption = str_replace('&#039;', '&#x27;', h($p['caption']));
    return "<li$class><figure>" . picture($p, "(min-width: 900px) {$width}px, (min-width: 640px) 46vw, 92vw") . "<figcaption>$caption</figcaption></figure></li>\n";
}

/** A gallery without holes: takes blocks in turn and never leaves a single photo over. */
function mosaic(array $photos): string
{
    $blocks = [['big', '', '', 'wide'], ['wide', '', ''], ['', '', 'big', 'wide'], ['', 'wide', '']];
    $html = '';
    for ($turn = 0; $photos; $turn++) {
        $block = $blocks[$turn % 4];
        $count = count($photos);
        if ($count === 1) $block = ['wide'];
        elseif (in_array($count - count($block), [1, -1, -2], true)) $block = [2 => ['wide', 'wide'], 3 => $blocks[1], 4 => $blocks[0], 5 => $blocks[1]][$count];
        $chosen = array_splice($photos, 0, count($block));
        $best = 0;
        $score = fn($p) => ($p['soft'] ? 0 : 2) + (max($p['widths']) >= 1200 ? 1 : 0);
        foreach ($chosen as $i => $p) if ($score($p) > $score($chosen[$best])) $best = $i;
        [$first] = array_splice($chosen, $best, 1);
        if (end($block) === 'wide' && $chosen && max(end($chosen)['widths']) < 800) $chosen = array_reverse($chosen);
        $spot = array_search(in_array('big', $block, true) ? 'big' : 'wide', $block, true);
        foreach ($block as $i => $css) $html .= figure($i === $spot ? $first : array_shift($chosen), $css);
    }
    return $html;
}

function articles(int $limit = 1000): array
{
    return q('SELECT a.*, p.name, p.alt, p.w, p.h, p.widths, p.avif, p.title AS photo_title FROM eit_articles a JOIN eit_photos p ON p.id = a.photo_id
              WHERE a.published = 1 ORDER BY a.day DESC, a.id DESC LIMIT ' . $limit)->fetchAll();
}

function article_photo(array $a): array
{
    return photo_data(['title' => $a['photo_title']] + $a);
}

function card(array $a): string
{
    return "<li class=\"card\">\n  " . picture(article_photo($a), '(min-width: 1000px) 380px, (min-width: 640px) 46vw, 92vw')
        . "\n  <div class=\"card-body\">\n    <h3><a href=\"/travel-info/{$a['slug']}/\">" . h($a['title']) . "</a></h3>\n    <p>" . h($a['summary']) . "</p>\n  </div>\n</li>\n";
}

/** Photos in the text get the same light files as elsewhere. */
function article_photos(string $body): string
{
    return preg_replace_callback('~<img src="/media/([a-z0-9-]+)-\d+\.webp" alt="([^"]*)">~', function ($m) {
        $photo = q('SELECT * FROM eit_photos WHERE name = ?', [$m[1]])->fetch();
        if (!$photo) return '';
        $data = ['alt' => html_entity_decode($m[2], ENT_QUOTES, 'UTF-8')] + photo_data($photo);
        return picture($data, '(min-width: 800px) 720px, 92vw', $data['h'] > $data['w'] ? 'tall' : '');
    }, $body);
}

function article_page(array $a): string
{
    $photo = article_photo($a);
    $day = new DateTimeImmutable($a['day']);
    $title = str_contains($a['title'], 'East Indonesia Tours') || mb_strlen($a['title']) > 38 ? $a['title'] : "{$a['title']} | East Indonesia Tours";
    $words = ['EIT-SEO-TITLE' => $title, 'EIT-TITLE' => $a['title'], 'EIT-SUMMARY' => $a['summary'],
        'EIT-DAY-TEXT' => $day->format('j F Y'), 'EIT-DAY' => $a['day'], 'eit-slug' => $a['slug'],
        '/assets/img/og/eit-photo.jpg' => "/media/{$a['name']}-share.jpg"];
    $html = file_get_contents(ADMIN . '/data/article.html');

    // Two other articles and guides at most, together three cards
    $others = array_filter(articles(4), fn($other) => $other['id'] !== $a['id']);
    $html = preg_replace_callback('~<!--more-->(.*?)<!--/more-->~s', function ($m) use ($others) {
        preg_match_all('~<li class="card">.*?</li>\n?~s', $m[1], $guides);
        return implode('', array_slice([...array_map('card', $others), ...$guides[0]], 0, 3));
    }, $html);
    if (!$others) $html = str_replace('<ul class="cards">', '<ul class="cards cards-2">', $html);
    $wide = max($photo['widths']) >= 1200;
    if (!$wide) $html = str_replace('hero hero-wide', 'hero', $html);
    $hero = picture($photo, '(min-width: 900px) 73vw, 170vw', 'hero-photo', true);
    $html = preg_replace_callback('~<picture class="hero-photo">.*?</picture>~s', fn() => $hero, $html, 1);
    $html = preg_replace_callback('~<script type="application/ld\+json">.*?</script>~s', fn($m) => strtr($m[0],
        array_map(fn($w) => substr(json_encode($w, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG), 1, -1), $words)), $html);
    [$before, $after] = explode('EIT-BODY', $html);
    $safe = array_map('h', $words);
    return keep_data($before, $safe) . article_photos($a['body']) . strtr($after, $safe);
}

/** Fills in the words outside the data block, which already has them. */
function keep_data(string $html, array $words): string
{
    return implode('', array_map(fn($part) => str_starts_with($part, '<script type="application/ld+json">') ? $part : strtr($part, $words),
        preg_split('~(<script type="application/ld\+json">.*?</script>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE)));
}

// ---------- Gallery ----------

function gallery_source(): array
{
    static $data = null;
    return $data ??= json_decode(file_get_contents(ADMIN . '/data/gallery.json'), true);
}

/** Adds photos that are new on the website to the end of their section. */
function sync_gallery(): void
{
    $known = array_flip(q('SELECT source FROM eit_gallery WHERE source IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
    foreach (gallery_source()['sections'] as $section => $info) {
        $new = array_filter($info['photos'], fn($name) => !isset($known[$name]));
        $pos = $new ? (int) q('SELECT COALESCE(MAX(pos), 0) FROM eit_gallery WHERE section = ?', [$section])->fetchColumn() : 0;
        foreach ($new as $name) q('INSERT IGNORE INTO eit_gallery (section, pos, source) VALUES (?, ?, ?)', [$section, ++$pos, $name]);
    }
}

/** Every photo of a section in order, ready for picture(). Photos the website no longer has are left out. */
function gallery_items(string $section): array
{
    $rows = q('SELECT g.*, p.name, p.title, p.alt AS photo_alt, p.w, p.h, p.widths, p.avif FROM eit_gallery g
               LEFT JOIN eit_photos p ON p.id = g.photo_id WHERE g.section = ? ORDER BY g.pos, g.id', [$section])->fetchAll();
    $items = [];
    foreach ($rows as $row) {
        if ($row['source'] !== null) {
            $photo = gallery_source()['photos'][$row['source']] ?? null;
            if (!$photo) continue;
            $photo += ['base' => "/assets/img/photos/{$row['source']}", 'avif' => true, 'soft' => false, 'face_high' => false];
        } else {
            $photo = photo_data(['alt' => $row['photo_alt']] + $row);
        }
        $photo['id'] = (int) $row['id'];
        $photo['own'] = $row['source'] === null;
        $photo['hidden'] = (bool) $row['hidden'];
        if ($row['caption'] !== null) $photo['caption'] = $row['caption'];
        if ($row['alt'] !== null) $photo['alt'] = $row['alt'];
        $items[] = $photo;
    }
    return $items;
}

// ---------- Pages ----------

/** The finished page with the changes of the dashboard in it. */
function fill_page(string $path, string $html): string
{
    if ($path === '/sitemap.xml') {
        $urls = implode('', array_map(fn($a) => '  <url><loc>' . SITE . "/travel-info/{$a['slug']}/</loc></url>\n", articles()));
        return str_replace('</urlset>', "$urls</urlset>", $html);
    }
    if ($path === '/gallery/') {
        if (!q('SELECT 1 FROM eit_gallery LIMIT 1')->fetch()) return $html;
        sync_gallery();
        return preg_replace_callback('~<!--gallery ([a-z]+)-->.*?<!--/gallery-->~s', fn($m) => "<!--gallery $m[1]-->\n"
            . mosaic(array_values(array_filter(gallery_items($m[1]), fn($p) => !$p['hidden']))) . '<!--/gallery-->', $html);
    }
    return preg_replace_callback('~( cards-2)?(">\s*)<!--articles (\d+)-->~', function ($m) {
        $cards = implode('', array_map('card', articles((int) $m[3])));
        return ($cards ? '' : $m[1]) . $m[2] . $cards;
    }, $html);
}
