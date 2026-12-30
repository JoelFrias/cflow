# CFlow — Gestión de Finanzas Personales

Sistema web de gestión de finanzas personales desarrollado en PHP, con soporte para múltiples monedas (DOP y USD), diseño responsivo con navegación adaptada a dispositivos móviles, y una interfaz modular orientada al control del flujo de dinero personal.

---

## Características principales

- **Autenticación segura** con control de sesiones, límite de intentos de login y cooldown de registro por dispositivo.
- **Inicio** con balance total e indicadores del período, y tres pestañas: *Resumen* (últimas transacciones, perspectiva, cuentas), *Análisis* (gráficas) y *Pendientes* (deudas, recordatorios, recurrentes, presupuestos, metas). Sin datos muestra un mensaje y la acción para empezar.
- **Modo oscuro** automático (según el sistema) con botón para alternarlo.
- **Presupuestos mensuales** por categoría con alertas, **transacciones recurrentes** y **exportación a CSV**.
- **Gestión de transacciones** con soporte para ingresos, gastos y transferencias entre cuentas.
- **Cuentas y tarjetas** con saldos en DOP y USD. No hay tasas de cambio: en operaciones en USD el usuario indica el equivalente en RD$.
- **Metas de ahorro** para planificar objetivos financieros con progreso visual.
- **Gestión de deudas** con seguimiento de pagos y saldos pendientes.
- **Recordatorios** de pagos y eventos; los recurrentes generan la siguiente fecha al completarse.
- **Categorías** del sistema (solo lectura) y personalizadas, con subcategorías.
- **Perfil de usuario** con gestión de datos de cuenta y **eliminación definitiva de la cuenta** con todos sus datos (botón en *Mi Perfil*; ver «Privacidad»).
- **Diseño responsivo** con barra de navegación inferior en móvil y sidebar en desktop.

---

## Tecnologías utilizadas

| Capa | Tecnología |
|---|---|
| Backend | PHP 8+ |
| Base de datos | MySQL / MariaDB |
| Frontend | HTML5, CSS3, JavaScript (ES6+) |
| Framework CSS | Bootstrap 5.3 (tema claro/oscuro con tokens `--cf-*`) |
| Íconos | Font Awesome 6.0 |
| Gráficas | Chart.js (solo se carga en Inicio) |
| Alertas | SweetAlert2 |
| Analítica (opcional) | Google Analytics 4, solo con el consentimiento de la persona |

---

## Requisitos del servidor

- PHP 8.0 o superior
- MySQL 5.7 o superior
- Servidor web Apache o Nginx con soporte para PHP
- Extensión `pdo_mysql` habilitada

---

## Instalación

1. **Clonar el repositorio**

```bash
git clone https://github.com/JoelFrias/cflow.git
cd cflow
```

2. **Crear la base de datos y aplicar migraciones**

```bash
mysql -u tu_usuario -p tu_base_de_datos < database/schema.sql
php bin/migrate.php          # aplica database/migrations/*.sql pendientes
```

En hostings sin consola (p. ej. InfinityFree), importa `database/schema.sql` y luego cada archivo de
`database/migrations/` **en orden** desde phpMyAdmin, solo los que aún no hayas aplicado.

3. **Configurar la conexión**

Copia `.env.example` a `.env` (fuera del `document root` si es posible) y completa `DB_HOST`, `DB_NAME`,
`DB_USER`, `DB_PASS`. Copia `config/database.example.php` a `config/database.php`.

Datos públicos del sitio (todos opcionales, también en `.env`): `SITE_URL` (dominio con `https://`, para las URL
canónicas y la imagen al compartir), `CONTACT_EMAIL` y `SITE_OWNER` (aparecen en privacidad y términos; vacíos no se
muestra nada), `GA_MEASUREMENT_ID` (`G-XXXXXXXXXX`; **sin él no hay analítica y el aviso de cookies solo informa**) y
`GOOGLE_SITE_VERIFICATION`. Solo estas cinco claves puede leer `lib/site.php`: ninguna contraseña llega al navegador.

