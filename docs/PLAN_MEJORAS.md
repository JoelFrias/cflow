# CFlow — Análisis y plan de implementación

Fecha: 2026-12-23 · Alcance: backend (`ajax/`, `config/`), frontend (`modules/`, `layout/`, `assets/`), esquema, despliegue.
Método: lectura completa de `ajax/*`, `config/`, `layout/`, `index.php`, schema, y revisión dirigida de `modules/*` (sinks XSS, llamadas AJAX, CSS). `php -l` pasa en todos los archivos. No se ejecutó la app contra una BD.

---

## 1. Hallazgos

### 1.1 Críticos (corregir primero)

| # | Hallazgo | Dónde |
|---|----------|-------|
| C1 | **`add_transaction` / `edit_transaction` rompen con error fatal**: llaman a `getExchangeRate()`, `convertAmount()` y `getCurrencySymbol()`, que no existen en ningún archivo del repo ni en el `config/database.php` local. Si en producción existen, hay *drift* no versionado. | `ajax/transactions.php:271,286,318,330,524,542,557,596,608` |
| C2 | **Sin protección CSRF** salvo en `auth.php`. El token se genera (`config/database.php:36`) pero ningún otro endpoint ni `fetch/$.ajax` de los módulos lo envía/verifica. Cualquier sitio puede borrar cuentas, crear transacciones, cambiar la contraseña. | todos los `ajax/*.php` excepto `auth.php` |
| C3 | **XSS reflejado** vía `?module=`: `const currentModule = '<?= $current_module ?>'` y `<title>… <?= ucfirst($current_module) ?>` sin escapar. | `layout/main_layout.php:18,756` |
| C4 | **XSS almacenado en el dashboard**: `account_name`, `creditor`, `r.title`, `r.description`, `g.name`, `category_name` se inyectan en `innerHTML` sin escapar (existe `esc()` pero no se usa). Otros módulos sí escapan. | `modules/dashboard.php:1313,1314,1339,1364,1366,1386` |
| C5 | **Posible exposición de `.env`, `config/`, `database/`**: despliegue FTP a `htdocs/` sin `.htaccess`; Apache sirve `.env` y los `.php` de config se ejecutan pero `.env` se descarga. | raíz del proyecto, `.github/workflows/deploy.yml` |
| C6 | **Fuga de información interna**: casi todos los endpoints devuelven `full_message` con mensaje de PDO, ruta de archivo y línea. | `ajax/{accounts,transactions,cards,debts,goals,profile}.php` |

### 1.2 Lógica y cálculos (integridad del dinero)

- **L1 · Dinero en `float`.** Todo el cálculo (`(float)$_POST['amount']`, `$amount * $rate`) usa binarios flotantes y no redondea a 2 decimales antes de guardar. Acumula centavos de error entre `amount`, `converted_amount_dop` y saldos.
- **L2 · Transferencias multimoneda inconsistentes.** Al crear se acredita `convertido × tasa_actual`; al **borrar** se revierte el destino con `$trans['amount']` sin convertir (`ajax/transactions.php:411-415`); al **editar** se recalcula con la tasa *de hoy* (`:519-528`). Si la tasa cambió o las monedas difieren, los saldos quedan descuadrados. Falta guardar `dest_amount` y `exchange_rate` usados en la fila.
- **L3 · Editar/borrar no respeta vínculos.** Una transacción de pago de deuda (`category_id=12`, `reference_id`) o pago de tarjeta se puede editar/borrar desde el módulo de transacciones y desincroniza `debts.paid_amount` / balances de tarjeta. Reglas de ventana inconsistentes: editar ≤ 24 h, borrar ≤ 3 días, tarjetas 3 días. Borrar un ingreso ya gastado deja saldo negativo sin aviso; el borrado no bloquea (`FOR UPDATE`) las cuentas.
- **L4 · Pago de tarjeta cuenta doble.** `pay_card` inserta un `expense` con `category_id NULL` y `excluded_from_reports=0` (`ajax/cards.php:334-351`) además del gasto original de la tarjeta → gastos duplicados en KPIs y flujo mensual. Tampoco valida que la cuenta origen sea DOP, que `card_id` sea tarjeta, ni que `pay_dop` no sea negativo (con `pay_usd>0` y `pay_dop<0` pasa la validación `:290` y aumenta saldo).
- **L5 · Reportes del dashboard.**
  - `get_balance_trend` (`ajax/dashboard.php:186-208`) calcula saldo inicial = saldo actual − neto del período; sólo es correcto si el período termina hoy y no hay gastos de tarjeta (que no tocan `balance`). Meses anteriores y años dan curvas falsas.
  - "Gastos por categoría" hace `JOIN categories` e ignora gastos sin categoría, así que no suma lo mismo que el KPI.
  - `date('M')` devuelve meses en inglés en el gráfico de flujo.
  - `debts_owed` suma deudas (sin moneda) con tarjetas en DOP.
- **L6 · Cuentas.** `update_account` permite cambiar `currency_code` sin convertir el saldo ni las transacciones históricas. `create_account` fija saldo inicial sin registrar movimiento (el PDF tiene que reconstruirlo). `delete_account` borra en cascada todo el historial aunque el saldo ≠ 0, y falla con error crudo si hay `debt_payments` (FK sin cascade).
- **L7 · Tarjetas.** Doble modelo de saldo (`balance` vs `balance_usd/balance_dop`), sin tasa de interés, fecha de corte/pago ni pago mínimo. `add_card_expense` no valida formato de fecha ni propiedad de `category_id`.
- **L8 · Deudas.** `interest_rate` se guarda pero **nunca se usa**; sólo DOP; no se puede editar una deuda; `get_debts` ordena por `due_date` con NULLs primero.
- **L9 · Metas.** Los abonos no mueven dinero de ninguna cuenta (son un contador paralelo); no se puede corregir/borrar un abono; `current_amount` es campo derivado sin recomputación; `get_goal_history.php` consulta `savings_goals.currency_code` que no está en el esquema.
- **L10 · Categorías.** `add_transaction`/`edit_transaction` no validan que `category_id` sea del usuario o global, y `get_transactions` hace `LEFT JOIN` por id → un usuario puede ver nombres de categorías ajenas.
- **L11 · Tasa de cambio.** Una sola tasa USD global (`currencies`, sembrada en 60). `modules/exchange_rates.php` existe pero **no está en el router** (`layout/main_layout.php:613`) y no tiene auth ni CSRF; no hay UI para actualizarla → todas las conversiones usan una tasa congelada, y sin histórico no se pueden reconstruir.
- **L12 · Recordatorios.** Todo el endpoint corre dentro de una transacción (incluso lecturas), no valida fecha ni `recurrence` contra whitelist, la reactivación de recurrentes es un efecto lateral de un `GET` del dashboard, y no hay notificaciones reales.

### 1.3 Seguridad (además de C1–C6)

- Rate limit **en sesión** (`auth.php:48-65`): se evade borrando la cookie. Hace falta límite por IP + usuario en BD.
- Cookies de sesión sin `HttpOnly/Secure/SameSite` ni `use_strict_mode`; no hay `session_regenerate_id` periódico ni timeout por inactividad.
- Política de contraseña inconsistente: registro ≥ 6 (`auth.php:~150`), perfil ≥ 8 + letra y número. `change_password` no invalida otras sesiones ni tiene rate limit. Sin recuperación de contraseña ni verificación de email.
- `ajax/auth.php?action=check` permite enumerar usuarios/emails sin límite.
- `logout.php` por GET (CSRF de cierre de sesión, menor) y duplicado con `auth.php?action=logout`.
- Sin cabeceras: `X-Frame-Options`/`frame-ancestors`, `Content-Security-Policy`, `Referrer-Policy`, `HSTS`.
- CDNs sin **SRI** y sin versión fija (`sweetalert2@11`, `chart.js` sin versión); Bootstrap 5.1.3, Font Awesome 6.0.0, jQuery 3.6.0 desactualizados.
- `generate_statement.php`: `year` sin tope superior, `Output('I')` sin `Content-Disposition` sanitizado (revisar nombre de archivo con `account name`).
- Consistencia de errores: `accounts.php` responde 200 con "Sesión no iniciada" en vez de 401; cada endpoint reimplementa `fail()`/`jsonResponse()`.

### 1.4 Arquitectura y mantenimiento

- `.gitignore` excluye `config/database.php` y `*.sql` → un clon **no puede arrancar**; el esquema es "reconstruido" y ya difiere de la BD real (p. ej. `currency_code` en metas).
- Sin migraciones, sin tests, sin CI de calidad (sólo deploy FTP de todo el repo, incluidos `libs/fpdf/doc` y `tutorial`).
- Lógica duplicada en 12 endpoints (auth, JSON, validación de fechas, bloqueo de cuentas, conversión).
- `functions.js` tiene código muerto (`viewCardTransactions` → endpoint inexistente, `markReminderComplete` → ruta GET inexistente, `setInterval` con condición siempre falsa).
- `README.md` está en UTF-16 (ilegible en GitHub/diffs).

### 1.5 Frontend / UX

- **~4 350 líneas de CSS inline** repartidas en `<style>` por módulo y ~640 colores hexadecimales literales; no hay tokens compartidos, cada módulo tiene su propio sistema (`--tx-*`, `--green`, `--success-light`…). `assets/css/style.css` es residual (navbar antigua).
- Sin modo oscuro, accesibilidad pobre (≈18 atributos `aria-*/role` en todo el proyecto; `user-scalable=no` en `index.php`; modales sin foco gestionado).
- Formato numérico siempre `en-US` con símbolo `RD$`; fechas en 3 formatos distintos.
- Feedback inconsistente (SweetAlert modal para éxitos, banners, alerts nativos); sin estados vacíos guiados ni *skeleton loaders*; sin onboarding para el usuario nuevo (primero debe crear cuenta → categorías → transacción).
- Faltan funciones esperables: presupuestos por categoría, transacciones recurrentes, exportar CSV/Excel, búsqueda global, adjuntos/recibos, reportes comparativos, notificaciones de vencimientos.

---

## 2. Plan de implementación

Cada fase es desplegable por sí sola. Estimación para una persona.

