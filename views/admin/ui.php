<?php
// views/admin/ui.php — Piezas que comparten las pantallas del panel. Los iconos van dibujados aquí: el panel no carga
// nada de terceros. Todo lo que reciben como texto se escapa; lo marcado como HTML ($extra) lo arma la propia vista.

const ADM_ICONS = [
    'home'     => '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
    'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
    'flask'    => '<path d="M9 3h6M10 3v6l-5.5 9.5A1.7 1.7 0 0 0 6 21h12a1.7 1.7 0 0 0 1.5-2.5L14 9V3"/><path d="M7.5 15h9"/>',
    'message'  => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/>',
    'alert'    => '<path d="M10.3 4 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 4a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
    'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
    'sliders'  => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
    'tag'      => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9Z"/><circle cx="8" cy="8" r="1.3"/>',
    'shield'   => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.2 7.5 9.5 4.300-1.3 7.5-4.9 7.5-9.500V6Z"/><path d="m9 12 2 2 4-4"/>',
    'database' => '<ellipse cx="12" cy="5.500" rx="7.500" ry="2.500"/><path d="M4.500 5.500v13c0 1.400 3.400 2.500 7.500 2.500s7.500-1.1 7.500-2.500v-13"/><path d="M4.500 12c0 1.400 3.400 2.500 7.500 2.500s7.500-1.1 7.500-2.500"/>',
    'more'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
    'logout'   => '<path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5"/><path d="M15 8l4 4-4 4M19 12H9"/>',
    'moon'     => '<path d="M20 14.500A8 8 0 0 1 9.500 4a8 8 0 1 0 10.500 10.500Z"/>',
    'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.500 1.500M17.500 17.500 19 19M5 19l1.500-1.500M17.500 6.500 19 5"/>',
    'chevron'  => '<path d="m9 6 6 6-6 6"/>',
    'back'     => '<path d="m15 6-6 6 6 6"/>',
    'check'    => '<path d="m5 13 4 4L19 7"/>',
    'plus'     => '<path d="M12 5v14M5 12h14"/>',
    'search'   => '<circle cx="11" cy="11" r="6.500"/><path d="m20 20-4.200-4.200"/>',
    'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
    'userplus' => '<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20a6.500 6.500 0 0 1 13 0M19 8v6M16 11h6"/>',
    'download' => '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
    'trash'    => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
    'clock'    => '<circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/>',
    'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    'power'    => '<path d="M12 3v9"/><path d="M7 6.500a8 8 0 1 0 10 0"/>',
    'send'     => '<path d="M21 3 3 10.500l7 3 3 7.500Z"/><path d="m10 13.500 4-4"/>',
    'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16Z"/><path d="m13.500 6.500 4 4"/>',
    'refresh'  => '<path d="M20 11a8 8 0 0 0-14-4.500L4 9M4 4v5h5M4 13a8 8 0 0 0 14 4.500L20 15M20 20v-5h-5"/>',
];

function adm_icon(string $name): string
{
    return '<svg class="adm-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . (ADM_ICONS[$name] ?? '') . '</svg>';
}

function adm_e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}

/** Título de la pantalla. $extra es HTML (botones o filtros) que va a la derecha. */
function adm_head(string $title, string $sub = '', string $extra = ''): void
{
    echo '<div class="adm-head"><div><h1>' . adm_e($title) . '</h1>' . ($sub !== '' ? '<p>' . adm_e($sub) . '</p>' : '') . '</div>' . $extra . '</div>';
}

/** Cabecera de una tarjeta: icono, título y, a la derecha, HTML opcional. */
function adm_card_head(string $icon, string $title, string $sub = '', string $extra = '', string $id = ''): void
{
    echo '<div class="adm-card-head"><span class="adm-chip-icon">' . adm_icon($icon) . '</span><div><h2' . ($id !== '' ? ' id="' . $id . '"' : '') . '>'
        . adm_e($title) . '</h2>' . ($sub !== '' ? '<p>' . adm_e($sub) . '</p>' : '') . '</div>' . $extra . '</div>';
}

/** Cifra destacada. $tone: blue, green, amber, red o gray. */
function adm_stat(string $icon, string $tone, string $label, string $value, string $sub = '', ?string $url = null): void
{
    $tag = $url ? 'a' : 'div';
    echo "<$tag class=\"adm-stat\"" . ($url ? ' href="' . adm_e($url) . '"' : '') . '><span class="adm-chip-icon is-' . $tone . '">' . adm_icon($icon) . '</span>'
        . '<span class="adm-stat-label">' . adm_e($label) . '</span><strong>' . adm_e($value) . '</strong>'
        . ($sub !== '' ? '<small>' . adm_e($sub) . '</small>' : '') . "</$tag>";
}

function adm_empty(string $icon, string $title, string $text = ''): void
{
    echo '<div class="adm-empty">' . adm_icon($icon) . '<strong>' . adm_e($title) . '</strong>' . ($text !== '' ? '<span>' . adm_e($text) . '</span>' : '') . '</div>';
}

/** Círculo con las iniciales; el color sale del nombre, así cada persona conserva el suyo. */
function adm_avatar(string $name, string $class = ''): string
{
    return '<span class="adm-avatar tone-' . (crc32($name) % 5 + 1) . ($class !== '' ? " $class" : '') . '" aria-hidden="true">'
        . adm_e(mb_strtoupper(mb_substr($name, 0, 2))) . '</span>';
}

/** «hoy», «ayer», «hace 5 días» o la fecha. */
function adm_ago(?string $date, string $never = 'nunca'): string
{
    if (!$date) return $never;
    $days = (int) (new DateTime(substr($date, 0, 10)))->diff(new DateTime('today'))->format('%r%a');
    if ($days <= 0) return 'hoy';
    if ($days === 1) return 'ayer';
    return $days < 30 ? "hace $days días" : date('d/m/Y', strtotime($date));
}
