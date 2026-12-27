<?php
// Tours: the ones that came with the website, with the changes and additions of the dashboard.
// tour_page() and tour_card() write the same HTML as in build.py. "php check.php" compares them.
declare(strict_types=1);

const REGIONS = ['sulawesi' => 'Sulawesi', 'kalimantan' => 'Kalimantan', 'moluccas' => 'Moluccas', 'papua' => 'Papua', 'combination' => 'Island combinations'];
const LEVELS = ['Easy', 'Moderate', 'Challenging', 'Expedition'];
const MEALS = ['B' => ['Breakfast', 'breakfast', 'breakfasts'], 'L' => ['Lunch', 'lunch', 'lunches'], 'D' => ['Dinner', 'dinner', 'dinners']];

/** Every tour that visitors can see, shortest first. check.php gives its own list, without a database. */
function tours(?array $list = null): array
{
    static $tours = null;
    if ($list !== null) $tours = $list;
    if ($tours === null) {
        $tours = site_data('tours');
        foreach (items('tour') as $slug => $item) {
            if ($item['data']) $tours[$slug] = $item['data'];
            if ($item['hidden']) unset($tours[$slug]);
        }
        foreach ($tours as $slug => &$tour) $tour['slug'] = (string) $slug;
        unset($tour);
        uasort($tours, fn($a, $b) => $a['days'] <=> $b['days'] ?: strcmp($a['title'], $b['title']));
    }
    return $tours;
}

function icon(string $name): string
{
    return '<svg class="icon' . (str_starts_with($name, 'b-') ? ' icon-brand' : '') . '" aria-hidden="true"><use href="/assets/icons.svg?v=' . site_data('site')['version'] . "#$name\"/></svg>";
}

function tour_url(array $tour): string
{
    return "/tours/{$tour['slug']}/";
}

function tour_card(array $tour): string
{
    $label = esc(implode(' + ', $tour['islands']) ?: REGIONS[$tour['region']]);
    $picture = picture(photo_ref($tour['photo']), '(min-width: 1000px) 380px, (min-width: 640px) 46vw, 92vw');
    [$url, $title, $summary] = [tour_url($tour), esc($tour['title']), esc($tour['summary'])];
    return <<<HTML
    <li class="card">
      $picture
      <p class="card-days">{$tour['days']} days</p>
      <div class="card-body">
        <p class="card-label">$label <span>{$tour['difficulty'][0]}</span></p>
        <h3><a href="$url">$title</a></h3>
        <p>$summary</p>
      </div>
    </li>

    HTML;
}

function region_cards(string $region): string
{
    return implode('', array_map('tour_card', array_filter(tours(), fn($t) => $t['region'] === $region)));
}

/** A chosen row of tours. A hidden one makes place for another tour of the same region. */
function picked_cards(array $slugs): string
{
    $tours = tours();
    $picked = array_intersect_key($tours, array_flip($slugs));
    $cards = [];
    foreach ($slugs as $slug) {
        $tour = $tours[$slug] ?? null;
        if (!$tour) {
            $region = site_data('tours')[$slug]['region'] ?? '';
            $tour = current(array_filter($tours, fn($t) => $t['region'] === $region && !isset($picked[$t['slug']])))
                ?: current(array_filter($tours, fn($t) => !isset($picked[$t['slug']])));
        }
        if (!$tour) continue;
        $picked[$tour['slug']] = $tour;
        $cards[] = tour_card($tour);
    }
    return implode('', $cards);
}

/** Three other tours from the same region, closest in length. */
function related_tours(array $tour): array
{
    $others = array_filter(tours(), fn($t) => $t['region'] === $tour['region'] && $t['slug'] !== $tour['slug']);
    uasort($others, fn($a, $b) => abs($a['days'] - $tour['days']) <=> abs($b['days'] - $tour['days']));
    return array_slice($others, 0, 3);
}

