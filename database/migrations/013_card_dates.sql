-- Tarjetas de crédito: día de corte y día límite de pago (1 a 31, se repiten cada mes).
-- En el hosting, correrla UNA vez en phpMyAdmin.
ALTER TABLE accounts
  ADD COLUMN cut_day TINYINT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN due_day TINYINT UNSIGNED NULL DEFAULT NULL;
