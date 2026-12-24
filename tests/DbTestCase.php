<?php
use PHPUnit\Framework\TestCase;

/** Base: limpia datos de usuarios entre pruebas y ofrece fábricas. */
abstract class DbTestCase extends TestCase
{
    protected PDO $pdo;

    protected function setUp(): void
    {
        global $pdo;
        $this->pdo = $pdo;
        $pdo->exec('DELETE FROM users');                     // cascada a cuentas, transacciones, etc.
        $pdo->exec('DELETE FROM rate_limits');
    }

    protected function makeUser(string $name = 'u'): int
    {
        static $n = 0; $n++;
        $this->pdo->prepare("INSERT INTO users (name, username, email, password) VALUES (?,?,?,?)")
            ->execute([$name, "{$name}{$n}", "{$name}{$n}@t.test", 'x']);
        return (int) $this->pdo->lastInsertId();
    }

    protected function makeAccount(int $uid, string $cur = 'DOP', float $balance = 0, string $type = 'cash'): int
    {
        $this->pdo->prepare("INSERT INTO accounts (user_id, name, type, currency_code, balance) VALUES (?,?,?,?,?)")
            ->execute([$uid, "acc-$cur", $type, $cur, $balance]);
        return (int) $this->pdo->lastInsertId();
    }

    protected function balance(int $accountId): float
    {
        $st = $this->pdo->prepare('SELECT balance FROM accounts WHERE id = ?');
        $st->execute([$accountId]);
        return (float) $st->fetchColumn();
    }

    protected function input(array $o): array
    {
        return array_merge([
            'account_id' => 0, 'category_id' => 5, 'type' => 'expense', 'amount' => '10',
            'date' => date('Y-m-d'), 'description' => '', 'transfer_to' => null, 'equivalent_amount' => null,
        ], $o);
    }

    /** Pasa por tx_read_input para ejercitar también la validación. */
    protected function create(int $uid, array $o): array
    {
        return tx_create($this->pdo, $uid, tx_read_input($this->pdo, $uid, $this->input($o)));
    }
}
