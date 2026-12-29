<?php
declare(strict_types=1);
// Vuelta desde Mercado Pago o PayPal: confirma y regresa a la app
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/lector.php';
$p = lector_ready() ? lector_pago((string)($_GET['p'] ?? '')) : null;
if ($p && empty($_GET['no'])) { try { lector_revisar($p); } catch (Throwable $e) { error_log('lector volver: ' . $e->getMessage()); } }
header('Location: ' . site_url('lector/') . (empty($_GET['no']) ? '?pago=ok' : '?pago=no')); exit;
