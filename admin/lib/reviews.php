<?php
// Testimonials and partner logos. review(), reviews() and partners() write the same HTML as build.py.
declare(strict_types=1);

function review(array $item, bool $large = false): string
{
    $face = $item['photo'] ? '<img src="' . esc($item['photo']) . '" width="56" height="56" alt="" loading="lazy" decoding="async">' : '';
    return '<figure class="quote' . ($large ? ' quote-large' : '') . "\">\n  <blockquote><p>" . esc($item['text'], false) . "</p></blockquote>\n"
        . "  <figcaption>$face<span><strong class=\"notranslate\">" . esc($item['name']) . '</strong> ' . esc($item['from']) . "</span></figcaption>\n</figure>";
}

function reviews(array $data): string
{
    return "<div class=\"quotes swipe\" tabindex=\"0\" role=\"group\" aria-label=\"Guest reviews\">\n"
        . implode('', array_map(fn($item) => review($item) . "\n", $data['quotes'])) . '</div>';
}

function partners(array $data): string
{
    $logos = array_map(fn($p) => "<li><img src=\"" . esc($p['logo']) . "\" width=\"{$p['w']}\" height=\"{$p['h']}\" alt=\"" . esc($p['name']) . "\" loading=\"lazy\" decoding=\"async\"></li>\n", $data['partners']);
    return "<h2 class=\"partners-title\">Memberships and support</h2>\n<ul class=\"partners\">\n" . implode('', $logos) . '</ul>';
}

function reviews_page(string $html, ?array $new = null): string
{
    $new ??= items('reviews')['site']['data'] ?? null;
    if (!$new) return $html;
    $old = site_data('reviews');
    return strtr($html, [
        reviews($old) => $new['quotes'] ? reviews($new) : '',
        review($old['main'], true) => review($new['main'], true),
        review($old['main']) => review($new['main']),
        partners($old) => $new['partners'] ? partners($new) : '',
    ]);
}

/** An image that came with the website, or one from add_logo(). */
function image_in(mixed $image, string $use, array $known): string
{
    if ($image === '' || $image === null || in_array($image, $known, true)) return (string) $image;
    $good = is_string($image) && preg_match("~^/media/$use-[0-9a-f]{8}-\d+\.webp$~", $image) && is_file(data_dir('photos') . '/' . basename($image));
    return $good ? $image : throw new Problem('Salah satu gambar sudah tidak ada. Pilih lagi.');
}

function reviews_in(array $in): array
{
    $old = site_data('reviews');
    $faces = array_column([$old['main'], ...$old['quotes']], 'photo');
    $rows = fn($key) => array_values(array_filter(is_array($in[$key] ?? null) ? $in[$key] : [], 'is_array'));
    $quote = fn(array $item, string $where) => [
        'photo' => image_in($item['photo'] ?? '', 'face', $faces),
        'name' => text_in($item, 'name', "Nama di $where", 80),
        'from' => text_in($item, 'from', "Asal di $where", 80, false),
        'text' => text_in($item, 'text', "Isi $where", 600),
    ];
    $main = $rows('main');
    if (!$main) throw new Problem('Testimoni utama wajib diisi.');
    if (count($rows('quotes')) > 9) throw new Problem('Paling banyak 9 testimoni tamu, supaya halaman tetap ringan.');
    if (count($rows('partners')) > 12) throw new Problem('Paling banyak 12 logo mitra.');
    $partners = [];
    foreach ($rows('partners') as $n => $item) {
        $logo = image_in($item['photo'] ?? '', 'partner', array_column($old['partners'], 'logo'));
        if ($logo === '') throw new Problem('Pilih logo untuk mitra ' . $n + 1 . '.');
        [$w, $h] = str_starts_with($logo, '/media/') ? getimagesize(data_dir('photos') . '/' . basename($logo)) : getimagesize(web_root() . $logo);
        $partners[] = ['logo' => $logo, 'w' => $w, 'h' => $h, 'name' => text_in($item, 'name', 'Nama mitra ' . $n + 1, 120)];
    }
    $quotes = $rows('quotes');
    return ['main' => $quote($main[0], 'testimoni utama'),
        'quotes' => array_map(fn($item, $n) => $quote($item, 'testimoni tamu ' . $n + 1), $quotes, array_keys($quotes)), 'partners' => $partners];
}
