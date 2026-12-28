<?php
// lib/statement_pdf.php — Dibuja el estado de cuenta con FPDF a partir de statement_data() (lib/statements.php).
// Movido desde ajax/generate_statement.php (E5): mismas posiciones, colores y textos.

require_once __DIR__ . '/../third_party/fpdf/fpdf.php';
require_once __DIR__ . '/statements.php';

function statement_enc($str) {
    return iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', (string)$str);
}
function statement_amt($n) {
    return number_format((float)$n, 2, '.', ',');
}
function statement_date($d) {
    if (!$d) return '';
    [$y, $m, $day] = explode('-', $d);
    return STATEMENT_MONTHS[(int)$m] . ' ' . ltrim($day, '0') . ', ' . $y;
}
function statement_date_short($d) {
    if (!$d) return '';
    [$y, $m, $day] = explode('-', $d);
    return sprintf('%02d/%02d/%04d', (int)$day, (int)$m, (int)$y);
}

// ═══════════════════════════════════════════════════════════════
// CLASE PDF PERSONALIZADA
// ═══════════════════════════════════════════════════════════════
class BankStatement extends FPDF {

    public $acctName  = '';
    public $period    = '';
    public $pageNum   = 0;

    function Header() {
        $this->pageNum++;

        // ── Barra superior azul ──
        $this->SetFillColor(30, 41, 59);
        $this->Rect(0, 0, 210, 22, 'F');

        // Logo / nombre del sistema
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 13);
        $this->SetXY(14, 6);
        $this->Cell(100, 8, statement_enc('CFlow'), 0, 0, 'L');

        // Título del documento
        $this->SetFont('Helvetica', '', 9);
        $this->SetXY(14, 14);
        $this->Cell(100, 5, statement_enc('ESTADO DE CUENTA'), 0, 0, 'L');

        // Página
        $this->SetXY(130, 9);
        $this->Cell(66, 5, statement_enc('Pag. ' . $this->pageNum), 0, 0, 'R');

        $this->SetTextColor(0, 0, 0);
        $this->SetY(28);
    }

    function Footer() {
        $this->SetY(-13);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(150, 150, 150);
        $this->Cell(0, 5, statement_enc('Documento generado el ' . date('d/m/Y H:i') . '  —  Solo para uso informativo'), 0, 0, 'C');
    }

    function HRule($y = null, $r = 203, $g = 213, $b = 225) {
        $y = $y ?? $this->GetY();
        $this->SetDrawColor($r, $g, $b);
        $this->SetLineWidth(0.2);
        $this->Line(14, $y, 196, $y);
    }

    function BorderCell($w, $h, $txt, $align = 'L', $fill = false) {
        $x = $this->GetX();
        $y = $this->GetY();
        if ($fill) {
            $this->SetFillColor(248, 250, 252);
            $this->Rect($x, $y, $w, $h, 'F');
        }
        $this->SetDrawColor(226, 232, 240);
        $this->SetLineWidth(0.2);
        $this->Line($x, $y + $h, $x + $w, $y + $h);
        $this->SetXY($x, $y);
        $this->Cell($w, $h, $txt, 0, 0, $align);
        $this->SetXY($x + $w, $y);
    }

    function RoundedRect($x, $y, $w, $h, $r, $style = '') {
        $op = match($style) { 'F' => 'f', 'FD', 'DF' => 'B', default => 'S' };
        $k = $this->k; $hp = $this->h;
        $this->_out(sprintf('%.2F %.2F m', ($x+$r)*$k, ($hp-$y)*$k));
        $this->_out(sprintf('%.2F %.2F l', ($x+$w-$r)*$k, ($hp-$y)*$k));
        $this->_Arc($x+$w-$r,$y, $x+$w,$y+$r, $x+$w,$y);
        $this->_out(sprintf('%.2F %.2F l', ($x+$w)*$k, ($hp-($y+$h-$r))*$k));
        $this->_Arc($x+$w,$y+$h-$r, $x+$w-$r,$y+$h, $x+$w-$r,$y+$h);
        $this->_out(sprintf('%.2F %.2F l', ($x+$r)*$k, ($hp-($y+$h))*$k));
        $this->_Arc($x+$r,$y+$h, $x,$y+$h-$r, $x,$y+$h-$r);
        $this->_out(sprintf('%.2F %.2F l', $x*$k, ($hp-($y+$r))*$k));
        $this->_Arc($x,$y+$r, $x+$r,$y, $x+$r,$y);
        $this->_out($op);
    }

    function _Arc($x1,$y1,$x2,$y2,$x3,$y3) {
        $h = $this->h;
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c',
            $x1*$this->k, ($h-$y1)*$this->k,
            $x2*$this->k, ($h-$y2)*$this->k,
            $x3*$this->k, ($h-$y3)*$this->k));
    }
}

