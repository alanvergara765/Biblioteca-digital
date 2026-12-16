<?php
/**
 * Archivo: api/index.php
 * Puerta de entrada para Vercel. Todos los pedidos llegan acá (ver vercel.json)
 * y se reparten a las páginas de la carpeta public/.
 *
 * En XAMPP este archivo no se usa: Apache abre directamente public/*.php.
 *
 * Seguridad: solo se pueden abrir archivos .php de public/ (y los de sus
 * carpetas admin/ y profesor/) con nombres simples, y archivos .css/.js/.png de
 * public/assets/ (y el service worker sw.js). Nada más es accesible: ni app/, ni database/, ni storage/.
 */
declare(strict_types=1);

$raiz = dirname(__DIR__) . '/public';

$ruta = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$ruta = is_string($ruta) ? rawurldecode($ruta) : '/';

if ($ruta === '/' || $ruta === '') {
    $ruta = '/index.php';
}

// --- Archivos estáticos (estilos y scripts) ---
if (preg_match('#^/assets/(css|js)/([A-Za-z0-9_\-]+)\.(css|js)$#', $ruta, $m) === 1 && $m[1] === $m[3]) {
    $archivo = $raiz . '/assets/' . $m[1] . '/' . $m[2] . '.' . $m[3];
    if (is_file($archivo)) {
        header('Content-Type: ' . ($m[3] === 'css' ? 'text/css; charset=utf-8' : 'application/javascript; charset=utf-8'));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=3600');
        readfile($archivo);
        exit;
    }
}

// --- Íconos de la aplicación instalable (solo PNG de public/assets/img/) ---
if (preg_match('#^/assets/img/([A-Za-z0-9_\-]+)\.png$#', $ruta, $m) === 1) {
    $archivo = $raiz . '/assets/img/' . $m[1] . '.png';
    if (is_file($archivo)) {
        header('Content-Type: image/png');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=86400');
        readfile($archivo);
        exit;
    }
}

// --- Service worker de la aplicación instalable ---
if ($ruta === '/sw.js' && is_file($raiz . '/sw.js')) {
    header('Content-Type: application/javascript; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-cache');
    readfile($raiz . '/sw.js');
    exit;
}

// --- Páginas PHP ---
if (preg_match('#^/((?:admin|profesor)/)?([a-z_]+)\.php$#', $ruta, $m) === 1) {
    $archivo = $raiz . '/' . $m[1] . $m[2] . '.php';

    if (is_file($archivo)) {
        $_SERVER['SCRIPT_NAME']     = $ruta;
        $_SERVER['PHP_SELF']        = $ruta;
        $_SERVER['SCRIPT_FILENAME'] = $archivo;
        chdir(dirname($archivo));
        require $archivo;
        exit;
    }
}

// --- Cualquier otra cosa: página no encontrada ---
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>No encontrado</title></head>'
   . '<body><h1>La página que buscás no existe</h1><p><a href="/index.php">Volver al inicio</a></p></body></html>';
