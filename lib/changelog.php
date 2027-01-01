<?php
// lib/changelog.php — Las novedades que cada persona ve al entrar (views/news_modal.php).
// Tras cualquier cambio que se note al usar la app, añadir aquí una entrada: ver .claude/skills/novedades.

/** Lo más nuevo arriba. «n» siempre crece (es lo que se recuerda como visto) y «date» es el día en que se publica. */
const CHANGELOG = [
    [
        'n'     => 15,
        'date'  => '2027-01-01',
        'title' => 'Listas más ordenadas',
        'new'   => [],
        'improved' => [
            'Las listas largas (categorías, recordatorios, metas, deudas, recurrentes y ajustes) ahora se ven por páginas.',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 14,
        'date'  => '2027-01-01',
        'title' => 'Registrar por voz, renovado',
        'new'   => [
            'Un diseño nuevo: se abre desde abajo, con el micrófono en el centro y cada movimiento como un recibo.',
            'Una guía corta de qué decir: cuánto, en qué y con qué pagaste.',
            'Cada movimiento te dice qué dato le falta antes de registrarlo.',
            'Después de hablar puedes corregir el texto y volver a tocar «Revisar».',
            'La voz espera más antes de dejar de escucharte.',
            'Agrega el impuesto de la DGII diciendo «con impuesto» o marcando la casilla.',
            'Di en qué categoría va («ponlo en la categoría salud») o qué descripción quieres («con la descripción…»).',
            'Las descripciones quedan más limpias, sin repetir cómo pagaste.',
        ],
        'improved' => [],
        'fixed' => [],
    ],
];

const CHANGELOG_KINDS = ['new' => 'Nuevo', 'improved' => 'Mejoras', 'fixed' => 'Arreglos'];
const CHANGELOG_SHOWN = 5;   // quien lleva mucho sin entrar ve las últimas, no una pared de texto

function changelog_latest(array $log = CHANGELOG): int
{
    return (int) ($log[0]['n'] ?? 0);
}

/** Lo que esta persona no ha visto: publicado después de lo último que cerró y después de crear su cuenta. */
function changelog_pending(int $seen, string $createdAt, array $log = CHANGELOG): array
{
    $since = substr($createdAt, 0, 10);
    $new   = array_filter($log, fn(array $e) => $e['n'] > $seen && $e['date'] > $since);
    return array_slice(array_values($new), 0, CHANGELOG_SHOWN);
}

/** Pendientes de una cuenta. $prefs null (sin la migración 015): se mandan todas y filtra el navegador. */
function changelog_for(PDO $pdo, int $uid, ?array $prefs): array
{
    $st = $pdo->prepare('SELECT created_at FROM users WHERE id = ?');
    $st->execute([$uid]);
    return changelog_pending((int) ($prefs['seen'] ?? 0), (string) $st->fetchColumn());
}
