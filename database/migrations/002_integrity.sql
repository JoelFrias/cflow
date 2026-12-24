-- Fase 2: integridad financiera.
-- kind: separa los movimientos "de sistema" (pago de deuda/tarjeta) de los normales,
--       en lugar de depender de category_id = 12.
-- exchange_rate_used / dest_amount: guardan la tasa y el monto acreditado al destino
--       para poder revertir exactamente, sin depender de la tasa de hoy.
ALTER TABLE transactions
  ADD COLUMN kind ENUM('normal','debt_payment','card_payment') NOT NULL DEFAULT 'normal' AFTER type,
  ADD COLUMN exchange_rate_used DECIMAL(18,6) NULL AFTER converted_amount_dop,
  ADD COLUMN dest_amount DECIMAL(15,2) NULL AFTER exchange_rate_used;

UPDATE transactions SET kind = 'debt_payment'
 WHERE category_id = 12 AND reference_id IS NOT NULL AND type = 'expense';

-- Pagos a tarjeta: el gasto ya se contó al comprar; el pago no es un gasto nuevo.
UPDATE transactions t
  JOIN accounts a ON a.id = t.transfer_to_account AND a.type IN ('debit_card','credit_card')
   SET t.kind = 'card_payment', t.excluded_from_reports = 1
 WHERE t.type = 'expense';

-- Transferencias previas: dest_amount sólo se conoce si la moneda coincide.
UPDATE transactions t
  JOIN accounts s ON s.id = t.account_id
  JOIN accounts d ON d.id = t.transfer_to_account
   SET t.dest_amount = t.amount, t.exchange_rate_used = 1
 WHERE t.type = 'transfer' AND s.currency_code = d.currency_code;

-- Permite invalidar otras sesiones al cambiar la contraseña.
ALTER TABLE users ADD COLUMN password_changed_at TIMESTAMP NULL DEFAULT NULL;
