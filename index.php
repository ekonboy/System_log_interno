<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_modo'])) {
    validar_csrf();
    $_SESSION['modo_oscuro'] = !modo_oscuro();
    redirigir('index.php');
}

$q = trim((string) ($_GET['q'] ?? ''));
$proyecto = trim((string) ($_GET['proyecto'] ?? ''));
$entorno = in_array($_GET['entorno'] ?? '', ['LH', 'PRO'], true) ? $_GET['entorno'] : '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(a.proyecto LIKE :q OR a.nombre LIKE :q OR a.ruta LIKE :q OR EXISTS (SELECT 1 FROM cambios cx WHERE cx.archivo_id = a.id AND cx.descripcion LIKE :q))';
    $params['q'] = '%' . $q . '%';
}
if ($proyecto !== '') {
    $where[] = 'a.proyecto = :proyecto';
    $params['proyecto'] = $proyecto;
}
if ($entorno !== '') {
    $where[] = 'a.entorno = :entorno';
    $params['entorno'] = $entorno;
}

$sql = 'SELECT a.*, COUNT(c.id) AS total_cambios,
               (SELECT descripcion FROM cambios WHERE archivo_id = a.id ORDER BY creado_en DESC, id DESC LIMIT 1) AS ultimo_cambio
        FROM archivos a LEFT JOIN cambios c ON c.archivo_id = a.id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' GROUP BY a.id ORDER BY a.actualizado_en DESC, a.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$archivos = $stmt->fetchAll();

