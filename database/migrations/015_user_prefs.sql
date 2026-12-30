-- Preferencias de cada persona (JSON): avisos que cerró para siempre, cómo ordenó su Inicio y hasta qué
-- novedades vio. NULL = ninguna. En el hosting, correrla UNA vez en phpMyAdmin.
ALTER TABLE users
  ADD COLUMN ui_prefs TEXT NULL DEFAULT NULL;
