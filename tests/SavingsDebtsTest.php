<?php
class SavingsDebtsTest extends DbTestCase
{
    private function goal(int $u, float $target = 1000): int { return goal_create($this->pdo, $u, 'Viaje', $target, '2030-01-01'); }
    private function goalRow(int $g): array { return $this->pdo->query("SELECT * FROM savings_goals WHERE id = $g")->fetch(PDO::FETCH_ASSOC); }
    private function debt(int $u, float $total = 1000): int
    {
        $this->pdo->prepare("INSERT INTO debts (user_id, creditor, total_amount) VALUES (?,?,?)")->execute([$u, 'Banco', $total]);
        return (int) $this->pdo->lastInsertId();
    }

    public function testContributionWithAccountDebitsAndIsReversible(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 500); $g = $this->goal($u);
        $c = goal_contribute($this->pdo, $u, $g, 200, '2026-01-01', 'x', $a);
        $this->assertSame(300.0, $this->balance($a));
        $this->assertSame(200.0, (float) $this->goalRow($g)['current_amount']);
        $tx = $this->pdo->query("SELECT kind, excluded_from_reports, type FROM transactions")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['goal_contribution', 1, 'expense'], array_values($tx));

        goal_delete_contribution($this->pdo, $u, $c);
        $this->assertSame(500.0, $this->balance($a));
        $this->assertSame(0.0, (float) $this->goalRow($g)['current_amount']);
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn());
    }

    public function testPartialContributionsDoNotCompleteTheGoalEarly(): void
    {
        $u = $this->makeUser(); $g = $this->goal($u, 500);
        $c1 = goal_contribute($this->pdo, $u, $g, 300, '2026-01-01');
        $this->assertSame(0, (int) $this->goalRow($g)['is_completed']);
        $this->assertSame(300.0, (float) $this->goalRow($g)['current_amount']);
        $c2 = goal_contribute($this->pdo, $u, $g, 100, '2026-01-02');
        goal_delete_contribution($this->pdo, $u, $c2);
        $this->assertSame(300.0, (float) $this->goalRow($g)['current_amount']);
        goal_delete_contribution($this->pdo, $u, $c1);
        $this->assertSame(0.0, (float) $this->goalRow($g)['current_amount']);
    }

    public function testContributionWithoutAccountOnlyTracks(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 500); $g = $this->goal($u, 100);
        $c = goal_contribute($this->pdo, $u, $g, 100, '2026-01-01');
        $this->assertSame(500.0, $this->balance($a));
        $this->assertSame(1, (int) $this->goalRow($g)['is_completed']);
        goal_delete_contribution($this->pdo, $u, $c);            // reabre la meta
        $this->assertSame(0, (int) $this->goalRow($g)['is_completed']);
        $this->assertSame(500.0, $this->balance($a));
    }

    public function testContributionRules(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $g = $this->goal($u); $usd = $this->makeAccount($u, 'USD', 100); $poor = $this->makeAccount($u, 'DOP', 10);
        $card = $this->makeAccount($u, 'DOP', 100, 'credit_card'); $theirs = $this->makeAccount($o, 'DOP', 100);
        foreach ([$usd, $poor, $card, $theirs] as $acc) {
            try { goal_contribute($this->pdo, $u, $g, 50, '2026-01-01', '', $acc); $this->fail("aceptó cuenta $acc"); }
            catch (ApiException $e) { $this->assertTrue(true); }
        }
        try { goal_contribute($this->pdo, $o, $g, 5, '2026-01-01'); $this->fail('meta ajena'); } catch (ApiException $e) { $this->assertTrue(true); }
        $this->assertSame(0.0, (float) $this->goalRow($g)['current_amount']);
        $this->assertSame(10.0, $this->balance($poor));
    }

    public function testGoalTxCannotBeEditedOrDeletedFromTransactions(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 500); $g = $this->goal($u);
        goal_contribute($this->pdo, $u, $g, 100, date('Y-m-d'), '', $a);
        $id = (int) $this->pdo->query("SELECT id FROM transactions")->fetchColumn();
        $this->expectException(ApiException::class);
        tx_delete($this->pdo, $u, $id);
    }

    public function testEditGoalRecomputesCompletion(): void
    {
        $u = $this->makeUser(); $g = $this->goal($u, 1000);
        goal_contribute($this->pdo, $u, $g, 400, '2026-01-01');
        goal_update($this->pdo, $u, $g, 'Viaje 2', 300, '2031-01-01');
        $this->assertSame(1, (int) $this->goalRow($g)['is_completed']);
        goal_update($this->pdo, $u, $g, 'Viaje 2', 900, '2031-01-01');
        $this->assertSame(0, (int) $this->goalRow($g)['is_completed']);
    }

    public function testDebtEditChargesAndStatus(): void
    {
        $u = $this->makeUser(); $d = $this->debt($u, 1000);
        $this->pdo->exec("UPDATE debts SET paid_amount = 1000, status = 'paid' WHERE id = $d");
        $ch = debt_add_charge($this->pdo, $u, $d, 50, '2026-02-01', 'Interés');
        $row = $this->pdo->query("SELECT total_amount, status FROM debts WHERE id = $d")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['1050.00', 'pending'], array_values($row));

        debt_delete_charge($this->pdo, $u, $ch);
        $this->assertSame('paid', $this->pdo->query("SELECT status FROM debts WHERE id = $d")->fetchColumn());

        try { debt_update($this->pdo, $u, $d, 'Banco', 500, 2, null); $this->fail('total < pagado'); } catch (ApiException $e) { $this->assertTrue(true); }
        debt_update($this->pdo, $u, $d, 'Banco X', 1500, 12.5, '2027-01-01');
        $row = $this->pdo->query("SELECT creditor, total_amount, interest_rate, status FROM debts WHERE id = $d")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['Banco X', '1500.00', '12.50', 'pending'], array_values($row));
    }

    public function testCannotRemoveChargeAlreadyPaidOff(): void
    {
        $u = $this->makeUser(); $d = $this->debt($u, 1000);
        $ch = debt_add_charge($this->pdo, $u, $d, 100, '2026-02-01');
        $this->pdo->exec("UPDATE debts SET paid_amount = 1100 WHERE id = $d");
        $this->expectException(ApiException::class);
        debt_delete_charge($this->pdo, $u, $ch);
    }

    public function testOthersCannotTouchMyDebt(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser(); $d = $this->debt($u);
        $this->expectException(ApiException::class);
        debt_add_charge($this->pdo, $o, $d, 10, '2026-01-01');
    }
}
