<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('index.php');
}

validar_csrf();
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
$stmt = db()->prepare('DELETE FROM archivos WHERE id = :id');
$stmt->execute(['id' => $id]);
flash($stmt->rowCount() ? 'Registro eliminado.' : 'El registro no existe.', $stmt->rowCount() ? 'success' : 'error');
redirigir('index.php');
