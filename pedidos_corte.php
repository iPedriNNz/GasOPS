<?php
/**
 * pedidos_corte.php — Gestão de Pedidos de Corte
 *
 * Status PF: aguardando_envio → aguardando_fabrica → chegou_fabrica
 *            → [agendado | liberado_carregamento] → em_rota → carregado
 * Status PJ: aguardando_fabrica → chegou_fabrica
 *            → [agendado | liberado_carregamento] → em_rota → carregado
 *
 * Listagem: cards clicáveis, 10 por página, paginação
 * Expedição: pedidos aguardando_envio piscam com prioridade no topo
 * Vendedor:  pedidos chegou_fabrica piscam pedindo agendamento
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}



// Gestor: somente leitura (visualização)
if ($_SESSION['role'] === 'gestor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode editar pedidos de corte.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

$role     = $_SESSION['role'];
$user_id  = $_SESSION['user_id'];
$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';
$is_vend  = $role === 'vendedor';

/* ── Helpers ─────────────────────────────────────────────────── */
function notifCorteRoles(PDO $pdo, string $msg, array $roles, ?int $id = null): void {
    if (empty($roles)) return;
    $ph = implode(',', array_fill(0, count($roles), '?'));
    $s  = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ($ph) AND ativo=1");
    $s->execute($roles);
    $ins = $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem,pedido_corte_id) VALUES (?,?,?)");
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) $ins->execute([$uid, $msg, $id]);
}
function notifCorteUser(PDO $pdo, int $uid, string $msg, ?int $id = null): void {
    try {
        $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem,pedido_corte_id) VALUES (?,?,?)")
            ->execute([$uid, $msg, $id]);
    } catch (Throwable $e) { error_log("[notifCorteUser] " . $e->getMessage()); }
}
function logCorte(PDO $pdo, int $id, string $desc, ?string $campo = null, ?string $ant = null, ?string $novo = null): void {
    try {
        $pdo->prepare("INSERT INTO pedidos_corte_logs (pedido_corte_id,usuario_id,campo,valor_anterior,valor_novo,descricao) VALUES (?,?,?,?,?,?)")
            ->execute([$id, $_SESSION['user_id'] ?? null, $campo, $ant, $novo, $desc]);
    } catch (Throwable $e) { error_log("[logCorte] " . $e->getMessage()); }
}

/* ── Labels e cores de status ────────────────────────────────── */
$STATUS_INFO = [
    'aguardando_envio'      => ['Aguardando envio para fábrica', 'bg-orange-700 text-white',  'fa-box-arrow-up'],
    'aguardando_fabrica'    => ['Aguardando retorno da fábrica', 'bg-slate-600 text-white',   'fa-hourglass-half'],
    'chegou_fabrica'        => ['Voltou da fábrica',            'bg-yellow-500 text-black',  'fa-box-open'],
    'liberado_carregamento' => ['Aguardando carregamento',       'bg-green-600 text-white',   'fa-truck-ramp-box'],
    'agendado'              => ['Agendado para carregamento',    'bg-blue-600 text-white',    'fa-calendar-check'],
    'em_rota'               => ['Em rota para entrega',          'bg-purple-600 text-white',  'fa-truck'],
    'carregado'             => ['Entregue',                      'bg-emerald-600 text-white', 'fa-circle-check'],
    'cancelado'             => ['Cancelado',                     'bg-red-700 text-white',     'fa-ban'],
];

