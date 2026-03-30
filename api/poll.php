<?php
/**
 * api/poll.php — Polling leve para atualizações em tempo real.
 *
 * Parâmetros GET:
 *   since  — timestamp Unix da última verificação (padrão: agora - 30s)
 *   ctx    — contexto: cancelamentos | devolucoes | cortes | geral
 *
 * Resposta JSON:
 *   changed        — bool: mudança relevante no contexto
 *   notif_count    — int: notificações não lidas
 *   badge_canc     — int: cancelamentos aguardando
 *   badge_dev      — int: devoluções aguardando
 *   badge_corte    — int: cortes aguardando ação do vendedor
 *   server_time    — int: timestamp Unix do servidor
 */
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
header('Content-Type: application/json');

// Requer autenticação
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$since = isset($_GET['since']) ? (int)$_GET['since'] : (time() - 30);
$ctx   = trim($_GET['ctx'] ?? 'geral');
$uid   = (int)$_SESSION['user_id'];
$role  = $_SESSION['role'] ?? '';

// Proteção anti-flood: máximo 10 min de histórico
if ($since < time() - 600) $since = time() - 600;
$since_dt = date('Y-m-d H:i:s', $since);

// Notificações não lidas (sempre via prepared statement)
$s = $pdo->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id=? AND lida=0");
$s->execute([$uid]);
$notif_count = (int)$s->fetchColumn();

// Badges de pendências (admin/expedicao)
$badge_canc  = 0;
$badge_dev   = 0;
$badge_corte = 0;
if (in_array($role, ['admin','expedicao'])) {
    $badge_canc = (int)$pdo->query(
        "SELECT COUNT(*) FROM cancelamentos WHERE is_devolucao=0 AND status='aguardando_liberacao' AND arquivado=0"
    )->fetchColumn();
    $badge_dev = (int)$pdo->query(
        "SELECT COUNT(*) FROM cancelamentos WHERE is_devolucao=1 AND status='aguardando_liberacao' AND arquivado=0"
    )->fetchColumn();
    try {
        $badge_corte = (int)$pdo->query(
            "SELECT COUNT(*) FROM pedidos_corte WHERE status='chegou_fabrica' AND arquivado=0"
        )->fetchColumn();
    } catch (Exception $e) { $badge_corte = 0; }
}

// Detecção de mudanças por contexto
$changed = false;

switch ($ctx) {
    case 'cancelamentos':
        $q = $pdo->prepare("
            SELECT COUNT(*) FROM cancelamentos
            WHERE is_devolucao=0 AND (
                data_cadastro > ? OR liberado_em > ? OR finalizado_em > ?
            )
        ");
        $q->execute([$since_dt, $since_dt, $since_dt]);
        $changed = (int)$q->fetchColumn() > 0;
        break;

    case 'devolucoes':
        $q = $pdo->prepare("
            SELECT COUNT(*) FROM cancelamentos
            WHERE is_devolucao=1 AND (
                data_cadastro > ? OR liberado_em > ? OR finalizado_em > ?
            )
        ");
        $q->execute([$since_dt, $since_dt, $since_dt]);
        $changed = (int)$q->fetchColumn() > 0;
        break;

    case 'cortes':
        try {
            $q = $pdo->prepare("SELECT COUNT(*) FROM pedidos_corte WHERE updated_at > ? LIMIT 1");
            $q->execute([$since_dt]);
            $changed = (int)$q->fetchColumn() > 0;
        } catch (Exception $e) {}
        break;

    case 'geral':
    default:
        // Pedidos alterados
        $q = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE updated_at > ? LIMIT 1");
        $q->execute([$since_dt]);
        $changed = (int)$q->fetchColumn() > 0;

        // Cancelamentos alterados
        if (!$changed) {
            $q2 = $pdo->prepare("
                SELECT COUNT(*) FROM cancelamentos
                WHERE data_cadastro > ? OR liberado_em > ? OR finalizado_em > ? LIMIT 1
            ");
            $q2->execute([$since_dt, $since_dt, $since_dt]);
            $changed = (int)$q2->fetchColumn() > 0;
        }

        // Cortes alterados
        if (!$changed) {
            try {
                $q3 = $pdo->prepare("SELECT COUNT(*) FROM pedidos_corte WHERE updated_at > ? LIMIT 1");
                $q3->execute([$since_dt]);
                $changed = (int)$q3->fetchColumn() > 0;
            } catch (Exception $e) {}
        }
        break;
}

echo json_encode([
    'ok'          => true,
    'changed'     => $changed,
    'notif_count' => $notif_count,
    'badge_canc'  => $badge_canc,
    'badge_dev'   => $badge_dev,
    'badge_corte' => $badge_corte,
    'server_time' => time(),
]);
