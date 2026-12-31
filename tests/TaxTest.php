<?php
class TaxTest extends DbTestCase
{
    public function testTaxIsASeparateExpenseInTheSystemCategory(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 2000);
        $b = $this->makeAccount($u, 'DOP', 0);
        $r = $this->create($u, ['account_id' => $a, 'type' => 'transfer', 'transfer_to' => $b, 'amount' => '1000', 'add_tax' => '1']);

        $this->assertSame(2.0, $r['tax']);
        $this->assertSame(998.0, $this->balance($a));
        $this->assertSame(1000.0, $this->balance($b));
        $t = $this->pdo->query("SELECT type, amount, category_id, converted_amount_dop FROM transactions ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['expense', '2.00', tax_category($this->pdo), '2.00'], array_values($t));
    }

    public function testNoTaxUnlessAskedAndNeverOnIncome(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 2000);
        $this->create($u, ['account_id' => $a, 'amount' => '100']);
        $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => 1, 'amount' => '100', 'add_tax' => '1']);
        $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn());
        $this->assertSame(2000.0, $this->balance($a));
    }

    public function testNothingIsSavedWhenTheBalanceDoesNotCoverTheTax(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000);
        try { $this->create($u, ['account_id' => $a, 'amount' => '1000', 'add_tax' => '1']); $this->fail('dejó la cuenta en negativo'); }
        catch (ApiException $e) { $this->assertStringContainsString('impuesto', $e->getMessage()); }
        $this->assertSame(1000.0, $this->balance($a));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn());
    }
}
