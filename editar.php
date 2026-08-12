<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$registro = buscar_archivo($id);
if (!$registro) {
    flash('Registro no encontrado.', 'error');
    redirigir('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $proyecto = trim((string) ($_POST['proyecto'] ?? ''));
    $ruta = trim((string) ($_POST['ruta'] ?? ''));
    $nombre = trim((string) ($_POST['archivo'] ?? '')) ?: nombre_desde_ruta($ruta);
    $entorno = ($_POST['entorno'] ?? 'LH') === 'PRO' ? 'PRO' : 'LH';

    if ($proyecto === '' || $ruta === '' || $nombre === '') {
        flash('Completa todos los campos.', 'error');
    } else {
        try {
            $stmt = db()->prepare(
                'UPDATE archivos SET proyecto = :proyecto, entorno = :entorno, nombre = :nombre,
                 ruta = :ruta, ruta_clave = :ruta_clave, actualizado_en = :fecha WHERE id = :id'
            );
            $stmt->execute([
                'proyecto' => $proyecto, 'entorno' => $entorno, 'nombre' => $nombre,
                'ruta' => $ruta, 'ruta_clave' => ruta_clave($ruta), 'fecha' => ahora(), 'id' => $id,
            ]);
            flash('Datos del archivo actualizados.');
            redirigir('ver.php?id=' . $id);
        } catch (PDOException $error) {
            flash('Ya existe esa ruta en el mismo proyecto y entorno.', 'error');
        }
    }
    $registro = array_merge($registro, compact('proyecto', 'ruta', 'nombre', 'entorno'));
}

$flash = obtener_flash();
?>
<!doctype html>
<html lang="es" data-theme="<?= modo_oscuro() ? 'dark' : 'light' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar archivo · Registro de cambios</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<main class="container narrow">
    <header class="topbar">
        <div><a class="back" href="ver.php?id=<?= $id ?>">← Volver</a><h1>Editar archivo</h1></div>
    </header>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['tipo']) ?>"><?= e($flash['mensaje']) ?></div><?php endif; ?>
    <section class="card">
        <form method="post" class="form-grid">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label>Proyecto<input name="proyecto" required maxlength="120" value="<?= e($registro['proyecto']) ?>"></label>
            <label>Entorno<select name="entorno"><option value="LH" <?= $registro['entorno'] === 'LH' ? 'selected' : '' ?>>Localhost</option><option value="PRO" <?= $registro['entorno'] === 'PRO' ? 'selected' : '' ?>>Producción</option></select></label>
            <label class="full">Ruta completa<input id="ruta" name="ruta" required value="<?= e($registro['ruta']) ?>"></label>
            <label class="full">Nombre del archivo<input id="archivo" name="archivo" required maxlength="255" value="<?= e($registro['nombre']) ?>"></label>
            <div class="form-actions full"><button class="btn btn-primary">Guardar cambios</button><a class="btn btn-secondary" href="ver.php?id=<?= $id ?>">Cancelar</a></div>
        </form>
    </section>
</main>
<script src="assets/js/script.js"></script>
</body></html>
