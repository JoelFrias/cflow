<?php
/** Pantalla de una cuenta o tarjeta (lib/account_report.php): qué cuenta como qué, saldos hacia atrás y filtros. */
class AccountReportTest extends DbTestCase
{
    private const EXP = 5;
    private const INC = 1;

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today');
    }

    private function report(int $uid, int $id, string $period = '6m', ?string $currency = null): array
    {
        return report_build($this->pdo, $uid, $id, $period, $currency, $this->today());
    }

    public function testRangesAndTheStretchTheyAreComparedWith(): void
    {
        $range = fn(string $p, string $today) => array_values(report_range($p, new DateTimeImmutable($today)));
        $this->assertSame(['2026-03-01', '2026-03-15', '2026-02-01', '2026-02-15'], $range('month', '2026-03-15'));
        $this->assertSame(['2026-03-01', '2026-03-30', '2026-02-01', '2026-02-28'], $range('month', '2026-03-30'), 'febrero es más corto');
        $this->assertSame(['2026-02-01', '2026-02-28', '2026-01-01', '2026-01-31'], $range('prev_month', '2026-03-31'), 'mes completo contra mes completo');
        $this->assertSame(['2026-07-01', '2026-12-30', '2026-01-01', '2026-06-30'], $range('6m', '2026-12-30'));
        $this->assertSame(['2026-01-01', '2026-03-15', '2025-01-01', '2025-03-15'], $range('year', '2026-03-15'));
        $this->assertSame(['2025-04-01', '2026-03-15'], array_slice($range('12m', '2026-03-15'), 0, 2));
        $this->assertSame($range('6m', '2026-12-30'), $range('cualquiera', '2026-12-30'), 'un período desconocido son 6 meses');
    }

    /** Ingresos y gastos aparte de lo que solo cambia de sitio; el saldo de cada día sale del actual hacia atrás. */
    public function testAccountTotalsBalancesAndCategories(): void
    {
        $u = $this->makeUser();
        $today = $this->today()->format('Y-m-d');
        $bank  = (int) account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 10000)['id'];
        $cash  = (int) account_create($this->pdo, $u, 'Efectivo', 'cash', 'DOP', 0)['id'];
        $card  = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, '50000', 0, 3000)['id'];

        $this->create($u, ['account_id' => $bank, 'type' => 'income', 'amount' => '5000', 'category_id' => self::INC]);
        $this->create($u, ['account_id' => $bank, 'type' => 'expense', 'amount' => '1200', 'category_id' => self::EXP, 'description' => 'Súper']);
        $this->create($u, ['account_id' => $bank, 'type' => 'transfer', 'amount' => '800', 'transfer_to' => $cash]);
        card_pay($this->pdo, $u, $card, $bank, 0, 1000, 0, $today);
        $goal = goal_create($this->pdo, $u, 'Viaje', 9000, '2030-01-01');
        goal_contribute($this->pdo, $u, $goal, 500, $today, '', $bank);
        adjust_account($this->pdo, $u, $bank, '12000', $today);   // había 11,500: ajuste de +500

        $r = $this->report($u, $bank);
        $this->assertSame(12000.0, $r['account']['balance']);
        $this->assertFalse($r['account']['is_card']);
        $this->assertSame(['income' => 5000.0, 'expense' => 1200.0, 'in' => 0.0, 'out' => 2300.0], $r['totals'], 'ni el saldo inicial ni el ajuste son ingresos');
        $this->assertSame([1200.0], array_column($r['categories']['out'], 'total'), 'ni los pagos de tarjeta ni los aportes a metas');
        $this->assertSame(5000.0, $r['categories']['in'][0]['total']);
        $this->assertSame(12000.0, end($r['trend']['values']), 'el último día es el saldo actual');
        $this->assertCount(1, $r['trend']['values'], 'la cuenta es de hoy: un solo día');
        $this->assertNull($r['previous'], 'la cuenta no existía en el período anterior');

        $items = $r['movements']['items'];
        $this->assertSame(7, $r['movements']['total']);
        $this->assertSame(12000.0, $items[0]['balance'], 'el más nuevo deja el saldo actual');
        for ($i = 0; $i < count($items) - 1; $i++) {
            $this->assertSame($items[$i + 1]['balance'], round($items[$i]['balance'] - $items[$i]['effect'], 2), "fila $i");
        }
        $this->assertSame('Saldo inicial', end($items)['description']);
        $this->assertSame(10000.0, end($items)['balance']);

        $other = $this->report($u, $cash);
        $this->assertSame(['income' => 0.0, 'expense' => 0.0, 'in' => 800.0, 'out' => 0.0], $other['totals']);
        $this->assertSame('Banco', $other['movements']['items'][0]['other']);
        $this->assertSame(800.0, $other['account']['balance']);
    }

    public function testBackdatedExpensesNeverDrawAFalseNegativeBalance(): void
    {
        $u = $this->makeUser();
        $bank = (int) account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 1000)['id'];
        $before = $this->today()->modify('-10 days')->format('Y-m-d');
        $this->create($u, ['account_id' => $bank, 'amount' => '300', 'date' => $before, 'category_id' => self::EXP]);

        $r = $this->report($u, $bank);
        $this->assertSame($before, $r['trend']['dates'][0]);
        $this->assertSame(700.0, $r['trend']['values'][0]);
        $this->assertSame(700.0, end($r['trend']['values']));
        $this->assertSame(11, $r['days']);
    }

    /** En una tarjeta se sigue la deuda de una moneda: consumos la suben; pagos y devoluciones la bajan. */
    public function testCardDebtPerCurrency(): void
    {
        $u = $this->makeUser();
        $today = $this->today()->format('Y-m-d');
        $bank = (int) account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 50000)['id'];
        $card = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '40000', 0, 2000)['id'];
        card_expense($this->pdo, $u, $card, 'DOP', 1500, null, $today, 'Gasolina', self::EXP);
        card_expense($this->pdo, $u, $card, 'USD', 20, 1200.0, $today, 'App', self::EXP);
        card_credit($this->pdo, $u, $card, 'DOP', 100, null, $today, 'Cashback', self::INC);
        card_pay($this->pdo, $u, $card, $bank, 0, 900, 0, $today);

        $dop = $this->report($u, $card);
        $this->assertTrue($dop['account']['is_card']);
        $this->assertTrue($dop['account']['has_usd']);
        $this->assertSame([2500.0, 40000.0], [$dop['account']['balance'], $dop['account']['limit']]);
        $this->assertSame(['charge' => 1500.0, 'payment' => 900.0, 'refund' => 100.0], $dop['totals']);
        $this->assertSame(2500.0, end($dop['trend']['values']));
        $this->assertSame(4, $dop['movements']['total'], 'saldo inicial, consumo, devolución y pago');
        $this->assertSame([], $dop['categories']['in']);
        $this->assertSame('Gasolina', $dop['top'][0]['description']);

        $usd = $this->report($u, $card, '6m', 'USD');
        $this->assertSame([20.0, 1000.0], [$usd['account']['balance'], $usd['account']['limit']]);
        $this->assertSame(['charge' => 20.0, 'payment' => 0.0, 'refund' => 0.0], $usd['totals']);
        $this->assertSame(1, $usd['movements']['total']);

        $paid = report_page($this->pdo, $u, $card, '6m', 'DOP', 'down', 1, $this->today());
        $this->assertSame([-900.0, -100.0], array_column($paid['items'], 'effect'));
        $this->assertSame([2500.0, 3400.0], array_column($paid['items'], 'balance'), 'el filtro no cambia la deuda de cada fila');
    }

    public function testMonthsIncludeTheEmptyOnesAndLongListsArePaged(): void
    {
        $u = $this->makeUser();
        $bank = (int) account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 100000)['id'];
        $old  = $this->today()->modify('first day of this month')->modify('-3 months');
        $this->create($u, ['account_id' => $bank, 'amount' => '50', 'date' => $old->format('Y-m-d'), 'category_id' => self::EXP]);
        for ($i = 0; $i < REPORT_PAGE + 3; $i++) $this->create($u, ['account_id' => $bank, 'amount' => '1', 'category_id' => self::EXP]);

        $r = $this->report($u, $bank, 'month');
        $this->assertSame([50.0, 0.0, 0.0, REPORT_PAGE + 3.0], array_column($r['months'], 'expense'), 'aunque se mire un mes, la gráfica trae los anteriores');
        $this->assertSame(0.0, $r['previous']['expense'], 'existía todo el mes pasado: se compara, aunque no gastara');
        $this->assertNull($this->report($u, $bank, '3m')['previous'], 'empezó después de que arrancara el período anterior');
        $this->assertSame([REPORT_PAGE, 1, 2], [count($r['movements']['items']), $r['movements']['page'], $r['movements']['pages']]);
        $second = report_page($this->pdo, $u, $bank, 'month', null, 'all', 2, $this->today());
        $this->assertCount(4, $second['items'], 'los 3 que faltaban y el saldo inicial');
        $this->assertSame(2, report_page($this->pdo, $u, $bank, 'month', null, 'all', 99, $this->today())['page']);
    }

    public function testSmallCategoriesAreAddedTogether(): void
    {
        $rows = [];
        for ($i = 1; $i <= REPORT_CATEGORIES + 2; $i++) {
            $rows[] = ['group' => 'expense', 'date' => '2026-01-10', 'category' => "c$i", 'effect' => -10.0 * $i];
        }
        $out = report_categories($rows, 'expense', '2026-01-01', '2026-01-31');
        $this->assertCount(REPORT_CATEGORIES + 1, $out);
        $this->assertSame(['name' => 'Otras', 'total' => 30.0], end($out));
    }

    public function testSomeoneElsesAccountIsNotShown(): void
    {
        $mine  = $this->makeUser();
        $theirs = $this->makeAccount($this->makeUser(), 'DOP', 500);
        $this->assertNull(report_account($this->pdo, $mine, $theirs));
        $this->assertSame(['accounts' => [], 'cards' => []], report_switch_list($this->pdo, $mine));
        $this->expectException(ApiException::class);
        $this->report($mine, $theirs);
    }

    public function testTheDetailAddressOnlyAcceptsAnId(): void
    {
        foreach ([['accounts', '3', 3], ['cards', '12', 12], ['accounts', '0', null], ['accounts', '-1', null],
                  ['accounts', '1x', null], ['transactions', '3', null], ['accounts', ['3'], null]] as [$module, $id, $expected]) {
            $_GET['id'] = $id;
            $this->assertSame($expected, cf_detail_id($module), var_export($id, true));
        }
        unset($_GET['id']);
        $this->assertNull(cf_detail_id('accounts'));
    }
}
