<?php
// lib/public_page.php — Plantilla de las páginas públicas (privacidad, términos) y de error (403, 404, 500).
// Sin base de datos ni sesión: la 500 tiene que poder mostrarse aunque la base de datos esté caída.
// Todas las rutas de recursos son absolutas desde la raíz (/assets/…) porque la 404 se muestra bajo cualquier URL.

require_once __DIR__ . '/site.php';

/**
 * Abre la página: <head> con SEO, cabecera con la marca y <main>.
 * $meta: title, description, path (canónica; null en errores), robots. Siempre termina con public_page_end().
 */
function public_page_start(array $meta): void
{
    $meta += ['robots' => 'index,follow'];
    if ($meta['robots'] !== 'index,follow') header('X-Robots-Tag: noindex, nofollow');
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
<?php site_theme_script(); ?>
<?php site_head($meta); ?>
    <link href="/<?= asset('assets/css/public.css') ?>" rel="stylesheet">
</head>
<body class="pub">
    <a href="#contenido" class="pub-skip">Saltar al contenido</a>
    <header class="pub-top">
        <a class="pub-brand" href="/"><img src="/assets/img/icon.svg" width="32" height="32" alt=""><span>CFlow</span></a>
        <a class="pub-login" href="/">Iniciar sesión</a>
    </header>
    <main id="contenido" class="pub-main">
<?php
}

/** Cierra la página: pie con enlaces legales, aviso de cookies y analítica. */
function public_page_end(): void
{
    ?>
    </main>
    <footer class="pub-foot">
        <?= site_legal_links('cf-legal') ?>
        <p>CFlow © <?= date('Y') ?> · Controla tu dinero en DOP y USD</p>
    </footer>
<?php site_consent(); ?>
</body>
</html>
<?php
}

/** Página de error completa. Envía el código HTTP y evita que se indexe o se guarde en caché. */
function public_error_page(int $code, string $heading, string $text): void
{
    http_response_code($code);
    header('Cache-Control: no-store');
    public_page_start([
        'title'       => "$heading · CFlow",
        'description' => $text,
        'path'        => null,
        'robots'      => 'noindex,nofollow',
    ]);
    ?>
        <section class="pub-error" aria-labelledby="err-title">
            <p class="pub-error-code" aria-hidden="true"><?= $code ?></p>
            <h1 id="err-title"><?= site_e($heading) ?></h1>
            <p><?= site_e($text) ?></p>
            <p class="pub-actions">
                <a class="pub-btn" href="/">Ir al inicio</a>
                <a class="pub-btn pub-btn-ghost" href="/privacidad.php">Política de privacidad</a>
            </p>
        </section>
<?php
    public_page_end();
}

/** Frase de contacto para las páginas legales: con el correo si está configurado (CONTACT_EMAIL en .env). */
function public_contact_html(): string
{
    $mail = site_contact_email();
    return $mail !== ''
        ? 'Escríbenos a <a href="mailto:' . site_e($mail) . '">' . site_e($mail) . '</a>.'
        : 'Solicítalo directamente al responsable del servicio.';
}

/** «CFlow es operado por …» si SITE_OWNER está configurado; si no, una forma genérica. */
function public_owner_html(): string
{
    $o = trim(site_env('SITE_OWNER'));
    return $o !== '' ? 'CFlow es operado por <strong>' . site_e($o) . '</strong>' : 'CFlow es operado por su titular';
}
