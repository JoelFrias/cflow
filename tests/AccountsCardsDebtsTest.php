<?php
class AccountsCardsDebtsTest extends DbTestCase
{
    private function card(int $u, string $type = 'credit_card', $lim_usd = null, $lim_dop = null): int
    {
        return (int) card_create($this->pdo, $u, 'Visa', $type, $lim_usd, $lim_dop)['id'];
    }
    private function cardRow(int $c): array { return $this->pdo->query("SELECT balance_usd, balance_dop FROM accounts WHERE id = $c")->fetch(PDO::FETCH_ASSOC); }
    private function debt(int $u, float $total = 1000): int { return debt_create($this->pdo, $u, 'Banco', $total, 0, null); }

    // ── Cuentas ──
    public function testAccountLifecycleAndRules(): void
    {
        $u = $this->makeUser();
        $a = account_create($this->pdo, $u, 'Caja', 'cash', 'DOP', 100);
        $this->assertSame('RD$', $a['symbol']);
        foreach ([['', 'cash', 'DOP', 0], ['x', 'credit_card', 'DOP', 0], ['x', 'cash', 'XXX', 0], ['x', 'cash', 'DOP', -1]] as [$n, $t, $c, $b]) {
            try { account_create($this->pdo, $u, $n, $t, $c, $b); $this->fail('aceptó datos inválidos'); } catch (ApiException $e) { $this->assertTrue(true); }
        }
        $upd = account_update($this->pdo, $u, (int) $a['id'], 'Caja 2', 'wallet', 'DOP');
        $this->assertSame('Caja 2', $upd['name']);
        $this->assertSame('Caja 2', account_delete_after_zero($this, $u, (int) $a['id']));
    }

