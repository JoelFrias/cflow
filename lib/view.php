<?php
// lib/view.php — Registro ÚNICO de módulos de la aplicación y helper de assets versionados.
//
// Agregar un módulo = 1 entrada aquí + views/modules/<id>.php + assets/js/modules/<id>.js
// (+ assets/css/modules/<id>.css si tiene estilos propios). El menú lateral, la barra inferior
// móvil, el cajón «Más», la lista de módulos válidos, el título de la pestaña y las etiquetas del
// loader de navegación salen todos de este arreglo.
//
// El ORDEN del arreglo es el orden del menú lateral.
//   title  nombre en los menús
//   icon   clase Font Awesome (sin «fas»)
//   bottom true = va en la barra inferior móvil (el resto va en el cajón «Más»)
//   drawer (opcional) título del cajón cuando lleva salto de línea
//   tab    (opcional) título de la pestaña del navegador; por defecto, el mismo «title» (en español)
//   tool   (opcional) true = en el cajón «Más» va bajo «Herramientas» (ajustes y configuración), no bajo «Módulos»
//   own_heading (opcional) true = el módulo pinta su propio título (cf_page_title); si no, lo pinta el layout
//   chart  (opcional) true = el módulo dibuja gráficos y necesita Chart.js (200 KB: solo se carga ahí)

// Direcciones públicas cuyo archivo está en pages/. .htaccess las reescribe (y bin/router.php en local):
// si se añade una aquí hay que añadirla también a la RewriteRule de .htaccess (PathsTest lo comprueba).
const CF_PAGE_URLS = ['privacidad', 'terminos', 'logout', 'deploy-check', 'restablecer', 'verificar', 'admin'];

const CF_MODULES = [
    'dashboard'    => ['title' => 'Inicio',            'icon' => 'fa-home',             'bottom' => true,  'tab' => 'Inicio', 'chart' => true, 'own_heading' => true],
    'transactions' => ['title' => 'Transacciones',     'icon' => 'fa-exchange-alt',     'bottom' => true],
    'accounts'     => ['title' => 'Cuentas',           'icon' => 'fa-wallet',           'bottom' => true],
    'cards'        => ['title' => 'Tarjetas',          'icon' => 'fa-credit-card',      'bottom' => true],
    'goals'        => ['title' => 'Metas de Ahorro',   'icon' => 'fa-piggy-bank',       'bottom' => false, 'drawer' => 'Metas de<br>Ahorro'],
    'debts'        => ['title' => 'Deudas',            'icon' => 'fa-hand-holding-usd', 'bottom' => false],
    'reminders'    => ['title' => 'Recordatorios',     'icon' => 'fa-bell',             'bottom' => false],
    'budgets'      => ['title' => 'Presupuestos',      'icon' => 'fa-chart-pie',        'bottom' => false],
    'recurring'    => ['title' => 'Recurrentes',       'icon' => 'fa-redo-alt',         'bottom' => false],
    'adjustments'  => ['title' => 'Ajustes de saldos', 'icon' => 'fa-sliders-h',        'bottom' => false, 'drawer' => 'Ajustes de<br>saldos', 'tab' => 'Ajustes de saldos', 'tool' => true],
    'categories'   => ['title' => 'Categorías',        'icon' => 'fa-tags',             'bottom' => false, 'tool' => true],
    'suggestions'  => ['title' => 'Errores y sugerencias', 'icon' => 'fa-comment-dots', 'bottom' => false, 'drawer' => 'Errores y<br>sugerencias', 'tool' => true],
    'profile'      => ['title' => 'Mi Perfil',         'icon' => 'fa-user-circle',      'bottom' => false, 'tool' => true],
];

/** ¿Es un id de módulo registrado? (acepta cualquier tipo: ?module[]=x no debe romper nada) */
function cf_module_valid(mixed $id): bool
{
    return is_string($id) && isset(CF_MODULES[$id]);
}

/** Módulos apagados desde el panel: salen de los menús y no se abren. @return string[] */
function cf_modules_hidden(?array $set = null): array
{
    static $hidden = [];
    return $hidden = $set ?? $hidden;
}

/** Módulo pedido en ?module=…; si no es válido o está apagado, el Inicio. */
function cf_module_current(): string
{
    $m = $_GET['module'] ?? 'dashboard';
    return cf_module_valid($m) && !in_array($m, cf_modules_hidden(), true) ? $m : 'dashboard';
}

