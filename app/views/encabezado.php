<?php
/**
 * Archivo: app/views/encabezado.php
 * Parte superior de todas las páginas públicas.
 * Antes de incluirlo, cada página puede definir $titulo.
 */
require_once RUTA_RAIZ . '/app/includes/autenticacion.php';

// La sesión solo se abre si el visitante ya trae su cookie (o sea, si inició sesión).
// Un alumno que solo navega no recibe ninguna cookie.
if (isset($_COOKIE['BDE_SESION'])) {
    iniciar_sesion_segura();
}
$usuarioActual = usuario_actual();
enviar_cabeceras_seguridad($usuarioActual !== null);

$tituloPagina = isset($titulo)
    ? $titulo . ' | Biblioteca Digital Escolar'
    : 'Biblioteca Digital Escolar';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($tituloPagina) ?></title>
    <meta name="theme-color" content="#1F3A5F">
    <link rel="manifest" href="<?= e(url('manifest.php')) ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= e(url('assets/img/icono-192.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(url('assets/img/icono-180.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/estilos.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/navegacion.css')) ?>">
    <script src="<?= e(url('assets/js/confirmar.js')) ?>" defer></script>
    <script src="<?= e(url('assets/js/instalar.js')) ?>" data-sw="<?= e(url('sw.js')) ?>" defer></script>
</head>
<body>

<header class="encabezado">
    <div class="contenedor encabezado__interior">
        <a class="marca" href="<?= e(url('index.php')) ?>">
            <svg class="marca__icono" viewBox="0 0 24 24" width="32" height="32" aria-hidden="true">
                <path fill="currentColor" d="M4 3h12a3 3 0 0 1 3 3v14a1 1 0 0 1-1.5.86L15 19.4l-2.5 1.46a1 1 0 0 1-1 0L9 19.4l-2.5 1.46A1 1 0 0 1 5 20V4a1 1 0 0 1-1-1z"/>
            </svg>
            <span class="marca__texto">Biblioteca Digital Escolar</span>
        </a>
        <nav class="menu-usuario">
            <button class="boton boton--borde" type="button" id="btn-instalar" hidden>Descargar app</button>
<?php if ($usuarioActual !== null): ?>
<?php if ($usuarioActual['rol'] === 'profesor'): ?>
            <a class="boton" href="<?= e(url('profesor/index.php')) ?>">Mi panel</a>
<?php endif; ?>
<?php if ($usuarioActual['rol'] === 'administrador'): ?>
            <a class="boton" href="<?= e(url('admin/index.php')) ?>">Administración</a>
<?php endif; ?>
            <a class="menu-usuario__nombre" href="<?= e(url('cuenta.php')) ?>" title="Mi cuenta">
                Hola, <?= e($usuarioActual['nombre']) ?>
                <small>(<?= e(etiqueta_rol($usuarioActual['rol'])) ?>)</small>
            </a>
            <form class="form-salir" method="post" action="<?= e(url('logout.php')) ?>">
                <?= csrf_campo() ?>
                <button class="boton boton--borde" type="submit">Salir</button>
            </form>
<?php else: ?>
            <a class="boton boton--borde" href="<?= e(url('login.php')) ?>">Ingresar</a>
<?php endif; ?>
        </nav>
    </div>
</header>

<div class="ayuda-instalar" id="ayuda-instalar" role="status" hidden>
    <div class="contenedor ayuda-instalar__interior">
        <p id="ayuda-instalar-texto"></p>
        <button class="boton boton--borde" type="button" id="ayuda-instalar-cerrar">Entendido</button>
    </div>
</div>

<main class="contenedor principal">
<?php if (function_exists('mostrar_flash')) { mostrar_flash(); } ?>
