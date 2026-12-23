"""Draws the route and region maps as inline SVG."""
import json
import math
from html import escape
from pathlib import Path

SRC = Path(__file__).parent / 'src'
LAND = json.loads((SRC / 'land.json').read_text())
PLACES = json.loads((SRC / 'places.json').read_text())

REGION_NAMES = {'sulawesi': 'Sulawesi', 'kalimantan': 'Kalimantan', 'moluccas': 'Moluccas', 'papua': 'Papua'}
LABELS = {'sulawesi': (120.9, -8.0), 'kalimantan': (113.4, -0.6), 'moluccas': (128.4, -5.6), 'papua': (137.6, -4.6)}


def clip(points, left, top, right, bottom):
    """Cuts a polygon off at the edges of the map (Sutherland-Hodgman)."""
    for axis, limit, sign in ((0, left, 1), (0, right, -1), (1, top, 1), (1, bottom, -1)):
        result = []
        for i, point in enumerate(points):
            before = points[i - 1]
            inside, was_inside = sign * (point[axis] - limit) >= 0, sign * (before[axis] - limit) >= 0
            if inside != was_inside:
                t = (limit - before[axis]) / (point[axis] - before[axis])
                result.append((before[0] + t * (point[0] - before[0]), before[1] + t * (point[1] - before[1])))
            if inside:
                result.append(point)
        points = result
        if not points:
            break
    return points


def land_paths(project, width, height, minimum=3):
    """Yields (region, path data) for every island in view, leaving out details smaller than a pixel or so."""
    for island in LAND:
        points = clip([project(*p) for p in island['points']], -5, -5, width + 5, height + 5)
        kept = []
        for x, y in points:
            if not kept or abs(x - kept[-1][0]) + abs(y - kept[-1][1]) > 1.4:
                kept.append((x, y))
        xs, ys = [p[0] for p in kept], [p[1] for p in kept]
        if len(kept) > 2 and (max(xs) - min(xs)) * (max(ys) - min(ys)) > minimum:
            yield island['region'], 'M' + ' '.join(f'{x:.0f},{y:.0f}' for x, y in kept) + 'z'


def spread(points, distance):
    """Pushes overlapping markers apart so every number stays readable."""
    points = [list(p) for p in points]
    for _ in range(200):
        moved = False
        for i, a in enumerate(points):
            for b in points[i + 1:]:
                dx, dy = b[0] - a[0], b[1] - a[1]
                gap = math.hypot(dx, dy)
                if gap < distance:
                    if gap < .01:
                        dx, dy, gap = 1, .6, 1.17
                    push = (distance - gap) / 2 + .1
                    a[0] -= dx / gap * push
                    a[1] -= dy / gap * push
                    b[0] += dx / gap * push
                    b[1] += dy / gap * push
                    moved = True
        if not moved:
            break
    return points


def boxes_overlap(a, b):
    return a[0] < b[2] and b[0] < a[2] and a[1] < b[3] and b[1] < a[3]


def label_places(names, markers, width, height, blocked):
    """Puts each name beside its marker, on the first side with room. Names without room are left out."""
    taken = blocked + [(x - 15, y - 15, x + 15, y + 15) for x, y in markers]
    labels = ''
    for name, (x, y) in zip(names, markers):
        long = len(name) * 7.6 + 4
        for left, top, anchor, tx, ty in ((x + 19, y - 9, 'start', x + 20, y + 5), (x - 19 - long, y - 9, 'end', x - 20, y + 5),
                                          (x - long / 2, y + 17, 'middle', x, y + 31), (x - long / 2, y - 35, 'middle', x, y - 21),
                                          (x + 10, y - 32, 'start', x + 11, y - 18), (x - 10 - long, y + 14, 'end', x - 11, y + 28)):
            box = (left, top, left + long, top + 18)
            if left > 6 and top > 6 and box[2] < width - 6 and box[3] < height - 6 and not any(boxes_overlap(box, t) for t in taken):
                taken.append(box)
                labels += f'<text class="name" text-anchor="{anchor}" x="{tx:.0f}" y="{ty:.0f}">{escape(name)}</text>'
                break
    return labels


def scale_bar(scale, height):
    """A line of a round number of kilometres; one degree is about 111 km."""
    km = max(k for k in (10, 20, 50, 100, 200, 500, 1000) if k / 111 * scale < 130 or k == 10)
    end = 20 + km / 111 * scale
    return f'<path class="scale" d="M20,{height - 24}v6H{end:.0f}v-6"/><text class="note" x="20" y="{height - 32}">{km} km</text>'


def locator(middle, width):
    """Small map of Indonesia that shows where the route is."""
    w, h, left, top = 170, 72, width - 182, 12

    def project(lon, lat):
        return left + (lon - 94) * w / 48, top + (7 - lat) * h / 19

    land = ''
    for island in LAND:
        points = [project(*p) for p in island['points']]
        xs, ys = [p[0] for p in points], [p[1] for p in points]
        if (max(xs) - min(xs)) * (max(ys) - min(ys)) < 6 or max(xs) > left + w or min(xs) < left or max(ys) > top + h or min(ys) < top:
            points = clip(points, left + 2, top + 2, left + w - 2, top + h - 2)
            if (max(xs) - min(xs)) * (max(ys) - min(ys)) < 6 or len(points) < 3:
                continue
        kept = []
        for x, y in points:
            if not kept or abs(x - kept[-1][0]) + abs(y - kept[-1][1]) > 1.2:
                kept.append((x, y))
        land += 'M' + ' '.join(f'{x:.1f},{y:.1f}' for x, y in kept) + 'z'
    x, y = project(*middle)
    return (f'<g class="locator"><rect x="{left}" y="{top}" width="{w}" height="{h}" rx="4"/><path d="{land}"/>'
            f'<circle class="halo" cx="{x:.0f}" cy="{y:.0f}" r="9"/><circle class="spot" cx="{x:.0f}" cy="{y:.0f}" r="3.5"/></g>'), (left, top, left + w, top + h)


