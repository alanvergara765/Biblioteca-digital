<?php
/**
 * Archivo: public/profesor/editar.php
 * Permite al profesor cambiar el título y la descripción de un material
 * que subió él, y opcionalmente reemplazar el archivo PDF.
 * Ejemplo de uso: profesor/editar.php?id=15
 */
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/includes/funciones.php';
require_once __DIR__ . '/../../app/includes/sesion.php';
require_once __DIR__ . '/../../app/includes/validacion.php';
require_once __DIR__ . '/../../app/includes/autenticacion.php';
require_once __DIR__ . '/../../app/includes/permisos.php';
require_once __DIR__ . '/../../app/includes/archivos.php';

$usuario = requerir_rol('profesor');

$id = id_desde_get();
if ($id === null) {
    no_encontrado();
}

$pdo = conectar();

// Permiso: el material tiene que ser del profesor y estar en una materia asignada.
$doc = documento_editable($pdo, (int) $usuario['id'], $id);
if ($doc === null) {
    prohibido('No podés modificar este material.');
}

$volver      = url('profesor/materia.php?id=' . $doc['materia_division_id']);
$errores     = [];
$tituloDoc   = (string) $doc['titulo'];
$descripcion = (string) ($doc['descripcion'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errores[] = 'El archivo supera el tamaño máximo que acepta el servidor.';
    } else {
        csrf_exigir();

        $tituloDoc   = post_texto('titulo');
        $descripcion = post_texto('descripcion');

        $largoTitulo = mb_strlen($tituloDoc);
        if ($largoTitulo < 3 || $largoTitulo > 150) {
            $errores[] = 'El título es obligatorio (entre 3 y 150 caracteres).';
        }
        if (mb_strlen($descripcion) > 1000) {
            $errores[] = 'La descripción no puede superar los 1000 caracteres.';
        }

        // ¿Eligió un archivo nuevo? (si no eligió ninguno, se conserva el actual)
        $archivo   = isset($_FILES['archivo']) && is_array($_FILES['archivo']) ? $_FILES['archivo'] : null;
        $reemplaza = $archivo !== null && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($reemplaza) {
            $errorArchivo = error_pdf_subido($archivo);
            if ($errorArchivo !== null) {
                $errores[] = $errorArchivo;
            }
        }

        if (count($errores) === 0) {
            $descripcionBd = $descripcion === '' ? null : $descripcion;

            if (!$reemplaza) {
                // Solo cambian los textos
                $consulta = $pdo->prepare(
                    'UPDATE documentos SET titulo = ?, descripcion = ? WHERE id = ? AND subido_por = ?'
                );
                $consulta->execute([$tituloDoc, $descripcionBd, $id, $usuario['id']]);

                flash('exito', 'Material actualizado correctamente.');
                header('Location: ' . $volver);
                exit;
            }

            // Se reemplaza el archivo
            $temporal = $archivo['tmp_name'];
            $huella   = hash_file('sha256', $temporal);
            $tamano   = (int) filesize($temporal);

            $consulta = $pdo->prepare(
                "SELECT id FROM documentos
                 WHERE materia_division_id = ? AND hash_sha256 = ? AND estado <> 'eliminado' AND id <> ?
                 LIMIT 1"
            );
            $consulta->execute([$doc['materia_division_id'], $huella, $id]);

            if ($consulta->fetch() !== false) {
                $errores[] = 'Ya existe en esta materia otro material con exactamente el mismo archivo.';
            } else {
                $nuevoNombre = guardar_pdf_subido($temporal);

                if ($nuevoNombre === null) {
                    $errores[] = 'No se pudo guardar el archivo en el servidor. Avisá a la administración.';
                } else {
                    try {
                        $consulta = $pdo->prepare(
                            'UPDATE documentos
                             SET titulo = ?, descripcion = ?, nombre_original = ?,
                                 nombre_archivo = ?, tamano_bytes = ?, hash_sha256 = ?
                             WHERE id = ? AND subido_por = ?'
                        );
                        $consulta->execute([
                            $tituloDoc,
                            $descripcionBd,
                            nombre_original_seguro((string) $archivo['name']),
                            $nuevoNombre,
                            $tamano,
                            $huella,
                            $id,
                            $usuario['id'],
                        ]);
                    } catch (Throwable $excepcion) {
                        descartar_pdf_guardado($nuevoNombre);
                        throw $excepcion;
                    }

                    // Recién ahora, con todo guardado, el archivo viejo pasa a la carpeta de respaldo.
                    if (!archivar_pdf_reemplazado((string) $doc['nombre_archivo'])) {
                        error_log('No se pudo archivar el PDF reemplazado: ' . $doc['nombre_archivo']);
                    }

                    flash('exito', 'Material actualizado y archivo reemplazado correctamente.');
                    header('Location: ' . $volver);
                    exit;
                }
            }
        }
    }
}

$nombreDivision = $doc['numero'] . '° ' . $doc['division'];

$titulo = 'Editar material';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Mi panel', url('profesor/index.php')],
    [$doc['materia'] . ' · ' . $nombreDivision, $volver],
    ['Editar material', null],
]);
?>

<h1 class="titulo-pagina">Editar material</h1>
<p class="subtitulo"><?= e($doc['materia']) ?> &middot; <?= e($nombreDivision) ?> &middot; Ciclo lectivo <?= e((string) $doc['anio_lectivo']) ?></p>

<?php if (count($errores) > 0): ?>
    <div class="aviso aviso--error" role="alert">
        <strong>No se pudieron guardar los cambios:</strong>
        <ul class="lista-errores">
            <?php foreach ($errores as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form class="formulario" method="post" action="" enctype="multipart/form-data" novalidate>
    <?= csrf_campo() ?>

    <div class="campo">
        <label for="titulo">Título</label>
        <input type="text" id="titulo" name="titulo" maxlength="150" required value="<?= e($tituloDoc) ?>">
    </div>

    <div class="campo">
        <label for="descripcion">Descripción (opcional)</label>
        <textarea id="descripcion" name="descripcion" rows="4" maxlength="1000"><?= e($descripcion) ?></textarea>
    </div>

    <div class="campo">
        <label for="archivo">Reemplazar archivo (opcional)</label>
        <input type="file" id="archivo" name="archivo" accept="application/pdf,.pdf">
        <p class="ayuda">
            Archivo actual: <?= e((string) $doc['nombre_original']) ?>
            (<?= e(formato_tamano((int) $doc['tamano_bytes'])) ?>).
            Si no elegís ninguno, se conserva. El archivo anterior queda guardado como respaldo.
        </p>
    </div>

    <button class="boton boton--azul" type="submit">Guardar cambios</button>
</form>

<p class="enlace-secundario"><a href="<?= e($volver) ?>">Cancelar y volver</a></p>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
