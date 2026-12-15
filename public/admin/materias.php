<?php
/**
 * Archivo: public/admin/materias.php
 * Catálogo de materias: agregar, renombrar, activar y desactivar.
 * Las materias no se borran: se desactivan, para conservar el historial.
 * Qué materias se dictan en cada división se define en el plan de materias.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo = conectar();

// ---------------------------------------------------------------------
// Acciones (POST con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $accion = post_texto('accion');

    try {
        if ($accion === 'agregar') {
            $nombre = post_texto('nombre');

            if (!nombre_catalogo_valido($nombre, 2, 100)) {
                flash('error', 'El nombre de la materia debe tener entre 2 y 100 caracteres (letras, números y espacios).');
            } else {
                $consulta = $pdo->prepare('INSERT INTO materias (nombre) VALUES (?)');
                $consulta->execute([$nombre]);
                flash('exito', 'Materia agregada. Para que aparezca en una división, agregala desde el plan de materias.');
            }
        } elseif (in_array($accion, ['renombrar', 'activar', 'desactivar'], true)) {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

            $consulta = $pdo->prepare('SELECT id FROM materias WHERE id = ?');
            $consulta->execute([$id === false || $id === null ? 0 : $id]);

            if ($consulta->fetch() === false) {
                flash('error', 'La materia no existe.');
            } elseif ($accion === 'renombrar') {
                $nombre = post_texto('nombre');
                if (!nombre_catalogo_valido($nombre, 2, 100)) {
                    flash('error', 'El nombre de la materia debe tener entre 2 y 100 caracteres (letras, números y espacios).');
                } else {
                    $consulta = $pdo->prepare('UPDATE materias SET nombre = ? WHERE id = ?');
                    $consulta->execute([$nombre, $id]);
                    flash('exito', 'Nombre actualizado.');
                }
            } else {
                $nuevoEstado = $accion === 'activar' ? 1 : 0;
                $consulta = $pdo->prepare('UPDATE materias SET activa = ? WHERE id = ?');
                $consulta->execute([$nuevoEstado, $id]);
                flash('exito', $nuevoEstado === 1
                    ? 'Materia activada: vuelve a verse en el sitio.'
                    : 'Materia desactivada: ya no se ve en el sitio. Sus materiales se conservan.');
            }
        } else {
            flash('error', 'La acción solicitada no es válida.');
        }
    } catch (PDOException $excepcion) {
        // 23000 = ya existe una materia con ese nombre
        if ($excepcion->getCode() === '23000') {
            flash('error', 'Ya existe una materia con ese nombre (no se distinguen mayúsculas ni tildes).');
        } else {
            throw $excepcion;
        }
    }

    header('Location: ' . url('admin/materias.php'));
    exit;
}

// ---------------------------------------------------------------------
// Listado
// ---------------------------------------------------------------------
$ciclo = ciclo_activo($pdo);

$consulta = $pdo->prepare(
    "SELECT m.id, m.nombre, m.activa,
            (SELECT COUNT(*) FROM materias_division md
              WHERE md.materia_id = m.id AND md.ciclo_id = ?) AS divisiones
     FROM materias m
     ORDER BY m.nombre"
);
$consulta->execute([$ciclo['id'] ?? 0]);
$materias = $consulta->fetchAll();

$titulo = 'Materias';
$seccionAdmin = 'materias';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Materias', null],
]);
?>

<h1 class="titulo-pagina">Materias</h1>
<p class="subtitulo">Catálogo de materias de la escuela.</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<form class="form-linea form-linea--agregar" method="post" action="">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="agregar">
    <input type="text" name="nombre" maxlength="100" required placeholder="Nueva materia (ej. Educación Física)"
           aria-label="Nombre de la nueva materia">
    <button class="boton boton--azul" type="submit">Agregar materia</button>
</form>

<?php if (count($materias) === 0): ?>
    <div class="estado-vacio">Todavía no hay materias cargadas.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Materias">
        <?php foreach ($materias as $materia): ?>
            <?php $activa = ((int) $materia['activa'] === 1); ?>
            <article class="documento">
                <div class="documento__info">
                    <h2 class="documento__titulo">
                        <?= e($materia['nombre']) ?>
                        <?php if ($activa): ?>
                            <span class="etiqueta etiqueta--ok">Activa</span>
                        <?php else: ?>
                            <span class="etiqueta etiqueta--alerta">Inactiva</span>
                        <?php endif; ?>
                    </h2>
                    <p class="documento__datos">
                        <?php $n = (int) $materia['divisiones']; ?>
                        Se dicta en <?= $n === 1 ? '1 división' : $n . ' divisiones' ?> del ciclo activo
                    </p>

                    <form class="form-linea" method="post" action="">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="renombrar">
                        <input type="hidden" name="id" value="<?= e((string) $materia['id']) ?>">
                        <input type="text" name="nombre" maxlength="100" required
                               value="<?= e($materia['nombre']) ?>" aria-label="Nombre de la materia">
                        <button class="boton boton--claro" type="submit">Guardar nombre</button>
                    </form>
                </div>

                <div class="documento__acciones">
                    <form method="post" action=""
                          <?= $activa
                              ? 'data-confirmar="' . e('¿Desactivar esta materia? Dejará de verse en todas las divisiones, pero sus materiales se conservan.') . '"'
                              : '' ?>>
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="<?= $activa ? 'desactivar' : 'activar' ?>">
                        <input type="hidden" name="id" value="<?= e((string) $materia['id']) ?>">
                        <button class="boton <?= $activa ? 'boton--peligro' : 'boton--azul' ?>" type="submit">
                            <?= $activa ? 'Desactivar' : 'Activar' ?>
                        </button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
