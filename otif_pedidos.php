<?php
require_once '../includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    http_response_code(403); exit;
}
$mapa_id = (int)($_GET['mapa_id'] ?? 0);
if (!$mapa_id) { echo json_encode([]); exit; }

$stmt = $pdo->prepare("
    SELECT mp.id, mp.numero_pedido, mp.tem_divergencia, mp.obs_divergencia,
           mp.motivo_id,
           COALESCE(mp.cliente_nome, '') AS nome_cliente,
           mp.valor_pedido,
           om.nome AS motivo_nome
    FROM otif_mapa_pedidos mp
    LEFT JOIN otif_motivos_divergencia om ON mp.motivo_id = om.id
    WHERE mp.mapa_id = ?
    ORDER BY mp.tem_divergencia DESC, mp.id ASC
");
$stmt->execute([$mapa_id]);
header('Content-Type: application/json');
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
