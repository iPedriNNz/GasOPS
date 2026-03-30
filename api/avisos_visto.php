<?php
require_once '../includes/config.php';
if (!isset($_SESSION['user_id'])) { http_response_code(403); exit; }

$data = json_decode(file_get_contents('php://input'), true);
$ids  = array_filter(array_map('intval', $data['ids'] ?? []));

if (!isset($_SESSION['avisos_vistos'])) $_SESSION['avisos_vistos'] = [];
foreach ($ids as $id) {
    if (!in_array($id, $_SESSION['avisos_vistos'])) {
        $_SESSION['avisos_vistos'][] = $id;
    }
}
header('Content-Type: application/json');
echo json_encode(['ok' => true]);
