<?php
/**
 * Archivo: app/includes/archivos.php
 * Validación y guardado seguro de los PDF subidos.
 * Regla de oro: nunca se confía en lo que dice el navegador sobre el archivo
 * (nombre, tipo, tamaño). Todo se vuelve a comprobar en el servidor.
 */
declare(strict_types=1);

/**
 * Revisa un archivo recibido en $_FILES.
 * Devuelve null si es un PDF válido, o un texto explicando el problema.
 */
function error_pdf_subido(?array $archivo): ?string
{
    if ($archivo === null || !isset($archivo['error']) || is_array($archivo['error'])) {
        return 'Elegí un archivo PDF.';
    }

    $limiteMb = (string) (TAMANO_MAX_PDF / 1048576);

    // 1) ¿PHP recibió bien el archivo?
    switch ($archivo['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return 'Elegí un archivo PDF.';
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return "El archivo supera el tamaño máximo permitido ($limiteMb MB).";
        case UPLOAD_ERR_PARTIAL:
            return 'El archivo se subió incompleto. Intentá de nuevo.';
        default:
            return 'No se pudo subir el archivo (código ' . (int) $archivo['error'] . ').';
    }

    // 2) ¿Es realmente un archivo subido por formulario (y no una ruta inventada)?
    $temporal = $archivo['tmp_name'] ?? '';
    if (!is_string($temporal) || !is_uploaded_file($temporal)) {
        return 'El archivo no es válido.';
    }

    // 3) Tamaño real medido por el servidor
    $tamano = filesize($temporal);
    if ($tamano === false || $tamano === 0) {
        return 'El archivo está vacío.';
    }
    if ($tamano > TAMANO_MAX_PDF) {
        return "El archivo supera el tamaño máximo permitido ($limiteMb MB).";
    }

    // 4) Extensión del nombre original
    $nombre = (string) ($archivo['name'] ?? '');
    if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'pdf') {
        return 'El archivo debe tener extensión .pdf.';
    }

    // 5) Tipo REAL del contenido (no lo que dice el nombre)
    if (!class_exists('finfo')) {
        return 'El servidor no puede verificar el tipo de archivo (falta la extensión fileinfo).';
    }
    $detector = new finfo(FILEINFO_MIME_TYPE);
    if ($detector->file($temporal) !== 'application/pdf') {
        return 'El archivo no es un PDF válido.';
    }

    // 6) Firma: todo PDF verdadero empieza con "%PDF-"
    $gestor = fopen($temporal, 'rb');
    $cabecera = $gestor !== false ? fread($gestor, 5) : false;
    if ($gestor !== false) {
        fclose($gestor);
    }
    if ($cabecera !== '%PDF-') {
        return 'El archivo no es un PDF válido.';
    }

    // 7) Sin elementos activos (JavaScript o ejecución de programas)
    if (pdf_tiene_contenido_activo($temporal)) {
        return 'El PDF contiene elementos activos (JavaScript o ejecución de programas) y no se acepta. '
             . 'Volvé a exportarlo como PDF estándar.';
    }

    return null;
}

/**
 * Busca en el archivo las marcas de PDF con elementos activos (/JavaScript, /JS, /Launch).
 * Es una defensa extra: no detecta todo (los PDF pueden comprimir su contenido), pero
 * frena los casos más comunes. Se lee por bloques para no cargar el archivo entero en memoria.
 */
function pdf_tiene_contenido_activo(string $ruta): bool
{
    $gestor = fopen($ruta, 'rb');
    if ($gestor === false) {
        return false;
    }

    $resto = '';
    while (!feof($gestor)) {
        $bloque = fread($gestor, 1048576);
        if ($bloque === false) {
            break;
        }

        $texto = $resto . $bloque;
        if (preg_match('#/(JavaScript|JS|Launch)(?![A-Za-z0-9])#', $texto) === 1) {
            fclose($gestor);
            return true;
        }
        $resto = substr($texto, -16);   // por si la marca quedó cortada entre dos bloques
    }

    fclose($gestor);
    return false;
}