4. **Configurar el servidor web**

Apuntar el document root al directorio raíz del proyecto. El punto de entrada es `index.php`.
El `.htaccess` incluido bloquea `.env`, `config/`, `lib/`, `database/` y otros archivos internos (Apache), sirve
las páginas 403/404/500 propias, comprime y fija la caché de los estáticos. En Nginx replica esas reglas con
`location ... { deny all; }`.

**HTTPS:** se fuerza en dos capas. `lib/session.php` redirige (301) cualquier petición `http://` antes de abrir la
sesión (`cf_https_redirect_target()` en `lib/site.php`; entiende `X-Forwarded-Proto` y no actúa en `localhost`) y
`.htaccess` lo refuerza **solo en positivo** (si el proxy dice «http»). No añadas reglas del tipo «si `%{HTTPS}` no es
on, redirige»: detrás de un proxy que termina el TLS provocan un bucle infinito (`tests/SeoFilesTest.php` lo vigila).

5. **Verificar**

```bash
php bin/reconcile.php        # auditoría de solo lectura de saldos, tarjetas, deudas y metas
```

La zona horaria (`America/Santo_Domingo`, PHP y MySQL) y la sesión se configuran en `lib/session.php`; tu
`config/database.php` debe cargarlo (ver `config/database.example.php`).

---

## Desarrollo y pruebas

```bash
composer install
# BD de pruebas (se recrea completa en cada ejecución; el nombre debe contener "test")
mysql -u root -e "CREATE DATABASE cflow_test CHARACTER SET utf8mb4"
vendor/bin/phpunit
```

Variables opcionales: `TEST_DB_HOST`, `TEST_DB_NAME`, `TEST_DB_USER`, `TEST_DB_PASS`. Las pruebas de `bin/make-sql.php` que
crean bases temporales necesitan un usuario con permiso `CREATE DATABASE` (en CI es `root`); sin él se omiten.
GitHub Actions ejecuta lint de PHP y JS + PHPUnit en cada PR y antes de cada despliegue a `main`.

JavaScript compartido (`assets/js/core.js`): `node --test tests/js/*.test.js`.

Pruebas de navegador (puppeteer; ver `tests/e2e/README.md`): `smoke.js` recorre los módulos en escritorio y móvil y falla
ante errores de JS o HTTP; `flows.js` ejecuta los flujos completos; `golden.js` compara las respuestas JSON de `ajax/`
con `golden.json`; `shots.js` compara capturas de pantalla. Auditorías del sitio:

| Script | Qué revisa |
|---|---|
| `a11y.js` | Accesibilidad con axe-core (contraste, etiquetas, nombres de botones) en los 12 módulos × claro/oscuro × móvil/escritorio, cada modal y las páginas públicas |
| `mobile.js` | Móvil a 320/360/390 px: desbordes, títulos recortados por botones, controles táctiles pequeños |
| `links.js` | Enlaces/recursos rotos, anclas, sitemap, manifiesto, errores de JS en consola (con datos sembrados). `HTACCESS=1` añade 404/403 reales (Apache o producción) |
| `delete-account.js` | «Eliminar mi cuenta» de punta a punta (diálogo, contraseña/palabra mala, segunda sesión, re-registro) y **verifica en la BD** que no queda NINGUNA fila de la persona. Necesita `DB_CMD` (comando que ejecuta SQL en la BD de la app) |
| `forms.js` | Valida TODOS los formularios: cada campo de cada endpoint con basura, límites, fechas imposibles y arreglos; atributos del cliente. Necesita `RL_RESET_CMD` para la parte de acceso/registro |

```bash
npm i puppeteer-core   # una vez
BASE=http://127.0.0.1:8000 E2E_USER=usuario E2E_PASS=clave node tests/e2e/smoke.js
```

---

## Despliegue (InfinityFree / FTP)

