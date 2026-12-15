<?php
/**
 * Archivo: public/logout.php
 * Cierra la sesión. Solo acepta envíos de formulario con sello CSRF,
 * para que otra página no pueda cerrarle la sesión a nadie.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/includes/funciones.php';
require_once __DIR__ . '/../app/includes/sesion.php';

iniciar_sesion_segura();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();
    cerrar_sesion();

    // Se abre una sesión nueva y vacía solo para poder mostrar el aviso.
    iniciar_sesion_segura();
    flash('exito', 'Cerraste sesión.');
}

header('Location: ' . url('index.php'));
exit;
