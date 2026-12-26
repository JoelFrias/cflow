<?php
class AdjustmentsTest extends DbTestCase
{
    private function cardRow(int $c): array { return $this->pdo->query("SELECT balance_usd, balance_dop FROM accounts WHERE id = $c")->fetch(PDO::FETCH_ASSOC); }

    public function testAccountAdjustmentMovesBalanceAndIsOutsideReports(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000);
        $r = adjust_account($this->pdo, $u, $a, '1250.50', date('Y-m-d'), 'Conté el efectivo');
        $this->assertSame(250.50, $r['delta']);
        $this->assertSame(1250.50, $this->balance($a));

        $t = $this->pdo->query("SELECT type, kind, excluded_from_reports, amount, description FROM transactions")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['income', 'normal', 1, '250.50', 'Conté el efectivo'], array_values($t));

        $r = adjust_account($this->pdo, $u, $a, 1000, date('Y-m-d'));   // bajar = ajuste en contra
        $this->assertSame(-250.50, $r['delta']);
        $this->assertSame(1000.0, $this->balance($a));
        $this->assertSame('expense', $this->pdo->query("SELECT type FROM transactions ORDER BY id DESC LIMIT 1")->fetchColumn());
    }

    public function testAdjustmentDoesNotCountInDashboardKpisNorTrend(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000);
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => 1, 'amount' => '100']);
        adjust_account($this->pdo, $u, $a, 5000, date('Y-m-d'));

        // lo que usan los KPI/categorías/flujo: excluded_from_reports = 0
        $inc = (float) $this->pdo->query("SELECT COALESCE(SUM(converted_amount_dop),0) FROM transactions WHERE user_id = $u AND type = 'income' AND excluded_from_reports = 0")->fetchColumn();
        $this->assertSame(100.0, $inc);
        // la tendencia de balance tampoco ve el ajuste
        $net = dash_net_by_day($this->pdo, $u, date('Y-m-d', strtotime('-5 days')));
        $this->assertSame([date('Y-m-d') => 100.0], $net);
        $this->assertSame(5000.0, $this->balance($a));   // el balance total sí refleja el saldo real
    }

    public function testAccountAdjustmentValidation(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 100);
        $other = $this->makeAccount($o, 'DOP', 100);
        $card = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, null)['id'];
        $bad = [
            [$a, '100',  'igual al actual'],
            [$a, '-5',   'negativo'],
            [$other, '5', 'no encontrada'],
            [$card, '5', 'tarjetas'],
        ];
        foreach ($bad as [$id, $val, $msg]) {
            try { adjust_account($this->pdo, $u, $id, $val, date('Y-m-d')); $this->fail("aceptó $val en $id"); }
            catch (ApiException $e) { $this->assertStringContainsString($msg, $e->getMessage()); }
        }
        try { adjust_account($this->pdo, $u, $a, '200', '2026-13-40'); $this->fail('fecha inválida'); } catch (ApiException $e) { $this->assertStringContainsString('fecha', $e->getMessage()); }
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE category_id IN (3, 4)")->fetchColumn());
    }

    public function testUsdAccountAdjustmentNeedsNoEquivalent(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'USD', 50);
        adjust_account($this->pdo, $u, $a, 80, date('Y-m-d'));
        $t = $this->pdo->query("SELECT original_currency, converted_amount_dop FROM transactions")->fetch(PDO::FETCH_NUM);
        $this->assertSame(['USD', null], $t);
        $this->assertSame(80.0, $this->balance($a));
    }

    public function testCardDebtAdjustmentPerCurrency(): void
    {
        $u = $this->makeUser();
        $c = (int) card_create($this->pdo, $u, 'Gold', 'credit_card', '1000', '70000', '10', '500')['id'];
        $r = adjust_card($this->pdo, $u, $c, 'DOP', '67656.75', date('Y-m-d'), 'Según el estado');
        $this->assertSame(67156.75, $r['delta']);
        $this->assertSame(['10.00', '67656.75'], array_values($this->cardRow($c)));   // se pasa del límite y NO bloquea

        adjust_card($this->pdo, $u, $c, 'USD', 4, date('Y-m-d'));                     // bajar la deuda en USD
        $this->assertSame(['4.00', '67656.75'], array_values($this->cardRow($c)));
        $rows = $this->pdo->query("SELECT type, original_currency, excluded_from_reports FROM transactions WHERE description <> 'Saldo inicial' ORDER BY id")->fetchAll(PDO::FETCH_NUM);
        $this->assertSame([['expense', 'DOP', 1], ['income', 'USD', 1]], $rows);

        try { adjust_card($this->pdo, $u, $c, 'EUR', 1, date('Y-m-d')); $this->fail('moneda'); } catch (ApiException $e) { $this->assertStringContainsString('Moneda', $e->getMessage()); }
        try { adjust_card($this->pdo, $u, $c, 'USD', -1, date('Y-m-d')); $this->fail('negativa'); } catch (ApiException $e) { $this->assertStringContainsString('negativa', $e->getMessage()); }
    }

    public function testListAndRevert(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000);
        $c = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, null)['id'];
        $r1 = adjust_account($this->pdo, $u, $a, 1300, date('Y-m-d'));
        $r2 = adjust_card($this->pdo, $u, $c, 'DOP', 900, date('Y-m-d'));
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'amount' => '10']);   // movimiento normal: no aparece

        $list = adjust_list($this->pdo, $u);
        $this->assertCount(2, $list);
        $byId = array_column($list, null, 'id');
        $this->assertSame(300.0, $byId[$r1['id']]['delta']);     // cuenta: +300
        $this->assertSame(900.0, $byId[$r2['id']]['delta']);     // tarjeta: la deuda sube 900
        $this->assertTrue($byId[$r2['id']]['is_card']);

        adjust_revert($this->pdo, $u, $r2['id']);
        $this->assertSame(['0.00', '0.00'], array_values($this->cardRow($c)));
        adjust_revert($this->pdo, $u, $r1['id']);
        $this->assertSame(990.0, $this->balance($a));            // 1000 − 10 del gasto normal
        $this->assertCount(0, adjust_list($this->pdo, $u));
    }

    public function testRevertCannotLeaveNegativeBalanceOrTouchNormalTransactions(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 100);
        $r = adjust_account($this->pdo, $u, $a, 500, date('Y-m-d'));
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'amount' => '450']);   // saldo 50
        try { adjust_revert($this->pdo, $u, $r['id']); $this->fail('dejó saldo negativo'); } catch (ApiException $e) { $this->assertStringContainsString('negativo', $e->getMessage()); }
        $this->assertSame(50.0, $this->balance($a));

        $normal = (int) $this->pdo->query("SELECT id FROM transactions WHERE category_id = 5")->fetchColumn();
        try { adjust_revert($this->pdo, $u, $normal); $this->fail('revirtió una transacción normal'); } catch (ApiException $e) { $this->assertStringContainsString('no encontrado', $e->getMessage()); }
    }

    public function testAdjustmentsCannotBeEditedOrDeletedFromTransactionsOrCards(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 100);
        $c = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, null)['id'];
        $r1 = adjust_account($this->pdo, $u, $a, 300, date('Y-m-d'));
        $r2 = adjust_card($this->pdo, $u, $c, 'DOP', 50, date('Y-m-d'));

        try { tx_delete($this->pdo, $u, $r1['id']); $this->fail('borró un ajuste'); } catch (ApiException $e) { $this->assertStringContainsString('Ajustes de saldos', $e->getMessage()); }
        try { tx_update($this->pdo, $u, $r1['id'], tx_read_input($this->pdo, $u, $this->input(['account_id' => $a, 'type' => 'income', 'category_id' => 1]))); $this->fail('editó un ajuste'); } catch (ApiException $e) { $this->assertStringContainsString('Ajustes de saldos', $e->getMessage()); }
        try { card_delete_transaction($this->pdo, $u, $c, $r2['id']); $this->fail('borró ajuste de tarjeta'); } catch (ApiException $e) { $this->assertStringContainsString('Ajustes de saldos', $e->getMessage()); }
        $this->assertSame(300.0, $this->balance($a));
    }
}
