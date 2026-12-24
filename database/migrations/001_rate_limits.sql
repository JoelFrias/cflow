-- Rate limiting persistente (también se crea automáticamente desde lib/security.php).
CREATE TABLE IF NOT EXISTS rate_limits (
  id INT AUTO_INCREMENT PRIMARY KEY,
  bucket VARCHAR(190) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (bucket, created_at)
) ENGINE=InnoDB;
