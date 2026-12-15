<?php
/**
 * Archivo: public/admin/ciclos.php
 * Ciclos lectivos: crear uno nuevo, cerrar, reabrir, archivar y hacer copias de seguridad.
 * Nunca se borra nada: los documentos de un ciclo cerrado se conservan.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';
require_once __DIR__ . '/../../app/includes/respaldos.php';
require_once __DIR__ . '/../../app/includes/historico.php';

$usuario = requerir_rol('administrador');

$pdo = conectar();

/** Dibuja un botón que envía una acción sobre un ciclo. */
function boton_ciclo(string $accion, string $texto, string $clase, int $cicloId, ?string $confirmar = null): string
{
    $atributo = $confirmar !== null ? ' data-confirmar="' . e($confirmar) . '"' : '';

    return '<form method="post" action=""' . $atributo . '>'
         . csrf_campo()
         . '<input type="hidden" name="accion" value="' . e($accion) . '">'
         . '<input type="hidden" name="id" value="' . e((string) $cicloId) . '">'
         . '<button class="boton ' . e($clase) . '" type="submit">' . e($texto) . '</button>'
         . '</form>';
}

/** Busca un ciclo por id. */
function buscar_ciclo(PDO $pdo, ?int $id): ?array
{
    if ($id === null || $id < 1) {
        return null;
    }
    $consulta = $pdo->prepare('SELECT id, anio_lectivo, estado FROM ciclos_lectivos WHERE id = ?');
    $consulta->execute([$id]);
    $fila = $consulta->fetch();

    return $fila === false ? null : $fila;
}

function hay_ciclo_activo(PDO $pdo): bool
{
    return (int) $pdo->query("SELECT COUNT(*) FROM ciclos_lectivos WHERE estado = 'activo'")->fetchColumn() > 0;
}

