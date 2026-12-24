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

/** Normaliza un monto de entrada: finito, positivo o cero, máx. 1e12, 2 decimales. */
function money_in($v): float
{
    if (is_string($v)) $v = str_replace(',', '', trim($v));
    if (!is_numeric($v)) return 0.0;
    $f = (float) $v;
    if (!is_finite($f) || abs($f) > 1e12) throw new Exception('Monto fuera de rango.');
    return round($f, 2);
}
