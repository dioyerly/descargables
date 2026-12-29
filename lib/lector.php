<?php
declare(strict_types=1);
// Lector YOYI'R: se compra en la tienda, se entra con un código y recién ahí se crea la cuenta.
const LECTOR_SLUG = 'lector-yoyir';

function lector_ready(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!db_ready() || !extras_ready()) return $ok = false;
    $pdo = db(); $e = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    try { $pdo->query('SELECT codigo, (SELECT email FROM lector_pagos LIMIT 1) FROM lector_accesos LIMIT 1'); }
    catch (Throwable $x) {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_huellas (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, sha CHAR(64) NOT NULL UNIQUE, huella CHAR(64) NOT NULL DEFAULT '', nombre VARCHAR(190) NOT NULL DEFAULT '', arch VARCHAR(190) NOT NULL DEFAULT '', usos INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (huella), INDEX (arch))$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_archivos (clave VARCHAR(190) PRIMARY KEY)$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_clientes (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, hasta DATETIME NULL, sync_at DATETIME NULL, nota VARCHAR(190) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_codigos (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL, hash CHAR(64) NOT NULL, vence DATETIME NOT NULL, intentos INT NOT NULL DEFAULT 0, ip VARCHAR(45) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (email, created_at), INDEX (ip, created_at))$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_sesiones (hash CHAR(64) PRIMARY KEY, cliente_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ultimo DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (cliente_id, ultimo))$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_pagos (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code CHAR(32) NOT NULL UNIQUE, cliente_id INT UNSIGNED NOT NULL, plan VARCHAR(10) NOT NULL, monto DECIMAL(12,2) NOT NULL, moneda CHAR(3) NOT NULL DEFAULT 'ARS', metodo VARCHAR(10) NOT NULL, estado VARCHAR(20) NOT NULL DEFAULT 'pending', ref VARCHAR(80) NOT NULL DEFAULT '', pago_id VARCHAR(60) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, pagado_at DATETIME NULL, INDEX (cliente_id, estado))$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_google (cliente_id INT UNSIGNED PRIMARY KEY, llave TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)$e");
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_etsy (pedido VARCHAR(20) PRIMARY KEY, cliente_id INT UNSIGNED NOT NULL, estado VARCHAR(10) NOT NULL DEFAULT 'nuevo', antes DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (cliente_id))$e");
            // códigos de acceso: uno por compra, para una sola persona
            $pdo->exec("CREATE TABLE IF NOT EXISTS lector_accesos (codigo VARCHAR(20) PRIMARY KEY, origen VARCHAR(10) NOT NULL, plan VARCHAR(10) NOT NULL, orden VARCHAR(40) NULL UNIQUE, email VARCHAR(190) NOT NULL DEFAULT '', estado VARCHAR(10) NOT NULL DEFAULT 'libre', cliente_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, usado_at DATETIME NULL, INDEX (cliente_id))$e");
            try { $pdo->query('SELECT email FROM lector_pagos LIMIT 1'); } catch (Throwable $z) { $pdo->exec("ALTER TABLE lector_pagos ADD email VARCHAR(190) NOT NULL DEFAULT ''"); }
        } catch (Throwable $y) { error_log('lector_ready: ' . $y->getMessage()); return $ok = false; }
    }
    return $ok = true;
}

/* ---------- PDF de la casa ---------- */
function lector_alta(string $sha, string $huella, string $nombre, string $arch = ''): void {
    if (!preg_match('/^[a-f0-9]{64}$/', $sha)) return;
    $huella = preg_match('/^[a-f0-9]{64}$/', $huella) ? $huella : '';
    db()->prepare("INSERT INTO lector_huellas (sha, huella, nombre, arch) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE huella=IF(VALUES(huella)<>'', VALUES(huella), huella), arch=IF(VALUES(arch)<>'', VALUES(arch), arch)")
        ->execute([$sha, $huella, mb_substr($nombre, 0, 190), mb_substr($arch, 0, 190)]);
}

/** Lista de arranque: PDF que ya se vendieron por otros lados (solo huellas, no archivos). */
function lector_semilla(): void {
    $f = __DIR__ . '/lector_semilla.php';
    if (!is_file($f) || setting('lector_semilla', '') === ($v = md5_file($f))) return;
    foreach (require $f as $r) lector_alta((string)$r[0], (string)$r[1], (string)$r[2]);
    setting_set('lector_semilla', $v);
}

/** Suma los PDF de los productos y muestras de la tienda (también los que están dentro de un ZIP). Corta a los $seg segundos y sigue la próxima vez. Devuelve cuántos archivos faltan. */
function lector_sync_tienda(float $seg = 4): int {
    lector_semilla();
    $t0 = microtime(true); $ya = array_flip(db()->query('SELECT clave FROM lector_archivos')->fetchAll(PDO::FETCH_COLUMN)); $faltan = 0;
    $l = [];
    foreach (load_products() as $p) foreach ($p['files'] as $f) $l[] = [PRIVATE_DIR . '/' . basename((string)$f['stored']), (string)$f['orig'], (string)$f['stored']];
    foreach (glob(APP_ROOT . '/private/muestras/*') ?: [] as $m) if (is_file($m) && @file_get_contents($m, false, null, 0, 4) === '%PDF') $l[] = [$m, basename($m) . '.pdf', ''];
    foreach ($l as [$ruta, $orig, $st]) {
        if (!is_file($ruta)) continue;
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'zip'], true)) continue;
        $k = mb_substr(basename($ruta) . '|' . filesize($ruta), 0, 190);
        if (isset($ya[$k])) continue;
        if (microtime(true) - $t0 > $seg) { $faltan++; continue; }
        if ($ext === 'pdf') lector_alta((string)hash_file('sha256', $ruta), '', pathinfo($orig, PATHINFO_FILENAME), $st);
        elseif (class_exists('ZipArchive') && ($z = new ZipArchive()) && $z->open($ruta) === true) {
            for ($i = 0; $i < $z->numFiles; $i++) {
                $n = (string)$z->getNameIndex($i);
                if (!preg_match('/\.pdf$/i', $n) || str_contains($n, '__MACOSX') || !($s = $z->getStream($n))) continue;
                $h = hash_init('sha256'); hash_update_stream($h, $s); fclose($s); lector_alta(hash_final($h), '', pathinfo($n, PATHINFO_FILENAME));
            }
            $z->close();
        }
        db()->prepare('INSERT IGNORE INTO lector_archivos (clave) VALUES (?)')->execute([$k]); $ya[$k] = 1;
    }
    return $faltan;
}

