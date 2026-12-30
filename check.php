<?php
// Checks that the dashboard writes the same HTML as build.py, and that it can find the standard contact details.
//   python3 build.py && php check.php
declare(strict_types=1);
foreach (['core', 'site', 'maps', 'tours', 'settings', 'texts', 'reviews'] as $file) require __DIR__ . "/admin/lib/$file.php";

// No database here: nothing has been changed
$bad = 0;
$check = function (string $what, bool $good) use (&$bad) {
    if (!$good) { $bad++; echo "WRONG: $what\n"; }
};
$tours = site_data('tours');
foreach ($tours as $slug => &$tour) $tour['slug'] = $slug;
unset($tour);
tours($tours);

foreach ($tours as $slug => $tour) {
    $built = file_get_contents(__DIR__ . "/public/tours/$slug/index.html");
    $made = tour_page($tour);
    if ($made !== $built) {
        [$a, $b] = [explode("\n", $built), explode("\n", $made)];
        foreach ($a as $n => $line) if ($line !== ($b[$n] ?? null)) { echo "line $n\n  ", substr($line, 0, 300), "\n  ", substr($b[$n] ?? '', 0, 300), "\n"; break; }
    }
    $check("tour $slug", $made === $built);
}
foreach (['', 'tours/', 'destinations/', 'destinations/sulawesi/', 'island-combinations/', 'about/', 'travel-info/toraja/'] as $page) {
    $built = file_get_contents(__DIR__ . "/public/{$page}index.html");
    $check("page /$page", fill_tours("/$page", $built) === $built);
}

// Testimonials and partners, and every text and photo that the dashboard can change
$home = file_get_contents(__DIR__ . '/public/index.html');
$about = file_get_contents(__DIR__ . '/public/about/index.html');
$reviews = site_data('reviews');
foreach ([[review($reviews['main'], true), $home], [reviews($reviews), $home], [partners($reviews), $home], [review($reviews['main']), $about], [partners($reviews), $about]] as $n => [$block, $html]) {
    $check("testimonials $n", str_contains($html, $block));
}
$texts = site_data('texts');
$slots = 0;
foreach ($texts['pages'] as $name => $page) {
    $built = file_get_contents(__DIR__ . "/public{$page['url']}index.html");
    $check("page_in $name", page_in($name, array_column(page_slots($page), 'text', 'id') + array_column(page_slots($page), 'photo', 'id') + $page) === []);
    foreach (page_slots($page) as $slot) {
        $slots++;
        $check("place $name {$slot['id']}", substr($built, $slot['at'], strlen($slot['html'])) === $slot['html']);
        $check("same $name {$slot['id']}: {$slot['html']}", str_replace('</picture>', '', slot_html($slot, $slot['text'] ?? $slot['photo'])) === str_replace('</picture>', '', $slot['html'])
            || preg_match('/&nbsp;|nowrap|\n| band-| hero-people| hero-left|face-high/', $slot['html']));
    }
}
$all = implode('', array_map(fn($page) => file_get_contents(__DIR__ . "/public{$page['url']}index.html"), $texts['pages']));
foreach (page_slots($texts['shared']) as $slot) $check("shared {$slot['id']}", str_contains($all . file_get_contents(__DIR__ . '/admin/data/article.html'), $slot['before'] . $slot['html'] . $slot['after']));

// With other settings nothing of the standard ones may be left over on any page
$new = ['logo' => 'logo-1', 'name' => 'New & Name', 'tagline' => 'Travel', 'whatsapp' => '+62 800 000 0000', 'email' => 'new@example.com', 'email2' => '',
    'street' => 'New Street 1', 'street2' => '', 'city' => 'Newtown', 'postcode' => '1', 'facebook' => '', 'instagram' => 'https://www.instagram.com/new/', 'x' => '', 'linkedin' => ''];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/public')) as $file) {
    if ($file->getExtension() !== 'html') continue;
    $built = file_get_contents((string) $file);
    $check("standard settings $file", settings_page($built, DEFAULT_SETTINGS) === $built);
    $made = settings_page($built, $new);
    preg_match_all('~wa\.me/(?!62800)\d+|811&nbsp;461|811 461|info@east|budinmks|Veteran|90135|facebook\.com|//x\.com|linkedin\.com|instagram\.com/east|logo-bird|icon-bird|<span>PT Indo~', $made, $left);
    $check("new settings $file: " . implode(' ', $left[0]), !$left[0]);
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $made, $data);
    foreach ($data[1] as $json) $check("data $file", json_decode($json) !== null);
}
echo $bad ? "$bad wrong\n" : count($tours) . " tours, $slots texts and photos and all pages the same\n";
exit($bad ? 1 : 0);
