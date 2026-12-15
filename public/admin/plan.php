<?php
/**
 * Archivo: public/admin/plan.php
 * Plan de materias: define qué materias se dictan en cada división durante el ciclo activo.
 * Sin parámetros: lista de divisiones. Con ?division=ID: edición del plan de esa división.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo   = conectar();
$ciclo = ciclo_activo($pdo);

$titulo = 'Plan de materias';
$seccionAdmin = 'plan';

/** Busca una división activa (con el número de su año). */
function buscar_division_activa(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare(
        'SELECT d.id, d.nombre, a.numero
         FROM divisiones d
         JOIN anios a ON a.id = d.anio_id
         WHERE d.id = ? AND d.activa = 1'
    );
    $consulta->execute([$id]);
    $fila = $consulta->fetch();

    return $fila === false ? null : $fila;
}

// ---------------------------------------------------------------------
// Acciones (POST con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $idDivision = filter_input(INPUT_POST, 'division_id', FILTER_VALIDATE_INT);
    $division   = ($idDivision !== false && $idDivision !== null && $idDivision > 0)
        ? buscar_division_activa($pdo, $idDivision)
        : null;

    if ($division === null || $ciclo === null) {
        flash('error', 'No se pudo guardar: la división no existe, está inactiva o no hay un ciclo activo.');
        header('Location: ' . url('admin/plan.php'));
        exit;
    }

    $volverA = url('admin/plan.php?division=' . $division['id']);
    $accion  = post_texto('accion');

    if ($accion === 'guardar') {
        // Todas las materias que existen (únicas que se pueden elegir)
        $nombres = [];
        foreach ($pdo->query('SELECT id, nombre FROM materias')->fetchAll() as $fila) {
            $nombres[(int) $fila['id']] = $fila['nombre'];
        }

        $enviados = $_POST['materia'] ?? [];
        if (!is_array($enviados)) {
            $enviados = [];
        }

        $seleccion = [];
        foreach ($enviados as $valor) {
            $numero = filter_var($valor, FILTER_VALIDATE_INT);
            if ($numero === false || !isset($nombres[$numero])) {
                flash('error', 'Se enviaron materias no válidas. No se guardó nada.');
                header('Location: ' . $volverA);
                exit;
            }
            $seleccion[$numero] = true;
        }

        $consulta = $pdo->prepare('SELECT materia_id FROM materias_division WHERE ciclo_id = ? AND division_id = ?');
        $consulta->execute([$ciclo['id'], $division['id']]);
        $actuales = array_flip(array_map('intval', $consulta->fetchAll(PDO::FETCH_COLUMN)));

        $agregar = array_diff_key($seleccion, $actuales);
        $quitar  = array_diff_key($actuales, $seleccion);

        $bloqueadas = [];
        $quitadas   = 0;

        try {
            $pdo->beginTransaction();

            $insertar = $pdo->prepare('INSERT INTO materias_division (ciclo_id, division_id, materia_id) VALUES (?, ?, ?)');
            foreach (array_keys($agregar) as $materiaId) {
                $insertar->execute([$ciclo['id'], $division['id'], $materiaId]);
            }

            $contar = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM documentos doc
                 JOIN materias_division md ON md.id = doc.materia_division_id
                 WHERE md.ciclo_id = ? AND md.division_id = ? AND md.materia_id = ?'
            );
            // Al quitar una materia también se quitan las asignaciones de profesores que tuviera.
            $borrar = $pdo->prepare(
                'DELETE FROM materias_division WHERE ciclo_id = ? AND division_id = ? AND materia_id = ?'
            );

            foreach (array_keys($quitar) as $materiaId) {
                $contar->execute([$ciclo['id'], $division['id'], $materiaId]);
                if ((int) $contar->fetchColumn() > 0) {
                    // Con materiales cargados no se puede quitar: se conserva el historial.
                    $bloqueadas[] = $nombres[$materiaId];
                    continue;
                }
                $borrar->execute([$ciclo['id'], $division['id'], $materiaId]);
                $quitadas++;
            }

            $pdo->commit();
        } catch (Throwable $excepcion) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $excepcion;
        }

        if (count($agregar) + $quitadas === 0 && count($bloqueadas) === 0) {
            flash('exito', 'No hubo cambios en el plan.');
        } elseif (count($agregar) + $quitadas > 0) {
            flash('exito', 'Plan guardado: ' . count($agregar) . ' materia(s) agregada(s), ' . $quitadas . ' quitada(s).');
        }
        if (count($bloqueadas) > 0) {
            flash('error', 'No se pudieron quitar porque tienen materiales cargados: '
                . implode(', ', $bloqueadas) . '. Se conservan para no perder el historial.');
        }

        header('Location: ' . $volverA);
        exit;
    }

    if ($accion === 'copiar') {
        $idOrigen = filter_input(INPUT_POST, 'origen_id', FILTER_VALIDATE_INT);
        $origen   = ($idOrigen !== false && $idOrigen !== null && $idOrigen > 0 && $idOrigen !== (int) $division['id'])
            ? buscar_division_activa($pdo, $idOrigen)
            : null;

        if ($origen === null) {
            flash('error', 'La división de origen no es válida.');
        } else {
            // INSERT IGNORE: las materias que ya estaban no se duplican.
            $consulta = $pdo->prepare(
                'INSERT IGNORE INTO materias_division (ciclo_id, division_id, materia_id)
                 SELECT md.ciclo_id, ?, md.materia_id
                 FROM materias_division md
                 JOIN materias m ON m.id = md.materia_id AND m.activa = 1
                 WHERE md.ciclo_id = ? AND md.division_id = ?'
            );
            $consulta->execute([$division['id'], $ciclo['id'], $origen['id']]);

            flash('exito', 'Se copiaron ' . $consulta->rowCount() . ' materia(s) desde '
                . $origen['numero'] . '° ' . $origen['nombre'] . '.');
        }

        header('Location: ' . $volverA);
        exit;
    }

    flash('error', 'La acción solicitada no es válida.');
    header('Location: ' . $volverA);
    exit;
}

