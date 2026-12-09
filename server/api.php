<?php
declare(strict_types=1);
/* Aurora Frontier - API account e salvataggi (PHP 7.4+, nessun database) */
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

const AF_GUARD = "<?php http_response_code(403); exit; ?>\n";
$DATA = AF_DATA_DIR !== null ? rtrim((string)AF_DATA_DIR, '/\\') : __DIR__ . '/data';

function out(array $a, int $code = 200): void { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400, array $extra = []): void { out(['ok' => false, 'error' => $msg] + $extra, $code); }

function ensure_dir(string $d): void {
    if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) fail('Cartella dati non scrivibile sul server.', 500);
    if (!is_writable($d)) fail('Cartella dati non scrivibile sul server.', 500);
}
ensure_dir($DATA);
ensure_dir($DATA . '/sess');
ensure_dir($DATA . '/u');
ensure_dir($DATA . '/rl');
if (!is_file($DATA . '/.htaccess')) @file_put_contents($DATA . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
if (!is_file($DATA . '/index.html')) @file_put_contents($DATA . '/index.html', '');

/* ---------- sessione ---------- */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$cpath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
session_name('afsid');
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '2592000');
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '50');
session_save_path($DATA . '/sess');
session_set_cookie_params(['lifetime' => 2592000, 'path' => $cpath, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

/* ---------- richiesta ---------- */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$in = [];
if ($method === 'POST') {
    // difesa CSRF: solo JSON, intestazione dedicata, stessa origine
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0 || ($_SERVER['HTTP_X_AF'] ?? '') !== '1') fail('Richiesta non valida.', 400);
    $org = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($org !== '' && strcasecmp((string)parse_url($org, PHP_URL_HOST), (string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) !== 0) fail('Origine non consentita.', 403);
    $raw = file_get_contents('php://input', false, null, 0, AF_SAVE_MAX + 4096);
    $in = json_decode((string)$raw, true);
    if (!is_array($in)) fail('JSON non valido.', 400);
    $action = (string)($in['action'] ?? '');
} else {
    $action = (string)($_GET['action'] ?? '');
}

/* ---------- utilità file ---------- */
function ukey(string $name): string { return sha1('af|' . $name); }
function upath(string $name): string { global $DATA; return $DATA . '/u/' . ukey($name) . '.php'; }

function jread(string $path): ?array {
    $s = @file_get_contents($path);
    if ($s === false) return null;
    if (strpos($s, AF_GUARD) === 0) $s = substr($s, strlen(AF_GUARD));
    $j = json_decode($s, true);
    return is_array($j) ? $j : null;
}
function jwrite(string $path, array $d): void {
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = @file_put_contents($tmp, AF_GUARD . json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX);
    if ($ok === false || !@rename($tmp, $path)) { @unlink($tmp); fail('Scrittura su disco non riuscita.', 500); }
}
function with_lock(string $name, callable $fn) {
    global $DATA;
    $h = fopen($DATA . '/u/' . ukey($name) . '.lock', 'c');
    if (!$h) fail('Blocco file non riuscito.', 500);
    flock($h, LOCK_EX);
    try { return $fn(); } finally { flock($h, LOCK_UN); fclose($h); }
}

/* ---------- limite tentativi ---------- */
function rl_path(string $k): string { global $DATA; return $DATA . '/rl/' . sha1($k) . '.php'; }
function rl_blocked(string $k, int $max, int $win): bool {
    $d = jread(rl_path($k));
    if (!$d || time() - ($d['t'] ?? 0) > $win) return false;
    return ($d['n'] ?? 0) >= $max;
}
function rl_hit(string $k, int $win): void {
    $p = rl_path($k); $d = jread($p);
    if (!$d || time() - ($d['t'] ?? 0) > $win) $d = ['n' => 0, 't' => time()];
    $d['n']++;
    jwrite($p, $d);
}
function rl_clear(string $k): void { @unlink(rl_path($k)); }
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';

/* ---------- validazioni ---------- */
function clean_user($u): string {
    $u = strtolower(trim((string)$u));
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $u)) fail('Nome utente: 3-20 caratteri, solo lettere, numeri e _.');
    return $u;
}
function clean_pass($p): string {
    $p = (string)$p;
    if (strlen($p) < 8) fail('La password deve avere almeno 8 caratteri.');
    if (strlen($p) > 200) fail('Password troppo lunga.');
    return $p;
}
function valid_save($s): string {
    if (!is_string($s) || $s === '' || strlen($s) > AF_SAVE_MAX) fail('Salvataggio non valido o troppo grande.');
    $j = json_decode($s, true);
    if (!is_array($j) || !array_key_exists('cr', $j) || !is_numeric($j['cr']) || !isset($j['ships']) || !is_array($j['ships'])) fail('Il file non sembra un salvataggio di Aurora Frontier.');
    return $s;
}
function me(): ?string { return isset($_SESSION['u']) && is_string($_SESSION['u']) ? $_SESSION['u'] : null; }
function need_login(): string {
    $u = me();
    if ($u === null) fail('Non hai effettuato l\'accesso.', 401);
    if (!jread(upath($u))) { $_SESSION = []; fail('Account non trovato.', 401); }
    return $u;
}
function count_users(): int { global $DATA; return count(glob($DATA . '/u/*.php') ?: []); }


