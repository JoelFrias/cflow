-- Panel de administración, fase 1: rol y estado de la cuenta, código de 6 dígitos y registro de acciones.
-- En el hosting, correrla UNA vez en phpMyAdmin. Después: docs/plan-panel-admin.md o el README, «Panel de administración».
ALTER TABLE users
  ADD COLUMN role            VARCHAR(10)  NOT NULL DEFAULT 'user',
  ADD COLUMN status          VARCHAR(10)  NOT NULL DEFAULT 'active',
  ADD COLUMN is_test         TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN session_version INT          NOT NULL DEFAULT 0,
  ADD COLUMN last_login_at   DATETIME     NULL DEFAULT NULL,
  ADD COLUMN last_seen_at    DATETIME     NULL DEFAULT NULL,
  ADD COLUMN totp_secret     VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN totp_recovery   TEXT         NULL DEFAULT NULL,
  ADD COLUMN totp_last_step  BIGINT       NOT NULL DEFAULT 0;

-- Sin llave foránea a propósito; el borrado de la cuenta limpia la tabla.
CREATE TABLE IF NOT EXISTS admin_audit (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  admin_id       INT          NOT NULL,
  action         VARCHAR(40)  NOT NULL,
  target_user_id INT          NULL DEFAULT NULL,
  details        VARCHAR(255) NOT NULL DEFAULT '',
  ip             VARCHAR(45)  NOT NULL DEFAULT '',
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at),
  INDEX (target_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
