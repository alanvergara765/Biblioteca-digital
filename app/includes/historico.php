<?php
/**
 * Archivo: app/includes/historico.php
 * Política de consulta de los ciclos lectivos anteriores (archivo histórico).
 * La política la define la escuela y la elige el administrador en Ciclos lectivos.
 */
declare(strict_types=1);

/** Políticas posibles y su descripción. */
const POLITICAS_HISTORICO = [
    'publico'        => 'Público: cualquier persona puede consultar los ciclos anteriores, incluso sin iniciar sesión.',
    'docentes'       => 'Solo docentes: únicamente profesores y administradores con sesión iniciada.',
    'administracion' => 'Solo administración: únicamente los administradores (la opción más restrictiva).',
];

/** Lee la política vigente. Si no se puede leer, se usa la más restrictiva. */
function politica_historico(PDO $pdo): string
{
    try {
        $consulta = $pdo->query("SELECT valor FROM configuracion WHERE clave = 'politica_historico'");
        $valor = $consulta->fetchColumn();
    } catch (PDOException $excepcion) {
        return 'administracion';   // la tabla todavía no existe
    }

    return (is_string($valor) && isset(POLITICAS_HISTORICO[$valor])) ? $valor : 'administracion';
}

/** ¿Esta persona (o nadie, si es null) puede consultar el archivo histórico con esa política? */
function puede_ver_historico(string $politica, ?array $usuario): bool
{
    return match ($politica) {
        'publico'  => true,
        'docentes' => $usuario !== null && in_array($usuario['rol'], ['profesor', 'administrador'], true),
        default    => $usuario !== null && $usuario['rol'] === 'administrador',
    };
}

/** Devuelve el usuario con sesión iniciada (o null), abriendo la sesión solo si hace falta. */
function usuario_para_historico(): ?array
{
    if (isset($_COOKIE['BDE_SESION'])) {
        iniciar_sesion_segura();
    }

    return usuario_actual();
}

/**
 * Corta la ejecución si la persona no puede consultar el archivo histórico.
 * Si falta iniciar sesión, la manda al formulario de ingreso.
 */
function exigir_historico(PDO $pdo): void
{
    $usuario = usuario_para_historico();

    if (puede_ver_historico(politica_historico($pdo), $usuario)) {
        return;
    }

    if ($usuario === null) {
        iniciar_sesion_segura();
        flash('error', 'Iniciá sesión para consultar los ciclos anteriores.');
        header('Location: ' . url('login.php'));
        exit;
    }

    prohibido('Los ciclos anteriores no están disponibles para tu cuenta.');
}

/**
 * Busca un documento de un ciclo anterior (cerrado o archivado) que esté publicado.
 */
function buscar_documento_historico(PDO $pdo, int $id): ?array
{
    $consulta = $pdo->prepare(
        "SELECT doc.id, doc.titulo, doc.nombre_original, doc.nombre_archivo, doc.hash_sha256
         FROM documentos doc
         JOIN materias_division md ON md.id = doc.materia_division_id
         JOIN ciclos_lectivos c    ON c.id = md.ciclo_id
         WHERE doc.id = ?
           AND doc.estado = 'publicado'
           AND c.estado IN ('cerrado', 'archivado')"
    );
    $consulta->execute([$id]);
    $documento = $consulta->fetch();

    return $documento === false ? null : $documento;
}