// ---------------------------------------------------------------------
// Pantalla de edición del plan de una división
// ---------------------------------------------------------------------
$idPedido = id_desde_get('division');

if ($idPedido !== null) {
    $division = buscar_division_activa($pdo, $idPedido);
    if ($division === null) {
        no_encontrado('Esa división no existe o está inactiva.');
    }

    $materias = [];
    $origenes = [];

    if ($ciclo !== null) {
        $consulta = $pdo->prepare(
            'SELECT m.id, m.nombre, m.activa, (md.id IS NOT NULL) AS incluida
             FROM materias m
             LEFT JOIN materias_division md
                    ON md.materia_id = m.id AND md.ciclo_id = ? AND md.division_id = ?
             ORDER BY m.nombre'
        );
        $consulta->execute([$ciclo['id'], $division['id']]);
        $materias = $consulta->fetchAll();

        $consulta = $pdo->prepare(
            'SELECT d.id, d.nombre, a.numero, COUNT(md.id) AS total
             FROM divisiones d
             JOIN anios a ON a.id = d.anio_id
             JOIN materias_division md ON md.division_id = d.id AND md.ciclo_id = ?
             WHERE d.activa = 1 AND d.id <> ?
             GROUP BY d.id, d.nombre, a.numero
             ORDER BY a.numero, d.id'
        );
        $consulta->execute([$ciclo['id'], $division['id']]);
        $origenes = $consulta->fetchAll();
    }

    $nombreDivision = $division['numero'] . '° ' . $division['nombre'];

    require __DIR__ . '/../../app/views/encabezado.php';

    migas([
        ['Inicio', url('index.php')],
        ['Administración', url('admin/index.php')],
        ['Plan de materias', url('admin/plan.php')],
        [$nombreDivision, null],
    ]);
    ?>

    <h1 class="titulo-pagina"><?= e($nombreDivision) ?></h1>
    <p class="subtitulo">
        Materias que se dictan en esta división
        <?php if ($ciclo !== null): ?>(ciclo lectivo <?= e((string) $ciclo['anio_lectivo']) ?>)<?php endif; ?>.
    </p>

    <?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

    <?php if ($ciclo === null): ?>
        <div class="estado-vacio">No hay un ciclo lectivo activo, así que no se puede armar el plan.</div>
    <?php elseif (count($materias) === 0): ?>
        <div class="estado-vacio">Todavía no hay materias en el catálogo. Cargalas en la sección Materias.</div>
    <?php else: ?>

        <?php if (count($origenes) > 0): ?>
            <form class="form-linea form-linea--agregar" method="post" action="">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="copiar">
                <input type="hidden" name="division_id" value="<?= e((string) $division['id']) ?>">
                <label for="origen_id">Copiar materias de otra división:</label>
                <select id="origen_id" name="origen_id" required>
                    <option value="">Elegí una división…</option>
                    <?php foreach ($origenes as $origen): ?>
                        <option value="<?= e((string) $origen['id']) ?>">
                            <?= e($origen['numero'] . '° ' . $origen['nombre']) ?>
                            (<?= e((string) $origen['total']) ?> materias)
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="boton boton--claro" type="submit">Copiar</button>
            </form>
            <p class="ayuda">Copiar solo agrega las materias que falten; no quita ninguna.</p>
        <?php endif; ?>

        <form method="post" action="">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="division_id" value="<?= e((string) $division['id']) ?>">

            <p>Marcá las materias que se dictan en esta división.</p>
            <p class="ayuda">
                Una materia con materiales cargados no se puede quitar. Si quitás una sin materiales,
                también se quitan las asignaciones de profesores que tuviera.
            </p>

            <div class="grupo__lista">
                <?php foreach ($materias as $materia): ?>
                    <label class="casilla">
                        <input type="checkbox" name="materia[]" value="<?= e((string) $materia['id']) ?>"
                            <?= (int) $materia['incluida'] === 1 ? 'checked' : '' ?>>
                        <?= e($materia['nombre']) ?>
                        <?php if ((int) $materia['activa'] === 0): ?><span class="etiqueta etiqueta--alerta">Inactiva</span><?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="acciones-formulario">
                <button class="boton boton--azul" type="submit">Guardar plan</button>
                <a class="boton boton--claro" href="<?= e(url('admin/plan.php')) ?>">Volver</a>
            </div>
        </form>
    <?php endif; ?>

    <?php require __DIR__ . '/../../app/views/pie.php'; ?>
    <?php
    exit;
}

