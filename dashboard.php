<?php
require_once 'includes/config.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php'); exit;
}

// Expedição vai para todos_pedidos, admin para dashboard_geral
if ($_SESSION['role'] === 'expedicao') {
    header('Location: todos_pedidos.php'); exit;
}
header('Location: dashboard_geral.php'); exit;
