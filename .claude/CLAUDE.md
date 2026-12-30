# CFlow

App de finanzas personales (PHP 8 + MariaDB + JavaScript sin framework), usada sobre todo desde el iPhone.
Con quien la mantiene se habla en español, de tú.

## Siempre

- **Cada cambio que se note al usar la app lleva su novedad** en `lib/changelog.php` (skill `novedades`).
  Es el mensaje que cada persona ve al entrar; sin esa entrada no se entera. No hace falta que lo pidan.
- Un push a `main` publica en producción: **preguntar antes de cada push** y nunca crear ni subir etiquetas (skill `publicar`).
- El repositorio es público: ni claves, ni correos, ni datos de nadie en el código o en estos archivos.

## Skills del proyecto (`.claude/skills`)

| Skill | Cuándo |
|---|---|
| `novedades` | tras cualquier cambio visible |
| `interfaz` | al crear o cambiar pantallas |
| `base-de-datos` | al tocar tablas o columnas |
| `probar` | antes de dar algo por hecho |
| `publicar` | al hacer commit o push |

Para gráficas se usa además el skill `dataviz`, que ya viene con Claude Code.
