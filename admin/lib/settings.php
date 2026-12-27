<?php
// Logo, name, contact details and social media, the same on every page.
// The website is built with the standard values below; settings_page() swaps those that were changed.
declare(strict_types=1);

const DEFAULT_WHATSAPP = '628114616461';
const DEFAULT_SETTINGS = [
    'logo' => '',
    'name' => 'PT Indonesia Timur Wisata',
    'tagline' => 'Tours & Travel',
    'whatsapp' => '+62 811 461 6461',
    'email' => 'info@eastindonesiatours.com',
    'email2' => 'budinmks@yahoo.com',
    'street' => 'Veteran Regency Blok B no. 2',
    'street2' => 'Jl. Veteran Selatan',
    'city' => 'Makassar',
    'postcode' => '90135',
    'facebook' => 'https://www.facebook.com/eastindonesiatours.com',
    'instagram' => 'https://www.instagram.com/eastindonesiatours/',
    'x' => 'https://x.com/eastindonesia',
    'linkedin' => 'https://www.linkedin.com/in/eastindonesiatours/',
];
const SOCIAL = ['facebook' => ['Facebook', 'facebook.com'], 'instagram' => ['Instagram', 'instagram.com'], 'x' => ['X', 'x.com'], 'linkedin' => ['LinkedIn', 'linkedin.com']];

function settings(): array
{
    return (items('settings')['site']['data'] ?? null ?: []) + DEFAULT_SETTINGS;
}

/** The changes for a page, as "old text" => "new text". */
function setting_changes(array $s, callable $e): array
{
    $old = DEFAULT_SETTINGS;
    $changes = [];
    if ($s['name'] . $s['tagline'] !== $old['name'] . $old['tagline']) {
        $changes['<span>PT Indonesia Timur Wisata <small>Tours &amp; Travel</small></span>'] = "<span>{$e($s['name'])} <small>{$e($s['tagline'])}</small></span>";
    }
    if ($s['whatsapp'] !== $old['whatsapp']) {
        $digits = preg_replace('/\D/', '', $s['whatsapp']);
        $changes += [DEFAULT_WHATSAPP => $digits, '+62&nbsp;811&nbsp;461&nbsp;6461' => str_replace(' ', '&nbsp;', $s['whatsapp']), $old['whatsapp'] => $s['whatsapp']];
    }
    if ($s['email'] !== $old['email']) $changes[$old['email']] = $e($s['email']);
    if ($s['email2'] !== $old['email2']) {
        $changes['<br>CC: <a href="mailto:budinmks@yahoo.com">budinmks@yahoo.com</a>'] = $s['email2'] ? "<br>CC: <a href=\"mailto:{$e($s['email2'])}\">{$e($s['email2'])}</a>" : '';
    }
    $address = fn($a) => [$a['street'], $a['street2'], $a['city'], $a['postcode']];
    if ($address($s) !== $address($old)) {
        $line = $e(implode(', ', array_filter([$s['street'], $s['street2']])));
        $city = $e(trim("{$s['city']} {$s['postcode']}"));
        $changes += ['Veteran Regency B2, Jl. Veteran Selatan' => $line, 'Makassar 90135, Indonesia' => "$city, Indonesia",
            'Veteran Regency Blok B no. 2<br>Jl. Veteran Selatan' => implode('<br>', array_map($e, array_filter([$s['street'], $s['street2']]))),
            '"addressLocality": "Makassar"' => "\"addressLocality\": \"{$e($s['city'])}\"", '"postalCode": "90135"' => "\"postalCode\": \"{$e($s['postcode'])}\""];
    }
    foreach (SOCIAL as $key => $_) if ($s[$key] && $s[$key] !== $old[$key]) $changes[$old[$key]] = $e($s[$key]);
    if ($s['logo']) {
        $changes += ['/assets/img/logo-bird.webp' => "/media/{$s['logo']}-208.webp", '/assets/img/favicon-bird.png' => "/media/{$s['logo']}-64.png",
            '/assets/img/touch-icon-bird.png' => "/media/{$s['logo']}-180.png"];
    }
    return $changes;
}

function settings_page(string $html, array $s): string
{
    foreach (SOCIAL as $key => [$name]) {  // an empty address: no icon
        if ($s[$key]) continue;
        $url = preg_quote(DEFAULT_SETTINGS[$key], '~');
        $html = preg_replace(["~\\s*<li><a href=\"$url\" aria-label=\"$name\">.*?</li>~s", "~,\\s*\"$url\"~", "~\"$url\"(,\\s*)?~"], '', $html);
    }
    $in_html = setting_changes($s, 'esc');
    if (!$in_html) return $html;
    $in_data = setting_changes($s, fn($text) => substr(json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG), 1, -1));
    $parts = preg_split('~(<script type="application/ld\+json">.*?</script>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    return implode('', array_map(fn($part) => strtr($part, str_starts_with($part, '<script type="application/ld+json">') ? $in_data : $in_html), $parts));
}