    public function testInitialBalanceIsAnAuditableMovementOutsideReports(): void
    {
        $u = $this->makeUser();
        $a = account_create($this->pdo, $u, 'Caja', 'cash', 'DOP', 250);
        $t = $this->pdo->query("SELECT type, kind, excluded_from_reports, amount FROM transactions")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['income', 'opening_balance', 1, '250.00'], array_values($t));
        $id = (int) $this->pdo->query("SELECT id FROM transactions")->fetchColumn();
        try { tx_delete($this->pdo, $u, $id); $this->fail('borró el saldo inicial'); } catch (ApiException $e) { $this->assertStringContainsString('saldo inicial', $e->getMessage()); }
        account_create($this->pdo, $u, 'Vacía', 'cash', 'DOP', 0);
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn());
    }

    public function testCardInitialBalanceIsAnOpeningMovementOutsideReports(): void
    {
        $u = $this->makeUser();
        $c = (int) card_create($this->pdo, $u, 'Gold', 'credit_card', '1000', '70000', '29.99', '67656.75')['id'];
        $this->assertSame(['29.99', '67656.75'], array_values($this->cardRow($c)));
        $rows = $this->pdo->query("SELECT type, kind, excluded_from_reports, original_currency, amount, converted_amount_dop FROM transactions ORDER BY original_currency")->fetchAll(PDO::FETCH_NUM);
        $this->assertSame([['expense', 'opening_balance', 1, 'DOP', '67656.75', '67656.75'], ['expense', 'opening_balance', 1, 'USD', '29.99', null]], $rows);
        // un balance inicial mayor al límite no bloquea, y sin balance inicial no se crean movimientos
        $z = (int) card_create($this->pdo, $u, 'Vacía', 'credit_card', null, null)['id'];
        $this->assertSame(['0.00', '0.00'], array_values($this->cardRow($z)));
        $this->assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn());
        try { card_create($this->pdo, $u, 'Mala', 'credit_card', null, null, '-5', 0); $this->fail('aceptó negativo'); } catch (ApiException $e) { $this->assertStringContainsString('negativa', $e->getMessage()); }
    }

    public function testAccountCurrencyLockedWithMovementsAndDeleteNeedsZeroBalance(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 50);
        try { account_delete($this->pdo, $u, $a); $this->fail('borró con saldo'); } catch (ApiException $e) { $this->assertStringContainsString('tiene saldo', $e->getMessage()); }
        tx_create($this->pdo, $u, tx_read_input($this->pdo, $u, $this->input(['account_id' => $a, 'amount' => '10'])));
        try { account_update($this->pdo, $u, $a, 'x', 'cash', 'USD'); $this->fail('cambió moneda'); } catch (ApiException $e) { $this->assertStringContainsString('movimientos', $e->getMessage()); }
    }

    public function testCannotTouchOthersOrCardsAsAccounts(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser(); $mine = $this->makeAccount($u); $card = $this->card($u);
        foreach ([[$o, $mine], [$u, $card]] as [$who, $id]) {
            try { account_update($this->pdo, $who, $id, 'x', 'cash', 'DOP'); $this->fail(); } catch (ApiException $e) { $this->assertTrue(true); }
            try { account_delete($this->pdo, $who, $id); $this->fail(); } catch (ApiException $e) { $this->assertTrue(true); }
        }
    }

    // ── Tarjetas ──
    public function testCardExpenseLimitAndDelete(): void
    {
        $u = $this->makeUser(); $c = $this->card($u, 'credit_card', 100, 1000);
        card_expense($this->pdo, $u, $c, 'USD', 40, 2400, date('Y-m-d'), 'x', null);
        card_expense($this->pdo, $u, $c, 'DOP', 300, null, date('Y-m-d'), 'y', null);
        $this->assertSame(['40.00', '300.00'], array_values($this->cardRow($c)));
        // pasarse del límite NO bloquea: se registra y avisa (la UI pide confirmación antes)
        $this->assertTrue(card_expense($this->pdo, $u, $c, 'USD', 70, 4000, date('Y-m-d'), 'sobre el límite', null));
        $this->assertFalse(card_expense($this->pdo, $u, $c, 'DOP', 1, null, date('Y-m-d'), 'dentro del límite', null));
        $this->assertSame(['110.00', '301.00'], array_values($this->cardRow($c)));
        $this->pdo->exec("DELETE FROM transactions WHERE description IN ('sobre el límite','dentro del límite')");
        $this->pdo->exec("UPDATE accounts SET balance_usd = 40, balance_dop = 300 WHERE id = $c");
        // un gasto en USD sobre la tarjeta NO pide equivalente en RD$ (queda sin equivalente)
        card_expense($this->pdo, $u, $c, 'USD', 5, null, date('Y-m-d'), 'sin equivalente', null);
        $this->assertSame(['45.00', '300.00'], array_values($this->cardRow($c)));
        $this->assertNull($this->pdo->query("SELECT converted_amount_dop FROM transactions WHERE description = 'sin equivalente'")->fetchColumn());
        try { card_delete($this->pdo, $u, $c); $this->fail('borró con deuda'); } catch (ApiException $e) { $this->assertTrue(true); }
    }

    public function testPayCardMovesMoneyAndIsReversible(): void
    {
        $u = $this->makeUser(); $acc = $this->makeAccount($u, 'DOP', 5000); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'USD', 40, 2400, date('Y-m-d'), '', null);
        card_expense($this->pdo, $u, $c, 'DOP', 300, null, date('Y-m-d'), '', null);
        $total = card_pay($this->pdo, $u, $c, $acc, 25, 300, 1500, date('Y-m-d'));
        $this->assertSame(1800.0, $total);
        $this->assertSame(3200.0, $this->balance($acc));
        $this->assertSame(['15.00', '0.00'], array_values($this->cardRow($c)));
        $row = $this->pdo->query("SELECT id, kind, excluded_from_reports FROM transactions WHERE kind = 'card_payment'")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(1, (int) $row['excluded_from_reports']);

        card_delete_transaction($this->pdo, $u, $c, (int) $row['id']);
        $this->assertSame(5000.0, $this->balance($acc));
        $this->assertSame(['40.00', '300.00'], array_values($this->cardRow($c)));
    }

    public function testPayUsdDebtWithUsdAccountNeedsNoEquivalent(): void
    {
        $u = $this->makeUser(); $usd = $this->makeAccount($u, 'USD', 500); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'USD', 40, null, date('Y-m-d'), '', null);
        $total = card_pay($this->pdo, $u, $c, $usd, 25, 0, 0, date('Y-m-d'));      // 1 a 1, sin equivalente
        $this->assertSame(25.0, $total);
        $this->assertSame(475.0, $this->balance($usd));
        $this->assertSame(['15.00', '0.00'], array_values($this->cardRow($c)));
        $row = $this->pdo->query("SELECT id, original_currency FROM transactions WHERE kind = 'card_payment'")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('USD', $row['original_currency']);
        card_delete_transaction($this->pdo, $u, $c, (int) $row['id']);
        $this->assertSame(500.0, $this->balance($usd));
        $this->assertSame(['40.00', '0.00'], array_values($this->cardRow($c)));
    }

    public function testPayDopDebtWithUsdAccountNeedsEquivalent(): void
    {
        $u = $this->makeUser(); $usd = $this->makeAccount($u, 'USD', 500); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'DOP', 6000, null, date('Y-m-d'), '', null);
        try { card_pay($this->pdo, $u, $c, $usd, 0, 6000, 0, date('Y-m-d')); $this->fail('sin equivalente'); }
        catch (ApiException $e) { $this->assertStringContainsString('equivalente', $e->getMessage()); }
        $total = card_pay($this->pdo, $u, $c, $usd, 0, 6000, 100, date('Y-m-d'));  // se debitan US$100
        $this->assertSame(100.0, $total);
        $this->assertSame(400.0, $this->balance($usd));
        $this->assertSame(['0.00', '0.00'], array_values($this->cardRow($c)));
    }

    public function testMixedCurrencyPaymentFromDopAccount(): void
    {
        $u = $this->makeUser(); $dop = $this->makeAccount($u, 'DOP', 10000); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'USD', 50, null, date('Y-m-d'), '', null);
        card_expense($this->pdo, $u, $c, 'DOP', 400, null, date('Y-m-d'), '', null);
        $this->assertSame(3400.0, card_pay($this->pdo, $u, $c, $dop, 50, 400, 3000, date('Y-m-d')));   // 400 (1:1) + 3000 por los US$50
        $this->assertSame(6600.0, $this->balance($dop));
        $this->assertSame(['0.00', '0.00'], array_values($this->cardRow($c)));
        // equivalente sin parte en otra moneda: rechazado
        card_expense($this->pdo, $u, $c, 'DOP', 100, null, date('Y-m-d'), '', null);
        try { card_pay($this->pdo, $u, $c, $dop, 0, 100, 50, date('Y-m-d')); $this->fail('equivalente sobrante'); } catch (ApiException $e) { $this->assertTrue(true); }
    }

    public function testPayCardValidations(): void
    {
        $u = $this->makeUser(); $acc = $this->makeAccount($u, 'DOP', 100); $usd = $this->makeAccount($u, 'USD', 100); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'DOP', 50, null, date('Y-m-d'), '', null);
        $bad = [[$acc, 0, 60, 0], [$acc, 0, 0, 0], [$acc, 5, 0, 0], [$usd, 0, 10, 0], [$c, 0, 10, 0], [$acc, 0, 500, 0], [$acc, 0, 60, 0], [$usd, 0, 0, 0]];
        foreach ($bad as [$from, $pu, $pd, $dfu]) {
            try { card_pay($this->pdo, $u, $c, $from, $pu, $pd, $dfu, date('Y-m-d')); $this->fail('aceptó pago inválido'); } catch (ApiException $e) { $this->assertTrue(true); }
        }
        $this->assertSame(100.0, $this->balance($acc));
        $this->assertSame(['0.00', '50.00'], array_values($this->cardRow($c)));
    }

    public function testCannotDeleteExpenseAlreadyPaid(): void
    {
        $u = $this->makeUser(); $acc = $this->makeAccount($u, 'DOP', 1000); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'DOP', 300, null, date('Y-m-d'), '', null);
        card_pay($this->pdo, $u, $c, $acc, 0, 300, 0, date('Y-m-d'));
        $exp = (int) $this->pdo->query("SELECT id FROM transactions WHERE type='expense' AND kind='normal'")->fetchColumn();
        try { card_delete_transaction($this->pdo, $u, $c, $exp); $this->fail('dejó saldo negativo'); }
        catch (ApiException $e) { $this->assertStringContainsString('ya pagaste', $e->getMessage()); }
        $this->assertSame(['0.00', '0.00'], array_values($this->cardRow($c)));
        $this->assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn());
    }

    public function testCardCreditAndOwnership(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser(); $c = $this->card($u);
        card_expense($this->pdo, $u, $c, 'DOP', 200, null, date('Y-m-d'), '', null);
        card_credit($this->pdo, $u, $c, 'DOP', 50, null, date('Y-m-d'), 'cashback', null);
        $this->assertSame(['0.00', '150.00'], array_values($this->cardRow($c)));
        foreach ([fn() => card_expense($this->pdo, $o, $c, 'DOP', 1, null, date('Y-m-d'), '', null), fn() => card_delete($this->pdo, $o, $c)] as $f) {
            try { $f(); $this->fail('operó tarjeta ajena'); } catch (ApiException $e) { $this->assertTrue(true); }
        }
    }

    // ── Pagos de deuda ──
    public function testDebtPaymentMovesMoneyAndReverts(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 1000); $d = $this->debt($u, 600);
        $r = debt_pay($this->pdo, $u, $d, $a, 250, '2026-01-01');
        $this->assertSame(750.0, $this->balance($a));
        $this->assertSame(350.0, $r['pending']);
        $this->assertSame('debt_payment', $this->pdo->query("SELECT kind FROM transactions")->fetchColumn());

        $r2 = debt_pay($this->pdo, $u, $d, $a, 350, '2026-01-02');
        $this->assertTrue($r2['is_fully_paid']);
        debt_delete_payment($this->pdo, $u, $r2['debt_payment_id']);
        $this->assertSame('pending', $this->pdo->query("SELECT status FROM debts WHERE id = $d")->fetchColumn());
        $this->assertSame(750.0, $this->balance($a));

        $n = debt_delete($this->pdo, $u, $d);
        $this->assertSame(1, $n);
        $this->assertSame(1000.0, $this->balance($a));
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn());
    }

    public function testDebtPaymentRules(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 100); $usd = $this->makeAccount($u, 'USD', 999); $card = $this->card($u); $theirs = $this->makeAccount($o, 'DOP', 999);
        $d = $this->debt($u, 500);
        foreach ([[$a, 200], [$usd, 10], [$card, 10], [$theirs, 10], [$a, 600], [$a, 0]] as [$acc, $amt]) {
            try { debt_pay($this->pdo, $u, $d, $acc, $amt, '2026-01-01'); $this->fail("aceptó cuenta $acc monto $amt"); } catch (ApiException $e) { $this->assertTrue(true); }
        }
        try { debt_pay($this->pdo, $o, $d, $theirs, 10, '2026-01-01'); $this->fail('deuda ajena'); } catch (ApiException $e) { $this->assertTrue(true); }
        $this->assertSame(100.0, $this->balance($a));
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM debt_payments")->fetchColumn());
    }

    public function testCardPaymentRejectsDopForUsdWithoutUsdAmount(): void
    {
        $u = $this->makeUser();
        $acc = $this->makeAccount($u, 'DOP', 1000);
        $card = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', '500', '5000')['id'];
        try {
            card_pay($this->pdo, $u, $card, $acc, 0, 100, 300, date('Y-m-d'));
            $this->fail('aceptó DOP-para-USD sin monto en USD');
        } catch (ApiException $e) {
            $this->assertSame(1000.0, $this->balance($acc));   // no se debitó nada
        }
    }
}

/** Ajusta el saldo a 0 y elimina (el saldo inicial 100 impide borrar). */
function account_delete_after_zero(PHPUnit\Framework\TestCase $t, int $u, int $id): string
{
    global $pdo;
    $pdo->exec("UPDATE accounts SET balance = 0 WHERE id = $id");
    return account_delete($pdo, $u, $id);
}
