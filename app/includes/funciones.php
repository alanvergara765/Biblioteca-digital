<?php
/**
 * Archivo: app/includes/funciones.php
 * Funciones de ayuda usadas en todo el sitio.
 */
declare(strict_types=1);

/**
 * Escapa un texto antes de mostrarlo en pantalla.
 * Evita que alguien inyecte código (ataque XSS). Se usa SIEMPRE que se muestra un dato.
 */
function e(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

/**
 * Arma una dirección del sitio. Ejemplo: url('anio.php?id=3')
 */
function url(string $ruta = ''): string
{
    return BASE_URL . '/' . ltrim($ruta, '/');
}

/**
 * Devuelve el ciclo lectivo activo (o null si no hay ninguno).
 */
function ciclo_activo(PDO $pdo): ?array
{
    $sql = "SELECT id, anio_lectivo FROM ciclos_lectivos
            WHERE estado = 'activo'
            ORDER BY anio_lectivo DESC
            LIMIT 1";
    $fila = $pdo->query($sql)->fetch();

    return $fila === false ? null : $fila;
}

/**
 * Lee un número entero positivo de la dirección (?id=5). Devuelve null si no es válido.
 * Nunca se confía en lo que llega por la dirección: siempre se valida.
 */
function id_desde_get(string $clave = 'id'): ?int
{
    $valor = filter_input(INPUT_GET, $clave, FILTER_VALIDATE_INT);

    return ($valor !== false && $valor !== null && $valor > 0) ? $valor : null;
}

/**
 * Muestra una página de "no encontrado" (error 404) y corta la ejecución.
 */
function no_encontrado(string $mensaje = 'La página que buscás no existe.'): never
{
    http_response_code(404);
    $titulo = 'No encontrado';
    require RUTA_RAIZ . '/app/views/encabezado.php';
    echo '<div class="estado-vacio"><p>' . e($mensaje) . '</p>';
    echo '<p><a href="' . e(url('index.php')) . '">Volver al inicio</a></p></div>';
    require RUTA_RAIZ . '/app/views/pie.php';
    exit;
}

/**
 * Dibuja el camino de migas. Ejemplo:
 *   migas([['Inicio', url('index.php')], ['3° año', null]]);
 * El último elemento es la página actual (sin enlace).
 */
function migas(array $items): void
{
    $ultimo = count($items) - 1;
    echo '<nav class="migas" aria-label="Ruta de navegación"><ol>';
    foreach ($items as $i => [$texto, $enlace]) {
        echo '<li>';
        if ($enlace !== null && $i !== $ultimo) {
            echo '<a href="' . e($enlace) . '">' . e($texto) . '</a>';
        } else {
            echo '<span aria-current="page">' . e($texto) . '</span>';
        }
        echo '</li>';
    }
    echo '</ol></nav>';
}

/**
 * Convierte bytes a texto legible (KB o MB).
 */
function formato_tamano(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return (string) round($bytes / 1024) . ' KB';
    }

    return $bytes . ' B';
}

/**
 * Convierte una fecha de la base (2026-03-12 10:00:00) a 12/03/2026.
 */
function formato_fecha(string $fecha): string
{
    return (new DateTime($fecha))->format('d/m/Y');
}

/**
 * Envía las cabeceras de seguridad HTTP de las páginas HTML.
 * Son instrucciones que el servidor le da al navegador para que se proteja mejor.
 * Si la página es privada (hay una sesión iniciada), se evita que el navegador la guarde
 * en su caché: así, al cerrar sesión, el botón "Atrás" no muestra datos privados.
 */
function enviar_cabeceras_seguridad(bool $paginaPrivada = false): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');          // el navegador no "adivina" tipos de archivo
    header('X-Frame-Options: SAMEORIGIN');              // nadie puede incrustar el sitio en otra página
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    // Política de contenido (CSP): solo se ejecuta código y se cargan estilos y recursos
    // del propio sitio. Si alguien lograra colar un <script>, el navegador lo bloquearía.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; "
         . "img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; "
         . "frame-ancestors 'self'");

    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        header('Strict-Transport-Security: max-age=31536000');   // el navegador exige HTTPS
    }

    if ($paginaPrivada) {
        header('Cache-Control: no-store');
    }
}

/**
 * Último recurso ante un error que nadie controló: se registra en el log del servidor y
 * al visitante se le muestra un mensaje genérico (sin datos técnicos que ayuden a un atacante).
 * En desarrollo se muestra el detalle para poder corregirlo.
 */
set_exception_handler(static function (Throwable $excepcion): void {
    error_log(sprintf(
        'Excepción no controlada: %s en %s:%d',
        $excepcion->getMessage(),
        $excepcion->getFile(),
        $excepcion->getLine()
    ));

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    $detalle = '';
    if (defined('ENTORNO') && ENTORNO === 'desarrollo') {
        $detalle = '<pre>' . htmlspecialchars(
            $excepcion->getMessage() . ' (' . basename($excepcion->getFile()) . ':' . $excepcion->getLine() . ')'
        ) . '</pre>';
    }
    $inicio = defined('BASE_URL') ? BASE_URL . '/index.php' : '/';

    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error</title></head><body>'
       . '<h1>Ocurrió un error</h1>'
       . '<p>No pudimos completar la operación. Intentá nuevamente más tarde.</p>'
       . $detalle
       . '<p><a href="' . htmlspecialchars($inicio) . '">Volver al inicio</a></p>'
       . '</body></html>';
});
