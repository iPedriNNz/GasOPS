<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) { echo json_encode(['ok'=>false]); exit; }

$numero = trim($_GET['numero'] ?? '');
if (!$numero) { echo json_encode(['ok'=>false]); exit; }

$where = "numero_pedido = ?";
$params = [$numero];

// Vendedor só busca os próprios pedidos
if ($_SESSION['role'] === 'vendedor') {
    $where .= " AND vendedor_id = ?";
    $params[] = $_SESSION['user_id'];
}

$stmt = $pdo->prepare("
    SELECT p.id, p.numero_pedido, p.cliente_nome, p.data_fechamento,
           r.nome AS rota_nome, r.id AS rota_id
    FROM pedidos p
    LEFT JOIN rotas r ON p.rota_id = r.id
    WHERE p.$where AND p.arquivado=0
    LIMIT 1
");
$stmt->execute($params);
$p = $stmt->fetch();

if ($p) {
    // Pedido encontrado no sistema — retorna dados para auto-preencher
    echo json_encode(['ok'=>true, 'pedido'=>$p, 'found_in_db'=>true]);
} else {
    // Pedido NÃO está no DB — mas isso é NORMAL para cancelamentos/devoluções
    // Retorna found_in_db=false, mas não bloqueia o cadastro
    echo json_encode(['ok'=>true, 'pedido'=>null, 'found_in_db'=>false, 'numero'=>$numero]);
}