function lector_es_propia(string $sha, string $huella): bool {
    $q = function () use ($sha, $huella): bool {
        $st = db()->prepare("SELECT id FROM lector_huellas WHERE sha=? OR (huella<>'' AND huella=?) LIMIT 1"); $st->execute([$sha, $huella !== '' ? $huella : '-']);
        $id = $st->fetchColumn(); if ($id) db()->prepare('UPDATE lector_huellas SET usos=usos+1 WHERE id=?')->execute([$id]);
        return (bool)$id;
    };
    if ($q()) return true;
    lector_sync_tienda(6);   // ¿un producto recién subido?
    return $q();
}

/* ---------- Cuenta ---------- */
const LECTOR_COOKIE = 'yoyir_lector';
function lector_cliente(string $email, bool $crear = false): ?array {
    if ($crear) db()->prepare('INSERT IGNORE INTO lector_clientes (email) VALUES (?)')->execute([$email]);
    $st = db()->prepare('SELECT * FROM lector_clientes WHERE email=?'); $st->execute([$email]); return $st->fetch() ?: null;
}
function lector_cliente_id(int $id): ?array { $st = db()->prepare('SELECT * FROM lector_clientes WHERE id=?'); $st->execute([$id]); return $st->fetch() ?: null; }
function lector_yo(): ?array {
    $t = (string)($_COOKIE[LECTOR_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) return null;
    $h = hash('sha256', $t);
    $st = db()->prepare('SELECT c.* FROM lector_sesiones s JOIN lector_clientes c ON c.id=s.cliente_id WHERE s.hash=? AND s.ultimo > (NOW() - INTERVAL 400 DAY)'); $st->execute([$h]);
    $c = $st->fetch() ?: null;
    if ($c) db()->prepare('UPDATE lector_sesiones SET ultimo=NOW() WHERE hash=?')->execute([$h]);
    return $c;
}
function lector_cookie(string $v, int $exp): void {
    setcookie(LECTOR_COOKIE, $v, ['expires' => $exp, 'path' => base_path_lector(), 'secure' => str_starts_with(site_url(), 'https'), 'httponly' => true, 'samesite' => 'Lax']);
}
function base_path_lector(): string { return (string)(parse_url(site_url('lector/'), PHP_URL_PATH) ?: '/lector/'); }

/** Manda el código de 6 números. Devuelve '' o el motivo por el que no salió. */
function lector_codigo(string $email, string $lang): string {
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
    $n = db()->prepare('SELECT SUM(email=?), SUM(ip=?) FROM lector_codigos WHERE created_at > (NOW() - INTERVAL 1 HOUR)'); $n->execute([$email, $ip]); [$a, $b] = $n->fetch(PDO::FETCH_NUM);
    if ((int)$a >= 5 || (int)$b >= 20) return 'muchos';
    $cod = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare('INSERT INTO lector_codigos (email, hash, vence, ip) VALUES (?,?, NOW() + INTERVAL 15 MINUTE, ?)')->execute([$email, hash('sha256', $email . '|' . $cod), $ip]);
    $T = ['es' => ["Tu código: $cod", 'Escribe este código en la app para entrar:', 'Sirve durante 15 minutos. Si no lo pediste, ignora este correo.'],
        'en' => ["Your code: $cod", 'Type this code in the app to sign in:', 'It works for 15 minutes. If you did not ask for it, ignore this email.'],
        'it' => ["Il tuo codice: $cod", "Scrivi questo codice nell'app per entrare:", "Vale per 15 minuti. Se non l'hai chiesto, ignora questa email."],
        'pt' => ["Seu código: $cod", 'Digite este código no app para entrar:', 'Vale por 15 minutos. Se você não pediu, ignore este e-mail.']][$lang] ?? null;
    $T ??= ["Tu código: $cod", 'Escribe este código en la app para entrar:', 'Sirve durante 15 minutos. Si no lo pediste, ignora este correo.'];
    $from = (string)cfg('mail_from', 'no-responder@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return @mail($email, mb_encode_mimeheader($T[0], 'UTF-8', 'B', "\r\n"), "{$T[1]}\r\n\r\n$cod\r\n\r\n{$T[2]}\r\n\r\nLector YOYI'R\r\n", "From: Lector YOYIR <$from>\r\nReply-To: " . biz()['email'] . "\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0") ? '' : 'correo';
}
function lector_entrar(string $email, string $cod): ?array {
    $st = db()->prepare('SELECT * FROM lector_codigos WHERE email=? AND vence > NOW() AND intentos < 5 ORDER BY id DESC LIMIT 1'); $st->execute([$email]); $r = $st->fetch();
    if (!$r) return null;
    if (!hash_equals($r['hash'], hash('sha256', $email . '|' . $cod))) { db()->prepare('UPDATE lector_codigos SET intentos=intentos+1 WHERE id=?')->execute([$r['id']]); return null; }
    db()->prepare('DELETE FROM lector_codigos WHERE email=? OR vence < (NOW() - INTERVAL 1 DAY)')->execute([$email]);
    return lector_sesion($email);
}
/** Deja entrado este equipo con ese correo (ya comprobado). */
function lector_sesion(string $email): array {
    $c = lector_cliente($email, true); $t = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO lector_sesiones (hash, cliente_id) VALUES (?,?)')->execute([hash('sha256', $t), $c['id']]);
    // hasta 5 aparatos: el que hace más que no se usa, sale
    $v = db()->prepare('SELECT hash FROM lector_sesiones WHERE cliente_id=? ORDER BY ultimo DESC, created_at DESC LIMIT 100 OFFSET 5'); $v->execute([$c['id']]);
    foreach ($v->fetchAll(PDO::FETCH_COLUMN) as $h) db()->prepare('DELETE FROM lector_sesiones WHERE hash=?')->execute([$h]);
    lector_cookie($t, time() + 400 * 86400);
    return $c;
}

/* ---------- Plan ---------- */
/** Pesos por cada dólar, euro y real (oficial, venta). Se consulta como mucho cada 6 horas; si falla, vale la última guardada. */
function lector_cambio(): array {
    $c = json_decode(setting('lector_cambio', '{}'), true) ?: [];
    if (time() - (int)($c['t'] ?? 0) > 6 * 3600) {
        foreach (http_json('https://dolarapi.com/v1/cotizaciones') ?? [] as $x) if (in_array($x['moneda'] ?? '', ['USD', 'EUR', 'BRL'], true) && (float)($x['venta'] ?? 0) > 0) $c[$x['moneda']] = (float)$x['venta'];
        $c['t'] = empty($c['USD']) ? 0 : time(); setting_set('lector_cambio', json_encode($c));
    }
    if (empty($c['USD'])) $c['USD'] = (float)(dolar_rate()['valor'] ?? 0);
    return $c;
}
/** Precios en pesos (Mercado Pago) y su equivalente del día. Desde el exterior PayPal cobra en dólares. */
/** Planes de un solo pago: cuántos meses da cada uno (0 = no existe) */
const LECTOR_PLANES = ['m1' => 1, 'm3' => 3, 'm6' => 6, 'anio' => 12];
function lector_meses(string $plan): int { return LECTOR_PLANES[$plan] ?? 0; }
function lector_plan_nombre(string $plan): string { $m = lector_meses($plan); return $m === 1 ? '1 mes' : ($m ? "$m meses" : ''); }
/** Precio en pesos. Los de menos de 12 meses cuestan, por mes, un 15 % más que el anual. */
function lector_precio(string $plan): float {
    $a = (float)setting('lector_anio', '0'); $m = lector_meses($plan);
    return $m === 0 || $a <= 0 ? 0.0 : ($m === 12 ? $a : round($a / 12 * $m * 1.15, -1));
}
/** La app con la duración elegida, lista para cobrar */
function lector_con_plan(array $p, string $plan): array { return lector_meses($plan) ? ['price' => lector_precio($plan), 'modelo' => lector_plan_nombre($plan)] + $p : $p; }
/** Qué plan trae un pedido de la tienda (sumada a una agenda es siempre por 12 meses) */
function lector_plan_pedido(array $o): string {
    foreach (order_junta($o) as $x) if ((int)$x['id'] === lector_pk()) foreach (LECTOR_PLANES as $k => $_) if (($x['v'] ?? '') === lector_plan_nombre($k)) return $k;
    return 'anio';
}
function lector_precios(): array {
    $mp = mp_configured(); $ars = ['mes' => (float)setting('lector_mes', '0')]; foreach (LECTOR_PLANES as $k => $_) $ars[$k] = lector_precio($k);
    $ext = [];
    if (pp_configured() && max($ars) > 0) {
        $c = lector_cambio(); $x = fn(float $v, string $k): float => !empty($c[$k]) ? round($v / $c[$k], 2) : 0.0;
        if ($x(max($ars), 'USD') >= 1) foreach (['USD', 'EUR', 'BRL'] as $k) if (!empty($c[$k])) $ext[$k] = array_map(fn($v) => $x($v, 'USD') >= 1 ? $x($v, $k) : 0, $ars);   // PayPal: desde USD 1
    }
    return ($mp ? $ars : array_map(fn() => 0, $ars)) + ['usd' => $ext['USD']['anio'] ?? 0, 'ext' => (object)$ext];
}
/** Plan mensual en PayPal para ese monto. Se crea una vez por precio y se reutiliza. */
function lector_pp_plan(float $usd): string {
    $v = number_format($usd, 2, '.', ''); $g = json_decode(setting('lector_pp_plan', '{}'), true) ?: [];
    if (!empty($g[$v])) return (string)$g[$v];
    if (empty($g['prod'])) { $g['prod'] = (string)(pp_api('POST', '/v1/catalogs/products', ['name' => "Lector YOYI'R", 'type' => 'SERVICE'])['id'] ?? ''); if ($g['prod'] === '') throw new RuntimeException('PayPal sin producto'); setting_set('lector_pp_plan', json_encode($g)); }
    $id = (string)(pp_api('POST', '/v1/billing/plans', ['product_id' => $g['prod'], 'name' => "Lector YOYI'R - monthly", 'status' => 'ACTIVE',
        'billing_cycles' => [['frequency' => ['interval_unit' => 'MONTH', 'interval_count' => 1], 'tenure_type' => 'REGULAR', 'sequence' => 1, 'total_cycles' => 0, 'pricing_scheme' => ['fixed_price' => ['value' => $v, 'currency_code' => 'USD']]]],
        'payment_preferences' => ['auto_bill_outstanding' => true, 'payment_failure_threshold' => 1]])['id'] ?? '');
    if ($id === '') throw new RuntimeException('PayPal sin plan');
    $g = ['prod' => $g['prod']] + [$v => $id] + $g; setting_set('lector_pp_plan', json_encode(array_slice($g, 0, 12))); return $id;
}
function lector_pago(string $code): ?array { if (!preg_match('/^[a-f0-9]{32}$/', $code)) return null; $st = db()->prepare('SELECT * FROM lector_pagos WHERE code=?'); $st->execute([$code]); return $st->fetch() ?: null; }

/** Empieza el pago y devuelve la dirección donde se paga. */
function lector_pagar(array $c, string $plan, string $metodo, string $mailMp): string {
    $pr = lector_precios(); $pdo = db(); $code = bin2hex(random_bytes(16));
    $nuevo = fn(float $monto, string $mon, string $met) => $pdo->prepare('INSERT INTO lector_pagos (code, cliente_id, plan, monto, moneda, metodo, email) VALUES (?,?,?,?,?,?,?)')->execute([$code, $c['id'], $plan, $monto, $mon, $met, $c['email']]);
    $ref = fn(string $r) => $pdo->prepare('UPDATE lector_pagos SET ref=? WHERE code=?')->execute([$r, $code]);
    $volver = site_url('lector/volver.php?p=' . $code);
    if ($plan === 'mes') {
        $st = $pdo->prepare("SELECT 1 FROM lector_pagos WHERE cliente_id=? AND plan='mes' AND estado='activo'"); $st->execute([$c['id']]);
        if ($c['id'] && $st->fetchColumn()) throw new RuntimeException('ya activo');
        if ($metodo === 'paypal') {
            $usd = (float)($pr['ext']->USD['mes'] ?? 0); if ($usd < 1) throw new RuntimeException('sin precio');
            $pid = lector_pp_plan($usd); $nuevo($usd, 'USD', 'pp');
            $o = pp_api('POST', '/v1/billing/subscriptions', ['plan_id' => $pid, 'custom_id' => 'LECTOR-' . $code, 'application_context' => ['brand_name' => "YOYI'R", 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'SUBSCRIBE_NOW', 'return_url' => $volver, 'cancel_url' => $volver . '&no=1']], $code);
            foreach (($o['links'] ?? []) as $l) if (($l['rel'] ?? '') === 'approve') { $ref((string)$o['id']); return (string)$l['href']; }
            throw new RuntimeException('sin enlace');
        }
        if ($pr['mes'] <= 0) throw new RuntimeException('sin precio');
        $nuevo($pr['mes'], 'ARS', 'mp');
        $r = mp_api('POST', '/preapproval', ['reason' => "Lector YOYI'R - plan mensual", 'external_reference' => 'LECTOR-' . $code, 'payer_email' => $mailMp, 'back_url' => $volver, 'status' => 'pending',
            'auto_recurring' => ['frequency' => 1, 'frequency_type' => 'months', 'transaction_amount' => $pr['mes'], 'currency_id' => 'ARS']], $code);
        if (empty($r['init_point'])) throw new RuntimeException('sin enlace');
        $ref((string)$r['id']); return (string)$r['init_point'];
    }
    if ($metodo === 'paypal') {
        $usd = (float)($pr['ext']->USD[$plan] ?? 0); if ($usd < 1) throw new RuntimeException('sin precio');
        $nuevo($usd, 'USD', 'pp');
        $o = pp_api('POST', '/v2/checkout/orders', ['intent' => 'CAPTURE', 'purchase_units' => [['reference_id' => 'L' . substr($code, 0, 12), 'custom_id' => 'LECTOR-' . $code, 'invoice_id' => 'LECT-' . substr($code, 0, 16), 'description' => "Lector YOYI'R - " . lector_meses($plan) . ' months',
            'amount' => ['currency_code' => 'USD', 'value' => number_format($usd, 2, '.', '')]]],
            'payment_source' => ['paypal' => ['experience_context' => ['brand_name' => "YOYI'R", 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW', 'return_url' => $volver, 'cancel_url' => $volver . '&no=1']]]], $code);
        foreach (($o['links'] ?? []) as $l) if (in_array($l['rel'] ?? '', ['payer-action', 'approve'], true)) { $ref((string)$o['id']); return (string)$l['href']; }
        throw new RuntimeException('sin enlace');
    }
    if (($pr[$plan] ?? 0) <= 0) throw new RuntimeException('sin precio');
    $nuevo($pr[$plan], 'ARS', 'mp');
    $r = mp_api('POST', '/checkout/preferences', ['items' => [['id' => 'lector-' . $plan, 'title' => "Lector YOYI'R - " . lector_plan_nombre($plan), 'description' => 'Acceso digital por ' . lector_plan_nombre($plan), 'quantity' => 1, 'currency_id' => 'ARS', 'unit_price' => $pr[$plan]]],
        'payer' => ['email' => $c['email']], 'external_reference' => 'LECTOR-' . $code, 'back_urls' => ['success' => $volver, 'pending' => $volver, 'failure' => $volver . '&no=1'], 'auto_return' => 'approved',
        'notification_url' => site_url('lector/aviso.php'), 'statement_descriptor' => 'ESTRATEGIA'], $code);
    if (empty($r['init_point'])) throw new RuntimeException('sin enlace');
    $ref((string)($r['id'] ?? '')); return (string)$r['init_point'];
}

/** Suma los meses pagados. Una sola vez por pago. */
function lector_acreditar(string $code, string $pagoId): void {
    $pdo = db(); $m = lector_meses((string)(lector_pago($code)['plan'] ?? '')) ?: 12; $pdo->beginTransaction();
    try {
        $u = $pdo->prepare("UPDATE lector_pagos SET estado='pagado', pago_id=?, pagado_at=NOW() WHERE code=? AND estado NOT IN ('pagado','devuelto')"); $u->execute([$pagoId, $code]);
        if ($u->rowCount()) $pdo->prepare('UPDATE lector_clientes c JOIN lector_pagos p ON p.cliente_id=c.id SET c.hasta=DATE_ADD(GREATEST(NOW(), COALESCE(c.hasta, NOW())), INTERVAL ' . $m . ' MONTH) WHERE p.code=?')->execute([$code]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    if ($u->rowCount() && ($p = lector_pago($code)) && ($c = lector_cliente_id((int)$p['cliente_id']))) notify_owner("Lector YOYI'R: plan de " . lector_plan_nombre((string)$p['plan']) . ' pagado', "Cliente: {$c['email']}\r\nMonto: {$p['moneda']} {$p['monto']}\r\n");
}
function lector_devolver(string $code): void {
    $u = db()->prepare("UPDATE lector_pagos SET estado='devuelto' WHERE code=? AND estado='pagado'"); $u->execute([$code]);
    if ($u->rowCount()) db()->prepare('UPDATE lector_clientes c JOIN lector_pagos p ON p.cliente_id=c.id SET c.hasta=DATE_SUB(c.hasta, INTERVAL ' . (lector_meses((string)(lector_pago($code)['plan'] ?? '')) ?: 12) . ' MONTH) WHERE p.code=?')->execute([$code]);
}
function lector_aplicar_mp(array $pay): void {
    $ref = (string)($pay['external_reference'] ?? ''); if (!str_starts_with($ref, 'LECTOR-')) return;
    $p = lector_pago(substr($ref, 7)); if (!$p || !lector_meses((string)$p['plan'])) return;
    $s = (string)($pay['status'] ?? '');
    if ($s === 'approved' && ($pay['currency_id'] ?? '') === $p['moneda'] && (float)($pay['transaction_amount'] ?? 0) + 0.001 >= (float)$p['monto']) lector_acreditar($p['code'], (string)$pay['id']);
    elseif (in_array($s, ['refunded', 'charged_back'], true)) lector_devolver($p['code']);
}
/** Consulta el estado real en Mercado Pago o PayPal. */
function lector_revisar(array $p): void {
    if ($p['plan'] === 'mes') {
        if ($p['ref'] === '') return;
        if ($p['metodo'] === 'pp') {
            $r = pp_api('GET', '/v1/billing/subscriptions/' . rawurlencode($p['ref'])); $b = $r['billing_info'] ?? [];
            $s = ['ACTIVE' => 'authorized', 'SUSPENDED' => 'paused', 'CANCELLED' => 'cancelled', 'EXPIRED' => 'cancelled'][(string)($r['status'] ?? '')] ?? '';
            $prox = empty($b['last_payment']) ? time() : (strtotime((string)($b['next_billing_time'] ?? '')) ?: time());   // hasta que entra el primer cobro, solo los 3 días de margen
        } else {
            $r = mp_api('GET', '/preapproval/' . rawurlencode($p['ref'])); $s = (string)($r['status'] ?? '');
            $prox = strtotime((string)($r['next_payment_date'] ?? '')) ?: time();
        }
        if ($s === 'authorized') {
            db()->prepare("UPDATE lector_pagos SET estado='activo', pagado_at=COALESCE(pagado_at, NOW()) WHERE id=?")->execute([$p['id']]);
            db()->prepare('UPDATE lector_clientes SET hasta=GREATEST(COALESCE(hasta, NOW()), ?) WHERE id=?')->execute([date('Y-m-d H:i:s', max(time(), $prox) + 3 * 86400), $p['cliente_id']]);   // 3 días de margen por si el cobro demora
            if (!(int)$p['cliente_id']) lector_acc_nuevo('mes', 'mes', 'M' . $p['code'], (string)$p['email']);   // todavía sin cuenta: le mandamos el código
            if ($p['estado'] !== 'activo' && ($c = lector_cliente_id((int)$p['cliente_id']) ?? ['email' => $p['email']])) notify_owner("Lector YOYI'R: suscripción nueva", "Cliente: {$c['email']}\r\nMonto por mes: {$p['moneda']} {$p['monto']}\r\n");
        } elseif (in_array($s, ['cancelled', 'paused'], true)) db()->prepare('UPDATE lector_pagos SET estado=? WHERE id=?')->execute([$s === 'paused' ? 'pausado' : 'cancelado', $p['id']]);
    } elseif ($p['metodo'] === 'pp') {
        if ($p['ref'] === '') return;
        $o = pp_api('GET', '/v2/checkout/orders/' . rawurlencode($p['ref']));
        if (($o['status'] ?? '') === 'APPROVED') $o = pp_api('POST', '/v2/checkout/orders/' . rawurlencode($p['ref']) . '/capture', [], 'cap-' . $p['code']);
        $k = $o['purchase_units'][0]['payments']['captures'][0] ?? [];
        if (($k['status'] ?? '') === 'COMPLETED' && ($k['amount']['currency_code'] ?? '') === 'USD' && (float)$k['amount']['value'] + 0.001 >= (float)$p['monto']) lector_acreditar($p['code'], (string)$k['id']);
    } else foreach ((mp_api('GET', '/v1/payments/search?sort=date_created&criteria=desc&external_reference=' . urlencode('LECTOR-' . $p['code']))['results'] ?? []) as $pay) lector_aplicar_mp($pay);
}
/** Pone al día a un cliente: pagos en curso y suscripciones. Como mucho cada $min minutos. */
function lector_al_dia(array $c, int $min = 180): array {
    $u = db()->prepare("UPDATE lector_clientes SET sync_at=NOW() WHERE id=? AND (sync_at IS NULL OR sync_at < (NOW() - INTERVAL $min MINUTE))"); $u->execute([$c['id']]);
    if (!$u->rowCount()) return $c;
    $st = db()->prepare("SELECT * FROM lector_pagos WHERE cliente_id=? AND (estado IN ('activo','pausado') OR (estado='pending' AND created_at > (NOW() - INTERVAL 5 DAY))) ORDER BY id DESC LIMIT 5"); $st->execute([$c['id']]);
    foreach ($st->fetchAll() as $p) { try { lector_revisar($p); } catch (Throwable $e) { error_log('lector: ' . $e->getMessage()); } }
    return lector_cliente_id((int)$c['id']) ?? $c;
}
function lector_estado(?array $c): array {
    $g = lector_google_ok(); if (!$c) return ['email' => '', 'hasta' => 0, 'renueva' => false, 'google' => $g, 'drive' => false, 'siempre' => false, 'acceso' => false, 'espera' => false];
    $st = db()->prepare("SELECT 1 FROM lector_pagos WHERE cliente_id=? AND plan='mes' AND estado='activo'"); $st->execute([$c['id']]);
    return ['email' => $c['email'], 'hasta' => $c['hasta'] ? (int)strtotime((string)$c['hasta']) : 0, 'renueva' => (bool)$st->fetchColumn(), 'google' => $g, 'drive' => $g && lector_llave((int)$c['id']) !== '', 'siempre' => (string)$c['hasta'] >= '2090', 'acceso' => !empty($c['hasta']), 'espera' => empty($c['hasta']) && lector_etsy_espera((int)$c['id'])];
}
function lector_cancelar(array $c): void {
    $st = db()->prepare("SELECT * FROM lector_pagos WHERE cliente_id=? AND plan='mes' AND estado IN ('activo','pausado')"); $st->execute([$c['id']]);
    foreach ($st->fetchAll() as $p) {
        if ($p['metodo'] === 'pp') pp_api('POST', '/v1/billing/subscriptions/' . rawurlencode($p['ref']) . '/cancel', ['reason' => 'Cancelado por el cliente']);
        else mp_api('PUT', '/preapproval/' . rawurlencode($p['ref']), ['status' => 'cancelled']);
        db()->prepare("UPDATE lector_pagos SET estado='cancelado' WHERE id=?")->execute([$p['id']]); }
}

/* ---------- Google: entrar y guardar en el Drive del cliente ----------
   El servidor solo guarda (cifrado) el permiso que da Google. Las agendas van directo del equipo del cliente a su Drive. */
const LECTOR_DRIVE = 'https://www.googleapis.com/auth/drive.file';
/** Claves de Google: las de config.php o las que se cargan en el panel (quedan en un archivo privado del servidor, fuera de la web y de GitHub). */
function lector_g(string $k): string {
    static $a = null; $v = (string)cfg('google.' . $k, ''); if ($v !== '' && $v !== 'PONER_AQUI') return $v;
    if ($a === null) $a = json_decode((string)@file_get_contents(PRIVATE_DIR . '/.google.json'), true) ?: [];
    return (string)($a[$k] ?? '');
}
function lector_g_guardar(string $id, string $sec): bool {
    $f = PRIVATE_DIR . '/.google.json'; if (@file_put_contents($f, json_encode(['client_id' => $id, 'secret' => $sec]), LOCK_EX) === false) return false;
    @chmod($f, 0600); return true;
}
/** '' si Google acepta las claves, o el motivo. Se prueba con un código inventado: si las claves están bien, Google se queja solo del código. */
function lector_g_probar(string $id, string $sec): string {
    [$h, $r] = lector_google_post('/token', ['code' => 'prueba', 'client_id' => $id, 'client_secret' => $sec, 'redirect_uri' => lector_google_vuelta(), 'grant_type' => 'authorization_code']);
    $e = (string)($r['error'] ?? ''); if ($e === 'invalid_grant') return '';
    if ($e === 'invalid_client' || $e === 'unauthorized_client') return 'Google no reconoce esas claves. Copialas de nuevo, sin espacios.';
    if ($e === 'redirect_uri_mismatch') return 'Las claves están bien, pero falta agregar en Google la dirección de vuelta que ves acá abajo.';
    return $h === 0 ? 'No se pudo hablar con Google. Probá de nuevo en un rato.' : 'Google respondió: ' . ($e ?: (string)$h);
}
function lector_google_ok(): bool { return lector_g('client_id') !== '' && lector_g('secret') !== ''; }
function lector_google_vuelta(): string { return site_url('lector/google.php'); }
/** @return array{0:int,1:array} */
function lector_google_post(string $ruta, array $d): array {
    $ch = curl_init(rtrim((string)cfg('google.api_base', 'https://oauth2.googleapis.com'), '/') . $ruta);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($d), CURLOPT_TIMEOUT => 20]);
    $r = curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$r === false ? 0 : $c, json_decode((string)$r, true) ?: []];
}
function lector_clave(): string { return hash('sha256', 'lector-drive|' . lector_g('secret'), true); }
function lector_cerrar(string $t): string { $n = random_bytes(12); $c = openssl_encrypt($t, 'aes-256-gcm', lector_clave(), OPENSSL_RAW_DATA, $n, $g); if ($c === false) throw new RuntimeException('cifrado'); return $n . $g . $c; }
function lector_abrir(string $b): string { if (strlen($b) < 29) return ''; $t = openssl_decrypt(substr($b, 28), 'aes-256-gcm', lector_clave(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16)); return $t === false ? '' : $t; }
function lector_llave(int $id): string {
    $st = db()->prepare('SELECT llave FROM lector_google WHERE cliente_id=?'); $st->execute([$id]); $b = base64_decode((string)$st->fetchColumn(), true);
    return lector_abrir((string)$b);
}
function lector_llave_guardar(int $id, string $t): void {
    db()->prepare('REPLACE INTO lector_google (cliente_id, llave) VALUES (?,?)')->execute([$id, base64_encode(lector_cerrar($t))]);
}
/** Termina la entrada con Google. Devuelve 'ok', 'sindrive' (no marcó el permiso), 'falta' (hay que volver a pedir el permiso) o 'no'. */
function lector_google_entrar(string $code, string $verif, string $nonce, bool $sumar = false): string {
    [$h, $r] = lector_google_post('/token', ['code' => $code, 'client_id' => lector_g('client_id'), 'client_secret' => lector_g('secret'), 'redirect_uri' => lector_google_vuelta(), 'grant_type' => 'authorization_code', 'code_verifier' => $verif]);
    if ($h !== 200 || empty($r['id_token'])) { error_log('lector google: ' . $h . ' ' . ($r['error'] ?? '')); return 'no'; }
    // el id_token viene directo de Google por HTTPS, así que alcanza con revisar para quién es
    $p = json_decode((string)base64_decode(strtr(explode('.', (string)$r['id_token'])[1] ?? '', '-_', '+/')), true) ?: [];
    if (!in_array($p['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true) || ($p['aud'] ?? '') !== lector_g('client_id') || (int)($p['exp'] ?? 0) < time() || !hash_equals($nonce, (string)($p['nonce'] ?? '')) || ($p['email_verified'] ?? false) !== true || !filter_var($p['email'] ?? '', FILTER_VALIDATE_EMAIL)) return 'no';
    // «Conectar mi Drive» suma el permiso a la cuenta que ya está abierta; si no, entra con el correo de Google
    $c = ($sumar ? lector_yo() : null) ?? lector_sesion(mb_strtolower((string)$p['email']));
    if (!in_array(LECTOR_DRIVE, explode(' ', (string)($r['scope'] ?? '')), true)) return 'sindrive';
    if (!empty($r['refresh_token'])) lector_llave_guardar((int)$c['id'], (string)$r['refresh_token']);
    return lector_llave((int)$c['id']) !== '' ? 'ok' : 'falta';
}
/** Permiso corto (una hora) para que el equipo del cliente guarde en su Drive. null si hay que conectar otra vez. */
function lector_drive_pase(array $c): ?array {
    $t = lector_google_ok() ? lector_llave((int)$c['id']) : ''; if ($t === '') return null;
    [$h, $r] = lector_google_post('/token', ['refresh_token' => $t, 'client_id' => lector_g('client_id'), 'client_secret' => lector_g('secret'), 'grant_type' => 'refresh_token']);
    if ($h === 200 && !empty($r['access_token'])) return ['pase' => (string)$r['access_token'], 'seg' => (int)($r['expires_in'] ?? 3600)];
    if (($r['error'] ?? '') === 'invalid_grant') { db()->prepare('DELETE FROM lector_google WHERE cliente_id=?')->execute([$c['id']]); return null; }
    throw new RuntimeException('google ' . $h . ' ' . ($r['error'] ?? ''));
}
function lector_drive_soltar(array $c): void {
    $t = lector_llave((int)$c['id']); if ($t !== '') lector_google_post('/revoke', ['token' => $t]);
    db()->prepare('DELETE FROM lector_google WHERE cliente_id=?')->execute([$c['id']]);
}

/* ---------- Etsy: un pedido = una persona, para siempre. Entra cuando el pedido está confirmado ---------- */
const LECTOR_SIEMPRE = '2099-12-31 23:59:59';
function lector_etsy_espera(int $id): bool { $st = db()->prepare("SELECT 1 FROM lector_etsy WHERE cliente_id=? AND estado='nuevo'"); $st->execute([$id]); return (bool)$st->fetchColumn(); }
function lector_firma(string $pedido): string {
    if (($k = setting('lector_firma', '')) === '') setting_set('lector_firma', $k = bin2hex(random_bytes(24)));
    return substr(hash_hmac('sha256', 'etsy|' . $pedido, $k), 0, 40);
}
/** Deja el pedido esperando confirmación. Devuelve '' o el motivo. */
function lector_etsy(array $c, string $pedido): string {
    if (!preg_match('/^\d{9,12}$/', $pedido)) return 'codigo_mal';
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM lector_etsy WHERE pedido=?'); $st->execute([$pedido]); $e = $st->fetch() ?: null;
    if ($e && (int)$e['cliente_id'] === (int)$c['id'] && $e['estado'] !== 'no') return '';
    if ($e && $e['estado'] !== 'no') return 'codigo_usado';
    $st = $pdo->prepare("SELECT COUNT(*) FROM lector_etsy WHERE cliente_id=? AND estado='no'"); $st->execute([$c['id']]);
    if ($st->fetchColumn()) return 'codigo_ayuda';
    if ($e) { $u = $pdo->prepare("UPDATE lector_etsy SET cliente_id=?, estado='nuevo', antes=?, created_at=NOW() WHERE pedido=? AND estado='no'"); $u->execute([$c['id'], $c['hasta'], $pedido]); }
    else { $u = $pdo->prepare('INSERT IGNORE INTO lector_etsy (pedido, cliente_id, antes) VALUES (?,?,?)'); $u->execute([$pedido, $c['id'], $c['hasta']]); }
    if (!$u->rowCount()) return 'codigo_usado';
    notify_owner("CONFIRMAR: pedido de Etsy $pedido", "Alguien compró el Lector en Etsy y está esperando para entrar.\r\n\r\nPedido: $pedido\r\nCorreo: {$c['email']}\r\n" . ($e ? "Ojo: ese pedido ya lo habías rechazado antes.\r\n" : '') . "\r\nMirá que el pedido exista en tu Etsy y confirmalo acá (un toque, sin contraseña):\r\n" . site_url('lector/confirmar.php?p=' . $pedido . '&k=' . lector_firma($pedido)) . "\r\n");
    return '';
}
function lector_etsy_marcar(string $pedido, bool $ok): void {
    $st = db()->prepare('SELECT * FROM lector_etsy WHERE pedido=?'); $st->execute([$pedido]); $e = $st->fetch(); if (!$e || $e['estado'] === ($ok ? 'ok' : 'no')) return;
    db()->prepare('UPDATE lector_etsy SET estado=? WHERE pedido=?')->execute([$ok ? 'ok' : 'no', $pedido]);
    if ($ok) {
        db()->prepare('UPDATE lector_clientes SET hasta=? WHERE id=?')->execute([LECTOR_SIEMPRE, $e['cliente_id']]);
        if ($c = lector_cliente_id((int)$e['cliente_id'])) lector_mail((string)$c['email'], "Your Lector YOYI'R access is ready", 'Your access is ready', ["We've confirmed your Etsy order. You can now open and write in any planner."], 'Open the app', site_url('lector/'), 'en');
    } elseif ($e['estado'] === 'ok') db()->prepare('UPDATE lector_clientes SET hasta=? WHERE id=? AND hasta >= ?')->execute([$e['antes'], $e['cliente_id'], '2090-01-01']);
}

/* ---------- Códigos de acceso ---------- */
function lector_acc(string $codigo): ?array { $st = db()->prepare('SELECT * FROM lector_accesos WHERE codigo=?'); $st->execute([$codigo]); return $st->fetch() ?: null; }
/** «yoyi 7k3m p9qx» → YOYI-7K3M-P9QX. Un número largo es un pedido de Etsy. '' = no parece un código. */
function lector_acc_limpio(string $t): string {
    $t = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $t));
    if (preg_match('/^\d{9,12}$/', $t)) return $t;
    return preg_match('/^YOYI([A-Z0-9]{4})([A-Z0-9]{4})$/', $t, $m) ? "YOYI-$m[1]-$m[2]" : '';
}
/** Crea el código de una compra (uno solo por $orden) y lo manda por correo. Devuelve el código. */
function lector_acc_nuevo(string $origen, string $plan, ?string $orden, string $email, bool $mail = true): string {
    if ($orden !== null) { $st = db()->prepare('SELECT codigo FROM lector_accesos WHERE orden=?'); $st->execute([$orden]); if ($c = $st->fetchColumn()) return (string)$c; }
    $l = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; $x = ''; for ($i = 0; $i < 8; $i++) $x .= $l[random_int(0, strlen($l) - 1)];
    $cod = 'YOYI-' . substr($x, 0, 4) . '-' . substr($x, 4);
    $u = db()->prepare('INSERT IGNORE INTO lector_accesos (codigo, origen, plan, orden, email) VALUES (?,?,?,?,?)'); $u->execute([$cod, $origen, $plan, $orden, $email]);
    if (!$u->rowCount()) return $orden !== null ? lector_acc_nuevo($origen, $plan, $orden, $email, false) : lector_acc_nuevo($origen, $plan, null, $email, $mail);
    if ($mail && $email !== '') lector_acc_mail($cod, $email, $plan);
    return $cod;
}
function lector_link(string $cod): string { return site_url('lector/#c=' . $cod); }
function lector_acc_mail(string $cod, string $email, string $plan): bool {
    $d = ['anio' => 'por 12 meses', 'm1' => 'por 1 mes', 'm3' => 'por 3 meses', 'm6' => 'por 6 meses', 'mes' => 'mientras tu suscripción esté activa', 'siempre' => 'para siempre'][$plan] ?? '';
    return lector_mail($email, "Tu código para entrar al Lector YOYI'R", '¡Gracias por tu compra!', ["Este es tu código para entrar $d:", "*$cod", '1. Tocá el botón de abajo (el código ya va escrito). 2. Creá tu cuenta con Google o con tu correo. 3. Subí tu agenda y empezá a escribir.', 'El código sirve una sola vez y para una sola persona. Después entrás siempre con tu cuenta.', 'In English: this is your access code. Tap the button, then create your account with Google or your email.'], 'Entrar al Lector', lector_link($cod));
}
/** Correo simple con botón. Un párrafo que empieza con * se ve como código. */
function lector_mail(string $para, string $asunto, string $tit, array $ps, string $bt, string $url, string $lang = 'es'): bool {
    $from = (string)cfg('mail_from', 'no-responder@' . ($_SERVER['HTTP_HOST'] ?? 'localhost')); $sep = 'eia' . bin2hex(random_bytes(12));
    $txt = $tit . "\r\n\r\n" . implode("\r\n\r\n", array_map(fn($p) => ltrim($p, '*'), $ps)) . "\r\n\r\n$bt:\r\n$url\r\n\r\nLector YOYI'R";
    $html = '<!doctype html><html lang="' . $lang . '"><body style="margin:0;background:#ece7f5;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;color:#2e2a45"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center"><table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:520px;background:#ffffff;border-radius:18px"><tr><td style="padding:32px 28px;font-size:16px;line-height:1.55"><p style="margin:0 0 6px;color:#6f5bb5;font-weight:bold">Lector YOYI\'R</p><h1 style="margin:0 0 16px;font-size:26px;line-height:1.2">' . h($tit) . '</h1>'
        . implode('', array_map(fn($p) => $p[0] === '*' ? '<p style="margin:0 0 18px;background:#efeaf9;border-radius:14px;padding:18px;text-align:center;font-size:26px;font-weight:bold;letter-spacing:2px">' . h(substr($p, 1)) . '</p>' : '<p style="margin:0 0 14px">' . h($p) . '</p>', $ps))
        . '<p style="margin:22px 0"><a href="' . h($url) . '" style="display:inline-block;background:#6f5bb5;color:#ffffff;text-decoration:none;font-weight:bold;font-size:17px;padding:15px 30px;border-radius:99px">' . h($bt) . '</a></p><p style="margin:0;font-size:13px;color:#6c6780">' . h($url) . '</p></td></tr></table></td></tr></table></body></html>';
    $pt = fn(string $t, string $c): string => "--$sep\r\nContent-Type: $t; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($c));
    return @mail($para, mb_encode_mimeheader($asunto, 'UTF-8', 'B', "\r\n"), $pt('text/plain', $txt) . $pt('text/html', $html) . "--$sep--\r\n", "From: Lector YOYIR <$from>\r\nReply-To: " . biz()['email'] . "\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$sep\"");
}
/** ¿Sirve este código? '' o el motivo (no lo gasta). */
function lector_acc_probar(string $cod): string {
    if ($cod === '') return 'codigo_mal';
    if (ctype_digit($cod)) { $st = db()->prepare("SELECT 1 FROM lector_etsy WHERE pedido=? AND estado<>'no'"); $st->execute([$cod]); return $st->fetchColumn() ? 'codigo_usado' : ''; }
    $a = lector_acc($cod); if (!$a || $a['estado'] === 'anulado') return 'codigo_no';
    return $a['estado'] === 'libre' ? '' : 'codigo_usado';
}
/** Usa el código en esta cuenta. '' o el motivo. */
function lector_acc_canjear(array $c, string $cod): string {
    if ($cod !== '' && ctype_digit($cod)) return lector_etsy($c, $cod);
    if ($cod === '') return 'codigo_mal';
    $a = lector_acc($cod); if (!$a || $a['estado'] === 'anulado') return 'codigo_no';
    if ($a['estado'] === 'usado') return (int)$a['cliente_id'] === (int)$c['id'] ? '' : 'codigo_usado';
    $u = db()->prepare("UPDATE lector_accesos SET estado='usado', cliente_id=?, usado_at=NOW() WHERE codigo=? AND estado='libre'"); $u->execute([$c['id'], $cod]);
    if (!$u->rowCount()) return 'codigo_usado';
    if ($a['plan'] === 'siempre') db()->prepare('UPDATE lector_clientes SET hasta=? WHERE id=?')->execute([LECTOR_SIEMPRE, $c['id']]);
    elseif ($a['plan'] === 'mes') {
        db()->prepare('UPDATE lector_pagos SET cliente_id=? WHERE code=?')->execute([$c['id'], substr((string)$a['orden'], 1)]);
        db()->prepare('UPDATE lector_clientes SET hasta=GREATEST(COALESCE(hasta, NOW()), NOW() + INTERVAL 3 DAY) WHERE id=?')->execute([$c['id']]);   // y ahora la fecha real, según el pago
        try { if ($p = lector_pago(substr((string)$a['orden'], 1))) lector_revisar($p); } catch (Throwable $e) { error_log('lector canje: ' . $e->getMessage()); }
    } else db()->prepare('UPDATE lector_clientes SET hasta=IF(hasta >= ?, hasta, DATE_ADD(GREATEST(NOW(), COALESCE(hasta, NOW())), INTERVAL ' . (lector_meses((string)$a['plan']) ?: 12) . ' MONTH)) WHERE id=?')->execute(['2090-01-01', $c['id']]);
    return '';
}
/** Si se devuelve el dinero, el código deja de servir y se quita lo que había sumado. */
function lector_acc_anular(string $campo, string $v): void {
    if (!lector_ready()) return;
    $st = db()->prepare('SELECT * FROM lector_accesos WHERE ' . ($campo === 'orden' ? 'orden' : 'codigo') . '=?'); $st->execute([$v]); $a = $st->fetch(); if (!$a) return;
    $u = db()->prepare("UPDATE lector_accesos SET estado='anulado' WHERE codigo=? AND estado<>'anulado'"); $u->execute([$a['codigo']]); if (!$u->rowCount() || $a['estado'] !== 'usado') return;
    if ($a['plan'] === 'siempre') db()->prepare('UPDATE lector_clientes SET hasta=NOW() WHERE id=? AND hasta >= ?')->execute([$a['cliente_id'], '2090-01-01']);
    elseif ($m = lector_meses((string)$a['plan'])) db()->prepare('UPDATE lector_clientes SET hasta=DATE_SUB(hasta, INTERVAL ' . $m . ' MONTH) WHERE id=? AND hasta < ?')->execute([$a['cliente_id'], '2090-01-01']);
}

/* ---------- La app como producto de la tienda ---------- */
function lector_producto(?array $l = null): ?array { $p = find_product($l ?? tienda_products(), LECTOR_SLUG); return $p && $p['visible'] && $p['images'] && product_for_sale($p) ? $p : null; }
/** La app con el precio especial de cuando se suma a otra compra ('antes' = el precio sola) */
function lector_junto(array $p): array {
    $j = (float)setting('lector_junto', '0');
    if ($p['id'] !== LECTOR_SLUG || $j <= 0 || $j >= (float)$p['price']) return $p;
    return ['antes_app' => (float)$p['price'], 'price' => $j] + $p;
}
function lector_pk(): int { static $k = null; if ($k === null) { $st = db()->prepare('SELECT id FROM products WHERE slug=?'); $st->execute([LECTOR_SLUG]); $k = (int)$st->fetchColumn(); } return $k; }
/** [¿el pedido trae la app?, ¿es lo único?] */
function lector_en_pedido(array $o): array {
    $ids = array_map('intval', array_column(order_junta($o), 'id')) ?: [(int)$o['product_id']]; $k = lector_pk();
    return [$k > 0 && in_array($k, $ids, true), $ids === [$k]];
}
/** Código del pedido pagado que trae la app ('' si no la trae). Se crea una sola vez. */
function lector_acc_pedido(array $o): string {
    if ($o['status'] !== 'paid' || !lector_en_pedido($o)[0] || !lector_ready()) return '';
    return lector_acc_nuevo('tienda', lector_plan_pedido($o), 'T' . $o['code'], (string)$o['buyer_email'], false);
}
/** Suscripciones pagadas por gente que cerró la página antes de volver: se revisan solas. */
function lector_pendientes(): void {
    if (time() - (int)setting('lector_pend', '0') < 60) return; setting_set('lector_pend', (string)time());
    foreach (db()->query("SELECT * FROM lector_pagos WHERE cliente_id=0 AND estado='pending' AND ref<>'' AND created_at BETWEEN (NOW() - INTERVAL 2 DAY) AND (NOW() - INTERVAL 2 MINUTE) ORDER BY id DESC LIMIT 3")->fetchAll() as $p) { try { lector_revisar($p); } catch (Throwable $e) { error_log('lector pend: ' . $e->getMessage()); } }
}
