<?php
// Everything the dashboard can change.
declare(strict_types=1);

function article(int $id): ?array
{
    return q('SELECT a.*, p.name, p.alt, p.w, p.h, p.widths, p.avif, p.title AS photo_title FROM eit_articles a
              LEFT JOIN eit_photos p ON p.id = a.photo_id WHERE a.id = ?', [$id])->fetch() ?: null;
}

function photo_json(array $photo): array
{
    return ['id' => (int) $photo['id'], 'ref' => "up:{$photo['name']}", 'title' => $photo['title'], 'alt' => $photo['alt'],
        'w' => (int) $photo['w'], 'h' => (int) $photo['h'], 'thumb' => thumb($photo)];
}

function run_action(string $action, array $in): array
{
    if ($action === 'login') return login($in) ?? ['go' => '/admin/'];
    if ($action === 'setup') return setup($in) ?? ['go' => '/admin/'];
    $user = user() ?? throw new Problem('Sesi Anda sudah berakhir. Buka dashboard di tab baru, masuk lagi, lalu simpan ulang di sini.', 401);
    $id = (int) ($in['id'] ?? 0);

    switch ($action) {
        case 'logout':
            logout();
            return ['go' => '/admin/'];

        case 'article-save':
            return save_article($id, $in);

        case 'article-delete':
            q('DELETE FROM eit_articles WHERE id = ?', [$id]);
            site_changed();
            return ['go' => '/admin/?p=articles'];

        case 'photo-list':
            return ['photos' => array_map('photo_json', q('SELECT * FROM eit_photos ORDER BY id DESC')->fetchAll())];

        case 'photo-add':
            $title = text_in($in, 'title', 'Nama foto', 120, false);
            return ['photo' => photo_json(add_photo($_FILES['photo'] ?? [], $title, text_in($in, 'alt', 'Keterangan', 200, false)))];

        case 'photo-save':
            q('UPDATE eit_photos SET title = ?, alt = ? WHERE id = ?', [text_in($in, 'title', 'Nama foto', 120), text_in($in, 'alt', 'Keterangan', 200, false), $id]);
            site_changed();
            return ['saved' => true];

        case 'photo-delete':
            remove_photo($id);
            return ['saved' => true];

        case 'gallery-add':
            $section = section_in($in);
            $pos = (int) q('SELECT COALESCE(MIN(pos), 1) FROM eit_gallery WHERE section = ?', [$section])->fetchColumn();
            foreach (array_reverse(array_slice((array) ($in['photos'] ?? []), 0, 50)) as $photo) {
                if (!q('SELECT 1 FROM eit_photos WHERE id = ?', [(int) $photo])->fetch()) continue;
                q('INSERT IGNORE INTO eit_gallery (section, pos, photo_id) VALUES (?, ?, ?)', [$section, --$pos, (int) $photo]);
            }
            site_changed();
            return ['saved' => true];

        case 'gallery-order':
            $section = section_in($in);
            db()->beginTransaction();
            foreach (array_values((array) ($in['order'] ?? [])) as $i => $item) {
                q('UPDATE eit_gallery SET pos = ? WHERE id = ? AND section = ?', [$i + 1, (int) $item, $section]);
            }
            db()->commit();
            site_changed();
            return ['saved' => true];

        case 'gallery-save':
            q('UPDATE eit_gallery SET caption = ?, alt = ? WHERE id = ?', [text_in($in, 'caption', 'Judul foto', 120), text_in($in, 'alt', 'Keterangan', 200, false), $id]);
            site_changed();
            return ['saved' => true];

        case 'gallery-hide':  // photos that came with the website can be hidden and shown again
            q('UPDATE eit_gallery SET hidden = ? WHERE id = ?', [empty($in['hidden']) ? 0 : 1, $id]);
            site_changed();
            return ['saved' => true];

        case 'gallery-remove':
            q('DELETE FROM eit_gallery WHERE id = ? AND photo_id IS NOT NULL', [$id]);
            site_changed();
            return ['saved' => true];

        case 'site-photos':
            return ['photos' => array_map(fn($name, $p) => ['id' => $name, 'ref' => (string) $name, 'title' => $p['caption'], 'alt' => $p['alt'], 'w' => $p['w'],
                'thumb' => "/assets/img/photos/$name-{$p['widths'][0]}.webp"], array_keys(site_data('photos')), array_values(site_data('photos')))];

        case 'item-save':
            return save_item($in, $user['name']);

        case 'item-discard':
            return discard_draft($in);

        case 'tour-hide':
            return hide_tour($in);

        case 'tour-delete':
            return delete_tour($in);

        case 'logo-add':
            return ['logo' => add_logo($_FILES['photo'] ?? [], in_array($in['use'] ?? '', ['face', 'partner'], true) ? $in['use'] : 'logo')];

        case 'password':
            check_attempts("user:{$user['id']}");
            if (!password_verify(is_string($in['old'] ?? null) ? $in['old'] : '', $user['password'])) {
                failed_attempt("user:{$user['id']}");
                throw new Problem('Password lama salah.', 403);
            }
            q('UPDATE eit_users SET password = ? WHERE id = ?', [password_in($in), $user['id']]);
            q('DELETE FROM eit_sessions WHERE user_id = ? AND token <> ?', [$user['id'], session_hash()]);
            return ['saved' => true];

        case 'user-add':
            add_user($in);
            return ['go' => '/admin/?p=account'];

        case 'user-delete':
            if ($id === (int) $user['id']) throw new Problem('Akun yang sedang dipakai tidak bisa dihapus.');
            q('DELETE FROM eit_users WHERE id = ?', [$id]);
            return ['go' => '/admin/?p=account'];
    }
    throw new Problem('Perintah tidak dikenal.', 404);
}

function section_in(array $in): string
{
    $section = is_string($in['section'] ?? null) ? $in['section'] : '';
    if (!isset(gallery_source()['sections'][$section])) throw new Problem('Bagian galeri tidak dikenal.');
    return $section;
}

/** A draft only needs a title. An article on the website needs everything. */
function save_article(int $id, array $in): array
{
    $publish = !empty($in['published']);
    $old = $id ? (article($id) ?? throw new Problem('Artikel ini sudah dihapus.', 404)) : null;
    $title = text_in($in, 'title', 'Judul', 90);
    $summary = text_in($in, 'summary', 'Ringkasan', 180, $publish);
    $body = clean_html(is_string($in['body'] ?? null) ? substr($in['body'], 0, 400_000) : '');
    $day = DateTime::createFromFormat('!Y-m-d', is_string($in['day'] ?? null) ? $in['day'] : '');
    if (!$day) throw new Problem('Tanggal tidak benar.');
    $photo = (int) ($in['photo'] ?? 0) ?: null;
    if ($photo && !q('SELECT 1 FROM eit_photos WHERE id = ?', [$photo])->fetch()) throw new Problem('Foto utama sudah tidak ada. Pilih foto lain.');
    if ($publish && !$photo) throw new Problem('Pilih foto utama dulu.');
    if ($publish && trim(strip_tags($body)) === '') throw new Problem('Isi artikel masih kosong.');

    // The address follows the title until the article has been online, then it stays the same
    $slug = $old['slug'] ?? '';
    if (!$old || !$old['was_online']) {
        $base = slug($title) ?: 'article';
        for ($slug = $base, $n = 2; is_dir(web_root() . "/travel-info/$slug") || q('SELECT 1 FROM eit_articles WHERE slug = ? AND id <> ?', [$slug, $id])->fetch(); $n++) {
            $slug = "$base-$n";
        }
    }
    $online = (int) ($publish || ($old['was_online'] ?? 0));
    $values = [$slug, $title, $summary, $body, $photo, $day->format('Y-m-d'), (int) $publish, $online];
    if ($old) {
        q('UPDATE eit_articles SET slug = ?, title = ?, summary = ?, body = ?, photo_id = ?, day = ?, published = ?, was_online = ?, updated = NOW() WHERE id = ?', [...$values, $id]);
    } else {
        q('INSERT INTO eit_articles (slug, title, summary, body, photo_id, day, published, was_online, updated) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())', $values);
        $id = (int) db()->lastInsertId();
    }
    site_changed();
    return ['id' => $id, 'body' => $body, 'published' => $publish, 'url' => "/travel-info/$slug/"];
}
