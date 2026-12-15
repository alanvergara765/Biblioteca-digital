<?php
/**
 * Archivo: app/views/menu_admin.php
 * Menú de secciones del panel de administración.
 * Cada página define antes $seccionAdmin (por ejemplo 'usuarios').
 */
$seccionesAdmin = [
    'panel'    => ['Panel',    'admin/index.php'],
    'usuarios' => ['Usuarios', 'admin/usuarios.php'],
    'asignaciones' => ['Asignaciones', 'admin/asignaciones.php'],
    'divisiones'   => ['Divisiones',   'admin/divisiones.php'],
    'plan'         => ['Plan de materias', 'admin/plan.php'],
    'materias'     => ['Materias',     'admin/materias.php'],
    'documentos'   => ['Documentos',   'admin/documentos.php'],
    'ciclos'       => ['Ciclos lectivos', 'admin/ciclos.php'],
];
?>
<nav class="submenu" aria-label="Secciones de administración">
    <?php foreach ($seccionesAdmin as $clave => [$texto, $ruta]): ?>
        <a href="<?= e(url($ruta)) ?>"
           class="<?= $clave === ($seccionAdmin ?? '') ? 'submenu__activo' : '' ?>"
           <?= $clave === ($seccionAdmin ?? '') ? 'aria-current="page"' : '' ?>><?= e($texto) ?></a>
    <?php endforeach; ?>
</nav>
