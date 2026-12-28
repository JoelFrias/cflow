<?php
// lib/statements.php — Datos del estado de cuenta mensual de una cuenta (sin PDF: el dibujo está en lib/statement_pdf.php).
// Movido desde ajax/generate_statement.php (E5) sin cambiar ninguna consulta ni cálculo.

const STATEMENT_MONTHS = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];

const STATEMENT_TYPE_NAMES = [
    'cash' => 'Efectivo', 'bank' => 'Cuenta Bancaria', 'wallet' => 'Wallet Digital',
    'debit_card' => 'Tarjeta de Débito', 'credit_card' => 'Tarjeta de Crédito',
];

/** La cuenta (con moneda) si es del usuario y está activa; null si no. Las tarjetas no tienen moneda: no se listan. */
function statement_account(PDO $pdo, int $userId, int $accountId): ?array
{
    $stmtAcc = $pdo->prepare("
        SELECT a.*, c.symbol, c.name AS currency_name
        FROM   accounts a
        JOIN   currencies c ON c.code = a.currency_code
        WHERE  a.id = ? AND a.user_id = ? AND a.is_active = 1
    ");
    $stmtAcc->execute([$accountId, $userId]);
    return $stmtAcc->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Todo lo que el PDF necesita para el mes pedido. $account viene de statement_account().
 * Si el mes es anterior a la creación de la cuenta ('before_creation') solo se rellena la parte de cabecera.
 * rows: fecha, descripción, tipo, crédito, débito y saldo corrido; daily: último saldo de cada día con movimientos.
 */
function statement_data(PDO $pdo, array $account, int $month, int $year): array
{
    $accountId = (int) $account['id'];
    $months    = STATEMENT_MONTHS;
    $monthName = $months[$month];

    // ─── Rango del mes ────────────────────────────────────────────
    $dateFrom = sprintf('%04d-%02d-01', $year, $month);
    $dateTo   = date('Y-m-t', strtotime($dateFrom));

    // YearMonth numérico para comparación sencilla (ej: 202604)
    $createdDt = new DateTime($account['created_at']);
    $createdYM = (int)$createdDt->format('Ym');   // año+mes de creación
    $periodYM  = (int)(sprintf('%04d%02d', $year, $month));  // año+mes pedido

    // Nombre del archivo de salida
    $filename = 'Estado_' . preg_replace('/[^a-zA-Z0-9]/', '_', $account['name'])
              . '_' . $monthName . '_' . $year . '.pdf';

    $typeName = STATEMENT_TYPE_NAMES[$account['type']] ?? $account['type'];

    $d = [
        'account'         => $account,
        'symbol'          => $account['symbol'],
        'month'           => $month,
        'year'            => $year,
        'month_name'      => $monthName,
        'date_from'       => $dateFrom,
        'date_to'         => $dateTo,
        'created'         => $createdDt->format('Y-m-d'),
        'before_creation' => $periodYM < $createdYM,
        'opening_month'   => $periodYM === $createdYM,
        'type_name'       => $typeName,
        'filename'        => $filename,
        'opening'         => 0.0,
        'total_credits'   => 0.0,
        'total_debits'    => 0.0,
        'closing'         => 0.0,
        'rows'            => [],
        'daily'           => [],
    ];
    if ($d['before_creation']) return $d;

    // ═══════════════════════════════════════════════════════════════
    // PERÍODO VÁLIDO — CALCULAR BALANCES
    // ═══════════════════════════════════════════════════════════════
    // ── 1. Balance inicial REAL de la cuenta ─────────────────────
    //
    // Como la BD no guarda un campo "initial_balance", lo reconstruimos:
    //   balance_inicial = balance_actual
    //                   − Σ ingresos (all time)
    //                   + Σ gastos   (all time)
    //                   + Σ transferencias salientes (all time)
    //                   − Σ transferencias entrantes (all time)
    //
    $stmtTrueInit = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN t.type = 'income'  THEN t.amount ELSE 0 END), 0) AS total_inc,
            COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) AS total_exp,
            COALESCE(SUM(CASE WHEN t.type = 'transfer' AND t.account_id          = :aid1 THEN t.amount ELSE 0 END), 0) AS total_out,
            COALESCE(SUM(CASE WHEN t.type = 'transfer' AND t.transfer_to_account = :aid2 THEN COALESCE(t.dest_amount, t.amount) ELSE 0 END), 0) AS total_in
        FROM transactions t
        WHERE t.account_id = :aid3 OR t.transfer_to_account = :aid4
    ");
    $stmtTrueInit->execute([
        ':aid1' => $accountId, ':aid2' => $accountId,
        ':aid3' => $accountId, ':aid4' => $accountId,
    ]);
    $initRow = $stmtTrueInit->fetch(PDO::FETCH_ASSOC);

    $trueInitialBalance = (float)$account['balance']
        - (float)$initRow['total_inc']
        + (float)$initRow['total_exp']
        + (float)$initRow['total_out']
        - (float)$initRow['total_in'];

    // ── 2. Neto de transacciones ANTES del período ────────────────
    //
    // Para el mes de apertura de la cuenta esto será 0 (no hay nada previo),
    // por lo que openingBalance quedará igual a trueInitialBalance.  ✓
    //
    $stmtAllPrev = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN type = 'income'  THEN amount ELSE 0 END), 0) AS total_inc,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_exp,
            COALESCE(
                SUM(CASE WHEN type = 'transfer' AND account_id          = :aid1 THEN -amount ELSE 0 END), 0)
              + COALESCE(
                SUM(CASE WHEN type = 'transfer' AND transfer_to_account = :aid2 THEN COALESCE(dest_amount, amount) ELSE 0 END), 0)
              AS transfer_net
        FROM transactions
        WHERE (account_id = :aid3 OR transfer_to_account = :aid4)
          AND date < :dfrom
    ");
    $stmtAllPrev->execute([
        ':aid1'  => $accountId, ':aid2'  => $accountId,
        ':aid3'  => $accountId, ':aid4'  => $accountId,
        ':dfrom' => $dateFrom,
    ]);
    $allPrev = $stmtAllPrev->fetch(PDO::FETCH_ASSOC);

    // ── 3. Balance de apertura del período ───────────────────────
    //
    //   opening = balance_inicial_real
    //           + ingresos_previos − gastos_previos + transferencias_netas_previas
    //
    $openingBalance = $trueInitialBalance
        + (float)$allPrev['total_inc']
        - (float)$allPrev['total_exp']
        + (float)$allPrev['transfer_net'];

    // ─── Transacciones del período ────────────────────────────────
    $stmtTx = $pdo->prepare("
        SELECT
            t.id,
            t.date,
            t.type,
            t.amount,
            t.dest_amount,
            t.account_id,
            t.description,
            t.transfer_to_account,
            COALESCE(cat.name, 'Sin categoría') AS category_name,
            acc2.name AS transfer_to_name
        FROM   transactions t
        LEFT JOIN categories cat  ON cat.id  = t.category_id
        LEFT JOIN accounts   acc2 ON acc2.id = t.transfer_to_account
        WHERE  (t.account_id = ? OR t.transfer_to_account = ?)
          AND  t.date BETWEEN ? AND ?
        ORDER  BY t.date ASC, t.id ASC
    ");
    $stmtTx->execute([$accountId, $accountId, $dateFrom, $dateTo]);
    $transactions = $stmtTx->fetchAll(PDO::FETCH_ASSOC);

    // ─── Calcular créditos, débitos y balance corrido ─────────────
    $totalCredits = 0;
    $totalDebits  = 0;
    $runningBal   = $openingBalance;
    $txProcessed  = [];

    foreach ($transactions as $tx) {
        $amt    = (float)$tx['amount'];
        $inAmt  = (float)($tx['dest_amount'] ?? $tx['amount']);   // lo acreditado al destino (puede diferir si cambia la moneda)
        $credit = 0;
        $debit  = 0;

        if ($tx['type'] === 'income') {
            $credit = $amt;
            $totalCredits += $amt;
        } elseif ($tx['type'] === 'expense') {
            $debit = $amt;
            $totalDebits += $amt;
        } elseif ($tx['type'] === 'transfer') {
            if ((int)$tx['transfer_to_account'] === $accountId) {
                // Esta cuenta es el DESTINO → crédito
                $credit = $inAmt;
                $totalCredits += $inAmt;
            } else {
                // Esta cuenta es el ORIGEN → débito
                $debit = $amt;
                $totalDebits += $amt;
            }
        }

        $runningBal += $credit - $debit;

        // Descripción amigable para transferencias
        $desc = $tx['description'];
        if ($tx['type'] === 'transfer' && empty(trim($desc))) {
            if ((int)$tx['transfer_to_account'] === $accountId) {
                $desc = 'Transferencia recibida';
            } else {
                $dest = $tx['transfer_to_name'] ?? 'otra cuenta';
                $desc = 'Transferencia a ' . $dest;
            }
        }

        $txProcessed[] = [
            'date'        => $tx['date'],
            'description' => $desc ?: $tx['category_name'],
            'type'        => $tx['type'],
            'credit'      => $credit,
            'debit'       => $debit,
            'balance'     => $runningBal,
        ];
    }
    $closingBalance = $runningBal;

    // ─── Balances diarios (último del día) ───────────────────────
    $dailyBalances = [];
    foreach ($txProcessed as $tx) {
        $dailyBalances[$tx['date']] = $tx['balance'];
    }

    $d['opening']       = $openingBalance;
    $d['total_credits'] = $totalCredits;
    $d['total_debits']  = $totalDebits;
    $d['closing']       = $closingBalance;
    $d['rows']          = $txProcessed;
    $d['daily']         = $dailyBalances;
    return $d;
}
