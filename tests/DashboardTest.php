<?php
class DashboardTest extends DbTestCase
{
    public function testBalancesByCurrencyIgnoreCardsWithoutCurrency(): void
    {
        $u = $this->makeUser();
        account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 1000);
        account_create($this->pdo, $u, 'Caja', 'cash', 'DOP', 250);
        account_create($this->pdo, $u, 'Dólares', 'bank', 'USD', 40);
        card_create($this->pdo, $u, 'Débito', 'debit_card', null, null);   // vive en accounts con currency_code NULL
        card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '50000');

        $by = dash_balances_by_currency($this->pdo, $u);
        $this->assertSame(['DOP' => 1250.0, 'USD' => 40.0], $by);   // antes: clave null → aviso de PHP en el KPI
    }

    public function testBalancesOfOtherUsersAndInactiveAccountsAreNotCounted(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser();
        $acc = account_create($this->pdo, $a, 'Vieja', 'cash', 'DOP', 500);
        account_create($this->pdo, $b, 'Ajena', 'cash', 'DOP', 999);
        $this->pdo->prepare("UPDATE accounts SET is_active = 0 WHERE id = ?")->execute([$acc['id']]);
        $this->assertSame([], dash_balances_by_currency($this->pdo, $a));
    }

    public function testNetByDayExcludesOpeningBalanceButKeepsMovements(): void
    {
        $u = $this->makeUser();
        $acc = account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 10000);   // saldo inicial hoy: no es movimiento
        $today = date('Y-m-d');
        $this->create($u, ['type' => 'income',  'account_id' => $acc['id'], 'amount' => 3000, 'date' => $today]);
        $this->create($u, ['type' => 'expense', 'account_id' => $acc['id'], 'amount' => 500,  'date' => $today]);

        $net = dash_net_by_day($this->pdo, $u, date('Y-m-01'));
        $this->assertSame([$today => 2500.0], $net);
    }

    public function testNetByDayIgnoresUsdAccountsAndCards(): void
    {
        $u = $this->makeUser();
        $usd = $this->makeAccount($u, 'USD', 100);
        $this->create($u, ['type' => 'income', 'account_id' => $usd, 'amount' => 50, 'equivalent_amount' => 3000, 'date' => date('Y-m-d')]);
        $this->assertSame([], dash_net_by_day($this->pdo, $u, date('Y-m-01')));
    }

    public function testOpeningBalanceDateComesFromPhpTimezone(): void
    {
        $u = $this->makeUser();
        $acc = account_create($this->pdo, $u, 'Banco', 'bank', 'DOP', 10);
        $d = $this->pdo->query("SELECT date FROM transactions WHERE account_id = " . (int) $acc['id'] . " AND kind = 'opening_balance'")->fetchColumn();
        $this->assertSame(date('Y-m-d'), $d);
    }

    public function testCrossCurrencyTransfersChangeTheDopTotal(): void
    {
        $u = $this->makeUser();
        $dop = $this->makeAccount($u, 'DOP', 10000);
        $usd = $this->makeAccount($u, 'USD', 0);
        $dop2 = $this->makeAccount($u, 'DOP', 0);
        $today = date('Y-m-d');
        // RD$6,000 → USD (el usuario indica que reciben US$100)
        $this->create($u, ['type' => 'transfer', 'account_id' => $dop, 'transfer_to' => $usd, 'amount' => 6000, 'equivalent_amount' => 100, 'date' => $today]);
        // entre cuentas RD$: no cambia el total
        $this->create($u, ['type' => 'transfer', 'account_id' => $dop, 'transfer_to' => $dop2, 'amount' => 500, 'date' => $today]);

        $this->assertSame([$today => -6000.0], dash_net_by_day($this->pdo, $u, date('Y-m-01')));
    }
}
