# Pruebas de navegador (red de seguridad)

Estas pruebas no se ejecutan en CI (necesitan Chrome y la app sirviéndose); se corren **a mano antes y después de cada
etapa de refactorización** (ver «Fase 7» en `docs/PLAN_MEJORAS.md`). Las pruebas de PHPUnit (`tests/*.php`, incluida
`PathsTest.php`) sí corren en CI.

| Script | Qué protege | Cuándo falla |
|---|---|---|
| `smoke.js` | Las 12 pantallas cargan, sin errores de JS ni respuestas HTTP ≥ 400 (escritorio y móvil) | CSS/JS mal enlazado, módulo roto |
| `flows.js` | Flujo funcional completo (cuentas, transacciones, tarjetas, ajustes, deudas, metas, recordatorios, PDF/CSV) verificando saldos | Un cambio rompe un formulario o un cálculo |
| `golden.js` | Contrato de **todas** las respuestas de `ajax/` (62 casos, incluidos errores sin sesión / sin CSRF / método GET) | Cambia una clave, un monto, un texto o el orden de una respuesta |
| `shots.js` | Aspecto de cada módulo (12 × 390/1280 px × claro/oscuro = 48 capturas) | Cambia el CSS aplicado a una pantalla |
| `a11y.js` | Accesibilidad (axe-core) de los 12 módulos × claro/oscuro × móvil/escritorio, **cada modal** y las páginas públicas (`PUBLIC=…`, `ONLY=…`, `THEMES=…`, `OUT=archivo.json`). Se audita con el aviso de cookies visible | Contraste bajo, campo sin etiqueta, botón sin nombre, región con scroll sin teclado (la regla `meta-viewport` está desactivada a propósito: el bloqueo de zoom fue una decisión de diseño) |
| `mobile.js` | Móvil a 320/360/390 px con nombres larguísimos: desbordes horizontales, textos recortados con «…», elementos fuera de pantalla y controles táctiles < 32 px (`SHOTS=carpeta` guarda capturas) | Un título queda tapado por los botones de acción, algo desborda a 320 px |
| `links.js` | Enlaces y recursos rotos de 18 páginas (≈ 850 enlaces), anclas, sitemap, manifiesto e iconos, **y errores de JavaScript en consola** de los 12 módulos con datos sembrados. `HTACCESS=1` suma las páginas 404/403 reales (Apache o producción) | Un enlace/recurso apunta a algo que no existe; una función no definida deja un módulo vacío |
| `delete-account.js` | «Eliminar mi cuenta»: dos personas con datos en todas las tablas y una segunda sesión; el diálogo (vacío / palabra mala / contraseña mala sin cerrarse / correcto), sesión cerrada, la otra sesión cae, no puede volver a entrar, el navegador conserva solo `cf-consent`; **en la BD** (recorre `information_schema`) no queda ninguna fila ni contador de la persona, la otra persona y las categorías globales no cambian, y se puede registrar de nuevo con el mismo usuario y correo. Requiere `DB_CMD` (comando que ejecuta SQL en la BD de la app y admite `-N -e "…"`) | Queda alguna fila tras borrar, falla el borrado (error de clave foránea), una sesión sigue viva o se tocan datos de otra persona |
| `forms.js` | Validación de **todos** los formularios: cada campo de cada endpoint con vacío, espacios, texto largo, no numérico, 0, negativo, notación científica, fechas imposibles, ids ajenos y arreglos; más registro/acceso/antispam y atributos del cliente. Requiere `RL_RESET_CMD` (comando que vacía `rate_limits`) | Un campo acepta basura, un error 5xx/aviso de PHP, falta `maxlength` o etiqueta |

## Preparación

```bash
npm i --no-save puppeteer-core                 # una vez (o usa un NODE_PATH que ya lo tenga)
php -S 127.0.0.1:8099 bin/router.php           # app local con su BD (config/database.php)
export BASE=http://127.0.0.1:8099
export CHROME="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
```

Cada script crea un **usuario desechable** (`…@x.com`). El registro tiene límite de intentos: si falla con «demasiados
intentos», vacía la tabla: `DELETE FROM rate_limits;`.

## Uso

```bash
E2E_USER=<usuario> E2E_PASS=<clave> node tests/e2e/smoke.js     # usa un usuario existente
node tests/e2e/flows.js                                          # → "Todo OK"
node tests/e2e/golden.js                                         # → "✓ 62 respuestas idénticas a golden.json"
node tests/e2e/shots.js antes/                                   # guarda 48 capturas
#   …se hace la etapa…
node tests/e2e/shots.js despues/
node tests/e2e/shots.js --compare antes/ despues/                # → "✓ todas idénticas"
ONLY=cards,debts node tests/e2e/shots.js carpeta/                # solo algunos módulos (≈ 1 min)
```

Si `golden.js` o `shots.js --compare` reportan diferencias que **son intencionales** (cambió una pantalla a propósito),
regenera la referencia con `GOLDEN=update node tests/e2e/golden.js` y revisa el diff de `golden.json` en el commit.
Si no son intencionales, es una regresión: no se avanza a la siguiente etapa.

## Detalles que conviene saber

- **Aviso de cookies:** `lib.js::launch()` abre las pestañas con `cf-consent=denied` ya guardado (como una persona que ya
  decidió); sin eso el banner de la primera visita tapa botones y los clics fallan. `launch({ banner: true })` lo deja
  visible (lo usan `a11y.js` y `mobile.js`).
- **Servidor local:** `php -S` no lee `.htaccess` (sin 404/403 propios ni redirección HTTPS ni compresión). Eso solo se
  comprueba con Apache o en producción (`HTACCESS=1 node tests/e2e/links.js` y `tests/SeoFilesTest.php`).

- **`golden.json`** se genera sembrando un conjunto de datos fijo (`seed.js`, fechas fijas de 2026 y vencimientos en 2030) y
  normalizando lo que cambia entre corridas (ids, marcas de tiempo, usuario). Las entradas que dependen de «hoy» (días
  restantes, mes actual: presupuestos, recurrentes, deudas, metas, flujo mensual…) comparan solo la **estructura** (claves y
  tipos), no los valores.
- **`shots.js`** congela `Date` y `Math.random`, apaga animaciones (CSS y Chart.js) y sustituye los datos del usuario y los
  ids `#123` por valores fijos. Compara siempre capturas tomadas **el mismo día**: el servidor calcula «este mes» con su fecha real.
  La comparación es byte a byte; si una difiere, ábrela y compárala a ojo (puede ser ruido de renderizado).
- **`PathsTest.php`** (PHPUnit) revisa `require`/`include`, `assets/…` y `ajax/….php` citados, el registro de módulos, el
  `.htaccess` y, ejecutando `bin/build-deploy.py`, que todo lo que la app necesita **sí llega al servidor**.

## Limpiar los usuarios desechables

Los usuarios de prueba quedan en la base local; bórralos con el script (solo toca correos `@x.com`):

```bash
mysql -u<usuario> -p <base> < tests/e2e/cleanup.sql
```
