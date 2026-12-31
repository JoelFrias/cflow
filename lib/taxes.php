<?php
// lib/taxes.php — Impuesto de la DGII a las transferencias electrónicas y los cheques.
// Es del 0.20 % desde el 3 de julio de 2026 (Ley 30-26; antes 0.15 %). Lo cobra el banco en la cuenta de origen
// y no aplica entre cuentas del mismo titular: por eso es una casilla que la persona marca, no algo automático.

const TAX_TRANSFER_RATE = 0.002;
const TAX_CATEGORY      = 'Impuestos';

function tax_amount(float $amount): float
{
    return round($amount * TAX_TRANSFER_RATE, 2);
}

/** Categoría de sistema «Impuestos» (gasto). Se crea si faltara, así no depende de una migración. */
function tax_category(PDO $pdo): int
{
    $st = $pdo->prepare("SELECT id FROM categories WHERE is_global = 1 AND is_adjustment = 0 AND type = 'expense' AND name = ? ORDER BY id LIMIT 1");
    $st->execute([TAX_CATEGORY]);
    $id = $st->fetchColumn();
    if ($id) return (int) $id;
    $pdo->prepare("INSERT INTO categories (user_id, name, type, is_global, is_adjustment, is_active) VALUES (NULL, ?, 'expense', 1, 0, 1)")
        ->execute([TAX_CATEGORY]);
    return (int) $pdo->lastInsertId();
}
