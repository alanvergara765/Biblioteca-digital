<?php
/**
 * Archivo: public/historico_archivo.php
 * Entrega un PDF de un ciclo anterior, solo si la política del archivo histórico lo permite.
 * Ejemplos: historico_archivo.php?id=15   historico_archivo.php?id=15&descargar=1
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';
require_once __DIR__ . '/../app/includes/autenticacion.php';
require_once __DIR__ . '/../app/includes/historico.php';
require_once __DIR__ . '/../app/includes/archivos.php';

$pdo = conectar();
exigir_historico($pdo);

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$documento = buscar_documento_historico($pdo, $id);
if ($documento === null) {
    no_encontrado('Ese material no está disponible.');
}

enviar_pdf($documento, ($_GET['descargar'] ?? '') === '1');
