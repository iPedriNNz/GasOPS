<?php
/**
 * cancelamentos.php — Tela de Gestão de Cancelamentos
 *
 * Lista e gerencia solicitações de cancelamento (is_devolucao=0) registradas
 * na tabela `cancelamentos`. Separado das devoluções por flag is_devolucao.
 *
 * Fluxo de status:
 *   aguardando_liberacao → aprovado → finalizado (expedicao confirma)
 *                       ↘ rejeitado
 *
 * Permissões:
 *   vendedor    — vê próprias solicitações, pode criar novo cancelamento
 *   expedicao   — vê aprovados, pode finalizar
 *   admin       — vê tudo, pode aprovar/rejeitar/editar/excluir
 *
 * Timer regressivo: 10 min para aprovação; urgente (vermelho) após 5 min.
 * Paginação com filtros por status e busca textual.
 * Exportação via exportar_cancelamentos.php (CSV e PDF).
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}



$role     = $_SESSION['role'];
$user_id  = $_SESSION['user_id'];
$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';

// Vista de arquivados — somente admin
$ver_arquivados = $is_admin && isset($_GET['arquivados']);

function notifCanc(PDO $pdo, string $msg, array $roles): void {
    $ph = implode(',', array_fill(0, count($roles), '?'));
    $s  = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ($ph)"); $s->execute($roles);
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid)
        $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem) VALUES (?,?)")->execute([$uid, $msg]);
}

// ── POST: ações de status, excluir, editar ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cid  = (int)($_POST['canc_id'] ?? 0);
    $acao = $_POST['acao'] ?? '';

    // EXCLUIR (só admin)
    if ($acao === 'excluir' && $is_admin && $cid) {
        $pdo->prepare("DELETE FROM cancelamentos_itens WHERE cancelamento_id=?")->execute([$cid]);
        $pdo->prepare("DELETE FROM cancelamentos WHERE id=?")->execute([$cid]);
        audit($pdo, 'cancelamento_excluido', 'cancelamentos', $cid, "Excluído pelo admin");
        $_SESSION['toast'] = ['msg'=>'Cancelamento excluído.','type'=>'info'];
        header('Location: cancelamentos.php'); exit;
    }

    // SALVAR EDIÇÃO (só admin)
    if ($acao === 'salvar_edicao' && $is_admin && $cid) {
        $np   = trim($_POST['edit_numero_pedido'] ?? '');
        $cli  = trim($_POST['edit_cliente_nome']  ?? '');
        $val  = (float)str_replace(['.', ','], ['', '.'], $_POST['edit_valor_pedido'] ?? '0');
        $mid  = !empty($_POST['edit_motivo_id']) && $_POST['edit_motivo_id'] !== 'outro' ? (int)$_POST['edit_motivo_id'] : null;
        $mout = $mid === null ? trim($_POST['edit_motivo_outro'] ?? '') : null;
        $obs  = trim($_POST['edit_observacoes'] ?? '');
        $pdo->prepare("UPDATE cancelamentos SET numero_pedido=?,cliente_nome=?,valor_pedido=?,motivo_id=?,motivo_outro=?,observacoes=? WHERE id=?")
            ->execute([$np, $cli, $val, $mid, $mout, $obs, $cid]);
        audit($pdo, 'cancelamento_editado', 'cancelamentos', $cid, "Editado pelo admin");
        $_SESSION['toast'] = ['msg'=>'Cancelamento atualizado.','type'=>'success'];
        header('Location: cancelamentos.php'); exit;
    }

    // AÇÕES DE STATUS
    if ($cid && $acao) {
        $stmt_c = $pdo->prepare("SELECT * FROM cancelamentos WHERE id=?"); $stmt_c->execute([$cid]);
        $canc = $stmt_c->fetch();
        if ($canc) {
            $tlbl = ['cancelamento'=>'Cancelamento','edicao_pedido'=>'Edição de Pedido'][$canc['tipo']] ?? 'Solicitação';
            $ref  = "#{$canc['numero_pedido']} ({$canc['cliente_nome']})";
            if ($acao==='aprovar' && $is_admin && $canc['status']==='aguardando_liberacao') {
                $pdo->prepare("UPDATE cancelamentos SET status='aprovado',liberado_por=?,liberado_em=NOW() WHERE id=?")->execute([$user_id,$cid]);
                if ($canc['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$canc['vendedor_id'],"{$tlbl} {$ref} foi APROVADO pelo gestor"]);
                notifCanc($pdo,"Cancelamento aprovado: {$tlbl} {$ref} — aguardando execucao",['expedicao']);
                audit($pdo,'cancelamento_status','cancelamentos',$cid,"Aprovado: {$tlbl} {$ref}");
                $_SESSION['toast']=['msg'=>'Cancelamento aprovado!','type'=>'success'];
            } elseif ($acao==='rejeitar' && $is_admin && $canc['status']==='aguardando_liberacao') {
                $pdo->prepare("UPDATE cancelamentos SET status='rejeitado',liberado_por=?,liberado_em=NOW() WHERE id=?")->execute([$user_id,$cid]);
                if ($canc['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$canc['vendedor_id'],"{$tlbl} {$ref} foi REJEITADO"]);
                audit($pdo,'cancelamento_status','cancelamentos',$cid,"Rejeitado: {$tlbl} {$ref}");
                $_SESSION['toast']=['msg'=>'Solicitação rejeitada.','type'=>'info'];
            } elseif ($acao==='finalizar' && ($is_exped||$is_admin) && $canc['status']==='aprovado') {
                $sf = 'cancelado';
                $pdo->prepare("UPDATE cancelamentos SET status=?,finalizado_por=?,finalizado_em=NOW() WHERE id=?")->execute([$sf,$user_id,$cid]);
                if ($canc['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$canc['vendedor_id'],"{$tlbl} {$ref} foi CANCELADO pela expedicao"]);
                notifCanc($pdo,"{$tlbl} {$ref} foi CANCELADO pela expedicao",['admin']);
                audit($pdo,'cancelamento_status','cancelamentos',$cid,"Cancelado: {$tlbl} {$ref}");
                $_SESSION['toast']=['msg'=>'Pedido cancelado!','type'=>'success'];
            }
        }
    }
    header('Location: cancelamentos.php?'.http_build_query(array_diff_key($_GET,['canc_id'=>'','acao'=>'']))); exit;
}

// ── Filtros ────────────────────────────────────────────────────
$status_filtro = $_GET['status'] ?? 'all';
$busca         = trim($_GET['busca'] ?? '');
$pagina        = max(1,(int)($_GET['pagina']??1));
$por_pagina    = 20;
$offset        = ($pagina-1)*$por_pagina;

$where  = [$ver_arquivados ? 'c.arquivado=1' : 'c.arquivado=0', "c.tipo='cancelamento'"];
// Badge de arquivados
$ta_canc_stmt = $pdo->query("SELECT COUNT(*) FROM cancelamentos WHERE arquivado=1 AND tipo='cancelamento'");
$total_arq_canc = $is_admin ? (int)$ta_canc_stmt->fetchColumn() : 0;
$params = [];
if ($role==='vendedor') { $where[]="c.vendedor_id=?"; $params[]=$user_id; }
elseif ($is_exped)      { $where[]="c.status IN('aprovado','cancelado','rejeitado')"; }
if ($status_filtro!=='all') { $where[]="c.status=?"; $params[]=$status_filtro; }
if ($busca) { $where[]="(c.numero_pedido LIKE ? OR c.cliente_nome LIKE ? OR u.nome LIKE ?)"; $params=array_merge($params,["%$busca%","%$busca%","%$busca%"]); }
$where_sql='WHERE '.implode(' AND ',$where);

$total=(int)$pdo->prepare("SELECT COUNT(*) FROM cancelamentos c LEFT JOIN usuarios u ON c.vendedor_id=u.id $where_sql")->execute($params)?$pdo->prepare("SELECT COUNT(*) FROM cancelamentos c LEFT JOIN usuarios u ON c.vendedor_id=u.id $where_sql")->execute($params):0;
$stmt_cnt=$pdo->prepare("SELECT COUNT(*) FROM cancelamentos c LEFT JOIN usuarios u ON c.vendedor_id=u.id $where_sql"); $stmt_cnt->execute($params); $total=(int)$stmt_cnt->fetchColumn();
$total_pags=max(1,ceil($total/$por_pagina));

$stmt=$pdo->prepare("SELECT c.*,UNIX_TIMESTAMP(c.data_cadastro) AS ts_unix,COALESCE(u.nome,c.vendedor_nome_manual,'—') AS vendedor_nome,m.nome AS motivo_nome FROM cancelamentos c LEFT JOIN usuarios u ON c.vendedor_id=u.id LEFT JOIN motivos_cancelamento m ON c.motivo_id=m.id $where_sql ORDER BY c.data_cadastro DESC LIMIT $por_pagina OFFSET $offset");
$stmt->execute($params); $lista=$stmt->fetchAll();

$stmt_b=$pdo->prepare("SELECT status,COUNT(*) AS cnt FROM cancelamentos WHERE arquivado=0 AND tipo='cancelamento'".($role==='vendedor'?" AND vendedor_id=$user_id":"").($is_exped?" AND status IN('aprovado','cancelado')":"")." GROUP BY status");
$stmt_b->execute(); $badges=array_column($stmt_b->fetchAll(),'cnt','status');

$motivos_all=$pdo->query("SELECT * FROM motivos_cancelamento WHERE ativo=1 ORDER BY nome")->fetchAll();

function cancDisplay(array $c): array {
    $st=['aguardando_liberacao'=>['Aguardando','bg-yellow-600','fa-clock'],'aprovado'=>['Aprovado','bg-blue-600','fa-thumbs-up'],'cancelado'=>['Cancelado','bg-red-700','fa-ban'],'rejeitado'=>['Rejeitado','bg-gray-600','fa-xmark'],'aplicado'=>['Aplicado','bg-green-600','fa-check']];
    $ts = isset($c['ts_unix']) ? (int)$c['ts_unix'] : strtotime($c['data_cadastro']);
    $secs = max(0, time() - $ts);
    $mins = $secs/60;
    $PRAZO = 10; // minutos
    $urgente=$c['status']==='aguardando_liberacao'&&$mins>($PRAZO/2);
    $vencido=$c['status']==='aguardando_liberacao'&&$mins>$PRAZO;
    $sd=$st[$c['status']]??['?','bg-gray-500','fa-circle'];
    if($urgente) $sd=['Urgente','bg-red-600','fa-circle-exclamation'];
    return [$sd,$urgente,$mins,$secs,$PRAZO];
}
$base_url='?'.http_build_query(array_diff_key($_GET,['pagina'=>''])).'&pagina=';
?>
<?php include 'includes/header.php'; ?>

<!-- Modal: Novo Cancelamento -->
<div id="modal-canc" class="fixed inset-0 z-50 hidden" x-data="{}" @keydown.escape.window="document.getElementById('modal-canc').classList.add('hidden')">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="document.getElementById('modal-canc').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-2xl max-h-[90vh] overflow-y-auto shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700 sticky top-0 bg-gray-900 z-10">
                <h2 class="text-xl font-bold text-red-400"><i class="fas fa-ban mr-2"></i><?= $is_admin||$is_exped ? 'Registrar Cancelamento' : 'Solicitar Cancelamento' ?></h2>
                <button onclick="document.getElementById('modal-canc').classList.add('hidden')" class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <div class="p-5">
                <?php
                // Incluir form inline
                ob_start();
                $is_popup_inline = true;
                ?>
                <?php
                $cadastro_rapido_inline = $is_admin || $is_exped;
                $motivos_inline    = $motivos_all;
                $vendedores_inline = $pdo->query("SELECT id,nome,apelido FROM usuarios WHERE role='vendedor' ORDER BY nome")->fetchAll();
                $rotas_inline      = $pdo->query("SELECT id,nome FROM rotas ORDER BY nome")->fetchAll();
                ?>
                <form method="POST" action="cadastro_cancelamento.php" class="space-y-5"
                      x-data="{tipo:'cancelamento',motivoSel:'',campoEditar:''}">
                    <?php if ($is_admin): ?>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="cursor-pointer"><input type="radio" name="tipo" value="cancelamento" x-model="tipo" class="sr-only">
                            <div :class="tipo==='cancelamento'?'border-red-500 bg-red-900/30 text-red-400':'border-gray-600 text-gray-400'" class="border-2 rounded-xl p-3 text-center transition cursor-pointer"><i class="fas fa-ban text-xl mb-1 block"></i><span class="text-xs font-bold">Cancelamento</span></div>
                        </label>
                        <label class="cursor-pointer"><input type="radio" name="tipo" value="edicao_pedido" x-model="tipo" class="sr-only">
                            <div :class="tipo==='edicao_pedido'?'border-orange-500 bg-orange-900/30 text-orange-400':'border-gray-600 text-gray-400'" class="border-2 rounded-xl p-3 text-center transition cursor-pointer"><i class="fas fa-pen-to-square text-xl mb-1 block"></i><span class="text-xs font-bold">Editar Pedido</span></div>
                        </label>
                    </div>
                    <?php else: ?><input type="hidden" name="tipo" value="cancelamento"><?php endif; ?>

                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="block mb-1.5 text-gray-300 text-xs font-medium">Nº Pedido *</label>
                            <input type="text" name="numero_pedido" oninput="buscarPedidoModal(this,'m_cli','m_ref')" required autocomplete="off"
                                   class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-red-400 focus:outline-none">
                            <div id="m_fb" class="mt-1 text-xs min-h-[14px]"></div>
                            <input type="hidden" name="pedido_ref_id" id="m_ref">
                        </div>
                        <div><label class="block mb-1.5 text-gray-300 text-xs font-medium">Cliente *</label>
                            <input type="text" name="cliente_nome" id="m_cli" required
                                   class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-red-400 focus:outline-none">
                        </div>
                    </div>

                    <div x-show="tipo!=='edicao_pedido'"><label class="block mb-1.5 text-gray-300 text-xs font-medium">Valor (R$)</label>
                        <input type="text" name="valor_pedido" placeholder="0,00"
                               class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-red-400 focus:outline-none"></div>

                    <?php if ($cadastro_rapido_inline): ?>
                    <div><label class="block mb-1.5 text-gray-300 text-xs font-medium">Vendedor *</label>
                        <select name="vendedor_id" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-red-400 focus:outline-none">
                            <option value="">— Selecione —</option>
                            <?php foreach ($vendedores_inline as $v): ?><option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['apelido']?:$v['nome']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <?php if ($is_admin): ?>
                    <div x-show="tipo==='edicao_pedido'" x-transition class="bg-orange-900/20 border border-orange-700 rounded-xl p-3 space-y-3">
                        <div class="grid grid-cols-3 gap-2">
                            <?php foreach (['data_fechamento'=>['Data','fa-calendar'],'observacoes'=>['Obs.','fa-note-sticky'],'rota'=>['Rota','fa-route']] as $c=>[$cl,$ci]): ?>
                            <label class="cursor-pointer"><input type="radio" name="campo_editar" value="<?= $c ?>" x-model="campoEditar" class="sr-only">
                                <div :class="campoEditar==='<?= $c ?>'?'border-orange-500 text-orange-400':'border-gray-600 text-gray-400'" class="border-2 rounded-xl p-2 text-center transition"><i class="fas <?= $ci ?> block mb-0.5"></i><span class="text-xs"><?= $cl ?></span></div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <div x-show="campoEditar==='data_fechamento'"><input type="date" name="valor_solicitado" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:outline-none"></div>
                        <div x-show="campoEditar==='observacoes'"><textarea name="valor_solicitado" rows="2" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:outline-none" placeholder="Nova observação..."></textarea></div>
                        <div x-show="campoEditar==='rota'"><select name="valor_solicitado" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:outline-none"><option value="">—</option><?php foreach($rotas_inline as $r):?><option value="<?=htmlspecialchars($r['nome'])?>"><?=htmlspecialchars($r['nome'])?></option><?php endforeach;?></select></div>
                    </div>
                    <?php endif; ?>

                    <div x-show="tipo==='cancelamento'" x-transition>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Motivo *</label>
                        <div class="space-y-1 max-h-36 overflow-y-auto pr-1">
                            <?php foreach ($motivos_inline as $m): ?>
                            <label class="flex items-center gap-2 p-2 bg-gray-700/50 rounded-lg hover:bg-gray-700 cursor-pointer border border-transparent" :class="motivoSel==='<?=$m['id']?>'?'border-red-500':''">
                                <input type="radio" name="motivo_id" value="<?=$m['id']?>" x-model="motivoSel" class="accent-red-500">
                                <span class="text-xs"><?=htmlspecialchars($m['nome'])?></span>
                            </label>
                            <?php endforeach; ?>
                            <label class="flex items-center gap-2 p-2 bg-gray-700/50 rounded-lg hover:bg-gray-700 cursor-pointer border border-transparent" :class="motivoSel==='outro'?'border-red-500':''">
                                <input type="radio" name="motivo_id" value="outro" x-model="motivoSel" class="accent-red-500">
                                <span class="text-xs text-orange-400"><i class="fas fa-pen mr-1"></i>Outro...</span>
                            </label>
                        </div>
                        <div x-show="motivoSel==='outro'" x-transition class="mt-2">
                            <input type="text" name="motivo_outro" placeholder="Descreva..." class="w-full p-2.5 bg-gray-700 rounded-xl border border-orange-500 text-sm focus:outline-none">
                        </div>
                    </div>

                    <textarea name="observacoes" rows="2" x-show="tipo!=='edicao_pedido'"
                              class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:outline-none" placeholder="Observações..."></textarea>

                    <button type="submit" class="w-full btn-primary py-3 rounded-xl font-bold hover:opacity-90 transition">
                        <template x-if="tipo==='edicao_pedido'"><span><i class="fas fa-paper-plane mr-1"></i>Enviar Solicitação</span></template>
                        <template x-if="tipo==='cancelamento'"><span><i class="<?= $is_admin||$is_exped?'fas fa-check-double':'fas fa-paper-plane' ?> mr-1"></i><?= $is_admin||$is_exped?'Registrar e Finalizar':'Solicitar Cancelamento' ?></span></template>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Editar Cancelamento (só admin) -->
<?php if ($is_admin): ?>
<div id="modal-edit-canc" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70" onclick="fecharEditCanc()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-lg shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-lg font-bold text-orange-400"><i class="fas fa-pen-to-square mr-2"></i>Editar Cancelamento</h2>
                <button onclick="fecharEditCanc()" class="text-gray-400 hover:text-white"><i class="fas fa-xmark text-xl"></i></button>
            </div>
            <form method="POST" class="p-5 space-y-4">
                <input type="hidden" name="acao" value="salvar_edicao">
                <input type="hidden" name="canc_id" id="edit_canc_id">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="block mb-1 text-gray-400 text-xs">Nº Pedido</label>
                        <input type="text" name="edit_numero_pedido" id="edit_np" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-orange-400 focus:outline-none"></div>
                    <div><label class="block mb-1 text-gray-400 text-xs">Cliente</label>
                        <input type="text" name="edit_cliente_nome" id="edit_cli" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-orange-400 focus:outline-none"></div>
                </div>
                <div><label class="block mb-1 text-gray-400 text-xs">Valor (R$)</label>
                    <input type="text" name="edit_valor_pedido" id="edit_val" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-orange-400 focus:outline-none"></div>
                <div><label class="block mb-1 text-gray-400 text-xs">Motivo</label>
                    <select name="edit_motivo_id" id="edit_mid" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-orange-400 focus:outline-none">
                        <option value="">— Selecione —</option>
                        <?php foreach ($motivos_all as $m): ?><option value="<?=$m['id']?>"><?=htmlspecialchars($m['nome'])?></option><?php endforeach; ?>
                        <option value="outro">Outro...</option>
                    </select>
                    <input type="text" name="edit_motivo_outro" id="edit_mout" placeholder="Descreva o motivo..." class="w-full mt-2 p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-orange-400 focus:outline-none hidden">
                </div>
                <div><label class="block mb-1 text-gray-400 text-xs">Observações</label>
                    <textarea name="edit_observacoes" id="edit_obs" rows="3" class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-orange-400 focus:outline-none"></textarea></div>
                <div class="flex gap-3 pt-2">
                    <button type="submit" class="flex-1 bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition"><i class="fas fa-save mr-1"></i>Salvar</button>
                    <button type="button" onclick="fecharEditCanc()" class="flex-1 bg-gray-700 hover:bg-gray-600 py-3 rounded-xl font-bold transition">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Header da página -->
<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <h1 class="text-xl font-black text-red-400 flex items-center gap-2">
        <i class="fas fa-ban"></i>
        <?php if ($ver_arquivados): ?>Cancelamentos Arquivados
        <?php elseif ($role==='vendedor'): ?>Meus Cancelamentos
        <?php else: ?>Cancelamentos<?php endif; ?>
    </h1>
    <div class="flex gap-2 flex-wrap">
        <?php if ($is_admin): ?>
        <a href="admin/motivos_cancelamento.php" class="bg-gray-700 hover:bg-gray-600 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2"><i class="fas fa-list-check"></i> Motivos</a>
        <?php endif; ?>
        <?php if ($is_admin && !$ver_arquivados): ?>
        <a href="cancelamentos.php?arquivados"
           class="bg-gray-700 hover:bg-gray-600 text-gray-400 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-archive"></i> Arquivados
            <?php if ($total_arq_canc > 0): ?><span class="bg-gray-600 rounded-full px-1.5 text-xs"><?= $total_arq_canc ?></span><?php endif; ?>
        </a>
        <?php elseif ($ver_arquivados): ?>
        <a href="cancelamentos.php" class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-arrow-left"></i> Voltar
        </a>
        <?php endif; ?>
        <?php if ($role === 'admin'): ?>
        <a href="/dashboard_cancelamentos.php"
           class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-chart-bar text-rose-400"></i> Dashboard
        </a>
        <?php endif; ?>
        <a href="exportar_cancelamentos.php?tab=cancelamentos&formato=csv&ini=<?=date('Y-m-01')?>&fim=<?=date('Y-m-d')?>"
           class="bg-green-800 hover:bg-green-700 text-white px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2"><i class="fas fa-file-csv"></i> CSV</a>
        <a href="exportar_cancelamentos.php?tab=cancelamentos&formato=pdf&ini=<?=date('Y-m-01')?>&fim=<?=date('Y-m-d')?>" target="_blank" class="bg-red-800 hover:bg-red-700 text-white px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2"><i class="fas fa-file-pdf"></i> PDF</a>
        <a href="relatorio_diario.php" class="bg-gray-700 hover:bg-gray-600 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2"><i class="fas fa-calendar-day"></i> Relatório</a>
        <?php if (!$is_exped): ?>
        <button onclick="document.getElementById('modal-canc').classList.remove('hidden')"
                class="btn-primary px-4 py-2 rounded-xl text-sm font-bold hover:opacity-90 transition flex items-center gap-2">
            <i class="fas fa-plus"></i> Novo
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros status -->
<div class="bg-gray-800 p-4 rounded-2xl border border-gray-700 mb-5 space-y-4">
    <div class="flex flex-wrap gap-2">
        <?php
        $spills = ['all'=>['Todos','fa-list'],'aguardando_liberacao'=>['Aguardando','fa-clock'],'aprovado'=>['Aprovados','fa-thumbs-up'],'cancelado'=>['Cancelados','fa-ban'],'rejeitado'=>['Rejeitados','fa-xmark']];
        foreach ($spills as $val=>[$label,$icon]):
            if ($is_exped && in_array($val,['aguardando_liberacao','rejeitado'])) continue;
            $active=$status_filtro===$val; $cnt=$val!=='all'?($badges[$val]??0):null;
        ?>
        <a href="?<?=http_build_query(array_merge($_GET,['status'=>$val,'pagina'=>1]))?>"
           class="px-3 py-1.5 rounded-full text-xs font-medium flex items-center gap-1.5 transition <?=$active?'bg-[var(--primary)] text-black':'bg-gray-700 hover:bg-gray-600 text-gray-300'?>">
            <i class="fas <?=$icon?>"></i> <?=$label?>
            <?php if ($cnt): ?><span class="<?=$active?'bg-black/30':'bg-gray-600'?> rounded-full px-1.5 text-xs"><?=$cnt?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
    <form method="GET" class="flex gap-3">
        <input type="hidden" name="status" value="<?=htmlspecialchars($_GET['status']??'all')?>">
        <div class="relative flex-1"><i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
            <input type="text" name="busca" value="<?=htmlspecialchars($busca)?>" placeholder="Nº pedido, cliente ou vendedor..."
                   class="w-full pl-9 pr-4 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <button type="submit" class="btn-primary px-5 py-2.5 rounded-xl text-sm font-bold"><i class="fas fa-filter mr-1"></i>Filtrar</button>
        <a href="cancelamentos.php" class="bg-gray-600 hover:bg-gray-500 px-4 py-2.5 rounded-xl text-sm font-bold transition"><i class="fas fa-xmark"></i></a>
    </form>
</div>

<p class="text-gray-400 text-sm mb-4">Mostrando <strong class="text-white"><?=count($lista)?></strong> de <strong class="text-white"><?=$total?></strong> registros</p>

<?php if (empty($lista)): ?>
<div class="glass-card p-16 rounded-2xl text-center">
    <i class="fas fa-ban text-5xl text-gray-600 mb-4"></i>
    <p class="text-gray-400">Nenhum cancelamento encontrado.</p>
    <button onclick="document.getElementById('modal-canc').classList.remove('hidden')" class="mt-4 inline-block text-[var(--primary)] hover:underline text-sm">+ Novo Cancelamento</button>
</div>
<?php else: ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" id="cancs-container">
    <?php foreach ($lista as $c):
        [$sd,$urgente,$mins,$secs,$PRAZO] = cancDisplay($c);
        [$st_txt,$st_cls,$st_ico] = $sd;
        $motivo_exib = $c['motivo_nome'] ?? $c['motivo_outro'] ?? '—';
        $border_cls = $urgente ? 'border-red-500 blink-urgent' : match($c['status']) {
        'aprovado'  => 'border-blue-700',
        'cancelado' => 'border-red-900',
        'rejeitado' => 'border-gray-600',
        default     => 'border-gray-700',
    };
        $ts_cadastro = (int)$c['ts_unix'];
        $m_el = floor($secs/60); $s_el = $secs%60;
        $timer_str = sprintf('%d:%02d', $m_el, $s_el);
    ?>
    <div class="bg-gray-800 rounded-2xl border-2 <?=$border_cls?> hover:border-[var(--primary)] transition flex flex-col">

        <!-- Área clicável (link para detalhes) -->
        <a href="detalhes_cancelamento.php?id=<?=$c['id']?>&return_url=cancelamentos.php" class="block p-5 flex-1">
            <!-- Header -->
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <span class="px-2 py-0.5 rounded-full text-xs font-bold <?=$st_cls?> text-white flex items-center gap-1">
                    <i class="fas <?=$st_ico?>"></i><?=$st_txt?>
                </span>
                <?php if($c['status']==='aguardando_liberacao'): ?>
                <span class="timer-badge-canc text-xs font-bold px-2 py-0.5 rounded-full <?=$urgente?'bg-red-900/60 text-red-300':'bg-yellow-900/40 text-yellow-300'?>"
                      data-ts="<?=$ts_cadastro?>" data-prazo="<?=$PRAZO?>">
                    ⏱ <span class="timer-val"><?=$timer_str?></span> / <?=$PRAZO?>:00
                </span>
                <?php endif; ?>
            </div>
            <p class="font-bold text-base hover:text-[var(--primary)] transition">#<?=htmlspecialchars($c['numero_pedido'])?> — <?=htmlspecialchars($c['cliente_nome'])?></p>
            <div class="mt-2 space-y-1 text-sm text-gray-400">
                <div class="flex items-center gap-2"><i class="fas fa-user w-4 text-gray-600"></i><span><?=htmlspecialchars($c['vendedor_nome'])?></span></div>
                <div class="flex items-center gap-2"><i class="fas fa-tag w-4 text-gray-600"></i><span class="truncate"><?=htmlspecialchars($motivo_exib)?></span></div>
                <?php if($c['valor_pedido']>0): ?>
                <div class="flex items-center gap-2 text-green-400"><i class="fas fa-dollar-sign w-4 text-green-600"></i><span>R$ <?=number_format($c['valor_pedido'],2,',','.')?></span></div>
                <?php endif; ?>
                <div class="text-xs text-gray-600 pt-1"><?=date('d/m/Y H:i',strtotime($c['data_cadastro']))?></div>
            </div>
        </a>

        <!-- Ações fora do link -->
        <div class="px-4 pb-4 flex gap-1.5 flex-wrap items-center border-t border-gray-700 pt-3">
            <?php if ($is_admin && $c['status']==='aguardando_liberacao'): ?>
            <form method="POST" class="inline"><input type="hidden" name="canc_id" value="<?=$c['id']?>">
                <button name="acao" value="aprovar" class="bg-green-700 hover:bg-green-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-check mr-1"></i>Aprovar</button>
            </form>
            <form method="POST" class="inline" onsubmit="return confirm('Rejeitar?')"><input type="hidden" name="canc_id" value="<?=$c['id']?>">
                <button name="acao" value="rejeitar" class="bg-red-800 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-xmark mr-1"></i>Rejeitar</button>
            </form>
            <?php elseif (($is_exped||$is_admin) && $c['status']==='aprovado'): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Confirmar cancelamento?')"><input type="hidden" name="canc_id" value="<?=$c['id']?>">
                <button name="acao" value="finalizar" class="bg-blue-700 hover:bg-blue-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-check-double mr-1"></i>Confirmar</button>
            </form>
            <?php endif; ?>
            <?php if ($is_admin): ?>
            <button onclick="abrirEditCanc(<?=htmlspecialchars(json_encode($c))?>,event)"
                    class="bg-orange-700 hover:bg-orange-600 text-white text-xs px-2.5 py-1.5 rounded-lg font-bold transition">
                <i class="fas fa-pen"></i>
            </button>
            <form method="POST" class="inline" onsubmit="return confirm('Excluir este cancelamento permanentemente?')">
                <input type="hidden" name="canc_id" value="<?=$c['id']?>">
                <button name="acao" value="excluir" class="bg-gray-700 hover:bg-red-800 text-white text-xs px-2.5 py-1.5 rounded-lg font-bold transition">
                    <i class="fas fa-trash-alt"></i>
                </button>
            </form>
            <?php endif; ?>
            <a href="detalhes_cancelamento.php?id=<?=$c['id']?>&return_url=cancelamentos.php" class="ml-auto text-gray-400 hover:text-white text-xs px-2 py-1.5 rounded-lg hover:bg-gray-700 transition"><i class="fas fa-eye"></i></a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php if ($total_pags > 1): ?>
<div class="flex justify-center items-center gap-2 mt-8">
    <?php if ($pagina>1): ?><a href="<?=$base_url.($pagina-1)?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm transition"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
    <?php for ($i=max(1,$pagina-2);$i<=min($total_pags,$pagina+2);$i++): ?>
    <a href="<?=$base_url.$i?>" class="px-4 py-2 rounded-xl text-sm font-medium transition <?=$i===$pagina?'bg-[var(--primary)] text-black':'bg-gray-700 hover:bg-gray-600'?>"><?=$i?></a>
    <?php endfor; ?>
    <?php if ($pagina<$total_pags): ?><a href="<?=$base_url.($pagina+1)?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm transition"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<p class="text-center text-gray-500 text-sm mt-3">Página <?=$pagina?> de <?=$total_pags?></p>
<?php endif; ?>
<?php endif; ?>

<script>
// Timer de cancelamento — conta de 0:00 até 10:00min, vira vermelho na metade (5min)
function atualizarTimersCanc() {
    document.querySelectorAll('.timer-badge-canc').forEach(badge => {
        const ts = parseInt(badge.dataset.ts) * 1000;
        const prazoMin = parseInt(badge.dataset.prazo);
        const elapsed = Math.floor((Date.now() - ts) / 1000);
        const m = Math.floor(elapsed / 60);
        const s = elapsed % 60;
        const str = `${m}:${String(s).padStart(2,'0')}`;
        badge.querySelector('.timer-val').textContent = str;
        if (elapsed >= (prazoMin * 60 / 2)) {
            badge.className = badge.className.replace(/bg-yellow-\S+|text-yellow-\S+/g, '');
            badge.classList.add('bg-red-900/60', 'text-red-300');
        }
    });
}
if (document.querySelector('.timer-badge-canc')) {
    atualizarTimersCanc();
    setInterval(atualizarTimersCanc, 1000);
}

function buscarPedidoModal(input,cliId,refId){
    clearTimeout(mTimer);
    const n=input.value.trim(),fb=document.getElementById('m_fb'),ri=document.getElementById(refId);
    ri.value=''; if(n.length<2){fb.innerHTML='';return;}
    mTimer=setTimeout(()=>{
        fetch('/api/pedido_info.php?numero='+encodeURIComponent(n)).then(r=>r.json()).then(data=>{
            if(data.found_in_db && data.pedido){
                document.getElementById(cliId).value=data.pedido.cliente_nome;
                ri.value=data.pedido.id;
                fb.innerHTML=`<span class="text-green-400 text-xs"><i class="fas fa-check mr-1"></i>${data.pedido.cliente_nome}</span>`;
            } else {
                fb.innerHTML='<span class="text-gray-400 text-xs"><i class="fas fa-info-circle mr-1"></i>Preencha o cliente manualmente.</span>';
            }
        });
    },400);
}
<?php if ($is_admin): ?>
function abrirEditCanc(c, e){
    if(e){e.preventDefault();e.stopPropagation();}
    document.getElementById('edit_canc_id').value=c.id;
    document.getElementById('edit_np').value=c.numero_pedido;
    document.getElementById('edit_cli').value=c.cliente_nome;
    document.getElementById('edit_val').value=c.valor_pedido?parseFloat(c.valor_pedido).toFixed(2).replace('.',','):'';
    document.getElementById('edit_obs').value=c.observacoes||'';
    const ms=document.getElementById('edit_mid');
    if(c.motivo_id){ms.value=c.motivo_id;document.getElementById('edit_mout').classList.add('hidden');}
    else if(c.motivo_outro){ms.value='outro';document.getElementById('edit_mout').value=c.motivo_outro;document.getElementById('edit_mout').classList.remove('hidden');}
    else{ms.value='';document.getElementById('edit_mout').classList.add('hidden');}
    document.getElementById('modal-edit-canc').classList.remove('hidden');
}
function fecharEditCanc(){ document.getElementById('modal-edit-canc').classList.add('hidden'); }
document.getElementById('edit_mid')?.addEventListener('change',function(){
    document.getElementById('edit_mout').classList.toggle('hidden',this.value!=='outro');
});
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
