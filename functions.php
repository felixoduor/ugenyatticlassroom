<?php
require_once __DIR__ . '/database.php';

/* ============================================================
   CONSTANTS (safe fallbacks if config.php not loaded)
   ============================================================ */
if (!defined('MAX_LOGIN_ATTEMPTS')) define('MAX_LOGIN_ATTEMPTS', 5);
if (!defined('LOCKOUT_TIME'))       define('LOCKOUT_TIME', 900);
if (!defined('EVENT_START'))        define('EVENT_START', '2026-11-02 00:00:00');
if (!defined('EVENT_END'))          define('EVENT_END',   '2026-11-07 23:59:59');

/* ============================================================
   DEBUG FLAG — set to true to see detailed login errors
   ⚠️ Set to FALSE in production once login works
   ============================================================ */
if (!defined('LOGIN_DEBUG')) define('LOGIN_DEBUG', true);

/* ============================================================
   SECURITY HELPERS
   ============================================================ */
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf($token) {
    if (empty($_SESSION['csrf']) || !is_string($token)) return false;
    return hash_equals($_SESSION['csrf'], $token);
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function sanitize($v) { return trim(strip_tags((string)$v)); }
function is_post() { return $_SERVER['REQUEST_METHOD'] === 'POST'; }

function redirect($url) {
    if (!headers_sent()) {
        header("Location: $url");
        exit;
    }
    echo '<script>window.location.href=' . json_encode($url) . ';</script>';
    exit;
}

/* ============================================================
   AUTH — CURRENT USER
   ============================================================ */
function current_user() {
    if (empty($_SESSION['user_id'])) return null;

    static $cache = [];

    $uid = (int)$_SESSION['user_id'];
    if ($uid <= 0) return null;

    if (array_key_exists($uid, $cache)) {
        return $cache[$uid];
    }

    $u = db()->fetchOne(
        "SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1",
        [$uid]
    );

    // Session fingerprint check (skip if disabled for debugging)
    if ($u && !empty($_SESSION['ua_hash']) && !LOGIN_DEBUG) {
        $currentUa = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!hash_equals($_SESSION['ua_hash'], $currentUa)) {
            logout_user();
            return null;
        }
    }

    return $cache[$uid] = ($u ?: null);
}

function reset_user_cache() {
    if (!empty($_SESSION['user_id'])) {
        $id = (int)$_SESSION['user_id'];
        unset($_SESSION['user_id']);
        $_SESSION['user_id'] = $id;
    }
}

function is_logged_in() { return current_user() !== null; }

function is_admin() {
    $u = current_user();
    return $u && in_array($u['role'], ['super_admin', 'admin'], true);
}

function is_committee() {
    $u = current_user();
    return $u && in_array($u['role'], ['super_admin', 'admin', 'committee'], true);
}

function require_login() {
    if (!is_logged_in()) redirect('login.php');
}

function require_admin() {
    require_login();
    if (!is_admin()) redirect('index.php');
}

/* ============================================================
   LOGIN — ADVANCED DIAGNOSTIC VERSION
   ------------------------------------------------------------
   If LOGIN_DEBUG is true, error messages tell you EXACTLY
   what's wrong (user missing? wrong password? locked? inactive?)
   ============================================================ */
