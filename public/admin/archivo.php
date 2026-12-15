<?php
/**
 * Archivo: public/admin/archivo.php
 * Permite al administrador ver o descargar CUALQUIER material, incluso los
 * ocultos o eliminados. Ejemplos: archivo.php?id=15   archivo.php?id=15&descargar=1
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';
require_once __DIR__ . '/../../app/includes/archivos.php';

requerir_rol('administrador');

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$consulta = conectar()->prepare(
    'SELECT id, titulo, nombre_original, nombre_archivo, hash_sha256 FROM documentos WHERE id = ?'
);
$consulta->execute([$id]);
$documento = $consulta->fetch();

if ($documento === false) {
    no_encontrado('Ese material no existe.');
}

enviar_pdf($documento, ($_GET['descargar'] ?? '') === '1');
