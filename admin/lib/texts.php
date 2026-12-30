<?php
// Texts and photos of the pages. build.py lists them in data/texts.json (see texts.py), the dashboard keeps only what was changed.
declare(strict_types=1);

const SLOT_LABELS = ['h1' => 'Judul utama', 'h2' => 'Judul', 'h3' => 'Judul kecil', 'eyebrow' => 'Teks kecil di atas judul', 'lead' => 'Kalimat pembuka', 'p' => 'Paragraf',
    'li' => 'Poin', 'dt' => 'Keterangan', 'dd' => 'Isi', 'summary' => 'Pertanyaan', 'panel-label' => 'Teks kecil', 'row-label' => 'Teks kecil', 'photo-caption' => 'Keterangan foto',
    'card-days' => 'Lama perjalanan', 'note' => 'Catatan', 'footer-about' => 'Teks di bawah logo', 'hero' => 'Foto latar', 'photo' => 'Foto', 'figure' => 'Foto'];

/** A page with its slots, "shared" has the texts that are on several pages. */
function page_info(string $name): ?array
{
    return $name === 'shared' ? site_data('texts')['shared'] : site_data('texts')['pages'][$name] ?? null;
}

function page_slots(array $page): array
{
    return array_merge(...array_column($page['groups'], 'slots'));
}

function slot_max(array $slot): int
{
    $length = mb_strlen($slot['text']);
    return (int) ceil(max(40, $length * ($length > 90 ? 2 : 1.6)) / 10) * 10;
}

/** Only what differs from the original. An empty field brings the original back. */
function page_in(string $name, array $in): array
{
    $page = page_info($name);
    $changes = [];
    foreach (page_slots($page) as $slot) {
        $value = $in[$slot['id']] ?? '';
        if (!is_string($value)) continue;
        if (isset($slot['photo'])) {
            if ($value !== $slot['photo']) $changes[$slot['id']] = photo_in($value);
            continue;
        }
        $lines = array_filter(array_map(fn($line) => trim(preg_replace('/\s+/u', ' ', $line) ?? ''), explode("\n", $value)), fn($line) => $line !== '');
        $value = implode("\n", $lines);
        $label = SLOT_LABELS[$slot['tag']] ?? 'Teks';
        if (mb_strlen($value) > slot_max($slot)) throw new Problem("$label \"" . mb_substr($value, 0, 30) . '…" maksimal ' . slot_max($slot) . ' karakter.');
        if ($value !== $slot['text']) $changes[$slot['id']] = $value;
    }
    if (isset($page['url'])) {
        foreach (['seo_title' => ['Judul di Google', 70], 'seo_text' => ['Deskripsi di Google', 170]] as $key => [$label, $max]) {
            $value = text_in($in, $key, $label, $max, false);
            if ($value !== $page[$key]) $changes[$key] = $value;
        }
    }
    return array_filter($changes, fn($value) => $value !== '');
}

function text_html(string $text): string
{
    $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc($text, false));
    return strtr($html, ["\n" => '<br>', '[jumlah paket]' => '<!--count-->' . count(tours()) . '<!--/count-->']);
}

/** The new HTML of a photo, in the size and place of the old one. */
function slot_photo(array $slot, string $ref): string
{
    $photo = photo_ref($ref);
    if ($slot['tag'] === 'figure') {
        preg_match('/^<li class="(\w+)/', $slot['html'], $css);
        return rtrim(figure($photo, $css[1] ?? ''));
    }
    [$around] = explode('<picture', $slot['html']);
    // Some photos have their own crop in the CSS, which does not fit another photo
    $around = preg_replace(['/ band-[a-z-]+| hero-left/', '/ hero-people/'], ['', ' hero-scene'], $around);
    if (max($photo['widths']) < 1200) $around = str_replace(' hero-wide', '', $around);
    preg_match('/sizes="([^"]*)"/', $slot['html'], $sizes);
    preg_match('/<picture class="([^"]*)"/', $slot['html'], $css);
    return $around . picture($photo, $sizes[1], $css[1] ?? '', str_contains($slot['html'], 'fetchpriority'));
}

function slot_html(array $slot, string $value): string
{
    return isset($slot['photo']) ? slot_photo($slot, $value) : text_html($value);
}

/** Puts the changes in a page as it was built. */
function page_texts(string $path, string $html): string
{
    $changed = array_filter(items('page'), fn($item) => $item['data']);
    if (!$changed) return $html;
    $name = array_search($path, array_column_keys(site_data('texts')['pages'], 'url'), true);
    $changes = $changed[$name]['data'] ?? null;
    if (!$changes) return $html;
    $page = page_info($name);
    $faq = [];
    foreach (array_reverse(page_slots($page)) as $slot) {  // from the end, so the places before it stay the same
        $value = $changes[$slot['id']] ?? null;
        if ($value === null || substr_compare($html, $slot['html'], $slot['at'], strlen($slot['html'])) !== 0) continue;
        $html = substr_replace($html, slot_html($slot, $value), $slot['at'], strlen($slot['html']));
        if (isset($slot['text'])) $faq[json_part(strip_tags($slot['html']))] = json_part(str_replace(['**', "\n"], ['', ' '], $value));
        elseif (str_starts_with($slot['html'], '<section class="hero')) {
            $html = preg_replace_callback('~(<meta property="og:image" content=")[^"]*~', fn($m) => $m[1] . SITE . photo_ref($value)['share'], $html);
        }
    }
    foreach (['seo_title' => ['<title>', 'og:title" content="'], 'seo_text' => ['name="description" content="', 'og:description" content="']] as $key => $places) {
        foreach (isset($changes[$key]) ? $places : [] as $place) $html = str_replace($place . esc($page[$key]), $place . esc($changes[$key]), $html);
    }
    // Google gets the same questions and answers as the visitors
    if ($faq && str_contains($html, '"FAQPage"')) {
        $html = preg_replace_callback('~("(?:name|text)": )(".*")~', fn($m) => $m[1] . ($faq[$m[2]] ?? $m[2]), $html);
    }
    // The cards on the home page fill in their title on the quote form
    return preg_replace_callback('~(<p class="card-days">([^<]*)</p>\s*<div class="card-body">\s*<h3><a href="/request-a-quote/\?tour=)[^"]*(">([^<]*)</a>)~',
        fn($m) => $m[1] . url_text(html_entity_decode("$m[4] ($m[2])", ENT_QUOTES, 'UTF-8')) . $m[3], $html);
}

function json_part(string $text): string
{
    return json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
}

function array_column_keys(array $list, string $column): array
{
    return array_map(fn($item) => $item[$column], $list);
}

/** Texts that are on several pages are found by their HTML. */
function shared_texts(string $html): string
{
    $changes = items('page')['shared']['data'] ?? null;
    foreach ($changes ? page_slots(page_info('shared')) : [] as $slot) {
        if (!isset($changes[$slot['id']])) continue;
        // The number of tours can have changed since the page was built
        [$old, $new] = array_map(fn($part) => $slot['before'] . $part . $slot['after'], [$slot['html'], slot_html($slot, $changes[$slot['id']])]);
        $html = str_replace(preg_replace('/(<!--count-->)\d+/', '${1}' . count(tours()), $old), $new, $html);
    }
    return $html;
}
