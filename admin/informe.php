<?php
declare(strict_types=1);
// Descarga el informe para la IA: informe.php?f=xlsx&d=30 o f=pdf
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/informe.php';
require_login();
if (!db_ready() || !extras_ready()) { header('Location: setup.php'); exit; }
mark_owner_device(true);
$ov = owner_vids(); if ($ov) { $st = db()->prepare('DELETE FROM events WHERE vid IN (' . implode(',', array_fill(0, count($ov), '?')) . ')'); $st->execute($ov); }
$d = (int)($_GET['d'] ?? 30); if (!in_array($d, [1, 7, 30, 90, 365], true)) $d = 30;
$f = ($_GET['f'] ?? '') === 'pdf' ? 'pdf' : 'xlsx';
@set_time_limit(60); @ini_set('memory_limit', '256M');
try { $D = informe_datos($d); $b = $f === 'pdf' ? informe_pdf($D) : informe_xlsx($D); }
catch (Throwable $e) { error_log('informe: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine()); require __DIR__ . '/../lib/admin_ui.php'; flash('No se pudo armar el informe. Probá de nuevo o con menos días.', 'warn'); header('Location: estadisticas.php?d=' . $d); exit; }
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . ($f === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
header('Content-Disposition: attachment; filename="Informe tienda EstrategIA ' . date('Y-m-d') . ' (' . $d . ($d === 1 ? ' dia' : ' dias') . ').' . $f . '"');
header('Content-Length: ' . strlen($b)); header('Cache-Control: no-store');
echo $b;
