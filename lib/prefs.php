<?php
// lib/prefs.php — Preferencias de cada persona (users.ui_prefs, migración 015): avisos que cerró para siempre,
// cómo ordenó su Inicio y hasta qué novedades vio. Sin la migración las guarda cada navegador por su cuenta
// (assets/js/prefs.js).

require_once __DIR__ . '/api.php';

/** Avisos que se pueden cerrar para siempre. */
const PREF_NOTES = ['debit_card'];

/** Bloques del Inicio que se pueden ocultar y reordenar (views/modules/dashboard.php: data-block). */
const PREF_DASH_BLOCKS = [
    'avisos', 'balance', 'consejo', 'acciones', 'secciones',
    'movimientos', 'perspectiva', 'cuentas',
    'categorias', 'tendencia', 'flujo',
    'deudas', 'recordatorios', 'recurrentes', 'presupuestos', 'metas',
];

/** ¿Está corrida la migración 015? */
function prefs_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT ui_prefs FROM users LIMIT 0');
        return true;
    } catch (PDOException) {
        return false;
    }
}

/** null = sin la migración: el servidor no sabe nada y decide el navegador. */
function prefs_get(PDO $pdo, int $uid): ?array
{
    if (!prefs_ready($pdo)) return null;
    $st = $pdo->prepare('SELECT ui_prefs FROM users WHERE id = ?');
    $st->execute([$uid]);
    $prefs = json_decode((string) $st->fetchColumn(), true);
    return is_array($prefs) ? $prefs : [];
}

function prefs_save(PDO $pdo, int $uid, array $prefs): void
{
    $pdo->prepare('UPDATE users SET ui_prefs = ? WHERE id = ?')->execute([json_encode($prefs), $uid]);
}

function prefs_close_note(array $prefs, string $note): array
{
    if (!in_array($note, PREF_NOTES, true)) throw new ApiException('Ese aviso no existe.');
    $prefs['closed'] = array_values(array_unique([...array_values((array) ($prefs['closed'] ?? [])), $note]));
    return $prefs;
}

/** $json: {"order": [...], "hidden": [...]}. Solo sobreviven los bloques conocidos, sin repetir. */
function prefs_dashboard(array $prefs, string $json): array
{
    $layout = strlen($json) <= 2000 ? json_decode($json, true) : null;
    if (!is_array($layout)) throw new ApiException('No se pudo guardar el orden del Inicio.');
    $clean = fn(mixed $ids): array => array_values(array_unique(array_intersect(
        array_filter(is_array($ids) ? $ids : [], 'is_string'), PREF_DASH_BLOCKS)));
    $prefs['dashboard'] = ['order' => $clean($layout['order'] ?? []), 'hidden' => $clean($layout['hidden'] ?? [])];
    return $prefs;
}

/** Número de la última novedad vista: nunca retrocede ni pasa de la última publicada. */
function prefs_seen_news(array $prefs, mixed $n, int $latest): array
{
    if (!is_scalar($n) || !ctype_digit((string) $n)) throw new ApiException('Datos inválidos.');
    $prefs['seen'] = max((int) ($prefs['seen'] ?? 0), min((int) $n, $latest));
    return $prefs;
}
