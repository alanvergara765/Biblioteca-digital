<?php
/**
 * Archivo: app/includes/validacion.php
 * Funciones para leer y validar datos de formularios.
 * Regla de oro: TODO lo que llega del navegador se valida en el servidor.
 */
declare(strict_types=1);

/** Lee un campo de texto enviado por POST, sin espacios sobrantes. */
function post_texto(string $campo): string
{
    $valor = $_POST[$campo] ?? '';

    return is_string($valor) ? trim($valor) : '';
}

/** Lee un campo sin modificarlo (para contraseñas: los espacios cuentan). */
function post_crudo(string $campo): string
{
    $valor = $_POST[$campo] ?? '';

    return is_string($valor) ? $valor : '';
}

/** Nombre o apellido: 2 a 60 caracteres, solo letras, espacios, punto, apóstrofe y guion. */
function nombre_valido(string $texto): bool
{
    $largo = mb_strlen($texto);

    return $largo >= 2
        && $largo <= 60
        && preg_match('/^[\p{L}\p{M}\' .\-]+$/u', $texto) === 1;
}

/** Email con formato correcto y hasta 150 caracteres. */
function email_valido(string $email): bool
{
    return strlen($email) <= 150
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Revisa una contraseña nueva. Devuelve la lista de problemas (vacía si está bien).
 * Se exige un mínimo de largo porque el largo es lo que más dificulta adivinarla.
 * El máximo de 72 bytes existe porque el algoritmo bcrypt ignora lo que pase de ahí.
 */
function clave_errores(string $clave): array
{
    $errores = [];

    if (mb_strlen($clave) < 10) {
        $errores[] = 'La contraseña debe tener al menos 10 caracteres.';
    }
    if (strlen($clave) > 72) {
        $errores[] = 'La contraseña no puede superar los 72 caracteres.';
    }
    if (preg_match('/\p{L}/u', $clave) !== 1 || preg_match('/\d/', $clave) !== 1) {
        $errores[] = 'La contraseña debe incluir al menos una letra y un número.';
    }

    return $errores;
}

/**
 * Nombre de una división o de una materia: entre $minimo y $maximo caracteres,
 * con letras, números, espacios y algunos signos comunes (. , - ( ) ° / &).
 */
function nombre_catalogo_valido(string $texto, int $minimo, int $maximo): bool
{
    $largo = mb_strlen($texto);

    return $largo >= $minimo
        && $largo <= $maximo
        && preg_match('/^[\p{L}\p{M}\p{N} .,\-()°\/&]+$/u', $texto) === 1;
}