function login_user($username, $password) {
    $username = trim((string)$username);
    $password = (string)$password;

    // 1. Empty guard
    if ($username === '' || $password === '') {
        return ['ok' => false, 'msg' => 'Please enter your username and password.'];
    }

    // 2. Fetch user
    try {
        $u = db()->fetchOne(
            "SELECT * FROM users WHERE (username = ? OR email = ?) LIMIT 1",
            [$username, $username]
        );
    } catch (Throwable $e) {
        return [
            'ok'  => false,
            'msg' => LOGIN_DEBUG
                ? "DB ERROR: " . $e->getMessage()
                : "System error. Please try again later."
        ];
    }

    if (!$u) {
        // DEBUG: check if table even exists / has rows
        if (LOGIN_DEBUG) {
            try {
                $count = (int)(db()->fetchOne("SELECT COUNT(*) AS c FROM users")['c'] ?? 0);
                if ($count === 0) {
                    return ['ok' => false, 'msg' => "DEBUG: users table is EMPTY. Run the INSERT SQL."];
                }
                return ['ok' => false, 'msg' => "DEBUG: user '$username' not found. Table has $count user(s)."];
            } catch (Throwable $e) {
                return ['ok' => false, 'msg' => "DEBUG: users table missing or unreadable."];
            }
        }
        return ['ok' => false, 'msg' => 'Invalid credentials.'];
    }

    // 3. Lock check
    if (!empty($u['locked_until']) && strtotime($u['locked_until']) > time()) {
        $mins = max(1, (int)ceil((strtotime($u['locked_until']) - time()) / 60));
        return [
            'ok'  => false,
            'msg' => LOGIN_DEBUG
                ? "DEBUG: Account LOCKED until " . $u['locked_until'] . " ($mins min remaining)."
                : "Account locked. Try again in $mins minute(s)."
        ];
    }

    // 4. Password check
    if (!password_verify($password, $u['password_hash'])) {
        $attempts = (int)$u['login_attempts'] + 1;
        $upd = ['login_attempts' => $attempts];

        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $upd['locked_until'] = date('Y-m-d H:i:s', time() + LOCKOUT_TIME);
        }

        try { db()->update('users', $upd, ['id' => $u['id']]); } catch (Throwable $e) {}

        if (LOGIN_DEBUG) {
            $hashLen = strlen($u['password_hash']);
            $hashPfx = substr($u['password_hash'], 0, 4);
            return [
                'ok'  => false,
                'msg' => "DEBUG: password mismatch. Hash len=$hashLen (want 60), prefix=$hashPfx (want \$2y\$ or \$2a\$). "
                       . "Run: UPDATE users SET password_hash = '<fresh_hash>' WHERE username='{$u['username']}';"
            ];
        }

        $remaining = MAX_LOGIN_ATTEMPTS - $attempts;
        $msg = 'Invalid credentials.';
        if ($remaining > 0 && $remaining <= 2) {
            $msg .= " $remaining attempt(s) remaining.";
        } elseif ($remaining <= 0) {
            $mins = (int)ceil(LOCKOUT_TIME / 60);
            $msg .= " Account locked for $mins minute(s).";
        }
        return ['ok' => false, 'msg' => $msg];
    }

    // 5. Active check (AFTER password verify)
    if ((int)$u['is_active'] !== 1) {
        return [
            'ok'  => false,
            'msg' => LOGIN_DEBUG
                ? "DEBUG: password correct, but is_active = {$u['is_active']}. Run: UPDATE users SET is_active=1 WHERE username='{$u['username']}';"
                : 'Your account is deactivated. Please contact the administrator.'
        ];
    }

    // 6. Regenerate session ID (fixation prevention)
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    // 7. Populate session
    $_SESSION['user_id']  = (int)$u['id'];
    $_SESSION['role']     = (string)$u['role'];
    $_SESSION['name']     = (string)$u['full_name'];
    $_SESSION['username'] = (string)$u['username'];
    $_SESSION['logged_in_at'] = time();

    // UA fingerprint — only in production mode
    if (!LOGIN_DEBUG) {
        $_SESSION['ua_hash'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    }

    // 8. Update login metadata (best-effort)
    try {
        db()->update('users', [
            'login_attempts' => 0,
            'locked_until'   => null,
            'last_login'     => date('Y-m-d H:i:s'),
        ], ['id' => $u['id']]);
    } catch (Throwable $e) {
        // Non-fatal — session is already set
    }

    return ['ok' => true, 'user' => $u];
}

/* ============================================================
   LOGOUT
   ============================================================ */
function logout_user() {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => 'Lax',
            ]
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/* ============================================================
   ACTIVITY LOG
   ============================================================ */
function log_activity($action, $description = '') {
    $uid = $_SESSION['user_id'] ?? null;

    try {
        db()->insert('activity_log', [
            'user_id'     => $uid ? (int)$uid : null,
            'action'      => substr((string)$action, 0, 100),
            'description' => (string)$description,
            'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent'  => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        ]);
    } catch (Throwable $e) {
        // Silent
    }
}

/* ============================================================
   HELPERS
   ============================================================ */
function money($amount, $currency = 'KES') {
    return $currency . ' ' . number_format((float)$amount, 2);
}

function time_ago($datetime) {
    if (empty($datetime)) return '—';
    $ts = strtotime($datetime);
    if (!$ts) return '—';

    $diff = time() - $ts;
    if ($diff < 0)      return 'just now';
    if ($diff < 60)     return $diff . 's ago';
    if ($diff < 3600)   return (int)floor($diff / 60) . 'm ago';
    if ($diff < 86400)  return (int)floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return (int)floor($diff / 86400) . 'd ago';

    return date('M j, Y', $ts);
}

function flash($key, $msg = null) {
    if ($msg === null) {
        $v = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);
        return $v;
    }
    $_SESSION['flash'][$key] = $msg;
}

/* ============================================================
   HASH GENERATOR (for on-server use)
   ============================================================ */
function ug_hash_password($plain) {
    return password_hash($plain, PASSWORD_DEFAULT);
}

function ug_verify_password($plain, $hash) {
    return password_verify($plain, $hash);
}

/* ============================================================
   COUNTDOWN
   ============================================================ */
function get_event_countdown() {
    $target = strtotime(EVENT_START);
    if (!$target) {
        return ['days' => 0, 'hours' => 0, 'minutes' => 0, 'seconds' => 0, 'live' => true];
    }

    $diff = $target - time();

    if ($diff <= 0) {
        return ['days' => 0, 'hours' => 0, 'minutes' => 0, 'seconds' => 0, 'live' => true];
    }

    return [
        'days'    => (int)floor($diff / 86400),
        'hours'   => (int)floor(($diff % 86400) / 3600),
        'minutes' => (int)floor(($diff % 3600) / 60),
        'seconds' => (int)($diff % 60),
        'live'    => false,
    ];
}