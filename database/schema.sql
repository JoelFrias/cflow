-- CFlow: esquema BASE reconstruido a partir de las consultas del código.
-- IMPORTANTE: después de importarlo hay que aplicar las migraciones en orden (php bin/migrate.php, o cada
-- database/migrations/NNN_*.sql desde phpMyAdmin). La 004 elimina exchange_rate_to_dop (por eso sigue aquí:
-- las bases ya desplegadas partieron de este esquema y la migración necesita la columna).
CREATE DATABASE IF NOT EXISTS cflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cflow;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE currencies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(3) NOT NULL UNIQUE,
  name VARCHAR(50) NOT NULL,
  symbol VARCHAR(5) NOT NULL,
  exchange_rate_to_dop DECIMAL(15,4) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  type ENUM('cash','bank','wallet','debit_card','credit_card') NOT NULL,
  currency_code VARCHAR(3) NULL,
  balance DECIMAL(15,2) NOT NULL DEFAULT 0,
  balance_usd DECIMAL(15,2) NOT NULL DEFAULT 0,
  balance_dop DECIMAL(15,2) NOT NULL DEFAULT 0,
  credit_limit_usd DECIMAL(15,2) NULL,
  credit_limit_dop DECIMAL(15,2) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (currency_code) REFERENCES currencies(code)
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  name VARCHAR(100) NOT NULL,
  type ENUM('income','expense') NOT NULL,
  parent_id INT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_adjustment TINYINT(1) NOT NULL DEFAULT 0,
  is_global TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  account_id INT NOT NULL,
  category_id INT NULL,
  type ENUM('income','expense','transfer') NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  original_amount DECIMAL(15,2) NULL,
  original_currency VARCHAR(3) NULL,
  card_currency VARCHAR(3) NULL,
  converted_amount_dop DECIMAL(15,2) NULL,
  payment_usd_amount DECIMAL(15,2) NULL,
  payment_dop_amount DECIMAL(15,2) NULL,
  date DATE NOT NULL,
  description VARCHAR(255) NULL,
  transfer_to_account INT NULL,
  reference_id INT NULL,
  excluded_from_reports TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, date),
  INDEX (reference_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE debts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  creditor VARCHAR(150) NOT NULL,
  total_amount DECIMAL(15,2) NOT NULL,
  paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  interest_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
  due_date DATE NULL,
  status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE debt_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  debt_id INT NOT NULL,
  account_id INT NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  payment_date DATE NOT NULL,
  currency_code VARCHAR(3) NOT NULL DEFAULT 'DOP',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (debt_id) REFERENCES debts(id) ON DELETE CASCADE,
  FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB;

CREATE TABLE savings_goals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  target_amount DECIMAL(15,2) NOT NULL,
  current_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  deadline DATE NULL,
  is_completed TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE savings_contributions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  goal_id INT NOT NULL,
  user_id INT NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  contribution_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (goal_id) REFERENCES savings_goals(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reminders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NULL,
  reminder_date DATE NOT NULL,
  is_recurring TINYINT(1) NOT NULL DEFAULT 0,
  recurrence_interval VARCHAR(20) NULL,
  completed TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Datos base
INSERT INTO currencies (code, name, symbol, exchange_rate_to_dop) VALUES
  ('DOP','Peso Dominicano','RD$',1),
  ('USD','Dólar Estadounidense','US$',60.0000);

-- Categorías globales. IMPORTANTE: el código usa category_id = 12 como "Pago de deuda".
INSERT INTO categories (id, user_id, name, type, is_global, is_adjustment) VALUES
  (1,NULL,'Salario','income',1,0),
  (2,NULL,'Otros ingresos','income',1,0),
  (3,NULL,'Ajuste a favor','income',1,1),
  (4,NULL,'Ajuste en contra','expense',1,1),
  (5,NULL,'Alimentación','expense',1,0),
  (6,NULL,'Transporte','expense',1,0),
  (7,NULL,'Vivienda','expense',1,0),
  (8,NULL,'Salud','expense',1,0),
  (9,NULL,'Entretenimiento','expense',1,0),
  (10,NULL,'Educación','expense',1,0),
  (11,NULL,'Otros gastos','expense',1,0),
  (12,NULL,'Pago de deuda','expense',1,1);
