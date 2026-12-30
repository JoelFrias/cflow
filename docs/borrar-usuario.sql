-- docs/borrar-usuario.sql — Elimina a UNA persona y TODOS sus datos de la base de datos, como si nunca se hubiera registrado.
--
-- Cuándo usarlo: solo si la persona NO puede entrar a CFlow (olvidó su contraseña) y pidió por correo que borremos su cuenta.
-- Si puede entrar, tiene el botón «Eliminar mi cuenta de CFlow» en Mi Perfil (lo mismo, con contraseña y confirmación).
--
-- Cómo usarlo (phpMyAdmin → base de datos de CFlow → pestaña SQL):
--   1. Verifica que quien escribe es la persona (responde desde el correo con el que se registró).
--   2. Cambia SOLO el texto de la primera línea «SET @who = …» por su usuario o su correo (entre comillas simples).
--   3. Ejecuta. Al final, la última consulta debe mostrar 0 en todas las filas.
--   4. No hay deshacer: haz antes una exportación de la base de datos si tienes dudas.
-- Si dice que remember_tokens, email_tokens, admin_audit, mail_log o suggestions no existen (esa función no está
-- instalada), quita sus líneas.
-- Si el usuario o correo no existe, @uid queda en NULL y el script no borra nada.
--
-- Es el mismo borrado que lib/user_deletion.php (tests/UserDeletionTest.php ejecuta este archivo y lo compara).

SET @who = 'usuario_o_correo_de_la_persona';

SET @uid   = (SELECT id FROM users WHERE username = @who OR email = @who LIMIT 1);
SET @uname = (SELECT LOWER(username) FROM users WHERE id = @uid);
SET @umail = (SELECT LOWER(email) FROM users WHERE id = @uid);

START TRANSACTION;

-- El registro del panel conserva lo que se hizo, sin decir con quién (quita esta línea si no existe admin_audit).
UPDATE admin_audit SET target_user_id = NULL, details = '' WHERE target_user_id = @uid;

DELETE t FROM transactions t WHERE t.user_id = @uid;
DELETE c FROM debt_charges c JOIN debts d ON d.id = c.debt_id WHERE d.user_id = @uid;
DELETE p FROM debt_payments p JOIN debts d ON d.id = p.debt_id WHERE d.user_id = @uid;
DELETE d FROM debts d WHERE d.user_id = @uid;
DELETE c FROM savings_contributions c WHERE c.user_id = @uid;
DELETE g FROM savings_goals g WHERE g.user_id = @uid;
DELETE r FROM recurring_transactions r WHERE r.user_id = @uid;
DELETE b FROM budgets b WHERE b.user_id = @uid;
DELETE r FROM reminders r WHERE r.user_id = @uid;
DELETE c FROM categories c WHERE c.user_id = @uid;
DELETE a FROM accounts a WHERE a.user_id = @uid;
DELETE t FROM remember_tokens t WHERE t.user_id = @uid;
DELETE t FROM email_tokens t WHERE t.user_id = @uid;
DELETE l FROM admin_audit l WHERE @uid IN (l.target_user_id, l.admin_id);
DELETE m FROM mail_log m WHERE m.user_id = @uid;
DELETE s FROM suggestions s WHERE s.user_id = @uid;
DELETE u FROM users u WHERE u.id = @uid;
DELETE FROM rate_limits WHERE bucket IN (CONCAT('chpw:user:', @uid), CONCAT('delacc:user:', @uid), CONCAT('forgot:user:', @uid), CONCAT('verify:user:', @uid), CONCAT('suggestion:user:', @uid), CONCAT('totp:user:', @uid), CONCAT('sudo:user:', @uid), CONCAT('login:user:', @uname), CONCAT('login:user:', @umail));

COMMIT;

-- Comprobación: todas las filas deben mostrar 0 (la persona ya no existe en ninguna tabla).
SELECT 'users' AS tabla, COUNT(*) AS filas FROM users WHERE id = @uid
UNION ALL SELECT 'accounts', COUNT(*) FROM accounts WHERE user_id = @uid
UNION ALL SELECT 'transactions', COUNT(*) FROM transactions WHERE user_id = @uid
UNION ALL SELECT 'categories', COUNT(*) FROM categories WHERE user_id = @uid
UNION ALL SELECT 'budgets', COUNT(*) FROM budgets WHERE user_id = @uid
UNION ALL SELECT 'debts', COUNT(*) FROM debts WHERE user_id = @uid
UNION ALL SELECT 'savings_goals', COUNT(*) FROM savings_goals WHERE user_id = @uid
UNION ALL SELECT 'savings_contributions', COUNT(*) FROM savings_contributions WHERE user_id = @uid
UNION ALL SELECT 'recurring_transactions', COUNT(*) FROM recurring_transactions WHERE user_id = @uid
UNION ALL SELECT 'reminders', COUNT(*) FROM reminders WHERE user_id = @uid
UNION ALL SELECT 'remember_tokens', COUNT(*) FROM remember_tokens WHERE user_id = @uid
UNION ALL SELECT 'email_tokens', COUNT(*) FROM email_tokens WHERE user_id = @uid
UNION ALL SELECT 'admin_audit', COUNT(*) FROM admin_audit WHERE @uid IN (target_user_id, admin_id)
UNION ALL SELECT 'mail_log', COUNT(*) FROM mail_log WHERE user_id = @uid
UNION ALL SELECT 'suggestions', COUNT(*) FROM suggestions WHERE user_id = @uid;
