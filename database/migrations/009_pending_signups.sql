-- La cuenta se crea al confirmar el correo: hasta entonces el registro espera aquí. En el hosting, correrla UNA vez en phpMyAdmin.
CREATE TABLE IF NOT EXISTS pending_signups (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  username   VARCHAR(20) NOT NULL,
  email      VARCHAR(150) NOT NULL,
  password   VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email)
) ENGINE=InnoDB;
