<?php
// includes/config.php — Configuração central da aplicação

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

// ─── Carregar variáveis de ambiente do .env ──────────────────
function loadEnv(string $path = __DIR__ . '/../.env'): void {
    if (!file_exists($path)) return;

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with($line, '#')) continue;
        if (strpos($line, '=') === false) continue;

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // Remove aspas se existirem
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }

        if (!isset($_ENV[$key])) $_ENV[$key] = $value;
        if (!isset($_SERVER[$key])) $_SERVER[$key] = $value;
    }
}

loadEnv();

// ─── Banco de Dados (lê de .env ou usa padrão) ────────────────
define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'pedidos');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');

// ─── SMTP (MailerSend, lê de .env ou usa padrão) ──────────────
define('SMTP_HOST', $_ENV['SMTP_HOST'] ?? 'smtp.mailersend.net');
define('SMTP_PORT', $_ENV['SMTP_PORT'] ?? 587);
define('SMTP_USER', $_ENV['SMTP_USER'] ?? '');
define('SMTP_PASS', $_ENV['SMTP_PASS'] ?? '');
define('SMTP_FROM', $_ENV['SMTP_FROM'] ?? '');
define('SMTP_NAME', $_ENV['SMTP_NAME'] ?? 'Gasômetro Madeiras');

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

        // ── Auto-entregar pedidos em_rota respeitando fim de semana ──
        // Sexta → finaliza na segunda; Sábado → finaliza na segunda; demais → +1 dia
        $hoje_dow = (int)date('N'); // 1=seg … 7=dom
        // Só roda a auto-entrega em dias úteis (seg-sex)
        if ($hoje_dow <= 5) {
            // data_fechamento que já passou do prazo de finalização
            // Sex(5) → prazo = data+3; Sab(6) → data+2; outros → data+1
            $pdo->query("
                UPDATE pedidos
                SET status = 'entregue', hora_entrega = NOW()
                WHERE status = 'em_rota'
                  AND arquivado = 0
                  AND (
                    -- gerado sexta: finaliza na segunda (3 dias depois)
                    (DAYOFWEEK(data_fechamento) = 6 AND CURDATE() >= DATE_ADD(data_fechamento, INTERVAL 3 DAY))
                    OR
                    -- gerado sábado: finaliza na segunda (2 dias depois)
                    (DAYOFWEEK(data_fechamento) = 7 AND CURDATE() >= DATE_ADD(data_fechamento, INTERVAL 2 DAY))
                    OR
                    -- demais dias: finaliza no dia seguinte
                    (DAYOFWEEK(data_fechamento) NOT IN (6,7) AND CURDATE() >= DATE_ADD(data_fechamento, INTERVAL 1 DAY))
                  )
            ");
        }

        // Pedidos de corte: em_rota → carregado (mesma lógica de fim de semana)
        try {
            $pdo->query("
                UPDATE pedidos_corte
                SET status = 'carregado',
                    carregado_em = NOW()
                WHERE status = 'em_rota'
                  AND arquivado = 0
                  AND updated_at <= DATE_SUB(NOW(), INTERVAL 1 DAY)
            ");
        } catch (Throwable $e) { error_log("[auto-corte-em_rota] " . $e->getMessage()); }

        // Substituir a query acima pelo bloco com fim de semana:
        try {
            if ($hoje_dow <= 5) {
                $pdo->query("
                    UPDATE pedidos_corte
                    SET status = 'carregado', carregado_em = NOW()
                    WHERE status = 'em_rota'
                      AND arquivado = 0
                      AND (
                        (DAYOFWEEK(DATE(updated_at)) = 6 AND CURDATE() >= DATE_ADD(DATE(updated_at), INTERVAL 3 DAY))
                        OR
                        (DAYOFWEEK(DATE(updated_at)) = 7 AND CURDATE() >= DATE_ADD(DATE(updated_at), INTERVAL 2 DAY))
                        OR
                        (DAYOFWEEK(DATE(updated_at)) NOT IN (6,7) AND CURDATE() >= DATE_ADD(DATE(updated_at), INTERVAL 1 DAY))
                      )
                ");
            }
        } catch (Throwable $e) { error_log("[auto-corte-em_rota-fds] " . $e->getMessage()); }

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
