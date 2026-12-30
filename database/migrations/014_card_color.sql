-- Tarjetas: color elegido (1 a 12, según la paleta de assets/css/modules/cards.css). NULL = automático.
-- En el hosting, correrla UNA vez en phpMyAdmin.
ALTER TABLE accounts
  ADD COLUMN color TINYINT UNSIGNED NULL DEFAULT NULL;