/* ---------- universo condiviso ---------- */
const AF_HALF = 1200;          // secondi: dimezzamento della pressione di mercato
const AF_FEED_MAX = 80;

function uni_path(): string { global $DATA; return $DATA . '/universe.php'; }
function uni_lock(callable $fn) {
    global $DATA;
    $h = fopen($DATA . '/universe.lock', 'c');
    if (!$h) fail('Blocco file non riuscito.', 500);
    flock($h, LOCK_EX);
    try {
        $d = jread(uni_path());
        if (!$d || !isset($d['seed'])) $d = ['seed' => random_int(1, 4294967294), 'created' => time(), 'mp' => [], 'claims' => [], 'feed' => [], 'online' => []];
        foreach (['mp', 'claims', 'feed', 'online'] as $k) if (!isset($d[$k]) || !is_array($d[$k])) $d[$k] = [];
        $changed = false;
        $r = $fn($d, $changed);
        if ($changed) jwrite(uni_path(), $d);
        return $r;
    } finally { flock($h, LOCK_UN); fclose($h); }
}
function mp_now(array $e, int $now): float {          // pressione attuale con decadimento nel tempo
    $v = (float)($e['v'] ?? 0); $t = (int)($e['t'] ?? $now);
    return $v * pow(0.5, max(0, $now - $t) / AF_HALF);
}
function uni_seen(array &$d, string $u): void {
    $now = time();
    if (($d['online'][$u] ?? 0) < $now - 45) { $d['online'][$u] = $now; }
    foreach ($d['online'] as $k => $t) if ($t < $now - 600) unset($d['online'][$k]);
}
function online_count(array $d): int { $n = 0; $now = time(); foreach ($d['online'] as $t) if ($t >= $now - 300) $n++; return $n; }
function feed_add(array &$d, ?string $u, string $k, string $m): void {
    $d['feed'][] = ['t' => time(), 'u' => $u, 'k' => $k, 'm' => $m];
    if (count($d['feed']) > AF_FEED_MAX) $d['feed'] = array_slice($d['feed'], -AF_FEED_MAX);
}
function stats_of(array $save): array {
    $g = $save['gal'] ?? null;
    return [
        'cr'  => (int)($save['cr'] ?? 0),
        'ships' => is_array($save['ships'] ?? null) ? count($save['ships']) : 1,
        'jumps' => is_array($g) ? (int)($g['jumps'] ?? 0) : 0,
        'ly'  => is_array($g) ? (int)round((float)($g['ly'] ?? 0)) : 0,
        'bounty' => is_array($g) ? (int)($g['bcount'] ?? 0) : 0,
        'explored' => is_array($g) && is_array($g['visited'] ?? null) ? count($g['visited']) : 0,
        'shared' => is_array($g) && !empty($g['shared']),
    ];
}
function clean_sys($s): string {
    $s = (string)$s;
    if (!preg_match('/^-?\d{1,4},-?\d{1,4}$/', $s)) fail('Sistema non valido.');
    return $s;
}

