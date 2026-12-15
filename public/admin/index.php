<?php
/**
 * Archivo: public/admin/index.php
 * Panel principal de administración: resumen y accesos.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo = conectar();

// Consultas fijas, sin datos del usuario: no hace falta prepararlas.
$pendientes = (int) $pdo->query(
    "SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id
     WHERE r.nombre = 'profesor' AND u.estado = 'pendiente'"
)->fetchColumn();

$profesoresActivos = (int) $pdo->query(
    "SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id
     WHERE r.nombre = 'profesor' AND u.estado = 'activo'"
)->fetchColumn();

$materiales = (int) $pdo->query("SELECT COUNT(*) FROM documentos WHERE estado = 'publicado'")->fetchColumn();
$divisiones = (int) $pdo->query('SELECT COUNT(*) FROM divisiones WHERE activa = 1')->fetchColumn();

$ciclo = ciclo_activo($pdo);

$titulo = 'Administración';
$seccionAdmin = 'panel';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', null],
]);
?>

<h1 class="titulo-pagina">Administración</h1>
<p class="subtitulo">
    Resumen del sistema.
    <?php if ($ciclo !== null): ?>Ciclo lectivo activo: <?= e((string) $ciclo['anio_lectivo']) ?>.<?php endif; ?>
</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<section class="grilla" aria-label="Resumen">
    <a class="tarjeta" href="<?= e(url('admin/usuarios.php?estado=pendiente&rol=profesor')) ?>">
        <span class="tarjeta__principal"><?= e((string) $pendientes) ?></span>
        <span class="tarjeta__secundario">profesores esperando aprobación</span>
    </a>

    <a class="tarjeta" href="<?= e(url('admin/usuarios.php?estado=activo&rol=profesor')) ?>">
        <span class="tarjeta__principal"><?= e((string) $profesoresActivos) ?></span>
        <span class="tarjeta__secundario">profesores activos</span>
    </a>

    <a class="tarjeta" href="<?= e(url('admin/documentos.php?estado=publicado')) ?>">
        <span class="tarjeta__principal"><?= e((string) $materiales) ?></span>
        <span class="tarjeta__secundario">materiales publicados</span>
    </a>

    <a class="tarjeta" href="<?= e(url('admin/divisiones.php')) ?>">
        <span class="tarjeta__principal"><?= e((string) $divisiones) ?></span>
        <span class="tarjeta__secundario">divisiones</span>
    </a>
</section>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
