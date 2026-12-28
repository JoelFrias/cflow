<?php
// lib/view.php — Registro ÚNICO de módulos de la aplicación y helper de assets versionados.
//
// Agregar un módulo = 1 entrada aquí + modules/<id>.php + assets/js/modules/<id>.js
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
//   chart  (opcional) true = el módulo dibuja gráficos y necesita Chart.js (200 KB: solo se carga ahí)

const CF_MODULES = [
    'dashboard'    => ['title' => 'Inicio',            'icon' => 'fa-home',             'bottom' => true,  'tab' => 'Inicio', 'chart' => true],
    'transactions' => ['title' => 'Transacciones',     'icon' => 'fa-exchange-alt',     'bottom' => true],
    'accounts'     => ['title' => 'Cuentas',           'icon' => 'fa-wallet',           'bottom' => true],
    'cards'        => ['title' => 'Tarjetas',          'icon' => 'fa-credit-card',      'bottom' => true],
    'goals'        => ['title' => 'Metas de Ahorro',   'icon' => 'fa-piggy-bank',       'bottom' => false, 'drawer' => 'Metas de<br>Ahorro'],
    'debts'        => ['title' => 'Deudas',            'icon' => 'fa-hand-holding-usd', 'bottom' => false],
    'reminders'    => ['title' => 'Recordatorios',     'icon' => 'fa-bell',             'bottom' => false],
    'budgets'      => ['title' => 'Presupuestos',      'icon' => 'fa-chart-pie',        'bottom' => false],
    'recurring'    => ['title' => 'Recurrentes',       'icon' => 'fa-redo-alt',         'bottom' => false],
    'adjustments'  => ['title' => 'Ajustes de saldos', 'icon' => 'fa-sliders-h',        'bottom' => false, 'drawer' => 'Ajustes de<br>saldos', 'tab' => 'Ajustes de saldos'],
    'categories'   => ['title' => 'Categorías',        'icon' => 'fa-tags',             'bottom' => false],
    'profile'      => ['title' => 'Mi Perfil',         'icon' => 'fa-user-circle',      'bottom' => false],
];

/** ¿Es un id de módulo registrado? (acepta cualquier tipo: ?module[]=x no debe romper nada) */
function cf_module_valid(mixed $id): bool
{
    return is_string($id) && isset(CF_MODULES[$id]);
}

/** Módulo pedido en ?module=…; si no es válido, el Inicio. */
function cf_module_current(): string
{
    $m = $_GET['module'] ?? 'dashboard';
    return cf_module_valid($m) ? $m : 'dashboard';
}

/** Ruta (relativa a la raíz del sitio) del archivo del módulo. */
function cf_module_file(string $id): string
{
    return 'modules/' . $id . '.php';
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
    return array_filter(CF_MODULES, fn(array $m) => $m['bottom'] === $bottom);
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

/** Serializa un valor para incrustarlo con seguridad dentro de un <script>. */
function cf_json(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}
