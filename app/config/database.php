<?php
/**
 * Archivo: app/config/database.php
 * Conexión a MySQL usando PDO.
 * Uso:  $pdo = conectar();
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function conectar(): PDO
{
    // "static" hace que la conexión se cree una sola vez y se reutilice
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';

    $opciones = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // los errores lanzan excepciones
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // resultados como arreglos asociativos
        PDO::ATTR_EMULATE_PREPARES   => false,                    // consultas preparadas reales (seguridad)
    ];

    // Bases en la nube (TiDB, Aiven, etc.): conexión cifrada con TLS.
    if (DB_SSL) {
        $certificados = [
            '/etc/ssl/certs/ca-certificates.crt',   // Debian/Ubuntu
            '/etc/pki/tls/certs/ca-bundle.crt',     // Amazon Linux / RHEL
            '/etc/ssl/cert.pem',                    // Alpine / macOS
        ];
        $ca = null;
        foreach ($certificados as $ruta) {
            if (is_file($ruta)) {
                $ca = $ruta;
                break;
            }
        }
        if ($ca !== null) {
            $opciones[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        } else {
            // Sin certificados del sistema: se cifra igual, pero sin verificar al servidor.
            error_log('Aviso: no se encontró un archivo de certificados; TLS sin verificación.');
            $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            $opciones[PDO::MYSQL_ATTR_SSL_CIPHER] = 'DEFAULT';   // basta para activar TLS
        }
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
    } catch (PDOException $e) {
        error_log('Error de conexión a la base de datos: ' . $e->getMessage());
        http_response_code(500);
        if (ENTORNO === 'desarrollo') {
            exit('Error de conexión: ' . htmlspecialchars($e->getMessage()));
        }
        exit('No se pudo conectar con la base de datos. Intentá nuevamente más tarde.');
    }

    return $pdo;
}