// ---------------------------------------------------------------------
// Acciones (POST con sello CSRF)
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_exigir();

    $accion = post_texto('accion');
    $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $id     = ($id === false) ? null : $id;

    try {
        if ($accion === 'politica') {
            // ---- Política de consulta del archivo histórico ----
            $elegida = post_texto('politica');

            if (!isset(POLITICAS_HISTORICO[$elegida])) {
                flash('error', 'La política elegida no es válida.');
            } else {
                try {
                    $consulta = $pdo->prepare(
                        "INSERT INTO configuracion (clave, valor) VALUES ('politica_historico', ?)
                         ON DUPLICATE KEY UPDATE valor = ?"
                    );
                    $consulta->execute([$elegida, $elegida]);
                    flash('exito', 'Política del archivo histórico guardada.');
                } catch (PDOException $excepcion) {
                    if ($excepcion->getCode() === '42S02') {
                        flash('error', 'Falta crear la tabla de configuración: ejecutá database/etapa10_configuracion.sql en phpMyAdmin.');
                    } else {
                        throw $excepcion;
                    }
                }
            }
        } elseif ($accion === 'nuevo') {
            // ---- Crear un ciclo nuevo ----
            $anio = filter_input(INPUT_POST, 'anio_lectivo', FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
            $origenId = filter_input(INPUT_POST, 'origen_id', FILTER_VALIDATE_INT);
            $origen   = ($origenId !== false && $origenId !== null && $origenId > 0) ? buscar_ciclo($pdo, $origenId) : null;
            $copiarAsignaciones = post_texto('copiar_asignaciones') === '1';

            if ($anio === false || $anio === null) {
                flash('error', 'Escribí un año lectivo válido (entre 2000 y 2100).');
            } elseif (hay_ciclo_activo($pdo)) {
                flash('error', 'Ya hay un ciclo activo. Cerralo antes de iniciar uno nuevo.');
            } elseif (($origenId !== false && $origenId !== null && $origenId > 0) && $origen === null) {
                flash('error', 'El ciclo de origen no existe.');
            } else {
                $pdo->beginTransaction();
                try {
                    $consulta = $pdo->prepare("INSERT INTO ciclos_lectivos (anio_lectivo, estado, fecha_inicio) VALUES (?, 'activo', CURDATE())");
                    $consulta->execute([$anio]);
                    $nuevoId = (int) $pdo->lastInsertId();

                    $materiasCopiadas = 0;
                    $asignacionesCopiadas = 0;

                    if ($origen !== null) {
                        // Solo se copian divisiones y materias que estén activas.
                        $consulta = $pdo->prepare(
                            'INSERT INTO materias_division (ciclo_id, division_id, materia_id)
                             SELECT ?, md.division_id, md.materia_id
                             FROM materias_division md
                             JOIN materias m   ON m.id = md.materia_id AND m.activa = 1
                             JOIN divisiones d ON d.id = md.division_id AND d.activa = 1
                             WHERE md.ciclo_id = ?'
                        );
                        $consulta->execute([$nuevoId, $origen['id']]);
                        $materiasCopiadas = $consulta->rowCount();

                        if ($copiarAsignaciones) {
                            // Solo profesores con cuenta activa. Los documentos NUNCA se copian.
                            $consulta = $pdo->prepare(
                                "INSERT INTO asignaciones_profesor (usuario_id, materia_division_id)
                                 SELECT ap.usuario_id, nuevo.id
                                 FROM asignaciones_profesor ap
                                 JOIN materias_division viejo ON viejo.id = ap.materia_division_id
                                 JOIN materias_division nuevo ON nuevo.ciclo_id = ?
                                                             AND nuevo.division_id = viejo.division_id
                                                             AND nuevo.materia_id = viejo.materia_id
                                 JOIN usuarios u ON u.id = ap.usuario_id AND u.estado = 'activo'
                                 WHERE viejo.ciclo_id = ?"
                            );
                            $consulta->execute([$nuevoId, $origen['id']]);
                            $asignacionesCopiadas = $consulta->rowCount();
                        }
                    }

                    $pdo->commit();
                } catch (Throwable $excepcion) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $excepcion;
                }

                $mensaje = "Ciclo lectivo $anio iniciado.";
                if ($origen !== null) {
                    $mensaje .= " Se copiaron $materiasCopiadas materia(s) por división";
                    $mensaje .= $copiarAsignaciones ? " y $asignacionesCopiadas asignación(es) de profesores." : '.';
                } else {
                    $mensaje .= ' Armá el plan de materias desde la sección Plan de materias.';
                }
                flash('exito', $mensaje);
            }
        } else {
            // ---- Acciones sobre un ciclo existente ----
            $ciclo = buscar_ciclo($pdo, $id);

            if ($ciclo === null) {
                flash('error', 'El ciclo lectivo no existe.');
            } elseif ($accion === 'cerrar') {
                $consulta = $pdo->prepare("UPDATE ciclos_lectivos SET estado = 'cerrado', fecha_cierre = CURDATE() WHERE id = ? AND estado = 'activo'");
                $consulta->execute([$ciclo['id']]);
                flash($consulta->rowCount() === 1 ? 'exito' : 'error',
                    $consulta->rowCount() === 1
                        ? 'Ciclo ' . $ciclo['anio_lectivo'] . ' cerrado. Sus materiales se conservan.'
                        : 'Ese ciclo no estaba activo.');
            } elseif ($accion === 'reabrir') {
                if (hay_ciclo_activo($pdo)) {
                    flash('error', 'Ya hay un ciclo activo. Solo puede haber uno.');
                } else {
                    $consulta = $pdo->prepare("UPDATE ciclos_lectivos SET estado = 'activo', fecha_cierre = NULL WHERE id = ? AND estado = 'cerrado'");
                    $consulta->execute([$ciclo['id']]);
                    flash($consulta->rowCount() === 1 ? 'exito' : 'error',
                        $consulta->rowCount() === 1
                            ? 'Ciclo ' . $ciclo['anio_lectivo'] . ' reabierto.'
                            : 'Solo se pueden reabrir ciclos cerrados (no archivados).');
                }
            } elseif ($accion === 'respaldar') {
                $resultado = crear_respaldo_ciclo($pdo, (int) $ciclo['id']);
                flash($resultado['ok'] ? 'exito' : 'error', $resultado['mensaje']);
            } elseif ($accion === 'archivar') {
                if ($ciclo['estado'] !== 'cerrado') {
                    flash('error', 'Solo se puede archivar un ciclo que esté cerrado.');
                } else {
                    // Primero la copia de seguridad: si falla, NO se archiva.
                    $resultado = crear_respaldo_ciclo($pdo, (int) $ciclo['id']);
                    if (!$resultado['ok']) {
                        flash('error', 'No se archivó el ciclo porque falló la copia de seguridad. ' . $resultado['mensaje']);
                    } else {
                        $consulta = $pdo->prepare("UPDATE ciclos_lectivos SET estado = 'archivado' WHERE id = ? AND estado = 'cerrado'");
                        $consulta->execute([$ciclo['id']]);
                        flash('exito', 'Ciclo ' . $ciclo['anio_lectivo'] . ' archivado. ' . $resultado['mensaje']);
                    }
                }
            } else {
                flash('error', 'La acción solicitada no es válida.');
            }
        }
    } catch (PDOException $excepcion) {
        if ($excepcion->getCode() === '23000') {
            flash('error', 'Ya existe un ciclo lectivo con ese año.');
        } else {
            throw $excepcion;
        }
    }

    header('Location: ' . url('admin/ciclos.php'));
    exit;
}

