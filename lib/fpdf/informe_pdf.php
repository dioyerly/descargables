<?php
declare(strict_types=1);
require_once __DIR__ . '/fpdf.php';

/** El mismo informe, en PDF A4 con gráficos simples */
final class InformePDF extends FPDF {
    private const V = [75, 58, 140], N = [224, 113, 79], T = [32, 26, 43], G = [93, 85, 112], L = [228, 222, 238];
    private function u(string $s): string { $s = str_replace(['≥', '→', '−', ' ↗', ' ↓', '↗', '↓'], ['>=', '>', '-', '', '', '', ''], $s); return (string)@iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s); }
    private function col(array $c, string $q = 'T'): void { ['T' => fn() => $this->SetTextColor(...$c), 'F' => fn() => $this->SetFillColor(...$c), 'D' => fn() => $this->SetDrawColor(...$c)][$q](); }
    private function v($x, bool $p = false): string { if ($x === null) return '-'; if ($p) return number_format((float)$x * 100, 0, ',', '.') . ' %'; if (is_int($x)) return number_format($x, 0, ',', '.'); if (is_float($x)) return number_format($x, fmod($x, 1.0) == 0.0 ? 0 : 1, ',', '.'); return (string)$x; }
    public function Footer(): void { $this->SetY(-11); $this->SetFont('Helvetica', '', 8); $this->col(self::G); $this->Cell(0, 5, $this->u('Informe de la tienda EstrategIA · página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R'); }
    private function cabe(float $h): void { if ($this->GetY() + $h > $this->GetPageHeight() - 15) $this->AddPage($this->CurOrientation); }
    private function h2(string $t, string $n = '', float $junto = 30): void { $this->cabe($junto); $this->Ln(4); $this->SetFont('Helvetica', 'B', 14); $this->col(self::V); $this->MultiCell(0, 7, $this->u($t)); if ($n !== '') { $this->SetFont('Helvetica', '', 9); $this->col(self::G); $this->MultiCell(0, 4.6, $this->u($n)); } $this->Ln(1.5); }
    private function lineas(string $t, float $w): array {
        $out = []; foreach (explode("\n", $t) as $p) { $l = ''; foreach (explode(' ', $p) as $x) { while ($this->GetStringWidth($x) > $w) { $i = strlen($x); while ($i > 1 && $this->GetStringWidth(substr($x, 0, $i)) > $w) $i--; if ($l !== '') { $out[] = $l; $l = ''; } $out[] = substr($x, 0, $i); $x = substr($x, $i); } $q = $l === '' ? $x : "$l $x"; if ($this->GetStringWidth($q) > $w) { $out[] = $l; $l = $x; } else $l = $q; } $out[] = $l; } return $out;
    }
    /** Tabla con texto que baja de renglón. $cols: índices a mostrar => ancho relativo */
    private function tabla(array $t, array $cols, int $max = 0): void {
        $W = $this->GetPageWidth() - $this->lMargin - $this->rMargin; $s = array_sum($cols); $w = array_map(fn($x) => $x / $s * $W, $cols); $lh = 4.2;
        $cab = function () use ($t, $w, $lh): void { $this->SetFont('Helvetica', 'B', 8); $h = 0; $c = []; foreach ($w as $i => $a) { $c[$i] = $this->lineas($this->u($t['cols'][$i]), $a - 3); $h = max($h, count($c[$i])); } $h = $h * $lh + 2.4; $this->cabe($h + 8); $x = $this->lMargin; $y = $this->GetY(); $this->col(self::V, 'F'); $this->Rect($x, $y, array_sum($w), $h, 'F'); $this->SetTextColor(255, 255, 255); foreach ($w as $i => $a) { foreach ($c[$i] as $k => $l) { $this->SetXY($x + 1.5, $y + 1.2 + $k * $lh); $this->Cell($a - 3, $lh, $l); } $x += $a; } $this->SetXY($this->lMargin, $y + $h); };
        $f = $t['filas']; if (!$f) { $this->SetFont('Helvetica', '', 9.5); $this->col(self::G); $this->MultiCell(0, 5, $this->u('Todavía no hay datos en este período.')); return; }
        $tot = count($f); if ($max && $tot > $max) $f = array_slice($f, 0, $max);
        $cab();
        foreach ($f as $r) {
            $this->SetFont('Helvetica', '', 8.5); $c = []; $n = 1; foreach ($w as $i => $a) { $c[$i] = $this->lineas($this->u($this->v($r[$i] ?? null, ($t['fmt'][$i + 1] ?? '') === '%')), $a - 3); $n = max($n, count($c[$i])); }
            $h = $n * $lh + 2.2; if ($this->GetY() + $h > $this->GetPageHeight() - 15) { $this->AddPage($this->CurOrientation); $cab(); $this->SetFont('Helvetica', '', 8.5); }
            $x = $this->lMargin; $y = $this->GetY(); $this->col(self::T);
            foreach ($w as $i => $a) { foreach ($c[$i] as $k => $l) { $this->SetXY($x + 1.5, $y + 1.1 + $k * $lh); $this->Cell($a - 3, $lh, $l); } $x += $a; }
            $this->col(self::L, 'D'); $this->SetLineWidth(.2); $this->Line($this->lMargin, $y + $h, $this->lMargin + array_sum($w), $y + $h); $this->SetXY($this->lMargin, $y + $h);
        }
        if ($max && $tot > $max) { $this->Ln(1); $this->SetFont('Helvetica', '', 8.5); $this->col(self::G); $this->MultiCell(0, 4.5, $this->u("Se muestran $max de $tot. La lista completa está en el Excel.")); }
    }
    private function barras(array $d, array $et, float $H = 42): void {
        $this->cabe($H + 10); $x0 = $this->lMargin + 8; $W = $this->GetPageWidth() - $this->rMargin - $x0; $y0 = $this->GetY() + 3; $m = max(1, ...array_values($d)); $n = max(1, count($d)); $b = $W / $n;
        $this->SetFont('Helvetica', '', 7.5); $this->col(self::G); $this->col(self::L, 'D');
        foreach ([1, .5, 0] as $q) { $y = $y0 + $H * (1 - $q); $this->Line($x0, $y, $x0 + $W, $y); if ($q * $m >= 1 || $q == 0) { $this->SetXY($this->lMargin - 2, $y - 2); $this->Cell(9, 4, (string)round($m * $q), 0, 0, 'R'); } }
        $this->col(self::V, 'F'); $i = 0; $paso = max(1, (int)ceil($n / 24));
        foreach ($d as $k => $v) { if ($v) $this->Rect($x0 + $i * $b + $b * .14, $y0 + $H * (1 - $v / $m), $b * .72, $H * $v / $m, 'F'); if ($i % $paso === 0) { $this->SetXY($x0 + $i * $b - 4, $y0 + $H + 1); $this->Cell($b + 8, 4, $this->u($et[$i] ?? (string)$k), 0, 0, 'C'); } $i++; }
        $this->SetXY($this->lMargin, $y0 + $H + 7);
    }
    public function armar(array $D): string {
        $T = $D['tablas']; $k = $D['k']; $this->SetTitle('Informe de la tienda', true); $this->AliasNbPages(); $this->SetMargins(15, 14, 15); $this->SetAutoPageBreak(true, 14); $this->AddPage();
        $this->SetFont('Helvetica', 'B', 22); $this->col(self::V); $this->Cell(0, 11, 'Informe de la tienda', 0, 1);
        $this->SetFont('Helvetica', '', 10); $this->col(self::G); $this->MultiCell(0, 5, $this->u('Del ' . date('d/m/Y', strtotime($D['desde'])) . ' al ' . date('d/m/Y', strtotime($D['hasta'])) . '. Generado el ' . $D['hoy'] . '. No incluye mails ni datos personales.')); $this->Ln(3);
        $kp = [['Visitas de personas', $k['n']], ['Se fueron del inicio sin tocar nada', $k['ini'] ? round($k['reb'] / $k['ini'] * 100) . ' %' : '-'], ['Vieron un producto', $k['visto']], ['Abrieron un detalle', $k['det']], ['Ventas pagadas', $D['ventas']]]; $w = 180 / 5; $y = $this->GetY();
        foreach ($kp as $i => [$l, $v]) { $x = 15 + $i * $w; $this->SetFillColor(243, 240, 250); $this->Rect($x, $y, $w - 2.5, 25, 'F'); $this->SetXY($x + 2, $y + 2.5); $this->SetFont('Helvetica', 'B', 17); $this->col(self::V); $this->Cell($w - 6, 8, $this->u(is_int($v) ? $this->v($v) : $v)); $this->SetXY($x + 2, $y + 12); $this->SetFont('Helvetica', '', 8.5); $this->col(self::T); $this->MultiCell($w - 6, 4, $this->u($l), 0, 'L'); }
        $this->SetXY(15, $y + 28); $this->SetFont('Helvetica', '', 9); $this->col(self::G); $this->MultiCell(0, 4.6, $this->u("Aparte hay {$D['dud']} visitas dudosas, posibles robots, sobre {$D['total']} registradas. No están sumadas acá."));
        foreach ($D['pedido'] as $t => $l) { $this->h2($t, '', 24); $this->SetFont('Helvetica', '', 10); $this->col(self::T); foreach ($l as $q) { $this->MultiCell(0, 5, $this->u($q), 0, 'L'); $this->Ln(1); } }
        $this->AddPage(); $a = $T['Llama la atención']; $this->h2('Lo que llama la atención', $a['nota']); $this->tabla($a, [0 => 19, 1 => 37, 2 => 41, 3 => 48]);
        $this->h2('Dónde se pierde la gente', 'Cuántas visitas llegan a cada paso.', 60); $m = max(1, $D['paso'][0][1]);
        foreach ($D['paso'] as [$l, $v]) { $y = $this->GetY(); $this->SetFont('Helvetica', '', 9.5); $this->col(self::T); $this->Cell(50, 7, $this->u($l)); $this->col(self::L, 'F'); $this->Rect(66, $y + 1.2, 95, 4.6, 'F'); $this->col(self::V, 'F'); if ($v) $this->Rect(66, $y + 1.2, min(95, 95 * $v / $m), 4.6, 'F'); $this->SetX(164); $this->Cell(31, 7, $this->u($this->v($v) . ' (' . round($v / $m * 100) . ' %)'), 0, 1, 'R'); }
        $this->h2('Resumen', $T['Resumen']['nota']); $this->tabla($T['Resumen'], [0 => 42, 1 => 17, 2 => 18, 3 => 14, 4 => 62]);
        $this->h2('Visitas por día', 'Sin posibles robots.', 68); $this->barras($D['dias'], array_map(fn($x) => date('d/m', strtotime((string)$x)), array_keys($D['dias'])));
        $this->h2('Visitas por hora', $T['Por hora']['nota'], 70); $this->barras($D['horas'], array_map(fn($h) => $h . 'h', range(0, 23)));
        $this->h2('Día y hora', 'Más oscuro es más gente. Hora de Argentina.', 82); $mx = max(1, ...array_map('max', array_values($D['mapa']))); $c = 6.4; $y = $this->GetY();
        $this->SetFont('Helvetica', '', 7.5); $this->col(self::G); for ($h = 0; $h < 24; $h++) { $this->SetXY(38 + $h * $c, $y); $this->Cell($c, 4, (string)$h, 0, 0, 'C'); } $y += 5;
        foreach ($D['mapa'] as $n => $r) { $this->SetXY(15, $y); $this->col(self::T); $this->Cell(22, $c, $this->u($n)); foreach ($r as $h => $v) { $q = $v / $mx; $this->SetFillColor((int)(247 - 172 * $q), (int)(245 - 187 * $q), (int)(252 - 112 * $q)); $this->Rect(38 + $h * $c, $y, $c - .5, $c - .5, 'F'); if ($v) { $this->SetTextColor(...($q > .45 ? [255, 255, 255] : self::T)); $this->SetXY(38 + $h * $c, $y + .5); $this->Cell($c - .5, $c - 1.5, (string)$v, 0, 0, 'C'); } } $y += $c; }
        $this->SetXY(15, $y + 3);
        $this->h2('Por día de la semana', $T['Por día de la semana']['nota']); $this->tabla($T['Por día de la semana'], [0 => 20, 1 => 15, 2 => 18, 3 => 20, 4 => 20, 5 => 20, 6 => 22]);
        $g = [0 => 38, 1 => 14, 3 => 22, 4 => 15, 5 => 18, 7 => 18, 8 => 18, 9 => 19, 10 => 18];
        foreach (['De dónde vienen' => 0, 'Celular o computadora' => 0, 'Por dónde entran' => 20] as $n => $x) { $this->h2($n, $T[$n]['nota']); $this->tabla($T[$n], $g, $x); }
        $this->h2('Productos', $T['Productos']['nota']); $this->tabla($T['Productos'], [0 => 50, 1 => 16, 2 => 13, 3 => 17, 4 => 15, 5 => 15, 6 => 18, 7 => 14], 40);
        $this->h2('Qué tocan', $T['Qué tocan']['nota']); $this->tabla($T['Qué tocan'], [0 => 90, 1 => 18, 2 => 24, 3 => 24], 40);
        $this->h2('Qué puede molestar', $T['Qué puede molestar']['nota']); $this->tabla($T['Qué puede molestar'], [0 => 110, 1 => 20, 2 => 28], 30);
        $this->h2('Pedidos', $T['Pedidos']['nota']); $this->tabla($T['Pedidos'], [0 => 26, 1 => 54, 2 => 17, 3 => 17, 4 => 27, 5 => 21, 6 => 28], 60);
        $this->h2('Catálogo publicado', $T['Catálogo']['nota']); $this->tabla($T['Catálogo'], [0 => 54, 1 => 22, 2 => 30, 3 => 17, 4 => 18, 6 => 12, 8 => 21]);
        $this->h2('Visita por visita', 'Las últimas, con lo que hicieron en orden.'); $this->tabla($T['Visita por visita'], [0 => 30, 2 => 24, 3 => 30, 4 => 19, 5 => 14, 6 => 80], 80);
        $this->AddPage('L'); $this->h2('Plan para completar', 'Copiá acá lo que proponga la IA, de lo más importante a lo menos.'); $this->tabla($T['Plan'], [0 => 16, 1 => 36, 2 => 36, 3 => 46, 4 => 28, 5 => 17, 6 => 17, 7 => 36, 8 => 28]);
        return (string)$this->Output('S');
    }
}