### Fase 0 — Hotfix (½–1 día) · *bloquea todo lo demás*
1. **C1** Crear `lib/money.php` con `getExchangeRate()`, `convertAmount()`, `getCurrencySymbol()` (leyendo `currencies`, redondeo a 2 decimales) y cargarlo desde `config/database.php`; documentar en el repo. Verificar contra producción si ya existen allí.
2. **C5** Añadir `.htaccess` raíz (`Require all denied` para `.env`, `config/`, `database/`, `libs/`, `*.sql`, `*.md`) y mover `.env` fuera de `htdocs` si el hosting lo permite. Rotar credenciales de BD y FTP si el sitio estuvo publicado sin protección.
3. **C3/C4** `htmlspecialchars` en `title`; `json_encode($current_module, JSON_HEX_TAG)` para JS (o whitelist del módulo antes de renderizar). Escapar con `esc()` los seis sinks del dashboard.
4. **C6** Quitar `full_message` de las respuestas; `error_log()` en servidor. Un único `ajax/_bootstrap.php`.
5. Quitar la ruta/archivo huérfano `exchange_rates.php` hasta rediseñarlo (Fase 3) o protegerlo con auth + CSRF.

**Aceptación:** crear/editar transacción funciona; `?module='</title><script>` no ejecuta; `curl /.env` → 403; ninguna respuesta contiene rutas ni SQL.

### Fase 1 — Seguridad base (2–3 días)
1. **CSRF global:** wrapper JS `api(url, data)` que añade `X-CSRF-Token` (token en `<meta name="csrf">`); `_bootstrap.php` exige POST + token en toda acción que escribe y responde 401/403/422 con JSON uniforme (`json_ok()/json_fail()`).
2. **Sesión:** `session_set_cookie_params(httponly, samesite=Lax, secure)`, `use_strict_mode`, timeout por inactividad, regenerar id al elevar privilegios; `change_password` invalida otras sesiones.
3. **Rate limiting en BD** (`login_attempts` por IP+usuario, backoff exponencial) para login, registro, `check`, `change_password`.
4. **Contraseñas:** una sola política (≥ 10 caracteres, bloqueo de lista común), `PASSWORD_DEFAULT` en todos lados, rehash al login si el costo cambió.
5. **Cabeceras** (CSP con nonce, `X-Content-Type-Options`, `frame-ancestors 'none'`, `Referrer-Policy`, HSTS) y **SRI + versiones fijas** de CDNs (o servir Bootstrap/jQuery/Chart.js/SweetAlert localmente en `assets/vendor`).
6. Validación de propiedad de `category_id`, `account_id`, `card_id` con un helper `ownedOrFail($table, $id, $user_id)` en todos los endpoints.
7. Cerrar `logout.php` GET; un único logout POST.

**Aceptación:** pruebas manuales/`curl` de POST sin token → 403; prueba de 10 logins fallidos → bloqueo persistente aun sin cookie; escaneo de cabeceras (securityheaders.com) ≥ A.

### Fase 2 — Integridad financiera (4–6 días)
1. **Dinero exacto:** migrar a enteros (centavos) o `bcmath` en PHP; `DECIMAL(15,2)` en BD; función `Money::mul($amount, $rate)` con redondeo bancario explícito; pruebas unitarias.
2. **Esquema de transacciones:** añadir `exchange_rate_used`, `dest_amount`, `dest_currency`, `kind` (`normal|transfer|debt_payment|card_payment|adjustment|opening_balance`) y reemplazar `category_id=12` por `kind`. Revertir/editar siempre con los valores guardados, nunca con la tasa actual (arregla **L2**).
3. **Reglas de mutación** en un servicio único `TransactionService` (crear/editar/borrar) con: bloqueo ordenado de cuentas, bloqueo por `kind` (sólo se edita/borra desde su módulo), ventana única configurable, aviso/validación de saldo negativo (**L3**).
4. **Tarjetas:** `pay_card` crea transacción `kind=card_payment` con `excluded_from_reports=1` y vínculo a la tarjeta; validar moneda/tipo de cuenta y montos ≥ 0 (**L4**); unificar saldo de tarjeta en una tabla `card_balances(account_id, currency, balance)`; opcional: fecha de corte/pago e interés.
5. **Cuentas:** saldo inicial como transacción `opening_balance`; cambiar moneda sólo si no tiene movimientos; borrar → archivar (`is_active=0`) y bloquear si saldo ≠ 0 o hay vínculos (**L6**).
6. **Dashboard:** recalcular tendencia con saldo inicial = saldo al corte (suma histórica de movimientos), incluir gastos sin categoría como "Sin categoría", meses con `IntlDateFormatter`/mapa ES, deudas por moneda (**L5**).
7. **Deudas:** calcular interés (simple/compuesto mensual) y mostrar proyección; editar deuda; moneda por deuda (**L8**).
8. **Metas:** abono ligado a cuenta origen (crea transferencia a "reserva de meta" o descuenta saldo), editar/eliminar abono, `current_amount` derivado por `SUM` (**L9**).
9. **Herramienta de conciliación:** script `bin/reconcile.php` que recalcula saldos desde movimientos y reporta diferencias; ejecutarlo en producción antes y después de migrar.
10. **Tasas de cambio:** tabla `exchange_rates(date, from, to, rate)` con histórico, pantalla de gestión (auth + CSRF) y opción de actualización automática desde una API; la tasa usada queda en cada transacción (**L11**).

**Aceptación:** suite de pruebas (alta/edición/borrado de ingreso, gasto, transferencia multimoneda, pago de deuda y de tarjeta) termina siempre con `reconcile` = 0 diferencias; KPIs = suma de listados.

### Fase 3 — Arquitectura y calidad (3–4 días)
1. Estructura: `app/` (servicios, repositorios), `ajax/` delgado → sólo controladores; un `Validator` y un `Response` compartidos.
2. **Migraciones versionadas** (`database/migrations/NNN_*.sql` + runner simple), dejar de ignorar `schema.sql`; `config/database.example.php` versionado; README (UTF-8) con instalación y variables.
3. Tests: PHPUnit para `Money`, `TransactionService`, conversiones; pruebas de endpoints con BD SQLite/MySQL de test. CI GitHub Actions: `php -l`, PHPUnit, luego deploy.
4. Deploy: excluir `libs/fpdf/doc|tutorial|makefont`, `.github`, `*.md`, tests; considerar SFTP/FTPS.
5. Limpiar código muerto de `functions.js`; extraer JS de cada módulo a `assets/js/modules/*.js`.

### Fase 4 — Frontend y diseño (5–8 días, puede ir en paralelo a Fase 2)
**Sistema de diseño**
1. `assets/css/tokens.css` (colores semánticos income/expense/transfer, tipografía, radios, sombras, espaciado) + `components.css` (card, badge, tabla, modal, botón, formulario, chips). Mover los ~4 350 líneas de CSS inline y reemplazar hex literales por variables.
2. **Modo oscuro** con `prefers-color-scheme` + toggle persistente.
3. Tipografía única (Inter + mono para cifras con `font-variant-numeric: tabular-nums`) y un solo formateador `Intl.NumberFormat('es-DO')` para dinero/fechas.
4. Actualizar Bootstrap 5.3, Font Awesome 6.5, jQuery 3.7 (o retirar jQuery progresivamente).

**Experiencia**
5. Dashboard: tarjeta héroe con patrimonio neto (activos − deudas − tarjetas), variación vs. mes anterior, gráfico donut de gastos, barra de presupuesto y "próximos vencimientos" (deudas, recordatorios, pago de tarjetas) unificados.
6. **Botón de acción rápida (FAB)** "+ Transacción" en todas las pantallas y atajos de teclado (`N`, `/` para buscar).
7. Toasts no bloqueantes para éxitos, modales sólo para confirmaciones destructivas con opción **Deshacer** (ventana de 10 s).
8. Estados vacíos con guía, *skeleton loaders*, onboarding de 3 pasos (crear cuenta → categorías → primera transacción).
9. Filtros de fecha rápidos (hoy/7d/mes/año), búsqueda global, filtros guardados; paginación consistente.
10. Accesibilidad: `lang`, `aria-label` en botones icono, foco atrapado y devuelto en modales, contraste AA, quitar `user-scalable=no`, navegación por teclado.
11. Móvil: ya existe barra inferior; añadir gestos (deslizar para borrar/editar), teclado numérico (`inputmode="decimal"`) y tamaños táctiles ≥ 44 px.

### Fase 5 — Funciones nuevas (según prioridad del producto)
Presupuestos por categoría con alertas · transacciones recurrentes (suscripciones) · exportar CSV/XLSX/PDF anual · adjuntar recibos · reportes comparativos mes a mes · notificaciones (email/web push) de vencimientos · recuperación de contraseña y verificación de email · 2FA (TOTP) · multiusuario/hogar compartido.

---

## 3. Orden recomendado y riesgos

| Orden | Fase | Esfuerzo | Riesgo si se omite |
|------:|------|---------:|--------------------|
| 1 | 0 Hotfix | 0.5–1 d | App rota al registrar movimientos; credenciales y XSS expuestos |
| 2 | 1 Seguridad | 2–3 d | CSRF/ataques de fuerza bruta sobre datos financieros |
| 3 | 2 Integridad | 4–6 d | Saldos que se descuadran con cada edición/borrado multimoneda |
| 4 | 3 Arquitectura | 3–4 d | Cada cambio posterior sigue costando 12× (código duplicado) |
| 5 | 4 Frontend | 5–8 d | Deuda visual creciente (CSS inline por módulo) |
| 6 | 5 Funciones | variable | — |

**Riesgos de migración:** la Fase 2 cambia el esquema y reinterpreta transacciones existentes. Hacer **respaldo completo**, ejecutar `bin/reconcile.php` en modo sólo lectura antes, migrar en una ventana controlada y mantener un script de reversión. Confirmar primero con producción si `getExchangeRate/convertAmount/getCurrencySymbol` y la columna `savings_goals.currency_code` existen allí (el repo local no los define).

## 4. Primeras tareas concretas (sugeridas para hoy)
1. Definir los tres helpers faltantes y probar `add_transaction` / `edit_transaction`.
2. Escapar `current_module` y los seis sinks del dashboard.
3. Añadir `.htaccess` y quitar `full_message`.
4. Subir CSRF global con el wrapper `api()` (un solo cambio en JS + `_bootstrap.php`).

---

## 5. Estado de ejecución