// ---------------------------------------------------------------------
// Pantalla
// ---------------------------------------------------------------------
$ciclos = $pdo->query(
    "SELECT c.id, c.anio_lectivo, c.estado, c.fecha_inicio, c.fecha_cierre,
            (SELECT COUNT(*) FROM materias_division md WHERE md.ciclo_id = c.id) AS materias,
            (SELECT COUNT(*) FROM documentos doc
               JOIN materias_division md ON md.id = doc.materia_division_id
              WHERE md.ciclo_id = c.id AND doc.estado <> 'eliminado') AS documentos
     FROM ciclos_lectivos c
     ORDER BY c.anio_lectivo DESC"
)->fetchAll();

$hayActivo = false;
$proximoAnio = (int) date('Y');
foreach ($ciclos as $fila) {
    if ($fila['estado'] === 'activo') {
        $hayActivo = true;
    }
    $proximoAnio = max($proximoAnio, (int) $fila['anio_lectivo'] + 1);
}

$respaldos = listar_respaldos();
$politicaActual = politica_historico($pdo);

$titulo = 'Ciclos lectivos';
$seccionAdmin = 'ciclos';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Administración', url('admin/index.php')],
    ['Ciclos lectivos', null],
]);
?>

<h1 class="titulo-pagina">Ciclos lectivos</h1>
<p class="subtitulo">Cerrá un año lectivo, iniciá el siguiente y conservá todo el historial. Nada se borra.</p>

<?php require __DIR__ . '/../../app/views/menu_admin.php'; ?>

<?php if (!$hayActivo): ?>
    <h2>Iniciar un ciclo nuevo</h2>
    <form class="formulario" method="post" action="">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="nuevo">

        <div class="campo">
            <label for="anio_lectivo">Año lectivo</label>
            <input type="number" id="anio_lectivo" name="anio_lectivo" min="2000" max="2100" required
                   value="<?= e((string) $proximoAnio) ?>">
        </div>

        <div class="campo">
            <label for="origen_id">Copiar el plan de materias desde</label>
            <select id="origen_id" name="origen_id">
                <option value="">No copiar (armar el plan desde cero)</option>
                <?php foreach ($ciclos as $fila): ?>
                    <option value="<?= e((string) $fila['id']) ?>">Ciclo <?= e((string) $fila['anio_lectivo']) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="ayuda">Solo se copian las divisiones y materias que estén activas. Los documentos nunca se copian.</p>
        </div>

        <label class="casilla">
            <input type="checkbox" name="copiar_asignaciones" value="1">
            Copiar también las asignaciones de profesores (solo cuentas activas)
        </label>

        <div class="acciones-formulario">
            <button class="boton boton--azul" type="submit">Iniciar ciclo</button>
        </div>
    </form>
<?php else: ?>
    <div class="aviso aviso--exito">
        Para iniciar un ciclo nuevo, primero hay que cerrar el que está activo.
    </div>
<?php endif; ?>

