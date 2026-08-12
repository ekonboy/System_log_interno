<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('index.php');
}

validar_csrf();

$proyecto = trim((string) ($_POST['proyecto'] ?? ''));
$ruta = trim((string) ($_POST['ruta'] ?? ''));
$nombre = trim((string) ($_POST['archivo'] ?? ''));
$descripcion = trim((string) ($_POST['cambio'] ?? ''));
$entorno = ($_POST['entorno'] ?? 'LH') === 'PRO' ? 'PRO' : 'LH';

if ($nombre === '') {
    $nombre = nombre_desde_ruta($ruta);
}

if ($proyecto === '' || $ruta === '' || $nombre === '' || $descripcion === '') {
    flash('Completa el proyecto, la ruta, el archivo y la descripción.', 'error');
    redirigir('index.php');
}

$pdo = db();
$fecha = ahora();

try {
    $pdo->beginTransaction();
    $buscar = $pdo->prepare('SELECT id FROM archivos WHERE proyecto = :proyecto AND entorno = :entorno AND ruta_clave = :ruta_clave');
    $buscar->execute([
        'proyecto' => $proyecto,
        'entorno' => $entorno,
        'ruta_clave' => ruta_clave($ruta),
    ]);
    $archivoId = $buscar->fetchColumn();
    $existia = $archivoId !== false;

    if ($existia) {
        $actualizar = $pdo->prepare('UPDATE archivos SET nombre = :nombre, ruta = :ruta, actualizado_en = :fecha WHERE id = :id');
        $actualizar->execute(['nombre' => $nombre, 'ruta' => $ruta, 'fecha' => $fecha, 'id' => $archivoId]);
    } else {
        $insertar = $pdo->prepare(
            'INSERT INTO archivos (proyecto, entorno, nombre, ruta, ruta_clave, creado_en, actualizado_en)
             VALUES (:proyecto, :entorno, :nombre, :ruta, :ruta_clave, :fecha, :fecha)'
        );
        $insertar->execute([
            'proyecto' => $proyecto,
            'entorno' => $entorno,
            'nombre' => $nombre,
            'ruta' => $ruta,
            'ruta_clave' => ruta_clave($ruta),
            'fecha' => $fecha,
        ]);
        $archivoId = (int) $pdo->lastInsertId();
    }

    $cambio = $pdo->prepare('INSERT INTO cambios (archivo_id, descripcion, creado_en) VALUES (:archivo_id, :descripcion, :fecha)');
    $cambio->execute(['archivo_id' => $archivoId, 'descripcion' => $descripcion, 'fecha' => $fecha]);
    $pdo->commit();

    flash($existia ? 'Cambio añadido al historial del archivo.' : 'Archivo y cambio registrados.');
    redirigir('ver.php?id=' . (int) $archivoId);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('No se pudo guardar el cambio. Revisa que la ruta no esté duplicada.', 'error');
    redirigir('index.php');
}
