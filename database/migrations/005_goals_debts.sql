-- Fase 2: metas y deudas.
--  · Abonos a metas ligados (opcionalmente) a una cuenta y reversibles (kind = goal_contribution).
--  · Cargos de interés/mora en deudas, con historial reversible.
--  · Corrige pagos de deuda creados después de la migración 002, que quedaron con kind = 'normal'.
ALTER TABLE transactions
  MODIFY COLUMN kind ENUM('normal','debt_payment','card_payment','goal_contribution') NOT NULL DEFAULT 'normal';

ALTER TABLE savings_contributions ADD COLUMN account_id INT NULL AFTER user_id;

CREATE TABLE IF NOT EXISTS debt_charges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  debt_id INT NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  charge_date DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (debt_id) REFERENCES debts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

UPDATE transactions t
  JOIN debt_payments dp ON dp.id = t.reference_id
   SET t.kind = 'debt_payment'
 WHERE t.category_id = 12 AND t.type = 'expense' AND t.kind = 'normal';
