<?php
/**
 * Archivo: public/admin/asignaciones.php
 * Asigna a cada profesor las materias/divisiones en las que puede publicar material.
 * Sin parámetros: lista de profesores. Con ?profesor=ID: edición de sus asignaciones.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';

$usuario = requerir_rol('administrador');

$pdo   = conectar();
$ciclo = ciclo_activo($pdo);

$titulo = 'Asignaciones';
$seccionAdmin = 'asignaciones';

/**
 * Devuelve los datos de un profesor activo, o null si no existe o no corresponde.
 */
function buscar_profesor_activo(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare(
        "SELECT u.id, u.nombre, u.apellido, u.email
         FROM usuarios u
         JOIN roles r ON r.id = u.rol_id
         WHERE u.id = ? AND r.nombre = 'profesor' AND u.estado = 'activo'"
    );
    $consulta->execute([$id]);
    $fila = $consulta->fetch();

    return $fila === false ? null : $fila;
}

// ---------------------------------------------------------------------
// Guardar asignaciones (POST con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $idProfesor = filter_input(INPUT_POST, 'profesor_id', FILTER_VALIDATE_INT);
    $profesor   = ($idProfesor !== false && $idProfesor !== null && $idProfesor > 0)
        ? buscar_profesor_activo($pdo, $idProfesor)
        : null;

    if ($profesor === null || $ciclo === null) {
        flash('error', 'No se pudo guardar: el profesor no existe, no está activo o no hay un ciclo activo.');
        header('Location: ' . url('admin/asignaciones.php'));
        exit;
    }

    $volverA = url('admin/asignaciones.php?profesor=' . $profesor['id']);

    // Materias/divisiones que existen en el ciclo activo (las únicas que se pueden asignar)
    $consulta = $pdo->prepare('SELECT id FROM materias_division WHERE ciclo_id = ?');
    $consulta->execute([$ciclo['id']]);
    $validas = array_flip(array_map('intval', $consulta->fetchAll(PDO::FETCH_COLUMN)));

    // Lo que llegó marcado en el formulario
    $enviados = $_POST['md'] ?? [];
    if (!is_array($enviados)) {
        $enviados = [];
    }

    $seleccion = [];
    foreach ($enviados as $valor) {
        $numero = filter_var($valor, FILTER_VALIDATE_INT);
        if ($numero === false || !isset($validas[$numero])) {
            flash('error', 'Se enviaron materias no válidas. No se guardó nada.');
            header('Location: ' . $volverA);
            exit;
        }
        $seleccion[$numero] = true;
    }

    // Asignaciones actuales del profesor en el ciclo activo
    $consulta = $pdo->prepare(
        'SELECT ap.materia_division_id
         FROM asignaciones_profesor ap
         JOIN materias_division md ON md.id = ap.materia_division_id
         WHERE ap.usuario_id = ? AND md.ciclo_id = ?'
    );
    $consulta->execute([$profesor['id'], $ciclo['id']]);
    $actuales = array_flip(array_map('intval', $consulta->fetchAll(PDO::FETCH_COLUMN)));

    $quitar  = array_diff_key($actuales, $seleccion);
    $agregar = array_diff_key($seleccion, $actuales);

    try {
        $pdo->beginTransaction();   // todo se guarda junto, o no se guarda nada

        $borrar = $pdo->prepare('DELETE FROM asignaciones_profesor WHERE usuario_id = ? AND materia_division_id = ?');
        foreach (array_keys($quitar) as $md) {
            $borrar->execute([$profesor['id'], $md]);
        }

        $insertar = $pdo->prepare('INSERT INTO asignaciones_profesor (usuario_id, materia_division_id) VALUES (?, ?)');
        foreach (array_keys($agregar) as $md) {
            $insertar->execute([$profesor['id'], $md]);
        }

        $pdo->commit();
    } catch (Throwable $excepcion) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $excepcion;
    }

    flash('exito', 'Asignaciones guardadas. ' . count($seleccion) . ' materia(s) asignada(s) a '
        . $profesor['nombre'] . ' ' . $profesor['apellido'] . '.');
    header('Location: ' . $volverA);
    exit;
}

// ---------------------------------------------------------------------
// Pantalla de edición de un profesor
// ---------------------------------------------------------------------
$idPedido = id_desde_get('profesor');