1. Respaldo de la base de datos.
2. Si hay migraciones nuevas, generar el SQL e importarlo en phpMyAdmin **una sola vez** (el hosting no las aplica solo):
   `php bin/make-sql.php upgrade N > actualizar.sql`, donde *N* es la última migración que la base de producción ya tiene
   (`php bin/make-sql.php list` las enumera). Para una base vacía: `php bin/make-sql.php install > instalacion.sql`.
   Después, la auditoría (`bin/reconcile.php` en local contra una copia, o revisar saldos manualmente).
3. El `config/database.php` del servidor es propio (no se sube): debe cargar `lib/session.php`.
4. Push a `main`: Actions corre las pruebas y sube por FTP (excluye `tests/`, `bin/`, `vendor/`, `database/`, `docs/`,
   `*.md`, la documentación de FPDF y la config local). Los secretos `FTP_*` se definen en el repositorio.
   El espejo FTP **no borra** archivos: lo que se mueve o renombra deja una copia huérfana en el servidor (p. ej. la
   antigua `libs/`), inofensiva mientras `.htaccess` siga bloqueando esas carpetas; se puede borrar a mano.
   Lo que se movió a `views/` y `pages/` sí lo borra el último paso de `deploy.yml`, por su nombre.
5. Probar inicio de sesión, una transacción, el PDF de estado de cuenta y cada módulo.
6. Rotar las credenciales de BD/FTP si el sitio estuvo publicado sin el `.htaccess` actual.

---

## Correo (confirmar email y recuperar contraseña)

InfinityFree desactiva `mail()`, así que se envía por SMTP con PHPMailer (`third_party/phpmailer`). Con Gmail:

1. Crea una cuenta de Gmail solo para la app y activa la **verificación en dos pasos**.
2. En <https://myaccount.google.com/apppasswords> crea una **contraseña de aplicación** (16 letras).
3. En el `.env` del servidor: `MAIL_USERNAME=…@gmail.com` y `MAIL_PASSWORD=…`.
4. En phpMyAdmin corre una vez `database/migrations/008_account_email.sql` y `009_pending_signups.sql`.

Lo que se escribe en «Errores y sugerencias» llega a `MAIL_FEEDBACK_TO` (o a la propia cuenta si está vacío).

Con la 009, una cuenta nueva no se crea hasta que la persona confirma su correo. Quien tenga el correo sin confirmar (las cuentas anteriores, o tras cambiarlo) tiene que confirmarlo antes de usar la app. Sin esas variables o sin las migraciones, la app funciona como sin correo.

---

## Tarjetas de crédito

En «Editar tarjeta» se elige su color (migración `014_card_color.sql`). Solo se registran tarjetas de crédito: las compras con débito van en la cuenta asociada (las de débito creadas antes siguen funcionando). Con el **día de corte** y el **día límite de pago** (migración `013_card_dates.sql`), cada tarjeta muestra el balance al corte, lo pagado, lo pendiente y el consumo posterior, y avisa en Tarjetas y en Inicio:

- Desde 5 días antes de la fecha límite de pago (el corte no genera avisos).
- En rojo cuando vence y no hay ningún pago registrado desde ese corte. Cualquier pago, aunque sea parcial, quita el rojo.

El balance al corte no se guarda: se calcula con los movimientos registrados en la app. No hay avisos por correo ni notificaciones (el hosting no tiene tareas programadas).

## Panel de administración

`/admin`, con una cuenta aparte de la tuya personal. Se entra por el login normal y después pide un código de 6 dígitos (app Contraseñas del iPhone o cualquier autenticador). Para activarlo, una sola vez:

1. Corre `database/migrations/010_admin_base.sql` en phpMyAdmin (en local: `php bin/migrate.php`).
2. Agrega `APP_KEY` al `.env` de cada sitio: `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`.
3. Regístrate con una cuenta nueva y confirma su correo (con Gmail vale un alias: `tu.correo+admin@gmail.com`).
4. Conviértela en administradora desde phpMyAdmin: `UPDATE users SET role = 'admin' WHERE username = 'el_usuario_admin';`
5. Entra enseguida con esa cuenta, configura el autenticador y guarda los códigos de recuperación.

