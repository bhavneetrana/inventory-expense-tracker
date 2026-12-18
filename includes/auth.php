<?php
/**
 * includes/auth.php
 * ---------------------------------------------------------------------
 * Everything about "who is logged in": starting the session,
 * logging in and out, and protecting pages.
 *
 * How login works in this app:
 *   1. login.php checks the email + password against the users table.
 *   2. On success it stores the user's id in $_SESSION['user_id'].
 *   3. PHP remembers $_SESSION between page loads using a cookie.
 *   4. Every protected page calls require_login(), which checks that id.
 */

/**
 * Start (or resume) the PHP session with safe cookie settings.
 */
function start_session(): void
{
    // Already started? Nothing to do.
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Our own cookie name instead of the generic "PHPSESSID".
    session_name('IET_SESSION');

    session_set_cookie_params([
        'lifetime' => 0,          // cookie disappears when the browser closes
        'path'     => '/',        // valid for the whole site
        'httponly' => true,       // JavaScript cannot read it (protects against XSS cookie theft)
        'samesite' => 'Lax',      // not sent on POSTs from other websites (extra CSRF protection)
        'secure'   => is_https(),   // HTTPS-only cookie when the site uses HTTPS
    ]);

    // On Vercel, keep sessions in the database (see DbSessionHandler below).
    if (SESSION_DRIVER === 'database') {
        session_set_save_handler(new DbSessionHandler(), true);
    }

    session_start();
}

/**
 * True when the visitor is on HTTPS (directly, or through a trusted proxy like Vercel).
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return TRUST_PROXY && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * Stores PHP sessions in the "sessions" table instead of files.
 * Needed on serverless hosting (Vercel): each request can run on a different
 * short-lived server, so a session file saved by one would be missing on the next.
 * PHP calls these methods itself; we never call them directly.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true; // nothing to open: db() connects when needed
    }

    public function close(): bool
    {
        return true;
    }

    // Load the saved session data for this session id ('' if none yet).
    public function read(string $id): string|false
    {
        $stmt = db()->prepare('SELECT data FROM sessions WHERE id = ?');
        $stmt->execute([$id]);
        return (string) ($stmt->fetchColumn() ?: '');
    }

    // Save the session: insert a new row, or update it if the id already exists.
    public function write(string $id, string $data): bool
    {
        $stmt = db()->prepare('INSERT INTO sessions (id, data, updated_at) VALUES (?, ?, ?)
                               ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)');
        return $stmt->execute([$id, $data, time()]);
    }

    // Logout / new session id: delete the old row.
    public function destroy(string $id): bool
    {
        return db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
    }

    // Garbage collection: remove sessions idle longer than $maxLifetime seconds.
    public function gc(int $maxLifetime): int|false
    {
        $stmt = db()->prepare('DELETE FROM sessions WHERE updated_at < ?');
        $stmt->execute([time() - $maxLifetime]);
        return $stmt->rowCount();
    }
}

/**
 * The logged-in user as an array (id, name, email, created_at), or null for guests.
 */
function current_user(): ?array
{
    // Remember the result for the rest of this request so we query only once.
    static $user = false;

    if ($user !== false) {
        return $user;
    }

    // No id in the session means nobody is logged in.
    if (empty($_SESSION['user_id'])) {
        return $user = null;
    }

    // Load the user from the database to make sure the account still exists.
    $stmt = db()->prepare('SELECT id, name, email, created_at FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {
        // The account was deleted: forget the stale id.
        unset($_SESSION['user_id']);
        return $user = null;
    }

    return $user = $row;
}

/**
 * Shortcut for the logged-in user's id. Only call it on pages protected by require_login().
 */
function user_id(): int
{
    return (int) $_SESSION['user_id'];
}

/**
 * Put at the top of every private page: guests get sent to the login page.
 */
function require_login(): void
{
    if (current_user() === null) {
        flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
}

/**
 * Put at the top of login/register: people already logged in go to the dashboard.
 */
function require_guest(): void
{
    if (current_user() !== null) {
        redirect('dashboard.php');
    }
}

/**
 * Mark a user as logged in.
 */
function login_user(int $userId): void
{
    // New session id after login stops "session fixation" attacks
    // (an attacker can't reuse an id they planted before you logged in).
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

/**
 * Log the current user out completely.
 */
function logout_user(): void
{
    $_SESSION = []; // wipe every value stored in the session

    // Expire the session cookie in the browser too.
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }

    session_destroy(); // delete the session data on the server
}

/* =====================================================================
 * Login throttling: after too many wrong passwords, make the person wait.
 * Failed attempts are stored in the login_attempts table, counted per
 * email AND per IP address, over a rolling time window.
 * ===================================================================== */

const LOGIN_MAX_ATTEMPTS  = 5;   // wrong passwords allowed...
const LOGIN_WINDOW_MINUTES = 15; // ...within this many minutes

/**
 * The visitor's IP address (REMOTE_ADDR is set by the web server and can't be faked by headers).
 */
function client_ip(): string
{
    // Behind Vercel, REMOTE_ADDR is the proxy; Vercel puts the real visitor IP in
    // x-real-ip and overwrites any value a visitor tries to fake.
    if (TRUST_PROXY && !empty($_SERVER['HTTP_X_REAL_IP'])) {
        return substr((string) $_SERVER['HTTP_X_REAL_IP'], 0, 45);
    }
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/**
 * True when this email or this IP has failed too often recently.
 */
function login_is_locked(string $email): bool
{
    $stmt = db()->prepare('SELECT
            SUM(email = ?) AS by_email,
            SUM(ip_address = ?) AS by_ip
        FROM login_attempts
        WHERE attempted_at > (NOW() - INTERVAL ? MINUTE)');
    $stmt->execute([$email, client_ip(), LOGIN_WINDOW_MINUTES]);
    $row = $stmt->fetch();
    return (int) $row['by_email'] >= LOGIN_MAX_ATTEMPTS || (int) $row['by_ip'] >= LOGIN_MAX_ATTEMPTS * 4;
}

/**
 * Remember one failed attempt, and tidy away records older than one day.
 */
function record_failed_login(string $email): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)')->execute([substr($email, 0, 190), client_ip()]);
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
}

/**
 * After a successful login, forget that email's failed attempts.
 */
function clear_failed_logins(string $email): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
}
