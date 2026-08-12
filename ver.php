<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$registro = buscar_archivo($id);
if (!$registro) {
    flash('Registro no encontrado.', 'error');
    redirigir('index.php');
}

$stmt = db()->prepare('SELECT * FROM cambios WHERE archivo_id = :id ORDER BY creado_en DESC, id DESC');
$stmt->execute(['id' => $id]);
$cambios = $stmt->fetchAll();
$flash = obtener_flash();
?>
<!doctype html>
<html lang="es" data-theme="<?= modo_oscuro() ? 'dark' : 'light' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($registro['nombre']) ?> · Registro de cambios</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<main class="container narrow">
    <header class="topbar detail-header">
        <div><a class="back" href="index.php">← Historial</a><span class="eyebrow"><?= e($registro['proyecto']) ?></span><h1><?= e($registro['nombre']) ?></h1></div>
        <span class="badge badge-<?= strtolower(e($registro['entorno'])) ?>"><?= $registro['entorno'] === 'PRO' ? 'PRODUCCIÓN' : 'LOCALHOST' ?></span>
    </header>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['tipo']) ?>"><?= e($flash['mensaje']) ?></div><?php endif; ?>

    <section class="card file-summary">
        <div><span class="meta-label">Ruta completa</span><div class="copy-row"><code id="rutaTexto"><?= e($registro['ruta']) ?></code><button class="copy-btn" type="button" data-copy="#rutaTexto">Copiar</button></div></div>
        <div class="summary-grid">
            <div><span class="meta-label">Creado</span><strong><?= e(fecha_es($registro['creado_en'])) ?></strong></div>
            <div><span class="meta-label">Último cambio</span><strong><?= e(fecha_es($registro['actualizado_en'])) ?></strong></div>
            <div><span class="meta-label">Cambios guardados</span><strong><?= (int) $registro['total_cambios'] ?></strong></div>
        </div>
        <div class="detail-actions"><a class="btn btn-secondary" href="editar.php?id=<?= $id ?>">Editar datos</a><form action="eliminar.php" method="post" data-confirm="Se eliminará el archivo y todo su historial. ¿Continuar?"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-danger">Eliminar</button></form></div>
    </section>

    <section class="card add-change">
        <h2>Añadir otro cambio</h2>
        <p>Se añadirá una nueva entrada sin borrar las anteriores.</p>
        <form action="guardar.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="proyecto" value="<?= e($registro['proyecto']) ?>">
            <input type="hidden" name="entorno" value="<?= e($registro['entorno']) ?>">
            <input type="hidden" name="ruta" value="<?= e($registro['ruta']) ?>">
            <input type="hidden" name="archivo" value="<?= e($registro['nombre']) ?>">
            <textarea name="cambio" required rows="3" placeholder="Describe el nuevo cambio…"></textarea>
            <button class="btn btn-primary">Añadir al historial →</button>
        </form>
    </section>

    <section class="card timeline-card">
        <div class="section-heading"><div><span class="step">H</span><h2>Historial del archivo</h2></div></div>
        <ol class="timeline">
            <?php foreach ($cambios as $index => $cambio): ?>
                <li><div class="timeline-dot"></div><div class="timeline-content"><div><time><?= e(fecha_es($cambio['creado_en'])) ?></time><?php if ($index === 0): ?><span class="latest">MÁS RECIENTE</span><?php endif; ?></div><p><?= nl2br(e($cambio['descripcion'])) ?></p></div></li>
            <?php endforeach; ?>
        </ol>
    </section>
</main>
<script src="assets/js/script.js"></script>
</body></html>
