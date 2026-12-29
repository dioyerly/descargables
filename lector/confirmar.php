<?php
declare(strict_types=1);
// Confirmar un pedido de Etsy desde el correo de aviso (enlace firmado, sin contraseña)
require __DIR__ . '/../lib/bootstrap.php';
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex');
$p = (string)($_REQUEST['p'] ?? ''); $k = (string)($_REQUEST['k'] ?? ''); $m = '';
if (!lector_ready() || !preg_match('/^\d{9,12}$/', $p) || !hash_equals(lector_firma($p), $k)) { http_response_code(404); exit('Enlace no válido.'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') lector_etsy_marcar($p, ($_POST['ok'] ?? '') === '1');
$st = db()->prepare('SELECT e.*, c.email FROM lector_etsy e JOIN lector_clientes c ON c.id=e.cliente_id WHERE e.pedido=?'); $st->execute([$p]); $e = $st->fetch(); if (!$e) { http_response_code(404); exit('Enlace no válido.'); }
$b = fn(string $v, string $t, string $c) => '<form method="post" style="margin:0 0 12px"><input type="hidden" name="p" value="' . h($p) . '"><input type="hidden" name="k" value="' . h($k) . '"><button name="ok" value="' . $v . '" style="width:100%;min-height:56px;border:0;border-radius:28px;font:600 17px system-ui;' . $c . '">' . $t . '</button></form>';
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pedido de Etsy</title><body style="font:17px/1.5 system-ui;max-width:440px;margin:0 auto;padding:40px 20px;color:#2e2a45;background:#f4f1fb">
<h1 style="font-size:26px;margin:0 0 14px">Pedido <?= h($p) ?></h1><p style="margin:0 0 20px"><?= h($e['email']) ?><br><b><?= ['nuevo' => 'Está esperando para entrar.', 'ok' => 'Confirmado. Ya puede entrar y le avisamos por correo.', 'no' => 'Rechazado. No puede entrar.'][$e['estado']] ?? '' ?></b></p>
<?php if ($e['estado'] !== 'ok') echo '<p style="margin:0 0 14px">Mirá que el pedido exista en tu Etsy.</p>', $b('1', 'Existe: darle acceso', 'background:#6f5bb5;color:#fff'); if ($e['estado'] !== 'no') echo $b('0', $e['estado'] === 'ok' ? 'Quitarle el acceso' : 'No existe: rechazar', 'background:#fff;color:#2e2a45;box-shadow:inset 0 0 0 1.5px #cfc8e2'); ?>
</body></html>
