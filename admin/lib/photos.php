<?php
// The photo library: small WebP (and AVIF) files made from every upload.
declare(strict_types=1);

const PHOTO_WIDTHS = [400, 800, 1200, 1600];

function add_photo(array $file, string $title, string $alt): array
{
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new Problem('Foto gagal di-upload. Coba lagi, atau pakai file yang lebih kecil.');
    }
    $info = @getimagesize($file['tmp_name']);
    $read = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$info[2] ?? 0] ?? null;
    if (!$read) throw new Problem('Pakai foto JPG, PNG, atau WebP.');
    if ($info[0] * $info[1] > 30_000_000) throw new Problem('Foto terlalu besar. Kecilkan dulu sampai lebar 2000 piksel.');
    if ($info[0] < 400) throw new Problem('Foto terlalu kecil. Lebar minimal 400 piksel, sebaiknya 1600.');
    $image = @$read($file['tmp_name']);
    if (!$image) throw new Problem('Foto tidak bisa dibaca. Simpan ulang sebagai JPG lalu coba lagi.');
    $image = upright($image, $file['tmp_name'], $info[2]);

    $title = $title ?: 'Foto';
    $name = substr(slug($title) ?: 'foto', 0, 50) . '-' . bin2hex(random_bytes(4));
    $dir = data_dir('photos');
    [$w, $h] = [imagesx($image), imagesy($image)];
    $widths = [];
    foreach (PHOTO_WIDTHS as $width) {
        $width = min($width, $w);
        if (!$widths || $width >= end($widths) * 1.15) $widths[] = $width;
    }
    $avif = function_exists('imageavif');
    try {
        foreach ($widths as $width) {
            $small = resized($image, 0, 0, $w, $h, $width, (int) round($width * $h / $w));
            if (!imagewebp($small, "$dir/$name-$width.webp", $width < 1000 ? 70 : 62)) throw new Problem('Foto tidak bisa disimpan di hosting.', 500);
            $avif = $avif && @imageavif($small, "$dir/$name-$width.avif", $width < 1000 ? 54 : 48, 7) && filesize("$dir/$name-$width.avif") > 0;
        }
        // Share picture, 1.905 : 1
        $crop = min($w, (int) round($h * 1.905));
        $cut = (int) round($crop / 1.905);
        $share = min(1200, $crop);
        $shared = resized($image, intdiv($w - $crop, 2), intdiv($h - $cut, 2), $crop, $cut, $share, (int) round($share / 1.905));
        imagejpeg($shared, "$dir/$name-share.jpg", 78);
        $last = end($widths);
        q('INSERT INTO eit_photos (name, title, alt, w, h, widths, avif, created) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [$name, $title, $alt, $last, (int) round($last * $h / $w), implode(',', $widths), (int) $avif]);
    } catch (Throwable $e) {
        remove_files($name);
        throw $e;
    }
    return q('SELECT * FROM eit_photos WHERE id = ?', [db()->lastInsertId()])->fetch();
}

function resized(GdImage $image, int $x, int $y, int $w, int $h, int $to_w, int $to_h): GdImage
{
    $small = imagecreatetruecolor($to_w, max(1, $to_h));
    imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));  // behind transparent parts
    imagecopyresampled($small, $image, 0, 0, $x, $y, $to_w, max(1, $to_h), $w, $h);
    return $small;
}

/** Phones save the rotation separately. The website files carry no such data, nor the location. */
function upright(GdImage $image, string $file, int $type): GdImage
{
    if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) return $image;
    $turn = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file)['Orientation'] ?? 1] ?? 0;
    return $turn ? imagerotate($image, $turn, 0) : $image;
}

function remove_files(string $name): void
{
    if (!preg_match('/^[a-z0-9-]+$/', $name)) return;
    foreach (glob(data_dir('photos') . "/$name-{*.webp,*.avif,share.jpg}", GLOB_BRACE) as $file) @unlink($file);
}

/** Where a photo is used, so it is never deleted by accident. */
function photo_uses(array $photo): array
{
    $uses = q('SELECT title FROM eit_articles WHERE photo_id = ? OR body LIKE ?', [$photo['id'], "%/media/{$photo['name']}-%"])->fetchAll(PDO::FETCH_COLUMN);
    if (q('SELECT 1 FROM eit_gallery WHERE photo_id = ?', [$photo['id']])->fetch()) $uses[] = 'Galeri';
    foreach (q('SELECT kind, name FROM eit_items WHERE data LIKE ? OR draft LIKE ?', array_fill(0, 2, "%\"up:{$photo['name']}\"%"))->fetchAll() as $item) $uses[] = ['tour' => 'Paket ', 'page' => 'Halaman '][$item['kind']] . $item['name'];
    return $uses;
}

function remove_photo(int $id): void
{
    $photo = q('SELECT * FROM eit_photos WHERE id = ?', [$id])->fetch() ?: throw new Problem('Foto tidak ditemukan.', 404);
    if ($uses = photo_uses($photo)) throw new Problem('Foto masih dipakai di: ' . implode(', ', $uses) . '. Lepas dulu dari sana.');
    q('DELETE FROM eit_photos WHERE id = ?', [$id]);
    remove_files($photo['name']);
}

function thumb(array $photo): string
{
    return "/media/{$photo['name']}-" . explode(',', $photo['widths'])[0] . '.webp';
}