/** For example "6 breakfasts, 4 lunches and 3 dinners", counted from the itinerary. */
function meal_count(array $tour): string
{
    $total = array_fill_keys(array_keys(MEALS), 0);
    foreach ($tour['itinerary'] as $day) {
        [$first, $last] = explode('-', $day['day']) + [1 => ''];
        foreach ($day['meals'] === '' ? [] : str_split($day['meals']) as $meal) $total[$meal] += (int) ($last ?: $first) - (int) $first + 1;
    }
    $parts = [];
    foreach (array_filter($total) as $meal => $n) $parts[] = "$n " . MEALS[$meal][$n === 1 ? 1 : 2];
    $end = array_pop($parts);
    return $parts ? implode(', ', $parts) . " and $end" : (string) $end;
}

function tour_included(array $tour): array
{
    $meals = meal_count($tour);
    return ['Accommodation as described in the itinerary', $meals ? "Meals: $meals" : 'Meals as listed in your quotation',
        'Transport by road and water as described in the itinerary', 'Local guide', ...$tour['included'], 'Trip planning and support from our local team'];
}

function tour_excluded(array $tour): array
{
    $by_air = preg_match('/flight|aircraft/i', $tour['transport']);
    return ['International flights' . ($by_air ? ', and domestic flights unless your quotation lists them' : ''), 'Visa and travel insurance',
        'Meals and drinks that are not listed', 'Optional activities', 'Personal expenses and tips'];
}

function tour_questions(array $tour): array
{
    return [
        ...$tour['faq'],
        ['How difficult is this tour?', 'We rate it as ' . strtolower($tour['difficulty'][0]) . ". {$tour['difficulty'][1]}"],
        ['When is the best time for this tour?', "{$tour['season'][0]}. {$tour['season'][1]}"],
        ['Can you adapt this itinerary?', "Yes. This {$tour['days']}-day programme is a sample. We can make it shorter, longer, "
            . 'more active or more comfortable, and combine it with other islands.'],
        ['How do I get a price?', 'Send us your travel dates, group size and wishes through the quote form or WhatsApp. '
            . 'You receive a written quotation that lists exactly what is included.'],
    ];
}

function day_item(array $day): string
{
    $meals = implode(', ', array_map(fn($m) => MEALS[$m][0], $day['meals'] === '' ? [] : str_split($day['meals'])));
    $facts = ($meals ? '<li>' . icon('i-utensils') . " $meals</li>" : '') . ($day['stay'] ? '<li>' . icon('i-bed') . ' ' . esc($day['stay']) . '</li>' : '');
    $label = str_contains($day['day'], '-') ? 'Days' : 'Day';
    return "<li>\n  <p class=\"day-number\">$label " . str_replace('-', '&ndash;', $day['day']) . "</p>\n  <h3>" . esc($day['title']) . "</h3>\n  <p>" . esc($day['text'], false)
        . "</p>\n  " . ($facts ? "<ul class=\"day-facts\">$facts</ul>" : '') . "\n</li>\n";
}

/** Moves the photo that can be shown largest to the front. */
function best_first(array $photos): array
{
    $score = fn($p) => ($p['soft'] ? 0 : 2) + (max($p['widths']) >= 1200 ? 1 : 0);
    $best = 0;
    foreach ($photos as $i => $p) if ($score($p) > $score($photos[$best])) $best = $i;
    [$first] = array_splice($photos, $best, 1);
    return [$first, ...$photos];
}

function bullets(array $items, string $icon): string
{
    return implode('', array_map(fn($item) => '<li>' . icon($icon) . ' ' . esc($item, false) . '</li>', $items));
}

function whatsapp(string $text): string
{
    return 'https://wa.me/' . DEFAULT_WHATSAPP . '?text=' . url_text($text);
}