<h2>Ciclos</h2>
<?php if (count($ciclos) === 0): ?>
    <div class="estado-vacio">Todavía no hay ciclos lectivos.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Ciclos lectivos">
        <?php foreach ($ciclos as $fila): ?>
            <?php
            $claseEstado = match ($fila['estado']) {
                'activo'    => 'etiqueta--ok',
                'archivado' => '',
                default     => 'etiqueta--propio',
            };
            ?>
            <article class="documento">
                <div class="documento__info">
                    <h3 class="documento__titulo">
                        Ciclo <?= e((string) $fila['anio_lectivo']) ?>
                        <span class="etiqueta <?= $claseEstado ?>"><?= e(ucfirst($fila['estado'])) ?></span>
                    </h3>
                    <p class="documento__datos">
                        <?= e((string) $fila['materias']) ?> materia(s) en divisiones
                        &middot; <?= e((string) $fila['documentos']) ?> documento(s)
                        <?php if ($fila['fecha_inicio'] !== null): ?>&middot; Inicio: <?= e(formato_fecha($fila['fecha_inicio'])) ?><?php endif; ?>
                        <?php if ($fila['fecha_cierre'] !== null): ?>&middot; Cierre: <?= e(formato_fecha($fila['fecha_cierre'])) ?><?php endif; ?>
                    </p>
                </div>

                <div class="documento__acciones">
                    <?php if ($fila['estado'] === 'activo'): ?>
                        <?= boton_ciclo('cerrar', 'Cerrar ciclo', 'boton--peligro', (int) $fila['id'],
                            '¿Cerrar este ciclo? Los alumnos dejarán de ver sus materiales en el sitio principal y los profesores no podrán publicar, hasta que inicies un ciclo nuevo o lo reabras.') ?>
                    <?php elseif ($fila['estado'] === 'cerrado'): ?>
                        <?php if (!$hayActivo): ?>
                            <?= boton_ciclo('reabrir', 'Reabrir', 'boton--claro', (int) $fila['id']) ?>
                        <?php endif; ?>
                        <?= boton_ciclo('archivar', 'Archivar', 'boton--azul', (int) $fila['id'],
                            'Se creará una copia de seguridad y el ciclo pasará a estado archivado. Los documentos se conservan. ¿Continuar?') ?>
                    <?php endif; ?>
                    <?= boton_ciclo('respaldar', 'Copia de seguridad', 'boton--claro', (int) $fila['id']) ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<h2>Consulta de ciclos anteriores</h2>
<form class="formulario" method="post" action="">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="politica">
    <p>Elegí quién puede consultar los materiales de los ciclos cerrados o archivados. Esta decisión corresponde a la escuela.</p>

    <?php foreach (POLITICAS_HISTORICO as $clave => $descripcion): ?>
        <label class="casilla">
            <input type="radio" name="politica" value="<?= e($clave) ?>" <?= $clave === $politicaActual ? 'checked' : '' ?>>
            <?= e($descripcion) ?>
        </label>
    <?php endforeach; ?>

    <div class="acciones-formulario">
        <button class="boton boton--azul" type="submit">Guardar política</button>
    </div>
</form>

<h2>Copias de seguridad</h2>
<?php if (count($respaldos) === 0): ?>
    <div class="estado-vacio">Todavía no hay copias de seguridad.</div>
<?php else: ?>
    <section class="lista-documentos" aria-label="Copias de seguridad">
        <?php foreach ($respaldos as $respaldo): ?>
            <article class="documento">
                <div class="documento__info">
                    <h3 class="documento__titulo"><?= e($respaldo['nombre']) ?></h3>
                    <p class="documento__datos">
                        <?= e(date('d/m/Y H:i', $respaldo['fecha'])) ?>
                        &middot; <?= e(formato_tamano($respaldo['tamano'])) ?>
                    </p>
                </div>
                <div class="documento__acciones">
                    <a class="boton boton--claro" href="<?= e(url('admin/respaldo.php?archivo=' . rawurlencode($respaldo['nombre']))) ?>">Descargar</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<p class="ayuda">
    Cada copia es un archivo ZIP con los PDF del ciclo y un índice (indice.csv). Se guardan en
    <?= ALMACEN === 'db' ? 'la base de datos' : '<code>storage/backups</code>, fuera de la zona pública' ?>. Guardá también una copia en otro lugar
    (un pendrive o la nube de la escuela).
</p>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
