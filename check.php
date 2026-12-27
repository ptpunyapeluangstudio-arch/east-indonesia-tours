<?php
// Checks that the dashboard writes the same HTML as build.py, and that it can find the standard contact details.
//   python3 build.py && php check.php
declare(strict_types=1);
foreach (['core', 'site', 'maps', 'tours', 'settings'] as $file) require __DIR__ . "/admin/lib/$file.php";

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
echo $bad ? "$bad wrong\n" : count($tours) . " tours and all pages the same\n";
exit($bad ? 1 : 0);
