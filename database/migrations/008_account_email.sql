-- Correos de la cuenta: recuperar la contraseña y confirmar el email. En el hosting, correrla UNA vez en phpMyAdmin.
-- Sin llave foránea a propósito (no depende de cómo esté creada `users`); el borrado de la cuenta limpia la tabla.
CREATE TABLE IF NOT EXISTS email_tokens (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id    INT NOT NULL,
  purpose    VARCHAR(10) NOT NULL,
  email      VARCHAR(150) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, purpose)
) ENGINE=InnoDB;

ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL;
