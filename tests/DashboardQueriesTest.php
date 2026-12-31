<?php
/**
 * Consultas del Inicio (lib/dashboard.php, movidas desde ajax/dashboard.php en E5).
 * El contrato de las respuestas lo fija tests/e2e/golden.js; aquí se fijan las REGLAS con datos mínimos:
 * qué cuenta y qué no (ajustes, transferencias, otros usuarios), orden, límites y desde cuándo se grafica.
 */
class DashboardQueriesTest extends DbTestCase
{
    private const INC = 1;
    private const EXP = 5;

    private function day(int $offset): string { return date('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . "$offset days")); }

    // ── Rango de fechas ──────────────────────────────────────────────────────────────────────────

    public function testResolveRange(): void
    {
        $now = new DateTime('2026-03-15 10:00:00');
        $this->assertSame(['2026-03-01', '2026-03-15'], dash_resolve_range('current_month', null, null, $now));
        $this->assertSame(['2026-03-01', '2026-03-15'], dash_resolve_range('cualquier-cosa', null, null, $now), 'período desconocido = mes actual');
        $this->assertSame(['2026-02-01', '2026-02-28'], dash_resolve_range('prev_month', null, null, $now));
        $this->assertSame(['2025-12-01', '2025-12-31'], dash_resolve_range('prev_month', null, null, new DateTime('2026-01-09')), 'enero → diciembre del año anterior');
        $this->assertSame(['2026-01-01', '2026-12-31'], dash_resolve_range('current_year', null, null, $now));
        $this->assertSame(['2025-01-01', '2025-12-31'], dash_resolve_range('prev_year', null, null, $now));
        $this->assertSame('2026-03-15', $now->format('Y-m-d'), 'el $now recibido no se modifica (prev_month trabaja sobre copias)');
    }

    public function testCustomRangeIsSanitized(): void
    {
        $now = new DateTime('2026-03-15');
        $this->assertSame(['2026-01-10', '2026-02-20'], dash_resolve_range('custom', '2026-01-10', '2026-02-20', $now));
        $this->assertSame(['2026-01-10', '2026-02-20'], dash_resolve_range('custom', '2026-02-20', '2026-01-10', $now), 'invertido se ordena');
        $this->assertSame(['2026-03-01', '2026-03-15'], dash_resolve_range('custom', null, null, $now), 'sin fechas: mes actual');
        $this->assertSame(['2026-03-01', '2026-03-15'], dash_resolve_range('custom', '2026-02-31', 'x', $now), 'fechas inválidas: mes actual');
        $this->assertSame(['2026-03-01', '2026-03-15'], dash_resolve_range('custom', ['a'], ['b'], $now), 'un arreglo en vez de texto no rompe');
        $this->assertSame(['2021-03-15', '2026-03-15'], dash_resolve_range('custom', '2000-01-01', '2026-03-15', $now), 'máximo 5 años hacia atrás');
    }

    public function testClientDateOnlyCountsWhenItIsOneDayAhead(): void
    {
        $now = new DateTime('2026-03-31 21:00:00');
        $this->assertSame('2026-04-01', dash_client_now('2026-04-01', $now)->format('Y-m-d'), 'teléfono adelantado: su «hoy» manda');
        foreach (['2026-03-31', '2026-03-30', '2026-04-02', '2030-01-01', 'x', null, ['2026-04-01']] as $other) {
            $this->assertSame('2026-03-31', dash_client_now($other, $now)->format('Y-m-d'), json_encode($other));
        }
        $this->assertSame('2026-03-31', $now->format('Y-m-d'), 'no modifica el $now recibido');
    }

    // ── Cargas agrupadas ─────────────────────────────────────────────────────────────────────────

    /** El Inicio se pinta con una sola respuesta: cada bloque es exactamente lo que da su consulta suelta. */
    public function testSummaryGroupsEverythingAndShowsANewMovementAtOnce(): void
    {
        $u = $this->makeUser(); $today = $this->day(0); $from = date('Y-m-01');
        $this->assertSame(['has_account' => false, 'has_transaction' => false], dash_summary($this->pdo, $u, $from, $today)['onboarding']);

        $a = $this->makeAccount($u, 'DOP', 1000);
        $this->pdo->prepare("INSERT INTO budgets (user_id, category_id, amount_dop) VALUES (?, ?, 100)")->execute([$u, self::EXP]);
        $this->create($u, ['account_id' => $a, 'category_id' => self::EXP, 'amount' => '90', 'date' => $today]);

        $s = dash_summary($this->pdo, $u, $from, $today);
        $this->assertSame(['has_account' => true, 'has_transaction' => true], $s['onboarding']);
        $this->assertCount(1, $s['recent']['transactions'], 'lo recién registrado sale enseguida');
        $this->assertSame(dash_recent_transactions($this->pdo, $u, $from, $today), $s['recent']);
        $this->assertSame(dash_kpis($this->pdo, $u, $from, $today), $s['kpis']);
        $this->assertSame(dash_accounts($this->pdo, $u), $s['accounts']);
        $this->assertSame(dash_debts($this->pdo, $u), $s['debts']);
        $this->assertSame(dash_budgets($this->pdo, $u), $s['budgets']);
        $this->assertSame(['warn'], array_column($s['budget_alerts'], 'status'), '90 % del presupuesto avisa');
    }

    public function testChartsGroupTheThreeQueries(): void
    {
        $u = $this->makeUser();
        $c = dash_charts($this->pdo, $u, '2026-01-01', '2026-01-31', '2026-01-31');
        $this->assertSame(dash_expenses_by_category($this->pdo, $u, '2026-01-01', '2026-01-31'), $c['categories']);
        $this->assertSame(dash_balance_trend($this->pdo, $u, '2026-01-01', '2026-01-31'), $c['trend']);
        $this->assertSame(dash_cashflow($this->pdo, $u, '2026-01-01', '2026-01-31'), $c['cashflow']);
    }

    // ── KPIs ─────────────────────────────────────────────────────────────────────────────────────

    public function testKpisCountOnlyRealIncomeAndExpenseOfTheUserInThePeriod(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000); $b = $this->makeAccount($u, 'DOP', 0);
        $usd = $this->makeAccount($u, 'USD', 50);
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => self::INC, 'amount' => '500', 'date' => '2026-03-05']);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => self::EXP, 'amount' => '120', 'date' => '2026-03-06']);
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => self::INC, 'amount' => '77',  'date' => '2026-04-01']);   // fuera del período
        $this->create($u, ['account_id' => $a, 'type' => 'transfer', 'category_id' => null, 'amount' => '100', 'date' => '2026-03-07', 'transfer_to' => $b]);
        adjust_account($this->pdo, $u, $a, 5000, '2026-03-08', 'conteo');                       // ajuste: mueve el saldo, no los reportes
        $this->create($o, ['account_id' => $this->makeAccount($o, 'DOP', 99), 'type' => 'income', 'category_id' => self::INC, 'amount' => '9999', 'date' => '2026-03-05']);
        $this->pdo->prepare("INSERT INTO debts (user_id, creditor, total_amount, paid_amount) VALUES (?, 'Banco', 1000, 300)")->execute([$u]);
        $this->pdo->prepare("INSERT INTO debts (user_id, creditor, total_amount, paid_amount, status) VALUES (?, 'Vieja', 50, 50, 'paid')")->execute([$u]);
        $card = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '50000')['id'];
        $this->pdo->prepare("UPDATE accounts SET balance_dop = 250, balance_usd = 12 WHERE id = ?")->execute([$card]);

        $k = dash_kpis($this->pdo, $u, '2026-03-01', '2026-03-31');
        $this->assertSame(500.0, $k['total_income']);
        $this->assertSame(120.0, $k['total_expense']);
        $this->assertSame(380.0, $k['net_cashflow']);
        $this->assertSame(2, $k['total_transactions'], 'ni la transferencia ni el ajuste cuentan');
        // saldo real de las cuentas RD$: A quedó en 5000 tras el ajuste, B recibió 100 de la transferencia
        $this->assertSame(5100.0, $k['total_dop']);
        $this->assertSame(50.0, $k['total_usd']);
        $this->assertSame(700.0 + 250.0, $k['total_owed'], 'deudas pendientes (1000−300) + tarjeta en RD$');
        $this->assertSame(12.0, $k['total_owed_usd']);
        $this->assertSame(['2026-03-01', '2026-03-31'], [$k['date_from'], $k['date_to']]);
    }

    public function testKpisOfAnEmptyUserAreZero(): void
    {
        $k = dash_kpis($this->pdo, $this->makeUser(), '2026-03-01', '2026-03-31');
        foreach (['total_dop', 'total_usd', 'total_owed', 'total_owed_usd', 'total_income', 'total_expense', 'net_cashflow'] as $f) $this->assertSame(0.0, $k[$f], $f);
        $this->assertSame(0, $k['total_transactions']);
    }

    // ── Gastos por categoría ─────────────────────────────────────────────────────────────────────

    public function testExpensesByCategoryAreSortedLimitedAndExcludeAdjustments(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100000);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => 5, 'amount' => '100', 'date' => '2026-03-02']);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => 6, 'amount' => '300', 'date' => '2026-03-03']);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => 5, 'amount' => '50',  'date' => '2026-03-04']);
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => 1, 'amount' => '999', 'date' => '2026-03-04']);   // ingreso: no
        adjust_account($this->pdo, $u, $a, 100000, '2026-03-05');   // saldo 100549 → 100000: ajuste en contra de 549, no es gasto

        $r = dash_expenses_by_category($this->pdo, $u, '2026-03-01', '2026-03-31');
        $this->assertSame(['Transporte', 'Alimentación'], $r['labels']);
        $this->assertSame([300.0, 150.0], $r['values']);
        $this->assertSame(['labels' => [], 'values' => [], 'total' => 0.0], dash_expenses_by_category($this->pdo, $u, '2027-01-01', '2027-01-31'));

        for ($i = 1; $i <= 11; $i++) {
            $c = category_create($this->pdo, $u, "Cat $i", 'expense', null)['id'];
            $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => $c, 'amount' => (string) (1000 + $i), 'date' => '2026-05-01']);
        }
        $top = dash_expenses_by_category($this->pdo, $u, '2026-05-01', '2026-05-31');
        $this->assertCount(10, $top['labels'], 'máximo 10 categorías');
        $this->assertSame(11066.0, $top['total'], 'el total incluye las que no se muestran');
        $this->assertSame('Cat 11', $top['labels'][0]);
        $this->assertNotContains('Cat 1', $top['labels'], 'la de menor gasto queda fuera');
    }

    // ── Tendencia de saldo ───────────────────────────────────────────────────────────────────────

    public function testBalanceTrendStartsAtFirstMovementAndEndsAtCurrentBalance(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 1000);
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => self::INC, 'amount' => '100', 'date' => $this->day(-3)]);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => self::EXP, 'amount' => '40',  'date' => $this->day(-1)]);

        $t = dash_balance_trend($this->pdo, $u, $this->day(-6), $this->day(0));
        $this->assertCount(4, $t['labels'], 'antes del primer movimiento no se grafica');
        $this->assertSame(date('d/m', strtotime('-3 days')), $t['labels'][0]);
        $this->assertSame([1100.0, 1100.0, 1060.0, 1060.0], $t['balances']);
        $this->assertSame(1060.0, $this->balance($a), 'el último punto es el saldo actual');
        $this->assertTrue($t['has_movements']);

        // un rango que termina antes del primer movimiento: sin puntos y sin movimientos
        $past = dash_balance_trend($this->pdo, $u, $this->day(-9), $this->day(-5));
        $this->assertFalse($past['has_movements']);
    }

    public function testBalanceTrendIgnoresOtherCurrenciesAndOtherUsers(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000);
        $usd = $this->makeAccount($u, 'USD', 500);
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => self::INC, 'amount' => '100', 'date' => $this->day(-3)]);
        $this->create($u, ['account_id' => $usd, 'type' => 'income', 'category_id' => self::INC, 'amount' => '10', 'equivalent_amount' => '600', 'date' => $this->day(-8)]);
        $this->create($o, ['account_id' => $this->makeAccount($o, 'DOP', 50), 'type' => 'income', 'category_id' => self::INC, 'amount' => '70', 'date' => $this->day(-9)]);

        $t = dash_balance_trend($this->pdo, $u, $this->day(-12), $this->day(0));
        $this->assertCount(4, $t['labels'], 'ni el movimiento en US$ ni el de otro usuario adelantan el inicio');
        $this->assertSame([1100.0, 1100.0, 1100.0, 1100.0], $t['balances'], 'solo cuentas en RD$ del usuario');
    }

    public function testAdjustmentDoesNotMoveTheStartOfTheChart(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 1000);
        adjust_account($this->pdo, $u, $a, 1500, $this->day(-10), 'ajuste viejo');
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => self::INC, 'amount' => '100', 'date' => $this->day(-3)]);
        $t = dash_balance_trend($this->pdo, $u, $this->day(-12), $this->day(0));
        $this->assertCount(4, $t['labels'], 'empieza el día del primer movimiento real, no el del ajuste');
        $this->assertSame([1600.0, 1600.0, 1600.0, 1600.0], $t['balances']);
    }

    public function testBalanceTrendOfAUserWithoutMovementsIsFlat(): void
    {
        $u = $this->makeUser(); $this->makeAccount($u, 'DOP', 250);
        $t = dash_balance_trend($this->pdo, $u, $this->day(-2), $this->day(0));
        $this->assertSame([250.0, 250.0, 250.0], $t['balances']);
        $this->assertFalse($t['has_movements']);
    }

    // ── Flujo de caja mensual ────────────────────────────────────────────────────────────────────

    public function testCashflowShowsEveryMonthFromTheFirstMovementUntilToday(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 10000);
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => self::INC, 'amount' => '1000', 'date' => '2026-03-10']);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => self::EXP, 'amount' => '300',  'date' => '2026-05-02']);

        $r = dash_cashflow($this->pdo, $u, '2026-01-01', '2026-06-10');
        $this->assertSame(2026, $r['year']);
        $this->assertTrue($r['has_movements']);
        $this->assertSame(['Mar', 'Abr', 'May', 'Jun'], array_column($r['cashflow'], 'month'));
        $this->assertSame([1000.0, 0.0, 0.0, 0.0], array_column($r['cashflow'], 'income'));
        $this->assertSame([0.0, 0.0, 300.0, 0.0], array_column($r['cashflow'], 'expense'));

        // hoy antes de esos movimientos: los de fecha futura igualmente se ven
        $f = dash_cashflow($this->pdo, $u, '2026-01-01', '2026-02-01');
        $this->assertSame(['Mar', 'Abr', 'May'], array_column($f['cashflow'], 'month'));
    }

    public function testCashflowIgnoresAdjustmentsEvenAsTheFirstMovement(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 10000);
        adjust_account($this->pdo, $u, $a, 12000, '2026-01-15', 'ajuste de enero');
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => self::INC, 'amount' => '1000', 'date' => '2026-03-10']);

        $r = dash_cashflow($this->pdo, $u, '2026-01-01', '2026-04-20');
        $this->assertSame(['Mar', 'Abr'], array_column($r['cashflow'], 'month'), 'enero tiene solo un ajuste: no es un movimiento');
        $this->assertSame([1000.0, 0.0], array_column($r['cashflow'], 'income'));
        $this->assertSame([0.0, 0.0], array_column($r['cashflow'], 'expense'), 'el ajuste tampoco suma al flujo');
    }

    public function testCashflowOfYearsBeforeAndAfterTheHistory(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 10000);
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => self::INC, 'amount' => '10', 'date' => '2025-11-20']);

        $before = dash_cashflow($this->pdo, $u, '2024-01-01', '2026-06-10');
        $this->assertSame([[], false], [$before['cashflow'], $before['has_movements']], 'un año anterior al primer movimiento no muestra nada');
        $past = dash_cashflow($this->pdo, $u, '2025-01-01', '2026-06-10');
        $this->assertSame(['Nov', 'Dic'], array_column($past['cashflow'], 'month'), 'un año pasado llega hasta diciembre');
        $next = dash_cashflow($this->pdo, $u, '2027-01-01', '2026-06-10');
        $this->assertSame([], $next['cashflow'], 'un año futuro sin movimientos no muestra meses');
        $this->assertSame([], dash_cashflow($this->pdo, $this->makeUser(), '2026-01-01', '2026-06-10')['cashflow']);
    }

    // ── Recientes ────────────────────────────────────────────────────────────────────────────────

    public function testRecentMovementsAreFiveNewestOfEveryKind(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 10000); $b = $this->makeAccount($u, 'DOP', 0);
        for ($d = 1; $d <= 6; $d++) $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => self::EXP, 'amount' => (string) $d, 'date' => sprintf('2026-03-%02d', $d), 'description' => "m$d"]);
        $this->create($u, ['account_id' => $a, 'type' => 'transfer', 'category_id' => null, 'amount' => '5', 'date' => '2026-03-20', 'transfer_to' => $b]);
        adjust_account($this->pdo, $u, $a, 1, '2026-03-21');   // ajuste: fuera de reportes, pero es un movimiento

        $r = dash_recent_transactions($this->pdo, $u, '2026-03-01', '2026-03-31')['transactions'];
        $this->assertSame(['2026-03-21', '2026-03-20', '2026-03-06', '2026-03-05', '2026-03-04'], array_column($r, 'date'));
        $this->assertSame('transfer', $r[1]['type']);
        $this->assertSame('acc-DOP', $r[1]['dest_name']);
        $this->assertSame('Alimentación', $r[2]['category_name']);
        $this->assertSame(['RD$'], array_values(array_unique(array_column($r, 'symbol'))));
    }

    // ── Deudas ───────────────────────────────────────────────────────────────────────────────────

    public function testDebtsSummaryAndUpcoming(): void
    {
        $u = $this->makeUser();
        $ins = $this->pdo->prepare("INSERT INTO debts (user_id, creditor, total_amount, paid_amount, due_date, status) VALUES (?,?,?,?,?,?)");
        $ins->execute([$u, 'Vencida', 100, 0,   $this->day(-2),  'pending']);
        $ins->execute([$u, 'Pronto',  1000, 200, $this->day(10),  'pending']);
        $ins->execute([$u, 'Lejos',   500, 0,    $this->day(90),  'pending']);
        $ins->execute([$u, 'Sin fecha', 40, 0,   null,            'pending']);
        $ins->execute([$u, 'Pagada',  70, 70,    $this->day(1),   'paid']);
        $ins->execute([$this->makeUser(), 'Ajena', 9999, 0, $this->day(1), 'pending']);

        $r = dash_debts($this->pdo, $u);
        $this->assertSame(4, $r['pending_count']);
        $this->assertSame(100.0 + 800.0 + 500.0 + 40.0, $r['pending_amount']);
        $this->assertSame(['Vencida', 'Pronto'], array_column($r['upcoming_debts'], 'creditor'), 'vencidas y ≤ 30 días, por fecha');
        $this->assertSame('800.00', $r['upcoming_debts'][1]['remaining']);
        $this->assertSame(['pending_count' => 0, 'pending_amount' => 0.0, 'upcoming_debts' => []], dash_debts($this->pdo, $this->makeUser()));
    }

    // ── Recordatorios ────────────────────────────────────────────────────────────────────────────

    public function testNextReminderDate(): void
    {
        $this->assertSame('2026-01-16', dash_next_reminder_date('2026-01-15', 'daily'));
        $this->assertSame('2026-01-22', dash_next_reminder_date('2026-01-15', 'weekly'));
        $this->assertSame('2026-02-15', dash_next_reminder_date('2026-01-15', 'monthly'));
        $this->assertSame('2027-01-15', dash_next_reminder_date('2026-01-15', 'yearly'));
        $this->assertSame('2026-02-15', dash_next_reminder_date('2026-01-15', 'otro'), 'intervalo desconocido = mensual');
    }

    public function testRemindersAreFiveEarliestPendingAndRecurringExpiredOnesComeBack(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $ins = $this->pdo->prepare("INSERT INTO reminders (user_id, title, reminder_date, is_recurring, recurrence_interval, completed) VALUES (?,?,?,?,?,?)");
        $ins->execute([$u, 'Diario vencido',  $this->day(-3), 1, 'daily', 1]);   // se reprograma a -2 y se reactiva
        $ins->execute([$u, 'Hecho normal',    $this->day(-3), 0, null,    1]);   // completado normal: no vuelve
        $ins->execute([$u, 'Hecho reciente',  $this->day(5),  1, 'daily', 1]);   // recurrente completado pero NO vencido: no se toca
        $ins->execute([$o, 'Ajeno',           $this->day(-3), 1, 'daily', 1]);
        foreach ([1, 2, 3, 4, 5, 6] as $i) $ins->execute([$u, "P$i", $this->day(10 + $i), 0, null, 0]);

        $r = dash_reminders($this->pdo, $u)['reminders'];
        $this->assertSame(['Diario vencido', 'P1', 'P2', 'P3', 'P4'], array_column($r, 'title'), 'los 5 más próximos');
        $this->assertSame($this->day(-2), $r[0]['reminder_date']);
        $rows = $this->pdo->query("SELECT title, completed, reminder_date FROM reminders WHERE title IN ('Hecho normal','Hecho reciente','Ajeno') ORDER BY title")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame([['Ajeno', 1, $this->day(-3)], ['Hecho normal', 1, $this->day(-3)], ['Hecho reciente', 1, $this->day(5)]], array_map('array_values', $rows));
        // idempotente: una segunda llamada no la mueve otra vez (ya está activa)
        $this->assertSame($this->day(-2), dash_reminders($this->pdo, $u)['reminders'][0]['reminder_date']);
    }

    // ── Metas, cuentas, presupuestos y recurrentes ───────────────────────────────────────────────

    public function testSavingsGoalsAreTheFiveLeastAdvanced(): void
    {
        $u = $this->makeUser();
        $g = fn(string $n, float $target, float $saved) => (function () use ($u, $n, $target, $saved) {
            $id = goal_create($this->pdo, $u, $n, $target, '2030-01-01');
            if ($saved > 0) goal_contribute($this->pdo, $u, $id, $saved, '2026-01-01');
            return $id;
        })();
        $g('Mitad', 1000, 500); $g('Poco', 1000, 100); $g('Nada', 1000, 0); $g('Casi', 1000, 900);
        $g('Otra', 1000, 300); $g('Mucho', 1000, 950);
        goal_create($this->pdo, $this->makeUser(), 'Ajena', 10, '2030-01-01');

        $r = dash_savings_goals($this->pdo, $u)['goals'];
        $this->assertSame(['Nada', 'Poco', 'Otra', 'Mitad', 'Casi'], array_column($r, 'name'), 'por avance ascendente, máximo 5');
    }

    public function testAccountsSortDopFirstThenByBalanceAndCountCards(): void
    {
        $u = $this->makeUser();
        account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 100);
        account_create($this->pdo, $u, 'Caja', 'cash', 'DOP', 300);
        account_create($this->pdo, $u, 'Dólares', 'bank', 'USD', 900);
        $off = account_create($this->pdo, $u, 'Cerrada', 'cash', 'DOP', 5000)['id'];
        $this->pdo->prepare("UPDATE accounts SET is_active = 0 WHERE id = ?")->execute([$off]);
        $this->makeDebitCard($u);
        card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '50000');

        $r = dash_accounts($this->pdo, $u);
        $this->assertSame(['Caja', 'Banco', 'Dólares'], array_column($r['accounts'], 'name'));
        $this->assertSame([300.0, 100.0, 900.0], array_column($r['accounts'], 'balance'));
        $this->assertSame(2, $r['cards_count']);
    }

    public function testBudgetsShowTheFiveMostSpentAndTotalsOfAll(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100000);
        for ($i = 1; $i <= 6; $i++) {
            $c = category_create($this->pdo, $u, "Presu $i", 'expense', null)['id'];
            budget_set($this->pdo, $u, $c, 1000);
            $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => $c, 'amount' => (string) ($i * 100), 'date' => date('Y-m-d')]);
        }
        $r = dash_budgets($this->pdo, $u);
        $this->assertSame(6, $r['count']);
        $this->assertSame(['Presu 6', 'Presu 5', 'Presu 4', 'Presu 3', 'Presu 2'], array_column($r['budgets'], 'category_name'));
        $this->assertSame([6000.0, 2100.0], [$r['total_budget'], $r['total_spent']], 'los totales son de los 6, no de los 5 mostrados');
        $this->assertSame(['count' => 0, 'budgets' => [], 'total_budget' => 0.0, 'total_spent' => 0.0], dash_budgets($this->pdo, $this->makeUser()));
    }

    public function testUpcomingRecurringAreActiveOrderedAndLimited(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100);
        $mk = fn(string $desc, string $start, ?string $end = null) => recurring_create($this->pdo, $u, ['account_id' => $a, 'category_id' => self::EXP,
            'type' => 'expense', 'amount' => '10', 'frequency' => 'monthly', 'start_date' => $start, 'end_date' => $end, 'description' => $desc]);
        $off = $mk('Apagada', $this->day(1));
        $this->pdo->prepare("UPDATE recurring_transactions SET is_active = 0 WHERE id = ?")->execute([$off]);
        $mk('C', $this->day(30)); $mk('A', $this->day(2)); $mk('B', $this->day(9));
        foreach ([40, 41, 42, 43] as $d) $mk("X$d", $this->day($d));

        $r = dash_upcoming_recurring($this->pdo, $u)['recurring'];
        $this->assertSame(['A', 'B', 'C', 'X40', 'X41'], array_column($r, 'description'));
        $this->assertSame(10.0, $r[0]['amount']);
        $this->assertSame('Alimentación', $r[0]['category_name']);
    }
}