/**
 * Limpia el nombre original para guardarlo como dato (solo se usa para mostrar).
 */
function nombre_original_seguro(string $nombre): string
{
    $nombre = basename(str_replace('\\', '/', $nombre));
    $nombre = preg_replace('/[^\p{L}\p{N} ._()\-]/u', '_', $nombre) ?? '';
    $nombre = mb_substr($nombre, 0, 200);

    return $nombre === '' ? 'documento.pdf' : $nombre;
}

/**
 * Mueve el archivo subido a storage/documentos/ con un nombre aleatorio.
 * Devuelve el nombre guardado, o null si falló.
 * El nombre elegido por el usuario NUNCA se usa para guardar: así no hay
 * nombres peligrosos ni dos archivos que se pisen.
 */
function guardar_pdf_subido(string $temporal): ?string
{
    $nombreGuardado = bin2hex(random_bytes(16)) . '.pdf';

    // Modo "db" (Vercel): el PDF se guarda dentro de la base de datos.
    if (ALMACEN === 'db') {
        $contenido = file_get_contents($temporal);
        if ($contenido === false || $contenido === '') {
            return null;
        }
        $c = conectar()->prepare(
            'INSERT INTO archivos_pdf (nombre_archivo, contenido, reemplazado) VALUES (?, ?, 0)'
        );
        $c->bindValue(1, $nombreGuardado);
        $c->bindValue(2, $contenido, PDO::PARAM_LOB);

        return $c->execute() ? $nombreGuardado : null;
    }

    // Modo "disco" (XAMPP): carpeta storage/documentos.
    $carpeta = RUTA_DOCUMENTOS;

    if (!is_dir($carpeta) || !is_writable($carpeta)) {
        error_log('La carpeta de documentos no existe o no se puede escribir: ' . $carpeta);
        return null;
    }

    if (!move_uploaded_file($temporal, $carpeta . '/' . $nombreGuardado)) {
        return null;
    }

    return $nombreGuardado;
}

/**
 * Quita un PDF recién guardado cuando después falló el registro en la base
 * (para no dejar archivos huérfanos).
 */
function descartar_pdf_guardado(string $nombreGuardado): void
{
    $nombreGuardado = basename($nombreGuardado);

    if (ALMACEN === 'db') {
        conectar()->prepare('DELETE FROM archivos_pdf WHERE nombre_archivo = ?')->execute([$nombreGuardado]);
        return;
    }

    @unlink(RUTA_DOCUMENTOS . '/' . $nombreGuardado);
}

/**
 * Cuando un material se reemplaza, el archivo anterior NO se borra:
 * se mueve a storage/backups/reemplazados/. Así se cumple la política de
 * no eliminar nada sin una copia de seguridad.
 */
function archivar_pdf_reemplazado(string $nombreGuardado): bool
{
    $nombreGuardado = basename($nombreGuardado);

    // En modo "db" el PDF viejo sigue en la tabla, marcado como reemplazado.
    if (ALMACEN === 'db') {
        $c = conectar()->prepare('UPDATE archivos_pdf SET reemplazado = 1 WHERE nombre_archivo = ?');
        $c->execute([$nombreGuardado]);

        return $c->rowCount() === 1;
    }

    $origen  = RUTA_DOCUMENTOS . '/' . $nombreGuardado;
    $carpeta = RUTA_RAIZ . '/storage/backups/reemplazados';

    if (!is_file($origen)) {
        return false;
    }
    if (!is_dir($carpeta) && !mkdir($carpeta, 0775, true) && !is_dir($carpeta)) {
        return false;
    }

    return rename($origen, $carpeta . '/' . $nombreGuardado);
}

