<?php
final class TransactionServiceTest extends DbTestCase
{
    public function testIncomeAndExpenseMoveBalance(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u);
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'amount' => '1000', 'category_id' => 1]);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'amount' => '250.50']);
        $this->assertSame(749.50, $this->balance($a));
    }

    public function testExpenseWithInsufficientBalanceFailsAndChangesNothing(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100);
        $this->expectException(ApiException::class);
        try { $this->create($u, ['account_id' => $a, 'amount' => '500']); }
        finally {
            $this->assertSame(100.0, $this->balance($a));
            $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn());
        }
    }

    public function testUsdAccountRequiresAndStoresRdEquivalent(): void
    {
        $u = $this->makeUser(); $usd = $this->makeAccount($u, 'USD', 100);
        try { $this->create($u, ['account_id' => $usd, 'amount' => '10']); $this->fail('debió pedir el equivalente'); }
        catch (ApiException $e) { $this->assertStringContainsString('equivalente en RD$', $e->getMessage()); }
        $this->assertSame(100.0, $this->balance($usd));

        $this->create($u, ['account_id' => $usd, 'amount' => '10', 'equivalent_amount' => '615.50']);
        $this->assertSame(90.0, $this->balance($usd));
        $row = $this->pdo->query('SELECT amount, original_currency, converted_amount_dop FROM transactions')->fetch();
        $this->assertSame(['10.00', 'USD', '615.50'], [$row['amount'], $row['original_currency'], $row['converted_amount_dop']]);
    }

    public function testDopAccountNeverNeedsEquivalent(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100);
        $this->create($u, ['account_id' => $a, 'amount' => '40', 'equivalent_amount' => '999']);   // se ignora
        $this->assertSame('40.00', $this->pdo->query('SELECT converted_amount_dop FROM transactions')->fetchColumn());
    }

    public function testCrossCurrencyTransferUsesAmountsTheUserGives(): void
    {
        $u = $this->makeUser(); $dop = $this->makeAccount($u, 'DOP', 1000); $usd = $this->makeAccount($u, 'USD', 0);
        try { $this->create($u, ['account_id' => $dop, 'type' => 'transfer', 'amount' => '600', 'transfer_to' => $usd, 'category_id' => null]); $this->fail(); }
        catch (ApiException $e) { $this->assertStringContainsString('cuánto recibe', $e->getMessage()); }

        $r = $this->create($u, ['account_id' => $dop, 'type' => 'transfer', 'amount' => '600', 'transfer_to' => $usd, 'category_id' => null, 'equivalent_amount' => '9.8']);
        $this->assertSame(400.0, $this->balance($dop));
        $this->assertSame(9.8, $this->balance($usd));
        $this->assertSame('600.00', $this->pdo->query('SELECT converted_amount_dop FROM transactions')->fetchColumn());

        tx_delete($this->pdo, $u, $r['id']);                      // revierte exactamente lo guardado
        $this->assertSame(1000.0, $this->balance($dop));
        $this->assertSame(0.0, $this->balance($usd));
    }

    public function testUsdToDopTransferStoresDopSideAsEquivalent(): void
    {
        $u = $this->makeUser(); $dop = $this->makeAccount($u, 'DOP', 0); $usd = $this->makeAccount($u, 'USD', 50);
        $this->create($u, ['account_id' => $usd, 'type' => 'transfer', 'amount' => '20', 'transfer_to' => $dop, 'category_id' => null, 'equivalent_amount' => '1210']);
        $this->assertSame(30.0, $this->balance($usd));
        $this->assertSame(1210.0, $this->balance($dop));
        $this->assertSame('1210.00', $this->pdo->query('SELECT converted_amount_dop FROM transactions')->fetchColumn());
    }

    public function testEditRevertsOldAndAppliesNew(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 1000);
        $r = $this->create($u, ['account_id' => $a, 'amount' => '300']);
        $this->assertSame(700.0, $this->balance($a));
        tx_update($this->pdo, $u, $r['id'], tx_read_input($this->pdo, $u, $this->input(['account_id' => $a, 'amount' => '100'])));
        $this->assertSame(900.0, $this->balance($a));
    }

    public function testEditTransferAcrossCurrenciesStaysConsistent(): void
    {
        $u = $this->makeUser(); $dop = $this->makeAccount($u, 'DOP', 1000); $usd = $this->makeAccount($u, 'USD', 0);
        $r = $this->create($u, ['account_id' => $dop, 'type' => 'transfer', 'amount' => '300', 'transfer_to' => $usd, 'category_id' => null, 'equivalent_amount' => '5']);
        $this->assertSame(5.0, $this->balance($usd));
        tx_update($this->pdo, $u, $r['id'], tx_read_input($this->pdo, $u,
            $this->input(['account_id' => $dop, 'type' => 'transfer', 'amount' => '120', 'transfer_to' => $usd, 'category_id' => null, 'equivalent_amount' => '2'])));
        $this->assertSame(880.0, $this->balance($dop));
        $this->assertSame(2.0, $this->balance($usd));
    }

    public function testDeleteIsBlockedWhenItWouldLeaveNegativeBalance(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u);
        $inc = $this->create($u, ['account_id' => $a, 'type' => 'income', 'amount' => '1000', 'category_id' => 1]);
        $this->create($u, ['account_id' => $a, 'amount' => '700']);
        try { tx_delete($this->pdo, $u, $inc['id']); $this->fail('debió fallar'); }
        catch (ApiException $e) { $this->assertStringContainsString('saldo negativo', $e->getMessage()); }
        $this->assertSame(300.0, $this->balance($a), 'sin cambios tras el fallo');
    }

    public function testDebtAndCardPaymentsCannotBeTouchedHere(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 500);
        $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, type, kind, amount, date) VALUES (?, ?, 'expense', 'debt_payment', 50, CURDATE())")->execute([$u, $a]);
        $id = (int) $this->pdo->lastInsertId();
        $this->expectException(ApiException::class);
        tx_delete($this->pdo, $u, $id);
    }

    public function testOldTransactionsCannotBeDeleted(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 500);
        $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, type, amount, date) VALUES (?, ?, 'expense', 50, CURDATE() - INTERVAL 10 DAY)")->execute([$u, $a]);
        try { tx_delete($this->pdo, $u, (int) $this->pdo->lastInsertId()); $this->fail(); }
        catch (ApiException $e) { $this->assertTrue($e->extra['is_old']); }
    }

    public function testCannotUseAnotherUsersAccountOrCategory(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser(); $theirs = $this->makeAccount($o, 'DOP', 999);
        try { $this->create($u, ['account_id' => $theirs, 'type' => 'income', 'category_id' => 1]); $this->fail(); }
        catch (Exception $e) { $this->assertStringContainsString('sin permiso', $e->getMessage()); }
        $this->assertSame(999.0, $this->balance($theirs));
    }

    public function testCardAccountsAreRejected(): void
    {
        $u = $this->makeUser(); $c = $this->makeAccount($u, 'DOP', 0, 'credit_card');
        $this->expectException(Exception::class);
        $this->create($u, ['account_id' => $c, 'type' => 'income', 'category_id' => 1]);
    }

    public function testInvalidInputIsRejected(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100);
        foreach ([['amount' => '0'], ['amount' => '-5'], ['date' => '2026-02-31'], ['type' => 'bogus'], ['category_id' => null]] as $bad) {
            try { $this->create($u, ['account_id' => $a] + $bad); $this->fail('aceptó ' . json_encode($bad)); }
            catch (ApiException $e) { $this->addToAssertionCount(1); }
        }
        $this->assertSame(100.0, $this->balance($a));
    }
}
