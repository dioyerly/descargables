<?php
declare(strict_types=1);
// Aviso automático de Mercado Pago para los planes de un solo pago del Lector
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/lector.php';
header('Content-Type: text/plain; charset=utf-8');
if (!lector_ready() || !mp_configured()) { http_response_code(503); exit('no configurado'); }
$j = json_decode((string)file_get_contents('php://input'), true) ?: [];
$id = (string)($j['data']['id'] ?? $_GET['data_id'] ?? $_GET['id'] ?? '');
if ((string)($j['type'] ?? $_GET['type'] ?? $_GET['topic'] ?? '') !== 'payment' || !ctype_digit($id)) exit('ignorado');
if (!mp_signature_ok($id)) { http_response_code(401); exit('firma inválida'); }
try { lector_aplicar_mp(mp_api('GET', '/v1/payments/' . $id)); echo 'ok'; }
catch (Throwable $e) { error_log('lector aviso: ' . $e->getMessage()); http_response_code(500); echo 'reintentar'; }