/** Construye el PDF (aún sin enviar): $pdf->Output('I', $data['filename']) lo manda al navegador. */
function statement_pdf(array $d): BankStatement
{
    $account   = $d['account'];
    $sym       = $d['symbol'];
    $monthName = $d['month_name'];
    $year      = $d['year'];
    $typeName  = $d['type_name'];
    $dateFrom  = $d['date_from'];
    $dateTo    = $d['date_to'];

    // ═══════════════════════════════════════════════════════════════
    // CASO A: PERÍODO ANTERIOR A LA CREACIÓN DE LA CUENTA
    // ═══════════════════════════════════════════════════════════════
    if ($d['before_creation']) {

        $pdf = new BankStatement('P', 'mm', 'A4');
        $pdf->acctName = $account['name'];
        $pdf->period   = $monthName . ' ' . $year;
        $pdf->SetMargins(14, 28, 14);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->AddPage();

        // Info de cuenta
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetTextColor(30, 41, 59);
        $pdf->Cell(0, 7, statement_enc($account['name']), 0, 1, 'L');
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(95, 5, statement_enc('Tipo de cuenta: ' . $typeName), 0, 0, 'L');
        $pdf->Cell(95, 5, statement_enc('Moneda: ' . $account['currency_name'] . ' (' . $sym . ')'), 0, 1, 'R');
        $pdf->Cell(95, 5, statement_enc('Período solicitado: ' . $monthName . ' ' . $year), 0, 1, 'L');
        $pdf->Ln(4);
        $pdf->HRule();
        $pdf->Ln(30);

        // Ícono / mensaje central
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell(0, 10, statement_enc('Sin datos para este período'), 0, 1, 'C');
        $pdf->Ln(4);

        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->MultiCell(0, 6,
            statement_enc('La cuenta "' . $account['name'] . '" fue creada el ' .
                statement_date($d['created']) . '.' . "\n" .
                'No existen movimientos ni registros anteriores a esa fecha.'),
            0, 'C'
        );

        return $pdf;
    }

    // ═══════════════════════════════════════════════════════════════
    // CASO B: PERÍODO VÁLIDO — CONSTRUIR PDF
    // ═══════════════════════════════════════════════════════════════
    $openingBalance = $d['opening'];
    $totalCredits   = $d['total_credits'];
    $totalDebits    = $d['total_debits'];
    $closingBalance = $d['closing'];
    $txProcessed    = $d['rows'];
    $dailyBalances  = $d['daily'];

    $pdf = new BankStatement('P', 'mm', 'A4');
    $pdf->acctName = $account['name'];
    $pdf->period   = $monthName . ' ' . $year;
    $pdf->SetMargins(14, 28, 14);
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->AddPage();

    // ── Info de cuenta ────────────────────────────────────────────
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell(0, 7, statement_enc($account['name']), 0, 1, 'L');

    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(95, 5, statement_enc('Tipo de cuenta: ' . $typeName), 0, 0, 'L');
    $pdf->Cell(95, 5, statement_enc('Moneda: ' . $account['currency_name'] . ' (' . $sym . ')'), 0, 1, 'R');
    $pdf->Cell(95, 5, statement_enc('Período: ' . $monthName . ' ' . $year), 0, 0, 'L');
    $pdf->Cell(95, 5, statement_enc('Del ' . statement_date($dateFrom) . ' al ' . statement_date($dateTo)), 0, 1, 'R');

    // Si es el mes de apertura, indicarlo
    if ($d['opening_month']) {
        $pdf->Ln(1);
        $pdf->SetFont('Helvetica', 'I', 8);
        $pdf->SetTextColor(99, 102, 241);
        $pdf->Cell(0, 5, statement_enc('Mes de apertura de la cuenta — el balance inicial refleja el saldo registrado al crearla'), 0, 1, 'L');
    }

    $pdf->Ln(3);
    $pdf->HRule();
    $pdf->Ln(5);

    // ── RESUMEN ───────────────────────────────────────────────────
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 5, statement_enc('RESUMEN DEL PERÍODO'), 0, 1, 'L');
    $pdf->Ln(2);

    // 4 cajas de resumen
    $boxW = 43;
    $boxH = 20;
    $boxGap = 2;
    $startX = 14;
    $y0 = $pdf->GetY();

    $summaryData = [
        ['Balance Inicial',  $sym . ' ' . statement_amt($openingBalance),  [241,245,249], [30,41,59]],
        ['Total Créditos',   $sym . ' ' . statement_amt($totalCredits),    [240,253,244], [22,101,52]],
        ['Total Débitos',    $sym . ' ' . statement_amt($totalDebits),     [255,241,242], [153,27,27]],
        ['Balance Final',    $sym . ' ' . statement_amt($closingBalance),  [239,246,255], [30,64,175]],
    ];

    foreach ($summaryData as $i => [$label, $value, $bg, $valColor]) {
        $bx = $startX + $i * ($boxW + $boxGap);

        $pdf->SetFillColor($bg[0], $bg[1], $bg[2]);
        $pdf->RoundedRect($bx, $y0, $boxW, $boxH, 2, 'F');

        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->SetXY($bx + 3, $y0 + 3);
        $pdf->Cell($boxW - 6, 4, statement_enc(strtoupper($label)), 0, 1, 'L');

        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor($valColor[0], $valColor[1], $valColor[2]);
        $pdf->SetXY($bx + 3, $y0 + 9);
        $pdf->Cell($boxW - 6, 6, statement_enc($value), 0, 1, 'L');
    }

    $pdf->SetY($y0 + $boxH + 6);

    // ── CABECERA DE TABLA ─────────────────────────────────────────
    // Anchos: Fecha=28 | Descripción=82 | Crédito=24 | Débito=24 | Balance=24
    $cW = [28, 82, 24, 24, 24];

    $pdf->SetFont('Helvetica', '', 7.5);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->SetFillColor(248, 250, 252);
    $y1 = $pdf->GetY();
    $pdf->Rect(14, $y1, 182, 7, 'F');
    $pdf->SetXY(14, $y1 + 1);

    $headers = ['FECHA', 'DESCRIPCI' . chr(211) . 'N', 'CR' . chr(201) . 'DITO', 'D' . chr(201) . 'BITO', 'BALANCE'];
    $aligns  = ['L', 'L', 'R', 'R', 'R'];
    foreach ($headers as $idx => $hdr) {
        $pdf->Cell($cW[$idx], 5, $hdr, 0, 0, $aligns[$idx]);
    }
    $pdf->Ln(7);
    $pdf->HRule();
    $pdf->Ln(0.5);

    // ── FILA DE BALANCE INICIAL ───────────────────────────────────
    $pdf->SetFont('Helvetica', 'I', 8);
    $yRow = $pdf->GetY();
    $pdf->SetFillColor(241, 245, 249);
    $pdf->Rect(14, $yRow, 182, 7, 'F');
    $pdf->SetXY(14, $yRow);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell($cW[0], 7, statement_enc(statement_date($dateFrom)), 0, 0, 'L');
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell($cW[1], 7, statement_enc('Balance Inicial del Período'), 0, 0, 'L');
    $pdf->Cell($cW[2], 7, '', 0, 0, 'R');
    $pdf->Cell($cW[3], 7, '', 0, 0, 'R');
    $pdf->SetFont('Helvetica', 'BI', 8);
    $pdf->SetTextColor(30, 64, 175);
    $pdf->Cell($cW[4], 7, statement_enc(statement_amt($openingBalance)), 0, 0, 'R');
    $pdf->SetDrawColor(226, 232, 240);
    $pdf->SetLineWidth(0.15);
    $pdf->Line(14, $yRow + 7, 196, $yRow + 7);
    $pdf->Ln(7);

    // ── FILAS DE TRANSACCIONES ────────────────────────────────────
    $pdf->SetFont('Helvetica', '', 8.5);
    $rowH   = 7;
    $altRow = false;

    if (empty($txProcessed)) {
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', 'I', 9);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell(0, 10, statement_enc('No hay transacciones registradas en este período.'), 0, 1, 'C');
    } else {
        foreach ($txProcessed as $tx) {
            if ($pdf->GetY() > 265) {
                $pdf->AddPage();
                // Repetir cabecera de tabla
                $pdf->SetFont('Helvetica', '', 7.5);
                $pdf->SetTextColor(100, 116, 139);
                $yH = $pdf->GetY();
                $pdf->SetFillColor(248, 250, 252);
                $pdf->Rect(14, $yH, 182, 7, 'F');
                $pdf->SetXY(14, $yH + 1);
                foreach ($headers as $idx => $hdr) {
                    $pdf->Cell($cW[$idx], 5, $hdr, 0, 0, $aligns[$idx]);
                }
                $pdf->Ln(7);
                $pdf->HRule();
                $pdf->Ln(0.5);
                $pdf->SetFont('Helvetica', '', 8.5);
            }

            $altRow = !$altRow;
            $yRow   = $pdf->GetY();

            if ($altRow) {
                $pdf->SetFillColor(250, 252, 255);
                $pdf->Rect(14, $yRow, 182, $rowH, 'F');
            }

            $pdf->SetTextColor(71, 85, 105);
            $pdf->SetXY(14, $yRow);
            $pdf->Cell($cW[0], $rowH, statement_enc(statement_date($tx['date'])), 0, 0, 'L');

            $desc = mb_substr($tx['description'], 0, 55);
            $pdf->SetTextColor(30, 41, 59);
            $pdf->Cell($cW[1], $rowH, statement_enc($desc), 0, 0, 'L');

            $pdf->SetTextColor(22, 101, 52);
            $pdf->Cell($cW[2], $rowH, statement_enc($tx['credit'] > 0 ? statement_amt($tx['credit']) : ''), 0, 0, 'R');

            $pdf->SetTextColor(153, 27, 27);
            $pdf->Cell($cW[3], $rowH, statement_enc($tx['debit'] > 0 ? statement_amt($tx['debit']) : ''), 0, 0, 'R');

            $balColor = $tx['balance'] >= 0 ? [30, 41, 59] : [153, 27, 27];
            $pdf->SetTextColor($balColor[0], $balColor[1], $balColor[2]);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->Cell($cW[4], $rowH, statement_enc(statement_amt($tx['balance'])), 0, 0, 'R');
            $pdf->SetFont('Helvetica', '', 8.5);

            $pdf->SetDrawColor(226, 232, 240);
            $pdf->SetLineWidth(0.15);
            $pdf->Line(14, $yRow + $rowH, 196, $yRow + $rowH);
            $pdf->Ln($rowH);
        }
    }

    $pdf->Ln(8);

    // ── TABLA DE BALANCES DIARIOS ─────────────────────────────────
    if (!empty($dailyBalances)) {
        if ($pdf->GetY() > 220) $pdf->AddPage();

        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 5, statement_enc('BALANCE CIERRE DE DÍA'), 0, 1, 'L');
        $pdf->Ln(2);

        $tW     = 80;
        $xStart = 14;

        $pdf->SetFillColor(248, 250, 252);
        $yTH = $pdf->GetY();
        $pdf->Rect($xStart, $yTH, $tW, 6, 'F');
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->SetXY($xStart, $yTH + 0.5);
        $pdf->Cell(36, 5, statement_enc('FECHA'), 0, 0, 'L');
        $pdf->Cell(44, 5, statement_enc('BALANCE FINAL'), 0, 0, 'R');
        $pdf->Ln(6);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($xStart, $pdf->GetY(), $xStart + $tW, $pdf->GetY());

        $pdf->SetFont('Helvetica', '', 8.5);
        $altD = false;
        foreach ($dailyBalances as $dDate => $dBal) {
            if ($pdf->GetY() > 270) $pdf->AddPage();

            $altD = !$altD;
            $yD   = $pdf->GetY();
            if ($altD) {
                $pdf->SetFillColor(250, 252, 255);
                $pdf->Rect($xStart, $yD, $tW, 6.5, 'F');
            }
            $pdf->SetXY($xStart, $yD);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->Cell(36, 6.5, statement_enc(statement_date_short($dDate)), 0, 0, 'L');
            $balColor = $dBal >= 0 ? [30, 41, 59] : [153, 27, 27];
            $pdf->SetTextColor($balColor[0], $balColor[1], $balColor[2]);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->Cell(44, 6.5, statement_enc(statement_amt($dBal)), 0, 0, 'R');
            $pdf->SetFont('Helvetica', '', 8.5);

            $pdf->SetDrawColor(226, 232, 240);
            $pdf->SetLineWidth(0.15);
            $pdf->Line($xStart, $yD + 6.5, $xStart + $tW, $yD + 6.5);
            $pdf->Ln(6.5);
        }
    }

    return $pdf;
}