/** Id de la cuenta o tarjeta cuando se abre su detalle (?module=accounts&id=3); null en la lista y en los demás módulos. */
function cf_detail_id(string $module): ?int
{
    $id = $_GET['id'] ?? null;
    if (!in_array($module, ['accounts', 'cards'], true) || !is_string($id) || !ctype_digit($id)) return null;
    return (int) $id > 0 ? (int) $id : null;
}

/** Ruta (relativa a la raíz del sitio) del archivo del módulo. */
function cf_module_file(string $id): string
{
    return 'views/modules/' . $id . '.php';
}

/**
 * CSS propio del módulo (assets/css/modules/<id>.css) con versión, o null si no tiene.
 * IMPORTANTE: el layout carga SOLO el CSS del módulo activo, nunca todos a la vez: hay clases
 * repetidas entre módulos (.db-grid, .db-stat, .acc-card-name, .hdot-exp…) que solo conviven
 * sin chocar porque cada página carga un único módulo.
 */
function cf_module_css(string $id): ?string
{
    $path = 'assets/css/modules/' . $id . '.css';
    return is_file(dirname(__DIR__) . '/' . $path) ? asset($path) : null;
}

/** ¿Necesita Chart.js este módulo? (el layout solo descarga la librería donde se usa) */
function cf_module_uses_chart(string $id): bool
{
    return !empty(CF_MODULES[$id]['chart']);
}

/** Título de la pestaña del navegador. */
function cf_module_tab(string $id): string
{
    return CF_MODULES[$id]['tab'] ?? CF_MODULES[$id]['title'] ?? ucfirst($id);
}

/** Módulos de la barra inferior móvil (bottom = true) o del cajón «Más» (bottom = false), en orden. */
function cf_modules_zone(bool $bottom): array
{
    return array_filter(array_diff_key(CF_MODULES, array_flip(cf_modules_hidden())), fn(array $m) => $m['bottom'] === $bottom);
}

/**
 * Grupos del menú lateral (pantallas grandes), a partir del mismo registro. «Mi Perfil» no va en la lista:
 * está en la tarjeta de usuario del pie.
 */
function cf_menu_groups(): array
{
    return [
        'Principal'     => cf_modules_zone(true),
        'Planificación' => cf_modules_drawer(false),
        'Herramientas'  => array_diff_key(cf_modules_drawer(true), ['profile' => true]),
    ];
}

/** Cajón «Más» separado en módulos (tool = false) y herramientas (tool = true), en orden. */
function cf_modules_drawer(bool $tools): array
{
    return array_filter(cf_modules_zone(false), fn(array $m) => !empty($m['tool']) === $tools);
}

/** Título de la pantalla (el único h1), arriba y fuera de las tarjetas. $text permite uno distinto al del menú. */
function cf_page_title(string $id, ?string $text = null): string
{
    $m = CF_MODULES[$id];
    return '<h1 class="cf-page-title"><i class="fas ' . $m['icon'] . '" aria-hidden="true"></i><span>'
         . htmlspecialchars($text ?? $m['title'], ENT_QUOTES) . '</span></h1>';
}

/** id → título, para las etiquetas del loader de navegación. */
function cf_module_labels(): array
{
    return array_map(fn(array $m) => $m['title'], CF_MODULES);
}

/**
 * URL de un archivo estático con su fecha de modificación como versión (?v=…), para que el navegador
 * (sobre todo el del teléfono) no use una copia vieja tras desplegar. $path es relativo a la raíz del sitio.
 */
function asset(string $path): string
{
    return $path . '?v=' . (int) @filemtime(dirname(__DIR__) . '/' . $path);
}

/** Iconos del botón «mostrar contraseña» (ojo, y ojo tachado). */
function password_eye_icons(): string
{
    $eye = '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';
    return '<svg class="eye-on" viewBox="0 0 24 24" aria-hidden="true">' . $eye . '</svg>'
         . '<svg class="eye-off" viewBox="0 0 24 24" aria-hidden="true">' . $eye . '<path d="M4 4l16 16"/></svg>';
}

/** Serializa un valor para incrustarlo con seguridad dentro de un <script>. */
function cf_json(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}
