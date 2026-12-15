<?php
/**
 * Archivo: public/admin/respaldo.php
 * Descarga una copia de seguridad. Solo para administradores.
 * Ejemplo de uso: respaldo.php?archivo=ciclo-2026-20261208-153000.zip
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';
require_once __DIR__ . '/../../app/includes/respaldos.php';

requerir_rol('administrador');

$nombre = $_GET['archivo'] ?? '';

// Solo se aceptan nombres con el formato exacto que genera el sistema.
if (!is_string($nombre) || preg_match('/^ciclo-\d{4}-\d{8}-\d{6}\.zip$/', $nombre) !== 1) {
    no_encontrado('Esa copia de seguridad no existe.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

if (ALMACEN === 'db') {
    $pdo = conectar();
    $c = $pdo->prepare('SELECT tamano FROM respaldos WHERE nombre = ?');
    $c->execute([$nombre]);
    $tamano = $c->fetchColumn();
    if ($tamano === false) {
        no_encontrado('Esa copia de seguridad no existe.');
    }
    // Vercel no permite respuestas de más de 4,5 MB.
    if (EN_VERCEL && (int) $tamano > 4 * 1024 * 1024) {
        no_encontrado('Esta copia pesa más de 4 MB y Vercel no permite descargarla desde el sitio. '
            . 'Los PDF siguen guardados en la base de datos; exportala desde el panel de tu proveedor de base de datos.');
    }
    $c = $pdo->prepare('SELECT contenido FROM respaldos WHERE nombre = ?');
    $c->execute([$nombre]);
    $contenido = $c->fetchColumn();
    if (is_resource($contenido)) {
        $contenido = stream_get_contents($contenido);
    }
    if (!is_string($contenido)) {
        no_encontrado('Esa copia de seguridad no existe.');
    }

    header('Content-Type: application/zip');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . (string) strlen($contenido));
    header('Cache-Control: private, no-store');
    echo $contenido;
    exit;
}

$base = realpath(carpeta_respaldos());
$ruta = realpath(carpeta_respaldos() . '/' . $nombre);

if ($base === false
    || $ruta === false
    || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)
    || !is_file($ruta)) {
    no_encontrado('Esa copia de seguridad no existe.');
}

header('Content-Type: application/zip');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Content-Length: ' . (string) filesize($ruta));
header('Cache-Control: private, no-store');

readfile($ruta);
exit;
