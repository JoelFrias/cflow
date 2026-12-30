-- Panel de administración, fase 5: interruptores de la app y avisos a los usuarios. En el hosting, correrla UNA vez
-- en phpMyAdmin (después de la 011).
CREATE TABLE IF NOT EXISTS app_settings (
  name  VARCHAR(40)  NOT NULL PRIMARY KEY,
  value VARCHAR(500) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  message    VARCHAR(300) NOT NULL,
  level      VARCHAR(7)   NOT NULL DEFAULT 'info',
  starts_on  DATE         NOT NULL,
  ends_on    DATE         NOT NULL,
  created_at DATETIME     NOT NULL,
  INDEX (ends_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