$proyectos = db()->query('SELECT proyecto, COUNT(*) AS total FROM archivos GROUP BY proyecto ORDER BY proyecto COLLATE NOCASE')->fetchAll();
$stats = db()->query(
    "SELECT COUNT(*) AS archivos,
            COUNT(DISTINCT proyecto) AS proyectos,
            SUM(CASE WHEN entorno = 'LH' THEN 1 ELSE 0 END) AS local,
            SUM(CASE WHEN entorno = 'PRO' THEN 1 ELSE 0 END) AS produccion
     FROM archivos"
)->fetch();
$stats['cambios'] = (int) db()->query('SELECT COUNT(*) FROM cambios')->fetchColumn();
$flash = obtener_flash();
?>
<!doctype html>
<html lang="es" data-theme="<?= modo_oscuro() ? 'dark' : 'light' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registro de cambios</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<main class="container">
    <header class="topbar">
        <div>
            <span class="eyebrow">MEMORIA DE DESARROLLO</span>
            <h1>Registro de cambios</h1>
            <p>Encuentra qué archivo tocaste, dónde está y por qué lo cambiaste.</p>
        </div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button class="icon-btn" name="toggle_modo" value="1" title="Cambiar tema" aria-label="Cambiar tema"><?= modo_oscuro() ? '☀' : '☾' ?></button>
        </form>
    </header>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['tipo']) ?>"><?= e($flash['mensaje']) ?></div><?php endif; ?>

    <section class="stats" aria-label="Resumen">
        <div><strong><?= (int) $stats['archivos'] ?></strong><span>Archivos</span></div>
        <div><strong><?= (int) $stats['cambios'] ?></strong><span>Cambios</span></div>
        <div><strong><?= (int) $stats['proyectos'] ?></strong><span>Proyectos</span></div>
        <div><strong><?= (int) $stats['local'] ?></strong><span>Local</span></div>
        <div><strong><?= (int) $stats['produccion'] ?></strong><span>Producción</span></div>
    </section>

    <div class="layout">
        <section class="card form-card">
            <div class="section-heading"><div><span class="step">01</span><h2>Registrar un cambio</h2></div><p>La fecha se guarda automáticamente.</p></div>
            <form action="guardar.php" method="post" id="formRegistro" class="form-grid">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label>Proyecto
                    <input name="proyecto" id="proyecto" list="lista-proyectos" required maxlength="120" autocomplete="off" placeholder="p. ej. petitama.com">
                    <datalist id="lista-proyectos"><?php foreach ($proyectos as $item): ?><option value="<?= e($item['proyecto']) ?>"><?php endforeach; ?></datalist>
                </label>
                <label>Entorno
                    <select name="entorno"><option value="LH">Localhost</option><option value="PRO">Producción</option></select>
                </label>
                <label class="full">Ruta completa
                    <input name="ruta" id="ruta" required autocomplete="off" placeholder="C:\xampp\htdocs\proyecto\archivo.php">
                    <small>Pega la ruta; extraeremos el nombre del archivo.</small>
                </label>
                <label class="full">Nombre del archivo
                    <input name="archivo" id="archivo" required maxlength="255" placeholder="archivo.php">
                </label>
                <label class="full">¿Qué cambiaste?
                    <textarea name="cambio" required rows="5" placeholder="Describe el cambio y el motivo. Cuanto más concreto, más útil será dentro de unos meses."></textarea>
                </label>
                <button class="btn btn-primary full" type="submit">Guardar en el historial <span>→</span></button>
            </form>
        </section>

        <section class="card history-card">
            <div class="section-heading"><div><span class="step">02</span><h2>Historial</h2></div><p><?= count($archivos) ?> resultado<?= count($archivos) === 1 ? '' : 's' ?></p></div>
            <form method="get" class="filters">
                <input name="q" value="<?= e($q) ?>" placeholder="Buscar archivo, ruta o cambio…" aria-label="Buscar">
                <select name="proyecto" aria-label="Proyecto"><option value="">Todos los proyectos</option><?php foreach ($proyectos as $item): ?><option value="<?= e($item['proyecto']) ?>" <?= $proyecto === $item['proyecto'] ? 'selected' : '' ?>><?= e($item['proyecto']) ?> (<?= (int) $item['total'] ?>)</option><?php endforeach; ?></select>
                <select name="entorno" aria-label="Entorno"><option value="">Todos los entornos</option><option value="LH" <?= $entorno === 'LH' ? 'selected' : '' ?>>Localhost</option><option value="PRO" <?= $entorno === 'PRO' ? 'selected' : '' ?>>Producción</option></select>
                <button class="btn btn-secondary">Filtrar</button>
                <?php if ($q !== '' || $proyecto !== '' || $entorno !== ''): ?><a class="clear-filter" href="index.php">Limpiar</a><?php endif; ?>
            </form>

            <?php if (!$archivos): ?>
                <div class="empty"><span>⌁</span><h3>No hay registros</h3><p>Registra el primer cambio o prueba con otros filtros.</p></div>
            <?php else: ?>
                <div class="records">
                    <?php foreach ($archivos as $archivo): ?>
                        <article class="record">
                            <div class="file-icon">&lt;/&gt;</div>
                            <div class="record-main">
                                <div class="record-title"><a href="ver.php?id=<?= (int) $archivo['id'] ?>"><?= e($archivo['nombre']) ?></a><span class="badge badge-<?= strtolower(e($archivo['entorno'])) ?>"><?= $archivo['entorno'] === 'PRO' ? 'PRODUCCIÓN' : 'LOCAL' ?></span></div>
                                <p class="project-name"><?= e($archivo['proyecto']) ?> · <?= (int) $archivo['total_cambios'] ?> cambio<?= (int) $archivo['total_cambios'] === 1 ? '' : 's' ?></p>
                                <code title="<?= e($archivo['ruta']) ?>"><?= e($archivo['ruta']) ?></code>
                                <p class="last-change"><?= e($archivo['ultimo_cambio']) ?></p>
                            </div>
                            <div class="record-meta"><time><?= e(fecha_es($archivo['actualizado_en'])) ?></time><a class="arrow-link" href="ver.php?id=<?= (int) $archivo['id'] ?>" aria-label="Ver detalle">→</a></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<script src="assets/js/script.js"></script>
</body>
</html>