/* ---------- azioni ---------- */
// Universo condiviso e tempo reale: spenti finché AF_SHARED non è true in config.php (versione giocatore singolo).
if (in_array($action, ['univ', 'market', 'trade', 'claim', 'feed', 'chat', 'board', 'wstoken'], true) && !(defined('AF_SHARED') && AF_SHARED)) {
    fail('Universo condiviso non attivo.', 404);
}
switch ($action) {

case 'me': {
    $u = me();
    if ($u !== null && !jread(upath($u))) { $_SESSION = []; $u = null; }
    out(['ok' => true, 'user' => $u, 'canRegister' => AF_ALLOW_REGISTER && count_users() < AF_MAX_USERS, 'inviteRequired' => AF_INVITE_CODE !== '']);
}

case 'register': {
    if (!AF_ALLOW_REGISTER) fail('Le registrazioni sono chiuse.', 403);
    if (rl_blocked('reg|' . $ip, 6, 3600)) fail('Troppe registrazioni da questo indirizzo. Riprova più tardi.', 429);
    $u = clean_user($in['user'] ?? ''); $p = clean_pass($in['pass'] ?? '');
    if (AF_INVITE_CODE !== '' && !hash_equals(AF_INVITE_CODE, (string)($in['invite'] ?? ''))) fail('Codice d\'invito errato.', 403);
    if (count_users() >= AF_MAX_USERS) fail('Raggiunto il numero massimo di account.', 403);
    rl_hit('reg|' . $ip, 3600);
    with_lock($u, function () use ($u, $p) {
        if (is_file(upath($u))) fail('Nome utente già in uso.', 409);
        jwrite(upath($u), ['user' => $u, 'hash' => password_hash($p, PASSWORD_DEFAULT), 'created' => time(), 'rev' => 0, 'ts' => 0, 'save' => null]);
    });
    session_regenerate_id(true);
    $_SESSION['u'] = $u;
    out(['ok' => true, 'user' => $u]);
}

case 'login': {
    $u = clean_user($in['user'] ?? ''); $p = (string)($in['pass'] ?? '');
    $k1 = 'login|' . $ip; $k2 = 'loginu|' . $u;
    if (rl_blocked($k1, 15, 900) || rl_blocked($k2, 8, 900)) fail('Troppi tentativi. Riprova tra 15 minuti.', 429);
    $d = jread(upath($u));
    $dummy = '$2y$10$hbgDlYV/xQEt8FaBxGpt1.TIPtcyPNeYnSsw6f9yT6vHsWLUV7uoW';
    $ok = password_verify($p, $d['hash'] ?? $dummy) && $d;
    if (!$ok) { rl_hit($k1, 900); rl_hit($k2, 900); fail('Nome utente o password errati.', 401); }
    rl_clear($k2);
    if (password_needs_rehash($d['hash'], PASSWORD_DEFAULT)) with_lock($u, function () use ($u, $p) { $x = jread(upath($u)); if ($x) { $x['hash'] = password_hash($p, PASSWORD_DEFAULT); jwrite(upath($u), $x); } });
    session_regenerate_id(true);
    $_SESSION['u'] = $u;
    out(['ok' => true, 'user' => $u]);
}

case 'logout': {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) { $c = session_get_cookie_params(); setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $c['path'], 'secure' => $c['secure'], 'httponly' => true, 'samesite' => 'Lax']); }
    session_destroy();
    out(['ok' => true]);
}

case 'load': {
    $u = need_login();
    $d = jread(upath($u));
    out(['ok' => true, 'user' => $u, 'rev' => (int)($d['rev'] ?? 0), 'ts' => (int)($d['ts'] ?? 0), 'save' => $d['save'] ?? null]);
}

case 'save': {
    $u = need_login();
    $s = valid_save($in['save'] ?? null);
    $base = isset($in['baseRev']) ? (int)$in['baseRev'] : null;
    $force = !empty($in['force']);
    $res = with_lock($u, function () use ($u, $s, $base, $force) {
        $d = jread(upath($u));
        if (!$d) fail('Account non trovato.', 401);
        $cur = (int)($d['rev'] ?? 0);
        if (!$force && $d['save'] !== null && $base !== $cur) fail('Conflitto: sul server c\'è una partita più recente.', 409, ['rev' => $cur, 'ts' => (int)$d['ts']]);
        $old = is_array($d['stats'] ?? null) ? $d['stats'] : null;
        $sj = json_decode($s, true);
        $st = stats_of(is_array($sj) ? $sj : []);
        $d['save'] = $s; $d['rev'] = $cur + 1; $d['ts'] = time(); $d['stats'] = $st;
        jwrite(upath($u), $d);
        return ['rev' => $d['rev'], 'ts' => $d['ts'], 'st' => $st, 'old' => $old];
    });
    // notizie automatiche dal confronto con le statistiche precedenti
    $st = $res['st']; $old = $res['old']; unset($res['st'], $res['old']);
    if ($old !== null || $st['shared']) {
        uni_lock(function (array &$U, bool &$ch) use ($u, $st, $old) {
            $o = $old ?? ['shared' => false, 'bounty' => 0, 'ships' => $st['ships'], 'explored' => 0];
            if ($st['shared'] && empty($o['shared'])) { feed_add($U, $u, 'news', 'è entrato nell\'universo condiviso'); $ch = true; }
            if ($st['shared'] && $st['bounty'] > ($o['bounty'] ?? 0)) { feed_add($U, $u, 'news', 'ha riscosso una taglia (totale: ' . $st['bounty'] . ')'); $ch = true; }
            if ($st['ships'] > ($o['ships'] ?? 0)) { feed_add($U, $u, 'news', 'ha una nuova nave in flotta (' . $st['ships'] . ')'); $ch = true; }
            foreach ([10, 25, 50, 100, 200, 400] as $mile) if ($st['explored'] >= $mile && ($o['explored'] ?? 0) < $mile) { feed_add($U, $u, 'news', 'ha esplorato ' . $mile . ' sistemi'); $ch = true; }
        });
    }
    out(['ok' => true] + $res);
}

