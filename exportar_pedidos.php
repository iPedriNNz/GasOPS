<?php
// exportar_pedidos.php — redireciona para exportacao CSV do todos_pedidos.php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}

// Repassar todos os parametros + forcar exportar=csv
$params = $_GET;
$params['exportar'] = 'csv';
header('Location: todos_pedidos.php?' . http_build_query($params));
exit;
