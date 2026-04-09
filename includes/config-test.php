<?php
// includes/config-test.php — Configuração para servidor de TESTES (ftpupload.net)
// Use este arquivo no servidor de testes renomeando para config.php

// ─── Timezone: Brasília (UTC-3) ───────────────────────────────
date_default_timezone_set('America/Sao_Paulo');

session_start();

require_once __DIR__ . '/security.php';

// ─── Timeout de sessão: 2 horas ──────────────────────────────
if (isset($_SESSION['user_id'])) {
    $timeout = 2 * 3600;
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout) {
        $uid_log = $_SESSION['user_id'] ?? null;
        session_unset(); session_destroy(); session_start();
        $_SESSION['toast'] = ['msg' => 'Sessão expirada. Faça login novamente.', 'type' => 'info'];
        $GLOBALS['_session_timeout_uid'] = $uid_log;
        header('Location: /index.php'); exit;
    }
    $_SESSION['last_activity'] = time();
}

// ─── Banco de Dados (SERVIDOR DE TESTES) ──────────────────────
define('DB_HOST', 'sql210.infinityfree.com');
define('DB_NAME', 'if0_41594179_test');
define('DB_USER', 'if0_41594179');
define('DB_PASS', 'BigTQJArHa');

// ─── SMTP (MailerSend) ────────────────────────────────────────
define('SMTP_HOST', 'smtp.mailersend.net');
define('SMTP_PORT', 587);
define('SMTP_USER', 'MS_QdA75C@test-nrw7gym0m8jg2k8e.mlsender.net');
define('SMTP_PASS', 'mssp.K7prS9N.351ndgw29pdgzqx8.D5huRt2');
define('SMTP_FROM', 'MS_QdA75C@test-nrw7gym0m8jg2k8e.mlsender.net');
define('SMTP_NAME', 'Gasômetro Madeiras');

// ─── Conexão PDO ─────────────────────────────────────────────
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER, DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE,            PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("SET time_zone = '-03:00'"); // Brasília
} catch (PDOException $e) {
    die("Erro de conexão: " . $e->getMessage());
}

// ─── Helper: remover pontos de número de pedido ──────────────
// Ex: "436.261" → "436261"
function cleanPedido(string $s): string {
    return preg_replace('/\.(?=\d{3}(?:\.|$))/', '', trim($s));
}

// ─── Helper: pedido atrasado ──────────────────────────────────
function isAtrasado($data_fechamento, $status): bool {
    if (!$data_fechamento || in_array($status, ['em_rota', 'entregue'])) return false;
    // Pedidos agendados pela expedição para hoje não são atrasados — estão no dia
    if ($status === 'agendado_expedicao' && $data_fechamento === date('Y-m-d')) return false;
    return strtotime($data_fechamento) < strtotime(date('Y-m-d'));
}

// ─── Helper: display de status do pedido de agendamento ──────
function getStatusDisplay($pedido): array {
    if (isAtrasado($pedido['data_fechamento'], $pedido['status'])) {
        return ['Atrasado', 'bg-red-600 text-white', 'fa-circle-exclamation'];
    }
    $map = [
        'agendado_vendedor'  => ['Agendado Vendedor',  'bg-yellow-600 text-white', 'fa-file-pen'],
        'agendado_expedicao' => ['Agendado Expedição', 'bg-blue-600 text-white',   'fa-box'],
        'em_rota'            => ['Em Rota',             'bg-purple-600 text-white', 'fa-truck'],
        'entregue'           => ['Entregue',            'bg-green-600 text-white',  'fa-circle-check'],
    ];
    return $map[$pedido['status']] ?? [ucfirst($pedido['status']), 'bg-gray-500 text-white', 'fa-circle'];
}

// ─── Auditoria ───────────────────────────────────────────────
function audit(PDO $pdo, string $acao, ?string $tabela = null, ?int $registro_id = null, ?string $detalhe = null): void {
    try {
        $uid = $_SESSION['user_id'] ?? null;
        $ip  = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
        $pdo->prepare("INSERT INTO audit_log (usuario_id, acao, tabela, registro_id, detalhe, ip) VALUES (?,?,?,?,?,?)")
            ->execute([$uid, $acao, $tabela, $registro_id, $detalhe, $ip]);
    } catch (Throwable $e) {
        error_log("[audit] " . $e->getMessage());
    }
}

// ─── Automações periódicas (~5% de chance por request) ───────
if (mt_rand(1, 20) === 1) {
    try {
        // Snapshot diário de stats
        $hoje = date('Y-m-d');
        $stmt_check = $pdo->prepare("SELECT id FROM pedidos_stats WHERE data_ref = ?");
        $stmt_check->execute([$hoje]);
        if (!$stmt_check->fetch()) {
            $pdo->prepare("
                INSERT INTO pedidos_stats
                    (data_ref, total, entregues, atrasados, em_rota, agendado_vendedor, agendado_expedicao)
                SELECT ?,
                    COUNT(*),
                    SUM(status = 'entregue'),
                    SUM(data_fechamento <= CURDATE() AND status NOT IN ('em_rota','entregue')),
                    SUM(status = 'em_rota'),
                    SUM(status = 'agendado_vendedor'),
                    SUM(status = 'agendado_expedicao')
                FROM pedidos WHERE arquivado = 0
            ")->execute([$hoje]);
        }

        // ── Auto-entregar pedidos em_rota com 48 horas ──────────────
        $pdo->query("
            UPDATE pedidos
            SET status = 'entregue', hora_entrega = NOW()
            WHERE status = 'em_rota'
              AND arquivado = 0
              AND CURDATE() >= DATE_ADD(data_fechamento, INTERVAL 2 DAY)
        ");

        // ── Pedidos de corte: em_rota → carregado (48 horas) ──────
        try {
            $pdo->query("
                UPDATE pedidos_corte
                SET status = 'carregado',
                    carregado_em = NOW()
                WHERE status = 'em_rota'
                  AND arquivado = 0
                  AND updated_at <= DATE_SUB(NOW(), INTERVAL 2 DAY)
            ");
        } catch (Throwable $e) { error_log("[auto-corte-em_rota] " . $e->getMessage()); }

        // ── Arquivar registros concluídos > 7 dias ───────────────
        $pdo->query("
            UPDATE pedidos SET arquivado = 1, arquivado_em = NOW()
            WHERE status = 'entregue' AND arquivado = 0
              AND hora_entrega IS NOT NULL
              AND hora_entrega <= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");

        $pdo->query("
            UPDATE cancelamentos SET arquivado = 1, arquivado_em = NOW()
            WHERE status IN ('cancelado','devolvido','rejeitado') AND arquivado = 0
              AND COALESCE(finalizado_em, liberado_em) <= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");

        try {
            $pdo->query("
                UPDATE pedidos_corte SET arquivado = 1, arquivado_em = NOW()
                WHERE status IN ('carregado','cancelado') AND arquivado = 0
                  AND updated_at <= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ");
        } catch (Throwable $e) { error_log("[auto-arquivar-corte] " . $e->getMessage()); }

        // ── Limpar notificações antigas ───────────────────────────
        $pdo->query("DELETE FROM notificacoes WHERE lida = 1 AND lida_em <= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $pdo->query("DELETE FROM notificacoes WHERE lida = 0 AND created_at <= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $pdo->query("DELETE FROM audit_log WHERE created_at <= DATE_SUB(NOW(), INTERVAL 90 DAY)");

    } catch (Throwable $e) {
        error_log("[Cron] " . $e->getMessage());
    }
}