case 'passwd': {
    $u = need_login();
    $old = (string)($in['old'] ?? ''); $new = clean_pass($in['new'] ?? '');
    if (rl_blocked('pw|' . $u, 6, 900)) fail('Troppi tentativi. Riprova più tardi.', 429);
    with_lock($u, function () use ($u, $old, $new) {
        $d = jread(upath($u));
        if (!$d || !password_verify($old, $d['hash'])) { rl_hit('pw|' . $u, 900); fail('Password attuale errata.', 401); }
        $d['hash'] = password_hash($new, PASSWORD_DEFAULT);
        jwrite(upath($u), $d);
    });
    out(['ok' => true]);
}

case 'delete': {
    $u = need_login();
    if (rl_blocked('pw|' . $u, 6, 900)) fail('Troppi tentativi. Riprova più tardi.', 429);
    with_lock($u, function () use ($u, $in) {
        $d = jread(upath($u));
        if (!$d || !password_verify((string)($in['pass'] ?? ''), $d['hash'])) { rl_hit('pw|' . $u, 900); fail('Password errata.', 401); }
        @unlink(upath($u));
    });
    $_SESSION = []; session_destroy();
    out(['ok' => true]);
}

case 'univ': {
    $u = need_login();
    $r = uni_lock(function (array &$U, bool &$ch) use ($u) { uni_seen($U, $u); $ch = true; return ['seed' => (int)$U['seed'], 'online' => online_count($U), 'created' => (int)$U['created'], 'mp' => AF_WS_URL !== '' && strlen(AF_WS_SECRET) >= 16]; });
    out(['ok' => true, 'now' => (int)(microtime(true) * 1000)] + $r);
}

case 'market': {
    $u = need_login();
    $sys = clean_sys($_GET['sys'] ?? '');
    $r = uni_lock(function (array &$U, bool &$ch) use ($u, $sys) {
        uni_seen($U, $u); $ch = true;
        $now = time(); $mp = [];
        for ($gi = 0; $gi < 10; $gi++) { $e = $U['mp'][$sys . ':' . $gi] ?? null; if ($e) { $v = mp_now($e, $now); if (abs($v) >= 0.005) $mp[$gi] = round($v, 4); } }
        $claims = [];
        foreach ($U['claims'] as $id => $c) if ($c['t'] >= $now - 7200) $claims[$id] = $c['u'];
        return ['mp' => $mp, 'claims' => $claims, 'online' => online_count($U)];
    });
    out(['ok' => true, 'now' => (int)(microtime(true) * 1000)] + $r);
}

case 'trade': {
    $u = need_login();
    $sys = clean_sys($in['sys'] ?? ''); $gi = (int)($in['gi'] ?? -1); $dl = (float)($in['d'] ?? 0);
    if ($gi < 0 || $gi > 9) fail('Merce non valida.');
    $dl = max(-0.6, min(0.6, $dl));
    if (rl_blocked('trade|' . $u, 120, 60)) fail('Troppe operazioni, rallenta.', 429);
    rl_hit('trade|' . $u, 60);
    $r = uni_lock(function (array &$U, bool &$ch) use ($u, $sys, $gi, $dl) {
        $now = time(); $k = $sys . ':' . $gi;
        $v = max(-0.5, min(0.6, mp_now($U['mp'][$k] ?? ['v' => 0, 't' => $now], $now) + $dl));
        if (abs($v) < 0.005) unset($U['mp'][$k]); else $U['mp'][$k] = ['v' => round($v, 4), 't' => $now];
        // pulizia voci ormai trascurabili (a volte)
        if (mt_rand(1, 20) === 1) foreach ($U['mp'] as $kk => $e) if (abs(mp_now($e, $now)) < 0.005) unset($U['mp'][$kk]);
        uni_seen($U, $u); $ch = true;
        return round($v, 4);
    });
    out(['ok' => true, 'v' => $r]);
}