function settings_in(array $in, array $old): array
{
    $s = [
        'logo' => is_string($in['logo'] ?? null) && ($in['logo'] === '' || is_file(data_dir('photos') . '/' . basename($in['logo']) . '-208.webp')) ? basename($in['logo']) : $old['logo'],
        'name' => text_in($in, 'name', 'Nama di sebelah logo', 30),
        'tagline' => text_in($in, 'tagline', 'Teks kecil di bawah nama', 30, false),
        'whatsapp' => text_in($in, 'whatsapp', 'Nomor WhatsApp', 22),
        'email' => strtolower(text_in($in, 'email', 'Email', 100)),
        'email2' => strtolower(text_in($in, 'email2', 'Email kedua', 100, false)),
        'street' => text_in($in, 'street', 'Alamat', 60),
        'street2' => text_in($in, 'street2', 'Alamat baris kedua', 60, false),
        'city' => text_in($in, 'city', 'Kota', 40),
        'postcode' => text_in($in, 'postcode', 'Kode pos', 10, false),
    ];
    // People abroad need the number with the country code
    $s['whatsapp'] = preg_replace('/^0/', '+62 ', $s['whatsapp']);
    if (!preg_match('/^\+[1-9][\d ]{8,20}$/', $s['whatsapp'])) throw new Problem('Nomor WhatsApp ditulis dengan kode negara, contoh +62 811 461 6461.');
    foreach (['email' => 'Email', 'email2' => 'Email kedua'] as $key => $label) {
        if ($s[$key] !== '' && !filter_var($s[$key], FILTER_VALIDATE_EMAIL)) throw new Problem("$label tidak benar.");
    }
    foreach (SOCIAL as $key => [$name, $domain]) {
        $s[$key] = text_in($in, $key, $name, 200, false);
        if ($s[$key] !== '' && !preg_match('~^https://([a-z]+\.)?' . preg_quote($domain, '~') . '/[^\s"<>]+$~i', $s[$key])) {
            throw new Problem("Alamat $name harus lengkap, contoh " . DEFAULT_SETTINGS[$key]);
        }
    }
    return $s;
}

/** A logo in the sizes the website needs, the face beside a testimonial or the logo of a partner. */
function add_logo(array $file, string $use = 'logo'): string
{
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new Problem('Gambar gagal di-upload. Coba lagi.');
    $info = @getimagesize($file['tmp_name']);
    if (($info[2] ?? 0) !== IMAGETYPE_PNG || $info[0] * $info[1] > 4_000_000) throw new Problem('Gambar tidak bisa dibaca. Pakai file PNG, JPG, WebP, atau SVG.');
    if (max($info[0], $info[1]) < 112) throw new Problem('Gambar terlalu kecil. Pakai gambar minimal 200 × 200 piksel.');
    $image = @imagecreatefrompng($file['tmp_name']) ?: throw new Problem('Gambar tidak bisa dibaca. Simpan ulang sebagai PNG.');
    $name = "$use-" . bin2hex(random_bytes(4));
    $base = data_dir('photos') . "/$name";
    if ($use !== 'logo') {
        // A face fills its circle, from a little above the middle. A partner logo is at most 300 x 140
        $side = min($info[0], $info[1]);
        $scale = min(300 / $info[0], 140 / $info[1], 1);
        [$x, $y, $from_w, $from_h, $w, $h] = $use === 'face' ? [intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 3), $side, $side, 112, 112]
            : [0, 0, $info[0], $info[1], max(1, (int) round($info[0] * $scale)), max(1, (int) round($info[1] * $scale))];
        $small = imagecreatetruecolor($w, $h);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, $x, $y, $w, $h, $from_w, $from_h);
        return imagewebp($small, "$base-$w.webp", 85) ? "/media/$name-$w.webp" : throw new Problem('Gambar tidak bisa disimpan di hosting.', 500);
    }
    // Phones put the icon on a black field when it is transparent, so the largest one gets the ivory of the website
    foreach ([[208, 'webp', false], [64, 'png', false], [180, 'png', true]] as [$size, $kind, $filled]) {
        $square = imagecreatetruecolor($size, $size);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, $filled ? imagecolorallocate($square, 232, 224, 207) : imagecolorallocatealpha($square, 255, 255, 255, 127));
        imagealphablending($square, true);
        $room = $filled ? $size * .84 : $size;
        $scale = $room / max($info[0], $info[1]);
        [$w, $h] = [max(1, (int) round($info[0] * $scale)), max(1, (int) round($info[1] * $scale))];
        imagecopyresampled($square, $image, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, $info[0], $info[1]);
        if (!($kind === 'webp' ? imagewebp($square, "$base-$size.webp", 90) : imagepng($square, "$base-$size.png", 9))) throw new Problem('Logo tidak bisa disimpan di hosting.', 500);
    }
    return $name;
}
