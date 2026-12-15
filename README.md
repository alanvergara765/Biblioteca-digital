# Biblioteca Digital Escolar

Plataforma para centralizar los materiales de estudio (PDF) de la Escuela Técnica N°1 "Crucero ARA General Belgrano" (Famaillá, Tucumán), organizados por año, división y materia.
Autores: Vergara Alan Javier y Paz Zamora Joel Fabricio.

Tecnologías: PHP 8, MySQL, HTML, CSS y JavaScript.

## Dos formas de ejecutarla

| | XAMPP (local) | Vercel (internet) |
|---|---|---|
| PDF guardados en | carpeta `storage/documentos` | tabla `archivos_pdf` de la base |
| Sesiones | archivos de PHP | tabla `sesiones` |
| Copias de seguridad | `storage/backups` | tabla `respaldos` |
| Tamaño máximo de PDF | 20 MB | **4 MB** (límite de Vercel: 4,5 MB por pedido) |
| Configuración | `app/config/config.local.php` | variables de entorno |

El código es el mismo: elige el modo según si existe la variable `VERCEL`.

## Publicar en Vercel

### 1. Base de datos MySQL en la nube
Vercel no tiene MySQL. Creá una base gratuita en un proveedor compatible con MySQL (por ejemplo TiDB Cloud Serverless) y anotá: host, puerto, usuario, contraseña y nombre de la base.

Después ejecutá **una sola vez** el archivo `database/vercel_instalacion.sql` en el editor SQL del proveedor, sobre la base vacía. Crea las tablas y carga los roles, los 7 años y las 25 divisiones.

### 2. Importar el repositorio en Vercel
1. En vercel.com: **Add New → Project** y elegí este repositorio.
2. **Framework Preset:** *Other*. No cambies nada más de build.
3. En **Environment Variables** cargá:

| Variable | Valor |
|---|---|
| `DB_HOST` | host de tu base |
| `DB_PORT` | puerto (suele ser `4000` en TiDB, `3306` en MySQL) |
| `DB_NAME` | nombre de la base |
| `DB_USER` | usuario |
| `DB_PASS` | contraseña |

(`DB_SSL`, `ENTORNO`, `ALMACEN` y `BASE_URL` ya toman el valor correcto solos en Vercel.)

4. **Deploy**.

### 3. Crear el primer administrador
Desde tu computadora (PowerShell), con el código descargado y PHP de XAMPP:

```powershell
$env:DB_HOST="TU_HOST"; $env:DB_PORT="TU_PUERTO"; $env:DB_NAME="TU_BASE"
$env:DB_USER="TU_USUARIO"; $env:DB_PASS="TU_CLAVE"; $env:DB_SSL="1"
C:\xampp\php\php.exe app\cli\crear_admin.php
```

(Asegurate de que no exista `app/config/config.local.php` en esa copia: tendría prioridad sobre las variables.)

### 4. Primer uso
Ingresá como administrador → **Ciclos lectivos** → creá el ciclo del año. Luego armá el plan de materias de cada división y aprobá a los profesores.

## Límites y avisos importantes
- **PDF de hasta 4 MB.** Para 20 MB hay que subir directo a un almacenamiento externo (Vercel Blob, S3); no está implementado.
- **Copias de seguridad:** se guardan en la base. Si una copia pesa más de 4 MB no se puede descargar desde el sitio en Vercel; se exporta desde el panel del proveedor de la base.
- El runtime de PHP para Vercel (`vercel-php`) es **comunitario, no oficial, y su repositorio fue archivado en octubre de 2026**. Funciona, pero no recibe actualizaciones. Para un uso institucional prolongado, un hosting con PHP y MySQL es más estable (ver la Guía de Implementación).
- Nunca subas `config.local.php` ni claves a GitHub.

## Trabajar en XAMPP
1. Copiá el proyecto a `C:\xampp\htdocs\biblioteca-digital`.
2. Copiá `app/config/config.local.ejemplo.php` como `config.local.php` y poné tu clave.
3. Importá `database/biblioteca_digital.sql` (y `database/etapa10_configuracion.sql`).
4. Entrá a `http://localhost/biblioteca-digital/public/`.