case 'claim': {
    $u = need_login();
    $id = (string)($in['id'] ?? '');
    if (!preg_match('/^-?\d{1,4},-?\d{1,4}:\d{1,9}:[0-2]$/', $id)) fail('Taglia non valida.');
    $r = uni_lock(function (array &$U, bool &$ch) use ($u, $id) {
        $now = time();
        foreach ($U['claims'] as $k => $c) if ($c['t'] < $now - 86400) unset($U['claims'][$k]);
        if (isset($U['claims'][$id])) { $ch = true; return ['first' => $U['claims'][$id]['u'] === $u, 'by' => $U['claims'][$id]['u']]; }
        $U['claims'][$id] = ['u' => $u, 't' => $now]; $ch = true;
        return ['first' => true, 'by' => $u];
    });
    out(['ok' => true] + $r);
}

case 'feed': {
    $u = need_login();
    $since = (int)($_GET['since'] ?? 0);
    $r = uni_lock(function (array &$U, bool &$ch) use ($u, $since) {
        uni_seen($U, $u); $ch = true;
        $f = array_values(array_filter($U['feed'], fn($e) => $e['t'] > $since));
        return ['feed' => array_slice($f, -40), 'online' => online_count($U)];
    });
    out(['ok' => true, 'now' => time()] + $r);
}

case 'chat': {
    $u = need_login();
    $m = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($in['m'] ?? ''));
    $m = trim(mb_substr((string)$m, 0, 140));
    if ($m === '') fail('Messaggio vuoto.');
    if (rl_blocked('chat|' . $u, 12, 60)) fail('Stai scrivendo troppo in fretta.', 429);
    rl_hit('chat|' . $u, 60);
    uni_lock(function (array &$U, bool &$ch) use ($u, $m) { feed_add($U, $u, 'chat', $m); uni_seen($U, $u); $ch = true; });
    out(['ok' => true]);
}

case 'board': {
    $u = need_login();
    $by = (string)($_GET['by'] ?? 'cr');
    if (!in_array($by, ['cr', 'bounty', 'explored', 'jumps'], true)) $by = 'cr';
    $cache = $DATA . '/board.php';
    $b = jread($cache);
    if (!$b || ($b['t'] ?? 0) < time() - 30) {
        $rows = [];
        foreach (glob($DATA . '/u/*.php') ?: [] as $f) {
            $x = jread($f);
            if ($x && isset($x['user']) && is_array($x['stats'] ?? null)) $rows[] = ['u' => $x['user']] + $x['stats'];
        }
        $b = ['t' => time(), 'rows' => $rows];
        jwrite($cache, $b);
    }
    $rows = $b['rows'];
    usort($rows, fn($a, $c) => ($c[$by] ?? 0) <=> ($a[$by] ?? 0));
    $rank = 0; foreach ($rows as $i => $r) if ($r['u'] === $u) { $rank = $i + 1; break; }
    out(['ok' => true, 'by' => $by, 'rank' => $rank, 'total' => count($rows), 'top' => array_slice($rows, 0, 15), 'me' => $u]);
}

case 'wstoken': {
    $u = need_login();
    if (AF_WS_URL === '' || strlen(AF_WS_SECRET) < 16) fail('Multiplayer in tempo reale non configurato.', 404);
    if (rl_blocked('wst|' . $u, 30, 60)) fail('Troppe richieste.', 429);
    rl_hit('wst|' . $u, 60);
    $b = rtrim(strtr(base64_encode(json_encode(['u' => $u, 'exp' => time() + 90])), '+/', '-_'), '=');
    out(['ok' => true, 'url' => AF_WS_URL, 'token' => $b . '.' . hash_hmac('sha256', $b, AF_WS_SECRET)]);
}

default:
    fail('Azione sconosciuta.', 404);
}
