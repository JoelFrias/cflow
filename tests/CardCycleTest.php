<?php
/** Corte y pago de las tarjetas (lib/card_cycle.php). Corte el 15, pago el 5 del mes siguiente. */
class CardCycleTest extends DbTestCase
{
    private int $uid;
    private int $card;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../lib/cards.php';
        require_once __DIR__ . '/../lib/dashboard.php';
        $this->uid  = $this->makeUser();
        $this->card = (int) card_create($this->pdo, $this->uid, 'Visa', 'credit_card', '1000', '50000', 0, 0, '15', '5')['id'];
        $this->pdo->prepare("UPDATE accounts SET created_at = '2026-01-01 10:00:00' WHERE id = ?")->execute([$this->card]);
    }

    private function spend(float $amount, string $date): void
    {
        card_expense($this->pdo, $this->uid, $this->card, 'DOP', $amount, null, $date, 'compra', null);
    }

    private function pay(float $amount, string $date): void
    {
        $bank = $this->makeAccount($this->uid, 'DOP', 100000, 'bank');
        card_pay($this->pdo, $this->uid, $this->card, $bank, 0, $amount, 0, $date);
    }

    private function cycle(string $today): array
    {
        $cards = card_list($this->pdo, $this->uid)['cards'];
        return card_cycles($this->pdo, $this->uid, $cards, new DateTimeImmutable($today))[$this->card];
    }

    public function testDatesAreClampedToShortMonths(): void
    {
        $day = fn(string $d) => new DateTimeImmutable($d);
        $this->assertSame('2026-02-28', card_cut_date($day('2026-03-01'), 31, -1)->format('Y-m-d'));
        $this->assertSame('2026-03-31', card_cut_date($day('2026-03-01'), 31, 0)->format('Y-m-d'));
        $this->assertSame('2026-03-15', card_cut_date($day('2026-03-15'), 15, 0)->format('Y-m-d'), 'el día del corte aún no ha cerrado');
        $this->assertSame('2026-02-28', card_due_date($day('2026-01-31'), 30)->format('Y-m-d'));
        $this->assertSame('2026-03-25', card_due_date($day('2026-03-03'), 25)->format('Y-m-d'), 'mismo mes si va después del corte');
        $this->assertSame('2027-01-05', card_due_date($day('2026-12-15'), 5)->format('Y-m-d'));
    }

    public function testStatementLeavesOutWhatWasSpentAfterTheCut(): void
    {
        $this->spend(1000, '2026-03-01');
        $this->spend(200, '2026-03-18');
        $c = $this->cycle('2026-03-20');
        $this->assertSame('pending', $c['status']);
        $this->assertSame(['2026-03-15', 1000.0, 200.0], [$c['statement']['cut'], $c['statement']['balance']['DOP'], $c['spent']['DOP']]);
        $this->assertSame(['2026-04-05', '2026-04-15'], [$c['pay_by'], $c['next_cut']]);
        $this->assertSame([], $c['messages']);
    }

    public function testWarnsOnlyAboutTheDueDateNeverAboutTheCut(): void
    {
        $this->spend(1000, '2026-03-01');
        $this->assertSame([['level' => 'warn', 'text' => 'Vence en 3 días (5 abr): faltan RD$ 1,000.00.']], $this->cycle('2026-04-02')['messages']);
        $this->assertSame([], $this->cycle('2026-03-14')['messages'], 'víspera del corte y sin deuda vencida: nada que avisar');
    }

    public function testOverdueStaysUntilAPaymentIsRegistered(): void
    {
        $this->spend(1000, '2026-03-01');
        $this->assertSame('due_soon', $this->cycle('2026-04-05')['status'], 'el último día todavía no está vencido');
        $c = $this->cycle('2026-04-06');
        $this->assertSame('overdue', $c['status']);
        $this->assertSame('El pago venció el 5 abr: faltan RD$ 1,000.00. Registra el pago.', $c['messages'][0]['text']);
        $this->assertSame('overdue', $this->cycle('2026-04-20')['status'], 'sigue en rojo aunque ya pasó otro corte');

        $this->pay(100, '2026-04-21');
        $c = $this->cycle('2026-04-22');
        $this->assertNotSame('overdue', $c['status']);
        $this->assertSame(900.0, $c['statement']['pending']['DOP']);
    }

    public function testAPartialOrFullPaymentAfterTheDueDate(): void
    {
        $this->spend(1000, '2026-03-01');
        $this->pay(400, '2026-04-06');
        $c = $this->cycle('2026-04-07');
        $this->assertSame('partial', $c['status']);
        $this->assertSame([['level' => 'warn', 'text' => 'La fecha límite fue el 5 abr y quedan RD$ 600.00 sin pagar.']], $c['messages']);
        $this->pay(600, '2026-04-07');
        $c = $this->cycle('2026-04-07');
        $this->assertSame(['ok', [], 1000.0, 1000.0], [$c['status'], $c['messages'], $c['statement']['balance']['DOP'], $c['statement']['paid']['DOP']]);
    }

    public function testAReturnThatCoversTheStatementLeavesNothingToClaim(): void
    {
        $this->spend(1000, '2026-03-01');
        card_credit($this->pdo, $this->uid, $this->card, 'DOP', 1000, null, '2026-03-20', 'devolución', null);
        $this->assertSame('ok', $this->cycle('2026-04-06')['status']);
    }

    public function testTheDebtTheCardCameWithCountsButNotForDatesBeforeItExisted(): void
    {
        $id = (int) card_create($this->pdo, $this->uid, 'Nueva', 'credit_card', null, null, 0, 500, '15', '5')['id'];
        $this->pdo->prepare("UPDATE accounts SET created_at = '2026-03-20 10:00:00' WHERE id = ?")->execute([$id]);
        $this->pdo->prepare("UPDATE transactions SET date = '2026-03-20' WHERE account_id = ?")->execute([$id]);
        $this->card = $id;
        $this->assertSame(['pending', 500.0], [$this->cycle('2026-03-21')['status'], $this->cycle('2026-03-21')['statement']['balance']['DOP']]);
        $this->assertSame('overdue', $this->cycle('2026-04-06')['status']);

        $this->pdo->prepare("UPDATE accounts SET created_at = '2026-04-10 10:00:00' WHERE id = ?")->execute([$id]);
        $c = $this->cycle('2026-04-11');
        $this->assertSame(['ok', null], [$c['status'], $c['statement']], 'su fecha límite pasó antes de registrarla');
    }

    public function testInicioListsTheWarningsMostUrgentFirst(): void
    {
        $this->spend(1000, '2026-03-01');
        $alerts = card_alerts($this->pdo, $this->uid, new DateTimeImmutable('2026-04-14'));
        $this->assertSame(['danger'], array_column($alerts, 'level'), 'el corte del día siguiente no genera aviso');
        $this->assertSame('Visa', $alerts[0]['name']);
        $this->assertArrayHasKey('card_alerts', dash_summary($this->pdo, $this->uid, '2026-04-01', '2026-04-30'));
    }

    public function testOnlyCreditCardsCanBeAddedAndTheDatesAreValidated(): void
    {
        $refused = function (callable $do): string {
            try { $do(); } catch (ApiException $e) { return $e->getMessage(); }
            return '';
        };
        $u = $this->uid;
        $this->assertSame(CARD_DEBIT_HELP, $refused(fn() => card_create($this->pdo, $u, 'D', 'debit_card', null, null)));
        $this->assertSame(CARD_DEBIT_HELP, $refused(fn() => card_update($this->pdo, $u, $this->card, 'Visa', 'debit_card', null, null)));
        foreach ([['15', ''], ['0', '5'], ['32', '5'], ['1.5', '5']] as [$cut, $due]) {
            $this->assertNotSame('', $refused(fn() => card_update($this->pdo, $u, $this->card, 'Visa', 'credit_card', null, null, $cut, $due)), "$cut/$due");
        }
        card_update($this->pdo, $u, $this->card, 'Visa', 'credit_card', null, null);   // sin fechas en la petición: se conservan
        $this->assertNotNull(card_list($this->pdo, $u)['cards'][0]['cycle']);
        card_update($this->pdo, $u, $this->card, 'Visa', 'credit_card', null, null, '', '');
        $this->assertNull(card_list($this->pdo, $u)['cards'][0]['cycle']);

        $old = $this->makeDebitCard($u, 'Antigua');
        card_update($this->pdo, $u, $old, 'Antigua 2', 'debit_card', null, null, '', '');   // las que existían se siguen editando
        card_update($this->pdo, $u, $old, 'Ahora crédito', 'credit_card', null, null, '10', '2');
        $this->assertSame(10, (int) $this->pdo->query("SELECT cut_day FROM accounts WHERE id = $old")->fetchColumn());
    }
}