**Resumen y usuarios:** el resumen cuenta usuarios, altas, actividad y movimientos por día (sin administradores ni pruebas). En «Usuarios» puedes buscar, ver la ficha de una cuenta (fechas y cantidades, nunca montos ni descripciones), suspender o reactivar, cerrar sus sesiones, enviarle el cambio de contraseña, confirmar su correo o borrarla.

**Cuentas de prueba** (sección del panel): se crean con datos de ejemplo (vacía, básica, completa o 3,000 movimientos), se reinician, se borran y puedes «Entrar como» ellas, o usar su usuario y contraseña en otro dispositivo. No envían correos y nada de esto puede tocar la cuenta de una persona real.

**Operación** (con `database/migrations/011_admin_ops.sql` corrida después de la 010):

- **Sugerencias:** lo enviado desde «Errores y sugerencias» queda guardado además de llegar por correo; se marca como nueva, en curso o hecha y se responde desde ahí.
- **Errores:** fallos de PHP y de JavaScript agrupados, con cuántas veces y cuándo. No se guardan cifras, correos ni textos entre comillas.
- **Correo:** si está configurado, envíos recientes (dirección oculta en parte) y correo de prueba.
- **Seguridad:** quién está bloqueado por demasiados intentos, con botón para desbloquear.

Errores y correos se borran a los 30 días y el registro del panel a los 12 meses, al abrir el panel (no hay cron).

**Control** (con `database/migrations/012_admin_product.sql` corrida después de la 011):

- **Modo mantenimiento:** la app muestra un aviso y no deja hacer nada (tampoco registrarse). El panel y las cuentas de prueba siguen funcionando.
- **Interruptores:** registro de cuentas nuevas, registro por voz y «Errores y sugerencias».
- **Avisos:** mensajes con fecha de inicio y fin que cada persona puede cerrar.
- **Categorías globales:** añadir, cambiar el nombre o desactivar (no necesitan la 012). Las recurrentes que usan una desactivada siguen generándose.

**Sistema y datos:**

- **Copia de la base:** se descarga como `.sql.gz` (pide contraseña y un código nuevo). Contiene todo lo de todas las cuentas: guárdala en privado y borra las de más de 90 días (es lo que promete la política de privacidad). Para restaurar, impórtala en phpMyAdmin sobre una base **vacía**; una copia entera termina con `-- Copia completa`. El `APP_KEY` del `.env` no va dentro: guárdalo aparte o habrá que volver a configurar el autenticador.
- **Enviarle sus datos** (en la ficha de una cuenta): manda a su correo confirmado un archivo con lo que guarda la app de esa persona.
- **Limpieza y estado:** borra lo caducado y muestra versiones, tamaño de la base y migraciones que faltan.

Si pierdes el teléfono **y** los códigos, o cambia `APP_KEY`: `UPDATE users SET totp_secret = NULL, totp_recovery = NULL, totp_last_step = 0 WHERE username = 'el_usuario_admin';` y vuelve al paso 5.

## Estructura del proyecto

