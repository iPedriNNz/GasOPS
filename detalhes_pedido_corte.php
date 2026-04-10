<?php
/**
 * detalhes_pedido_corte.php
 *
 * Trilha interativa:
 *  - Cada bolinha corresponde a UMA ação específica
 *  - Bolinha ativa = próxima etapa a ser feita
 *  - Expedição/Admin clicam para avançar
 *  - Bolinhas com data abrem modal Alpine.js
 *  - Bolinhas sem data fazem POST direto com confirm()
 *
 * Status PJ: aguardando_fabrica → chegou_fabrica → [agendado|liberado] → em_rota → carregado
 * Status PF: aguardando_envio → aguardando_fabrica → chegou_fabrica → [agendado|liberado] → em_rota → carregado
 *
 * "Em Rota" colocado pela expedição/admin
 * "Entregue/Carregado" automático após 24h em rota (via config.php cron)
 *   — mas expedição também pode marcar manualmente
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

$id      = (int)($_GET['id'] ?? 0);
$role    = $_SESSION['role'];
$user_id = $_SESSION['user_id'];
if ($id <= 0) { header('Location: pedidos_corte.php'); exit; }

$return_url = $_GET['return_url'] ?? 'pedidos_corte.php';

$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';
$is_vend  = $role === 'vendedor';
$pode_trilha = $is_exped || $is_admin; // somente exped/admin operam a trilha

/* ── Helpers ─────────────────────────────────────────────────── */
function loadCorte(PDO $pdo, int $id): ?array {
    $s = $pdo->prepare("
        SELECT pc.*,
               u.nome AS vnome, u.apelido AS vapelido, u.email AS vemail,
               ua.nome AS agendado_por_nome,
               uc.nome AS carregado_por_nome
        FROM pedidos_corte pc
        LEFT JOIN usuarios u  ON pc.vendedor_id  = u.id
        LEFT JOIN usuarios ua ON pc.agendado_por = ua.id
        LEFT JOIN usuarios uc ON pc.carregado_por = uc.id
        WHERE pc.id = ?");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function notifUser(PDO $pdo, int $uid, string $msg, int $corte_id): void {
    try {
        $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem,pedido_corte_id) VALUES (?,?,?)")
            ->execute([$uid, $msg, $corte_id]);
    } catch (Throwable $e) {}
}
function notifRoles(PDO $pdo, string $msg, array $roles, int $corte_id): void {
    $ph = implode(',', array_fill(0, count($roles), '?'));
    $s  = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ($ph) AND ativo=1");
    $s->execute($roles);
    $ins = $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem,pedido_corte_id) VALUES (?,?,?)");
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) $ins->execute([$uid, $msg, $corte_id]);
}
function logC(PDO $pdo, int $id, string $desc, ?string $campo=null, ?string $ant=null, ?string $novo=null): void {
    try {
        $pdo->prepare("INSERT INTO pedidos_corte_logs (pedido_corte_id,usuario_id,campo,valor_anterior,valor_novo,descricao) VALUES (?,?,?,?,?,?)")
            ->execute([$id, $_SESSION['user_id'] ?? null, $campo, $ant, $novo, $desc]);
    } catch (Throwable $e) {}
}

$c = loadCorte($pdo, $id);
if (!$c) {
    $_SESSION['toast'] = ['msg'=>'Pedido não encontrado.','type'=>'error'];
    header('Location: pedidos_corte.php'); exit;
}
// Vendedor só vê os próprios
if ($is_vend && $c['vendedor_id'] != $user_id) { header('Location: pedidos_corte.php'); exit; }

// Gestor: somente leitura
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode editar pedidos de corte.', 'type' => 'warning'];
    header('Location: detalhes_pedido_corte.php?id=' . $id); exit;
}

