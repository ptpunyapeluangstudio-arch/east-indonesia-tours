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


def route_map(route, title):
    width, height = 560, 380
    places = [PLACES[name] for name in route]
    lons, lats = [p[0] for p in places], [p[1] for p in places]
    # At least 3.4 degrees high, so the coast is in view even for a short route
    scale = min(width * .74 / max(max(lons) - min(lons), .1), height * .72 / max(max(lats) - min(lats), .1), height / 3.4)
    middle = ((max(lons) + min(lons)) / 2, (max(lats) + min(lats)) / 2)

    def project(lon, lat):
        return (lon - middle[0]) * scale + width / 2, (middle[1] - lat) * scale + height / 2

    land = ''.join(path for _, path in land_paths(project, width, height))
    exact = [project(*p) for p in places]
    markers = spread(exact, 31)
    line = ' '.join(f'{x:.0f},{y:.0f}' for x, y in markers)
    dots = ''.join(f'<g><circle cx="{x:.0f}" cy="{y:.0f}" r="14"/><text x="{x:.0f}" y="{y + 5.6:.0f}">{i}</text></g>'
                   for i, (x, y) in enumerate(markers, 1))
    names = ''.join(f'<li>{escape(name)}</li>' for name in route)
    return f'''<figure class="route-map">
        <svg viewBox="0 0 {width} {height}" role="img" aria-label="Map of the {escape(title)} route">
          <path class="land" d="{land}"/>
          <polyline points="{line}"/>
          {dots}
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
