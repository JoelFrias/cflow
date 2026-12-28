<?php
// lib/site.php — Identidad pública del sitio: dirección, metadatos para buscadores y redes, iconos,
// aviso de cookies y analítica.
//
// NO necesita base de datos ni sesión: lo usan también las páginas de error (la 500 puede deberse justo a
// que la base de datos no responde) y las páginas legales públicas.
//
// SECRETOS: aquí solo se pueden leer los valores de SITE_PUBLIC_KEYS. Son datos que acaban visibles en el HTML
// de todos modos (dirección del sitio, correo de contacto, ID de medición de Google Analytics). Las claves
// privadas (base de datos, etc.) se quedan en .env / config/database.php y NUNCA pasan por este archivo;
// pedir otra clave devuelve el valor por defecto. tests/SiteTest.php lo comprueba.

require_once __DIR__ . '/view.php';       // asset(), cf_json()

/** Únicas claves de .env que este archivo puede leer (todas públicas por naturaleza). */
const SITE_PUBLIC_KEYS = ['SITE_URL', 'SITE_NAME', 'SITE_OWNER', 'CONTACT_EMAIL', 'GA_MEASUREMENT_ID', 'GOOGLE_SITE_VERIFICATION'];

const SITE_DEFAULT_URL  = 'https://cflow.xo.je';
const SITE_TITLE        = 'CFlow: finanzas personales en pesos y dólares';
const SITE_DESCRIPTION  = 'Controla tus cuentas, tarjetas, deudas, metas de ahorro y presupuestos en un solo lugar. '
                        . 'Gratis, en RD$ y US$, desde tu celular o computadora.';
const SITE_THEME_COLOR  = '#1a1a2e';
const SITE_OG_IMAGE     = 'assets/img/og-image.jpg';

/** Páginas públicas indexables (ruta relativa a la raíz; '' = inicio). Las usan sitemap.xml y los pies de página. */
const SITE_PUBLIC_PAGES = [
    ''              => ['title' => 'Iniciar sesión'],
    'privacidad.php' => ['title' => 'Política de privacidad'],
    'terminos.php'   => ['title' => 'Términos y condiciones'],
];

/**
 * Valor público de .env (o de una variable de entorno). Solo claves de SITE_PUBLIC_KEYS; cualquier otra
 * devuelve $default. El archivo se lee una sola vez por petición.
 */
function site_env(string $key, string $default = ''): string
{
    if (!in_array($key, SITE_PUBLIC_KEYS, true)) return $default;
    static $env = null;
    if ($env === null) {
        $env = [];
        $file = dirname(__DIR__) . '/.env';
        $lines = is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        foreach ($lines ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$k, $v] = explode('=', $line, 2);
            $env[trim($k)] = trim($v, " \t\"'");
        }
    }
    $v = $env[$key] ?? getenv($key);
    return ($v === false || $v === null || $v === '') ? $default : (string) $v;
}

function site_name(): string
{
    return site_env('SITE_NAME', 'CFlow');
}

/** Normaliza una dirección base: solo http(s)://dominio[:puerto], sin ruta; si no cumple, la de producción. */
function site_normalize_base_url(string $u): string
{
    $u = rtrim(trim($u), '/');
    return preg_match('#^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$#i', $u) ? $u : SITE_DEFAULT_URL;
}

/** Dirección base del sitio, sin «/» final (SITE_URL de .env, validada). */
function site_base_url(): string
{
    return site_normalize_base_url(site_env('SITE_URL', SITE_DEFAULT_URL));
}

/** URL absoluta de una ruta del sitio (''/'/' = inicio). */
function site_url(string $path = ''): string
{
    return site_base_url() . '/' . ltrim($path, '/');
}

/** Correo de contacto público (opcional); vacío si no está configurado o no es válido. */
function site_contact_email(): string
{
    $e = site_env('CONTACT_EMAIL');
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}

/** Un ID de medición de Google Analytics 4 válido («G-XXXXXXXXXX») en mayúsculas, o '' si no lo es. */
function site_normalize_ga_id(string $id): string
{
    $id = strtoupper(trim($id));
    return preg_match('/^G-[A-Z0-9]{6,12}$/', $id) ? $id : '';
}

