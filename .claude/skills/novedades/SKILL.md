---
name: novedades
description: Usar SIEMPRE que un cambio de CFlow se note al usar la app (herramienta nueva, mejora, arreglo visible o cambio de comportamiento), antes de hacer el commit. Añade la novedad que cada persona verá al entrar.
---

# Novedades para quienes usan CFlow

Cada persona ve al entrar lo que cambió desde la última vez (`lib/changelog.php` → `views/news_modal.php`).

1. Mira qué está publicado: `git fetch -q && git show origin/main:lib/changelog.php`.
2. Si la entrada de arriba **aún no está en `origin/main`**, añade ahí las líneas y deja `date` en el día del push.
   Si ya se publicó, crea otra **arriba** con `n` = la anterior + 1. Añadir líneas a una publicada no sirve:
   quien ya la cerró no vuelve a verla.
3. Cada línea va en `new` (herramienta nueva), `improved` (mejora) o `fixed` (arreglo).
4. Escribe para quien usa la app: español, de tú, una línea por cambio, qué gana la persona.
   Sin nombres de archivos, tablas ni migraciones.
5. No se anuncian cambios internos, pruebas ni el panel de administración.
6. `vendor/bin/phpunit tests/ChangelogTest.php`

Solo ve cada entrada quien creó su cuenta antes de su fecha y no la ha cerrado. Nunca reutilices ni bajes un `n`.
