<?php
// Draws the route map of a tour as inline SVG. The same drawing as route_map() in maps.py.
declare(strict_types=1);

function site_data(string $name): array
{
    static $data = [];
    return $data[$name] ??= json_decode(file_get_contents(ADMIN . "/data/$name.json"), true);
}

/** A number the way Python writes it with :.0f or :.1f */
function num(float $x, int $digits = 0): string
{
    if ($digits) return sprintf("%.{$digits}f", $x);
    // round() treats 264.4999999999999 as a half, Python does not
    $down = floor($x);
    $part = $x - $down;
    $whole = $part > .5 || ($part == .5 && fmod($down, 2) != 0) ? $down + 1 : $down;
    return $whole == 0 && $x < 0 ? '-0' : (string) $whole;
}

/** Cuts a polygon off at the edges of the map (Sutherland-Hodgman). */
function clip_shape(array $points, float $left, float $top, float $right, float $bottom): array
{
    foreach ([[0, $left, 1], [0, $right, -1], [1, $top, 1], [1, $bottom, -1]] as [$axis, $limit, $sign]) {
        $result = [];
        $before = end($points);
        foreach ($points as $point) {
            $inside = $sign * ($point[$axis] - $limit) >= 0;
            if ($inside !== ($sign * ($before[$axis] - $limit) >= 0)) {
                $t = ($limit - $before[$axis]) / ($point[$axis] - $before[$axis]);
                $result[] = [$before[0] + $t * ($point[0] - $before[0]), $before[1] + $t * ($point[1] - $before[1])];
            }
            if ($inside) $result[] = $point;
            $before = $point;
        }
        $points = $result;
        if (!$points) break;
    }
    return $points;
}

/** Width and height of a shape. */
function shape_size(array $points): array
{
    [$xs, $ys] = [array_column($points, 0), array_column($points, 1)];
    return [max($xs) - min($xs), max($ys) - min($ys)];
}

/** Leaves out points that are too close to the one before. */
function fewer_points(array $points, float $distance): array
{
    $kept = [];
    foreach ($points as [$x, $y]) {
        $last = end($kept);
        if (!$last || abs($x - $last[0]) + abs($y - $last[1]) > $distance) $kept[] = [$x, $y];
    }
    return $kept;
}

function shape_path(array $points, int $digits = 0): string
{
    return 'M' . implode(' ', array_map(fn($p) => num($p[0], $digits) . ',' . num($p[1], $digits), $points)) . 'z';
}

function land_path(callable $project, int $width, int $height): string
{
    $path = '';
    foreach (site_data('land') as $island) {
        $kept = fewer_points(clip_shape(array_map($project, $island['points']), -5, -5, $width + 5, $height + 5), 1.4);
        if (count($kept) > 2 && array_product(shape_size($kept)) > 3) $path .= shape_path($kept);
    }
    return $path;
}

/** Pushes overlapping markers apart so every number stays readable. */
function spread_markers(array $points, float $distance): array
{
    $count = count($points);
    for ($round = 0; $round < 200; $round++) {
        $moved = false;
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                [$dx, $dy] = [$points[$j][0] - $points[$i][0], $points[$j][1] - $points[$i][1]];
                $gap = hypot($dx, $dy);
                if ($gap >= $distance) continue;
                if ($gap < .01) [$dx, $dy, $gap] = [1, .6, 1.17];
                $push = ($distance - $gap) / 2 + .1;
                $points[$i][0] -= $dx / $gap * $push;
                $points[$i][1] -= $dy / $gap * $push;
                $points[$j][0] += $dx / $gap * $push;
                $points[$j][1] += $dy / $gap * $push;
                $moved = true;
            }
        }
        if (!$moved) break;
    }
    return $points;
}

function boxes_overlap(array $a, array $b): bool
{
    return $a[0] < $b[2] && $b[0] < $a[2] && $a[1] < $b[3] && $b[1] < $a[3];
}

function overlaps_any(array $box, array $others): bool
{
    foreach ($others as $other) if (boxes_overlap($box, $other)) return true;
    return false;
}

/** Puts each name beside its marker, on the first side with room. Names without room are left out. */
function map_labels(array $names, array $markers, int $width, int $height, array $taken): string
{
    foreach ($markers as [$x, $y]) $taken[] = [$x - 15, $y - 15, $x + 15, $y + 15];
    $labels = '';
    foreach ($names as $i => $name) {
        [$x, $y] = $markers[$i];
        $long = mb_strlen($name) * 7.6 + 4;
        foreach ([[$x + 19, $y - 9, 'start', $x + 20, $y + 5], [$x - 19 - $long, $y - 9, 'end', $x - 20, $y + 5],
                  [$x - $long / 2, $y + 17, 'middle', $x, $y + 31], [$x - $long / 2, $y - 35, 'middle', $x, $y - 21],
                  [$x + 10, $y - 32, 'start', $x + 11, $y - 18], [$x - 10 - $long, $y + 14, 'end', $x - 11, $y + 28]] as [$left, $top, $anchor, $tx, $ty]) {
            $box = [$left, $top, $left + $long, $top + 18];
            if ($left > 6 && $top > 6 && $box[2] < $width - 6 && $box[3] < $height - 6 && !overlaps_any($box, $taken)) {
                $taken[] = $box;
                $labels .= "<text class=\"name\" text-anchor=\"$anchor\" x=\"" . num($tx) . '" y="' . num($ty) . '">' . esc($name) . '</text>';
                break;
            }
        }
    }
    return $labels;
}

