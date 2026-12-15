<?php
/**
 * Archivo: public/ver.php
 * Muestra un PDF en el navegador. Ejemplo de uso: ver.php?id=15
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

enviar_pdf($documento, false);