/** ID de medición de Google Analytics 4 configurado en .env; vacío = analítica desactivada. */
function site_analytics_id(): string
{
    return site_normalize_ga_id(site_env('GA_MEASUREMENT_ID'));
}

/**
 * Dirección https:// a la que hay que redirigir esta petición, o null si no hace falta (ya es HTTPS, es local, es
 * CLI…). Pura: recibe $_SERVER para poder probarla. «Ya es HTTPS» = misma detección que usa lib/session.php para
 * marcar la cookie como Secure y emitir HSTS (HTTPS activo, o el proxy avisa con X-Forwarded-Proto: https), así que
 * no puede haber un bucle de redirecciones: si la página se sirve por https, esta función devuelve null.
 */
function cf_https_redirect_target(array $server): ?string
{
    if (PHP_SAPI === 'cli' && !isset($server['HTTP_HOST'])) return null;
    $https = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if ($https) return null;
    $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
    if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $host)) return null;     // desarrollo local
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host)) {                          // Host raro o con puerto: no se refleja
        $host = (string) parse_url(site_base_url(), PHP_URL_HOST);
    }
    $uri = (string) ($server['REQUEST_URI'] ?? '/');
    if ($uri === '' || $uri[0] !== '/' || str_starts_with($uri, '//')) $uri = '/';           // nunca //otro-sitio (redirección abierta)
    return 'https://' . $host . $uri;
}

function site_e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Etiquetas <title>, descripción, robots, canonical, Open Graph / Twitter, iconos y color del navegador.
 * No imprime charset ni viewport (cada plantilla ya los lleva).
 *
 * Opciones: title, description, path (ruta canónica relativa; null = sin canonical), robots
 * ('index,follow' | 'noindex,nofollow'), social (false = sin Open Graph/Twitter), image (ruta relativa).
 */
function site_head(array $m = []): void
{
    $title  = (string) ($m['title'] ?? SITE_TITLE);
    $desc   = (string) ($m['description'] ?? SITE_DESCRIPTION);
    $robots = (string) ($m['robots'] ?? 'index,follow');
    $path   = array_key_exists('path', $m) ? $m['path'] : '';
    $image  = site_url((string) ($m['image'] ?? SITE_OG_IMAGE));
    $name   = site_name();

    echo '<title>', site_e($title), "</title>\n";
    echo '    <meta name="description" content="', site_e($desc), "\">\n";
    echo '    <meta name="robots" content="', site_e($robots), "\">\n";
    if ($path !== null) echo '    <link rel="canonical" href="', site_e(site_url((string) $path)), "\">\n";
    if (($m['social'] ?? true) && $path !== null) {
        $alt = 'CFlow: finanzas personales en pesos dominicanos y dólares';
        foreach ([
            ['property', 'og:type', 'website'], ['property', 'og:site_name', $name], ['property', 'og:locale', 'es_DO'],
            ['property', 'og:title', $title], ['property', 'og:description', $desc], ['property', 'og:url', site_url((string) $path)],
            ['property', 'og:image', $image], ['property', 'og:image:width', '1200'], ['property', 'og:image:height', '630'],
            ['property', 'og:image:alt', $alt],
            ['name', 'twitter:card', 'summary_large_image'], ['name', 'twitter:title', $title],
            ['name', 'twitter:description', $desc], ['name', 'twitter:image', $image], ['name', 'twitter:image:alt', $alt],
        ] as [$attr, $k, $v]) {
            echo '    <meta ', $attr, '="', $k, '" content="', site_e($v), "\">\n";
        }
    }
    if ($verify = site_env('GOOGLE_SITE_VERIFICATION')) {
        if (preg_match('/^[A-Za-z0-9_-]{20,100}$/', $verify)) echo '    <meta name="google-site-verification" content="', site_e($verify), "\">\n";
    }
    echo '    <meta name="theme-color" content="', SITE_THEME_COLOR, "\">\n";
    echo '    <meta name="application-name" content="', site_e($name), "\">\n";
    site_icons();
    echo '    <link href="/', asset('assets/css/consent.css'), '" rel="stylesheet">', "\n";   // aviso de cookies + enlaces legales
}

