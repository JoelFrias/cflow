-- Panel de administración, fase 4: errores de la app, correos enviados y sugerencias. En el hosting, correrla UNA vez
-- en phpMyAdmin (después de la 010). Sin llaves foráneas; el borrado de la cuenta limpia mail_log y suggestions.
CREATE TABLE IF NOT EXISTS app_errors (
  fingerprint CHAR(40)     NOT NULL PRIMARY KEY,
  source      VARCHAR(3)   NOT NULL,
  message     VARCHAR(500) NOT NULL,
  location    VARCHAR(255) NOT NULL DEFAULT '',
  trace       TEXT         NOT NULL,
  url         VARCHAR(255) NOT NULL DEFAULT '',
  user_agent  VARCHAR(255) NOT NULL DEFAULT '',
  hits        INT          NOT NULL DEFAULT 1,
  first_seen  DATETIME     NOT NULL,
  last_seen   DATETIME     NOT NULL,
  resolved_at DATETIME     NULL DEFAULT NULL,
  INDEX (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mail_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NULL DEFAULT NULL,
  kind       VARCHAR(20)  NOT NULL,
  recipient  VARCHAR(150) NOT NULL,
  ok         TINYINT(1)   NOT NULL,
  error      VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME     NOT NULL,
  INDEX (created_at),
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suggestions (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NOT NULL,
  type       VARCHAR(4)   NOT NULL,
  message    TEXT         NOT NULL,
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  status     VARCHAR(10)  NOT NULL DEFAULT 'nueva',
  replied_at DATETIME     NULL DEFAULT NULL,
  created_at DATETIME     NOT NULL,
  INDEX (status),
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