```
cflow/                        # La raíz es la carpeta pública del hosting: solo lo que tiene que estar ahí
├── index.php                 # Única entrada: acceso (login/registro) o la aplicación
├── robots.txt, sitemap.xml   # Buscadores; el dominio está escrito dentro (cámbialo si cambia)
├── .htaccess                 # Bloquea carpetas internas, reescribe las páginas de pages/ y sirve las de error
├── README.md, composer.*, phpunit.xml, .env.example   # Documentación y herramientas (no se publican)
├── views/
│   ├── main_layout.php       # Plantilla: sidebar, barra inferior y carga del módulo activo
│   └── modules/              # Pantallas: solo HTML (un archivo por módulo)
├── pages/                    # Páginas sueltas; se abren sin «.php» (/privacidad, /logout…)
│   ├── privacidad.php, terminos.php   # Páginas legales (texto base: revísalo con un abogado)
│   ├── logout.php            # Cierre de sesión (requiere token CSRF)
│   ├── deploy-check.php      # Verifica en producción que los archivos llegaron completos
│   └── errors/               # 403, 404 y 500 propias (no usan BD ni sesión; las 500 pueden ser por la BD)
├── config/database.php       # Conexión PDO y sesión (no versionado; ver database.example.php)
├── ajax/                     # Controladores JSON delgados; todos arrancan con ajax_boot() (lib/ajax.php)
├── lib/                      # Lógica de negocio, sin HTML ni $_POST salvo lo indicado
│   ├── view.php              # Registro único de módulos (CF_MODULES), asset() con ?v=mtime, módulo activo
│   ├── ajax.php, api.php     # Arranque común de los endpoints; json_ok/json_data/json_fail, ApiException, validaciones
│   ├── session.php, security.php   # Sesión endurecida, cabeceras, redirección a HTTPS; CSRF, límite de intentos, contraseñas, propiedad
│   ├── remember.php          # «Mantener sesión iniciada»: cookie de 90 días (su tabla se crea sola)
│   ├── mailer.php, account_email.php   # Envío de correo (SMTP) y enlaces de recuperar contraseña / confirmar email
│   ├── site.php, public_page.php   # SEO (título, canonical, Open Graph, iconos), aviso de cookies/analítica, plantilla de páginas públicas
│   ├── antispam.php          # Registro: campo trampa + tiempo mínimo (sin CAPTCHA de terceros)
│   ├── user_deletion.php     # «Eliminar mi cuenta»: borra a la persona y TODOS sus datos en una transacción (ver Privacidad)
│   ├── money.php             # Símbolos de moneda y normalización de montos
│   ├── transactions.php, adjustments.php, recurring.php   # Transacciones (+ listado), ajustes de saldo, recurrentes y presupuestos
│   ├── accounts.php, cards.php, debts.php, savings.php    # Cuentas, tarjetas (+ historial), deudas y metas
│   ├── categories.php, reminders.php, dashboard.php       # Categorías, recordatorios y consultas del Inicio
│   ├── statements.php, statement_pdf.php                  # Estado de cuenta: datos y dibujo del PDF
│   └── migrator.php          # Ejecutor de migraciones
├── assets/
│   ├── css/                  # cflow-ui.css (tokens y componentes), layout.css, auth.css, public.css, consent.css, style.css y modules/<id>.css
│   ├── js/                   # core.js (window.CF: esc, toast, money…), layout.js, auth.js, consent.js (cookies + GA4), cf-states.js, cflow-ui.js
│   │   └── modules/          # Un archivo por módulo
│   ├── img/                  # Iconos (SVG/PNG/ICO), og-image.jpg (1200×630) y login-bg.webp: ya comprimidos
│   └── site.webmanifest      # «Instalar app»
├── third_party/fpdf/         # FPDF (generación de PDF); solo se publica lo que usa en ejecución
├── database/
│   ├── schema.sql            # Esquema base
│   └── migrations/           # Cambios incrementales numerados
├── bin/                      # migrate.php, make-sql.php, reconcile.php, build-deploy.py, start.sh, router.php (CLI y herramientas)
├── docs/PLAN_MEJORAS.md      # Plan de mejoras por fases y su estado
├── docs/borrar-usuario.sql   # Borrado manual de una persona que no puede entrar (solo documentación: no se despliega)
└── tests/                    # PHPUnit (tests/*.php), tests/js (node --test) y tests/e2e (navegador)
```

**Agregar un módulo:** una entrada en `CF_MODULES` (`lib/view.php`) + `views/modules/<id>.php` + `assets/js/modules/<id>.js`
(y `assets/css/modules/<id>.css` si tiene estilos propios). El menú, la barra inferior y el título salen del registro.

**Rutas públicas que no se mueven:** el navegador usa `ajax/…`, `assets/…` y las direcciones de `CF_PAGE_URLS`
(`/privacidad`, `/terminos`, `/logout`, `/deploy-check`), que `.htaccess` sirve desde `pages/`; las antiguas
terminadas en `.php` (y `/index.php`) redirigen a las nuevas. `lib/` y
`config/` tampoco se mueven: el `config/database.php` del servidor es propio y los carga por su ruta.

