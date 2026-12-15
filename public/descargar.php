<?php
/**
 * Archivo: public/descargar.php
 * Descarga un PDF. Ejemplo de uso: descargar.php?id=15
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/archivos.php';

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$documento = buscar_documento_publico(conectar(), $id);
if ($documento === null) {
    no_encontrado('Ese material no está disponible.');
}

enviar_pdf($documento, true);
