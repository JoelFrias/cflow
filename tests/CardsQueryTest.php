<?php
/** card_list / card_history (movidos desde ajax/cards.php en E5): totales, avisos de límite, filtros y saldo acumulado. */
class CardsQueryTest extends DbTestCase
{
    private const EXP = 5;
    private const INC = 1;

    private function setBalances(int $card, float $usd, float $dop): void
    {
        $this->pdo->prepare("UPDATE accounts SET balance_usd = ?, balance_dop = ? WHERE id = ?")->execute([$usd, $dop, $card]);
    }

    // ── card_list ────────────────────────────────────────────────────────────────────────────────

    public function testListTotalsAndLimitWarnings(): void
    {
        $u = $this->makeUser();
        $visa  = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '1000')['id'];
        $mc    = (int) card_create($this->pdo, $u, 'MC', 'credit_card', null, '1000')['id'];
        $debit = $this->makeDebitCard($u);
        $this->setBalances($visa, 1000, 850);    // US$ al 100 % (aviso y sobre el límite), RD$ al 85 % (aviso)
        $this->setBalances($mc, 0, 500);         // 50 %: sin aviso
        $this->setBalances($debit, 0, 400);      // sin límites: nunca avisa

        $r = card_list($this->pdo, $u);
        $this->assertSame(['Débito', 'MC', 'Visa'], array_column($r['cards'], 'name'), 'por nombre');
        $this->assertSame([1000.0, 1750.0, 1000.0, 2000.0], [$r['total_balance_usd'], $r['total_balance_dop'], $r['total_limit_usd'], $r['total_limit_dop']]);
        $this->assertSame([['name' => 'Visa', 'currency' => 'USD', 'percent' => 100.0], ['name' => 'Visa', 'currency' => 'DOP', 'percent' => 85.0]], $r['cards_near_limit']);
        $this->assertSame([['name' => 'Visa', 'currency' => 'USD', 'percent' => 100.0]], $r['cards_over_limit']);
    }

    public function testTheColorIsKeptUntilAnotherIsChosen(): void
    {
        $u = $this->makeUser();
        $c = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, null)['id'];
        $color = fn() => card_list($this->pdo, $u)['cards'][0]['color'];
        $edit  = fn(mixed $value = null) => card_update($this->pdo, $u, $c, 'Visa', 'credit_card', null, null, null, null, $value);

        $this->assertNull($color(), 'automático mientras no se elija');
        $edit('7');
        $edit();                                  // sin color en la petición: se conserva
        $this->assertSame(7, (int) $color());
        foreach (['0', '13', 'rojo', '1.5'] as $bad) {
            try { $edit($bad); $this->fail("aceptó $bad"); } catch (ApiException $e) { $this->assertSame('Color no válido.', $e->getMessage()); }
        }
        $edit('');
        $this->assertNull($color(), 'vacío vuelve al automático');
    }

    public function testExactlyEightyPercentIsNotAWarning(): void
    {
        $u = $this->makeUser();
        $c = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, '1000')['id'];
        $this->setBalances($c, 0, 800);
        $this->assertSame([], card_list($this->pdo, $u)['cards_near_limit'], 'el aviso es estrictamente > 80 %');
        $this->setBalances($c, 0, 800.01);
        $this->assertCount(1, card_list($this->pdo, $u)['cards_near_limit']);
        $this->setBalances($c, 0, 1500);
        $over = card_list($this->pdo, $u)['cards_over_limit'];
        $this->assertSame(150.0, $over[0]['percent']);
    }

    public function testListOffersPayAccountsAndCategoriesOfTheUserOnly(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $bank = account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 10)['id'];
        $usd  = account_create($this->pdo, $u, 'Dólares', 'cash', 'USD', 10)['id'];
        account_create($this->pdo, $u, 'Billetera', 'wallet', 'DOP', 10);
        account_create($this->pdo, $o, 'Ajena', 'bank', 'DOP', 10);
        card_create($this->pdo, $u, 'Visa', 'credit_card', null, '1000');
        category_create($this->pdo, $u, 'Mía gasto', 'expense', null);
        category_create($this->pdo, $u, 'Mía ingreso', 'income', null);
        category_create($this->pdo, $o, 'Ajena gasto', 'expense', null);
        $off = category_create($this->pdo, $u, 'Apagada', 'expense', null)['id'];
        $this->pdo->prepare("UPDATE categories SET is_active = 0 WHERE id = ?")->execute([$off]);

        $r = card_list($this->pdo, $u);
        $this->assertEqualsCanonicalizing([$bank, $usd], array_map('intval', array_column($r['pay_accounts'], 'id')), 'solo efectivo/banco en RD$ o US$, sin tarjetas ni billeteras');
        $exp = array_column($r['categories'], 'name');
        $inc = array_column($r['income_categories'], 'name');
        $this->assertSame('Mía gasto', $exp[0], 'las del usuario primero, luego las del sistema');
        $this->assertContains('Alimentación', $exp);
        $this->assertNotContains('Ajena gasto', $exp);
        $this->assertNotContains('Apagada', $exp);
        $this->assertNotContains('Ajuste en contra', $exp, 'las internas de ajuste no se ofrecen');
        $this->assertNotContains('Pago de deuda', $exp);
        $this->assertSame('Mía ingreso', $inc[0]);
        $this->assertContains('Salario', $inc);
        $this->assertNotContains('Ajuste a favor', $inc);
    }

    public function testListOfAUserWithoutCards(): void
    {
        $r = card_list($this->pdo, $this->makeUser());
        $this->assertSame([[], 0.0, 0.0, [], []], [$r['cards'], $r['total_balance_dop'], $r['total_limit_dop'], $r['cards_near_limit'], $r['cards_over_limit']]);
    }

    // ── card_history ─────────────────────────────────────────────────────────────────────────────

    /** Visa con: gasto 300 (03-01), crédito 50 (03-05), pago 200 (03-10), gasto 25 (03-12) → deuda actual RD$ 75. */
    private function visaWithHistory(): array
    {
        $u = $this->makeUser();
        $bank = account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 10000)['id'];
        $c = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '50000')['id'];
        card_expense($this->pdo, $u, $c, 'DOP', 300, null, '2026-03-01', 'Cena', self::EXP);
        card_credit($this->pdo, $u, $c, 'DOP', 50, null, '2026-03-05', 'Devolución', self::INC);
        card_pay($this->pdo, $u, $c, (int) $bank, 0, 200, 0, '2026-03-10');
        card_expense($this->pdo, $u, $c, 'DOP', 25, null, '2026-03-12', 'Café', self::EXP);
        return [$u, $c];
    }

    public function testHistoryIsNewestFirstWithBalanceAfterEachMovement(): void
    {
        [$u, $c] = $this->visaWithHistory();
        $r = card_history($this->pdo, $u, $c);
        $this->assertSame('Visa', $r['card_name']);
        $rows = $r['transactions'];
        $this->assertSame(['expense', 'payment', 'credit', 'expense'], array_column($rows, 'row_type'));
        $this->assertSame(['2026-03-12', '2026-03-10', '2026-03-05', '2026-03-01'], array_column($rows, 'date'));
        $this->assertSame([75.0, 50.0, 250.0, 300.0], array_column($rows, 'balance_after'), 'deuda de la tarjeta justo después de cada movimiento');
        $this->assertSame(['RD$', 'RD$', 'RD$', 'RD$'], array_column($rows, 'currency_symbol'));
        $this->assertSame('RD$', $rows[1]['balance_symbol']);
        $this->assertSame('Café', $rows[0]['description']);
        $this->assertSame('Alimentación', $rows[0]['category_name']);
    }

    public function testHistoryKeepsUsdAndDopBalancesSeparate(): void
    {
        [$u, $c] = $this->visaWithHistory();
        card_expense($this->pdo, $u, $c, 'USD', 10, 600, '2026-03-15', 'Dólares', self::EXP);
        $rows = card_history($this->pdo, $u, $c)['transactions'];
        $this->assertSame('USD', $rows[0]['currency']);
        $this->assertSame('$', $rows[0]['currency_symbol']);
        $this->assertSame(10.0, $rows[0]['balance_after']);
        $this->assertSame([75.0, 50.0, 250.0, 300.0], array_column(array_slice($rows, 1), 'balance_after'), 'el gasto en US$ no altera el saldo en RD$');
    }

    public function testHistoryFilters(): void
    {
        [$u, $c] = $this->visaWithHistory();
        $kinds = fn(string $type = '', string $from = '', string $to = '') => array_column(card_history($this->pdo, $u, $c, $from, $to, $type)['transactions'], 'row_type');
        $this->assertSame(['expense', 'expense'], $kinds('expense'), 'gastos directos: el pago no es un gasto de la tarjeta');
        $this->assertSame(['credit'], $kinds('credit'));
        $this->assertSame(['payment'], $kinds('payment'));
        $this->assertCount(4, $kinds('cualquier-cosa'), 'un tipo desconocido muestra todo');
        $this->assertSame(['payment', 'credit'], $kinds('', '2026-03-05', '2026-03-10'), 'las fechas son inclusivas (más reciente primero)');
        $this->assertSame(['expense'], $kinds('', '2026-03-11'));
        $this->assertSame([], $kinds('', '2099-01-01'));
    }

    public function testHistoryRejectsInvalidMissingAndForeignCards(): void
    {
        [$u, $c] = $this->visaWithHistory();
        $other = $this->makeUser();
        $bank = $this->makeAccount($u, 'DOP', 5);
        foreach ([[$u, 0, 'inválido'], [$u, 999999999, 'no encontrada'], [$other, $c, 'no encontrada'], [$u, $bank, 'no encontrada']] as [$who, $id, $msg]) {
            try { card_history($this->pdo, $who, $id); $this->fail("aceptó la tarjeta $id"); }
            catch (ApiException $e) { $this->assertStringContainsString($msg, $e->getMessage()); }
        }
    }

    public function testHistoryNeverShowsMovementsOfAnotherUser(): void
    {
        [$u, $c] = $this->visaWithHistory();
        [$o, $oc] = $this->visaWithHistory();
        $this->assertCount(4, card_history($this->pdo, $u, $c)['transactions']);
        $this->assertCount(4, card_history($this->pdo, $o, $oc)['transactions']);
    }

    public function testHistoryIsCappedAtTwoHundredRows(): void
    {
        $u = $this->makeUser();
        $c = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, null)['id'];
        $this->pdo->beginTransaction();
        $ins = $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, amount, original_amount, original_currency, card_currency, converted_amount_dop, date, description)
                                    VALUES (?, ?, ?, 'expense', 1, 1, 'DOP', 'DOP', 1, ?, 'x')");
        for ($i = 0; $i < 205; $i++) $ins->execute([$u, $c, self::EXP, date('Y-m-d', strtotime("2026-01-01 +{$i} days"))]);
        $this->pdo->commit();
        $this->assertCount(200, card_history($this->pdo, $u, $c)['transactions']);
    }
}
