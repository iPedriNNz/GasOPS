<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}



$id      = (int)($_GET['id'] ?? 0);
$role    = $_SESSION['role'];
$uid     = $_SESSION['user_id'];
$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';
$is_vend  = $role === 'vendedor';

$stmt = $pdo->prepare("
    SELECT c.*,
           COALESCE(NULLIF(c.sub_status,''), c.status) AS eff_status,
           COALESCE(u.nome, c.vendedor_nome_manual, '—') AS vendedor_nome,
           u.telefone AS vendedor_tel,
           m.nome AS motivo_nome,
           lib.nome AS liberado_nome,
           fin.nome AS finalizado_nome,
           rec.nome AS rec_nome,
           cnf.nome AS cnf_nome
    FROM cancelamentos c
    LEFT JOIN usuarios u   ON c.vendedor_id      = u.id
    LEFT JOIN motivos_cancelamento m ON c.motivo_id = m.id
    LEFT JOIN usuarios lib ON c.liberado_por      = lib.id
    LEFT JOIN usuarios fin ON c.finalizado_por    = fin.id
    LEFT JOIN usuarios rec ON c.recolhimento_por  = rec.id
    LEFT JOIN usuarios cnf ON c.conferido_por     = cnf.id
    WHERE c.id = ?
");
$stmt->execute([$id]);
$c = $stmt->fetch();
if (!$c) die("Registro não encontrado.");

$is_dev = $c['is_devolucao'] == 1 || in_array($c['tipo'], ['devolucao_total','devolucao_parcial']);
$return_url = $_GET['return_url'] ?? ($is_dev ? 'devolucoes.php' : 'cancelamentos.php');

// Vendedor só vê os próprios
if ($is_vend && $c['vendedor_id'] != $uid) die("Sem permissão.");

// Expedição: devoluções — vê aprovado em diante; cancelamentos — vê aprovado/cancelado
if ($is_exped) {
    if ($is_dev) {
        $ok_statuses = ['aprovado','devolvido','rejeitado'];
        $ok_sub      = ['em_recolhimento','aguardando_conferencia','divergente'];
        if (!in_array($c['status'],$ok_statuses) && !in_array($c['sub_status']??'',$ok_sub)) {
            $_SESSION['toast'] = ['msg'=>'Este registro ainda aguarda liberação do gestor.','type'=>'error'];
            header('Location: devolucoes.php'); exit;
        }
    } else {
        if (!in_array($c['status'],['aprovado','cancelado','rejeitado'])) {
            $_SESSION['toast'] = ['msg'=>'Este registro ainda aguarda liberação do gestor.','type'=>'error'];
            header('Location: cancelamentos.php'); exit;
        }
    }
}

// Itens devolução parcial
$itens = [];
if ($c['tipo'] === 'devolucao_parcial') {
    $si = $pdo->prepare("SELECT * FROM devolucao_itens_folha WHERE cancelamento_id=? ORDER BY id");
    $si->execute([$id]); $itens = $si->fetchAll();
    if (empty($itens)) {
        $si2 = $pdo->prepare("SELECT * FROM cancelamentos_itens WHERE cancelamento_id=? ORDER BY id");
        $si2->execute([$id]); $itens = $si2->fetchAll();
    }
}

$tipo_labels = [
    'cancelamento'      => ['Cancelamento',     'fa-ban',           'text-red-400'],
    'devolucao_total'   => ['Devolução Total',  'fa-rotate-left',   'text-blue-400'],
    'devolucao_parcial' => ['Devolução Parcial','fa-code-branch',   'text-purple-400'],
    'edicao_pedido'     => ['Edição de Pedido', 'fa-pen-to-square', 'text-orange-400'],
];

// Status labels unificados — exibe o eff_status (sub_status tem prioridade)
$eff = $c['eff_status'] ?? $c['status'];
$status_labels = [
    'aguardando_liberacao'   => ['Aguardando Liberação',  'bg-yellow-600 text-white',  'fa-clock'],
    'aprovado'               => ['Aprovado',              'bg-blue-600 text-white',    'fa-thumbs-up'],
    // sub_status values
    'dev_criada_na_loja'     => ['Mat. na Loja',          'bg-teal-700 text-white',    'fa-store'],
    'dev_criada_retirada'    => ['Retirada Pendente',     'bg-orange-600 text-white',  'fa-truck'],
    'ag_conf_expedicao'      => ['Ag. Conferência',       'bg-orange-500 text-white',  'fa-clipboard-check'],
    'liberado_expedicao'     => ['Liberado Expedição',    'bg-blue-500 text-white',    'fa-thumbs-up'],
    'liberado_gestor'        => ['Liberado Gestor',       'bg-purple-600 text-white',  'fa-unlock'],
    // legacy sub_status
    'em_recolhimento'        => ['Em Recolhimento',       'bg-purple-700 text-white',  'fa-truck'],
    'aguardando_conferencia' => ['Aguard. Conferência',   'bg-orange-600 text-white',  'fa-clipboard-check'],
    'divergente'             => ['Divergente',            'bg-red-600 text-white',     'fa-triangle-exclamation'],
    'cancelado'              => ['Cancelado',             'bg-red-700 text-white',     'fa-ban'],
    'devolvido'              => ['Devolvido',             'bg-green-600 text-white',   'fa-check-circle'],
    'rejeitado'              => ['Rejeitado',             'bg-gray-600 text-white',    'fa-xmark'],
    'aplicado'               => ['Aplicado',              'bg-green-700 text-white',   'fa-check-double'],
];

$horas    = (time() - strtotime($c['data_cadastro'])) / 3600;
$atrasado = $c['status'] === 'aguardando_liberacao' && $horas > 24;

[$tipo_lbl, $tipo_ico, $tipo_cor] = $tipo_labels[$c['tipo']] ?? ['?','fa-circle','text-gray-400'];
[$st_lbl, $st_cls, $st_ico]       = $status_labels[$eff] ?? ['?','bg-gray-500 text-white','fa-circle'];
if ($atrasado) { $st_lbl = 'Atrasado'; $st_cls = 'bg-red-600 text-white'; $st_ico = 'fa-circle-exclamation'; }

$motivo_exib = $c['motivo_nome'] ?? $c['motivo_outro'] ?? '—';

// Admin: aplicar edição de pedido
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aplicar_edicao']) && $is_admin && $c['tipo']==='edicao_pedido' && $c['status']==='aprovado') {
    $campo = $c['campo_editar']; $valor = $c['valor_solicitado']; $pid = $c['pedido_ref_id'];
    if ($pid && $campo && $valor) {
        $map_col = ['data_fechamento'=>'data_fechamento','observacoes'=>'observacoes'];
        if ($campo === 'rota') {
            $rota = $pdo->prepare("SELECT id FROM rotas WHERE nome=?"); $rota->execute([$valor]);
            $rid = $rota->fetchColumn();
            if ($rid) $pdo->prepare("UPDATE pedidos SET rota_id=? WHERE id=?")->execute([$rid, $pid]);
        } elseif (isset($map_col[$campo])) {
            $pdo->prepare("UPDATE pedidos SET {$map_col[$campo]}=? WHERE id=?")->execute([$valor, $pid]);
        }
        $pdo->prepare("UPDATE cancelamentos SET status='aplicado', finalizado_por=?, finalizado_em=NOW() WHERE id=?")->execute([$uid, $id]);
        audit($pdo,'edicao_pedido_aplicada','pedidos',$pid,"Campo '{$campo}' → '{$valor}'");
        $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem) VALUES (?,?)")->execute([$c['vendedor_id'],"Solicitação de edição do pedido #{$c['numero_pedido']} foi aplicada."]);
    }
    header("Location: detalhes_cancelamento.php?id=$id"); exit;
}

