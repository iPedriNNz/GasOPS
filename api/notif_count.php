<?php
require_once '../includes/config.php';
header('Content-Type: application/json');
if (!isset($_SESSION['user_id'])) { echo json_encode(['count' => 0]); exit; }
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND lida = 0");
$stmt->execute([$_SESSION['user_id']]);
echo json_encode(['count' => (int)$stmt->fetchColumn()]);
