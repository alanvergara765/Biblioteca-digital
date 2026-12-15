<?php
/**
 * Archivo: public/profesor/subir.php
 * Formulario para que un profesor suba un PDF a una de sus materias.
 * Ejemplo de uso: profesor/subir.php?id=7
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

// Permiso: la materia tiene que estar asignada a este profesor.
if (!profesor_asignado($pdo, (int) $usuario['id'], $id)) {
    prohibido('No tenés permiso para publicar en esta materia.');
}

$consulta = $pdo->prepare(
    "SELECT md.id, m.nombre AS materia, a.numero, d.nombre AS division, c.anio_lectivo
     FROM materias_division md
     JOIN materias m        ON m.id = md.materia_id
     JOIN divisiones d      ON d.id = md.division_id
     JOIN anios a           ON a.id = d.anio_id
     JOIN ciclos_lectivos c ON c.id = md.ciclo_id
     WHERE md.id = ?"
);
$consulta->execute([$id]);
$materia = $consulta->fetch();

if ($materia === false) {
    no_encontrado('Esa materia no existe.');
}

$errores     = [];
$tituloDoc   = '';
$descripcion = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Si el envío superó el límite total del servidor, PHP descarta todo y llega vacío.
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

        $archivo = isset($_FILES['archivo']) && is_array($_FILES['archivo']) ? $_FILES['archivo'] : null;
        $errorArchivo = error_pdf_subido($archivo);
        if ($errorArchivo !== null) {
            $errores[] = $errorArchivo;
        }

        if (count($errores) === 0) {
            $temporal = $archivo['tmp_name'];
            $huella   = hash_file('sha256', $temporal);   // "huella digital" del archivo
            $tamano   = (int) filesize($temporal);

            // ¿Ya existe exactamente el mismo archivo en esta materia?
            $consulta = $pdo->prepare(
                "SELECT id FROM documentos
                 WHERE materia_division_id = ? AND hash_sha256 = ? AND estado <> 'eliminado'
                 LIMIT 1"
            );
            $consulta->execute([$id, $huella]);

            if ($consulta->fetch() !== false) {
                $errores[] = 'Ya existe en esta materia un material con exactamente el mismo archivo.';
            } else {
                $nombreGuardado = guardar_pdf_subido($temporal);

                if ($nombreGuardado === null) {
                    $errores[] = 'No se pudo guardar el archivo en el servidor. Avisá a la administración.';
                } else {
                    try {
                        $consulta = $pdo->prepare(
                            'INSERT INTO documentos
                               (materia_division_id, subido_por, titulo, descripcion,
                                nombre_original, nombre_archivo, tamano_bytes, hash_sha256)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $consulta->execute([
                            $id,
                            $usuario['id'],
                            $tituloDoc,
                            $descripcion === '' ? null : $descripcion,
                            nombre_original_seguro((string) $archivo['name']),
                            $nombreGuardado,
                            $tamano,
                            $huella,
                        ]);
                    } catch (Throwable $excepcion) {
                        // Si falló el registro, no se deja un archivo huérfano en el disco.
                        descartar_pdf_guardado($nombreGuardado);
                        throw $excepcion;
                    }

                    flash('exito', 'Material publicado correctamente.');
                    header('Location: ' . url('profesor/materia.php?id=' . $id));
                    exit;
                }
            }
        }
    }
}

$nombreDivision = $materia['numero'] . '° ' . $materia['division'];

$titulo = 'Subir material';
require __DIR__ . '/../../app/views/encabezado.php';

migas([
    ['Inicio', url('index.php')],
    ['Mi panel', url('profesor/index.php')],
    [$materia['materia'] . ' · ' . $nombreDivision, url('profesor/materia.php?id=' . $id)],
    ['Subir material', null],
]);
?>

<h1 class="titulo-pagina">Subir material</h1>
<p class="subtitulo"><?= e($materia['materia']) ?> &middot; <?= e($nombreDivision) ?> &middot; Ciclo lectivo <?= e((string) $materia['anio_lectivo']) ?></p>

<?php if (count($errores) > 0): ?>
    <div class="aviso aviso--error" role="alert">
        <strong>No se pudo publicar:</strong>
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
        <label for="archivo">Archivo PDF</label>
        <input type="file" id="archivo" name="archivo" accept="application/pdf,.pdf" required>
        <p class="ayuda">Solo archivos PDF, hasta <?= e((string) (TAMANO_MAX_PDF / 1048576)) ?> MB.</p>
    </div>

    <button class="boton boton--azul" type="submit">Publicar material</button>
</form>

<p class="enlace-secundario"><a href="<?= e(url('profesor/materia.php?id=' . $id)) ?>">Cancelar y volver</a></p>

<?php require __DIR__ . '/../../app/views/pie.php'; ?>
