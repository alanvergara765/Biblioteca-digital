<?php
/**
 * Archivo: public/admin/divisiones.php
 * Gestión de divisiones de cada año: agregar, renombrar, activar y desactivar.
 * Las divisiones no se borran: se desactivan, para conservar el historial.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo = conectar();

/** Busca una división por su id (o null si no existe). */
function buscar_division(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare('SELECT id, anio_id, nombre, activa FROM divisiones WHERE id = ?');
    $consulta->execute([$id]);
    $fila = $consulta->fetch();

    return $fila === false ? null : $fila;
}

// ---------------------------------------------------------------------
// Acciones (POST con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $accion    = post_texto('accion');
    $anioAbrir = null;

    try {
        if ($accion === 'agregar') {
            $anioId = filter_input(INPUT_POST, 'anio_id', FILTER_VALIDATE_INT);
            $nombre = post_texto('nombre');

            $consulta = $pdo->prepare('SELECT id FROM anios WHERE id = ?');
            $consulta->execute([$anioId === false || $anioId === null ? 0 : $anioId]);

            if ($consulta->fetch() === false) {
                flash('error', 'El año elegido no existe.');
            } else {
                $anioAbrir = $anioId;
                if (!nombre_catalogo_valido($nombre, 1, 20)) {
                    flash('error', 'El nombre de la división debe tener entre 1 y 20 caracteres (letras, números y espacios).');
                } else {
                    $consulta = $pdo->prepare('INSERT INTO divisiones (anio_id, nombre) VALUES (?, ?)');
                    $consulta->execute([$anioId, $nombre]);
                    flash('exito', 'División agregada. Todavía no tiene materias: se cargan desde el plan de materias.');
                }
            }
        } elseif (in_array($accion, ['renombrar', 'activar', 'desactivar'], true)) {
            $id       = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $division = ($id !== false && $id !== null && $id > 0) ? buscar_division($pdo, $id) : null;

            if ($division === null) {
                flash('error', 'La división no existe.');
            } else {
                $anioAbrir = (int) $division['anio_id'];

                if ($accion === 'renombrar') {
                    $nombre = post_texto('nombre');
                    if (!nombre_catalogo_valido($nombre, 1, 20)) {
                        flash('error', 'El nombre de la división debe tener entre 1 y 20 caracteres (letras, números y espacios).');
                    } else {
                        $consulta = $pdo->prepare('UPDATE divisiones SET nombre = ? WHERE id = ?');
                        $consulta->execute([$nombre, $division['id']]);
                        flash('exito', 'Nombre actualizado.');
                    }
                } else {
                    $nuevoEstado = $accion === 'activar' ? 1 : 0;
                    $consulta = $pdo->prepare('UPDATE divisiones SET activa = ? WHERE id = ?');
                    $consulta->execute([$nuevoEstado, $division['id']]);
                    flash('exito', $nuevoEstado === 1
                        ? 'División activada: vuelve a verse en el sitio.'
                        : 'División desactivada: ya no se ve en el sitio. Sus materiales se conservan.');
                }
            }
        } else {
            flash('error', 'La acción solicitada no es válida.');
        }
    } catch (PDOException $excepcion) {
        // 23000 = ya existe una división con ese nombre en ese año
        if ($excepcion->getCode() === '23000') {
            flash('error', 'Ya existe una división con ese nombre en ese año.');
        } else {
            throw $excepcion;
        }
    }

    header('Location: ' . url('admin/divisiones.php' . ($anioAbrir !== null ? '?anio=' . $anioAbrir : '')));
    exit;
}

// ---------------------------------------------------------------------
// Listado
// ---------------------------------------------------------------------
$abrir = id_desde_get('anio');

$anios = $pdo->query('SELECT id, numero, nombre FROM anios ORDER BY numero')->fetchAll();

$ciclo = ciclo_activo($pdo);

$consulta = $pdo->prepare(
    "SELECT d.id, d.anio_id, d.nombre, d.activa,
            (SELECT COUNT(*) FROM materias_division md
              WHERE md.division_id = d.id AND md.ciclo_id = ?) AS materias
     FROM divisiones d
     ORDER BY d.anio_id, d.id"
);
$consulta->execute([$ciclo['id'] ?? 0]);

$porAnio = [];
foreach ($consulta->fetchAll() as $fila) {
    $porAnio[(int) $fila['anio_id']][] = $fila;
}

$titulo = 'Divisiones';
$seccionAdmin = 'divisiones';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Divisiones', null],
]);
?>

<h1 class="titulo-pagina">Divisiones</h1>
<p class="subtitulo">Agregá, renombrá o desactivá las divisiones de cada año.</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<?php foreach ($anios as $anio): ?>
    <?php
    $divisiones = $porAnio[(int) $anio['id']] ?? [];
    $abierto = $abrir !== null && $abrir === (int) $anio['id'];
    ?>
    <details class="grupo" <?= $abierto ? 'open' : '' ?>>
        <summary>
            <?= e($anio['nombre']) ?>
            <span class="grupo__cuenta"><?= e((string) count($divisiones)) ?> divisiones</span>
        </summary>

        <div class="grupo__cuerpo">
            <?php foreach ($divisiones as $division): ?>
                <article class="documento">
                    <div class="documento__info">
                        <h2 class="documento__titulo">
                            <?= e($anio['numero'] . '° ' . $division['nombre']) ?>
                            <?php if ((int) $division['activa'] === 1): ?>
                                <span class="etiqueta etiqueta--ok">Activa</span>
                            <?php else: ?>
                                <span class="etiqueta etiqueta--alerta">Inactiva</span>
                            <?php endif; ?>
                        </h2>
                        <p class="documento__datos">
                            <?php $n = (int) $division['materias']; ?>
                            <?= $n === 1 ? '1 materia' : $n . ' materias' ?> en el ciclo activo
                        </p>

                        <form class="form-linea" method="post" action="">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="renombrar">
                            <input type="hidden" name="id" value="<?= e((string) $division['id']) ?>">
                            <input type="text" name="nombre" maxlength="20" required
                                   value="<?= e($division['nombre']) ?>" aria-label="Nombre de la división">
                            <button class="boton boton--claro" type="submit">Guardar nombre</button>
                        </form>
                    </div>

                    <div class="documento__acciones">
                        <form method="post" action=""
                              <?= (int) $division['activa'] === 1
                                  ? 'data-confirmar="' . e('¿Desactivar esta división? Dejará de verse en el sitio, pero sus materiales se conservan.') . '"'
                                  : '' ?>>
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion"
                                   value="<?= (int) $division['activa'] === 1 ? 'desactivar' : 'activar' ?>">
                            <input type="hidden" name="id" value="<?= e((string) $division['id']) ?>">
                            <button class="boton <?= (int) $division['activa'] === 1 ? 'boton--peligro' : 'boton--azul' ?>" type="submit">
                                <?= (int) $division['activa'] === 1 ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>

            <form class="form-linea form-linea--agregar" method="post" action="">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="agregar">
                <input type="hidden" name="anio_id" value="<?= e((string) $anio['id']) ?>">
                <input type="text" name="nombre" maxlength="20" required placeholder="Nueva división (ej. 6ta)"
                       aria-label="Nombre de la nueva división">
                <button class="boton boton--azul" type="submit">Agregar</button>
            </form>
        </div>
    </details>
<?php endforeach; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
