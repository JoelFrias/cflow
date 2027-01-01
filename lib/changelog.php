<?php
// lib/changelog.php — Las novedades que cada persona ve al entrar (views/news_modal.php).
// Tras cualquier cambio que se note al usar la app, añadir aquí una entrada: ver .claude/skills/novedades.

/** Lo más nuevo arriba. «n» siempre crece (es lo que se recuerda como visto) y «date» es el día en que se publica. */
const CHANGELOG = [
    [
        'n'     => 13,
        'date'  => '2027-01-01',
        'title' => 'Nuevo diseño para la voz',
        'new'   => [],
        'improved' => [
            'Registrar por voz ahora se abre desde abajo, con el micrófono en el centro y cada movimiento como un recibo.',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 12,
        'date'  => '2027-01-01',
        'title' => 'Registrar por voz, más fácil',
        'new'   => [],
        'improved' => [
            'La ventana de voz te muestra ejemplos de qué decir y tiene un botón más grande para hablar.',
            'Cuando a un movimiento le falta un dato, te dice cuál.',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 11,
        'date'  => '2027-01-01',
        'title' => 'Dicta con más calma',
        'new'   => [],
        'improved' => [
            'La voz espera más antes de dejar de escucharte.',
            'Después de hablar puedes corregir el texto y volver a tocar «Revisar».',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 10,
        'date'  => '2027-01-01',
        'title' => 'Vuelve la escucha automática en iPhone',
        'new'   => [],
        'improved' => [],
        'fixed' => [
            'Al tocar el micrófono, tu iPhone vuelve a escucharte directamente. Si alguna vez no te oye, usa el micrófono del teclado.',
        ],
    ],
    [
        'n'     => 9,
        'date'  => '2027-01-01',
        'title' => 'Descripciones más limpias',
        'new'   => [],
        'improved' => [],
        'fixed' => [
            'La descripción que dictas ya no incluye cómo pagaste («y lo gasté en efectivo»).',
        ],
    ],
    [
        'n'     => 8,
        'date'  => '2027-01-01',
        'title' => 'La voz, más de una vez',
        'new'   => [],
        'improved' => [],
        'fixed' => [
            'Corregimos un problema por el que, sobre todo en iPhone, la voz dejaba de escuchar después de la primera vez.',
        ],
    ],
    [
        'n'     => 7,
        'date'  => '2026-12-31',
        'title' => 'La voz te entiende mejor',
        'new'   => [
            'Al registrar por voz puedes agregar el impuesto de la DGII: di «con impuesto» o marca la casilla al revisar.',
            'Di en qué categoría va («ponlo en la categoría salud») o qué descripción quieres («con la descripción…»).',
        ],
        'improved' => [
            'La descripción queda limpia: «realicé un pago a Internet con un monto de 1500» se anota como «Pago de Internet».',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 6,
        'date'  => '2026-12-31',
        'title' => 'Una entrada a juego con la app',
        'new'   => [],
        'improved' => [
            'La pantalla para iniciar sesión y crear cuenta tiene un diseño nuevo, en claro y en oscuro.',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 5,
        'date'  => '2026-12-31',
        'title' => 'Tus gastos, de un vistazo',
        'new'   => [],
        'improved' => [
            'En el Inicio, «Gastos por categoría» ahora muestra cada categoría con su monto y su porcentaje.',
            'La pantalla de mantenimiento tiene un diseño nuevo, en claro y en oscuro, con un botón para volver a intentar.',
        ],
        'fixed' => [],
    ],
    [
        'n'     => 4,
        'date'  => '2026-12-30',
        'title' => 'Tus categorías, como las quieras',
        'new'   => [
            'Cambia el nombre de las categorías que creaste: toca el lápiz junto a cada una.',
        ],
        'improved' => [
            'Ahora tienes 10 intentos para escribir tu contraseña y, si los agotas, la espera es de solo 2 minutos.',
        ],
        'fixed' => [
            'Al equivocarte de usuario o contraseña ya no salen dos avisos repetidos.',
            'La lista de categorías mantiene el mismo orden después de hacer cambios: primero las tuyas y luego las del sistema.',
        ],
    ],
    [
        'n'     => 3,
        'date'  => '2026-12-30',
        'title' => 'El impuesto de la DGII, sin sacar cuentas',
        'new'   => [
            'Al anotar un gasto o una transferencia puedes marcar «Agregar cobro de impuesto»: CFlow anota aparte el 0.20 % de la DGII en la nueva categoría «Impuestos».',
        ],
        'improved' => [],
        'fixed' => [],
    ],
    [
        'n'     => 2,
        'date'  => '2026-12-30',
        'title' => 'Mira cómo se mueve cada cuenta',
        'new'   => [
            'Cada cuenta y cada tarjeta tiene su propia pantalla: toca «Movimientos y gráficas» para abrirla.',
            'Ahí ves los ingresos y gastos por mes, cómo se ha movido el saldo o la deuda y en qué categorías se te va más.',
            'Todos sus movimientos juntos, con el saldo que quedó después de cada uno.',
            'Elige el período (desde este mes hasta 12 meses) y, en las tarjetas, la deuda en pesos o en dólares.',
        ],
        'improved' => [],
        'fixed' => [],
    ],
    [
        'n'     => 1,
        'date'  => '2026-12-30',
        'title' => 'CFlow, más ordenado y a tu gusto',
        'new'   => [
            'Personaliza tu Inicio: con el botón «Personalizar» eliges qué aparece y en qué orden.',
            'Tarjetas con fecha de corte y de pago: ves el balance al corte, cuánto te falta y te avisamos antes de que venza.',
            'Elige el color de cada tarjeta al editarla.',
            'Desde ahora, cada vez que haya novedades las verás aquí al entrar.',
        ],
        'improved' => [
            'En el teléfono hay más espacio: se quitó la barra de arriba y tu botón de usuario abre «Perfil» y «Cerrar sesión».',
            'Los resúmenes de cada sección se ven ordenados y los títulos ocupan menos.',
            'Las tarjetas tienen un diseño nuevo; en la computadora, haz clic en una para ver su información.',
            'Los avisos de tarjeta hablan solo de la fecha límite de pago, no del corte.',
            'El aviso sobre las tarjetas de débito se puede cerrar para siempre.',
        ],
        'fixed' => [
            'Los montos de los movimientos de una tarjeta ya no se descuadran en el teléfono.',
        ],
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