// ---------------------------------------------------------------------
// Pantalla principal: divisiones agrupadas por año
// ---------------------------------------------------------------------
$porAnio = [];

$consulta = $pdo->prepare(
    "SELECT d.id, d.nombre, a.numero, a.nombre AS anio_nombre,
            (SELECT COUNT(*) FROM materias_division md
              WHERE md.division_id = d.id AND md.ciclo_id = ?) AS materias
     FROM divisiones d
     JOIN anios a ON a.id = d.anio_id
     WHERE d.activa = 1
     ORDER BY a.numero, d.id"
);
$consulta->execute([$ciclo['id'] ?? 0]);

foreach ($consulta->fetchAll() as $fila) {
    $porAnio[(int) $fila['numero']]['nombre'] = $fila['anio_nombre'];
    $porAnio[(int) $fila['numero']]['divisiones'][] = $fila;
}

require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Plan de materias', null],
]);
?>

<h1 class="titulo-pagina">Plan de materias</h1>
<p class="subtitulo">
    Definí qué materias se dictan en cada división.
    <?php if ($ciclo !== null): ?>Ciclo lectivo <?= e((string) $ciclo['anio_lectivo']) ?>.<?php endif; ?>
</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<?php if ($ciclo === null): ?>
    <div class="estado-vacio">No hay un ciclo lectivo activo.</div>
<?php elseif (count($porAnio) === 0): ?>
    <div class="estado-vacio">Todavía no hay divisiones activas. Cargalas en la sección Divisiones.</div>
<?php else: ?>
    <?php foreach ($porAnio as $grupo): ?>
        <details class="grupo" open>
            <summary><?= e($grupo['nombre']) ?></summary>
            <div class="grupo__cuerpo">
                <?php foreach ($grupo['divisiones'] as $fila): ?>
                    <article class="documento">
                        <div class="documento__info">
                            <h2 class="documento__titulo"><?= e($fila['numero'] . '° ' . $fila['nombre']) ?></h2>
                            <p class="documento__datos">
                                <?php $n = (int) $fila['materias']; ?>
                                <?= $n === 0 ? 'Sin materias cargadas' : ($n === 1 ? '1 materia' : $n . ' materias') ?>
                            </p>
                        </div>
                        <div class="documento__acciones">
                            <a class="boton boton--azul" href="<?= e(url('admin/plan.php?division=' . $fila['id'])) ?>">Gestionar</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
