-- Fase 2: el saldo inicial de una cuenta pasa a ser un movimiento (kind = opening_balance),
-- fuera de reportes, para que saldo = suma de movimientos y se pueda auditar.
ALTER TABLE transactions
  MODIFY COLUMN kind ENUM('normal','debt_payment','card_payment','goal_contribution','opening_balance') NOT NULL DEFAULT 'normal';

-- Cuentas existentes: saldo inicial implícito = saldo actual - efecto neto de sus movimientos (solo si es positivo).
INSERT INTO transactions
  (user_id, account_id, category_id, type, kind, excluded_from_reports, amount, original_amount,
   original_currency, converted_amount_dop, date, description)
SELECT a.user_id, a.id, NULL, 'income', 'opening_balance', 1, x.init, x.init, a.currency_code,
       CASE WHEN a.currency_code = 'DOP' THEN x.init ELSE NULL END,
       DATE(a.created_at), 'Saldo inicial'
FROM accounts a
JOIN (
  SELECT a2.id,
         ROUND(a2.balance - COALESCE((
            SELECT SUM(CASE
                WHEN t.account_id = a2.id AND t.type = 'income'  THEN t.amount
                WHEN t.account_id = a2.id AND t.type IN ('expense','transfer') THEN -t.amount
                WHEN t.transfer_to_account = a2.id AND t.type = 'transfer' THEN COALESCE(t.dest_amount, t.amount)
                ELSE 0 END)
            FROM transactions t WHERE t.account_id = a2.id OR t.transfer_to_account = a2.id), 0), 2) AS init
  FROM accounts a2 WHERE a2.type IN ('cash','bank','wallet')
) x ON x.id = a.id
WHERE x.init > 0.004;
