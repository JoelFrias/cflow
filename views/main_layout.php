<?php
// views/main_layout.php - Plantilla principal del sistema

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/money.php';
require_once __DIR__ . '/../lib/api.php';
require_once __DIR__ . '/../lib/view.php';
require_once __DIR__ . '/../lib/site.php';     // SEO, iconos, aviso de cookies y analítica
require_once __DIR__ . '/../lib/transactions.php';
require_once __DIR__ . '/../lib/recurring.php';
require_once __DIR__ . '/../lib/prefs.php';
require_once __DIR__ . '/../lib/changelog.php';
redirectIfNotLoggedIn();
$csrf = csrf_token();

// Genera las transacciones recurrentes vencidas (sin cron en hosting compartido)
try { $recurring_run = recurring_run_due($pdo, (int) $_SESSION['user_id']); }
catch (Throwable $e) { app_log_exception($e); error_log('recurring_run_due: ' . $e->getMessage()); $recurring_run = ['created' => 0, 'failed' => 0]; }
$user_id = $_SESSION['user_id'];
// Interruptores del panel (lib/settings.php)
cf_modules_hidden(app_setting_on($pdo, 'suggestions') ? [] : ['suggestions']);
$voice = app_setting_on($pdo, 'voice');
$current_module = cf_module_current();   // lib/view.php: registro único de módulos
$detail_id      = cf_detail_id($current_module);   // detalle de una cuenta o tarjeta (views/account_detail.php)
$prefs = prefs_get($pdo, (int) $user_id);             // null sin la migración 015: las guarda el navegador
$news  = changelog_for($pdo, (int) $user_id, $prefs); // novedades que aún no ha visto
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <script>
    // Tema antes de pintar (evita parpadeo): preferencia guardada o la del sistema
    (function () {
        var t = null; try { t = localStorage.getItem('cf-theme'); } catch (e) {}
        if (t !== 'light' && t !== 'dark') t = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        document.documentElement.setAttribute('data-bs-theme', t);
    })();
    </script>
    <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
    <script src="<?= asset('assets/js/host-challenge.js') ?>"></script>
    <script src="<?= asset('assets/js/error-report.js') ?>"></script>