- **Fase 0** ✔ · **Fase 1** ✔
- **Fase 2** ✔ parcial. Hecho: migración `002_integrity.sql` (`kind`, `exchange_rate_used`, `dest_amount`, `users.password_changed_at`), `lib/transactions.php` (alta/edición/borrado que revierte con los montos guardados), bloqueo de edición/borrado de pagos de deuda/tarjeta, saldos negativos bloqueados al borrar/editar, `pay_card` validado y excluido de reportes, tendencia del dashboard corregida, meses en español, "Sin categoría", cuentas (moneda/borrado protegidos), invalidación de sesiones al cambiar contraseña, `bin/migrate.php`, `bin/reconcile.php`.
- **Pendiente de Fase 2** (requiere decisión o UI): interés de deudas y edición de deuda, abonos de metas ligados a cuenta y reversibles, saldo inicial como movimiento `opening_balance`, tabla de histórico de tasas + pantalla de gestión (¿tasa global o por usuario?), tabla `card_balances`, aritmética decimal exacta con bcmath (hoy: redondeo a 2 decimales en cada paso con `money_in()`).

Despliegue: respaldar → `php bin/migrate.php` → `php bin/reconcile.php` → revisar los avisos.
- **Fase 3** ✔ parcial. Hecho: servicio de transacciones testeable (`lib/transactions.php`), `lib/api.php` (`ApiException`, `json_ok/json_fail`, `api_handle_exception`; ya usado por `ajax/transactions.php`), `lib/migrator.php`, PHPUnit (20 pruebas, BD `cflow_test` propia), CI (`ci.yml`) con lint + pruebas antes del deploy, deploy sin docs/tests/bin, README en UTF-8, `functions.js` reducido a lo que se usa.
- **Pendiente de Fase 3:** migrar el resto de endpoints a `lib/api.php` y a servicios (cards, debts, goals, accounts) con sus pruebas; extraer el JS inline de cada módulo a `assets/js/modules/*.js` (se hace junto con la Fase 4 para no mover 10 000 líneas dos veces).
- **Fase 4** ✔ parcial. Hecho: `cflow-ui.css`/`cflow-ui.js` (tokens `--cf-*`, foco visible, `prefers-reduced-motion`, enlace "saltar al contenido", `<main>`, `aria-current`, botón flotante + atajos **N** y **/**, onboarding para usuarios sin datos, chips de período en Transacciones, esqueletos de carga), viewport sin bloqueo de zoom, insight de deudas más claro, modal duplicado eliminado del dashboard, prueba de humo en navegador (`tests/e2e/smoke.js`). Se corrigió una regresión de la Fase 0 en el dashboard (`esc` fuera de alcance).
- **Pendiente de Fase 4:** modo oscuro y migración de los ~640 colores literales a `--cf-*` (hay que hacerlo módulo por módulo; un modo oscuro parcial se vería peor que ninguno), unificar Bootstrap en un solo origen (`cards.php` carga 5.3 y el resto 5.1.3), deshacer tras borrar, gestos en móvil, búsqueda global, extraer el JS inline.
- **Fase 5** ✔ parcial (se eligieron las 3 funciones de mayor valor/menor riesgo). Hecho: **presupuestos mensuales** por categoría con subcategorías, avisos al 80 %/100 % y alerta en el dashboard; **transacciones recurrentes** (semanal/quincenal/mensual/anual, día ancla, fecha fin, pausa, catch-up, reintento si falta saldo, sin cron: se ejecutan al abrir la app); **exportar CSV** con los filtros actuales (BOM UTF-8, protegido contra inyección de fórmulas). Migración `003`, `lib/recurring.php`, 7 pruebas nuevas (27 en total).
- **Pendiente de Fase 5:** adjuntar recibos, reportes comparativos mes a mes, notificaciones por correo/push, recuperación de contraseña y verificación de email, 2FA, hogar compartido. Cada una requiere decisiones de producto (proveedor de correo, almacenamiento, modelo multiusuario).

- **Fase 2 · tasas de cambio eliminadas** ✔ (decisión del usuario): ya no existe ninguna tasa. En cuentas en USD (ingresos/gastos, gastos/créditos de tarjeta) el usuario escribe el **equivalente en RD$**; en transferencias entre monedas distintas escribe **cuánto recibe la cuenta destino**. Migración `004` (borra `currencies.exchange_rate_to_dop` y `transactions.exchange_rate_used`, completando antes el monto destino de transferencias antiguas), `lib/money.php` sin conversión, dashboard y cuentas muestran totales **por moneda** (sin sumar RD$ con US$), tendencia solo de cuentas en RD$, recurrentes solo en cuentas en RD$. Quedan pendientes de Fase 2: interés/edición de deudas, abonos de metas ligados a cuenta, saldo inicial como movimiento, bcmath.
- **Fase 2 · deudas y metas** ✔: migración `005`, `lib/savings.php`, `lib/debts.php`. **Metas:** abono opcionalmente descontado de una cuenta en RD$ (genera un movimiento `goal_contribution`, fuera de reportes de gasto), **revertible** desde el historial (devuelve el dinero y reabre la meta), **editar** meta. **Deudas:** **editar** (acreedor, total, interés anual, vencimiento; el total no puede bajar de lo pagado), **cargos de interés/mora** con historial reversible y sugerencia mensual según la tasa, vencimiento opcional sin romper la tarjeta. **Bugs corregidos:** el `UPDATE` de abonos marcaba la meta como completada antes de tiempo (MariaDB evalúa las columnas en orden); pagos de deuda nuevos quedaban con `kind='normal'` (editables desde Transacciones); `ajax/get_goal_history.php` (roto, sin uso) eliminado. `bin/reconcile.php` revisa metas y abonos. Pendiente de Fase 2: saldo inicial como movimiento y bcmath.
- **Fase 3 · servicios** ✔: la lógica de dinero de **cuentas** (`lib/accounts.php`), **tarjetas** (`lib/cards.php`: gasto, devolución, pago, eliminar, revertir movimiento), **deudas** (`lib/debts.php`: crear, pagar, revertir pago, eliminar, editar, cargos) y **metas** (`lib/savings.php`) salió de los `ajax/` a servicios con una transacción de BD por operación; los endpoints quedaron delgados (`ajax/accounts.php` 216→80 líneas, `cards.php` 693→311, `debts.php` 509→183) con `api_handle_exception`. 48 pruebas (182 aserciones). Corrección incluida: no se puede eliminar un gasto de tarjeta que ya fue pagado (dejaba la deuda en negativo). Pendiente: `categories`, `reminders`, `profile`, `dashboard` y `generate_statement` siguen con su manejo de errores propio (sin lógica de dinero), y la extracción del JS inline va con la Fase 4.
- **Fase 2 · saldo inicial** ✔ (migración `006`): el saldo inicial de una cuenta ahora es un movimiento `opening_balance` (fuera de reportes, no editable); las cuentas existentes recibieron el suyo calculado (saldo − efecto de sus movimientos). `bin/reconcile.php` exige ahora saldo = suma de movimientos. **bcmath: no se hizo a propósito** — toda la aritmética de saldos la hace MariaDB en `DECIMAL` y PHP solo compara/redondea a 2 decimales, así que no hay acumulación de errores de coma flotante que justifique la dependencia.
- **Fase 4** ✔: **modo oscuro** (automático según el sistema + botón sol/luna en el menú, recordado en el navegador, sin parpadeo al cargar; gráficos y diálogos incluidos) con ~700 colores fijos migrados a variables `--cf-*` en los 11 módulos y `style.css`; **Bootstrap unificado en 5.3.3** con SRI (se quitó el 5.3 sin integridad que cargaba Tarjetas y su SweetAlert duplicado); **JS de cada módulo extraído** a `assets/js/modules/*.js` (con versión por `filemtime` para caché); **deshacer** tras eliminar una transacción (toast 8 s que la vuelve a crear); los movimientos de sistema (saldo inicial, pagos de deuda/tarjeta, abonos a metas) se muestran bloqueados en Transacciones y no cuentan en el resumen.
- **No hechos (decisión):** gestos de deslizar en móvil y búsqueda global (valor bajo frente a su costo); `categories/reminders/profile/dashboard/generate_statement` no migrados a `lib/api.php` (ya no filtran detalles y no mueven dinero); recibos adjuntos, reportes comparativos, correo/push, recuperación de contraseña, verificación de email, 2FA y hogar compartido (necesitan decisiones de producto: proveedor de correo, almacenamiento de archivos, modelo multiusuario).

---
**Revisión de áreas no tocadas ✔** — recordatorios (sin fuga `debug`, validación, al completar uno recurrente se crea la siguiente fecha, "vencido" ya no marca los de hoy, etiquetas en español, el widget del dashboard muestra vencidos), categorías (se listan las del sistema en solo lectura, `lib/categories.php` único para alta con validación de tipo del padre), login/registro (hash ficticio para tiempo constante, límites de longitud, claves de rate-limit largas con hash, usuario admite `.` y `-`), estado de cuenta PDF (transferencias entrantes usan `dest_amount`), dashboard (rango máx. 5 años, errores genéricos), títulos de SweetAlert escapados. Tests: 55 / 217 aserciones.
**Unificación visual ✔** — Tarjetas, Recordatorios y Categorías usan la barra superior estándar (`.cf-bar` en `cflow-ui.css`, igual que Cuentas/Metas). Tarjetas: eliminado el envoltorio `<html>/<head>/<body>` del módulo, slider móvil alineado con el contenido. Fix: el KPI del dashboard fallaba (HTML en vez de JSON) cuando existía una tarjeta de débito (`currency_code` nulo).
**Rediseño del Inicio ✔** — Tarjeta de resumen (balance + ingresos/gastos/flujo/adeudado), accesos rápidos en chips y 3 pestañas: Resumen (últimas transacciones, perspectiva, cuentas), Análisis (gráficas, creadas al abrir la pestaña) y Pendientes (deudas, recordatorios, recurrentes, presupuestos, metas; contador en la pestaña). Nuevo: cuentas, presupuestos y próximos recurrentes. Sin datos: mensaje + acción en lugar de tablas/gráficas vacías. Backend: `get_accounts`, `get_budgets`, `get_upcoming_recurring`, `has_movements`; deudas vencidas visibles.

---
# Fase 6 — Cierre y publicación (pendientes) · un único commit al final

Orden de ejecución. Marcar cada paso al terminarlo; el commit solo se hace tras el paso 6.

## 1. Limpieza de código pendiente
- [x] `database/schema.sql`: **se conserva** `exchange_rate_to_dop` a propósito (es el esquema base; la migración 004 necesita la columna y las BD ya desplegadas partieron de él). Documentado en la cabecera del archivo. La instalación limpia (schema + migraciones) se verifica en cada ejecución de PHPUnit.
- [x] `lib/accounts.php`: reemplazar `CURDATE()` (fecha del saldo inicial) por fecha de PHP; test.
- [x] Zona horaria central (en `lib/session.php`; además `display_errors` apagado): fijar `America/Santo_Domingo` una sola vez (en `lib/session.php` o `lib/security.php`) y quitar duplicados (`ajax/dashboard.php`, etc.).
- [x] Tendencia de balance del Inicio: no contar `opening_balance` como movimiento (hoy parte de 0 en cuentas creadas el mismo día).

## 2. Revisión de lo que falta por leer
- [x] `modules/profile.php` + `assets/js/modules/profile.js`: validaciones, mensajes, estilo, cambio de contraseña (cierre de otras sesiones).
- [x] `ajax/profile.php`: migrar a `lib/api.php` (errores genéricos, `json_ok/json_fail`).
- [x] `.htaccess`: HTTPS, bloqueo de `config/`, `lib/`, `database/`, `bin/`, `tests/`, `.env`, `vendor/`; cabeceras de seguridad; no listar directorios.
- [x] `.github/workflows/deploy.yml` (tests ya corrían antes del deploy; ahora CI también revisa la sintaxis JS): correr PHPUnit antes de subir por FTP, excluir `tests/`, `bin/`, `.env`, `PLAN_MEJORAS.md` del despliegue; nunca subir `config/database.php` local.
- [x] `layout/main_layout.php`: panel de bienvenida y alertas (presupuesto/recordatorios) más compactos en móvil; el panel de 3 pasos se oculta al completarse o con botón "cerrar".

## 3. Pulido visual
- [x] Modales de Tarjetas, Recordatorios y Categorías con el estilo de los de Cuentas (cabecera, etiquetas, botón guardar oscuro).
- [x] Botones de estados vacíos (Tarjetas: "Crear primera tarjeta", etc.) con el botón oscuro redondeado (`.cf-bar-btn`).
- [x] Revisión final en claro/oscuro y móvil de los 11 módulos (capturas).

## 4. Pruebas
- [x] Tests nuevos: dashboard (`get_accounts`, `get_budgets`, `get_upcoming_recurring`, `has_movements`, deudas vencidas), tendencia sin `opening_balance`, tarjeta de débito no rompe KPIs.
- [x] `vendor/bin/phpunit` verde, `php -l` de todo PHP, `node --check` de todo JS.
- [x] Prueba de navegador `tests/e2e/smoke.js` (11 módulos × escritorio/móvil) en "Todo OK".
- [x] Prueba funcional móvil de Tarjetas (slider, pestañas, modales) y de guardar desde el Inicio.
- [x] `bin/reconcile.php` → "Todo cuadra".

## 5. Documentación
- [x] `README.md`: instalación (schema + migraciones), despliegue por FTP/phpMyAdmin, variables de configuración, cómo correr tests.
- [x] `PLAN_MEJORAS.md`: marcar todas las fases como hechas.

Notas del bloque: corregido el límite de usuario a 20 caracteres (la columna es VARCHAR(20)); `api_handle_exception` ya no muestra mensajes de `Error` internos; consultas del Inicio extraídas a `lib/dashboard.php` con tests (60 tests / 222 aserciones).

## 6. Revisión previa al commit
- [ ] `/code-review` sobre todo el cambio; corregir hallazgos reales.
- [ ] `git status`: confirmar que no entren secretos (`.env`, `config/database.php`, `vendor/`, volcados de BD, capturas).
- [ ] **Un único commit** (mensaje en español/inglés consistente con el historial) con el trailer de coautoría.

## 7. Publicación (lo hace el usuario, con mi guía)
- [ ] Respaldo de la BD de producción.
- [ ] Aplicar migraciones 002 → 006 en orden (phpMyAdmin) y ejecutar `reconcile` (o su equivalente).
- [ ] `config/database.php` de producción: cargar `lib/session.php`, zona horaria `America/Santo_Domingo`, `SET time_zone = '-04:00'`, sin `getUSDRate`.
- [ ] Subir archivos (deploy), probar login, crear transacción, PDF de estado de cuenta y cada módulo.
- [ ] Rotar credenciales de BD y FTP si el sitio estuvo publicado sin el nuevo `.htaccess`.

## Decisiones ya tomadas (no entran en el plan)
Sin bcmath (la BD calcula en DECIMAL) · sin tasas de cambio (el usuario escribe el equivalente en RD$) · recurrentes solo en cuentas RD$.


---

# Fase 7 — Reorganización del proyecto (sin romper nada)

Fecha: 2026-12-26 · Base: `main` @ `e8d3743` · Estado: **propuesto, sin ejecutar**.
Datos medidos hoy: 74 tests / 284 aserciones · 12 módulos · ~20 000 líneas propias · 83 archivos publicados.

## 7.0 Diagnóstico resumido

| # | Problema | Evidencia medida |
|---|---|---|
| P1 | Agregar un módulo obliga a editar ~6 sitios | `layout/main_layout.php` (lista válida l.17, `switch` ~l.680, menú lateral ~l.630, menú «Más» ~l.750, `moduleLabels` ~l.863, `drawerModules` ~l.848, `<title>` l.42) + `tests/e2e/smoke.js` l.13 |
| P2 | CSS embebido en PHP | `modules/*.php`: ~3 600 de ~6 000 líneas son `<style>` (transactions 820/1205, cards 571/1005, accounts 504/768, debts 474/619, goals 438/607). `layout/main_layout.php`: 521 líneas CSS + 174 JS. `index.php`: 84 CSS + 337 JS |
| P3 | JS con helpers duplicados | `esc` en 7 archivos, `fmt` en 5, `showError`/`showSuccess` en 4; 10 constantes globales `*_AJAX_URL`; 78 `onclick=` |
| P4 | `ajax/` sin patrón único | 10 usan `json_ok/json_fail`, 7 `echo json_encode`, 1 `jsonResponse` propio; 3 estilos de comprobar sesión; `require_once '../…'` depende del directorio de trabajo; arranque copiado en cada archivo |
| P5 | Lógica y SQL en endpoints grandes (sin tests) | `ajax/dashboard.php` 534 l., `ajax/generate_statement.php` 603 l., listados en `ajax/cards.php` y `ajax/transactions.php` (72 consultas en `ajax/` vs 111 en `lib/`) |
| P6 | Nombres/raíz confusos | `lib/` (propio) vs `libs/` (FPDF); en raíz: `PLAN_MEJORAS.md`, `start.sh` |

**Fuera de alcance (decisión):** framework, bundler, autoload de Composer (`vendor/` no se publica), URLs «bonitas», quitar el `$pdo` global, mover `ajax/` o `assets/`.

## 7.1 Reglas de oro (aplican a TODAS las etapas)

1. **Una etapa = uno o más commits pequeños; nunca mezclar «mover archivos» con «cambiar lógica».** Mover con `git mv` (conserva historial).
2. **Cada commit deja el proyecto funcionando**: la referencia nueva y el archivo nuevo entran en el mismo commit; si hay que mantener algo viejo un tiempo, se deja un puente (ver 7.4).
3. **No se renombran rutas públicas**: el navegador usa URLs relativas a `/index.php` (`ajax/x.php`, `assets/...`). Moverlas rompe todos los `fetch` y `<script src>`.
4. **Un solo módulo a la vez** para CSS/JS; verificar y recién después el siguiente.
5. **Sin push sin confirmación del usuario**, y **una etapa por despliegue** (si algo falla se sabe cuál fue).
6. Etiquetar al terminar cada etapa (`git tag fase7-eN`) para poder volver con `git revert`.

## 7.2 Mapa de dependencias de rutas (lo que se rompe si se mueve algo)

| Quién referencia | Cómo | Qué hay que actualizar si cambia el destino |
|---|---|---|
| `ajax/*.php` | `require_once '../config/database.php'`, `'../lib/…'` (relativo al directorio de trabajo = `ajax/`) | Todas las líneas `require`; `ajax/generate_statement.php:9` → `'../libs/fpdf/fpdf.php'` |
| `lib/*.php` | `require_once __DIR__ . '/…'` (`transactions`, `cards`, `dashboard` → `adjustments.php`); `config/database.php` → `__DIR__ . '/../lib/session.php'` | Solo si se mueve `lib/` |
| `layout/main_layout.php` | `include $module_path` (`modules/<id>.php`, relativo a la raíz); `__DIR__ . '/../assets/js/…'` para `?v=filemtime` | Mapa módulo→archivo; helper de versión de assets |
| `modules/*.php` | `<script src="assets/js/modules/<id>.js?v=<?= filemtime(__DIR__.'/../assets/js/modules/<id>.js') ?>">` | Rutas de JS/CSS por módulo |
| JS de módulos | `fetch('ajax/<x>.php')` (relativo a la página raíz) | Nada si no se mueve `ajax/` (regla 3) |
| `index.php`, `layout/main_layout.php` | `<link href="assets/css/…">`, formularios `action="logout.php"` | Nada si no se mueven `assets/` ni `logout.php` |
| `.htaccess` | `RedirectMatch 403 ^/(config\|database\|lib\|libs\|bin\|tests\|vendor\|logs\|\.github)` y `FilesMatch` (`.md`, `.sql`, `.sh`…) | **Agregar** cada carpeta interna nueva (`docs`, `third_party`) y **mantener** `libs` mientras exista en el servidor |
| `bin/build-deploy.py` | Regex `SKIP`: `^(tests\|bin\|vendor\|database)/`, `libs/fpdf/(doc\|tutorial\|makefont)/`, `libs/fpdf/[^/]*\.(htm\|css\|txt)$`, `\.md$`, `start.sh` | Actualizar al renombrar `libs/` o agregar carpetas que no deben publicarse |
| `.github/workflows/ci.yml` | `php -l` con `-not -path './libs/*'`; `node --check` solo sobre `assets/js/*.js` y `assets/js/modules/*.js` | Excluir la nueva ruta de FPDF; **cualquier JS en una subcarpeta nueva quedaría sin revisar** → dejar los JS nuevos en `assets/js/` o ampliar el glob |
| `tests/bootstrap.php` | `require __DIR__ . '/../lib/<x>.php'` explícito por archivo | Agregar/quitar cada `lib/` nueva |
| `tests/e2e/smoke.js` | Lista `MODULES`; ya falla ante cualquier respuesta HTTP ≥ 400 (l.27) | Mantener sincronizada con el registro (E1) |
| `deploy-check.php` + `deploy-manifest.json` | Manifiesto = archivos versionados no excluidos | Automático; no mover `deploy-check.php` |
| `README.md` | Sección «Estructura del proyecto» | Actualizar al final de cada etapa que mueva archivos |

**Producción (hosting gratuito):** el espejo FTP **no borra** archivos. Todo archivo movido/renombrado deja una copia huérfana en el servidor. Es inofensivo mientras `.htaccess` siga bloqueando esas carpetas y ningún código la use, pero **nunca se debe depender de que «el viejo ya no esté»**. Limpieza manual opcional desde el administrador de archivos al final.

## 7.3 Etapas

Orden: **E0 → E1 → E2 → E3 → E4 → E5 → E6**; E7 es independiente. Esfuerzo: S (≤½ día) · M (1 día) · L (2 días).

**Estado: E0–E7 hechas** (resultados al final de cada etapa y balance en 7.8).

### E0 — Red de seguridad (S–M) · *no cambia comportamiento* · ✅ **HECHA**
Sin esto, las etapas siguientes se hacen a ciegas. Solo añade pruebas y herramientas; no toca código de la app.

| Entregable | Archivo | Qué comprueba |
|---|---|---|
| Rutas (PHPUnit, corre en CI) | `tests/PathsTest.php` (7 pruebas) | Cada `require`/`include` literal existe (resolviendo `__DIR__` y el directorio de trabajo de `ajax/`); cada `assets/…` y `ajax/….php` citado existe; `$valid_modules` ↔ `switch` ↔ `modules/*.php` ↔ `assets/js/modules/*.js` ↔ enlaces del menú ↔ `MODULES` de `smoke.js`; `.htaccess` bloquea las carpetas internas (y cualquier carpeta nueva con PHP); y, ejecutando `bin/build-deploy.py`, **todo lo que la app necesita llega al servidor** y nada privado se publica |
| Flujo funcional | `tests/e2e/flows.js` (57 comprobaciones) | Cuentas, transacciones (alta/edición/borrado/transferencia/USD), categorías, presupuestos, recurrentes, tarjetas (deuda inicial, aviso de límite, pago), ajustes de saldo (no afectan reportes), deudas, metas, recordatorios, Inicio, perfil, CSV y PDF — verificando saldos reales |
| Contrato de endpoints | `tests/e2e/golden.js` + `golden.json` (62 respuestas) | Cada acción de lectura y las escrituras principales de `ajax/*.php`, más errores (sin sesión, sin CSRF, método GET, acción desconocida). Ids/fechas/usuario normalizados; las que dependen de «hoy» comparan solo la estructura |
| Aspecto | `tests/e2e/shots.js` (48 capturas) | 12 módulos × 390/1280 px × claro/oscuro; `--compare` byte a byte |
| Apoyo | `tests/e2e/lib.js`, `seed.js`, `cleanup.sql`, `README.md` | Utilidades comunes, datos fijos compartidos, limpieza de usuarios `@x.com`, instrucciones |

**Línea base (sobre el código actual, `e8d3743`):**
- PHPUnit: **81 pruebas, 1.017 aserciones** en verde (74/284 anteriores + 7 de `PathsTest`).
- `smoke.js`: «Todo OK» · `flows.js`: **57/57** · `golden.js`: **62/62** idénticas · `bin/reconcile.php`: «Todo cuadra».
- Capturas: 3 corridas completas con usuarios distintos → **48/48 idénticas byte a byte**.

**Cómo se comprobó que las pruebas sirven (no solo que pasan):** se introdujeron roturas a propósito y se confirmó que cada
herramienta las detecta, y que el código se restauró después: `require` a un archivo inexistente, asset inexistente en el
layout, `.htaccess` sin bloquear `lib/`, una regla de publicación que excluye `assets/css/` (→ `PathsTest`); ajuste que cuenta
como gasto, pago de tarjeta que ignora el monto, error de JS en Ajustes (→ `flows.js`); mensaje de error distinto, clave
renombrada, orden de listado invertido (→ `golden.js`); `border-radius` de `.db-card` cambiado (→ `shots.js`).

**Lecciones que ya están incorporadas en las herramientas (no repetirlas en E1–E7):**
- `shots.js` **no usa `fullPage`**: Chrome recompone los elementos `position: fixed` (barra lateral/inferior, FAB) con ruido de
  subpíxeles y las capturas dejaban de ser reproducibles (3–4 de 48 variaban). Se ajusta el viewport a la altura del documento.
  También normaliza ids `#123` y los datos del usuario de prueba, y congela `Date`/`Math.random`/animaciones.
- Comparar capturas **del mismo día** (el servidor calcula «este mes» con su fecha).
- `golden.js` normaliza también `transfer_to_account` (guarda un id pero no termina en `_id`).
- **Hallazgo para E2:** `.db-top-bar` en `modules/debts.php` es CSS muerto (ninguna plantilla lo usa). Al extraer el CSS se
  mueve tal cual; limpiarlo es una tarea aparte, no se mezcla con E2.
**Aceptación (cumplida):** todo en verde sobre el código actual. **Riesgo:** nulo (solo añade pruebas).

### E1 — Registro único de módulos (S) · ✅ **HECHA** (`b89dfb8`)
- **Nuevo `lib/view.php`**: arreglo `CF_MODULES` (id → título, ícono, archivo `modules/<id>.php`, JS, en menú lateral, en «Más», en barra inferior) y helper `asset(string $ruta): string` que devuelve `assets/…?v=<filemtime>` usando `dirname(__DIR__)`.
- **`layout/main_layout.php`** consume el registro en los 7 puntos de P1 (lista válida, `switch`, menú lateral, «Más», `moduleLabels`/`drawerModules` emitidos como JSON, `<title>`). El HTML generado debe quedar **idéntico**: se compara el HTML del menú antes/después (normalizando espacios).
- **`tests/ModulesRegistryTest.php`**: cada entrada tiene su `.php` y `.js`; los ids coinciden con `MODULES` de `tests/e2e/smoke.js`.
- **No** se mueven los archivos de `modules/`.
- **Riesgos:** orden de las opciones del menú y estado «activo» (`aria-current`); la barra inferior móvil tiene 4 ítems fijos + «Más». **Mitigación:** comparación del HTML y captura móvil.
- **Aceptación:** agregar un módulo = 1 entrada en el registro + sus 2 archivos.
- **Resultado:** `lib/view.php` (`CF_MODULES`, `cf_module_*`, `asset()`); el layout recorre el registro en sidebar, barra inferior, «Más» y título. HTML de los 12 módulos y del módulo inválido **idéntico** al anterior. `tests/ModulesRegistryTest.php`. Se eliminó `$base_path` (código muerto).

### E2 — CSS y JS embebidos a archivos (M–L) · ✅ **HECHA** (`8d90b86`)
Verificado hoy: **ningún `<style>` tiene PHP dentro** y **ninguno usa `url(...)`** → se pueden extraer sin tocar su contenido. Los `<script>` del layout tienen 1 línea con PHP (`$current_module`/token) que se pasa por `window.CFLOW = {…}` o `data-*`.
1. **E2a — `layout/main_layout.php`** (l.78–598) → `assets/css/layout.css`, enlazado **justo después de `cflow-ui.css`** (misma posición que el `<style>` actual → misma cascada).
2. **E2b — un módulo por vez**, de menor a mayor: `adjustments`, `recurring`, `budgets`, `profile`, `reminders`, `categories`, `dashboard` (2 bloques, se concatenan en orden), `goals`, `debts`, `accounts`, `cards`, `transactions`. Destino: `assets/css/modules/<id>.css`. El layout agrega en `<head>`, **después de `layout.css`**, `<link href="<?= asset('assets/css/modules/'.$current_module.'.css') ?>">` solo del módulo activo.
   - **Regla crítica:** NUNCA cargar todos los CSS de módulos a la vez. Hay clases repetidas entre módulos (`.db-grid`, `.db-stat`, `.db-stats` en `dashboard.php` y `debts.php`; `.acc-card-name`, `.hdot-exp`, `.pill-overdue`…) que hoy no chocan solo porque se carga un módulo por página.
3. **E2c — `index.php`** (84 líneas CSS) → `assets/css/auth.css` (existe; se añade al final); (337 líneas JS) → `assets/js/auth.js` (en `assets/js/` para que el CI lo revise).
4. **E2d — versionado:** `style.css`, `cflow-ui.css`, `auth.css`, `layout.css` pasan a usar `asset()` (`?v=filemtime`) para que el teléfono no use CSS viejo tras desplegar.
- **Verificación:** capturas de E0 **idénticas** (comparación byte a byte; si difiere se revisa a mano) en los 12 módulos × 2 tamaños, claro y oscuro; `smoke.js` sin HTTP ≥ 400 (detecta un CSS mal enlazado).
- **Riesgos:** (a) orden de cascada → se mantiene la posición; (b) CSS que dependía de estar dentro del `<body>` → no aplica (no hay selectores por posición); (c) archivo truncado por el FTP → el despliegue ya lo repara y `deploy-check.php` lo detecta; (d) caché → E2d.
- **Aceptación:** ningún `modules/*.php` con `<style>`; `main_layout.php` < 450 líneas.
- **Resultado:** `layout.css`, `assets/css/modules/<id>.css` ×12 (solo el del módulo activo, vía `cf_module_css()`), CSS de `index.php` en `auth.css`, JS de `index.php` en `auth.js`, JS del layout en `layout.js` (recibe `window.CFLOW`). Todo con `asset()` (`?v=filemtime`). `main_layout.php` 943 → **219** líneas; `index.php` → **151**. **48/48 capturas idénticas** a las de antes de empezar; la pantalla de acceso se comparó con tolerancia de 1/255 (el desenfoque tiene ruido incluso entre dos corridas del mismo código).

### E3 — JavaScript compartido (L) · ✅ **HECHA** (`e107cb7`)
- **Nuevo `assets/js/core.js`** (en `assets/js/`, no en subcarpeta, para no salir del glob del CI), cargado en `<head>` **después de `cf-states.js` y antes de cualquier script de módulo**. Expone **un único global `window.CF`**: `esc`, `fmt`/`money`, `toast`, `showError`, `showSuccess`, `post(url, datos)` (usa `cfJson`; el token CSRF ya lo añade el `fetch` global del layout).
- **Por qué un solo global:** los módulos declaran `const`/`function` de nivel superior; si `core.js` definiera `esc`/`fmt` globales, cualquier módulo que aún tenga la suya fallaría con `SyntaxError: Identifier 'esc' has already been declared` y **la pantalla se quedaría en blanco**.
- **Antes de migrar:** auditar las 4 versiones de `showError`/`showSuccess` y las 7 de `esc`; el `CF.*` debe cubrir lo que hace cada una (mensaje + detalle, textos idénticos).
- **Migración módulo por módulo**, de menor a mayor (reminders → categories → budgets → recurring → adjustments → profile → goals → debts → accounts → cards → transactions → dashboard): borrar la copia local, usar `CF.*`; **no** reescribir lógica ni los `onclick=` existentes (78; se cambian solo si se toca esa línea por otro motivo).
- **Verificación:** `flows.js` + `smoke.js` + `node --check` (CI) + prueba manual del flujo crear/editar/eliminar del módulo migrado.
- **Aceptación:** cada helper definido una sola vez; `grep -rn "function esc\|const esc" assets/js/modules` = 0.
- **Resultado:** `assets/js/core.js` expone solo `window.CF` (congelado): `esc`, `jsArg`, `fmt`, `money`, `toast`, `error`, `success`. Los 12 módulos conservan sus nombres locales (`esc`, `showError`, `accShowError`…) como **alias de una línea** que delega en `CF.*`, así no se tocó ninguno de los ~78 `onclick`. `tests/js/core.test.js` (8 pruebas, `node --test`, con equivalencia contra las implementaciones viejas), `tests/JsModulesTest.php`, +8 comprobaciones de avisos en `flows.js`; el CI ejecuta `node --test`.
- **Desviaciones:** (1) **`post()` no se unificó**: los envoltorios de petición de cada módulo manejan los errores de forma distinta (mensaje, reintento, estado de carga) y unificarlos habría cambiado comportamiento. (2) **Un cambio visible, intencional:** Metas mostraba «RD$ 21.622 por mes» y ahora «RD$ 21.62» (el helper común formatea a 2 decimales); 47/48 capturas idénticas y las de Metas se refrescaron. (3) `axisMoney` (ejes de gráficas) se dejó fuera a propósito.

### E4 — Capa `ajax/` uniforme (M) · ✅ **HECHA** (`caee3fe`)
- **Nuevo `lib/ajax.php`** con `ajax_boot(array $libs, array $opts): array` que hace, **en el orden actual**: `config/database.php` → `lib/security.php` → `csrf_enforce()` → `lib/api.php` → `lib/money.php` → libs pedidas → cabecera JSON → comprobación de sesión → comprobación de método. Todo con `__DIR__` (elimina la dependencia del directorio de trabajo, P4). Devuelve `[$pdo, $user_id, $action]`.
- **Excepciones que NO pasan por el arranque JSON:** `ajax/auth.php` (no exige sesión), `ajax/export.php` (CSV por GET) y `ajax/generate_statement.php` (PDF); solo se les cambian los `require` a `__DIR__`. `ajax/accounts.php` conserva su lectura de acción por GET/POST hasta confirmar que ningún JS la usa.
- Un endpoint por commit, de menor a mayor. Todos pasan a `json_ok/json_fail` **manteniendo las mismas claves de respuesta** (el JS depende de ellas); el endpoint no se da por migrado hasta que su «golden» coincide.
- **Riesgos:** cambiar el orden CSRF→sesión→método (cambia códigos de error), cambiar el formato de error que el JS muestra. **Mitigación:** golden de E0 incluye casos de error (sin sesión, sin token, método GET).
- **Aceptación:** `grep -n "'\.\./" ajax/*.php` = 0; un solo estilo de respuesta.
- **Resultado:** `lib/ajax.php` (`ajax_boot`, `ajax_unknown_action`) y `json_data()` en `lib/api.php` (éxito sin `message`, para conservar las claves que lee el JS). 13 endpoints migrados; `auth`, `export` y `generate_statement` solo cambian sus `require` a `__DIR__`. Ya no queda `echo json_encode`, `jsonResponse`, `fail()` ni `jsonError` propios. `tests/AjaxLayerTest.php`.
- **Cambios de contrato decididos (y fijados en `golden.json`; ningún JS dependía de ellos):** sin sesión → siempre **401 «Sesión expirada.»** (`accounts` respondía 200 «Sesión no iniciada»); acción desconocida → siempre **400 «Acción no reconocida.»** (antes 200 con tres textos distintos, uno de ellos repetía lo recibido; `dashboard` ya respondía 400).
- `golden.js` pasó de 62 a 101 casos antes de migrar (los tres casos de error de cada endpoint protegen el orden CSRF → sesión → método).

### E5 — SQL de los endpoints grandes a `lib/` con tests (L) · ✅ **HECHA** (`2fdb00f`, `a2854b4`, `af6620a`)
Uno por commit; el endpoint queda en `json_ok(..., lib_fn(...))`.

| Endpoint (hoy) | Destino | Tests nuevos |
|---|---|---|
| `ajax/dashboard.php` (534 l.): KPIs, tendencia, flujo mensual, gastos por categoría, deudas/metas/recordatorios/recurrentes | `lib/dashboard.php`: `dash_kpis`, `dash_balance_trend`, `dash_cashflow`, `dash_expenses_by_category`, … | Reglas ya acordadas: tendencia desde el primer movimiento; flujo desde el mes del primer movimiento; ajustes excluidos |
| `ajax/cards.php`: `get_cards`, `get_card_transactions` | `lib/cards.php`: `card_list`, `card_history` | Categorías propias+globales, pagos USD/DOP, saldo inicial |
| `ajax/transactions.php`: `get_transactions`, `get_form_data` | `lib/transactions.php`: `tx_list`, `tx_form_data` | Filtros, paginación, categorías de ajuste ocultas |
| `ajax/generate_statement.php` (603 l.) | `lib/statements.php` (datos) y `lib/statement_pdf.php` (dibujo FPDF) | Saldo inicial/corrido de un estado de cuenta |

- **Regla:** primero se escribe el test contra el comportamiento actual (golden), **después** se mueve el código.
- **Riesgo:** diferencias de redondeo o de orden de filas al reescribir la consulta → se copia la consulta tal cual; optimizar es otra fase.
- **Resultado:** `lib/dashboard.php` (+12 funciones `dash_*`, incluido `dash_resolve_range` sin `$_POST`), `lib/transactions.php` (`tx_list`, `tx_form_data`), `lib/cards.php` (`card_list`, `card_history`), `lib/statements.php` (datos) y `lib/statement_pdf.php` (clase FPDF + `statement_pdf()`). Consultas **copiadas tal cual**. Tamaños: `dashboard.php` 503 → **33**, `transactions.php` 213 → **55**, `cards.php` 315 → **85**, `generate_statement.php` 603 → **33**.
- **Pruebas nuevas:** `DashboardQueriesTest` (20), `TransactionsQueryTest` (7), `CardsQueryTest` (10), `StatementsTest` (14); todas verificadas por mutación (se rompió a propósito cada regla y se confirmó que la prueba falla; así se descubrió que faltaba cubrir «un ajuste no adelanta el inicio del flujo mensual» y «corte de descripción a 55 caracteres»).
- **El golden creció de 101 a 122** y cada caso nuevo se grabó con el código **anterior** antes de mover nada.
- **Estado de cuenta (PDF):** el golden es JSON y no lo ve, así que se capturaron **14 escenarios** (4 páginas con descripciones largas y acentos, cuenta en US$, transferencias entre monedas, mes de apertura, mes anterior a la cuenta, mes vacío, saldo negativo, tarjeta → 404, parámetros inválidos → 400) con el código viejo y se compararon con el nuevo descomprimiendo los *streams* del PDF y normalizando fechas: **14/14 idénticos** (y el comparador detecta un cambio de un punto en un color).
- **Tipos conservados:** en el estado de cuenta, un mes sin créditos/débitos devuelve el entero `0` (como el código original) y no `0.0`; el PDF lo formatea igual.

### E6 — Nombres y raíz (S) · ✅ **HECHA** (`bc2876b`)
1. **`libs/fpdf` → `third_party/fpdf`** (`git mv`). Actualizar en el mismo commit: `ajax/generate_statement.php:9`, regex de `bin/build-deploy.py` (2 líneas), `-not -path` de `.github/workflows/ci.yml`, `.htaccess` (**agregar** `third_party`, **mantener** `libs` porque el servidor conservará la carpeta vieja), `README.md`. *Prueba:* generar un estado de cuenta PDF en local y en producción.
2. **`PLAN_MEJORAS.md` → `docs/PLAN_MEJORAS.md`** (ya queda fuera de la publicación por la regla `\.md$`; agregar `docs` al `.htaccess` y a `SKIP` por claridad). **`start.sh` → `bin/start.sh`** (ya cubierto por `^bin/`; quitar `start.sh` de la regex cuando ya no esté en la raíz).
3. **Se quedan en la raíz** (son URLs públicas o convenciones): `index.php`, `logout.php`, `deploy-check.php`, `.htaccess`, `composer.*`, `phpunit.xml`, `README.md`.
4. Unificar Bootstrap del login (5.1.3 → 5.3.3, con su hash SRI) **solo después de E2c**, con captura antes/después de la pantalla de acceso.
- **Resultado:** puntos 1–3 hechos con `git mv` (95 archivos de FPDF detectados como renombrados). La lista de archivos publicados es del mismo tamaño que antes (104) y la única diferencia son los 15 archivos de FPDF que se usan en ejecución, con **idéntico contenido** bajo la nueva ruta. `.htaccess` bloquea `third_party` y `docs` y **sigue bloqueando `libs`**. `PathsTest` ahora comprueba además las carpetas nuevas, que la documentación de FPDF no se publique y que no queden referencias a las rutas viejas (verificado por mutación). README con la estructura real.
- **Pendiente (opcional, no hecho):** el punto 4 (Bootstrap 5.1.3 → 5.3.3 en el login). Es el de menor valor y el único que cambia lo que ve el usuario; requiere traer el hash SRI de la CDN y comparar la pantalla de acceso a mano.

### E7 — Herramientas para la base de datos de producción (S) · independiente · ✅ **HECHA** (`ba531eb`)
Las migraciones no se aplican solas en el hosting (el SQL se importa a mano). `bin/make-sql.php` genera dos archivos: instalación completa y «actualización desde la migración N». No cambia nada en tiempo de ejecución. Hace innecesario esquivar cambios de esquema como hicimos en «Ajustes de saldos».
- **Uso:** `php bin/make-sql.php install` · `php bin/make-sql.php upgrade N` (3, 003 o 003_nombre.sql) · `list`; opciones `--out`, `--create-database`, `--no-track`.
- **Resultado:** sin conexión a la base (solo une archivos). El `install` es equivalente, sentencia por sentencia, al SQL que se instaló a mano en producción; lo único que añade es registrar las migraciones en `schema_migrations`, para que `php bin/migrate.php` no vuelva a aplicarlas. Vive en `bin/`, así que no se publica.
- **Pruebas (`MakeSqlTest`, 13):** textuales + CLI + **equivalencia en bases temporales**: el SQL de `install` y el de `upgrade` desde la 0/1/3/5 dejan las mismas tablas, columnas, índices, claves foráneas y datos base que el migrador de la app, con las mismas migraciones registradas y nada pendiente. Esas 5 pruebas necesitan permiso `CREATE DATABASE` (en CI el usuario es `root`; en local con el usuario normal se **omiten**).

## 7.4 Procedimiento estándar por etapa

1. Se trabaja en `main` con commits pequeños. Antes de empezar: árbol de trabajo limpio y la línea base de E0 en verde.
2. Implementar **un** cambio (un módulo, un endpoint).
3. Verificar, en este orden: `php -l` de todos los `.php` · `node --check` de todos los `.js` · `vendor/bin/phpunit` (≥ 74 + los nuevos) · servidor local `php -S 127.0.0.1:8099` + `smoke.js` + `flows.js` · (E2) comparación de capturas · (E4/E5) golden · `php bin/reconcile.php` · `python3 bin/build-deploy.py _deploy` y comparar la lista de archivos con el manifiesto anterior (la diferencia debe ser exactamente lo esperado).
4. **Búsqueda de rutas viejas:** `grep -rn "<ruta_antigua>"` en `ajax lib layout modules assets config index.php bin .github tests README.md .htaccess` = 0 resultados.
5. Commit con mensaje `refactor(<área>): …` y, **si el usuario lo confirma**, push.
6. Tras el push: esperar CI + despliegue en verde; abrir `deploy-check.php` (`ok:true`, `bad:[]`); comprobar desde un navegador real que los archivos nuevos responden 200 y con tamaño > 0 (el hosting a veces entrega archivos truncados); revisar las pantallas afectadas.
7. Si el despliegue falla por conexión (`max-retries exceeded`), usar «Re-run failed jobs»; no tocar el código.

**Reversión:** `git revert <commit>` + push; los archivos nuevos que queden huérfanos en el servidor no se usan y no molestan. Nunca `git reset --hard` sobre `main` ya publicado.

## 7.5 Riesgos transversales

| Riesgo | Cómo se evita |
|---|---|
| Pantalla en blanco por redeclarar un identificador JS | `core.js` expone solo `window.CF`; migrar un módulo por vez; `node --check` + `smoke.js` |
| Cascada CSS distinta tras extraer estilos | Misma posición en el `<head>`; solo el CSS del módulo activo; capturas idénticas |
| CSS/JS viejo en el teléfono tras desplegar | `?v=filemtime` en todos los assets (E2d) |
| Archivos huérfanos/truncados en el servidor | `.htaccess` mantiene los bloqueos; `deploy-check.php` valida el manifiesto; nunca depender del borrado |
| `require` roto por cambiar el directorio de trabajo | `__DIR__` en todo + `PathsTest` |
| Respuesta JSON que cambia de forma y rompe una pantalla | Golden de E0 antes de tocar cada endpoint |
| Subida lenta/cortada del hosting con más archivos (+~30) | El pipeline ya reintenta y repara; una etapa por despliegue |
| Mezclar refactor con funciones nuevas | Congelar funciones nuevas durante cada etapa; si urge algo, va en commit aparte |

## 7.6 Definición de «hecho» de la Fase 7

- `modules/*.php` sin `<style>` y todos < 300 líneas; `layout/main_layout.php` < 450; `index.php` solo HTML. *(Real: sin `<style>` ✔; layout 219 ✔; `index.php` solo HTML ✔; módulos < 450 — `cards` 434 y `transactions` 385 superan 300 porque contienen el HTML de sus modales.)*
- Agregar un módulo = 1 entrada en `lib/view.php` + `modules/<id>.php` + `assets/js/modules/<id>.js` (+ `assets/css/modules/<id>.css`).
- Cada helper JS definido una sola vez; cada endpoint con el mismo arranque y el mismo formato de respuesta; ningún `require '../…'`.
- Consultas de `dashboard`, `cards`, `transactions` y `statement` en `lib/` con tests; `ajax/*.php` < 150 líneas cada uno. *(Real: consultas en `lib/` con tests ✔; endpoints: el mayor es `auth.php` con 237 y `profile`/`debts` con 153/154, que ya delegaban en `lib/`; el resto < 115.)*
- `third_party/` en lugar de `libs/`; raíz limpia; README actualizado.
- 74 tests originales + los nuevos, `smoke.js` + `flows.js` en verde, `reconcile` «Todo cuadra», despliegue verificado en producción tras **cada** etapa.

## 7.7 Esfuerzo y orden sugerido

| Etapa | Esfuerzo | Beneficio | Riesgo |
|---|---|---|---|
| E0 Red de seguridad | S–M | Alto (habilita todo) | Nulo |
| E1 Registro de módulos | S | Alto | Bajo |
| E2 CSS/JS embebidos | M–L | Muy alto (orden, caché, tamaño) | Bajo-medio |
| E3 `core.js` | L | Alto | Medio |
| E4 `ajax/` uniforme | M | Medio-alto | Medio |
| E5 SQL a `lib/` | L | Alto (más pruebas) | Medio |
| E6 Nombres y raíz | S | Medio | Bajo |
| E7 Herramientas SQL | S | Medio (operativo) | Nulo |

Si solo se hace una parte: **E0 + E1 + E2**. Cubre P1 y P2 (el mayor desorden visible) con el menor riesgo.

## 7.8 Balance de la Fase 7 (qué se hizo, qué cambió y qué quedó)

**Commits (en orden):** `8d1af4a` E0 · `b89dfb8` E1 · `8d90b86` E2 · `e107cb7` E3 · `c26adf6` (herramienta de capturas) · `caee3fe` E4 · `2fdb00f`, `a2854b4`, `af6620a` E5 · `bc2876b` E6 · `ba531eb` E7.

**Números finales:** PHPUnit **165 pruebas, 2.315 aserciones** (al terminar E0 eran 81 y 1.017; 5 se omiten si el usuario no puede crear bases de datos) · `node --test` 8 · `flows.js` 65 comprobaciones · `golden.js` 122 respuestas · capturas 48/48 · `reconcile` «Todo cuadra».

**Cambios de comportamiento (todos intencionales, ninguno oculto):**
1. Respuestas de error unificadas en `ajax/` (sin sesión → 401; acción desconocida → 400) — E4.
2. «RD$ 21.622 por mes» → «RD$ 21.62» en Metas — E3.
3. Nada más: las 122 respuestas del golden y los 14 PDF de comparación salen idénticos.

**Hallazgos que NO se corrigieron (para decidir aparte, no se mezclan con una refactorización):**
- `card_history` con filtro por tipo calcula `balance_after` solo sobre las filas filtradas, así que ese saldo no es el real de la tarjeta (con «todos» sí lo es). Documentado en la función.
- El título de la pestaña del navegador sale de `cf_module_tab()`, que usa `ucfirst(id)` si el registro no define `tab` (p. ej. «CFlow - Transactions», en inglés). Se conservó tal cual para que el HTML no cambiara; basta añadir `'tab' => '…'` a la entrada del módulo para ponerlo en español.
- `.db-top-bar` (en `debts.css`) es CSS muerto; se movió sin cambios.
- Sumas del estado de cuenta devuelven entero `0` cuando no hay créditos/débitos (inofensivo: el PDF lo formatea igual).
- En producción quedan **archivos huérfanos** de las rutas viejas (`libs/fpdf`, y los JS/CSS que se movieron de lugar): el espejo FTP no borra. Son inofensivos mientras `.htaccess` los bloquee; se pueden borrar a mano desde el administrador de archivos.
- Una corrida aislada de PHPUnit (durante E6) mostró un segundo fallo, además del esperado, que no se volvió a ver en unas 20 repeticiones (15 seguidas en verde); no se pudo identificar cuál fue. Si reaparece en CI, es el primer sospechoso a investigar.

**Cómo se comprobó que las pruebas sirven:** en cada etapa se rompió a propósito la regla que la prueba dice proteger (un color, un límite, un signo, una ruta, un `>` por `>=`) y se comprobó que la prueba falla; donde no falló, se mejoró la prueba.

**Nota operativa para el próximo cambio de esquema:** ya no hace falta evitarlo: `php bin/make-sql.php upgrade N` genera el SQL a importar en phpMyAdmin.

---

# Fase 8 — Sitio público, legal, SEO, accesibilidad y formularios

Petición: páginas de privacidad y términos, secretos fuera del frontend, HTTPS forzado, aviso de cookies, títulos y
descripciones para Google, imagen al compartir, favicon, sitemap y robots.txt, textos alternativos, imágenes comprimidas,
velocidad, contraste, móvil (títulos tapados por los botones de acción), páginas 403/404/500, enlaces rotos, validar todos
los formularios, antispam y analítica.

## 8.1 Qué se hizo

| Tema | Resultado |
|---|---|
| Privacidad y términos | `privacidad.php`, `terminos.php` (Ley 172-13 RD), enlazadas desde acceso, pie de la app y banner. **Texto base: revisar con un abogado.** Contacto y titular salen de `.env` (`CONTACT_EMAIL`, `SITE_OWNER`); vacíos, no se muestra ningún dato personal |
| Secretos | `lib/site.php` solo lee 5 claves públicas de `.env`; `SecretsTest` escanea todo lo que llega al navegador (claves, tokens, cadenas de conexión, `getenv`, `DB_*`) y que `.env`/`config/database.php` no se versionan ni publican |
| HTTPS | Redirección 301 en PHP antes de abrir la sesión + refuerzo en `.htaccess` **solo en positivo** (ver 8.2). HSTS ya lo emitía `lib/session.php` |
| Cookies / analítica | Banner de primera visita (`cf-consent`). GA4 (`GA_MEASUREMENT_ID`) se descarga **solo tras aceptar**; sin ID no hay ninguna referencia a Google. «Cookies» en el pie reabre la decisión |
| SEO | Título y descripción por página (≤ 60 / ≤ 160), canonical, Open Graph + Twitter, `og-image.jpg` 1200×630 (54 KB), `robots.txt`, `sitemap.xml`, área privada y JSON con `noindex` |
| Iconos | Moneda dorada «$» en SVG/ICO/PNG (favicon, Apple touch, 192/512, maskable) y `site.webmanifest` |
| Imágenes / velocidad | Fondo del acceso propio en WebP (37 KB; antes 225 KB de Unsplash), jQuery eliminado (era código muerto), Chart.js solo en Inicio, Bootstrap JS y FontAwesome fuera del acceso, preload de la fuente de iconos, deflate y caché larga en estáticos |
| Contraste | 173 problemas distintos (160 de contraste) → 0 en 12 módulos × claro/oscuro × móvil/escritorio, cada modal incluido; tokens `--cf-*` y variantes `*-solid` para botones rellenos |
| Textos alternativos | 85 `<label for>`, `aria-label` en botones de solo icono y barras de progreso, `alt` en imágenes (vigilado por `SeoFilesTest`) |
| Móvil | Títulos de cuentas, metas, recordatorios, categorías, Inicio y transacciones ya no los tapan los botones (envuelven; acciones en su propia fila < 576 px); presupuestos y recurrentes no desbordan a 320 px; objetivos táctiles ≥ 36 px. `mobile.js`: 33 problemas de diseño → 0, 48 controles pequeños → 0 |
| Páginas de error | `404.php`, `403.php`, `500.php` (sin BD ni sesión) y `ErrorDocument` en `.htaccess` |
| Enlaces rotos | `LinksTest` (estático) + `links.js` (18 páginas, ≈ 850 enlaces, sitemap, manifiesto, errores de JS en consola) |
| Formularios | `forms.js`: 519 variantes inválidas/válidas sobre todos los endpoints; ver 8.2 |
| Antispam | Campo trampa + tiempo mínimo + aceptación de términos, sobre los límites por IP que ya existían. Sin CAPTCHA de terceros |
| Eliminar mi cuenta | Botón en *Mi Perfil* (`lib/user_deletion.php`, acción `delete_my_account`): contraseña + palabra `ELIMINAR`, 5 intentos / 15 min, **una transacción** que borra al usuario y todo lo suyo de las 12 tablas y sus contadores de seguridad; cierra la sesión y las demás caen solas. Se verifica antes de confirmar (0 filas) y se vuelve atrás si algo falla. `privacidad.php` y `terminos.php` describen el botón (el método antiguo era «pídelo por correo»). `docs/borrar-usuario.sql` hace lo mismo a mano para quien no puede entrar |

## 8.2 Hallazgos durante la fase (corregidos)

1. **`.htaccess` devolvía 500 en todo el sitio.** Mi primer borrador tenía un `RewriteCond` con comillas mal cerradas
   («bad flag delimiters»). Lo detectó una instancia real de Apache, no PHP ni `php -S` (que ignora `.htaccess`).
   `SeoFilesTest` ahora vigila esa forma, y también la regla «si no es https → redirige», que haría un **bucle infinito**
   detrás del proxy de InfinityFree (termina el TLS: PHP y `.htaccess` ven «http» o `%{HTTPS}=off` aunque el visitante use https).
2. **`money_in()` convertía cualquier texto en 0.** Un «Nuevo saldo» vacío en Ajustes dejaba la cuenta en 0 (−950 en la
   prueba), y saldos iniciales/límites/intereses aceptaban «abc», «NaN», `1'; DROP…`. Ahora se rechazan con mensaje (vacío
   sigue siendo 0 en los opcionales; Ajustes exige el valor). 73 entradas inválidas aceptadas → 0. Los arreglos
   (`campo[]=x`) se rechazan de entrada en `ajax_boot()`.
3. **Regresión propia: Tarjetas no pintaba el carrusel** (`esc is not defined`; el helper del archivo es `escapeHtml`). El
   audit de accesibilidad **no lo detectó** (una pantalla vacía no tiene problemas de contraste) y los de diseño tampoco; lo
   vi en una captura. Por eso `links.js` siembra datos y falla ante cualquier `pageerror`/`console.error`.
4. El registro limitaba intentos **antes** de validar: en mis pruebas, a partir del 6.º intento todo parecía «rechazado
   correctamente» sin serlo. `forms.js` reinicia el contador entre casos (`RL_RESET_CMD`).
5. El banner de cookies tapaba clics de las pruebas de flujo: `lib.js` entra ya con la decisión tomada (`banner: true` en
   `a11y.js` y `mobile.js` para auditar la primera visita).
6. **`DELETE FROM users` no funciona con pagos de deuda.** `debt_payments.account_id → accounts` es la única clave foránea
   sin cascada (RESTRICT): al borrar un usuario la cascada intenta eliminar sus cuentas antes que los pagos y MySQL aborta.
   Por eso el borrado de cuenta es explícito y ordenado (deudas y pagos antes que cuentas) y `DbTestCase` tuvo que dejar de
   limpiar con un simple `DELETE FROM users`. **Corrección de mi propio análisis:** primero anoté varias claves RESTRICT; era un
   error de mi consulta (unía `information_schema` solo por nombre de restricción, y hay nombres repetidos entre tablas). Dos
   mutaciones que «debían» fallar pasaron, lo que me hizo revisarlo; las reglas reales están en `database/schema.sql`.

## 8.3 Decisiones y cosas que NO se hicieron

- **Zoom bloqueado:** se mantiene (lo pidió el usuario en iOS). axe lo marca (`meta-viewport`); la regla está desactivada a propósito en `a11y.js`.
- **Sin CAPTCHA** (Turnstile/reCAPTCHA): se prefirió no enviar datos de la visita a un tercero. Si hubiera spam real, es el siguiente paso.
- **Borrar mi cuenta es definitivo:** no hay papelera ni «recuperar». Es lo que pide la supresión (y evita problemas legales), pero
  significa que un clic accidental no tiene vuelta: por eso exige contraseña + escribir `ELIMINAR`, el foco inicial está en «Cancelar»
  y se ofrece descargar el CSV antes. No se guarda ningún registro de auditoría de la cuenta borrada (sería conservar datos).
- **Lo que CFlow no puede borrar:** copias de seguridad y registros del proveedor de alojamiento (InfinityFree), y los contadores de
  intentos por IP/texto tecleado de `rate_limits` (caducan solos a las 24 h; no se borran los de IP para que borrar una cuenta no
  reinicie las defensas contra abuso). La política de privacidad lo dice con esas palabras: revisa el texto con un abogado.
- **Sin migración nueva:** el borrado no cambia el esquema. Si una migración futura agrega una tabla con `user_id`,
  `UserDeletionTest` falla hasta añadirla a `user_deletion_plan()` (y a `docs/borrar-usuario.sql`, que el test también compara).
- Las descripciones de más de 255 caracteres se **recortan** a propósito (los formularios ya llevan `maxlength`).
- `robots.txt` y `sitemap.xml` llevan el dominio `https://cflow.xo.je` escrito; si cambia, hay que editarlos (y `SITE_URL`).
- El servidor de desarrollo `php -S` no lee `.htaccess`: 404/403 propios, compresión y redirección solo se comprueban con Apache o en producción.
- **InfinityFree intercepta las peticiones sin cookie con un desafío JavaScript (`aes.js`).** Comprobado en producción: el navegador, al pedir `site.webmanifest` sin credenciales, recibía esa página HTML (`Manifest: Syntax error` en cada pantalla) → `<link rel="manifest" crossorigin="use-credentials">`. Para rastreadores sin cookie: Googlebot y Facebook (`facebookexternalhit`) reciben el contenido; **WhatsApp y X/Twitter reciben el desafío en lugar del HTML**, así que sus vistas previas probablemente salgan vacías (`og-image.jpg`, `robots.txt` y los estáticos sí se sirven a todos). No tiene arreglo en el código: es una limitación del hosting gratuito.
- **InfinityFree vuelve a codificar las imágenes raster** (JPEG/PNG/WebP) poco después de subirlas: `og-image.jpg` pasó de 54 538 a 89 212 bytes en disco (sigue siendo un JPEG válido de 1200×630; el `.ico` y el `.svg` no se tocan). Por eso `deploy-check.php` solo exige que esas imágenes existan y no estén vacías, y la verificación por FTP del workflow las excluye (`$SKIP_RASTER`; se suben igual). No se pudo probar `lftp` en local: si el próximo despliegue falla en «Subir por FTP y verificar tamaños», revisar esa opción `-X`.

## 8.4 Después de publicar (lista de verificación)

1. En el `.env` de producción (se sube a mano): `SITE_URL`, `CONTACT_EMAIL`, `SITE_OWNER` (opcional), `GA_MEASUREMENT_ID` (cuando exista la propiedad de GA4) y `GOOGLE_SITE_VERIFICATION` (opcional).
2. `deploy-check.php` en verde; `https://cflow.xo.je/robots.txt`, `/sitemap.xml`, `/site.webmanifest`, `/favicon.ico` en 200.
3. Probar una URL inexistente (¿404 de CFlow o la de InfinityFree?) y `/lib/session.php` (403 de CFlow). **Si InfinityFree reemplaza las páginas de error, el `ErrorDocument` no se aplica allí** y hay que dejarlas como están.
4. `http://cflow.xo.je` redirige a `https://` sin bucle.
5. Search Console: enviar el sitemap; compartir el enlace en WhatsApp/Facebook para ver la imagen.
6. Eliminar cuenta en producción: registrar una cuenta **desechable** (nunca `testIA`), crear un par de movimientos, eliminarla desde *Mi Perfil* y
   comprobar que ya no puede entrar y que el mismo usuario/correo se puede registrar de nuevo. Sin migraciones que aplicar.

## 8.5 Cifras

PHPUnit **259 pruebas, 3.197 aserciones** (antes 165 y 2.315; con BD temporal, 0 omitidas; 17 son de «eliminar cuenta») · `node --test` 8 · `golden.js` 122 idénticas ·
`flows.js` y `smoke.js` en verde · conciliación «todo cuadra» · PDF de estado de cuenta 14/14 equivalentes (solo cambia la fecha de «hoy») ·
`a11y.js` 0 problemas (176 pantallas, incluido el diálogo de eliminar cuenta) · `mobile.js` 0 · `links.js` 0 · `forms.js` 0 de 519 · `delete-account.js` 44 comprobaciones, 0 fallos (con verificación en la BD). Las 48 capturas de `shots.js` difieren **a propósito** (colores nuevos, pie legal, banner).
