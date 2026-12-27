<?php
// Saving tours, pages, testimonials and settings: a draft first, then online. Every version that was online is kept.
declare(strict_types=1);

const VERSIONS_KEPT = 30;
const KINDS = ['tour', 'page', 'reviews', 'settings'];  // also the names of the views

/** What the website shows without the dashboard, or null for a new tour. */
function original(string $kind, string $name): ?array
{
    return match ($kind) {
        'settings' => DEFAULT_SETTINGS,
        'reviews' => site_data('reviews'),
        'page' => page_info($name) ? [] : null,  // only the changes are kept
        default => site_data('tours')[$name] ?? null,
    };
}

/** The text to edit: the draft, else what is online. */
function latest(string $kind, string $name): ?array
{
    $item = items($kind)[$name] ?? null;
    return $item['draft'] ?? $item['data'] ?? original($kind, $name);
}

function versions(string $kind, string $name): array
{
    return q('SELECT id, who, created FROM eit_versions WHERE kind = ? AND name = ? ORDER BY id DESC', [$kind, $name])->fetchAll();
}

/** An earlier version, "original" is the one that came with the website. */
function version(string $kind, string $name, string $id): ?array
{
    if ($id === 'original') return original($kind, $name);
    $data = q('SELECT data FROM eit_versions WHERE id = ? AND kind = ? AND name = ?', [(int) $id, $kind, $name])->fetchColumn();
    return $data ? json_decode($data, true) : null;
}

function kind_in(array $in): array
{
    $kind = $in['kind'] ?? '';
    $name = is_string($in['name'] ?? null) ? $in['name'] : '';
    if (!is_string($kind) || !in_array($kind, KINDS, true) || (in_array($kind, ['settings', 'reviews'], true) && $name !== 'site') || ($kind === 'page' && !page_info($name))) throw new Problem('Perintah tidak dikenal.', 404);
    if ($name !== '' && original($kind, $name) === null && !isset(items($kind)[$name])) throw new Problem('Paket ini sudah dihapus.', 404);
    return [$kind, $name];
}

function save_item(array $in, string $who): array
{
    [$kind, $name] = kind_in($in);
    $publish = !empty($in['published']);
    $old = $name === '' ? null : latest($kind, $name);
    $form = is_array($in['data'] ?? null) ? $in['data'] : [];
    $data = match ($kind) {
        'tour' => tour_in($form, $old ?? [], $publish),
        'page' => page_in($name, $form),
        'reviews' => reviews_in($form),
        'settings' => settings_in($form, $old),
    };
    $text = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    // The address of a new tour follows its name until it is online, then it stays the same
    if ($kind === 'tour' && ($name === '' || (!original($kind, $name) && !isset(items($kind)[$name]['data'])))) {
        $slug = new_tour_slug($data['title'], $name);
        if ($name !== '' && $slug !== $name) q('UPDATE eit_items SET name = ? WHERE kind = ? AND name = ?', [$slug, $kind, $name]);
        $name = $slug;
    }
    q('INSERT IGNORE INTO eit_items (kind, name, updated) VALUES (?, ?, NOW())', [$kind, $name]);
    if ($publish) {
        $same = $kind === 'page' ? !$data : !array_filter(original($kind, $name) ?? ['new' => true], fn($value, $key) => ($data[$key] ?? '') != $value, ARRAY_FILTER_USE_BOTH);
        q('UPDATE eit_items SET data = ?, draft = NULL, hidden = 0, updated = NOW() WHERE kind = ? AND name = ?', [$same ? null : $text, $kind, $name]);
        q('INSERT INTO eit_versions (kind, name, data, who, created) VALUES (?, ?, ?, ?, NOW())', [$kind, $name, $text, $who]);
        $keep = array_column(array_slice(versions($kind, $name), 0, VERSIONS_KEPT), 'id');
        q('DELETE FROM eit_versions WHERE kind = ? AND name = ? AND id < ?', [$kind, $name, min($keep)]);
        site_changed();
    } else {
        q('UPDATE eit_items SET draft = ?, updated = NOW() WHERE kind = ? AND name = ?', [$text, $kind, $name]);
    }
    return ['name' => $name];
}

function item_page(string $kind, string $name): string
{
    return '/admin/?p=' . $kind . ($name === 'site' ? '' : "&name=$name");
}

function discard_draft(array $in): array
{
    [$kind, $name] = kind_in($in);
    q('UPDATE eit_items SET draft = NULL WHERE kind = ? AND name = ?', [$kind, $name]);
    q('DELETE FROM eit_items WHERE data IS NULL AND draft IS NULL AND hidden = 0');
    return ['go' => original($kind, $name) !== null || isset(items($kind)[$name]['data']) ? item_page($kind, $name) : '/admin/?p=tours'];
}

function hide_tour(array $in): array
{
    [$kind, $name] = kind_in(['kind' => 'tour'] + $in);
    $hidden = empty($in['hidden']) ? 0 : 1;
    if ($hidden && count(tours()) <= 6) throw new Problem('Minimal 6 paket harus tetap tampil di website.');
    q('INSERT INTO eit_items (kind, name, hidden, updated) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE hidden = VALUES(hidden)', [$kind, $name, $hidden]);
    site_changed();
    return ['go' => item_page($kind, $name)];
}

/** Only for tours that were made in the dashboard. */
function delete_tour(array $in): array
{
    [$kind, $name] = kind_in(['kind' => 'tour'] + $in);
    if (original($kind, $name)) throw new Problem('Paket bawaan website hanya bisa disembunyikan.');
    foreach (['eit_items', 'eit_versions'] as $table) q("DELETE FROM $table WHERE kind = ? AND name = ?", [$kind, $name]);
    site_changed();
    return ['go' => '/admin/?p=tours'];
}

function item_preview(string $kind, string $name): string
{
    if ($kind !== 'tour') {
        if ($kind !== 'page') $name = 'site';
        items($kind, [$name => ['data' => latest($kind, $name)]]);
        return site_page(match ($kind) { 'settings' => '/contact/', 'reviews' => '/', 'page' => page_info($name)['url'] ?? '/' });
    }
    $tour = latest('tour', $name) ?? throw new Problem('Paket tidak ditemukan.', 404);
    $tour['itinerary'] = $tour['itinerary'] ?: [['day' => '1', 'title' => '', 'meals' => '', 'stay' => '', 'text' => '']];
    $tour['photos'] = $tour['photos'] ?: [$tour['photo']];
    $tour['route'] = $tour['route'] ?: ['Makassar'];
    return finish(tour_page(['slug' => $name] + $tour));
}