/* ── Exportação CSV / PDF ──────────────────────────────────────── */
if (isset($_GET['exportar'])) {
    $fmt  = $_GET['exportar'];
    $where = ['pc.arquivado = 0']; $prm = [];
    if ($is_vend) { $where[] = 'pc.vendedor_id=?'; $prm[] = $user_id; }
    if (!empty($_GET['tipo'])) { $where[] = 'pc.tipo=?';   $prm[] = $_GET['tipo']; }
    if (!empty($_GET['st']))   { $where[] = 'pc.status=?'; $prm[] = $_GET['st']; }
    if (!empty($_GET['busca'])) {
        $b = '%' . $_GET['busca'] . '%';
        $where[] = '(pc.numero_pedido LIKE ? OR pc.cliente_nome LIKE ?)';
        $prm[] = $b; $prm[] = $b;
    }
    $rows = $pdo->prepare("SELECT pc.*, u.nome AS vnome FROM pedidos_corte pc
                            LEFT JOIN usuarios u ON pc.vendedor_id=u.id
                            WHERE " . implode(' AND ', $where) . " ORDER BY pc.created_at DESC");
    $rows->execute($prm); $rows = $rows->fetchAll();

    if ($fmt === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cortes_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w'); fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID','Nº Pedido','Cliente','Tipo','Vendedor','Status',
                       'Criação','Data Envio Fáb.','Chegada/Retorno Fáb.',
                       'Agendamento','Cadastrado em'], ';');
        foreach ($rows as $r) {
            $chegada = $r['tipo'] === 'PJ' ? $r['data_chegada_fabrica'] : $r['data_retorno_fabrica'];
            fputcsv($out, [
                $r['id'], $r['numero_pedido'], $r['cliente_nome'], $r['tipo'],
                $r['vnome'] ?? $r['vendedor_nome_manual'] ?? '—',
                $STATUS_INFO[$r['status']][0] ?? $r['status'],
                $r['data_criacao_pedido']  ? date('d/m/Y', strtotime($r['data_criacao_pedido']))  : '',
                $r['data_envio_fabrica']   ? date('d/m/Y', strtotime($r['data_envio_fabrica']))   : '',
                $chegada                   ? date('d/m/Y', strtotime($chegada))                   : '',
                $r['data_agendamento']     ? date('d/m/Y', strtotime($r['data_agendamento']))     : '',
                date('d/m/Y H:i', strtotime($r['created_at'])),
            ], ';');
        }
        fclose($out); exit;
    }
    if ($fmt === 'pdf') {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><title>Pedidos de Corte</title>
        <style>body{font-family:Arial;font-size:11px}table{width:100%;border-collapse:collapse}
        th{background:#f1f5f9;padding:5px 7px;border:1px solid #ddd;font-size:10px}
        td{padding:5px 7px;border:1px solid #ddd}
        .pj{color:#0369a1;font-weight:700}.pf{color:#7c3aed;font-weight:700}
        @media print{@page{size:landscape;margin:1cm}}</style></head><body>';
        echo '<h1 style="font-size:14px;margin-bottom:8px">Pedidos de Corte — ' . date('d/m/Y H:i') . '</h1>';
        echo '<table><thead><tr><th>#</th><th>Pedido</th><th>Cliente</th><th>Tipo</th>
              <th>Vendedor</th><th>Status</th><th>Criação</th><th>Chegada/Retorno</th><th>Agendamento</th>
              </tr></thead><tbody>';
        foreach ($rows as $r) {
            $ch = $r['tipo'] === 'PJ' ? $r['data_chegada_fabrica'] : $r['data_retorno_fabrica'];
            echo '<tr><td>' . $r['id'] . '</td><td>' . htmlspecialchars($r['numero_pedido']) . '</td>
            <td>' . htmlspecialchars($r['cliente_nome']) . '</td>
            <td class="' . ($r['tipo']==='PJ'?'pj':'pf') . '">' . $r['tipo'] . '</td>
            <td>' . htmlspecialchars($r['vnome'] ?? $r['vendedor_nome_manual'] ?? '—') . '</td>
            <td>' . ($STATUS_INFO[$r['status']][0] ?? $r['status']) . '</td>
            <td>' . ($r['data_criacao_pedido'] ? date('d/m/Y', strtotime($r['data_criacao_pedido'])) : '—') . '</td>
            <td>' . ($ch ? date('d/m/Y', strtotime($ch)) : '—') . '</td>
            <td>' . ($r['data_agendamento'] ? date('d/m/Y', strtotime($r['data_agendamento'])) : '—') . '</td></tr>';
        }
        echo '</tbody></table><script>window.print();</script></body></html>'; exit;
    }
}

/* ── Restaurar arquivado (admin) ──────────────────────────────── */
if ($is_admin && isset($_POST['restaurar_id'])) {
    $pdo->prepare("UPDATE pedidos_corte SET arquivado=0, arquivado_em=NULL WHERE id=?")
        ->execute([(int)$_POST['restaurar_id']]);
    $_SESSION['toast'] = ['msg' => 'Pedido restaurado.', 'type' => 'success'];
    header('Location: pedidos_corte.php?arquivados'); exit;
}

/* ── POST: ações ─────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cid  = (int)($_POST['corte_id'] ?? 0);
    $acao = $_POST['acao'] ?? '';

    // Excluir (admin)
    if ($acao === 'excluir' && $is_admin && $cid) {
        $pdo->prepare("DELETE FROM pedidos_corte_comentarios WHERE pedido_corte_id=?")->execute([$cid]);
        $pdo->prepare("DELETE FROM pedidos_corte_logs WHERE pedido_corte_id=?")->execute([$cid]);
        $pdo->prepare("DELETE FROM pedidos_corte WHERE id=?")->execute([$cid]);
        audit($pdo, 'corte_excluido', 'pedidos_corte', $cid, 'Excluído pelo admin');
        $_SESSION['toast'] = ['msg' => 'Pedido excluído.', 'type' => 'info'];
        header('Location: pedidos_corte.php'); exit;
    }

    // Enviar para fábrica — PF: expedição preenche data_envio (aguardando_envio → aguardando_fabrica)
    if ($acao === 'enviar_fabrica' && ($is_exped || $is_admin) && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        if ($corte && $corte['tipo'] === 'PF' && $corte['status'] === 'aguardando_envio') {
            $data_envio = $_POST['data_envio_fabrica'] ?? date('Y-m-d');
            $pdo->prepare("UPDATE pedidos_corte SET status='aguardando_fabrica', data_envio_fabrica=? WHERE id=?")
                ->execute([$data_envio, $cid]);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'],
                    "✂️ Corte PF #{$corte['numero_pedido']} ({$corte['cliente_nome']}) foi enviado para a fábrica em " . date('d/m/Y', strtotime($data_envio)) . ".", $cid);
            logCorte($pdo, $cid, "Enviado para fábrica: $data_envio", 'status', 'aguardando_envio', 'aguardando_fabrica');
            audit($pdo, 'corte_enviado_fab', 'pedidos_corte', $cid, "Envio: $data_envio");
            $_SESSION['toast'] = ['msg' => 'Envio para fábrica registrado!', 'type' => 'success'];
        }
        header('Location: detalhes_pedido_corte.php?id=' . $cid); exit;
    }

    // Retorno da fábrica PF (aguardando_fabrica → chegou_fabrica)
    if ($acao === 'retorno_fabrica' && ($is_exped || $is_admin) && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        if ($corte && $corte['tipo'] === 'PF' && $corte['status'] === 'aguardando_fabrica') {
            $data_retorno = $_POST['data_retorno_fabrica'] ?? date('Y-m-d');
            $pdo->prepare("UPDATE pedidos_corte SET status='chegou_fabrica', data_retorno_fabrica=?, notificado_chegada=1 WHERE id=?")
                ->execute([$data_retorno, $cid]);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'],
                    "✂️ Corte PF #{$corte['numero_pedido']} ({$corte['cliente_nome']}) retornou da fábrica! Agende o carregamento.", $cid);
            logCorte($pdo, $cid, "Retorno da fábrica: $data_retorno", 'status', 'aguardando_fabrica', 'chegou_fabrica');
            audit($pdo, 'corte_retorno_fab', 'pedidos_corte', $cid, "Retorno: $data_retorno");
            $_SESSION['toast'] = ['msg' => 'Retorno da fábrica registrado! Vendedor notificado.', 'type' => 'success'];
        }
        header('Location: detalhes_pedido_corte.php?id=' . $cid); exit;
    }

    // Chegada PJ (aguardando_fabrica → chegou_fabrica)
    if ($acao === 'chegada_pj' && ($is_exped || $is_admin) && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        if ($corte && $corte['tipo'] === 'PJ' && $corte['status'] === 'aguardando_fabrica') {
            $dc = $_POST['data_chegada_fabrica'] ?? date('Y-m-d');
            $pdo->prepare("UPDATE pedidos_corte SET data_chegada_fabrica=?, status='chegou_fabrica', notificado_chegada=1 WHERE id=?")
                ->execute([$dc, $cid]);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'],
                    "✂️ Corte PJ #{$corte['numero_pedido']} ({$corte['cliente_nome']}) chegou da fábrica! Agende o carregamento.", $cid);
            logCorte($pdo, $cid, "Chegada PJ: $dc", 'data_chegada_fabrica', null, $dc);
            audit($pdo, 'corte_chegada_pj', 'pedidos_corte', $cid, "Chegada PJ: $dc");
            $_SESSION['toast'] = ['msg' => 'Chegada registrada! Vendedor notificado.', 'type' => 'success'];
        }
        header('Location: detalhes_pedido_corte.php?id=' . $cid); exit;
    }

    // Liberar para carregamento imediato (chegou_fabrica → liberado_carregamento)
    if ($acao === 'liberar' && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        if ($corte && $corte['status'] === 'chegou_fabrica'
            && ($is_admin || ($is_vend && $corte['vendedor_id'] == $user_id))) {
            $pdo->prepare("UPDATE pedidos_corte SET status='liberado_carregamento', agendado_por=?, agendado_em=NOW() WHERE id=?")
                ->execute([$user_id, $cid]);
            notifCorteRoles($pdo, "✂️ Corte #{$corte['numero_pedido']} ({$corte['cliente_nome']}) liberado para carregamento imediato!", ['expedicao', 'admin'], $cid);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'],
                    "✂️ Corte #{$corte['numero_pedido']} ({$corte['cliente_nome']}) liberado para carregamento imediato!", $cid);
            logCorte($pdo, $cid, 'Liberado para carregamento imediato');
            audit($pdo, 'corte_liberado', 'pedidos_corte', $cid, "Liberado para carregamento");
            $_SESSION['toast'] = ['msg' => 'Pedido liberado para carregamento!', 'type' => 'success'];
        }
        header('Location: pedidos_corte.php'); exit;
    }

    // Agendar data de carregamento (chegou_fabrica/liberado_carregamento → agendado)
    if ($acao === 'agendar' && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        $da = $_POST['data_agendamento'] ?? '';
        $can_agendar = $corte && $da && in_array($corte['status'], ['chegou_fabrica', 'liberado_carregamento'])
                      && ($is_admin || $is_exped || ($is_vend && $corte['vendedor_id'] == $user_id && $corte['status'] === 'chegou_fabrica'));

        if ($can_agendar) {
            $pdo->prepare("UPDATE pedidos_corte SET status='agendado', data_agendamento=?, agendado_por=?, agendado_em=NOW() WHERE id=?")
                ->execute([$da, $user_id, $cid]);
            $msg = "✂️ Corte #{$corte['numero_pedido']} ({$corte['cliente_nome']}) agendado para " . date('d/m/Y', strtotime($da)) . ".";
            notifCorteRoles($pdo, $msg, ['expedicao', 'admin'], $cid);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'], $msg, $cid);
            logCorte($pdo, $cid, "Agendado: $da", 'data_agendamento', $corte['data_agendamento'], $da);
            audit($pdo, 'corte_agendado', 'pedidos_corte', $cid, "Agendado: $da");
            $_SESSION['toast'] = ['msg' => 'Agendamento registrado!', 'type' => 'success'];
        }
        header('Location: pedidos_corte.php'); exit;
    }

    // Em rota (agendado/liberado_carregamento -> em_rota) — expedição/admin
    if ($acao === 'em_rota' && ($is_exped || $is_admin) && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        $pode_em_rota = $corte && in_array($corte['status'], ['liberado_carregamento', 'agendado'])
                        && $corte['data_agendamento']
                        && date('Y-m-d', strtotime($corte['data_agendamento'])) <= date('Y-m-d');

        if ($pode_em_rota) {
            $pdo->prepare("UPDATE pedidos_corte SET status='em_rota' WHERE id=?")->execute([$cid]);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'],
                    "✂️ Corte #{$corte['numero_pedido']} ({$corte['cliente_nome']}) saiu para entrega — Em Rota!", $cid);
            
            // Notificar expedição/admin sobre saída
            $notif_msg = "📦 Corte {$corte['tipo']} #{$corte['numero_pedido']} ({$corte['cliente_nome']}) saiu em rota. Data carregamento: " . date('d/m/Y H:i');
            $admins = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ('expedicao','admin') AND ativo=1");
            $admins->execute();
            $insert_notif = $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_corte_id) VALUES (?,?,?)");
            foreach ($admins->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $insert_notif->execute([$uid, $notif_msg, $cid]);
            }
            
            logCorte($pdo, $cid, 'Em rota');
            audit($pdo, 'corte_em_rota', 'pedidos_corte', $cid, "Em rota");
            $_SESSION['toast'] = ['msg' => 'Pedido marcado como Em Rota!', 'type' => 'success'];
        }
        header('Location: pedidos_corte.php'); exit;
    }

    // Carregado/Entregue (em_rota → carregado) — expedição/admin
    if ($acao === 'carregado' && ($is_exped || $is_admin) && $cid) {
        $corte = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $corte = $corte->fetch();
        if ($corte && in_array($corte['status'], ['em_rota', 'liberado_carregamento', 'agendado'])) {
            $pdo->prepare("UPDATE pedidos_corte SET status='carregado', carregado_por=?, carregado_em=NOW() WHERE id=?")
                ->execute([$user_id, $cid]);
            if ($corte['vendedor_id'])
                notifCorteUser($pdo, $corte['vendedor_id'],
                    "✂️ Corte #{$corte['numero_pedido']} ({$corte['cliente_nome']}) foi carregado/entregue!", $cid);
            
            // Notificar expedição/admin sobre carregamento confirmado
            $notif_msg = "✅ Corte {$corte['tipo']} #{$corte['numero_pedido']} ({$corte['cliente_nome']}) confirmado como carregado/entregue. Data: " . date('d/m/Y H:i');
            $admins = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ('expedicao','admin') AND ativo=1");
            $admins->execute();
            $insert_notif = $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_corte_id) VALUES (?,?,?)");
            foreach ($admins->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $insert_notif->execute([$uid, $notif_msg, $cid]);
            }
            
            logCorte($pdo, $cid, 'Carregado/entregue');
            audit($pdo, 'corte_carregado', 'pedidos_corte', $cid, "Carregado");
            $_SESSION['toast'] = ['msg' => 'Pedido marcado como carregado!', 'type' => 'success'];
        }
        header('Location: pedidos_corte.php'); exit;
    }

    // Cancelar (admin)
    if ($acao === 'cancelar' && $is_admin && $cid) {
        $corte = $pdo->prepare("SELECT status FROM pedidos_corte WHERE id=?");
        $corte->execute([$cid]); $old_st = $corte->fetchColumn();
        $pdo->prepare("UPDATE pedidos_corte SET status='cancelado' WHERE id=?")->execute([$cid]);
        logCorte($pdo, $cid, 'Cancelado pelo admin', 'status', $old_st, 'cancelado');
        audit($pdo, 'corte_cancelado', 'pedidos_corte', $cid, 'Cancelado');
        $_SESSION['toast'] = ['msg' => 'Pedido cancelado.', 'type' => 'info'];
        header('Location: pedidos_corte.php'); exit;
    }

    header('Location: pedidos_corte.php'); exit;
}

/* ── Filtros / paginação ─────────────────────────────────────── */
$ver_arquivados = $is_admin && isset($_GET['arquivados']);
$busca          = trim($_GET['busca'] ?? '');
$tipo_filtro    = $_GET['tipo'] ?? 'all';
$st_filtro      = $_GET['st']   ?? 'all';
$pagina         = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina     = 10; // 10 por página conforme solicitado

$where = [$ver_arquivados ? 'pc.arquivado=1' : 'pc.arquivado=0'];
$prms  = [];

if ($is_vend) { $where[] = 'pc.vendedor_id=?'; $prms[] = $user_id; }
if ($tipo_filtro !== 'all') { $where[] = 'pc.tipo=?';   $prms[] = $tipo_filtro; }
if ($st_filtro   !== 'all') { $where[] = 'pc.status=?'; $prms[] = $st_filtro; }
if ($busca !== '') {
    $b = '%' . $busca . '%';
    $where[] = '(pc.numero_pedido LIKE ? OR pc.cliente_nome LIKE ?)';
    $prms[] = $b; $prms[] = $b;
}
$sql_where = 'WHERE ' . implode(' AND ', $where);

$stmt_cnt = $pdo->prepare("SELECT COUNT(*) FROM pedidos_corte pc $sql_where");
$stmt_cnt->execute($prms);
$total   = (int)$stmt_cnt->fetchColumn();
$paginas = max(1, (int)ceil($total / $por_pagina));
$offset  = ($pagina - 1) * $por_pagina;

// Ordenação: prioridade por status
// Expedição vê aguardando_envio primeiro (precisa de ação deles)
// Vendedor  vê chegou_fabrica primeiro  (precisa agendar)
$order_prioridade = ($is_exped || $is_admin)
    ? "CASE pc.status
        WHEN 'aguardando_envio'       THEN 0
        WHEN 'chegou_fabrica'         THEN 1
        WHEN 'liberado_carregamento'  THEN 2
        WHEN 'agendado'               THEN 3
        WHEN 'em_rota'                THEN 4
        WHEN 'aguardando_fabrica'     THEN 5
        ELSE 9 END"
    : "CASE pc.status
        WHEN 'chegou_fabrica'         THEN 0
        WHEN 'liberado_carregamento'  THEN 1
        WHEN 'agendado'               THEN 2
        WHEN 'aguardando_envio'       THEN 3
        WHEN 'aguardando_fabrica'     THEN 4
        ELSE 9 END";

$order_sql = $ver_arquivados
    ? 'pc.arquivado_em DESC'
    : "$order_prioridade, pc.created_at DESC";

$sql = "SELECT pc.*, u.nome AS vnome, u.apelido AS vapelido
        FROM pedidos_corte pc
        LEFT JOIN usuarios u ON pc.vendedor_id = u.id
        $sql_where
        ORDER BY $order_sql
        LIMIT $por_pagina OFFSET $offset";
$stmt = $pdo->prepare($sql); $stmt->execute($prms);
$pedidos = $stmt->fetchAll();

// Contadores para pills
$cnt_q = $pdo->prepare("
    SELECT status, COUNT(*) AS n FROM pedidos_corte pc
    WHERE pc.arquivado=0 " . ($is_vend ? "AND pc.vendedor_id=$user_id" : "") . "
    GROUP BY status");
$cnt_q->execute(); $cnts = [];
foreach ($cnt_q->fetchAll() as $r) $cnts[$r['status']] = (int)$r['n'];

$total_arq = $is_admin
    ? (int)$pdo->query("SELECT COUNT(*) FROM pedidos_corte WHERE arquivado=1")->fetchColumn()
    : 0;

include 'includes/header.php';
?>

<!-- ══ Cabeçalho ═════════════════════════════════════════════════ -->
<div class="flex flex-wrap justify-between items-center gap-3 mb-4">
    <h1 class="text-xl font-black text-yellow-400 flex items-center gap-2">
        <i class="fas fa-scissors"></i>
        <?= $ver_arquivados ? 'Cortes Arquivados' : ($is_vend ? 'Meus Pedidos de Corte' : 'Pedidos de Corte') ?>
    </h1>
    <div class="flex flex-wrap gap-2">
        <?php if (!$ver_arquivados): ?>
        <?php if ($role === 'admin'): ?>
        <a href="/dashboard_cortes.php"
           class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-chart-bar text-yellow-400"></i> Dashboard
        </a>
        <?php endif; ?>
        <a href="pedidos_corte.php?<?= http_build_query(array_merge(array_diff_key($_GET, ['exportar' => '']), ['exportar' => 'csv'])) ?>"
           class="bg-green-800 hover:bg-green-700 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-file-csv"></i> CSV
        </a>
        <a href="pedidos_corte.php?<?= http_build_query(array_merge(array_diff_key($_GET, ['exportar' => '']), ['exportar' => 'pdf'])) ?>"
           target="_blank"
           class="bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
        <?php endif; ?>
        <?php if ($is_admin && $total_arq > 0): ?>
        <a href="pedidos_corte.php?arquivados"
           class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1
                  <?= $ver_arquivados ? 'ring-2 ring-yellow-500' : '' ?>">
            <i class="fas fa-archive"></i> Arquivados
            <span class="bg-gray-600 text-gray-300 rounded-full px-1.5 text-[10px] font-bold ml-0.5"><?= $total_arq ?></span>
        </a>
        <?php endif; ?>
        <?php if ($ver_arquivados): ?>
        <a href="pedidos_corte.php" class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-arrow-left"></i> Ativos
        </a>
        <?php else: ?>
        <?php if (!$is_exped): ?>
        <a href="/cadastro_pedido_corte.php"
           class="btn-primary px-4 py-1.5 rounded-lg text-sm font-bold hover:opacity-90 flex items-center gap-1">
            <i class="fas fa-plus"></i> Novo Corte
        </a>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ══ Filtros pill ════════════════════════════════════════════════ -->
<?php if (!$ver_arquivados): ?>
<div class="flex flex-wrap gap-2 items-center mb-5">
    <!-- Busca -->
    <form method="GET" class="flex gap-2 flex-1 min-w-[200px] max-w-xs">
        <div class="relative flex-1">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
            <input type="text" name="busca" value="<?= htmlspecialchars($busca) ?>"
                   placeholder="Nº pedido, cliente..."
                   class="w-full bg-gray-800 border border-gray-700 rounded-xl pl-8 pr-3 py-1.5 text-sm focus:border-yellow-500 focus:outline-none">
            <?php if ($tipo_filtro !== 'all'): ?><input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo_filtro) ?>"><?php endif; ?>
            <?php if ($st_filtro   !== 'all'): ?><input type="hidden" name="st"   value="<?= htmlspecialchars($st_filtro) ?>"><?php endif; ?>
        </div>
        <button type="submit" class="btn-primary px-3 py-1.5 rounded-xl text-sm font-bold shrink-0"><i class="fas fa-search"></i></button>
    </form>

    <div class="h-5 w-px bg-gray-700 hidden sm:block"></div>

    <!-- Tipo PJ/PF -->
    <?php foreach (['all' => 'Todos', 'PJ' => 'PJ', 'PF' => 'PF'] as $v => $l): ?>
    <a href="?busca=<?= urlencode($busca) ?>&tipo=<?= $v ?>&st=<?= urlencode($st_filtro) ?>"
       class="px-3 py-1.5 rounded-full text-xs font-semibold transition border
              <?= $tipo_filtro === $v
                  ? 'bg-yellow-500 text-black border-yellow-500'
                  : 'bg-gray-800 text-gray-400 border-gray-700 hover:border-yellow-600 hover:text-gray-200' ?>">
        <?= $l ?>
    </a>
    <?php endforeach; ?>

    <div class="h-5 w-px bg-gray-700 hidden sm:block"></div>

    <!-- Status pills -->
    <?php
    $pills = [
        'all'                   => ['Todos',              array_sum($cnts),                           null],
        'aguardando_envio'      => ['Ag. Envio',          $cnts['aguardando_envio']       ?? 0,  'text-orange-400'],
        'aguardando_fabrica'    => ['Ag. Retorno',        $cnts['aguardando_fabrica']     ?? 0,  'text-slate-400'],
        'chegou_fabrica'        => ['Chegou',             $cnts['chegou_fabrica']         ?? 0,  'text-yellow-400'],
        'liberado_carregamento' => ['Liberado',           $cnts['liberado_carregamento']  ?? 0,  'text-green-400'],
        'agendado'              => ['Agendado',           $cnts['agendado']               ?? 0,  'text-blue-400'],
        'em_rota'               => ['Em Rota',            $cnts['em_rota']                ?? 0,  'text-purple-400'],
        'carregado'             => ['Carregado',          $cnts['carregado']              ?? 0,  'text-emerald-400'],
    ];
    foreach ($pills as $v => [$l, $n, $cor]):
        $ativo   = $st_filtro === $v;
        // Pulsa para expedição: aguardando_envio; para vendedor: chegou_fabrica
        $urgente = (($is_exped || $is_admin) && $v === 'aguardando_envio' && $n > 0)
                || ($is_vend && $v === 'chegou_fabrica' && $n > 0);
    ?>
    <a href="?busca=<?= urlencode($busca) ?>&tipo=<?= urlencode($tipo_filtro) ?>&st=<?= $v ?>"
       class="px-3 py-1.5 rounded-full text-xs font-semibold transition border flex items-center gap-1
              <?= $ativo
                  ? 'bg-yellow-500 text-black border-yellow-500'
                  : ($urgente ? 'bg-yellow-950 text-yellow-400 border-yellow-700 blink-urgent' : 'bg-gray-800 text-gray-400 border-gray-700 hover:border-yellow-600 hover:text-gray-200') ?>">
        <?= $l ?>
        <span class="<?= $ativo ? 'bg-black/20' : 'bg-gray-700' ?> rounded-full px-1.5 text-[10px] font-bold"><?= $n ?></span>
    </a>
    <?php endforeach; ?>

    <?php if ($busca || $tipo_filtro !== 'all' || $st_filtro !== 'all'): ?>
    <a href="pedidos_corte.php" class="text-gray-500 hover:text-gray-300 text-xs flex items-center gap-1 transition">
        <i class="fas fa-xmark"></i> Limpar
    </a>
    <?php endif; ?>

    <span class="text-gray-600 text-xs ml-auto"><?= $total ?> registro<?= $total != 1 ? 's' : '' ?></span>
</div>
<?php else: ?>
<form method="GET" class="flex gap-2 mb-5">
    <input type="hidden" name="arquivados" value="">
    <div class="relative flex-1 max-w-xs">
        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
        <input type="text" name="busca" value="<?= htmlspecialchars($busca) ?>"
               placeholder="Buscar arquivados..."
               class="w-full bg-gray-800 border border-gray-700 rounded-xl pl-8 pr-3 py-1.5 text-sm focus:border-yellow-500 focus:outline-none">
    </div>
    <button type="submit" class="btn-primary px-3 py-1.5 rounded-xl text-sm font-bold"><i class="fas fa-search"></i></button>
    <span class="text-gray-600 text-xs self-center ml-2"><?= $total ?> registro<?= $total != 1 ? 's' : '' ?></span>
</form>
<?php endif; ?>

<!-- ══ Cards ═════════════════════════════════════════════════════ -->
<?php if (empty($pedidos)): ?>
<div class="glass-card text-center py-16 rounded-2xl">
    <i class="fas fa-scissors text-5xl text-gray-700 mb-4"></i>
    <p class="text-gray-400 text-base font-medium">
        <?= $ver_arquivados ? 'Nenhum pedido arquivado.' : 'Nenhum pedido de corte encontrado.' ?>
    </p>
    <?php if (!$ver_arquivados): ?>
    <a href="/cadastro_pedido_corte.php" class="inline-flex items-center gap-2 mt-4 btn-primary px-5 py-2 rounded-xl text-sm font-bold">
        <i class="fas fa-plus"></i> Novo Pedido de Corte
    </a>
    <?php endif; ?>
</div>
<?php else: ?>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" id="cortes-grid">
<?php foreach ($pedidos as $p):
    [$st_label, $st_class, $st_icon] = $STATUS_INFO[$p['status']] ?? ['?', 'bg-gray-600 text-white', 'fa-circle'];
    $vnome        = $p['vapelido'] ?: $p['vnome'] ?: '—';
    $data_chegada = $p['tipo'] === 'PJ' ? $p['data_chegada_fabrica'] : $p['data_retorno_fabrica'];
    $dias_aguard  = ($p['status'] === 'chegou_fabrica' && $data_chegada)
                    ? (int)((strtotime('today') - strtotime($data_chegada)) / 86400) : null;

    // Pulsa: expedição vê aguardando_envio; vendedor vê chegou_fabrica
    $pulsa_exped = ($is_exped || $is_admin) && $p['status'] === 'aguardando_envio';
    $pulsa_vend  = $is_vend && $p['status'] === 'chegou_fabrica';
    $pulsa       = $pulsa_exped || $pulsa_vend;

    $border = $pulsa ? 'border-orange-500 blink-urgent' : 'border-gray-700 hover:border-yellow-500';
?>
<div class="glass-card border-2 <?= $border ?> rounded-2xl flex flex-col transition group">

    <!-- Card clicável para detalhes -->
    <a href="/detalhes_pedido_corte.php?id=<?= $p['id'] ?>" class="block p-4 flex-1">
        <!-- Tipo + Status -->
        <div class="flex items-center gap-2 mb-2 flex-wrap">
            <span class="text-[11px] font-black px-2 py-0.5 rounded-full
                         <?= $p['tipo'] === 'PJ'
                             ? 'bg-sky-900 text-sky-300 border border-sky-800'
                             : 'bg-purple-900 text-purple-300 border border-purple-800' ?>">
                Corte <?= $p['tipo'] ?>
            </span>
            <span class="status-badge <?php
                if ($pulsa) echo 'error';
                elseif (strpos($p['status'] ?? '', 'chegou') !== false) echo 'warning';
                elseif (strpos($p['status'] ?? '', 'carregado') !== false) echo 'success';
                else echo 'info';
            ?> text-[11px]">
                <i class="fas <?= $st_icon ?> text-[9px]"></i><?= $st_label ?>
            </span>
        </div>
        <!-- Número + Cliente -->
        <p class="font-black text-base text-white group-hover:text-yellow-400 transition">
            #<?= htmlspecialchars($p['numero_pedido']) ?>
        </p>
        <p class="text-gray-400 text-sm truncate"><?= htmlspecialchars($p['cliente_nome']) ?></p>
        <!-- Vendedor -->
        <p class="text-gray-500 text-xs mt-1 flex items-center gap-1">
            <i class="fas fa-user text-gray-600 w-3.5"></i><?= htmlspecialchars($vnome) ?>
        </p>

        <!-- Datas estruturadas — cada linha tem label + valor sempre visível -->
        <div class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1.5 text-xs border-t border-gray-700/60 pt-2.5">
            <!-- Cadastro — sempre exibe -->
            <div class="flex flex-col">
                <span class="text-gray-600 font-medium uppercase tracking-wide" style="font-size:9px">Cadastro</span>
                <span class="text-gray-300 font-semibold">
                    <?= $p['data_criacao_pedido'] ? date('d/m/Y', strtotime($p['data_criacao_pedido'])) : '—' ?>
                </span>
            </div>

            <?php if ($p['tipo'] === 'PF'): ?>
            <!-- Envio (PF) -->
            <div class="flex flex-col">
                <span class="text-gray-600 font-medium uppercase tracking-wide" style="font-size:9px">Envio Fáb.</span>
                <span class="<?= $p['data_envio_fabrica'] ? 'text-orange-300 font-semibold' : 'text-gray-600' ?>">
                    <?= $p['data_envio_fabrica'] ? date('d/m/Y', strtotime($p['data_envio_fabrica'])) : '—' ?>
                </span>
            </div>
            <!-- Retorno (PF) -->
            <div class="flex flex-col">
                <span class="text-gray-600 font-medium uppercase tracking-wide" style="font-size:9px">Retorno Fáb.</span>
                <span class="<?= $p['data_retorno_fabrica'] ? 'text-yellow-300 font-semibold' : 'text-gray-600' ?>">
                    <?= $p['data_retorno_fabrica'] ? date('d/m/Y', strtotime($p['data_retorno_fabrica'])) : '—' ?>
                    <?php if ($dias_aguard !== null && $dias_aguard > 0): ?>
                    <span class="text-red-400 font-bold ml-0.5">(<?= $dias_aguard ?>d)</span>
                    <?php endif; ?>
                </span>
            </div>
            <?php else: ?>
            <!-- Chegada (PJ) -->
            <div class="flex flex-col">
                <span class="text-gray-600 font-medium uppercase tracking-wide" style="font-size:9px">Chegada Fáb.</span>
                <span class="<?= $p['data_chegada_fabrica'] ? 'text-yellow-300 font-semibold' : 'text-gray-600' ?>">
                    <?= $p['data_chegada_fabrica'] ? date('d/m/Y', strtotime($p['data_chegada_fabrica'])) : '—' ?>
                    <?php if ($dias_aguard !== null && $dias_aguard > 0): ?>
                    <span class="text-red-400 font-bold ml-0.5">(<?= $dias_aguard ?>d)</span>
                    <?php endif; ?>
                </span>
            </div>
            <?php endif; ?>

            <!-- Entrega / Agendamento -->
            <div class="flex flex-col">
                <span class="text-gray-600 font-medium uppercase tracking-wide" style="font-size:9px">Entrega</span>
                <span class="<?= ($p['data_agendamento'] || $p['carregado_em']) ? 'text-blue-300 font-semibold' : 'text-gray-600' ?>">
                    <?php
                    if ($p['carregado_em'])       echo date('d/m/Y', strtotime($p['carregado_em']));
                    elseif ($p['data_agendamento']) echo date('d/m/Y', strtotime($p['data_agendamento']));
                    else                           echo '—';
                    ?>
                </span>
            </div>
        </div>
        <!-- Aviso urgente -->
        <?php if ($pulsa_exped): ?>
        <p class="mt-2 text-orange-400 text-xs font-bold flex items-center gap-1">
            <i class="fas fa-triangle-exclamation"></i> Aguardando envio para fábrica
        </p>
        <?php elseif ($pulsa_vend): ?>
        <p class="mt-2 text-yellow-400 text-xs font-bold flex items-center gap-1">
            <i class="fas fa-triangle-exclamation"></i> Material chegou — agende ou libere!
        </p>
        <?php endif; ?>
    </a>

    <!-- Ações rápidas -->
    <div class="px-4 pb-3 border-t border-gray-700/60 pt-3 flex flex-wrap gap-1.5 items-center"
         x-data="{ showAg: false }">

        <?php if ($ver_arquivados && $is_admin): ?>
        <form method="POST">
            <input type="hidden" name="restaurar_id" value="<?= $p['id'] ?>">
            <button type="submit" class="bg-blue-800 hover:bg-blue-700 text-blue-300 px-2.5 py-1 rounded-lg text-xs font-medium transition">
                <i class="fas fa-rotate-left mr-1"></i>Restaurar
            </button>
        </form>

        <?php else: ?>

        <!-- Expedição: enviar para fábrica (PF aguardando_envio) -->
        <?php if ($p['status'] === 'aguardando_envio' && $p['tipo'] === 'PF' && ($is_exped || $is_admin)): ?>
        <form method="POST" action="pedidos_corte.php" class="flex items-center gap-1">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="enviar_fabrica">
            <input type="date" name="data_envio_fabrica" value="<?= date('Y-m-d') ?>" required
                   class="bg-gray-900 border border-orange-700 rounded-lg px-2 py-1 text-xs focus:outline-none text-white w-32">
            <button type="submit" class="bg-orange-700 hover:bg-orange-600 text-white px-2.5 py-1 rounded-lg text-xs font-bold transition whitespace-nowrap">
                <i class="fas fa-box-arrow-up mr-1"></i>Enviar
            </button>
        </form>

        <!-- Expedição: registrar chegada PJ -->
        <?php elseif ($p['status'] === 'aguardando_fabrica' && $p['tipo'] === 'PJ' && ($is_exped || $is_admin)): ?>
        <form method="POST" action="pedidos_corte.php" class="flex items-center gap-1">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="chegada_pj">
            <input type="date" name="data_chegada_fabrica" value="<?= date('Y-m-d') ?>" required
                   class="bg-gray-900 border border-sky-700 rounded-lg px-2 py-1 text-xs focus:outline-none text-white w-32">
            <button type="submit" class="bg-sky-700 hover:bg-sky-600 text-white px-2.5 py-1 rounded-lg text-xs font-bold transition whitespace-nowrap">
                <i class="fas fa-box-open mr-1"></i>Chegou
            </button>
        </form>

        <!-- Expedição: retorno da fábrica PF -->
        <?php elseif ($p['status'] === 'aguardando_fabrica' && $p['tipo'] === 'PF' && ($is_exped || $is_admin)): ?>
        <form method="POST" action="pedidos_corte.php" class="flex items-center gap-1">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="retorno_fabrica">
            <input type="date" name="data_retorno_fabrica" value="<?= date('Y-m-d') ?>" required
                   class="bg-gray-900 border border-purple-700 rounded-lg px-2 py-1 text-xs focus:outline-none text-white w-32">
            <button type="submit" class="bg-purple-700 hover:bg-purple-600 text-white px-2.5 py-1 rounded-lg text-xs font-bold transition whitespace-nowrap">
                <i class="fas fa-box-open mr-1"></i>Retornou
            </button>
        </form>

        <!-- Vendedor/Admin: chegou_fabrica → liberar ou agendar -->
        <?php elseif ($p['status'] === 'chegou_fabrica' && ($is_admin || ($is_vend && $p['vendedor_id'] == $user_id))): ?>
        <form method="POST" action="pedidos_corte.php" class="flex items-center gap-1">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="liberar">
            <button type="submit" class="bg-green-800 hover:bg-green-700 text-green-300 px-2.5 py-1 rounded-lg text-xs font-medium transition whitespace-nowrap">
                <i class="fas fa-truck-ramp-box mr-1"></i>Liberação p/ carga
            </button>
        </form>
        <button @click="showAg=!showAg" class="bg-blue-800 hover:bg-blue-700 text-blue-300 px-2.5 py-1 rounded-lg text-xs font-medium transition">
            <i class="fas fa-calendar-plus"></i> Agendar data
        </button>
        <div x-show="showAg" x-transition class="w-full mt-1">
            <form method="POST" action="pedidos_corte.php" class="flex gap-1">
                <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
                <input type="hidden" name="acao" value="agendar">
                <input type="date" name="data_agendamento" min="<?= date('Y-m-d') ?>" required
                       class="flex-1 bg-gray-900 border border-blue-700 rounded-lg px-2 py-1 text-xs focus:outline-none text-white">
                <button type="submit" class="btn-primary px-2.5 py-1 rounded-lg text-xs font-bold"><i class="fas fa-check"></i></button>
            </form>
        </div>

        <!-- Expedição/Admin vai poder colocar data de carregamento no passo liberado -->
        <?php elseif ($p['status'] === 'liberado_carregamento' && ($is_exped || $is_admin)): ?>
        <?php if (!$p['data_agendamento']): ?>
        <form method="POST" action="pedidos_corte.php" class="flex items-center gap-1">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="agendar">
            <input type="date" name="data_agendamento" min="<?= date('Y-m-d') ?>" required
                   class="bg-gray-900 border border-blue-700 rounded-lg px-2 py-1 text-xs focus:outline-none text-white">
            <button type="submit" class="btn-primary px-2.5 py-1 rounded-lg text-xs font-bold"><i class="fas fa-calendar-plus"></i> Definir carga</button>
        </form>
        <?php elseif (date('Y-m-d', strtotime($p['data_agendamento'])) <= date('Y-m-d')): ?>
        <form method="POST" action="pedidos_corte.php">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="em_rota">
            <button type="submit" class="bg-purple-800 hover:bg-purple-700 text-purple-300 px-2.5 py-1 rounded-lg text-xs font-medium transition whitespace-nowrap">
                <i class="fas fa-truck mr-1"></i>Em Rota (carregamento previsto hoje)
            </button>
        </form>
        <?php else: ?>
        <div class="text-xs text-gray-300 bg-gray-900 border border-blue-700 rounded-lg px-2 py-1">Agendado para <?= date('d/m/Y', strtotime($p['data_agendamento'])) ?></div>
        <?php endif; ?>

        <!-- Expedição/Admin: agendado -> em_rota quando data chegar -->
        <?php elseif ($p['status'] === 'agendado' && ($is_exped || $is_admin)): ?>
        <?php if ($p['data_agendamento'] && date('Y-m-d', strtotime($p['data_agendamento'])) <= date('Y-m-d')): ?>
        <form method="POST" action="pedidos_corte.php">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="em_rota">
            <button type="submit" class="bg-purple-800 hover:bg-purple-700 text-purple-300 px-2.5 py-1 rounded-lg text-xs font-medium transition whitespace-nowrap">
                <i class="fas fa-truck mr-1"></i>Em Rota
            </button>
        </form>
        <?php else: ?>
        <div class="text-xs text-gray-300 bg-gray-900 border border-blue-700 rounded-lg px-2 py-1">Agendado para <?= date('d/m/Y', strtotime($p['data_agendamento'] ?? '')) ?></div>
        <?php endif; ?>

        <!-- Expedição: carregado -->
        <?php elseif ($p['status'] === 'em_rota' && ($is_exped || $is_admin)): ?>
        <form method="POST" action="pedidos_corte.php">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="carregado">
            <button type="submit"
                    onclick="return confirm('Confirmar entrega do pedido #<?= htmlspecialchars($p['numero_pedido']) ?>?')"
                    class="bg-emerald-800 hover:bg-emerald-700 text-emerald-300 px-2.5 py-1 rounded-lg text-xs font-medium transition whitespace-nowrap">
                <i class="fas fa-circle-check mr-1"></i>Entregue
            </button>
        </form>
        <?php endif; ?>

        <!-- Botão detalhes (sempre) -->
        <a href="/detalhes_pedido_corte.php?id=<?= $p['id'] ?>"
           class="ml-auto bg-gray-700 hover:bg-gray-600 text-gray-300 px-2.5 py-1 rounded-lg text-xs font-medium transition">
            <i class="fas fa-eye"></i>
        </a>

        <?php if ($is_admin && !in_array($p['status'], ['carregado', 'cancelado'])): ?>
        <form method="POST" action="pedidos_corte.php">
            <input type="hidden" name="corte_id" value="<?= $p['id'] ?>">
            <input type="hidden" name="acao" value="cancelar">
            <button type="submit" onclick="return confirm('Cancelar pedido?')"
                    class="bg-red-900/60 hover:bg-red-800 text-red-400 px-2 py-1 rounded-lg text-xs transition">
                <i class="fas fa-ban"></i>
            </button>
        </form>
        <?php endif; ?>

        <?php endif; /* fim !ver_arquivados */ ?>
    </div>
</div>
<?php endforeach; ?>
</div>

<!-- Paginação -->
<?php if ($paginas > 1): ?>
<div class="flex justify-center gap-2 mt-5">
    <?php if ($pagina > 1): ?>
    <a href="?<?= http_build_query(array_merge(array_diff_key($_GET, ['pagina' => '']), ['pagina' => $pagina - 1])) ?>"
       class="px-3 py-1.5 bg-gray-800 hover:bg-gray-700 text-gray-400 rounded-lg text-sm transition">
        <i class="fas fa-chevron-left"></i>
    </a>
    <?php endif; ?>
    <?php for ($pg = max(1, $pagina - 2); $pg <= min($paginas, $pagina + 2); $pg++): ?>
    <a href="?<?= http_build_query(array_merge(array_diff_key($_GET, ['pagina' => '']), ['pagina' => $pg])) ?>"
       class="px-3 py-1.5 rounded-lg text-sm font-medium transition
              <?= $pg === $pagina ? 'bg-yellow-600 text-white' : 'bg-gray-800 hover:bg-gray-700 text-gray-400' ?>">
        <?= $pg ?>
    </a>
    <?php endfor; ?>
    <?php if ($pagina < $paginas): ?>
    <a href="?<?= http_build_query(array_merge(array_diff_key($_GET, ['pagina' => '']), ['pagina' => $pagina + 1])) ?>"
       class="px-3 py-1.5 bg-gray-800 hover:bg-gray-700 text-gray-400 rounded-lg text-sm transition">
        <i class="fas fa-chevron-right"></i>
    </a>
    <?php endif; ?>
    <span class="text-gray-600 text-xs self-center ml-2">Página <?= $pagina ?> de <?= $paginas ?></span>
</div>
<?php endif; ?>

<?php endif; ?>

<?php include 'includes/footer.php'; ?>
