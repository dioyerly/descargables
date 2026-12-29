<?php
declare(strict_types=1);
// Envío manual desde el panel (ventas de Mercado Libre u otro lugar): crea un pedido con enlace privado y manda el mail.
// Usa la misma tabla de pedidos y la misma página de descarga que una compra. method='ml' y monto 0: no suma en las ventas de la tienda.

/** Saca el email de lo que se pegue («mi mail es ana@gmail.com, gracias»). '' = no hay uno solo y válido. */
function envio_email(string $txt): string {
    preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9\-]+(?:\.[A-Z0-9\-]+)+/i', $txt, $m);
    $l = array_values(array_unique(array_map('mb_strtolower', $m[0])));
    return count($l) === 1 && mb_strlen($l[0]) <= 190 && filter_var($l[0], FILTER_VALIDATE_EMAIL) ? $l[0] : '';
}

/** ¿Tiene algo para entregar? (al menos un archivo que exista en el servidor, o un link de descarga) */
function envio_listo(array $p): bool {
    if (safe_url((string)$p['ext_url']) !== '') return true;
    if (!$p['files']) return false;
    foreach ($p['files'] as $f) if (!is_file(PRIVATE_DIR . '/' . basename((string)$f['stored']))) return false;
    return true;
}

/** Crea el pedido entregado. $items: productos, con 'modelo' si tienen colores. */
function envio_crear(array $items, string $email, int $dias): array {
    orders_junta_ready();
    $dias = max(1, min(365, $dias)); $code = bin2hex(random_bytes(16));
    $junta = count($items) > 1 || !empty($items[0]['modelo'])
        ? json_encode(array_map(fn($x) => ['id' => (int)$x['pk'], 't' => titulo_plano($x), 'v' => (string)($x['modelo'] ?? ''), 'm' => 0], $items), JSON_UNESCAPED_UNICODE) : null;
    db()->prepare("INSERT INTO orders (code, product_id, product_title, amount, currency, buyer_email, status, token, expires_at, method, paid_at, junta)
        VALUES (?, ?, ?, 0, 'ARS', ?, 'paid', ?, DATE_ADD(NOW(), INTERVAL $dias DAY), 'ml', NOW(), ?)")
        ->execute([$code, (int)$items[0]['pk'], mb_substr(implode(' + ', array_map('titulo_compra', $items)), 0, 160), $email, bin2hex(random_bytes(24)), $junta]);
    return order_by_code($code) ?? throw new RuntimeException('No se pudo guardar el envío.');
}

/** Manda el mail con el botón de descarga. true = el servidor lo aceptó. */
function envio_mail(array $o): bool {
    if (empty($o['token'])) return false;
    $from = (string)cfg('mail_from', 'no-responder@' . ($_SERVER['HTTP_HOST'] ?? 'localhost')); $b = biz();
    $cod = lector_acc_pedido($o); if ($cod !== '' && lector_en_pedido($o)[1]) return lector_acc_mail($cod, (string)$o['buyer_email'], lector_plan_pedido($o));
    $link = download_link($o); $hasta = date('d/m/Y', (int)strtotime((string)$o['expires_at']));
    $l = array_map(fn($x) => $x['t'] . (!empty($x['v']) ? ' (' . $x['v'] . ')' : ''), order_junta($o)) ?: [(string)$o['product_title']];
    $txt = "¡Gracias por tu compra!\r\n\r\nYa podés descargar:\r\n- " . implode("\r\n- ", $l) . "\r\n\r\nDescargalo acá:\r\n$link\r\n\r\n" . ($cod !== '' ? "TU CÓDIGO PARA EL LECTOR YOYI'R: $cod\r\nEntrá acá, creá tu cuenta y subí tus agendas:\r\n" . lector_link($cod) . "\r\n\r\n" : '') . "Primero descargá la guía «Empezá por acá», que está arriba de todo en esa página: te explica cómo abrir, escribir e imprimir. Después descargá tus archivos.\r\n\r\nEl enlace funciona hasta el $hasta. Guardá los archivos en tu teléfono, tablet o computadora.\r\nEs un producto digital: no se envía nada impreso.\r\n\r\n¿Algún problema con la descarga? Respondé este mail.\r\n\r\n{$b['name']}";
    $li = implode('', array_map(fn($t) => '<p style="margin:0 0 6px;font-size:18px;font-weight:bold">' . h($t) . '</p>', $l));
    $html = '<!doctype html><html lang="es"><body style="margin:0;background:#f3efe7;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;color:#1c1a17"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center"><table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:520px;background:#ffffff;border-radius:16px"><tr><td style="padding:32px 28px;font-size:16px;line-height:1.5">'
        . '<h1 style="margin:0 0 16px;font-size:26px;line-height:1.2">¡Gracias por tu compra!</h1><p style="margin:0 0 10px">Ya podés descargar:</p>' . $li
        . '<p style="margin:24px 0"><a href="' . h($link) . '" style="display:inline-block;background:#6a4fc4;color:#ffffff;text-decoration:none;font-weight:bold;font-size:17px;padding:15px 30px;border-radius:99px">Descargar</a></p>'
        . ($cod !== '' ? '<div style="margin:0 0 18px;background:#efeaf9;border-radius:14px;padding:18px 16px;text-align:center"><p style="margin:0 0 6px">Tu código para el <b>Lector YOYI\'R</b>:</p><p style="margin:0 0 14px;font-size:24px;font-weight:bold;letter-spacing:2px">' . $cod . '</p><a href="' . h(lector_link($cod)) . '" style="display:inline-block;background:#1c1a17;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:99px">Entrar al Lector</a><p style="margin:12px 0 0;font-size:14px">Sirve una sola vez y para una sola persona.</p></div>' : '')
        . '<p style="margin:0 0 18px;background:#fff1bf;border-radius:12px;padding:14px 16px"><b>Primero descargá la guía «Empezá por acá».</b> Está arriba de todo en esa página y te explica cómo abrir, escribir e imprimir lo que compraste. Después descargá tus archivos.</p>'
        . '<p style="margin:0 0 12px">El enlace funciona hasta el <b>' . $hasta . '</b>. Guardá los archivos en tu teléfono, tablet o computadora.</p><p style="margin:0 0 12px">Es un producto digital: no se envía nada impreso.</p><p style="margin:0 0 20px">¿Algún problema con la descarga? Respondé este mail.</p>'
        . '<p style="margin:0;font-size:13px;color:#6c665c">Si el botón no abre, copiá este enlace:<br><a href="' . h($link) . '" style="color:#6a4fc4;word-break:break-all">' . h($link) . '</a></p><p style="margin:20px 0 0;font-weight:bold">' . h($b['name']) . '</p></td></tr></table></td></tr></table></body></html>';
    $sep = 'eia' . bin2hex(random_bytes(12));
    $parte = fn(string $t, string $c): string => "--$sep\r\nContent-Type: $t; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($c));
    $asunto = 'Tu descarga: ' . (count($l) > 1 ? count($l) . ' productos' : $l[0]);
    return @mail((string)$o['buyer_email'], mb_encode_mimeheader($asunto, 'UTF-8', 'B', "\r\n"), $parte('text/plain', $txt) . $parte('text/html', $html) . "--$sep--\r\n",
        "From: {$b['name']} <$from>\r\nReply-To: {$b['email']}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$sep\"");
}

/** Cuántas veces se envió cada producto en los últimos 90 días: [id => n]. Para mostrar primero los de siempre. */
function envios_frecuentes(): array {
    orders_junta_ready(); $r = [];
    foreach (db()->query("SELECT product_id, junta FROM orders WHERE method='ml' AND created_at > (NOW() - INTERVAL 90 DAY)")->fetchAll() as $o)
        foreach (array_column(order_junta($o), 'id') ?: [$o['product_id']] as $id) $r[(int)$id] = ($r[(int)$id] ?? 0) + 1;
    return $r;
}
