<?php
declare(strict_types=1);

const DB_FILE = __DIR__ . '/db/historial.sqlite';

date_default_timezone_set('Europe/Madrid');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $directory = dirname(DB_FILE);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo crear la carpeta de datos.');
    }

    $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS archivos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            proyecto TEXT NOT NULL COLLATE NOCASE,
            entorno TEXT NOT NULL CHECK (entorno IN (\'LH\', \'PRO\')),
            nombre TEXT NOT NULL,
            ruta TEXT NOT NULL,
            ruta_clave TEXT NOT NULL,
            creado_en TEXT NOT NULL,
            actualizado_en TEXT NOT NULL,
            UNIQUE (proyecto, entorno, ruta_clave)
        )'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS cambios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            archivo_id INTEGER NOT NULL,
            descripcion TEXT NOT NULL,
            creado_en TEXT NOT NULL,
            FOREIGN KEY (archivo_id) REFERENCES archivos(id) ON DELETE CASCADE
        )'
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_archivos_actualizado ON archivos(actualizado_en DESC)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cambios_archivo ON cambios(archivo_id, creado_en DESC)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS migraciones (clave TEXT PRIMARY KEY, ejecutada_en TEXT NOT NULL)');

    migrar_json_legacy($pdo);

    return $pdo;
}

function migrar_json_legacy(PDO $pdo): void
{
    $rutas = [__DIR__ . '/db/cambios.json', __DIR__ . '/.vscode/db/cambios.json'];
    foreach ($rutas as $rutaJson) {
        if (!is_file($rutaJson)) {
            continue;
        }

        $clave = 'json:' . hash_file('sha256', $rutaJson);
        $comprobar = $pdo->prepare('SELECT 1 FROM migraciones WHERE clave = :clave');
        $comprobar->execute(['clave' => $clave]);
        if ($comprobar->fetchColumn()) {
            continue;
        }

        $registros = json_decode((string) file_get_contents($rutaJson), true);
        if (!is_array($registros)) {
            continue;
        }

        $pdo->beginTransaction();
        try {
            foreach ($registros as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $proyecto = reparar_texto((string) ($item['proyecto'] ?? ''));
                $ruta = reparar_texto((string) ($item['ruta'] ?? ''));
                $nombre = reparar_texto((string) ($item['archivo'] ?? '')) ?: nombre_desde_ruta($ruta);
                $descripcion = reparar_texto((string) ($item['cambio'] ?? ''));
                if ($proyecto === '' || $ruta === '' || $nombre === '' || $descripcion === '') {
                    continue;
                }
                $entorno = ($item['entorno'] ?? '') === 'PRO' ? 'PRO' : (
                    preg_match('/[\\\\\/]public_html[\\\\\/]/i', $ruta) ? 'PRO' : 'LH'
                );
                $creado = (string) ($item['fecha'] ?? ahora());
                $actualizado = (string) ($item['fecha_actualizacion'] ?? $creado);

                $insertar = $pdo->prepare(
                    'INSERT OR IGNORE INTO archivos (proyecto, entorno, nombre, ruta, ruta_clave, creado_en, actualizado_en)
                     VALUES (:proyecto, :entorno, :nombre, :ruta, :ruta_clave, :creado, :actualizado)'
                );
                $insertar->execute(compact('proyecto', 'entorno', 'nombre', 'ruta') + [
                    'ruta_clave' => ruta_clave($ruta), 'creado' => $creado, 'actualizado' => $actualizado,
                ]);
                $buscar = $pdo->prepare('SELECT id FROM archivos WHERE proyecto = :proyecto AND entorno = :entorno AND ruta_clave = :ruta_clave');
                $buscar->execute(['proyecto' => $proyecto, 'entorno' => $entorno, 'ruta_clave' => ruta_clave($ruta)]);
                $archivoId = (int) $buscar->fetchColumn();
                if ($archivoId) {
                    $cambio = $pdo->prepare('INSERT INTO cambios (archivo_id, descripcion, creado_en) VALUES (:archivo_id, :descripcion, :creado)');
                    $cambio->execute(['archivo_id' => $archivoId, 'descripcion' => $descripcion, 'creado' => $creado]);
                }
            }
            $marcar = $pdo->prepare('INSERT INTO migraciones (clave, ejecutada_en) VALUES (:clave, :fecha)');
            $marcar->execute(['clave' => $clave, 'fecha' => ahora()]);
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}

function reparar_texto(string $texto): string
{
    if (preg_match('/[ÃÂâð]/u', $texto)) {
        $reparado = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        return $reparado !== '' ? $reparado : $texto;
    }
    return $texto;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ahora(): string
{
    return date('Y-m-d H:i:s');
}

function fecha_es(string $fecha): string
{
    $timestamp = strtotime($fecha);
    return $timestamp === false ? $fecha : date('d/m/Y H:i', $timestamp);
}

function ruta_clave(string $ruta): string
{
    $ruta = trim(str_replace('/', '\\', $ruta));
    $ruta = preg_replace('/\\\\+/', '\\\\', $ruta) ?? $ruta;
    return mb_strtolower(rtrim($ruta, '\\'));
}

function nombre_desde_ruta(string $ruta): string
{
    $partes = preg_split('/[\\\\\/]+/', trim($ruta));
    return trim((string) end($partes));
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validar_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('La sesión ha caducado. Vuelve atrás, recarga la página e inténtalo de nuevo.');
    }
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $mensaje, string $tipo = 'success'): void
{
    $_SESSION['flash'] = ['mensaje' => $mensaje, 'tipo' => $tipo];
}

function obtener_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function modo_oscuro(): bool
{
    return (bool) ($_SESSION['modo_oscuro'] ?? false);
}

function buscar_archivo(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT a.*,
                COUNT(c.id) AS total_cambios,
                (SELECT descripcion FROM cambios WHERE archivo_id = a.id ORDER BY creado_en DESC, id DESC LIMIT 1) AS ultimo_cambio
         FROM archivos a
         LEFT JOIN cambios c ON c.archivo_id = a.id
         WHERE a.id = :id
         GROUP BY a.id'
    );
    $stmt->execute(['id' => $id]);
    $registro = $stmt->fetch();
    return $registro ?: null;
}

db();
