<?php
declare(strict_types=1);
// Vuelta desde Mercado Pago o PayPal: confirma y regresa a la app
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/lector.php';
$p = lector_ready() ? lector_pago((string)($_GET['p'] ?? '')) : null;
if ($p && empty($_GET['no'])) { try { lector_revisar($p); } catch (Throwable $e) { error_log('lector volver: ' . $e->getMessage()); } }
$cod = '';
if ($p && !(int)$p['cliente_id'] && $p['plan'] === 'mes') { $st = db()->prepare('SELECT codigo FROM lector_accesos WHERE orden=?'); $st->execute(['M' . $p['code']]); $cod = (string)$st->fetchColumn(); }
header('Location: ' . site_url('lector/') . (!empty($_GET['no']) ? '?pago=no' : ($cod !== '' ? '?pago=cod#c=' . $cod : ($p && !(int)$p['cliente_id'] ? '?pago=espera' : '?pago=ok')))); exit;
