<?php
// Accounts, sessions and protection against guessing.
declare(strict_types=1);

const COOKIE = 'eit_admin';
const SESSION_DAYS = 14;

function set_session(string $token, int $expires): void
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    setcookie(COOKIE, $token, ['expires' => $expires, 'path' => '/admin/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

function session_hash(): ?string
{
    $token = $_COOKIE[COOKIE] ?? '';
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : null;
}

function user(): ?array
{
    static $user = false;
    if ($user === false) {
        $hash = session_hash();
        $user = $hash ? (q('SELECT u.* FROM eit_sessions s JOIN eit_users u ON u.id = s.user_id
                            WHERE s.token = ? AND s.expires > ?', [$hash, time()])->fetch() ?: null) : null;
    }
    return $user;
}

/** Ten wrong tries in 15 minutes per address and per visitor, then wait. */
function check_attempts(string ...$keys): void
{
    q('DELETE FROM eit_attempts WHERE at < ?', [time() - 900]);
    foreach ($keys as $key) {
        if ((int) q('SELECT COUNT(*) FROM eit_attempts WHERE who = ?', [$key])->fetchColumn() >= 10) {
            throw new Problem('Terlalu banyak percobaan. Coba lagi 15 menit lagi.', 429);
        }
    }
}

function failed_attempt(string ...$keys): void
{
    foreach ($keys as $key) q('INSERT INTO eit_attempts (who, at) VALUES (?, ?)', [$key, time()]);
}

function visitor(): string
{
    return 'ip:' . substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

function login(array $in): void
{
    $email = strtolower(text_in($in, 'email', 'Email', 190));
    $keys = [visitor(), 'mail:' . substr($email, 0, 180)];
    check_attempts(...$keys);
    $user = q('SELECT * FROM eit_users WHERE email = ?', [$email])->fetch();
    // Without an account the check takes just as long, so nobody can find out which addresses exist
    $hash = $user['password'] ?? '$2y$10$BJjh5l4gyBY58agtE8iUceVqsZdBZGjoH/AHMO7WjKOvtzLaUiPpK';
    if (!password_verify(is_string($in['password'] ?? null) ? $in['password'] : '', $hash) || !$user) {
        failed_attempt(...$keys);
        throw new Problem('Email atau password salah.', 403);
    }
    start_session($user['id']);
}

function start_session(int $user_id): void
{
    $token = bin2hex(random_bytes(32));
    $expires = time() + SESSION_DAYS * 86400;
    q('DELETE FROM eit_sessions WHERE expires < ?', [time()]);
    q('INSERT INTO eit_sessions (token, user_id, expires) VALUES (?, ?, ?)', [hash('sha256', $token), $user_id, $expires]);
    q('UPDATE eit_users SET last_login = NOW() WHERE id = ?', [$user_id]);
    set_session($token, $expires);
}

function logout(): void
{
    q('DELETE FROM eit_sessions WHERE token = ?', [session_hash()]);
    set_session('', 1);
}

function password_in(array $in, string $key = 'password'): string
{
    $password = is_string($in[$key] ?? null) ? $in[$key] : '';
    if (mb_strlen($password) < 10) throw new Problem('Password minimal 10 karakter.');
    if (strlen($password) > 72) throw new Problem('Password terlalu panjang.');
    return password_hash($password, PASSWORD_BCRYPT);
}

function add_user(array $in): int
{
    $name = text_in($in, 'name', 'Nama', 80);
    $email = strtolower(text_in($in, 'email', 'Email', 190));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Problem('Alamat email tidak benar.');
    $password = password_in($in);
    if (q('SELECT 1 FROM eit_users WHERE email = ?', [$email])->fetch()) throw new Problem('Email ini sudah punya akun.');
    q('INSERT INTO eit_users (name, email, password) VALUES (?, ?, ?)', [$name, $email, $password]);
    return (int) db()->lastInsertId();
}

function installed(): bool
{
    return (bool) q("SHOW TABLES LIKE 'eit_users'")->fetch() && (bool) q('SELECT 1 FROM eit_users LIMIT 1')->fetch();
}

/** Makes the first account. Later the same key sets a new password for an account that exists. */
function setup(array $in): void
{
    create_tables();
    check_attempts(visitor(), 'setup');
    $key = (string) (config()['setup_key'] ?? '');
    if (strlen($key) < 16 || $key === 'GANTI-KODE-INI') throw new Problem('Isi setup_key di eit-config.php dulu, minimal 16 karakter.');
    if (!hash_equals($key, is_string($in['key'] ?? null) ? trim($in['key']) : '')) {
        failed_attempt(visitor(), 'setup');
        throw new Problem('Kode salah. Samakan dengan setup_key di eit-config.php.', 403);
    }
    if (!installed()) {
        data_dir('photos');
        $id = add_user($in);
        site_changed();
    } else {
        $id = q('SELECT id FROM eit_users WHERE email = ?', [strtolower(text_in($in, 'email', 'Email', 190))])->fetchColumn();
        if (!$id) throw new Problem('Tidak ada akun dengan email ini.');
        q('UPDATE eit_users SET password = ? WHERE id = ?', [password_in($in), $id]);
        q('DELETE FROM eit_sessions WHERE user_id = ?', [$id]);
    }
    start_session((int) $id);
}
