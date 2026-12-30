-- «Mantener sesión iniciada». También se crea automáticamente desde lib/remember.php.
CREATE TABLE IF NOT EXISTS remember_tokens (
  selector    CHAR(32) NOT NULL PRIMARY KEY,
  user_id     INT NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  password_fp CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