function tour_page(array $tour): string
{
    $region = $tour['region'];
    $region_url = $region === 'combination' ? '/island-combinations/' : "/destinations/$region/";
    $url = tour_url($tour);
    $trail = [['Home', '/'], [REGIONS[$region], $region_url], [$tour['title'], $url]];
    $length = "{$tour['days']} days, {$tour['nights']} nights";
    $chat = whatsapp("Hello, I am interested in the {$tour['title']} tour ({$tour['days']} days).");
    $quote = '/request-a-quote/?tour=' . url_text($tour['title']);
    $where = implode(', ', $tour['islands']) ?: REGIONS[$region] . ', Indonesia';
    $faq = tour_questions($tour);
    $photo = photo_ref($tour['photo']);

    // Page head and photo
    $wide = max($photo['widths']) >= 1200;
    $style = $tour['hero'] ?? '';
    $sizes = $style === 'scene' ? '(min-width: 900px) 73vw, 170vw' : ($wide ? '100vw' : '(min-width: 900px) 62vw, 100vw');
    $class = 'hero' . ($wide ? ' hero-wide' : '') . ($style ? " hero-$style" : '');
    $big = picture($photo, $sizes, 'hero-photo', true);
    $eyebrow = esc("$where · $length");

    [$title, $summary, $intro] = [esc($tour['title']), esc($tour['summary']), esc($tour['intro'])];
    [$level, $effort] = $tour['difficulty'];
    [$season, $reason] = array_map('esc', $tour['season']);
    [$effort, $stays, $transport] = [esc($effort), esc($tour['stays']), esc($tour['transport'])];
    $note = $tour['note'] ? '<p class="note">' . icon('i-info') . ' <span>' . esc($tour['note']) . '</span></p>' : '';
    $highlights = bullets($tour['highlights'], 'i-check');
    $days = implode('', array_map('day_item', $tour['itinerary']));
    $map = route_map($tour['route'], $tour['title'], $tour['places'] ?? []);
    [$yes, $no] = [bullets(tour_included($tour), 'i-check'), bullets(tour_excluded($tour), 'i-x')];
    $answers = implode('', array_map(fn($f) => '<details><summary>' . esc($f[0], false) . "</summary>\n<p>" . esc($f[1], false) . "</p></details>\n", $faq));
    $figures = '';
    foreach (best_first(array_map('photo_ref', array_slice($tour['photos'], 0, 3))) as $p) {
        $figures .= '<li><figure>' . picture($p, '(min-width: 900px) 500px, 92vw') . '<figcaption>' . esc($p['caption']) . "</figcaption></figure></li>\n";
    }
    $related = implode('', array_map('tour_card', related_tours($tour)));
    $i = fn($name) => icon($name);

    $body = <<<HTML
    <section class="$class">
      $big
      <div class="container hero-copy">
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="/">Home</a></li><li><a href="$region_url">{$trail[1][0]}</a></li><li aria-current="page">$title</li></ol></nav>
        <p class="eyebrow">$eyebrow</p>
        <h1>$title</h1>
        <p class="lead">$summary</p>
        <div class="button-row">
          <a class="btn" href="$quote">Request a quote {$i('i-arrow-right')}</a>
          <a class="btn btn-ghost" href="$chat">{$i('b-whatsapp')} Ask on WhatsApp</a>
        </div>
      </div>
    </section>

    <div class="container">
      <dl class="tour-facts">
        <div>{$i('i-clock')}<dt>Length</dt><dd>$length</dd></div>
        <div>{$i('i-gauge')}<dt>Difficulty</dt><dd>$level</dd></div>
        <div>{$i('i-sun')}<dt>Best season</dt><dd>$season</dd></div>
        <div>{$i('i-route')}<dt>Travel style</dt><dd>Tailor-made for you</dd></div>
      </dl>
    </div>
    <nav class="jump no-print" aria-label="On this page"><ul><li><a href="#overview">Overview</a></li><li><a href="#itinerary">Itinerary</a></li><li><a href="#route">Route map</a></li><li><a href="#practical">Practical</a></li><li><a href="#included">Included</a></li><li><a href="#faq">FAQ</a></li></ul></nav>
    <div class="container tour">
      <div class="tour-main">
        <section id="overview">
          <h2>About This Tour</h2>
          <p class="intro">$intro</p>
          <h3>Highlights</h3>
          <ul class="checks">$highlights</ul>
          $note
        </section>
        <section id="itinerary">
          <h2>Day-by-Day Itinerary</h2>
          <ol class="itinerary">
    $days      </ol>
          <p class="small">Hotels are examples and depend on availability. If one is full, we book a similar place.</p>
        </section>
        <section id="route">
          <h2>Route Map</h2>
          $map
        </section>
        <section id="practical">
          <h2>Practical Information</h2>
          <dl class="practical">
            <div>{$i('i-bed')}<dt>Accommodation</dt><dd>$stays.</dd></div>
            <div>{$i('i-car')}<dt>Transportation</dt><dd>$transport.</dd></div>
            <div>{$i('i-gauge')}<dt>Difficulty: $level</dt><dd>$effort</dd></div>
            <div>{$i('i-sun')}<dt>Best season: $season</dt><dd>$reason</dd></div>
          </dl>
        </section>
        <section id="included">
          <h2>What Is Included</h2>
          <div class="included">
            <div><h3>Included</h3><ul class="checks">$yes</ul></div>
            <div><h3>Not included</h3><ul class="checks crosses">$no</ul></div>
          </div>
          <p class="small">This is the usual setup for this sample tour. Your quotation shows exactly what is included for your dates.</p>
        </section>
        <section id="faq">
          <h2>Questions About This Tour</h2>
          <div class="faq">
    $answers      </div>
        </section>
      </div>
      <aside class="tour-side" aria-label="Request a quote">
        <h2>Make It Your Own</h2>
        <p>Tell us your dates, group size and wishes. We adapt this route and send you a personal quotation.</p>
        <a class="btn" href="$quote">Request a quote {$i('i-arrow-right')}</a>
        <a class="btn btn-whatsapp" href="$chat">{$i('b-whatsapp')} WhatsApp us</a>
        <ul class="checks">
          <li>{$i('i-shield-check')} Licensed local operator since 2003</li>
          <li>{$i('i-users')} Planned by people who live here</li>
        </ul>
        <button class="text-button" type="button" data-print>{$i('i-download')} Print or save as PDF</button>
      </aside>
    </div>
    <section class="section section-forest no-print">
      <div class="container">
        <h2 class="center">What You Will See</h2>
        <ul class="tour-photos">
    $figures    </ul>
      </div>
    </section>
    <section class="section no-print">
      <div class="container">
        <h2 class="center">You May Also Like</h2>
        <ul class="cards swipe">
    $related    </ul>
      </div>
    </section>

    HTML;

    $name = str_contains($tour['title'], 'Tour') ? $tour['title'] : "{$tour['title']} Tour";
    if (mb_strlen($name) > 50 && str_ends_with($name, ' Tour')) $name = substr($name, 0, -5);
    $list = fn($rows) => array_map(fn($i, $row) => ['@type' => 'ListItem', 'position' => $i + 1] + $row, array_keys($rows), $rows);
    $data = [
        ['@type' => 'BreadcrumbList', 'itemListElement' => $list(array_map(fn($t) => ['name' => $t[0], 'item' => SITE . $t[1]], $trail))],
        ['@type' => 'TouristTrip', 'name' => "{$tour['title']}, {$tour['days']} days", 'description' => $tour['summary'], 'url' => SITE . $url,
            'image' => SITE . $photo['share'], 'touristType' => 'Adventure and culture travellers', 'provider' => ['@id' => SITE . '/#organization'],
            'itinerary' => ['@type' => 'ItemList', 'itemListElement' => $list(array_map(fn($d) => ['name' => "Day {$d['day']}: {$d['title']}"], $tour['itinerary']))]],
        ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)],
    ];
    return whole_page("$name, {$tour['days']} Days", "{$tour['summary']} {$tour['days']}-day itinerary with route map, best season and FAQ.", $url, $photo['share'], $data, $body);
}

