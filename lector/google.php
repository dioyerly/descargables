<?php
declare(strict_types=1);
// Entrar con Google: ida y vuelta
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/lector.php';
header('Cache-Control: no-store');
$fin = function (string $r): void { header('Location: ' . site_url('lector/') . '?google=' . $r); exit; };
if (!lector_ready() || !lector_google_ok()) $fin('no');
$ck = fn(string $v, int $e) => setcookie('yoyir_g', $v, ['expires' => $e, 'path' => base_path_lector(), 'secure' => str_starts_with(site_url(), 'https'), 'httponly' => true, 'samesite' => 'Lax']);
if (isset($_GET['ir'])) {
    $st = bin2hex(random_bytes(16)); $no = bin2hex(random_bytes(16)); $ve = bin2hex(random_bytes(32)); $su = $_GET['ir'] === 'drive'; $ck("$st.$no.$ve." . ($su ? '1' : '0'), time() + 900); $yo = $su ? lector_yo() : null;
    header('Location: ' . cfg('google.auth_url', 'https://accounts.google.com/o/oauth2/v2/auth') . '?' . http_build_query(['client_id' => lector_g('client_id'), 'redirect_uri' => lector_google_vuelta(), 'response_type' => 'code', 'scope' => 'openid email ' . LECTOR_DRIVE,
        'access_type' => 'offline', 'prompt' => $su ? 'consent' : 'select_account', 'state' => $st, 'nonce' => $no, 'code_challenge_method' => 'S256', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $ve, true)), '+/', '-_'), '=')] + ($yo ? ['login_hint' => $yo['email']] : []))); exit;
}
$p = explode('.', (string)($_COOKIE['yoyir_g'] ?? '')); $ck('', 1);
if (count($p) !== 4 || !is_string($_GET['state'] ?? null) || !hash_equals($p[0], $_GET['state']) || !is_string($_GET['code'] ?? null)) $fin('no');
try { $r = lector_google_entrar($_GET['code'], $p[2], $p[1], $p[3] === '1'); } catch (Throwable $e) { error_log('lector google: ' . $e->getMessage()); $r = 'no'; }
if ($r === 'falta' && $p[3] !== '1') { header('Location: ' . lector_google_vuelta() . '?ir=drive'); exit; }
$fin($r === 'falta' ? 'sindrive' : $r);
