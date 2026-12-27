<?php
// Settings, database and small helpers.
declare(strict_types=1);

const ADMIN = __DIR__ . '/..';
const SITE = 'https://eastindonesiatours.com';
date_default_timezone_set('Asia/Makassar');

/** A message for the person at the screen. */
final class Problem extends Exception
{
    public function __construct(string $message, public int $status = 422)
    {
        parent::__construct($message);
    }
}

function web_root(): string
{
    return dirname(__DIR__, 2);
}

/** The settings file and all uploads are kept above public_html, out of reach of visitors and of new deploys. */
function private_dir(): string
{
    return getenv('EIT_PRIVATE') ?: dirname(web_root());
}

function config(): array
{
    static $config = null;
    if ($config === null) {
        $file = private_dir() . '/eit-config.php';
        if (!is_file($file)) throw new Problem('File eit-config.php belum ada di atas folder public_html.', 503);
        try {
            $config = require $file;
        } catch (ParseError $e) {
            throw new Problem('Ada salah ketik di eit-config.php baris ' . $e->getLine() . '. Periksa tanda kutip dan koma.', 503);
        }
        if (!is_array($config)) throw new Problem('File eit-config.php tidak berisi pengaturan.', 503);
    }
    return $config;
}

function db(): PDO
{
    static $pdo = null;
    if (!$pdo) {
        $c = config();
        try {
            $pdo = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log('EIT database: ' . $e->getMessage());
            throw new Problem('Database belum tersambung. Periksa nama database, user, dan password di eit-config.php.', 503);
        }
    }
    return $pdo;
}

function q(string $sql, array $values = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($values);
    return $statement;
}

function data_dir(string $sub = ''): string
{
    $dir = private_dir() . '/eit-data' . ($sub ? "/$sub" : '');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new Problem('Folder eit-data tidak bisa dibuat. Periksa izin folder di hosting.', 503);
    }
    return $dir;
}

/** Changes after every edit, so the prepared public pages are made again. */
function site_changed(): void
{
    file_put_contents(data_dir() . '/version', bin2hex(random_bytes(8)), LOCK_EX);
    foreach (glob(data_dir('cache') . '/*') as $file) @unlink($file);
}

function h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Text for the public pages, written exactly like escape() in build.py. */
function esc(string $text, bool $quotes = true): string
{
    return str_replace('&#039;', '&#x27;', htmlspecialchars($text, ($quotes ? ENT_QUOTES : ENT_NOQUOTES) | ENT_SUBSTITUTE, 'UTF-8'));
}

/** Text for the address of a link. */
function url_text(string $text): string
{
    return str_replace('%2F', '/', rawurlencode($text));
}

function slug(string $text): string
{
    $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : $text;
    return substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-'), 0, 80);
}

/** One line of text from a form. */
function text_in(array $in, string $key, string $label, int $max, bool $required = true): string
{
    $value = is_string($in[$key] ?? null) ? trim(preg_replace('/\s+/u', ' ', $in[$key]) ?? '') : '';
    if ($required && $value === '') throw new Problem("$label wajib diisi.");
    if (mb_strlen($value) > $max) throw new Problem("$label maksimal $max karakter.");
    return $value;
}

function create_tables(): void
{
    $end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    foreach ([
        'eit_users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL, last_login DATETIME NULL)',
        'eit_sessions (token CHAR(64) PRIMARY KEY, user_id INT NOT NULL, expires INT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES eit_users(id) ON DELETE CASCADE)',
        'eit_attempts (id INT AUTO_INCREMENT PRIMARY KEY, who VARCHAR(190) NOT NULL, at INT NOT NULL, KEY (who, at))',
        'eit_photos (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE, title VARCHAR(120) NOT NULL,
            alt VARCHAR(200) NOT NULL, w INT NOT NULL, h INT NOT NULL, widths VARCHAR(60) NOT NULL, avif TINYINT NOT NULL, created DATETIME NOT NULL)',
        "eit_articles (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(100) NOT NULL UNIQUE, title VARCHAR(120) NOT NULL,
            summary VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, photo_id INT NULL, day DATE NOT NULL,
            published TINYINT NOT NULL DEFAULT 0, was_online TINYINT NOT NULL DEFAULT 0, updated DATETIME NOT NULL,
            FOREIGN KEY (photo_id) REFERENCES eit_photos(id))",
        // A photo that belongs to the website has its name in "source", an uploaded one has a photo_id.
        // Empty caption and alt: use the text that came with the photo.
        'eit_gallery (id INT AUTO_INCREMENT PRIMARY KEY, section VARCHAR(30) NOT NULL, pos INT NOT NULL,
            source VARCHAR(80) NULL UNIQUE, photo_id INT NULL, caption VARCHAR(120) NULL, alt VARCHAR(200) NULL, hidden TINYINT NOT NULL DEFAULT 0,
            KEY (section, pos), UNIQUE (section, photo_id), FOREIGN KEY (photo_id) REFERENCES eit_photos(id))',
        // Tours and settings that were changed here, as JSON. Without "data" the website keeps its own text.
        'eit_items (kind VARCHAR(20) NOT NULL, name VARCHAR(80) NOT NULL, data MEDIUMTEXT NULL, draft MEDIUMTEXT NULL,
            hidden TINYINT NOT NULL DEFAULT 0, updated DATETIME NOT NULL, PRIMARY KEY (kind, name))',
        'eit_versions (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(20) NOT NULL, name VARCHAR(80) NOT NULL, data MEDIUMTEXT NOT NULL,
            who VARCHAR(80) NOT NULL, created DATETIME NOT NULL, KEY (kind, name))',
    ] as $table) db()->exec("CREATE TABLE IF NOT EXISTS $table$end");
}

/** Adds the tables that came with a newer version of the dashboard. */
function update_tables(): void
{
    if (!q("SHOW TABLES LIKE 'eit_versions'")->fetch()) create_tables();
}

/** Everything of one kind that was changed in the dashboard: name => data, draft, hidden, updated. */
function items(string $kind, ?array $preview = null): array
{
    static $items = [];
    if ($preview) return $items[$kind] = $preview + items($kind);  // for this request only
    if (!isset($items[$kind])) {
        $items[$kind] = [];
        foreach (q('SELECT * FROM eit_items WHERE kind = ? ORDER BY name', [$kind])->fetchAll() as $row) {
            foreach (['data', 'draft'] as $key) $row[$key] = $row[$key] === null ? null : json_decode($row[$key], true);
            $items[$kind][$row['name']] = $row;
        }
    }
    return $items[$kind];
}