/** Puts a tour between the header and footer of the website, like write() in build.py. */
function whole_page(string $title, string $description, string $url, string $image, array $data, string $body): string
{
    if (!str_contains($title, 'East Indonesia Tours') && mb_strlen($title) <= 38) $title .= ' | East Indonesia Tours';
    $graph = json_encode(['@context' => 'https://schema.org', '@graph' => $data], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $graph = preg_replace_callback('/^(?:    )+/m', fn($m) => str_repeat(' ', intdiv(strlen($m[0]), 4)), str_replace('<', '\u003C', $graph));
    [$before, $after] = explode('EIT-BODY', file_get_contents(ADMIN . '/data/shell.html'));
    $before = strtr($before, ['EIT-SEO-TITLE' => esc($title), 'EIT-SUMMARY' => esc($description), SITE . '/tours/eit-slug/' => SITE . $url,
        '/assets/img/og/eit-photo.jpg' => $image, 'EIT-DATA' => $graph]);
    return preg_replace('/[ \t]+$/m', '', $before . $body . $after);
}

/** An address for a new tour that no other tour or old page has. */
function new_tour_slug(string $title, string $now = ''): string
{
    $base = slug($title) ?: 'tour';
    for ($slug = $base, $n = 2; $slug !== $now && (isset(site_data('tours')[$slug]) || isset(items('tour')[$slug]) || is_dir(web_root() . "/tours/$slug")); $n++) $slug = "$base-$n";
    return $slug;
}

// ---------- The form ----------

const EMPTY_TOUR = ['title' => '', 'days' => 7, 'nights' => 6, 'region' => 'sulawesi', 'islands' => [], 'route' => [], 'photo' => '', 'photos' => [], 'hero' => 'scene',
    'summary' => '', 'intro' => '', 'highlights' => [], 'note' => '', 'difficulty' => ['Easy', ''], 'season' => ['', ''], 'transport' => '', 'stays' => '',
    'included' => [], 'faq' => [], 'itinerary' => [], 'places' => []];

/** Checks what comes from the form. A draft only needs a title. */
function tour_in(array $in, array $old, bool $publish): array
{
    $list = fn($key) => array_values(array_filter(is_array($in[$key] ?? null) ? $in[$key] : [], 'is_array'));
    $lines = function (string $key, string $label, int $most, int $max) use ($in) {
        $rows = is_array($in[$key] ?? null) ? array_filter($in[$key], 'is_string') : [];
        $rows = array_values(array_filter(array_map(fn($row) => text_in([$key => $row], $key, $label, $max, false), $rows), fn($row) => $row !== ''));
        if (count($rows) > $most) throw new Problem("$label paling banyak $most.");
        return $rows;
    };
    $sentence = fn($key, $label, $max) => rtrim(text_in($in, $key, $label, $max, $publish), ' .');  // the page adds the full stop
    $number = function (string $key, string $label, int $min) use ($in) {
        $n = filter_var($in[$key] ?? null, FILTER_VALIDATE_INT);
        if ($n === false || $n < $min || $n > 60) throw new Problem("$label harus angka antara $min dan 60.");
        return $n;
    };
    $tour = [
        'title' => text_in($in, 'title', 'Nama paket', 60),
        'days' => $number('days', 'Jumlah hari', 1),
        'nights' => $number('nights', 'Jumlah malam', 0),
        'region' => isset(REGIONS[$in['region'] ?? '']) ? $in['region'] : throw new Problem('Pilih wilayah.'),
        'islands' => ($in['region'] ?? '') === 'combination' ? $lines('islands', 'Pulau', 6, 30) : [],
        'route' => $lines('route', 'Tempat di rute', 14, 40),
        'photo' => '', 'photos' => [],
        'summary' => text_in($in, 'summary', 'Ringkasan', 180, $publish),
        'intro' => text_in($in, 'intro', 'Perkenalan', 700, $publish),
        'highlights' => $lines('highlights', 'Hal menarik', 12, 120),
        'note' => text_in($in, 'note', 'Catatan penting', 400, false),
        'difficulty' => [in_array($in['level'] ?? '', LEVELS, true) ? $in['level'] : LEVELS[0], text_in($in, 'effort', 'Penjelasan tingkat kesulitan', 300, $publish)],
        'season' => [$sentence('season', 'Musim terbaik', 80), text_in($in, 'reason', 'Alasan musim terbaik', 300, $publish)],
        'transport' => $sentence('transport', 'Transportasi', 300),
        'stays' => $sentence('stays', 'Penginapan', 300),
        'included' => $lines('included', 'Yang termasuk', 10, 160),
        'faq' => [], 'itinerary' => [],
    ];
    foreach ($list('faq') as $row) {
        $pair = [text_in($row, 'q', 'Pertanyaan', 200, false), text_in($row, 'a', 'Jawaban', 800, false)];
        if ($pair === ['', '']) continue;
        if (in_array('', $pair, true) && $publish) throw new Problem('Lengkapi pertanyaan dan jawabannya di bagian Pertanyaan.');
        $tour['faq'][] = $pair;
    }
    foreach ($list('itinerary') as $n => $row) {
        $where = 'Hari pada baris ' . ($n + 1);
        $day = str_replace([' ', '–'], ['', '-'], text_in($row, 'day', $where, 7, false));
        $item = ['day' => $day, 'title' => text_in($row, 'title', "Judul: $where", 100, $publish), 'meals' => '',
            'stay' => text_in($row, 'stay', "Penginapan: $where", 100, false), 'text' => text_in($row, 'text', "Kegiatan: $where", 1200, $publish)];
        if (!preg_match('/^([1-9]\d?)(?:-([1-9]\d?))?$/', $day, $m) || (isset($m[2]) && $m[2] <= $m[1])) throw new Problem("$where: isi angka hari, misalnya 3 atau 7-9.");
        foreach (array_keys(MEALS) as $meal) if (is_string($row['meals'] ?? null) && str_contains($row['meals'], $meal)) $item['meals'] .= $meal;
        $tour['itinerary'][] = $item;
    }
    if (count($tour['itinerary']) > 60 || count($tour['faq']) > 8) throw new Problem('Terlalu banyak baris.');

    // Places on the route: from the list, or new ones with coordinates
    $own = is_array($in['places'] ?? null) ? $in['places'] : [];
    foreach ($tour['route'] as $name) {
        if (isset(site_data('places')[$name])) continue;
        $spot = $own[$name] ?? null;
        if (!is_array($spot) || !is_numeric($spot[0] ?? null) || !is_numeric($spot[1] ?? null) || $spot[0] < 94 || $spot[0] > 142 || $spot[1] < -12 || $spot[1] > 8) {
            throw new Problem("Lokasi \"$name\" belum ada di peta. Hapus dari rute, lalu tambahkan lagi dengan koordinatnya.");
        }
        $tour['places'][$name] = [round((float) $spot[0], 3), round((float) $spot[1], 3)];
    }

    $tour['photo'] = photo_in($in['photo'] ?? '');
    $tour['photos'] = array_map('photo_in', array_values(array_filter(is_array($in['photos'] ?? null) ? $in['photos'] : [])));
    if (count($tour['photos']) > 3) throw new Problem('Pilih paling banyak 3 foto.');
    // A new main photo gets the style that suits every photo
    if ($tour['photo'] !== ($old['photo'] ?? '')) $tour['hero'] = 'scene';
    elseif (!empty($old['hero'])) $tour['hero'] = $old['hero'];

    if ($publish) {
        foreach (['photo' => 'Pilih foto utama.', 'photos' => 'Pilih minimal 1 foto untuk bagian What You Will See.', 'route' => 'Isi minimal 1 tempat di rute.',
            'highlights' => 'Isi minimal 1 hal menarik.', 'itinerary' => 'Isi program per hari.'] as $key => $message) if (!$tour[$key]) throw new Problem($message);
    }
    return $tour;
}
