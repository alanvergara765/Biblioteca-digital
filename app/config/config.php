<?php
/**
 * Archivo: app/config/config.php
 * Configuración general del sistema. NO contiene claves.
 *
 * Los valores se leen, en este orden, de:
 *   1) app/config/config.local.php  (solo en tu computadora con XAMPP; NO se sube a GitHub)
 *   2) variables de entorno         (en Vercel: Settings > Environment Variables)
 *   3) valores por defecto de abajo
 */
declare(strict_types=1);

/** Lee un valor de configuración (archivo local > entorno > por defecto). */
function cfg(string $clave, string $porDefecto = ''): string
{
    static $local = null;

    if ($local === null) {
        $archivo = __DIR__ . '/config.local.php';
        $datos   = is_file($archivo) ? require $archivo : [];
        $local   = is_array($datos) ? $datos : [];
    }

    if (isset($local[$clave])) {
        return (string) $local[$clave];
    }

    $entorno = getenv($clave);
    return ($entorno !== false && $entorno !== '') ? $entorno : $porDefecto;
}

// ¿Estamos corriendo en Vercel? (Vercel define la variable VERCEL)
define('EN_VERCEL', getenv('VERCEL') !== false && getenv('VERCEL') !== '');

// --- Entorno: "desarrollo" muestra errores en pantalla; "produccion" los oculta ---
define('ENTORNO', cfg('ENTORNO', EN_VERCEL ? 'produccion' : 'desarrollo'));

if (ENTORNO === 'desarrollo') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// --- Base de datos ---
define('DB_HOST', cfg('DB_HOST', 'localhost'));
define('DB_PORT', cfg('DB_PORT', '3306'));
define('DB_NAME', cfg('DB_NAME', 'biblioteca_digital'));
define('DB_USER', cfg('DB_USER', 'biblioteca_app'));
define('DB_PASS', cfg('DB_PASS', ''));
define('DB_SSL',  cfg('DB_SSL', EN_VERCEL ? '1' : '0') === '1');   // las bases en la nube exigen conexión cifrada

// --- Rutas ---
// En XAMPP el sitio vive en /biblioteca-digital/public; en Vercel, en la raíz del dominio.
define('BASE_URL', rtrim(cfg('BASE_URL', EN_VERCEL ? '' : '/biblioteca-digital/public'), '/'));
define('RUTA_RAIZ', dirname(__DIR__, 2));
define('RUTA_DOCUMENTOS', RUTA_RAIZ . '/storage/documentos');

// --- Dónde se guardan los PDF ---
// "disco": carpeta storage/ (XAMPP o un servidor propio).
// "db":    dentro de la base de datos (Vercel no tiene disco permanente).
define('ALMACEN', cfg('ALMACEN', EN_VERCEL ? 'db' : 'disco'));

// --- Tamaño máximo de PDF ---
// Vercel rechaza pedidos de más de 4,5 MB, por eso allá el tope es 4 MB.
$maxMb = (float) cfg('TAMANO_MAX_PDF_MB', EN_VERCEL ? '4' : '20');
define('TAMANO_MAX_PDF', (int) ($maxMb * 1024 * 1024));

// --- Zona horaria ---
date_default_timezone_set('America/Argentina/Buenos_Aires');