if ($idPedido !== null) {
    $profesor = buscar_profesor_activo($pdo, $idPedido);
    if ($profesor === null) {
        no_encontrado('Ese profesor no existe o no está activo.');
    }

    $grupos = [];
    $marcadas = [];

    if ($ciclo !== null) {
        $consulta = $pdo->prepare(
            'SELECT ap.materia_division_id
             FROM asignaciones_profesor ap
             JOIN materias_division md ON md.id = ap.materia_division_id
             WHERE ap.usuario_id = ? AND md.ciclo_id = ?'
        );
        $consulta->execute([$profesor['id'], $ciclo['id']]);
        $marcadas = array_flip(array_map('intval', $consulta->fetchAll(PDO::FETCH_COLUMN)));

        $consulta = $pdo->prepare(
            'SELECT md.id, m.nombre AS materia, a.numero, d.id AS division_id, d.nombre AS division
             FROM materias_division md
             JOIN materias m   ON m.id = md.materia_id
             JOIN divisiones d ON d.id = md.division_id
             JOIN anios a      ON a.id = d.anio_id
             WHERE md.ciclo_id = ? AND m.activa = 1 AND d.activa = 1
             ORDER BY a.numero, d.id, m.nombre'
        );
        $consulta->execute([$ciclo['id']]);

        foreach ($consulta->fetchAll() as $fila) {
            $clave = (int) $fila['division_id'];
            if (!isset($grupos[$clave])) {
                $grupos[$clave] = ['nombre' => $fila['numero'] . '° ' . $fila['division'], 'items' => []];
            }
            $grupos[$clave]['items'][] = $fila;
        }
    }

    require __DIR__ . '/../../app/views/encabezado.php';

    migas([
        ['Inicio', url('index.php')],
        ['Administración', url('admin/index.php')],
        ['Asignaciones', url('admin/asignaciones.php')],
        [$profesor['nombre'] . ' ' . $profesor['apellido'], null],
    ]);
    ?>

    <h1 class="titulo-pagina"><?= e($profesor['nombre'] . ' ' . $profesor['apellido']) ?></h1>
    <p class="subtitulo"><?= e($profesor['email']) ?></p>

    <?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

    <?php if ($ciclo === null): ?>
        <div class="estado-vacio">No hay un ciclo lectivo activo, así que no se pueden asignar materias.</div>
    <?php elseif (count($grupos) === 0): ?>
        <div class="estado-vacio">Todavía no hay materias cargadas en ninguna división del ciclo activo.</div>
    <?php else: ?>
        <p>
            Marcá las materias en las que este profesor puede publicar material
            (ciclo lectivo <?= e((string) $ciclo['anio_lectivo']) ?>).
        </p>
        <p class="ayuda">
            Si le quitás una materia, los materiales que ya subió siguen publicados,
            pero él deja de poder modificarlos.
        </p>

        <form method="post" action="">
            <?= csrf_campo() ?>
            <input type="hidden" name="profesor_id" value="<?= e((string) $profesor['id']) ?>">

            <?php foreach ($grupos as $grupo): ?>
                <?php
                $totalGrupo = count($grupo['items']);
                $marcadasGrupo = 0;
                foreach ($grupo['items'] as $item) {
                    if (isset($marcadas[(int) $item['id']])) {
                        $marcadasGrupo++;
                    }
                }
                ?>
                <details class="grupo" <?= $marcadasGrupo > 0 ? 'open' : '' ?>>
                    <summary>
                        <?= e($grupo['nombre']) ?>
                        <span class="grupo__cuenta"><?= e((string) $marcadasGrupo) ?> de <?= e((string) $totalGrupo) ?></span>
                    </summary>
                    <div class="grupo__lista">
                        <?php foreach ($grupo['items'] as $item): ?>
                            <label class="casilla">
                                <input type="checkbox" name="md[]" value="<?= e((string) $item['id']) ?>"
                                    <?= isset($marcadas[(int) $item['id']]) ? 'checked' : '' ?>>
                                <?= e($item['materia']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endforeach; ?>

            <div class="acciones-formulario">
                <button class="boton boton--azul" type="submit">Guardar asignaciones</button>
                <a class="boton boton--claro" href="<?= e(url('admin/asignaciones.php')) ?>">Volver</a>
            </div>
        </form>
    <?php endif; ?>

    <?php require __DIR__ . '/../../app/views/pie.php'; ?>
    <?php
    exit;
}

// ---------------------------------------------------------------------
// Pantalla principal: lista de profesores activos
// ---------------------------------------------------------------------
$profesores = [];

if ($ciclo !== null) {
    $consulta = $pdo->prepare(
        "SELECT u.id, u.nombre, u.apellido, u.email,
                (SELECT COUNT(*)
                   FROM asignaciones_profesor ap
                   JOIN materias_division md ON md.id = ap.materia_division_id
                  WHERE ap.usuario_id = u.id AND md.ciclo_id = ?) AS total
         FROM usuarios u
         JOIN roles r ON r.id = u.rol_id
         WHERE r.nombre = 'profesor' AND u.estado = 'activo'
         ORDER BY u.apellido, u.nombre"
    );
    $consulta->execute([$ciclo['id']]);
    $profesores = $consulta->fetchAll();
}

require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Asignaciones', null],
]);
?>

<h1 class="titulo-pagina">Asignaciones</h1>
<p class="subtitulo">Definí en qué materias y divisiones puede publicar material cada profesor.</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<?php if ($ciclo === null): ?>
    <div class="estado-vacio">No hay un ciclo lectivo activo.</div>
<?php elseif (count($profesores) === 0): ?>
    <div class="estado-vacio">
        Todavía no hay profesores activos. Aprobá solicitudes desde la sección Usuarios.
    </div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Profesores">
        <?php foreach ($profesores as $fila): ?>
            <article class="documento">
                <div class="documento__info">
                    <h2 class="documento__titulo"><?= e($fila['nombre'] . ' ' . $fila['apellido']) ?></h2>
                    <p class="documento__datos">
                        <?= e($fila['email']) ?> &middot;
                        <?php $n = (int) $fila['total']; ?>
                        <?= $n === 1 ? '1 materia asignada' : $n . ' materias asignadas' ?>
                    </p>
                </div>
                <div class="documento__acciones">
                    <a class="boton boton--azul" href="<?= e(url('admin/asignaciones.php?profesor=' . $fila['id'])) ?>">Gestionar</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