// Salvar comentário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comentario']) && trim($_POST['comentario'])) {
    $pdo->prepare("INSERT INTO cancelamento_comentarios (cancelamento_id, usuario_id, texto) VALUES (?,?,?)")
        ->execute([$id, $uid, trim($_POST['comentario'])]);
    audit($pdo,'cancelamento_comentario','cancelamentos',$id,"Comentário adicionado");
    header("Location: detalhes_cancelamento.php?id=$id&return_url=".urlencode($return_url)); exit;
}

$comentarios = $pdo->prepare("SELECT cc.*, u.nome AS autor_nome, u.role AS autor_role FROM cancelamento_comentarios cc LEFT JOIN usuarios u ON cc.usuario_id=u.id WHERE cc.cancelamento_id=? ORDER BY cc.created_at ASC");
$comentarios->execute([$id]); $comentarios = $comentarios->fetchAll();
?>
<?php include 'includes/header.php'; ?>

<div class="max-w-2xl mx-auto">

    <!-- Cabeçalho -->
    <div class="flex justify-between items-start mb-6 gap-4 flex-wrap">
        <div>
            <div class="flex items-center gap-3 mb-1">
                <i class="fas <?= $tipo_ico ?> text-2xl <?= $tipo_cor ?>"></i>
                <h1 class="text-2xl font-bold"><?= $tipo_lbl ?> #<?= htmlspecialchars($c['numero_pedido']) ?></h1>
            </div>
            <p class="text-gray-400 text-sm"><?= htmlspecialchars($c['cliente_nome']) ?></p>
        </div>
        <div class="flex items-center gap-3 shrink-0 flex-wrap justify-end">
            <span class="px-3 py-1.5 rounded-full text-sm font-bold <?= $st_cls ?>">
                <i class="fas <?= $st_ico ?> mr-1"></i><?= $st_lbl ?>
            </span>
            <?php if ($is_dev): ?>
            <a href="folha_devolucao.php?id=<?= $id ?>"
               class="bg-blue-700 hover:bg-blue-600 text-white text-sm px-4 py-2 rounded-xl font-bold transition flex items-center gap-2">
                <i class="fas fa-print"></i> Imprimir Folha
            </a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($return_url) ?>" class="text-gray-400 hover:text-white text-sm">
                <i class="fas fa-arrow-left mr-1"></i>Voltar
            </a>
        </div>
    </div>

    <?php if ($atrasado): ?>
    <div class="bg-red-900/30 border border-red-600 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-red-400">
        <i class="fas fa-triangle-exclamation text-xl"></i>
        Aguardando liberação há <strong><?= round($horas) ?>h</strong> — prazo de 24h excedido
    </div>
    <?php endif; ?>

    <?php if ($c['sub_status']==='divergente' && !empty($c['conferencia_obs'])): ?>
    <div class="bg-red-900/30 border border-red-600 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-red-400">
        <i class="fas fa-triangle-exclamation text-xl shrink-0"></i>
        <div><strong>Divergência na conferência:</strong> <?= htmlspecialchars($c['conferencia_obs']) ?></div>
    </div>
    <?php endif; ?>

    <!-- Dados principais -->
    <div class="bg-gray-800 rounded-2xl border border-gray-700 divide-y divide-gray-700 mb-5">
        <?php
        $rows = [
            ['Vendedor',       $c['vendedor_nome']],
            ['Cliente',        $c['cliente_nome']],
            ['Nº Pedido',      '#' . $c['numero_pedido']],
            ['Valor do Pedido', $c['valor_pedido'] > 0 ? 'R$ ' . number_format($c['valor_pedido'],2,',','.') : '—'],
            ['Cadastrado em',  date('d/m/Y \à\s H:i', strtotime($c['data_cadastro']))],
        ];
        if ($c['tipo'] !== 'edicao_pedido') $rows[] = ['Motivo', $motivo_exib];
        if ($c['nf_origem']) $rows[] = ['NF Origem', $c['nf_origem'] . ($c['data_nf'] ? ' · '.date('d/m/Y',strtotime($c['data_nf'])) : '')];
        if ($c['tipo']==='edicao_pedido' && $c['campo_editar']) {
            $campos_label = ['data_fechamento'=>'Data de Fechamento','observacoes'=>'Observações','rota'=>'Rota'];
            $rows[] = ['Campo solicitado', $campos_label[$c['campo_editar']] ?? $c['campo_editar']];
            $val_exib = $c['campo_editar']==='data_fechamento' ? date('d/m/Y',strtotime($c['valor_solicitado'])) : $c['valor_solicitado'];
            $rows[] = ['Novo valor', $val_exib];
        }
        if ($c['observacoes']) $rows[] = ['Observações', $c['observacoes']];
        foreach ($rows as [$k,$v]): ?>
        <div class="px-6 py-3 flex gap-4">
            <span class="text-gray-500 text-sm w-36 shrink-0"><?= $k ?></span>
            <span class="text-sm font-medium"><?= htmlspecialchars($v) ?></span>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Itens devolução parcial -->
    <?php if (!empty($itens)): ?>
    <div class="bg-gray-800 rounded-2xl border border-purple-700/50 mb-5">
        <div class="px-6 py-4 border-b border-gray-700">
            <h2 class="font-bold text-purple-400"><i class="fas fa-boxes-stacked mr-2"></i>Itens da Devolução</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-700/50">
                <tr>
                    <th class="px-6 py-2 text-left text-gray-400 font-medium">#</th>
                    <th class="px-6 py-2 text-left text-gray-400 font-medium">Código</th>
                    <th class="px-6 py-2 text-left text-gray-400 font-medium">Descrição</th>
                    <th class="px-6 py-2 text-right text-gray-400 font-medium">Qtd</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-700">
                <?php foreach ($itens as $i => $item): ?>
                <tr>
                    <td class="px-6 py-3 text-gray-500"><?= $i+1 ?></td>
                    <td class="px-6 py-3 font-mono font-bold text-purple-300"><?= htmlspecialchars($item['codigo_item'] ?? $item['codigo'] ?? '') ?></td>
                    <td class="px-6 py-3 text-gray-300 text-xs"><?= htmlspecialchars($item['descricao'] ?? '') ?></td>
                    <td class="px-6 py-3 text-right"><?= rtrim(rtrim(number_format((float)($item['quantidade']??1),3,',','.'), '0'), ',') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Timeline / Histórico -->
    <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 mb-5">
        <h2 class="font-bold mb-4"><i class="fas fa-timeline mr-2 text-[var(--primary)]"></i>Histórico</h2>
        <div class="space-y-4">

            <!-- Cadastro -->
            <div class="flex gap-4 items-start">
                <div class="w-8 h-8 bg-yellow-600 rounded-full flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fas fa-plus text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-medium text-sm">Solicitação cadastrada</p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($c['vendedor_nome']) ?> · <?= date('d/m/Y H:i', strtotime($c['data_cadastro'])) ?></p>
                </div>
            </div>

            <!-- Aprovação/Rejeição -->
            <?php if ($c['liberado_em']): ?>
            <div class="flex gap-4 items-start">
                <div class="w-8 h-8 <?= in_array($c['status'],['rejeitado']) ? 'bg-gray-600' : 'bg-blue-600' ?> rounded-full flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fas <?= $c['status']==='rejeitado' ? 'fa-xmark' : 'fa-check' ?> text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-medium text-sm"><?= $c['status']==='rejeitado' ? 'Rejeitado pelo gestor' : 'Aprovado pelo gestor' ?></p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($c['liberado_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($c['liberado_em'])) ?></p>
                </div>
            </div>
            <?php endif; ?>

            <!-- Recolhimento (só devoluções) -->
            <?php if ($is_dev && !empty($c['recolhimento_em'])): ?>
            <div class="flex gap-4 items-start">
                <div class="w-8 h-8 bg-purple-700 rounded-full flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fas fa-truck text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-medium text-sm">Saiu para recolhimento</p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($c['rec_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($c['recolhimento_em'])) ?></p>
                </div>
            </div>
            <?php endif; ?>

            <!-- Conferência (só devoluções) -->
            <?php if ($is_dev && !empty($c['conferido_em'])): ?>
            <div class="flex gap-4 items-start">
                <div class="w-8 h-8 <?= $c['conferencia_status']==='ok' ? 'bg-green-600' : 'bg-red-600' ?> rounded-full flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fas fa-clipboard-check text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-medium text-sm">
                        Conferência: <?= $c['conferencia_status']==='ok' ? '✅ Material OK' : '⚠️ Divergência encontrada' ?>
                    </p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($c['cnf_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($c['conferido_em'])) ?></p>
                    <?php if (!empty($c['conferencia_obs'])): ?>
                    <p class="text-xs <?= $c['conferencia_status']==='ok' ? 'text-green-400' : 'text-red-400' ?> mt-1 italic">"<?= htmlspecialchars($c['conferencia_obs']) ?>"</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Conclusão -->
            <?php if ($c['finalizado_em']): ?>
            <div class="flex gap-4 items-start">
                <div class="w-8 h-8 <?= $c['status']==='devolvido' ? 'bg-green-600' : 'bg-red-700' ?> rounded-full flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fas fa-check-double text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-medium text-sm"><?= $c['status']==='devolvido' ? 'Devolução concluída' : 'Cancelamento executado' ?></p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($c['finalizado_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($c['finalizado_em'])) ?></p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Ações -->
    <?php
    $action_page = $is_dev ? 'devolucoes.php' : 'cancelamentos.php';
    $eff_sub = $c['sub_status'] ?? '';
    ?>

    <?php if ($is_admin && $c['status']==='aguardando_liberacao'): ?>
    <div class="flex gap-3 mb-5">
        <form method="POST" action="<?= $action_page ?>" class="flex-1">
            <input type="hidden" name="canc_id" value="<?= $id ?>">
            <button name="acao" value="aprovar" class="w-full bg-green-700 hover:bg-green-600 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-check mr-2"></i>Aprovar
            </button>
        </form>
        <form method="POST" action="<?= $action_page ?>" class="flex-1" onsubmit="return confirm('Rejeitar?')">
            <input type="hidden" name="canc_id" value="<?= $id ?>">
            <button name="acao" value="rejeitar" class="w-full bg-red-800 hover:bg-red-700 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-xmark mr-2"></i>Rejeitar
            </button>
        </form>
    </div>

    <?php elseif ($is_admin && $c['tipo']==='edicao_pedido' && $c['status']==='aprovado' && $c['pedido_ref_id']): ?>
    <form method="POST" class="mb-5" onsubmit="return confirm('Aplicar essa alteração ao pedido?')">
        <input type="hidden" name="aplicar_edicao" value="1">
        <button type="submit" class="w-full bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
            <i class="fas fa-pen-to-square mr-2"></i>Aplicar Alteração no Pedido
        </button>
    </form>

    <?php elseif (($is_exped||$is_admin) && $is_dev && $c['status']==='aprovado' && empty($eff_sub)): ?>
    <!-- Devolução aprovada → iniciar recolhimento -->
    <form method="POST" action="devolucoes.php" class="mb-5" onsubmit="return confirm('Iniciar recolhimento?')">
        <input type="hidden" name="canc_id" value="<?= $id ?>">
        <button name="acao" value="recolher" class="w-full bg-purple-700 hover:bg-purple-600 text-white py-3 rounded-xl font-bold transition">
            <i class="fas fa-truck mr-2"></i>Iniciar Recolhimento
        </button>
    </form>

    <?php elseif (($is_exped||$is_admin) && $eff_sub==='em_recolhimento'): ?>
    <!-- Material em recolhimento → marcar chegada -->
    <form method="POST" action="devolucoes.php" class="mb-5" onsubmit="return confirm('Material chegou?')">
        <input type="hidden" name="canc_id" value="<?= $id ?>">
        <button name="acao" value="chegou" class="w-full bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
            <i class="fas fa-box-open mr-2"></i>Material Chegou — Registrar
        </button>
    </form>

    <?php elseif (($is_exped||$is_admin) && $eff_sub==='aguardando_conferencia'): ?>
    <!-- Aguardando conferência → abrir modal de conferência -->
    <div class="mb-5">
        <div class="bg-orange-900/20 border border-orange-600 rounded-xl px-5 py-3 mb-3 flex items-center gap-3 text-sm text-orange-300">
            <i class="fas fa-clipboard-check text-xl shrink-0"></i>
            <div>Material recebido — realize a conferência antes de concluir a devolução.</div>
        </div>
        <div class="flex gap-3">
            <button onclick="abrirConferencia(<?= $id ?>, '<?= htmlspecialchars(addslashes($c['numero_pedido'])) ?>', '<?= htmlspecialchars(addslashes($c['cliente_nome'])) ?>')"
                    class="flex-1 bg-green-700 hover:bg-green-600 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-check-circle mr-2"></i>Material OK — Confirmar
            </button>
            <button onclick="abrirConferencia(<?= $id ?>, '<?= htmlspecialchars(addslashes($c['numero_pedido'])) ?>', '<?= htmlspecialchars(addslashes($c['cliente_nome'])) ?>', 'divergente')"
                    class="flex-1 bg-red-700 hover:bg-red-600 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-triangle-exclamation mr-2"></i>Divergente
            </button>
        </div>
    </div>

    <?php elseif (($is_exped||$is_admin) && $eff_sub==='divergente'): ?>
    <!-- Divergente → reabrir para nova conferência -->
    <div class="mb-5">
        <div class="bg-red-900/20 border border-red-600 rounded-xl px-5 py-3 mb-3 flex items-center gap-3 text-sm text-red-300">
            <i class="fas fa-triangle-exclamation text-xl shrink-0"></i>
            <div>Divergência registrada — corrija e realize nova conferência, ou encaminhe para o gestor.</div>
        </div>
        <form method="POST" action="devolucoes.php" onsubmit="return confirm('Reabrir para nova conferência?')">
            <input type="hidden" name="canc_id" value="<?= $id ?>">
            <button name="acao" value="reconferirapp" class="w-full bg-gray-700 hover:bg-gray-600 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-rotate-right mr-2"></i>Reabrir para Nova Conferência
            </button>
        </form>
    </div>

    <?php elseif (($is_exped||$is_admin) && !$is_dev && $c['status']==='aprovado'): ?>
    <!-- Cancelamento aprovado → executar -->
    <form method="POST" action="cancelamentos.php" class="mb-5" onsubmit="return confirm('Confirmar cancelamento?')">
        <input type="hidden" name="canc_id" value="<?= $id ?>">
        <button name="acao" value="finalizar" class="w-full bg-blue-700 hover:bg-blue-600 text-white py-3 rounded-xl font-bold transition">
            <i class="fas fa-check-double mr-2"></i>Executar Cancelamento
        </button>
    </form>
    <?php endif; ?>

    <!-- Comentários -->
    <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 mb-5">
        <h2 class="font-bold mb-4"><i class="fas fa-comments mr-2 text-[var(--primary)]"></i>Comentários (<?= count($comentarios) ?>)</h2>
        <?php if (empty($comentarios)): ?>
            <p class="text-gray-500 text-sm text-center py-4">Nenhum comentário ainda.</p>
        <?php else: ?>
        <div class="space-y-4 mb-4">
            <?php foreach ($comentarios as $cm):
                $role_cls = ['admin'=>'text-orange-400','expedicao'=>'text-blue-400','vendedor'=>'text-green-400'][$cm['autor_role']] ?? 'text-gray-400'; ?>
            <div class="flex gap-3 items-start">
                <div class="w-8 h-8 rounded-full bg-gray-700 flex items-center justify-center shrink-0 mt-0.5">
                    <i class="fas fa-user text-gray-400 text-xs"></i>
                </div>
                <div class="flex-1 bg-gray-700/50 rounded-xl p-3">
                    <div class="flex justify-between items-center mb-1">
                        <span class="text-sm font-medium <?= $role_cls ?>"><?= htmlspecialchars($cm['autor_nome']) ?></span>
                        <span class="text-xs text-gray-500"><?= date('d/m H:i', strtotime($cm['created_at'])) ?></span>
                    </div>
                    <p class="text-sm text-gray-300"><?= nl2br(htmlspecialchars($cm['texto'])) ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <form method="POST" class="flex gap-3 mt-2">
            <textarea name="comentario" rows="2" placeholder="Escrever comentário..."
                      class="flex-1 p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm resize-none"></textarea>
            <button type="submit" class="btn-primary px-4 py-2 rounded-xl font-bold text-sm hover:opacity-90 self-end">
                <i class="fas fa-paper-plane"></i>
            </button>
        </form>
    </div>

</div>

<!-- ══ Modal Conferência (devoluções) ════════════════════════════ -->
<?php if (($is_exped || $is_admin) && $is_dev): ?>
<div id="modal-conferencia" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="document.getElementById('modal-conferencia').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-md shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-xl font-bold text-orange-400"><i class="fas fa-clipboard-check mr-2"></i>Conferência de Devolução</h2>
                <button onclick="document.getElementById('modal-conferencia').classList.add('hidden')" class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <form method="POST" action="devolucoes.php" class="p-5 space-y-4" id="form-conferencia">
                <input type="hidden" name="canc_id" value="<?= $id ?>">
                <input type="hidden" name="acao" value="conferir">
                <input type="hidden" name="conf_status" id="conf-status-hidden" value="">
                <p class="text-gray-300 text-sm">Pedido <strong class="text-white">#<?= htmlspecialchars($c['numero_pedido']) ?></strong> — <span class="text-gray-400"><?= htmlspecialchars($c['cliente_nome']) ?></span></p>

                <!-- Resultado -->
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" id="btn-conf-ok" onclick="selectConf('ok')"
                            class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500">
                        <i class="fas fa-check-circle text-3xl text-gray-500 block mb-2" id="icon-conf-ok"></i>
                        <span class="text-sm font-bold text-gray-300 block">Material OK</span>
                        <span class="text-xs text-gray-500">Devolução concluída</span>
                    </button>
                    <button type="button" id="btn-conf-div" onclick="selectConf('divergente')"
                            class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500">
                        <i class="fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2" id="icon-conf-div"></i>
                        <span class="text-sm font-bold text-gray-300 block">Divergente</span>
                        <span class="text-xs text-gray-500">Voltar ao cliente</span>
                    </button>
                </div>

                <!-- Observações -->
                <div>
                    <label class="block mb-1.5 text-gray-300 text-sm font-medium">
                        Observações <span id="conf-obs-req" class="text-red-400 text-xs hidden">* obrigatório para divergência</span>
                    </label>
                    <textarea name="conf_obs" id="conf-obs" rows="3"
                              class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none text-sm"
                              placeholder="Descreva o estado do material, itens verificados, ou o motivo da divergência..."></textarea>
                </div>

                <div class="flex gap-3">
                    <button type="submit" class="flex-1 bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
                        <i class="fas fa-save mr-2"></i>Registrar Conferência
                    </button>
                    <button type="button" onclick="document.getElementById('modal-conferencia').classList.add('hidden')"
                            class="flex-1 bg-gray-700 hover:bg-gray-600 py-3 rounded-xl font-bold transition">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function selectConf(val) {
    document.getElementById('conf-status-hidden').value = val;
    const btnOk  = document.getElementById('btn-conf-ok');
    const btnDiv = document.getElementById('btn-conf-div');
    const icoOk  = document.getElementById('icon-conf-ok');
    const icoDiv = document.getElementById('icon-conf-div');
    if (val === 'ok') {
        btnOk.className  = 'border-2 border-green-500 bg-green-900/30 rounded-xl p-4 text-center transition';
        btnDiv.className = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
        icoOk.className  = 'fas fa-check-circle text-3xl text-green-400 block mb-2';
        icoDiv.className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
        document.getElementById('conf-obs-req').classList.add('hidden');
    } else {
        btnDiv.className = 'border-2 border-red-500 bg-red-900/30 rounded-xl p-4 text-center transition';
        btnOk.className  = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500';
        icoDiv.className = 'fas fa-triangle-exclamation text-3xl text-red-400 block mb-2';
        icoOk.className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
        document.getElementById('conf-obs-req').classList.remove('hidden');
        document.getElementById('conf-obs').focus();
    }
}
function abrirConferencia(id, pedido, cliente, preselect) {
    // Reset state
    document.getElementById('conf-status-hidden').value = '';
    document.getElementById('conf-obs').value = '';
    document.getElementById('conf-obs-req').classList.add('hidden');
    ['btn-conf-ok','btn-conf-div'].forEach(bid => {
        document.getElementById(bid).className = bid === 'btn-conf-ok'
            ? 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500'
            : 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
    });
    document.getElementById('icon-conf-ok').className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
    document.getElementById('icon-conf-div').className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
    // Pre-select if passed
    if (preselect) selectConf(preselect);
    document.getElementById('modal-conferencia').classList.remove('hidden');
}
document.getElementById('form-conferencia')?.addEventListener('submit', function(e) {
    const status = document.getElementById('conf-status-hidden').value;
    if (!status) { e.preventDefault(); alert('Selecione OK ou Divergente.'); return; }
    if (status === 'divergente' && !document.getElementById('conf-obs').value.trim()) {
        e.preventDefault();
        alert('Descreva a divergência no campo de observações.');
        document.getElementById('conf-obs').focus();
    }
});
</script>
<?php endif; ?>


<!-- Modal Conferência Expedição -->
<?php if (($is_exped || $is_admin) && $is_dev): ?>
<div id="modal-conf-exped" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="document.getElementById('modal-conf-exped').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-md shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-xl font-bold text-orange-400"><i class="fas fa-clipboard-check mr-2"></i>Conferência</h2>
                <button onclick="document.getElementById('modal-conf-exped').classList.add('hidden')" class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <form method="POST" action="devolucoes.php" id="form-conf-exped" class="p-5 space-y-4">
                <input type="hidden" name="canc_id" value="<?= $id ?>">
                <input type="hidden" name="acao" value="conferir_expedicao">
                <input type="hidden" name="conf_status" id="conf-status-val" value="">
                <p class="text-gray-300 text-sm">Pedido <strong id="conf-ref" class="text-white"></strong></p>
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" id="btn-ok" onclick="selConf('ok')" class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500">
                        <i class="fas fa-check-circle text-3xl text-gray-500 block mb-2" id="ico-ok"></i>
                        <span class="text-sm font-bold text-gray-300 block">Material OK</span>
                        <span class="text-xs text-gray-500">Liberar para gestor</span>
                    </button>
                    <button type="button" id="btn-div" onclick="selConf('divergente')" class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500">
                        <i class="fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2" id="ico-div"></i>
                        <span class="text-sm font-bold text-gray-300 block">Divergente</span>
                        <span class="text-xs text-gray-500">Registrar problema</span>
                    </button>
                </div>
                <div>
                    <label class="block mb-1.5 text-gray-300 text-sm font-medium">Observações <span id="obs-req" class="text-red-400 text-xs hidden">* obrigatório para divergência</span></label>
                    <textarea name="conf_obs" id="conf-obs" rows="3" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none text-sm" placeholder="Descreva o estado do material..."></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="submit" class="flex-1 bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition"><i class="fas fa-save mr-2"></i>Registrar</button>
                    <button type="button" onclick="document.getElementById('modal-conf-exped').classList.add('hidden')" class="flex-1 bg-gray-700 hover:bg-gray-600 py-3 rounded-xl font-bold transition">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Modal Finalizar -->
<div id="modal-finalizar" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70" onclick="document.getElementById('modal-finalizar').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-sm shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-lg font-bold text-green-400"><i class="fas fa-check-double mr-2"></i>Finalizar Devolução</h2>
                <button onclick="document.getElementById('modal-finalizar').classList.add('hidden')" class="text-gray-400 hover:text-white"><i class="fas fa-xmark text-xl"></i></button>
            </div>
            <form method="POST" action="devolucoes.php" class="p-5 space-y-4">
                <input type="hidden" name="canc_id" value="<?= $id ?>">
                <input type="hidden" name="acao" value="finalizar">
                <p class="text-gray-300 text-sm">Pedido <strong id="fin-ref" class="text-white"></strong></p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Nº NF Devolução</label>
                        <input type="text" name="nf_origem" id="fin-nf" placeholder="Ex: 4324" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-green-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Data da NF</label>
                        <input type="date" name="data_nf" id="fin-dnf" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-green-400 focus:outline-none">
                    </div>
                </div>
                <button type="submit" class="w-full bg-green-700 hover:bg-green-600 text-white py-3 rounded-xl font-bold transition" onclick="return confirm('Confirmar finalização?')">
                    <i class="fas fa-check-double mr-2"></i>Finalizar
                </button>
            </form>
        </div>
    </div>
</div>
<script>
function selConf(val) {
    document.getElementById('conf-status-val').value = val;
    const btnOk = document.getElementById('btn-ok'), btnDiv = document.getElementById('btn-div');
    const icoOk = document.getElementById('ico-ok'), icoDiv = document.getElementById('ico-div');
    if (val === 'ok') {
        btnOk.className  = 'border-2 border-green-500 bg-green-900/30 rounded-xl p-4 text-center transition';
        btnDiv.className = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
        icoOk.className  = 'fas fa-check-circle text-3xl text-green-400 block mb-2';
        icoDiv.className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
        document.getElementById('obs-req').classList.add('hidden');
    } else {
        btnDiv.className = 'border-2 border-red-500 bg-red-900/30 rounded-xl p-4 text-center transition';
        btnOk.className  = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500';
        icoDiv.className = 'fas fa-triangle-exclamation text-3xl text-red-400 block mb-2';
        icoOk.className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
        document.getElementById('obs-req').classList.remove('hidden');
        document.getElementById('conf-obs').focus();
    }
}
function abrirConf(id, ref) {
    document.getElementById('conf-status-val').value = '';
    document.getElementById('conf-obs').value = '';
    document.getElementById('obs-req').classList.add('hidden');
    ['btn-ok','btn-div'].forEach(bid => {
        document.getElementById(bid).className = bid==='btn-ok'
            ? 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500'
            : 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
    });
    document.getElementById('ico-ok').className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
    document.getElementById('ico-div').className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
    document.getElementById('conf-ref').textContent = ref;
    document.getElementById('modal-conf-exped').classList.remove('hidden');
}
function abrirFinalizar(id, ref, nf, dnf) {
    document.getElementById('fin-ref').textContent = ref;
    document.getElementById('fin-nf').value  = nf  || '';
    document.getElementById('fin-dnf').value = dnf || '';
    document.getElementById('modal-finalizar').classList.remove('hidden');
}
document.getElementById('form-conf-exped')?.addEventListener('submit', function(e) {
    const s = document.getElementById('conf-status-val').value;
    if (!s) { e.preventDefault(); alert('Selecione OK ou Divergente.'); return; }
    if (s === 'divergente' && !document.getElementById('conf-obs').value.trim()) {
        e.preventDefault(); alert('Descreva a divergência.'); document.getElementById('conf-obs').focus();
    }
});
</script>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>
