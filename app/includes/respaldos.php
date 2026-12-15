<?php
/**
 * Archivo: app/includes/respaldos.php
 * Copias de seguridad de un ciclo lectivo: un archivo ZIP con todos los PDF
 * del ciclo y un índice (indice.csv) con los datos de cada documento.
 * Las copias se guardan en storage/backups/ (modo "disco") o en la tabla
 * respaldos de la base de datos (modo "db", usado en Vercel).
 */
declare(strict_types=1);

/** Carpeta donde se guardan las copias de seguridad. */
function carpeta_respaldos(): string
{
    return RUTA_RAIZ . '/storage/backups';
}

/**
 * Evita la "inyección de fórmulas": si una celda empieza con = + - @ un programa
 * como Excel podría ejecutarla como fórmula. Se le antepone un apóstrofe.
 */
function celda_csv_segura(?string $valor): string
{
    $valor = $valor ?? '';

    if ($valor !== '' && in_array($valor[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $valor;
    }

    return $valor;
}

/**
 * Crea la copia de seguridad de un ciclo.
 * Devuelve ['ok' => bool, 'mensaje' => texto, 'archivo' => nombre|null].
 */
function crear_respaldo_ciclo(PDO $pdo, int $cicloId): array
{
    $falla = static fn (string $mensaje): array => ['ok' => false, 'mensaje' => $mensaje, 'archivo' => null];

    if (!class_exists('ZipArchive')) {
        return $falla('El servidor no tiene habilitada la extensión zip de PHP.');
    }

    $consulta = $pdo->prepare('SELECT anio_lectivo FROM ciclos_lectivos WHERE id = ?');
    $consulta->execute([$cicloId]);
    $anio = $consulta->fetchColumn();
    if ($anio === false) {
        return $falla('El ciclo lectivo no existe.');
    }

    $enBase  = ALMACEN === 'db';
    $carpeta = $enBase ? sys_get_temp_dir() : carpeta_respaldos();   // en Vercel solo /tmp es escribible

    if (!$enBase) {
        if (!is_dir($carpeta) && !mkdir($carpeta, 0775, true) && !is_dir($carpeta)) {
            return $falla('No se pudo crear la carpeta de copias de seguridad.');
        }
        if (!is_writable($carpeta)) {
            return $falla('No se puede escribir en la carpeta de copias de seguridad.');
        }
    }

    @set_time_limit(300);   // un ciclo con muchos PDF puede tardar

    $consulta = $pdo->prepare(
        "SELECT doc.id, doc.estado, a.numero, d.nombre AS division, m.nombre AS materia,
                doc.titulo, doc.descripcion, CONCAT(u.nombre, ' ', u.apellido) AS autor,
                doc.fecha_publicacion, doc.nombre_original, doc.nombre_archivo,
                doc.tamano_bytes, doc.hash_sha256
         FROM documentos doc
         JOIN materias_division md ON md.id = doc.materia_division_id
         JOIN materias m           ON m.id = md.materia_id
         JOIN divisiones d         ON d.id = md.division_id
         JOIN anios a              ON a.id = d.anio_id
         JOIN usuarios u           ON u.id = doc.subido_por
         WHERE md.ciclo_id = ?
         ORDER BY a.numero, d.id, m.nombre, doc.id"
    );
    $consulta->execute([$cicloId]);
    $documentos = $consulta->fetchAll();

    $nombre = sprintf('ciclo-%d-%s.zip', (int) $anio, date('Ymd-His'));
    $ruta   = $carpeta . '/' . $nombre;

    $zip = new ZipArchive();
    if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return $falla('No se pudo crear el archivo de la copia de seguridad.');
    }

    $indice = fopen('php://temp', 'r+');
    fwrite($indice, "\xEF\xBB\xBF");   // marca UTF-8 para que Excel muestre bien las tildes
    fputcsv($indice, [
        'id', 'estado', 'anio', 'division', 'materia', 'titulo', 'descripcion', 'autor',
        'fecha_publicacion', 'nombre_original', 'archivo_en_zip', 'tamano_bytes', 'sha256', 'archivo_presente',
    ], ',', '"', '');

    $incluidos = 0;
    $faltantes = 0;

    foreach ($documentos as $doc) {
        $base = basename((string) $doc['nombre_archivo']);

        if ($enBase) {
            $c = $pdo->prepare('SELECT contenido FROM archivos_pdf WHERE nombre_archivo = ?');
            $c->execute([$base]);
            $bytes = $c->fetchColumn();
            if (is_resource($bytes)) {
                $bytes = stream_get_contents($bytes);
            }
            $presente = is_string($bytes) && $bytes !== '';
            if ($presente) {
                $zip->addFromString('documentos/' . $base, $bytes);
            }
        } else {
            $origen   = RUTA_DOCUMENTOS . '/' . $base;
            $presente = is_file($origen);
            if ($presente) {
                $zip->addFile($origen, 'documentos/' . $base);
            }
        }

        if ($presente) {
            $incluidos++;
        } else {
            $faltantes++;
        }

        fputcsv($indice, [
            $doc['id'],
            $doc['estado'],
            $doc['numero'],
            celda_csv_segura($doc['division']),
            celda_csv_segura($doc['materia']),
            celda_csv_segura($doc['titulo']),
            celda_csv_segura($doc['descripcion']),
            celda_csv_segura($doc['autor']),
            $doc['fecha_publicacion'],
            celda_csv_segura($doc['nombre_original']),
            $presente ? 'documentos/' . $base : '',
            $doc['tamano_bytes'],
            $doc['hash_sha256'],
            $presente ? 'si' : 'no',
        ], ',', '"', '');
    }

    rewind($indice);
    $contenidoIndice = (string) stream_get_contents($indice);
    fclose($indice);
    $zip->addFromString('indice.csv', $contenidoIndice);

    if (!$zip->close() || !is_file($ruta)) {
        @unlink($ruta);
        return $falla('No se pudo terminar de armar la copia de seguridad.');
    }

    if ($enBase) {
        $bytesZip = file_get_contents($ruta);
        @unlink($ruta);
        if ($bytesZip === false) {
            return $falla('No se pudo leer la copia de seguridad recién armada.');
        }
        $c = $pdo->prepare('INSERT INTO respaldos (nombre, ciclo_id, tamano, contenido, creado) VALUES (?, ?, ?, ?, ?)');
        $c->bindValue(1, $nombre);
        $c->bindValue(2, $cicloId, PDO::PARAM_INT);
        $c->bindValue(3, strlen($bytesZip), PDO::PARAM_INT);
        $c->bindValue(4, $bytesZip, PDO::PARAM_LOB);
        $c->bindValue(5, time(), PDO::PARAM_INT);
        $c->execute();
    }

    $mensaje = "Copia de seguridad creada: $nombre ($incluidos archivo(s) incluido(s)).";
    if ($faltantes > 0) {
        $mensaje .= " Atención: $faltantes documento(s) no tenían archivo en el servidor (figuran en el índice).";
    }

    return ['ok' => true, 'mensaje' => $mensaje, 'archivo' => $nombre];
}

/** Lista las copias de seguridad existentes (más recientes primero). */
function listar_respaldos(): array
{
    $lista = [];

    if (ALMACEN === 'db') {
        $filas = conectar()->query('SELECT nombre, tamano, creado FROM respaldos ORDER BY nombre DESC')->fetchAll();
        foreach ($filas as $f) {
            $lista[] = ['nombre' => $f['nombre'], 'tamano' => (int) $f['tamano'], 'fecha' => (int) $f['creado']];
        }

        return $lista;
    }

    $carpeta = carpeta_respaldos();

    if (!is_dir($carpeta)) {
        return $lista;
    }

    foreach (scandir($carpeta) ?: [] as $nombre) {
        if (preg_match('/^ciclo-\d{4}-\d{8}-\d{6}\.zip$/', $nombre) === 1) {
            $lista[] = [
                'nombre' => $nombre,
                'tamano' => (int) filesize($carpeta . '/' . $nombre),
                'fecha'  => (int) filemtime($carpeta . '/' . $nombre),
            ];
        }
    }

    usort($lista, static fn (array $a, array $b): int => strcmp($b['nombre'], $a['nombre']));

    return $lista;
}