/* ── POST: todas as ações ─────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = trim($_POST['acao'] ?? '');

    // ── Comentário ──────────────────────────────────────────────
    if ($acao === 'comentar') {
        $txt = trim($_POST['comentario'] ?? '');
        if ($txt) {
            $pdo->prepare("INSERT INTO pedidos_corte_comentarios (pedido_corte_id,usuario_id,texto) VALUES (?,?,?)")
                ->execute([$id, $user_id, $txt]);
            $_SESSION['toast'] = ['msg'=>'Comentário adicionado.','type'=>'success'];
        }
        header('Location: detalhes_pedido_corte.php?id='.$id); exit;
    }

    // ── Salvar observações e data de agendamento (vendedor) ────────
    if ($acao === 'salvar_obs_vendedor' && $is_vend && $c['vendedor_id'] == $user_id) {
        $obs = trim($_POST['observacoes'] ?? '');
        $data_ag = $_POST['data_agendamento'] ?? null;
        
        $changes = [];
        if ($obs !== $c['observacoes']) $changes[] = "Observação alterada";
        if ($data_ag && $data_ag !== $c['data_agendamento']) {
            $changes[] = "Data de agendamento alterada: " . date('d/m/Y', strtotime($data_ag));
        }
        
        $pdo->prepare("UPDATE pedidos_corte SET observacoes=?, data_agendamento=? WHERE id=?")
            ->execute([$obs, $data_ag, $id]);
        
        $msg = !empty($changes) ? implode('; ', $changes) : 'Sem alterações';
        logC($pdo, $id, 'Vendedor editou: ' . $msg);
        audit($pdo, 'corte_obs_vendedor', 'pedidos_corte', $id, $msg);
        
        $_SESSION['toast'] = ['msg'=>'Pedido atualizado com sucesso!','type'=>'success'];
        header('Location: detalhes_pedido_corte.php?id='.$id); exit;
    }

    // ── Excluir (admin) ──────────────────────────────────────────
    if ($acao === 'excluir' && $is_admin) {
        $pdo->prepare("DELETE FROM pedidos_corte_comentarios WHERE pedido_corte_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM pedidos_corte_logs       WHERE pedido_corte_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM pedidos_corte WHERE id=?")->execute([$id]);
        audit($pdo, 'corte_excluido', 'pedidos_corte', $id, 'Excluído pelo admin');
        $_SESSION['toast'] = ['msg'=>'Pedido excluído.','type'=>'info'];
        header('Location: pedidos_corte.php'); exit;
    }

    // ── Salvar edição (admin) ────────────────────────────────────
    if ($acao === 'salvar_edicao' && $is_admin) {
        $np  = trim($_POST['edit_numero_pedido']   ?? '');
        $cn  = trim($_POST['edit_cliente_nome']    ?? '');
        $obs = trim($_POST['edit_observacoes']     ?? '');
        $tp  = in_array($_POST['edit_tipo'] ?? '', ['PJ','PF']) ? $_POST['edit_tipo'] : $c['tipo'];
        $vid = (int)($_POST['edit_vendedor_id']    ?? $c['vendedor_id']);
        $dcp = $_POST['edit_data_criacao_pedido']  ?? null;
        $def = $_POST['edit_data_envio_fabrica']   ?? null;
        $dch = $_POST['edit_data_chegada_fabrica'] ?? null;
        $drt = $_POST['edit_data_retorno_fabrica'] ?? null;
        $dag = $_POST['edit_data_agendamento']     ?? null;
        $nst_opts = ['aguardando_envio','aguardando_fabrica','chegou_fabrica',
                     'liberado_carregamento','agendado','em_rota','carregado','cancelado'];
        $nst = in_array($_POST['edit_status'] ?? '', $nst_opts) ? $_POST['edit_status'] : $c['status'];
        if ($np && $cn) {
            $pdo->prepare("UPDATE pedidos_corte SET
                numero_pedido=?, cliente_nome=?, tipo=?, vendedor_id=?, status=?,
                data_criacao_pedido=?, data_envio_fabrica=?, data_chegada_fabrica=?,
                data_retorno_fabrica=?, data_agendamento=?, observacoes=?
                WHERE id=?")
                ->execute([
                    $np, $cn, $tp, $vid, $nst,
                    $dcp ?: null, $def ?: null, $dch ?: null,
                    $drt ?: null, $dag ?: null, $obs, $id
                ]);
            logC($pdo, $id, 'Editado pelo admin');
            audit($pdo, 'corte_editado', 'pedidos_corte', $id, 'Editado pelo admin');
            $_SESSION['toast'] = ['msg'=>'Pedido atualizado!','type'=>'success'];
        }
        $c = loadCorte($pdo, $id);
        header('Location: detalhes_pedido_corte.php?id='.$id); exit;
    }

    // ── Ações da trilha — apenas expedição/admin ─────────────────
    if (!$pode_trilha && !in_array($acao, ['liberar','agendar'])) {
        header('Location: detalhes_pedido_corte.php?id='.$id); exit;
    }

    // Recarrega pedido para ter status atual
    $c = loadCorte($pdo, $id);

    switch ($acao) {

        // PF: aguardando_envio → aguardando_fabrica
        case 'enviar_fabrica':
            if ($c['tipo'] === 'PF' && $c['status'] === 'aguardando_envio') {
                $data = trim($_POST['data_envio_fabrica'] ?? date('Y-m-d'));
                $pdo->prepare("UPDATE pedidos_corte SET status='aguardando_fabrica', data_envio_fabrica=? WHERE id=?")
                    ->execute([$data, $id]);
                logC($pdo, $id, "Enviado para fábrica: $data", 'status', 'aguardando_envio', 'aguardando_fabrica');
                audit($pdo, 'corte_envio_fab', 'pedidos_corte', $id, "Envio: $data");
                if ($c['vendedor_id'])
                    notifUser($pdo, $c['vendedor_id'],
                        "✂️ Corte #{$c['numero_pedido']} enviado para a fábrica em ".date('d/m/Y',strtotime($data)).".", $id);
                $_SESSION['toast'] = ['msg'=>'Envio registrado!','type'=>'success'];
            }
            break;

        // PJ: aguardando_fabrica → chegou_fabrica
        case 'chegada_pj':
            if ($c['tipo'] === 'PJ' && $c['status'] === 'aguardando_fabrica') {
                $data = trim($_POST['data_chegada_fabrica'] ?? date('Y-m-d'));
                $pdo->prepare("UPDATE pedidos_corte SET status='chegou_fabrica', data_chegada_fabrica=?, notificado_chegada=1 WHERE id=?")
                    ->execute([$data, $id]);
                logC($pdo, $id, "Chegada PJ: $data", 'status', 'aguardando_fabrica', 'chegou_fabrica');
                audit($pdo, 'corte_chegada_pj', 'pedidos_corte', $id, "Chegada: $data");
                if ($c['vendedor_id'])
                    notifUser($pdo, $c['vendedor_id'],
                        "✂️ Corte PJ #{$c['numero_pedido']} chegou da fábrica! Agende o carregamento.", $id);
                $_SESSION['toast'] = ['msg'=>'Chegada registrada! Vendedor notificado.','type'=>'success'];
            }
            break;

        // PF: aguardando_fabrica → chegou_fabrica
        case 'retorno_fabrica':
            if ($c['tipo'] === 'PF' && $c['status'] === 'aguardando_fabrica') {
                $data = trim($_POST['data_retorno_fabrica'] ?? date('Y-m-d'));
                $pdo->prepare("UPDATE pedidos_corte SET status='chegou_fabrica', data_retorno_fabrica=?, notificado_chegada=1 WHERE id=?")
                    ->execute([$data, $id]);
                logC($pdo, $id, "Retorno da fábrica: $data", 'status', 'aguardando_fabrica', 'chegou_fabrica');
                audit($pdo, 'corte_retorno_fab', 'pedidos_corte', $id, "Retorno: $data");
                if ($c['vendedor_id'])
                    notifUser($pdo, $c['vendedor_id'],
                        "✂️ Corte PF #{$c['numero_pedido']} retornou da fábrica! Agende o carregamento.", $id);
                $_SESSION['toast'] = ['msg'=>'Retorno registrado! Vendedor notificado.','type'=>'success'];
            }
            break;

        // Vendedor/Admin: chegou_fabrica → liberado_carregamento
        case 'liberar':
            if ($c['status'] === 'chegou_fabrica'
                && ($is_admin || ($is_vend && $c['vendedor_id'] == $user_id))) {
                $pdo->prepare("UPDATE pedidos_corte SET status='liberado_carregamento', agendado_por=?, agendado_em=NOW() WHERE id=?")
                    ->execute([$user_id, $id]);
                logC($pdo, $id, 'Liberado para carregamento imediato', 'status', 'chegou_fabrica', 'liberado_carregamento');
                notifRoles($pdo, "✂️ Corte #{$c['numero_pedido']} liberado para carregamento imediato!", ['expedicao','admin'], $id);
                $_SESSION['toast'] = ['msg'=>'Liberado para carregamento!','type'=>'success'];
            }
            break;

        // Vendedor/Expedição/Admin: agendado (chegou_fabrica/liberado_carregamento -> agendado)
        case 'agendar':
            $permite = in_array($c['status'], ['chegou_fabrica','liberado_carregamento'])
                       && ($is_admin || $is_exped || ($is_vend && $c['vendedor_id'] == $user_id && $c['status'] === 'chegou_fabrica'));
            if ($permite) {
                $data = trim($_POST['data_agendamento'] ?? '');
                if ($data) {
                    $pdo->prepare("UPDATE pedidos_corte SET status='agendado', data_agendamento=?, agendado_por=?, agendado_em=NOW() WHERE id=?")
                        ->execute([$data, $user_id, $id]);
                    logC($pdo, $id, "Agendado: $data", 'data_agendamento', $c['data_agendamento'], $data);
                    notifRoles($pdo, "✂️ Corte #{$c['numero_pedido']} agendado para ".date('d/m/Y',strtotime($data)).".", ['expedicao','admin'], $id);
                    if ($c['vendedor_id']) {
                        notifUser($pdo, $c['vendedor_id'], "✂️ Corte #{$c['numero_pedido']} agendado para entrega em ".date('d/m/Y',strtotime($data)).".", $id);
                    }
                    $_SESSION['toast'] = ['msg'=>'Agendamento registrado!','type'=>'success'];
                }
            }
            break;

        // Expedição/Admin: agendado|liberado -> em_rota (apenas no dia do agendamento)
        case 'em_rota':
            if (in_array($c['status'], ['liberado_carregamento','agendado']) && $c['data_agendamento']
                && date('Y-m-d', strtotime($c['data_agendamento'])) <= date('Y-m-d')) {
                $pdo->prepare("UPDATE pedidos_corte SET status='em_rota' WHERE id=?")->execute([$id]);
                logC($pdo, $id, 'Em rota', 'status', $c['status'], 'em_rota');
                audit($pdo, 'corte_em_rota', 'pedidos_corte', $id, 'Em rota');
                if ($c['vendedor_id'])
                    notifUser($pdo, $c['vendedor_id'],
                        "✂️ Corte #{$c['numero_pedido']} saiu para entrega — Em Rota!", $id);
                $_SESSION['toast'] = ['msg'=>'Pedido em rota!','type'=>'success'];
            }
            break;

        // Expedição/Admin: em_rota → carregado (manual; o auto ocorre via cron 24h)
        case 'carregado':
            if ($c['status'] === 'em_rota') {
                $pdo->prepare("UPDATE pedidos_corte SET status='carregado', carregado_por=?, carregado_em=NOW() WHERE id=?")
                    ->execute([$user_id, $id]);
                logC($pdo, $id, 'Carregado/entregue', 'status', 'em_rota', 'carregado');
                audit($pdo, 'corte_carregado', 'pedidos_corte', $id, 'Carregado');
                
                // Notificar vendedor
                if ($c['vendedor_id'])
                    notifUser($pdo, $c['vendedor_id'],
                        "✂️ Corte #{$c['numero_pedido']} foi entregue!", $id);
                
                // Notificar expedição com data de carregamento
                $data_carrega = date('d/m/Y H:i');
                $nota = $pdo->prepare("
                    SELECT id FROM usuarios WHERE role='expedicao' AND ativo=1
                ");
                $nota->execute();
                $notif = $pdo->prepare("
                    INSERT INTO notificacoes (usuario_id, mensagem, pedido_corte_id) 
                    VALUES (?,?,?)
                ");
                foreach ($nota->fetchAll(PDO::FETCH_COLUMN) as $exp_id) {
                    $notif->execute([
                        $exp_id,
                        "✅ Corte #{$c['numero_pedido']} ({$c['tipo']}) — Carregado/Entregue em {$data_carrega}",
                        $id
                    ]);
                }
                
                $_SESSION['toast'] = ['msg'=>'Marcado como entregue!','type'=>'success'];
            }
            break;

        // Admin: cancelar
        case 'cancelar':
            if ($is_admin) {
                $pdo->prepare("UPDATE pedidos_corte SET status='cancelado' WHERE id=?")->execute([$id]);
                logC($pdo, $id, 'Cancelado', 'status', $c['status'], 'cancelado');
                audit($pdo, 'corte_cancelado', 'pedidos_corte', $id, 'Cancelado');
                $_SESSION['toast'] = ['msg'=>'Pedido cancelado.','type'=>'info'];
            }
            break;
    }

    $c = loadCorte($pdo, $id); // recarrega após ação
    header('Location: detalhes_pedido_corte.php?id='.$id); exit;
}

/* ── Dados complementares ─────────────────────────────────────── */
$logs = $pdo->prepare("
    SELECT l.*, u.nome AS uname FROM pedidos_corte_logs l
    LEFT JOIN usuarios u ON l.usuario_id=u.id
    WHERE l.pedido_corte_id=? ORDER BY l.created_at DESC");
$logs->execute([$id]); $logs = $logs->fetchAll();

$coments = $pdo->prepare("
    SELECT ct.*, u.nome AS uname, u.role AS urole FROM pedidos_corte_comentarios ct
    LEFT JOIN usuarios u ON ct.usuario_id=u.id
    WHERE ct.pedido_corte_id=? ORDER BY ct.created_at ASC");
$coments->execute([$id]); $coments = $coments->fetchAll();

$vendedores_lista = $is_admin
    ? $pdo->query("SELECT id,nome,apelido FROM usuarios WHERE role='vendedor' AND ativo=1 ORDER BY nome")->fetchAll()
    : [];

/* ── Mapa de status ──────────────────────────────────────────── */
$STATUS_CFG = [
    'aguardando_envio'      => ['Aguardando envio para fábrica',    '#c2410c', 'fa-box-arrow-up'],
    'aguardando_fabrica'    => ['Aguardando retorno da fábrica',    '#64748b', 'fa-hourglass-half'],
    'chegou_fabrica'        => ['Voltou da fábrica',                '#ca8a04', 'fa-box-open'],
    'liberado_carregamento' => ['Aguardando carregamento',           '#16a34a', 'fa-truck-ramp-box'],
    'agendado'              => ['Agendado para carregamento',        '#2563eb', 'fa-calendar-check'],
    'em_rota'               => ['Em rota para entrega',              '#7c3aed', 'fa-truck'],
    'carregado'             => ['Entregue',                          '#059669', 'fa-circle-check'],
    'cancelado'             => ['Cancelado',                         '#dc2626', 'fa-ban'],
];
[$st_label, $st_color, $st_icon] = $STATUS_CFG[$c['status']] ?? ['?', '#6b7280', 'fa-circle'];

/* ══════════════════════════════════════════════════════════════
   TRILHA — cada entrada define UMA bolinha:
   [
     status_representado,  // qual status esta bolinha representa
     label,
     ícone,
     acao_post,            // string da acao POST a disparar (null = não clicável)
     campo_data,           // nome do campo date do POST (null = sem data, ação direta)
     quem_pode,            // 'exped_admin' | 'vend_admin' | null
     status_req,           // status atual exigido para a bolinha ficar ativa (clicável)
   ]
   ══════════════════════════════════════════════════════════════ */
$trilha_pj = [
    ['aguardando_fabrica',    'Ag. Fábrica',   'fa-clock',          null,          null,                     null,          null],
    ['chegou_fabrica',        'Voltou Fáb.',   'fa-box-open',       'chegada_pj',  'data_chegada_fabrica',   'exped_admin', 'aguardando_fabrica'],
    ['em_rota',               'Em Rota',       'fa-truck',          'em_rota',     null,                     'exped_admin', ['liberado_carregamento','agendado']],
    ['carregado',             'Entregue',      'fa-circle-check',   'carregado',   null,                     'exped_admin', 'em_rota'],
];
$trilha_pf = [
    ['aguardando_envio',      'Cadastro',      'fa-calendar-plus',  null,          null,                     null,          null],
    ['aguardando_fabrica',    'Envio Fáb.',    'fa-paper-plane',    'enviar_fabrica','data_envio_fabrica',   'exped_admin', 'aguardando_envio'],
    ['chegou_fabrica',        'Voltou Fáb.',   'fa-box-open',       'retorno_fabrica','data_retorno_fabrica','exped_admin', 'aguardando_fabrica'],
    ['em_rota',               'Em Rota',       'fa-truck',          'em_rota',     null,                     'exped_admin', ['liberado_carregamento','agendado']],
    ['carregado',             'Entregue',      'fa-circle-check',   'carregado',   null,                     'exped_admin', 'em_rota'],
];
$trilha = $c['tipo'] === 'PJ' ? $trilha_pj : $trilha_pf;

// Ordem numérica dos status para colorir bolinhas
$STATUS_ORDER = [
    'aguardando_envio'      => 0,
    'aguardando_fabrica'    => 1,
    'chegou_fabrica'        => 2,
    'liberado_carregamento' => 3,
    'agendado'              => 3,
    'em_rota'               => 4,
    'carregado'             => 5,
    'cancelado'             => 99,
];
$cur_order = $STATUS_ORDER[$c['status']] ?? 0;

// Datas a exibir sob cada bolinha
$datas_trilha = [
    'aguardando_envio'      => $c['data_criacao_pedido'],
    'aguardando_fabrica'    => $c['tipo'] === 'PJ' ? $c['data_criacao_pedido'] : $c['data_envio_fabrica'],
    'chegou_fabrica'        => $c['tipo'] === 'PJ' ? $c['data_chegada_fabrica'] : $c['data_retorno_fabrica'],
    'em_rota'               => $c['agendado_em']  ? date('Y-m-d', strtotime($c['agendado_em']))  : null,
    'carregado'             => $c['carregado_em'] ? date('Y-m-d', strtotime($c['carregado_em'])) : null,
];

include 'includes/header.php';
?>

<div class="max-w-4xl mx-auto">

<!-- Breadcrumb -->
<nav class="flex items-center gap-2 text-sm text-gray-500 mb-4">
    <a href="/pedidos_corte.php" class="hover:text-yellow-400 transition flex items-center gap-1">
        <i class="fas fa-scissors text-yellow-400"></i> Pedidos de Corte
    </a>
    <i class="fas fa-chevron-right text-xs"></i>
    <span class="text-gray-300">#<?= htmlspecialchars($c['numero_pedido']) ?></span>
</nav>

<!-- Cabeçalho -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-5 mb-5">
    <div class="flex flex-wrap justify-between items-start gap-4 mb-5">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <span class="text-xs font-black px-2.5 py-1 rounded-full
                             <?= $c['tipo']==='PJ' ? 'bg-sky-900 text-sky-300 border border-sky-700' : 'bg-purple-900 text-purple-300 border border-purple-700' ?>">
                    Corte <?= $c['tipo'] ?>
                </span>
                <span class="text-xs font-bold px-3 py-1 rounded-full text-white flex items-center gap-1.5"
                      style="background:<?= $st_color ?>">
                    <i class="fas <?= $st_icon ?> text-[10px]"></i><?= $st_label ?>
                </span>
            </div>
            <h1 class="text-2xl font-black text-white">#<?= htmlspecialchars($c['numero_pedido']) ?></h1>
            <p class="text-gray-400"><?= htmlspecialchars($c['cliente_nome']) ?></p>
        </div>
        <div class="text-right">
            <a href="<?= htmlspecialchars($return_url) ?>"
               class="text-gray-400 hover:text-white flex items-center gap-2 text-sm transition">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (in_array($c['status'], ['liberado_carregamento','agendado','em_rota'])
                      && ($is_admin || ($is_exped && !$is_vend))): ?>
            <a href="/cadastro_pedido.php?from_corte=<?= $c['id'] ?>"
               class="bg-orange-600 hover:bg-orange-500 text-white px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-calendar-plus"></i> Exportar p/ Agendamento
            </a>
            <?php endif; ?>

            <?php if ($is_vend && $c['vendedor_id'] == $user_id): ?>
            <button onclick="document.getElementById('modal-obs-vendedor').classList.remove('hidden')"
                    class="bg-yellow-700 hover:bg-yellow-600 text-white px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-pen"></i> Editar Observação/Data
            </button>
            <?php endif; ?>

            <?php if ($is_vend && $c['vendedor_id'] == $user_id && $c['status'] === 'chegou_fabrica'): ?>
            <form method="POST" class="inline">
                <input type="hidden" name="acao" value="liberar">
                <button type="submit" class="bg-green-700 hover:bg-green-600 text-white px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                    <i class="fas fa-truck-ramp-box"></i> Liberar Próxima Carga
                </button>
            </form>
            <button type="button" onclick="document.getElementById('modal-agendar-vendedor').classList.remove('hidden')"
                    class="bg-blue-700 hover:bg-blue-600 text-white px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-calendar-plus"></i> Agendar Carregamento
            </button>
            <?php endif; ?>

            <?php if ($is_vend && $c['vendedor_id'] == $user_id
                      && in_array($c['status'], ['aguardando_fabrica','aguardando_envio'])
                      && empty($c['data_agendamento'])): ?>
            <div class="text-xs font-bold text-red-200 bg-red-950/20 rounded-xl px-3 py-2">
                Aguardando agendamento (sem data) — cadastre uma data ou espere material retornar para agendar.
            </div>
            <?php endif; ?>

            <?php if ($is_admin): ?>
            <button onclick="document.getElementById('modal-editar').classList.remove('hidden')"
                    class="bg-blue-700 hover:bg-blue-600 text-white px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-pen"></i> Editar
            </button>
            <form method="POST" class="inline" onsubmit="return confirm('Excluir permanentemente?')">
                <input type="hidden" name="acao" value="excluir">
                <button type="submit" class="bg-red-800 hover:bg-red-700 text-white px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                    <i class="fas fa-trash"></i>
                </button>
            </form>
            <?php endif; ?>

        </div>
    </div>

    <!-- ══ TRILHA INTERATIVA ══════════════════════════════════ -->
    <p class="text-xs text-gray-500 uppercase tracking-widest mb-4 font-semibold">Trilha do Pedido</p>

    <!--
        x-data no container: controla o modal de data.
        Cada bolinha com data faz @click para abrir o modal
        passando acao + campo + valor padrão (hoje).
        Bolinhas sem data enviam form POST direto com confirm().
    -->
    <div class="relative" x-data="{ modalOpen: false, modalAcao: '', modalCampo: '', modalData: '<?= date('Y-m-d') ?>' }">

        <!-- Linha de bolinhas -->
        <div class="flex items-start overflow-x-auto pb-2 gap-0">
        <?php foreach ($trilha as $idx => [$step_st, $step_lbl, $step_ico, $step_acao, $step_campo, $step_quem, $step_req]):
            $step_order = $STATUS_ORDER[$step_st] ?? 0;
            $done       = $step_order <= $cur_order;
            $active     = is_array($step_req)
                            ? in_array($c['status'], $step_req)
                            : ($step_req !== null && $c['status'] === $step_req);

            // Pode clicar: ação definida + status atual correto + permissão
            $can_click = $step_acao !== null
                         && $active
                         && $c['status'] !== 'cancelado'
                         && ($step_quem === null
                             || ($step_quem === 'exped_admin' && $pode_trilha)
                             || ($step_quem === 'vend_admin'  && ($is_admin || ($is_vend && $c['vendedor_id'] == $user_id))));

            $color_bg  = $done ? '#16a34a' : ($active ? $st_color : '#334155');
            $txt_cls   = $done ? 'text-emerald-400' : ($active && $can_click ? 'text-yellow-300 font-bold' : ($active ? 'text-gray-300' : 'text-gray-600'));
            $data_dt   = $datas_trilha[$step_st] ?? null;
        ?>
        <div class="flex items-center flex-shrink-0">
            <div class="flex flex-col items-center" style="min-width:76px">

                <?php if ($can_click && $step_campo): ?>
                <!-- ── Bolinha COM data → abre modal Alpine ── -->
                <button type="button"
                        @click="modalOpen=true; modalAcao='<?= $step_acao ?>'; modalCampo='<?= $step_campo ?>'; modalData='<?= date('Y-m-d') ?>'"
                        class="w-10 h-10 rounded-full flex items-center justify-center text-white text-sm
                               border-2 border-white/30 hover:scale-110 hover:brightness-110
                               transition-all cursor-pointer shadow-lg"
                        style="background:<?= $color_bg ?>"
                        title="Registrar <?= $step_lbl ?>">
                    <i class="fas <?= $step_ico ?>"></i>
                </button>

                <?php elseif ($can_click && !$step_campo): ?>
                <!-- ── Bolinha SEM data → form POST direto ── -->
                <form method="POST" style="display:inline">
                    <input type="hidden" name="acao" value="<?= $step_acao ?>">
                    <button type="submit"
                            onclick="return confirm('Confirmar: marcar como <?= addslashes($step_lbl) ?>?')"
                            class="w-10 h-10 rounded-full flex items-center justify-center text-white text-sm
                                   border-2 border-white/30 hover:scale-110 hover:brightness-110
                                   transition-all cursor-pointer shadow-lg"
                            style="background:<?= $color_bg ?>"
                            title="Marcar <?= $step_lbl ?>">
                        <i class="fas <?= $step_ico ?>"></i>
                    </button>
                </form>

                <?php else: ?>
                <!-- ── Bolinha não clicável ── -->
                <div class="w-10 h-10 rounded-full flex items-center justify-center text-white text-sm"
                     style="background:<?= $color_bg ?>">
                    <i class="fas <?= $done ? 'fa-check' : $step_ico ?>"></i>
                </div>
                <?php endif; ?>

                <!-- Label -->
                <p class="text-[10px] <?= $txt_cls ?> text-center mt-1 leading-tight" style="max-width:76px">
                    <?= $step_lbl ?>
                    <?php if ($can_click): ?>
                    <span class="block text-[9px] text-yellow-500 mt-0.5">▲ clicar</span>
                    <?php endif; ?>
                </p>

                <!-- Data sob a bolinha -->
                <?php if ($data_dt && ($done || $active)): ?>
                <p class="text-[9px] text-gray-500 text-center mt-0.5">
                    <?= date('d/m', strtotime($data_dt)) ?>
                </p>
                <?php endif; ?>
            </div>

            <!-- Linha conectora -->
            <?php if ($idx < count($trilha) - 1): ?>
            <div class="h-0.5 w-8 mx-1 flex-shrink-0 mt-[-14px]"
                 style="background:<?= $done ? '#16a34a' : '#334155' ?>"></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        </div>

        <!-- ══ Modal de data ══ -->
        <div x-show="modalOpen"
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4"
             @click.self="modalOpen=false"
             style="display:none">
            <div class="bg-gray-800 border border-gray-600 rounded-2xl p-6 w-full max-w-sm shadow-2xl">
                <h3 class="font-bold text-gray-100 mb-1">Registrar data</h3>
                <p class="text-gray-500 text-xs mb-4" x-text="'Ação: ' + modalAcao"></p>
                <form method="POST">
                    <input type="hidden" name="acao"       :value="modalAcao">
                    <input type="hidden" name="data_campo" :value="modalCampo">
                    <!-- campo com o nome real que cada handler espera -->
                    <input type="date"
                           :name="modalCampo"
                           x-model="modalData"
                           required
                           class="w-full bg-gray-900 border border-gray-600 rounded-xl
                                  px-4 py-2.5 text-sm text-white mb-5
                                  focus:border-yellow-500 focus:outline-none">
                    <div class="flex gap-3">
                        <button type="submit"
                                class="flex-1 btn-primary py-2.5 rounded-xl font-bold text-sm">
                            <i class="fas fa-check mr-1"></i> Confirmar
                        </button>
                        <button type="button" @click="modalOpen=false"
                                class="flex-1 bg-gray-700 hover:bg-gray-600 text-gray-300
                                       py-2.5 rounded-xl font-bold text-sm transition">
                            Cancelar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div><!-- fim x-data trilha -->

    <!-- Legenda para expedição -->
    <?php if ($pode_trilha && $c['status'] !== 'cancelado' && $c['status'] !== 'carregado'): ?>
    <p class="text-xs text-gray-600 mt-3 flex items-center gap-1">
        <i class="fas fa-hand-pointer text-yellow-700"></i>
        Clique na bolinha iluminada para avançar o pedido.
        <?php if ($c['status'] === 'em_rota'): ?>
        <span class="text-purple-400 ml-1">
            — Em Rota: será marcado automaticamente como Entregue após 24h,
            ou clique para confirmar agora.
        </span>
        <?php endif; ?>
    </p>
    <?php endif; ?>
</div>

<!-- Dados do pedido -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-5 mb-5">
    <h2 class="text-sm font-bold text-gray-400 uppercase tracking-wide mb-3">Informações</h2>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
        <div class="bg-gray-900 rounded-xl p-3">
            <p class="text-xs text-gray-500 mb-1">Vendedor</p>
            <p class="font-semibold text-sm"><?= htmlspecialchars($c['vapelido'] ?: $c['vnome'] ?: '—') ?></p>
        </div>
        <div class="bg-gray-900 rounded-xl p-3">
            <p class="text-xs text-gray-500 mb-1">Cadastro</p>
            <p class="font-semibold text-sm"><?= $c['data_criacao_pedido'] ? date('d/m/Y', strtotime($c['data_criacao_pedido'])) : '—' ?></p>
        </div>
        <?php if ($c['tipo'] === 'PJ'): ?>
        <div class="bg-gray-900 rounded-xl p-3">
            <p class="text-xs text-sky-400 mb-1">Chegada Fáb. (PJ)</p>
            <p class="font-semibold text-sm <?= $c['data_chegada_fabrica'] ? 'text-sky-300' : 'text-gray-600' ?>">
                <?= $c['data_chegada_fabrica'] ? date('d/m/Y', strtotime($c['data_chegada_fabrica'])) : '—' ?>
            </p>
        </div>
        <?php else: ?>
        <div class="bg-gray-900 rounded-xl p-3">
            <p class="text-xs text-orange-400 mb-1">Envio Fáb. (PF)</p>
            <p class="font-semibold text-sm <?= $c['data_envio_fabrica'] ? 'text-orange-300' : 'text-gray-600' ?>">
                <?= $c['data_envio_fabrica'] ? date('d/m/Y', strtotime($c['data_envio_fabrica'])) : '—' ?>
            </p>
        </div>
        <div class="bg-gray-900 rounded-xl p-3">
            <p class="text-xs text-purple-400 mb-1">Retorno Fáb. (PF)</p>
            <p class="font-semibold text-sm <?= $c['data_retorno_fabrica'] ? 'text-purple-300' : 'text-gray-600' ?>">
                <?= $c['data_retorno_fabrica'] ? date('d/m/Y', strtotime($c['data_retorno_fabrica'])) : '—' ?>
            </p>
        </div>
        <?php endif; ?>
        <?php if ($c['data_agendamento']): ?>
        <div class="bg-gray-900 rounded-xl p-3 border border-blue-800/40">
            <p class="text-xs text-blue-400 mb-1">Agendamento</p>
            <p class="font-bold text-blue-300"><?= date('d/m/Y', strtotime($c['data_agendamento'])) ?></p>
            <?php if ($c['agendado_por_nome']): ?><p class="text-xs text-gray-600 mt-0.5">por <?= htmlspecialchars($c['agendado_por_nome']) ?></p><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($c['carregado_em']): ?>
        <div class="bg-gray-900 rounded-xl p-3 border border-emerald-800/40">
            <p class="text-xs text-emerald-400 mb-1">Entregue em</p>
            <p class="font-bold text-emerald-300"><?= date('d/m/Y H:i', strtotime($c['carregado_em'])) ?></p>
        </div>
        <?php endif; ?>
        <div class="bg-gray-900 rounded-xl p-3">
            <p class="text-xs text-gray-500 mb-1">Criado em</p>
            <p class="text-sm text-gray-400"><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></p>
        </div>
    </div>
    <div class="mt-3 bg-gray-900 rounded-xl p-3">
        <div class="flex justify-between items-start mb-1">
            <p class="text-xs text-gray-500">Observações</p>
            <?php if ($is_exped || $is_admin): ?>
                <button onclick="document.getElementById('modal-editar-obs-corte').classList.remove('hidden')"
                        class="text-xs text-yellow-400 hover:text-yellow-300 transition">
                    <i class="fas fa-pen-to-square mr-1"></i>Editar
                </button>
            <?php endif; ?>
        </div>
        <?php if ($c['observacoes']): ?>
            <p class="text-sm text-gray-300"><?= nl2br(htmlspecialchars($c['observacoes'])) ?></p>
        <?php else: ?>
            <p class="text-xs text-gray-600 italic">Nenhuma observação.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Ações status corte removidas - botões agora estão no topo -->


<?php if ($c['status'] === 'liberado_carregamento' && ($is_exped || $is_admin)): ?>
<div class="bg-sky-950/30 border-2 border-sky-500 rounded-2xl p-5 mb-5">
    <h3 class="font-bold text-sky-300 mb-1 flex items-center gap-2">
        <i class="fas fa-calendar-check"></i> Exped./Admin: definir próxima data de carregamento
    </h3>
    <?php if (!$c['data_agendamento']): ?>
    <form method="POST" class="flex flex-wrap gap-2 items-center mt-2">
        <input type="hidden" name="acao" value="agendar">
        <input type="date" name="data_agendamento" required min="<?= date('Y-m-d') ?>"
               class="bg-gray-900 border border-blue-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none">
        <button type="submit" class="btn-primary px-4 py-2 rounded-xl font-bold text-sm">
            <i class="fas fa-calendar-plus"></i> Definir data</button>
    </form>
    <?php else: ?>
    <div class="text-sm text-sky-100">Agendado para <?= date('d/m/Y', strtotime($c['data_agendamento'])) ?>.</div>
    <?php if (date('Y-m-d', strtotime($c['data_agendamento'])) <= date('Y-m-d')): ?>
    <form method="POST" class="mt-2">
        <input type="hidden" name="acao" value="em_rota">
        <button type="submit" class="bg-purple-800 hover:bg-purple-700 text-purple-300 px-4 py-2 rounded-xl text-sm font-bold">
            <i class="fas fa-truck"></i> Marcar Em Rota</button>
    </form>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($c['status'] === 'agendado' && ($is_exped || $is_admin)): ?>
<div class="bg-indigo-950/30 border-2 border-indigo-500 rounded-2xl p-5 mb-5">
    <h3 class="font-bold text-indigo-300 mb-1 flex items-center gap-2">
        <i class="fas fa-truck"></i> Expedição: pedido agendado
    </h3>
    <p class="text-sm text-indigo-100 mb-2">Data de carregamento marcada para <?= date('d/m/Y', strtotime($c['data_agendamento'] ?? '')) ?>.</p>
    <?php if ($c['data_agendamento'] && date('Y-m-d', strtotime($c['data_agendamento'])) <= date('Y-m-d')): ?>
    <form method="POST">
        <input type="hidden" name="acao" value="em_rota">
        <button type="submit" class="bg-purple-800 hover:bg-purple-700 text-purple-300 px-4 py-2 rounded-xl text-sm font-bold">
            <i class="fas fa-truck"></i> Marcar Em Rota
        </button>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Histórico + Comentários -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
        <h3 class="font-bold text-gray-300 mb-4 flex items-center gap-2">
            <i class="fas fa-history text-gray-500"></i> Histórico
        </h3>
        <?php if (empty($logs)): ?>
        <p class="text-gray-600 text-sm text-center py-4">Nenhuma alteração registrada.</p>
        <?php else: ?>
        <div class="space-y-2 max-h-72 overflow-y-auto">
            <?php foreach ($logs as $l): ?>
            <div class="flex gap-3 items-start text-xs border-b border-gray-700/50 pb-2">
                <div class="w-5 h-5 rounded-full bg-gray-700 flex items-center justify-center flex-shrink-0 mt-0.5">
                    <i class="fas fa-clock text-gray-500" style="font-size:7px"></i>
                </div>
                <div>
                    <p class="text-gray-300"><?= htmlspecialchars($l['descricao'] ?? '') ?></p>
                    <p class="text-gray-600 mt-0.5">
                        <?= htmlspecialchars($l['uname'] ?? 'Sistema') ?> ·
                        <?= date('d/m H:i', strtotime($l['created_at'])) ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-5">
        <h3 class="font-bold text-gray-300 mb-4 flex items-center gap-2">
            <i class="fas fa-comments text-gray-500"></i> Comentários
        </h3>
        <div class="space-y-2 max-h-52 overflow-y-auto mb-3">
            <?php if (empty($coments)): ?>
            <p class="text-gray-600 text-sm text-center py-4">Sem comentários.</p>
            <?php else: ?>
            <?php foreach ($coments as $cm): ?>
            <div class="bg-gray-900 rounded-xl p-3">
                <p class="text-xs font-bold text-gray-400 mb-1">
                    <?= htmlspecialchars($cm['uname'] ?? '?') ?>
                    <span class="font-normal text-gray-600">· <?= date('d/m H:i', strtotime($cm['created_at'])) ?></span>
                </p>
                <p class="text-sm text-gray-300"><?= nl2br(htmlspecialchars($cm['texto'])) ?></p>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <form method="POST" class="flex gap-2">
            <input type="hidden" name="acao" value="comentar">
            <input type="text" name="comentario" placeholder="Adicionar comentário..."
                   class="flex-1 bg-gray-900 border border-gray-700 rounded-xl px-3 py-2 text-sm
                          focus:border-yellow-500 focus:outline-none text-white">
            <button type="submit" class="btn-primary px-4 py-2 rounded-xl text-sm font-bold">
                <i class="fas fa-paper-plane"></i>
            </button>
        </form>
    </div>
</div>
</div><!-- fim max-w -->

<?php if ($is_vend && $c['vendedor_id'] == $user_id): ?>
<!-- Modal edição vendedor — observações e data de agendamento -->
<div id="modal-obs-vendedor"
     class="hidden fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 w-full max-w-md">
        <div class="flex justify-between items-center mb-5">
            <h3 class="font-bold text-lg">Editar Observação e Data</h3>
            <button onclick="document.getElementById('modal-obs-vendedor').classList.add('hidden')"
                    class="text-gray-500 hover:text-gray-300 text-xl"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="acao" value="salvar_obs_vendedor">
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-2">Data de Agendamento</label>
                <input type="date" name="data_agendamento"
                       value="<?= htmlspecialchars($c['data_agendamento'] ?? '') ?>"
                       class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
                <p class="text-xs text-gray-500 mt-1">Data prevista para carregamento/entrega</p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-2">Observações do Pedido</label>
                <textarea name="observacoes" rows="4"
                          placeholder="Adicione notas sobre este pedido de corte..."
                          class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white resize-none focus:border-yellow-500 focus:outline-none"
                ><?= htmlspecialchars($c['observacoes'] ?? '') ?></textarea>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="flex-1 btn-primary py-2.5 rounded-xl font-bold text-sm">
                    <i class="fas fa-save mr-1"></i>Salvar
                </button>
                <button type="button"
                        onclick="document.getElementById('modal-obs-vendedor').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 text-gray-300 py-2.5 rounded-xl font-bold text-sm transition">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal agendamento para vendedor (quando chegou_fabrica) -->
<div id="modal-agendar-vendedor"
     class="hidden fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 w-full max-w-md">
        <div class="flex justify-between items-center mb-5">
            <h3 class="font-bold text-lg text-blue-300">Agendar Carregamento</h3>
            <button onclick="document.getElementById('modal-agendar-vendedor').classList.add('hidden')"
                    class="text-gray-500 hover:text-gray-300 text-xl"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="acao" value="agendar">
            <p class="text-sm text-gray-300 mb-4">
                Escolha a data para o carregamento do material que chegou da fábrica.
            </p>
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-2">Data de Carregamento</label>
                <input type="date" name="data_agendamento"
                       value="<?= $c['data_agendamento'] ? htmlspecialchars($c['data_agendamento']) : '' ?>"
                       required
                       min="<?= date('Y-m-d') ?>"
                       class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-blue-500 focus:outline-none">
                <p class="text-xs text-gray-500 mt-1">Selecione uma data igual ou posterior a hoje</p>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="flex-1 bg-blue-700 hover:bg-blue-600 py-2.5 rounded-xl font-bold text-sm text-white transition">
                    <i class="fas fa-calendar-check mr-1"></i>Agendar
                </button>
                <button type="button"
                        onclick="document.getElementById('modal-agendar-vendedor').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 text-gray-300 py-2.5 rounded-xl font-bold text-sm transition">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<?php if ($is_admin): ?>
<!-- Modal edição admin -->
<div id="modal-editar"
     class="hidden fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-5">
            <h3 class="font-bold text-lg">Editar Pedido de Corte</h3>
            <button onclick="document.getElementById('modal-editar').classList.add('hidden')"
                    class="text-gray-500 hover:text-gray-300 text-xl"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" class="space-y-3">
            <input type="hidden" name="acao" value="salvar_edicao">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-400 mb-1">Nº Pedido</label>
                    <input type="text" name="edit_numero_pedido" value="<?= htmlspecialchars($c['numero_pedido']) ?>"
                           class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-400 mb-1">Tipo</label>
                    <select name="edit_tipo" class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
                        <option value="PJ" <?= $c['tipo']==='PJ'?'selected':'' ?>>PJ</option>
                        <option value="PF" <?= $c['tipo']==='PF'?'selected':'' ?>>PF</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">Cliente</label>
                <input type="text" name="edit_cliente_nome" value="<?= htmlspecialchars($c['cliente_nome']) ?>"
                       class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">Status</label>
                <select name="edit_status" class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
                    <?php foreach ([
                        'aguardando_envio'      => 'Aguardando envio para fábrica',
                        'aguardando_fabrica'    => 'Aguardando retorno da fábrica',
                        'chegou_fabrica'        => 'Voltou da fábrica',
                        'liberado_carregamento' => 'Aguardando carregamento',
                        'agendado'              => 'Agendado para carregamento',
                        'em_rota'               => 'Em rota para entrega',
                        'carregado'             => 'Entregue',
                        'cancelado'             => 'Cancelado',
                    ] as $sv => $sl): ?>
                    <option value="<?= $sv ?>" <?= $c['status']===$sv?'selected':'' ?>><?= $sl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">Vendedor</label>
                <select name="edit_vendedor_id" class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
                    <?php foreach ($vendedores_lista as $v): ?>
                    <option value="<?= $v['id'] ?>" <?= $c['vendedor_id']==$v['id']?'selected':'' ?>>
                        <?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php foreach ([
                'edit_data_criacao_pedido'  => ['Data Cadastro',        $c['data_criacao_pedido']],
                'edit_data_envio_fabrica'   => ['Envio p/ Fáb. (PF)',   $c['data_envio_fabrica']],
                'edit_data_chegada_fabrica' => ['Chegada Fáb. (PJ)',    $c['data_chegada_fabrica']],
                'edit_data_retorno_fabrica' => ['Retorno Fáb. (PF)',    $c['data_retorno_fabrica']],
                'edit_data_agendamento'     => ['Data Agendamento',     $c['data_agendamento']],
            ] as $fname => [$flabel, $fval]): ?>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1"><?= $flabel ?></label>
                <input type="date" name="<?= $fname ?>" value="<?= $fval ?? '' ?>"
                       class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white focus:border-yellow-500 focus:outline-none">
            </div>
            <?php endforeach; ?>
            <div>
                <label class="block text-xs font-semibold text-gray-400 mb-1">Observações</label>
                <textarea name="edit_observacoes" rows="2"
                          class="w-full bg-gray-900 border border-gray-600 rounded-xl px-3 py-2 text-sm text-white resize-none focus:border-yellow-500 focus:outline-none"
                ><?= htmlspecialchars($c['observacoes'] ?? '') ?></textarea>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="flex-1 btn-primary py-2.5 rounded-xl font-bold text-sm">
                    <i class="fas fa-save mr-1"></i>Salvar
                </button>
                <button type="button"
                        onclick="document.getElementById('modal-editar').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 text-gray-300 py-2.5 rounded-xl font-bold text-sm transition">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Editar Observação (Expedição) -->
<div id="modal-editar-obs-corte" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl max-w-2xl w-full p-6">
        <h2 class="text-lg font-bold text-gray-200 mb-4">
            <i class="fas fa-sticky-note text-yellow-400 mr-2"></i>Editar Observação
        </h2>
        <form method="POST">
            <input type="hidden" name="acao" value="salvar_obs_expedicao">
            
            <textarea name="observacoes" rows="6"
                      placeholder="Adicione uma observação..."
                      class="w-full p-3 bg-gray-900 border border-gray-600 rounded-xl text-sm focus:border-yellow-400 focus:outline-none text-white"
            ><?= htmlspecialchars($c['observacoes'] ?? '') ?></textarea>
            
            <div class="flex gap-3 mt-4">
                <button type="submit" class="flex-1 btn-primary py-2 rounded-lg font-bold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i>Salvar
                </button>
                <button type="button" 
                        onclick="document.getElementById('modal-editar-obs-corte').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 py-2 rounded-lg font-bold transition">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