def curve(points):
    """A gently bent line through all markers."""
    path = f'M{points[0][0]:.0f},{points[0][1]:.0f}'
    for i, ((ax, ay), (bx, by)) in enumerate(zip(points, points[1:])):
        bend = .14 if i % 2 else -.14
        path += f'Q{(ax + bx) / 2 - (by - ay) * bend:.0f},{(ay + by) / 2 + (bx - ax) * bend:.0f} {bx:.0f},{by:.0f}'
    return path


def grid(project, scale, width, height):
    """Thin lines of latitude and longitude."""
    step = next(s for s in (.25, .5, 1, 2, 5, 10) if s * scale > 85)
    x0, y0 = project(0, 0)
    size = step * scale
    vertical = ''.join(f'M{x0 % size + i * size:.0f},0V{height}' for i in range(int(width / size) + 1))
    level = ''.join(f'M0,{y0 % size + i * size:.0f}H{width}' for i in range(int(height / size) + 1))
    return f'<path class="grid" d="{vertical}{level}"/>'


def route_map(route, title):
    width, height = 720, 460
    places = [PLACES[name] for name in route]
    lons, lats = [p[0] for p in places], [p[1] for p in places]
    middle = ((max(lons) + min(lons)) / 2, (max(lats) + min(lats)) / 2)
    # At least 1.5 degrees high, because the coordinates of small villages are approximate. Closer when there is no coast in view.
    coast = any(abs(x - middle[0]) < 1.2 and abs(y - middle[1]) < .75 for island in LAND for x, y in island['points'])
    scale = min(width * .7 / max(max(lons) - min(lons), .1), height * .62 / max(max(lats) - min(lats), .1), height / (1.5 if coast else .7))

    def project(lon, lat):
        return (lon - middle[0]) * scale + width / 2, (middle[1] - lat) * scale + height / 2

    land = ''.join(path for _, path in land_paths(project, width, height))
    exact = [project(*p) for p in places]
    markers = spread(exact, 38)
    inset, inset_box = locator(middle, width)
    if any(boxes_overlap((x - 18, y - 18, x + 18, y + 18), inset_box) for x, y in markers):
        inset, inset_box = '', (0, 0, 0, 0)
    names_on_map = label_places(route, markers, width, height, [inset_box, (0, height - 52, 160, height)])
    dots = ''.join(f'<g><circle cx="{x:.0f}" cy="{y:.0f}" r="14"/><text class="number" x="{x:.0f}" y="{y + 5.6:.0f}">{i}</text></g>'
                   for i, (x, y) in enumerate(markers, 1))
    names = ''.join(f'<li>{escape(name)}</li>' for name in route)
    return f'''<figure class="route-map">
        <svg viewBox="0 0 {width} {height}" role="img" aria-label="Map of the {escape(title)} route">
          <path class="shore" d="{land}"/><path class="land" d="{land}"/>
          {grid(project, scale, width, height)}
          <path class="route" d="{curve(markers)}"/>
          {names_on_map}{dots}
          {scale_bar(scale, height)}{inset}
        </svg>
        <figcaption><ol class="route-stops">{names}</ol><p>Schematic map. Markers of nearby places are moved apart.</p></figcaption>
      </figure>'''


def indonesia(active):
    """All of Indonesia, with the regions we travel to as shapes of their own."""
    width, height = 938, 385

    def project(lon, lat):
        return (lon - 94.6) * 20.2, (6.6 - lat) * 20.6

    shapes = {}
    for region, path in land_paths(project, width, height, 2):
        shapes.setdefault(region, []).append(path)
    parts = [f'<path class="land" d="{"".join(shapes.pop(""))}"/>']
    for region, paths in shapes.items():
        x, y = project(*LABELS[region])
        name = REGION_NAMES[region]
        shape = f'<path d="{"".join(paths)}"/><text x="{x:.0f}" y="{y:.0f}">{name}</text>'
        if active is None:
            parts.append(f'<a class="region" href="/destinations/{region}/" aria-label="{name}">{shape}</a>')
        else:
            parts.append(f'<g class="region{" is-active" if region == active else ""}">{shape}</g>')
    return f'viewBox="0 0 {width} {height}"', ''.join(parts)


def island_map(_):
    box, shapes = indonesia(None)
    return f'<svg class="island-map" {box} role="group" aria-label="Map of our destinations in Indonesia">{shapes}</svg>'


def region_map(region):
    box, shapes = indonesia(region)
    return f'<svg class="island-map" {box} role="img" aria-label="Map of Indonesia with {REGION_NAMES[region]} highlighted">{shapes}</svg>'