/** Favicon (ICO + SVG + PNG), icono de iOS y manifiesto web. Rutas absolutas desde la raíz: sirven en cualquier URL, también en la 404. */
function site_icons(): void
{
    echo '    <link rel="icon" href="/assets/img/favicon.ico" sizes="48x48">', "\n";
    echo '    <link rel="icon" href="/assets/img/icon.svg" type="image/svg+xml" sizes="any">', "\n";
    echo '    <link rel="icon" href="/assets/img/favicon-32.png" type="image/png" sizes="32x32">', "\n";
    echo '    <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">', "\n";
    // use-credentials: el navegador pide el manifiesto SIN cookies por defecto, y InfinityFree responde a las peticiones sin
    // cookie con una página de desafío JavaScript (aes.js) en lugar del JSON → «Manifest: Syntax error» en cada página.
    echo '    <link rel="manifest" href="/assets/site.webmanifest" crossorigin="use-credentials">', "\n";
}

/** Atajos del HTML del <head> que aceleran la carga: conexión anticipada a los CDN de los que depende la interfaz. */
function site_preconnect(): void
{
    foreach (['https://cdn.jsdelivr.net', 'https://cdnjs.cloudflare.com', 'https://code.jquery.com'] as $host) {
        echo '    <link rel="preconnect" href="', $host, '" crossorigin>', "\n";
    }
}

/** Pone el tema (claro/oscuro) antes de pintar para evitar el parpadeo. Es el mismo script del layout principal. */
function site_theme_script(): void
{
    echo <<<'HTML'
    <script>
    (function () {
        var t = null; try { t = localStorage.getItem('cf-theme'); } catch (e) {}
        if (t !== 'light' && t !== 'dark') t = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        document.documentElement.setAttribute('data-bs-theme', t);
    })();
    </script>

HTML;
}

/**
 * Aviso de cookies + carga de analítica con consentimiento. Imprimir justo antes de </body>.
 * El navegador solo conoce el ID de medición (público por diseño) y la ruta de la política de privacidad.
 * $gaId: solo para pruebas (null = el de .env).
 */
function site_consent(?string $gaId = null): void
{
    $ga = $gaId === null ? site_analytics_id() : site_normalize_ga_id($gaId);
    $cfg = cf_json(['ga' => $ga, 'privacy' => '/privacidad.php#cookies']);
    $text = $ga
        ? 'Usamos una cookie esencial para tu sesión. ¿Nos dejas usar Google Analytics para mejorar CFlow? Nunca enviamos tus montos.'
        : 'Solo usamos cookies esenciales (para tu sesión). Sin publicidad ni seguimiento.';
    echo '<div id="cf-cookie-banner" class="cf-cookie" role="region" aria-label="Aviso de cookies" hidden>', "\n";
    echo '  <p class="cf-cookie-text">', site_e($text), ' <a href="/privacidad.php#cookies">Más información</a>.</p>', "\n";
    echo '  <div class="cf-cookie-actions">', "\n";
    if ($ga) {
        echo '    <button type="button" class="cf-cookie-btn" data-cf-consent="denied">Solo esenciales</button>', "\n";
        echo '    <button type="button" class="cf-cookie-btn cf-cookie-primary" data-cf-consent="granted">Aceptar analítica</button>', "\n";
    } else {
        echo '    <button type="button" class="cf-cookie-btn cf-cookie-primary" data-cf-consent="denied">Entendido</button>', "\n";
    }
    echo "  </div>\n</div>\n";
    echo '<script id="cf-site-config" type="application/json">', $cfg, "</script>\n";
    echo '<script src="/', asset('assets/js/consent.js'), '" defer></script>', "\n";
}

/** Enlaces legales + botón para reabrir las preferencias de cookies (pies de página). */
function site_legal_links(string $class = 'cf-legal'): string
{
    return '<nav class="' . $class . '" aria-label="Información legal">'
        . '<a href="/privacidad.php">Privacidad</a>'
        . '<a href="/terminos.php">Términos</a>'
        . '<button type="button" data-cf-cookie-prefs>Cookies</button>'
        . '</nav>';
}
