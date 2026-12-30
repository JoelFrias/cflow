<?php
// lib/totp.php — Códigos de 6 dígitos (TOTP, RFC 6238): los de la app Contraseñas del iPhone o cualquier autenticador.

const TOTP_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';   // base32

function totp_base32(string $bytes): string
{
    $bits = '';
    for ($i = 0; $i < strlen($bytes); $i++) $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= TOTP_ALPHABET[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function totp_secret_new(): string
{
    return totp_base32(random_bytes(20));
}

/** El código de un intervalo de 30 segundos ($step = hora Unix / 30). */
function totp_code(string $secret, int $step): string
{
    $bits = '';
    foreach (str_split($secret) as $c) $bits .= str_pad(decbin((int) strpos(TOTP_ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
    $key = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $key .= chr(bindec($byte));

    $hash = hash_hmac('sha1', pack('J', $step), $key, true);
    $at   = ord($hash[19]) & 0x0f;
    $n    = unpack('N', substr($hash, $at, 4))[1] & 0x7fffffff;
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/**
 * El intervalo al que pertenece un código válido (con uno de margen por el reloj), o null. Solo valen intervalos
 * posteriores a $after: un código ya usado no sirve otra vez.
 */
function totp_match(string $secret, string $code, int $now, int $after = 0): ?int
{
    if (!preg_match('/^\d{6}$/D', $code)) return null;
    $step = intdiv($now, 30);
    foreach ([$step - 1, $step, $step + 1] as $s) {
        if ($s > $after && hash_equals(totp_code($secret, $s), $code)) return $s;
    }
    return null;
}

/** Enlace que abre la app de contraseñas del teléfono con la clave ya puesta. */
function totp_uri(string $secret, string $account): string
{
    return 'otpauth://totp/' . rawurlencode('CFlow:' . $account) . '?secret=' . $secret . '&issuer=CFlow';
}
