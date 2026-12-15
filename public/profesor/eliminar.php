<?php
/**
 * Archivo: public/profesor/eliminar.php
 * Pide confirmación y elimina un material del profesor.
 * "Eliminar" oculta el material para todos, pero NO borra el archivo:
 * queda guardado en el servidor como respaldo.
 * Ejemplo de uso: profesor/eliminar.php?id=15
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';
require_once __DIR__ . '/../../app/includes/permisos.php';

$usuario = requerir_rol('profesor');

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$pdo = conectar();

$doc = documento_editable($pdo, (int) $usuario['id'], $id);
if ($doc === null) {
    prohibido('No podés eliminar este material.');
}

$volver = url('profesor/materia.php?id=' . $doc['materia_division_id']);

// Solo se elimina cuando llega el formulario de confirmación (POST con sello CSRF).
// Abrir esta dirección sin más (GET) únicamente muestra la pregunta.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $consulta = $pdo->prepare(
        "UPDATE documentos SET estado = 'eliminado'
         WHERE id = ? AND subido_por = ? AND estado <> 'eliminado'"
    );
    $consulta->execute([$id, $usuario['id']]);

    flash('exito', 'El material fue eliminado. El archivo se conserva como respaldo en el servidor.');
    header('Location: ' . $volver);
    exit;
}

$nombreDivision = $doc['numero'] . '° ' . $doc['division'];

$titulo = 'Eliminar material';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Mi panel', url('profesor/index.php')],
    [$doc['materia'] . ' · ' . $nombreDivision, $volver],
    ['Eliminar material', null],
]);
?>

<h1 class="titulo-pagina">Eliminar material</h1>

<div class="formulario">
    <p><strong>¿Seguro que querés eliminar este material?</strong></p>
    <p>
        «<?= e((string) $doc['titulo']) ?>»<br>
        <span class="ayuda"><?= e($doc['materia']) ?> &middot; <?= e($nombreDivision) ?></span>
    </p>
    <p class="ayuda">
        Los alumnos dejarán de verlo. El archivo no se borra del servidor: queda como respaldo
        y solo la administración puede recuperarlo.
    </p>

    <form method="post" action="" class="acciones-formulario">
        <?= csrf_campo() ?>
        <button class="boton boton--peligro" type="submit">Sí, eliminar</button>
        <a class="boton boton--claro" href="<?= e($volver) ?>">Cancelar</a>
    </form>
</div>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
