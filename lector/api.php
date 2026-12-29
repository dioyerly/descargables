<?php
declare(strict_types=1);
// Pedidos de la app Lector YOYI'R (JSON)
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/lector.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function sale(array $d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') || !in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true)) sale(['ok' => false, 'error' => 'pedido'], 400);
if (!lector_ready()) sale(['ok' => false, 'error' => 'servicio'], 503);
$d = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true) ?: [];
$s = fn(string $k): string => is_string($d[$k] ?? null) ? trim($d[$k]) : '';
try {
    switch ((string)($_GET['a'] ?? '')) {
        case 'yo': $c = lector_yo(); if ($c) $c = lector_al_dia($c, !empty($d['ya']) ? 0 : 180); sale(['ok' => true, 'yo' => lector_estado($c), 'precios' => lector_precios()]);
        case 'verificar':
            if (!preg_match('/^[a-f0-9]{64}$/', $s('sha'))) sale(['ok' => false, 'error' => 'pedido'], 400);
            $c = lector_yo(); if (!$c) sale(['ok' => false, 'error' => 'entrar']);
            $propia = lector_es_propia($s('sha'), preg_match('/^[a-f0-9]{64}$/', $s('huella')) ? $s('huella') : '');
            if (!$propia) $c = lector_al_dia($c);
            sale(['ok' => true, 'propia' => $propia, 'yo' => lector_estado($c), 'precios' => lector_precios()]);
        case 'codigo':
            $e = mb_strtolower($s('email')); if (!filter_var($e, FILTER_VALIDATE_EMAIL) || mb_strlen($e) > 190) sale(['ok' => false, 'error' => 'email']);
            $r = lector_codigo($e, $s('lang')); sale($r === '' ? ['ok' => true] : ['ok' => false, 'error' => $r]);
        case 'entrar':
            $c = lector_entrar(mb_strtolower($s('email')), (string)preg_replace('/\D+/', '', $s('codigo'))); if (!$c) sale(['ok' => false, 'error' => 'codigo']);
            sale(['ok' => true, 'yo' => lector_estado(lector_al_dia($c, 0))]);
        case 'salir':
            if (preg_match('/^[a-f0-9]{64}$/', (string)($_COOKIE[LECTOR_COOKIE] ?? ''))) db()->prepare('DELETE FROM lector_sesiones WHERE hash=?')->execute([hash('sha256', $_COOKIE[LECTOR_COOKIE])]);
            lector_cookie('', 1); sale(['ok' => true]);
        case 'pagar':
            $c = lector_yo(); if (!$c) sale(['ok' => false, 'error' => 'entrar']);
            $n = db()->prepare('SELECT COUNT(*) FROM lector_pagos WHERE cliente_id=? AND created_at > (NOW() - INTERVAL 1 HOUR)'); $n->execute([$c['id']]); if ((int)$n->fetchColumn() >= 10) sale(['ok' => false, 'error' => 'muchos']);
            $m = mb_strtolower($s('mailmp')); if (!filter_var($m, FILTER_VALIDATE_EMAIL)) $m = $c['email'];
            sale(['ok' => true, 'url' => lector_pagar($c, $s('plan') === 'mes' ? 'mes' : 'anio', $s('metodo') === 'paypal' ? 'paypal' : 'mp', $m)]);
        case 'drive':
            $c = lector_yo(); if (!$c) sale(['ok' => false, 'error' => 'entrar']);
            $t = lector_drive_pase($c); sale($t ? ['ok' => true] + $t : ['ok' => false, 'error' => 'drive']);
        case 'soltar': $c = lector_yo(); if (!$c) sale(['ok' => false, 'error' => 'entrar']); lector_drive_soltar($c); sale(['ok' => true, 'yo' => lector_estado($c)]);
        case 'etsy':
            $c = lector_yo(); if (!$c) sale(['ok' => false, 'error' => 'entrar']);
            $r = lector_etsy($c, (string)preg_replace('/\D+/', '', $s('pedido'))); sale($r === '' ? ['ok' => true, 'yo' => lector_estado(lector_cliente_id((int)$c['id']))] : ['ok' => false, 'error' => $r]);
        case 'cancelar': $c = lector_yo(); if (!$c) sale(['ok' => false, 'error' => 'entrar']); lector_cancelar($c); sale(['ok' => true, 'yo' => lector_estado(lector_cliente_id((int)$c['id']))]);
    }
    sale(['ok' => false, 'error' => 'pedido'], 404);
} catch (Throwable $e) { error_log('lector api: ' . $e->getMessage()); sale(['ok' => false, 'error' => 'servicio'], 500); }
