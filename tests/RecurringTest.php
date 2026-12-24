<?php
final class RecurringTest extends DbTestCase
{
    private function rule(int $u, int $acc, array $o = []): int
    {
        return recurring_create($this->pdo, $u, array_merge([
            'account_id' => $acc, 'category_id' => 5, 'type' => 'expense', 'amount' => '100',
            'frequency' => 'monthly', 'start_date' => date('Y-m-d'), 'description' => 'Netflix',
        ], $o));
    }

    public function testNextDateKeepsAnchorDayAndClampsShortMonths(): void
    {
        $this->assertSame('2027-02-28', recurring_next_date('2027-01-31', 'monthly', 31));
        $this->assertSame('2027-03-31', recurring_next_date('2027-02-28', 'monthly', 31));
        $this->assertSame('2028-02-29', recurring_next_date('2027-02-28', 'yearly', 29));
        $this->assertSame('2026-12-30', recurring_next_date('2026-12-23', 'weekly', 23));
        $this->assertSame('2027-01-06', recurring_next_date('2026-12-23', 'biweekly', 23));
    }

    public function testCatchUpCreatesOneTransactionPerDueOccurrence(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 1000);
        $start = date('Y-m-d', strtotime('-65 days'));
        $this->rule($u, $a, ['start_date' => $start, 'frequency' => 'monthly']);
        $r = recurring_run_due($this->pdo, $u);
        $this->assertSame(3, $r['created']);                       // inicio, +1 mes, +2 meses
        $this->assertSame(700.0, $this->balance($a));
        $this->assertSame(0, recurring_run_due($this->pdo, $u)['created'], 'idempotente');
        $this->assertGreaterThan(date('Y-m-d'), $this->pdo->query('SELECT next_date FROM recurring_transactions')->fetchColumn());
    }

    public function testFailedOccurrenceStaysPendingWithError(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 50);
        $this->rule($u, $a, ['amount' => '100']);
        $r = recurring_run_due($this->pdo, $u);
        $this->assertSame(['created' => 0, 'failed' => 1], $r);
        $row = $this->pdo->query('SELECT next_date, last_error FROM recurring_transactions')->fetch();
        $this->assertSame(date('Y-m-d'), $row['next_date'], 'no avanza');
        $this->assertStringContainsString('Saldo insuficiente', $row['last_error']);
        $this->assertSame(50.0, $this->balance($a));

        $this->pdo->exec('UPDATE accounts SET balance = 500');     // al reponer saldo, se genera
        $this->assertSame(1, recurring_run_due($this->pdo, $u)['created']);
    }

    public function testEndDateDeactivatesRule(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 1000);
        $this->rule($u, $a, ['start_date' => date('Y-m-d', strtotime('-10 days')), 'frequency' => 'weekly', 'end_date' => date('Y-m-d', strtotime('-2 days'))]);
        $this->assertSame(2, recurring_run_due($this->pdo, $u)['created']);   // -10d y -3d; -(-3+7)=+4d ya pasó el fin
        $this->assertSame('0', (string) $this->pdo->query('SELECT is_active FROM recurring_transactions')->fetchColumn());
    }

    public function testRuleValidation(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u); $theirs = $this->makeAccount($o); $card = $this->makeAccount($u, 'DOP', 0, 'credit_card'); $usdAcc = $this->makeAccount($u, 'USD', 100);
        foreach ([
            ['account_id' => $theirs], ['account_id' => $card], ['account_id' => $usdAcc], ['category_id' => 1] /* ingreso con tipo gasto */,
            ['amount' => '0'], ['frequency' => 'daily'], ['start_date' => '2026-13-40'],
        ] as $bad) {
            try { $this->rule($u, $a, $bad); $this->fail('aceptó ' . json_encode($bad)); }
            catch (Exception $e) { $this->addToAssertionCount(1); }
        }
    }

    public function testBudgetStatusIncludesSubcategoriesAndIgnoresCardPayments(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 10000);
        $this->pdo->prepare("INSERT INTO categories (user_id, name, type, parent_id) VALUES (?, 'Restaurantes', 'expense', 5)")->execute([$u]);
        $sub = (int) $this->pdo->lastInsertId();

        budget_set($this->pdo, $u, 5, 1000.0);                      // Alimentación
        $this->create($u, ['account_id' => $a, 'amount' => '300', 'category_id' => 5]);
        $this->create($u, ['account_id' => $a, 'amount' => '550', 'category_id' => $sub]);
        $this->create($u, ['account_id' => $a, 'amount' => '999', 'category_id' => 6]);   // otra categoría
        $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, kind, excluded_from_reports, amount, converted_amount_dop, date)
                             VALUES (?, ?, 5, 'expense', 'card_payment', 1, 400, 400, CURDATE())")->execute([$u, $a]);

        $b = budgets_status($this->pdo, $u)[0];
        $this->assertSame(850.0, $b['spent']);
        $this->assertSame(85.0, $b['percent']);
        $this->assertSame('warn', $b['status']);
        $this->assertSame(150.0, $b['remaining']);
    }

    public function testBudgetSetRejectsIncomeAndInvalid(): void
    {
        $u = $this->makeUser();
        foreach ([[1, 100.0], [5, 0.0], [99999, 100.0], [4, 100.0] /* ajuste */] as [$cat, $amt]) {
            try { budget_set($this->pdo, $u, $cat, $amt); $this->fail("aceptó {$cat}/{$amt}"); }
            catch (ApiException $e) { $this->addToAssertionCount(1); }
        }
        budget_set($this->pdo, $u, 5, 100.0); budget_set($this->pdo, $u, 5, 250.0);   // upsert
        $this->assertCount(1, budgets_status($this->pdo, $u));
        $this->assertSame(250.0, budgets_status($this->pdo, $u)[0]['amount_dop']);
    }
}
