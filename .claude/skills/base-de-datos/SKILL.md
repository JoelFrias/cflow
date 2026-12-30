---
name: base-de-datos
description: Usar al añadir o cambiar tablas o columnas de CFlow. Qué hay que tocar para que una migración no rompa producción ni las pruebas.
---

# Cambios en la base de datos

1. `database/migrations/NNN_nombre.sql` (el siguiente número), con un comentario de para qué es.
2. Entrada en `ADMIN_MIGRATIONS` (`lib/admin_system.php`).
3. **La app debe funcionar sin la migración**: en producción se corre a mano, en phpMyAdmin, a veces después del push.
   Comprobar con `SELECT columna FROM tabla LIMIT 0` dentro de `try/catch`.
4. Tabla con datos de una persona → `user_deletion_plan()` y `ADMIN_EXPORT_NAMES` o `ADMIN_EXPORT_HIDDEN`.
   Columna de `users` que sea dato suyo → `ADMIN_EXPORT_USER`.
5. Si cambia qué datos se guardan, actualizar `pages/privacidad.php` y su fecha.
6. En producción las tablas tienen intercalaciones distintas: comparar textos entre tablas en PHP y unir por ids.
7. En local: `php bin/migrate.php`. Las pruebas arman su base con `schema.sql` más las migraciones.