/**
 * Busca un documento que los alumnos puedan ver: publicado, de una materia y
 * división activas, dentro del ciclo lectivo activo. Si no cumple, devuelve null.
 */
function buscar_documento_publico(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare(
        "SELECT doc.id, doc.titulo, doc.nombre_original, doc.nombre_archivo, doc.hash_sha256
         FROM documentos doc
         JOIN materias_division md ON md.id = doc.materia_division_id
         JOIN ciclos_lectivos c    ON c.id = md.ciclo_id
         JOIN materias m           ON m.id = md.materia_id
         JOIN divisiones d         ON d.id = md.division_id
         WHERE doc.id = ?
           AND doc.estado = 'publicado'
           AND c.estado = 'activo'
           AND m.activa = 1
           AND d.activa = 1"
    );
    $consulta->execute([$id]);
    $documento = $consulta->fetch();

    return $documento === false ? null : $documento;
}

/**
 * Entrega el PDF al navegador, ya sea para verlo en pantalla o para descargarlo.
 * El archivo se lee de storage/ (fuera de la zona pública) solo después de que
 * la página que llama comprobó los permisos.
 */
function enviar_pdf(array $documento, bool $descargar): never
{
    // El nombre sale de la base de datos, nunca de la dirección escrita por el visitante.
    $nombreGuardado = basename((string) $documento['nombre_archivo']);
    $rutaArchivo    = null;
    $contenido      = null;

    if (ALMACEN === 'db') {
        $c = conectar()->prepare('SELECT contenido FROM archivos_pdf WHERE nombre_archivo = ? AND reemplazado = 0');
        $c->execute([$nombreGuardado]);
        $contenido = $c->fetchColumn();
        if (is_resource($contenido)) {
            $contenido = stream_get_contents($contenido);
        }
        if (!is_string($contenido) || $contenido === '') {
            error_log('Archivo de documento no encontrado en la base: ' . $nombreGuardado);
            no_encontrado('El archivo de este material no está disponible. Avisá a la administración.');
        }
    } else {
        $rutaBase    = realpath(RUTA_DOCUMENTOS);
        $rutaArchivo = realpath(RUTA_DOCUMENTOS . '/' . $nombreGuardado);

        if ($rutaBase === false
            || $rutaArchivo === false
            || !str_starts_with($rutaArchivo, $rutaBase . DIRECTORY_SEPARATOR)
            || !is_file($rutaArchivo)) {
            error_log('Archivo de documento no encontrado en el disco: ' . $nombreGuardado);
            no_encontrado('El archivo de este material no está disponible. Avisá a la administración.');
        }
    }

    // Nombre con el que se ve o se guarda el archivo
    $nombreAmigable = (string) $documento['nombre_original'];
    if (strtolower(pathinfo($nombreAmigable, PATHINFO_EXTENSION)) !== 'pdf') {
        $nombreAmigable .= '.pdf';
    }
    $nombreAscii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nombreAmigable) ?? 'documento.pdf';

    $etiqueta = '"' . $documento['hash_sha256'] . '"';

    // Se descarta cualquier salida previa para que el PDF llegue limpio.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('ETag: ' . $etiqueta);
    header('Cache-Control: private, no-cache');   // el navegador consulta si cambió antes de reusar

    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etiqueta) {
        http_response_code(304);
        exit;
    }

    header('Content-Type: application/pdf');
    header('X-Content-Type-Options: nosniff');
    header(
        'Content-Disposition: ' . ($descargar ? 'attachment' : 'inline')
        . '; filename="' . $nombreAscii . '"'
        . "; filename*=UTF-8''" . rawurlencode($nombreAmigable)
    );

    if ($contenido !== null) {
        header('Content-Length: ' . (string) strlen($contenido));
        echo $contenido;
    } else {
        header('Content-Length: ' . (string) filesize((string) $rutaArchivo));
        readfile((string) $rutaArchivo);
    }
    exit;
}