<?php // La aplicación es privada: no se indexa ni se comparte; solo lleva título, iconos y color del navegador.
site_head(['title' => 'CFlow - ' . cf_module_tab($current_module), 'description' => SITE_DESCRIPTION, 'robots' => 'noindex,nofollow', 'path' => null]);
site_preconnect(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous" referrerpolicy="no-referrer" rel="stylesheet">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/webfonts/fa-solid-900.woff2" as="font" type="font/woff2" crossorigin>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" integrity="sha384-3B6NwesSXE7YJlcLI9RpRqGf2p/EgVH8BgoKTaUrmKNDkHPStTQ3EyoYjCGXaOTS" crossorigin="anonymous" referrerpolicy="no-referrer" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js" integrity="sha384-YB/DdIkloKoRpclWB8bNcYXWakt57USgtQPDzvnIDHYU0lasD5eWlXVo1S4ODukY" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script>
    // CSRF global: añade X-CSRF-Token a toda petición same-origin que no sea GET/HEAD (la app usa fetch; no hay jQuery)
    (function () {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const safe  = m => /^(GET|HEAD|OPTIONS)$/i.test(m || 'GET');
        const origFetch = window.fetch;
        window.fetch = function (input, init) {
            init = init || {};
            const method = init.method || (input instanceof Request ? input.method : 'GET');
            if (!safe(method)) {
                const h = new Headers(init.headers || (input instanceof Request ? input.headers : {}));
                h.set('X-CSRF-Token', token);
                init.headers = h;
            }
            return origFetch.call(this, input, init);
        };
    })();
    </script>
    <script src="<?= asset('assets/js/cf-states.js') ?>"></script>
    <script src="<?= asset('assets/js/core.js') ?>"></script>
    <script>window.CFUSER = <?= cf_json(['id' => (int) $user_id, 'prefs' => $prefs === null ? null : (object) $prefs]) ?>;</script>
    <script src="<?= asset('assets/js/prefs.js') ?>"></script>
<?php if (cf_module_uses_chart($current_module) || $detail_id): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.js" integrity="sha384-G436+Z2nlA8+PNoeRvWdxKbvOf8E/y+lYxqht2iBwNHTQDV5CJr3+AGVj8fGZi5t" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<?php endif; ?>
    <link href="<?= asset('assets/css/style.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/cflow-ui.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/layout.css') ?>" rel="stylesheet">
<?php if ($voice): ?>
    <link href="<?= asset('assets/css/voice.css') ?>" rel="stylesheet">
<?php endif; ?>
<?php if ($module_css = cf_module_css($current_module)): ?>
    <link href="<?= $module_css ?>" rel="stylesheet">
<?php endif; ?>
<?php if ($detail_id): ?>
    <link href="<?= asset('assets/css/account-detail.css') ?>" rel="stylesheet">
<?php endif; ?>

</head>
<body data-cf-area="app" data-cf-module="<?= htmlspecialchars($current_module, ENT_QUOTES) ?>">
    <a href="#mainContent" class="cf-skip-link">Saltar al contenido</a>

    <!-- ══════════════════════════════════════════ -->
    <!-- OVERLAY DE CARGA                          -->
    <!-- ══════════════════════════════════════════ -->
    <div id="cfLoader" class="cf-loader">
        <div class="cf-loader-inner">
            <i class="fas fa-coins cf-loader-icon"></i>
            <span class="cf-loader-brand">CFlow</span>
            <p class="cf-loader-text" id="cfLoaderText">Cargando...</p>
            <div class="cf-loader-dots">
                <div class="cf-loader-dot"></div>
                <div class="cf-loader-dot"></div>
                <div class="cf-loader-dot"></div>
            </div>
        </div>
    </div>

<?php if (!empty($_SESSION['impersonator'])): ?>
    <div class="cf-viewing-as" role="status">
        <span>Viendo como <strong><?= htmlspecialchars((string) $_SESSION['user_username']) ?></strong></span>
        <a href="logout?t=<?= logout_token() ?>">Volver al panel</a>
    </div>
<?php endif; ?>

    <!-- ══════════════════════════════════════════ -->
    <!-- SIDEBAR — Solo visible en desktop          -->
    <!-- ══════════════════════════════════════════ -->
    <div class="sidebar" id="sidebar">
        <div class="side-head">
            <a class="side-brand" href="?module=dashboard">
                <span class="side-logo"><i class="fas fa-coins" aria-hidden="true"></i></span>
                <span class="side-text"><strong>CFlow</strong><small>Controla tu dinero</small></span>
            </a>
            <button type="button" class="side-btn cf-theme-toggle" aria-label="Cambiar tema claro/oscuro" title="Tema claro/oscuro"><i class="fas fa-moon"></i></button>
        </div>

        <nav class="side-nav" aria-label="Menú principal">
<?php $group = 0; foreach (cf_menu_groups() as $heading => $items): $group++; ?>
            <p class="side-title" id="side-group-<?= $group ?>"><?= $heading ?></p>
            <ul aria-labelledby="side-group-<?= $group ?>">
<?php foreach ($items as $id => $m): $on = $current_module === $id; ?>
                <li><a href="?module=<?= $id ?>" <?= $on ? 'aria-current="page" ' : '' ?>class="side-link<?= $on ? ' active' : '' ?>"><span class="side-ico"><i class="fas <?= $m['icon'] ?>" aria-hidden="true"></i></span><?= $m['title'] ?></a></li>
<?php endforeach; ?>
            </ul>
<?php endforeach; ?>
        </nav>

<?php $who = (string) ($_SESSION['user_username'] ?? $_SESSION['user_name']); $onProfile = $current_module === 'profile'; ?>
        <div class="side-foot">
            <a class="side-user<?= $onProfile ? ' active' : '' ?>" href="?module=profile" <?= $onProfile ? 'aria-current="page" ' : '' ?>title="Mi Perfil">
                <span class="side-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($who, 0, 1))) ?></span>
                <span class="side-text"><strong><?= htmlspecialchars($who) ?></strong><small>Mi Perfil</small></span>
            </a>
            <form method="get" action="logout" class="m-0 cf-logout-form">
                <input type="hidden" name="t" value="<?= logout_token() ?>">
                <button type="submit" class="side-btn side-logout" aria-label="Salir (cerrar sesión)" title="Cerrar sesión">
                    <i class="fas fa-sign-out-alt" aria-hidden="true"></i> Salir
                </button>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════ -->
    <!-- TEMA Y CUENTA — flotantes, solo móvil      -->
    <!-- ══════════════════════════════════════════ -->
    <div class="mobile-actions">
        <button type="button" class="cf-theme-toggle cf-theme-toggle-mobile" aria-label="Cambiar tema claro/oscuro"><i class="fas fa-moon"></i></button>
        <div class="dropdown">
            <button type="button" class="user-pill" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tu cuenta: perfil y cerrar sesión">
                <span class="side-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr((string) $_SESSION['user_name'], 0, 1))) ?></span>
                <span class="user-pill-name"><?= htmlspecialchars($_SESSION['user_name']) ?></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end user-menu">
                <a class="dropdown-item" href="?module=profile"><i class="fas fa-user-circle" aria-hidden="true"></i> Perfil</a>
                <form method="get" action="logout" class="m-0 cf-logout-form">
                    <input type="hidden" name="t" value="<?= logout_token() ?>">
                    <button type="submit" class="dropdown-item user-menu-logout"><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Cerrar sesión</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════ -->
    <!-- MAIN CONTENT                              -->
    <!-- ══════════════════════════════════════════ -->
    <main class="main-content" id="mainContent" tabindex="-1">

        <?php
        include __DIR__ . '/announcements.php';
        if (empty(CF_MODULES[$current_module]['own_heading']) && !$detail_id) echo cf_page_title($current_module);

        $module_path = $detail_id ? 'views/account_detail.php' : cf_module_file($current_module);

        if (file_exists($module_path)) {
            include $module_path;
        } else {
            echo '<div class="alert alert-danger">Módulo no encontrado</div>';
        }
        ?>

        <div class="footer">
            <small>CFlow &copy; <?= date('Y') ?> - Controla tu dinero en DOP y USD</small>
            <?= site_legal_links('cf-legal cf-legal-app') ?>
        </div>
    </main>

    <!-- ══════════════════════════════════════════ -->
    <!-- BARRA INFERIOR — Solo móvil               -->
    <!-- ══════════════════════════════════════════ -->
    <nav class="mobile-bottom-nav" id="mobileBottomNav">
<?php foreach (cf_modules_zone(true) as $id => $m): ?>
        <a href="?module=<?= $id ?>" class="nav-item <?= $current_module == $id ? 'active' : '' ?>">
            <i class="fas <?= $m['icon'] ?>"></i>
            <span><?= $m['title'] ?></span>
        </a>
<?php endforeach; ?>
        <!-- Botón "Más" -->
        <button class="nav-item more-btn" id="moreBtn" aria-label="Más opciones">
            <i class="fas fa-bars"></i>
            <span>Más</span>
        </button>
    </nav>

    <!-- ══════════════════════════════════════════ -->
    <!-- OVERLAY + DRAWER — opciones secundarias   -->
    <!-- ══════════════════════════════════════════ -->
    <div class="more-drawer-overlay" id="drawerOverlay"></div>

    <div class="more-drawer" id="moreDrawer">
        <div class="drawer-handle"></div>

<?php foreach (['Módulos' => false, 'Herramientas' => true] as $heading => $tools): ?>
        <h2 class="drawer-heading"><?= $heading ?></h2>
        <div class="drawer-grid">
<?php foreach (cf_modules_drawer($tools) as $id => $m): ?>
            <a href="?module=<?= $id ?>" class="drawer-item <?= $current_module == $id ? 'active' : '' ?>">
                <i class="fas <?= $m['icon'] ?>"></i>
                <span><?= $m['drawer'] ?? $m['title'] ?></span>
            </a>
<?php endforeach; ?>
        </div>
<?php endforeach; ?>

        <hr class="drawer-divider">

        <form method="get" action="logout" class="m-0 cf-logout-form">
            <input type="hidden" name="t" value="<?= logout_token() ?>">
            <button type="submit" class="drawer-logout">
                <i class="fas fa-sign-out-alt"></i>
                <span>Cerrar sesión</span>
            </button>
        </form>
    </div>

<?php if ($voice) include __DIR__ . '/voice_modal.php'; ?>
<?php if ($news) include __DIR__ . '/news_modal.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="<?= asset('assets/js/functions.js') ?>"></script>
<?php if ($voice): ?>
    <script src="<?= asset('assets/js/voice-parser.js') ?>"></script>
    <script src="<?= asset('assets/js/voice-modal.js') ?>"></script>
<?php endif; ?>
    <script src="<?= asset('assets/js/paginate.js') ?>"></script>
    <script src="<?= asset('assets/js/cflow-ui.js') ?>"></script>
<?php if (!empty($recurring_run['created'])): ?>
    <script>window.addEventListener('load', function () { Swal.fire({ toast: true, position: 'top-start', icon: 'info', title: 'Se registraron <?= (int) $recurring_run['created'] ?> transacción(es) recurrente(s)', showConfirmButton: false, timer: 4000 }); });</script>
<?php endif; ?>

    <script>window.CFLOW = <?= cf_json(['module' => $current_module, 'drawerModules' => array_keys(cf_modules_zone(false)), 'moduleLabels' => cf_module_labels()]) ?>;</script>
    <script src="<?= asset('assets/js/layout.js') ?>"></script>
<?php if ($news): ?>
    <script src="<?= asset('assets/js/news.js') ?>"></script>
<?php endif; ?>
<?php site_consent(); ?>
</body>
</html>