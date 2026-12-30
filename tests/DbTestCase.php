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
        // Un simple DELETE FROM users NO basta: debt_payments.account_id → accounts no tiene cascada (RESTRICT), así que con
        // pagos de deuda la cascada intenta borrar la cuenta antes que el pago y falla. Se vacía todo con las claves foráneas
        // apagadas; las categorías globales (user_id NULL) y las monedas son datos de la instalación y se conservan.
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['transactions', 'debt_charges', 'debt_payments', 'debts', 'savings_contributions', 'savings_goals',
                  'recurring_transactions', 'budgets', 'reminders', 'accounts', 'remember_tokens', 'email_tokens', 'pending_signups', 'admin_audit', 'mail_log', 'suggestions', 'app_errors', 'app_settings', 'announcements', 'users', 'rate_limits'] as $t) {
            $pdo->exec("DELETE FROM $t");
        }
        $pdo->exec('DELETE FROM categories WHERE user_id IS NOT NULL');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        app_settings($pdo, true);                            // los interruptores se leen una vez por petición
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

    /** Tarjeta de débito de las que ya existían: card_create() ya no las crea. */
    protected function makeDebitCard(int $uid, string $name = 'Débito'): int
    {
        $this->pdo->prepare("INSERT INTO accounts (user_id, name, type) VALUES (?, ?, 'debit_card')")->execute([$uid, $name]);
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
