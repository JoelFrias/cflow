-- Borra los usuarios desechables (@x.com) que crean flows.js / golden.js / shots.js y todos sus datos.
-- Solo toca cuentas de correo @x.com; nunca usuarios reales.
--   mysql -u<usuario> -p <base> < tests/e2e/cleanup.sql
SET foreign_key_checks = 0;
CREATE TEMPORARY TABLE _e2e_users AS SELECT id FROM users WHERE email LIKE '%@x.com';

DELETE FROM debt_charges  WHERE debt_id IN (SELECT id FROM debts WHERE user_id IN (SELECT id FROM _e2e_users));
DELETE FROM debt_payments WHERE debt_id IN (SELECT id FROM debts WHERE user_id IN (SELECT id FROM _e2e_users));
DELETE FROM debts                  WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM savings_contributions  WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM savings_goals          WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM transactions           WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM recurring_transactions WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM budgets                WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM reminders              WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM accounts               WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM categories             WHERE user_id IN (SELECT id FROM _e2e_users);
DELETE FROM users                  WHERE id      IN (SELECT id FROM _e2e_users);

DROP TEMPORARY TABLE _e2e_users;
DELETE FROM rate_limits;
SET foreign_key_checks = 1;
