-- Hora de inicio y de fin de los avisos del panel. Sin ellas, cada aviso dura el día completo, como antes.
-- En el hosting, correrla UNA vez en phpMyAdmin.
ALTER TABLE announcements
  ADD COLUMN starts_at TIME NOT NULL DEFAULT '00:00:00',
  ADD COLUMN ends_at   TIME NOT NULL DEFAULT '23:59:59';