**En local** usa `bin/start.sh` (o `php -S localhost:8080 bin/router.php`): `php -S` no lee `.htaccess`.

---

## Seguridad

- Contraseñas con `password_hash`; política común (8+ caracteres, letra y número).
- Token CSRF en todas las peticiones que modifican datos; cookies de sesión `HttpOnly` + `SameSite`.
- Límite de intentos persistente en BD (por IP y usuario) para login, registro y cambio de contraseña.
- Cambiar la contraseña cierra las demás sesiones.
- Salida de datos de usuario escapada en el frontend; CDNs con SRI.
- Errores de BD solo se registran en el servidor, no se envían al cliente; `display_errors` queda apagado.
- `.htaccess` bloquea `config/`, `lib/`, `bin/`, `tests/`, `vendor/`, `database/` y archivos de configuración.
- HTTPS obligatorio (ver Instalación) + HSTS; los endpoints JSON y el área privada llevan `X-Robots-Tag: noindex`.
- Secretos fuera del frontend: `lib/site.php` solo lee una lista blanca de claves públicas de `.env`; `tests/SecretsTest.php`
  busca credenciales en todo lo que llega al navegador y comprueba que `.env`/`config/database.php` no se versionan ni publican.
- Montos y tasas se validan de forma estricta (`money_in()`/`rate_in()` rechazan texto en vez de convertirlo en 0); ningún
  endpoint acepta arreglos (`campo[]=`).
- Antispam en el registro: campo trampa oculto, tiempo mínimo desde que se pinta el formulario (2 s) y aceptación de términos.
- Eliminar la cuenta exige la contraseña y escribir `ELIMINAR`, limita los intentos (5 cada 15 min) y borra en una sola
  transacción: si algo falla, no se pierde nada. Las demás sesiones de esa persona caen solas.

## Privacidad, cookies y analítica

- Cookies: `PHPSESSID` (sesión, esencial) y, en el navegador, `cf-theme` (tema) y `cf-consent` (tu decisión sobre analítica).
- Con `GA_MEASUREMENT_ID` vacío no se carga nada de terceros por analítica. Con él, **Google Analytics 4 solo se descarga si la
  persona pulsa «Aceptar analítica»**, con IP anonimizada, sin señales de publicidad y sin enviar montos ni datos personales
  (solo la página visitada, como `/app/cards`). Se puede cambiar la decisión desde «Cookies» en el pie.
- **Eliminar mi cuenta** (*Mi Perfil → Eliminar mi cuenta de CFlow*, `lib/user_deletion.php`): con la contraseña y la palabra
  `ELIMINAR` se borran de inmediato y sin copia el usuario, el correo y **todo** lo suyo (cuentas, tarjetas, movimientos,
  categorías propias, presupuestos, deudas con cargos y pagos, metas con aportes, recurrentes, recordatorios) y sus contadores
  de seguridad; la persona podría volver a registrarse con el mismo usuario y correo como si nunca hubiera existido. No se
  toca lo compartido (categorías globales, monedas). Antes se puede descargar el CSV. `tests/UserDeletionTest.php` recorre
  `information_schema` y **falla si una tabla nueva con `user_id` no se añade** a `user_deletion_plan()`.
  Quien no pueda entrar (olvidó la contraseña) y lo pida por correo: `docs/borrar-usuario.sql` hace el mismo borrado a mano
  (probado contra el código en `UserDeletionTest`).
- Lo que **no** controla CFlow: las copias de seguridad y los registros del servidor del proveedor de alojamiento, y los
  contadores de intentos por IP/texto tecleado (`rate_limits`), que se purgan solos pasadas 24 h. La política de privacidad lo dice.
- `privacidad.php` y `terminos.php` son una **plantilla base** (Ley 172-13 de la República Dominicana): revísalas con un
  profesional antes de usarlas con público real.

---

## Autor

**Franklin Joel Frías**
GitHub: [@JoelFrias](https://github.com/JoelFrias)
Email: fjoelfrias@gmail.com

---

## Licencia

Este proyecto es de uso personal. Para cualquier otro uso, contactar al autor.