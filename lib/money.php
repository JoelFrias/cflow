<?php
// lib/money.php — Helpers de moneda.
// No hay tasas de cambio: cuando una operación involucra USD, el usuario indica su equivalente en RD$.

/** Símbolo de la moneda (p. ej. RD$, US$); devuelve el código si no existe. */
function getCurrencySymbol(string $code): string
{
    global $pdo;
    static $cache = [];
    if (!isset($cache[$code])) {
        $st = $pdo->prepare("SELECT symbol FROM currencies WHERE code = ? LIMIT 1");
        $st->execute([$code]);
        $cache[$code] = $st->fetchColumn() ?: $code;
    }
    return $cache[$code];
}

/**
 * Normaliza un monto de entrada: número finito, máx. 1e12, 2 decimales.
 * Vacío o null = 0 (campos opcionales como saldo inicial o límite). Cualquier otra cosa que no sea un número
 * («abc», «NaN», «0x10», un arreglo…) se RECHAZA: antes se convertía en 0 sin avisar, y un «nuevo saldo» mal
 * escrito dejaba la cuenta en cero. Quien necesite que el campo sea obligatorio debe exigirlo aparte.
 */
function money_in($v): float
{
    if ($v === null) return 0.0;
    if (is_array($v) || is_object($v) || is_bool($v)) throw new Exception('Monto inválido.');
    if (is_string($v)) {
        $v = str_replace(',', '', trim($v));
        if ($v === '') return 0.0;
    }
    if (!is_numeric($v)) throw new Exception('Monto inválido: escribe solo números.');
    $f = (float) $v;
    if (!is_finite($f) || abs($f) > 1e12) throw new Exception('Monto fuera de rango.');
    return round($f, 2);
}

/** Tasa porcentual de entrada (p. ej. interés de una deuda): vacío = 0; texto no numérico se rechaza. */
function rate_in($v): float
{
    if ($v === null) return 0.0;
    if (is_array($v) || is_object($v) || is_bool($v)) throw new Exception('La tasa de interés no es válida.');
    if (is_string($v)) {
        $v = str_replace(',', '.', trim($v));
        if ($v === '') return 0.0;
    }
    if (!is_numeric($v)) throw new Exception('La tasa de interés no es válida: escribe solo números.');
    $f = (float) $v;
    if (!is_finite($f)) throw new Exception('La tasa de interés no es válida.');
    return round($f, 4);
}

/** ¿El valor llegó vacío (null o solo espacios)? Para exigir un campo numérico que sí admite 0. */
function input_blank($v): bool
{
    return $v === null || (is_string($v) && trim($v) === '');
}