/** Small map of Indonesia that shows where the route is. */
function map_locator(array $middle, int $width): array
{
    [$w, $h, $left, $top] = [170, 72, $width - 182, 12];
    $project = fn($p) => [$left + ($p[0] - 94) * $w / 48, $top + (7 - $p[1]) * $h / 19];
    $land = '';
    foreach (site_data('land') as $island) {
        $points = array_map($project, $island['points']);
        [$xs, $ys] = [array_column($points, 0), array_column($points, 1)];
        if (array_product(shape_size($points)) < 6 || max($xs) > $left + $w || min($xs) < $left || max($ys) > $top + $h || min($ys) < $top) {
            $points = clip_shape($points, $left + 2, $top + 2, $left + $w - 2, $top + $h - 2);
            if (array_product(shape_size([...array_map(null, $xs, $ys)])) < 6 || count($points) < 3) continue;
        }
        $land .= shape_path(fewer_points($points, 1.2), 1);
    }
    [$x, $y] = array_map('num', $project($middle));
    return ["<g class=\"locator\"><rect x=\"$left\" y=\"$top\" width=\"$w\" height=\"$h\" rx=\"4\"/><path d=\"$land\"/>"
        . "<circle class=\"halo\" cx=\"$x\" cy=\"$y\" r=\"9\"/><circle class=\"spot\" cx=\"$x\" cy=\"$y\" r=\"3.5\"/></g>", [$left, $top, $left + $w, $top + $h]];
}

/** A gently bent line through all markers. */
function map_curve(array $points): string
{
    $path = 'M' . num($points[0][0]) . ',' . num($points[0][1]);
    for ($i = 1; $i < count($points); $i++) {
        [[$ax, $ay], [$bx, $by]] = [$points[$i - 1], $points[$i]];
        $bend = $i % 2 ? -.14 : .14;
        $path .= 'Q' . num(($ax + $bx) / 2 - ($by - $ay) * $bend) . ',' . num(($ay + $by) / 2 + ($bx - $ax) * $bend) . ' ' . num($bx) . ',' . num($by);
    }
    return $path;
}

/** Thin lines of latitude and longitude. */
function map_grid(callable $project, float $scale, int $width, int $height): string
{
    foreach ([.25, .5, 1, 2, 5, 10] as $step) if ($step * $scale > 85) break;
    [$x0, $y0] = $project([0, 0]);
    $size = $step * $scale;
    $first = fn($x) => fmod(fmod($x, $size) + $size, $size);
    $path = '';
    for ($i = 0; $i <= (int) ($width / $size); $i++) $path .= 'M' . num($first($x0) + $i * $size) . ",0V$height";
    for ($i = 0; $i <= (int) ($height / $size); $i++) $path .= 'M0,' . num($first($y0) + $i * $size) . "H$width";
    return "<path class=\"grid\" d=\"$path\"/>";
}

/** A line of a round number of kilometres; one degree is about 111 km. */
function map_scale(float $scale, int $height): string
{
    $km = max(array_filter([10, 20, 50, 100, 200, 500, 1000], fn($k) => $k / 111 * $scale < 130 || $k === 10));
    return '<path class="scale" d="M20,' . ($height - 24) . 'v6H' . num(20 + $km / 111 * $scale) . 'v-6"/><text class="note" x="20" y="' . ($height - 32) . "\">$km km</text>";
}

/** @param array $places name => [longitude, latitude], more than those in places.json */
function route_map(array $route, string $title, array $places = []): string
{
    [$width, $height] = [720, 460];
    $places += site_data('places');
    $points = array_map(fn($name) => $places[$name], $route);
    [$lons, $lats] = [array_column($points, 0), array_column($points, 1)];
    $middle = [(max($lons) + min($lons)) / 2, (max($lats) + min($lats)) / 2];
    $coast = false;  // closer when there is no coast in view
    foreach (site_data('land') as $island) {
        foreach ($island['points'] as [$x, $y]) {
            if (abs($x - $middle[0]) < 1.2 && abs($y - $middle[1]) < .75) { $coast = true; break 2; }
        }
    }
    $scale = min($width * .7 / max(max($lons) - min($lons), .1), $height * .62 / max(max($lats) - min($lats), .1), $height / ($coast ? 1.5 : .7));
    $project = fn($p) => [($p[0] - $middle[0]) * $scale + $width / 2, ($middle[1] - $p[1]) * $scale + $height / 2];

    $land = land_path($project, $width, $height);
    $markers = spread_markers(array_map($project, $points), 38);
    [$inset, $inset_box] = map_locator($middle, $width);
    if (array_filter($markers, fn($m) => boxes_overlap([$m[0] - 18, $m[1] - 18, $m[0] + 18, $m[1] + 18], $inset_box))) [$inset, $inset_box] = ['', [0, 0, 0, 0]];
    $labels = map_labels($route, $markers, $width, $height, [$inset_box, [0, $height - 52, 160, $height]]);
    $dots = '';
    foreach ($markers as $i => [$x, $y]) {
        $dots .= '<g><circle cx="' . num($x) . '" cy="' . num($y) . '" r="14"/><text class="number" x="' . num($x) . '" y="' . num($y + 5.6) . '">' . ($i + 1) . '</text></g>';
    }
    $names = implode('', array_map(fn($name) => '<li>' . esc($name) . '</li>', $route));
    $title = esc($title);
    $grid = map_grid($project, $scale, $width, $height);
    $curve = map_curve($markers);
    $bar = map_scale($scale, $height);
    return <<<HTML
    <figure class="route-map">
            <svg viewBox="0 0 $width $height" role="img" aria-label="Map of the $title route">
              <path class="shore" d="$land"/><path class="land" d="$land"/>
              $grid
              <path class="route" d="$curve"/>
              $labels$dots
              $bar$inset
            </svg>
            <figcaption><ol class="route-stops">$names</ol><p>Schematic map. Markers of nearby places are moved apart.</p></figcaption>
          </figure>
    HTML;
}
