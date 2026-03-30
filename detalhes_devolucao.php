<?php
/**
 * detalhes_devolucao.php — Detalhes de uma Devolução
 * Sub_status usados: em_recolhimento | ag_conferencia | liberado_exped | liberado_gestor
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}



$id       = (int)($_GET['id'] ?? 0);
$role     = $_SESSION['role'];
$uid      = $_SESSION['user_id'];
$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';
$is_vend  = $role === 'vendedor';

try {
    $stmt = $pdo->prepare("
        SELECT c.*,
               COALESCE(NULLIF(c.sub_status,''), c.status) AS eff_status,
               COALESCE(u.nome, c.vendedor_nome_manual, '—') AS vendedor_nome,
               lib.nome AS liberado_nome,
               fin.nome AS finalizado_nome,
               rec.nome AS rec_nome,
               cnf.nome AS cnf_nome
        FROM cancelamentos c
        LEFT JOIN usuarios u   ON c.vendedor_id      = u.id
        LEFT JOIN usuarios lib ON c.liberado_por      = lib.id
        LEFT JOIN usuarios fin ON c.finalizado_por    = fin.id
        LEFT JOIN usuarios rec ON c.recolhimento_por  = rec.id
        LEFT JOIN usuarios cnf ON c.conferido_por     = cnf.id
        WHERE c.id=? AND c.is_devolucao=1
    ");
    $stmt->execute([$id]); $d = $stmt->fetch();
} catch(Throwable $e) { $d = null; }

if (!$d) { header('Location: devolucoes.php'); exit; }

// Permissões
if ($is_vend && $d['vendedor_id'] != $uid) { header('Location: devolucoes.php'); exit; }
if ($is_exped && !in_array($d['status'], ['aprovado','devolvido','rejeitado'])) {
    $_SESSION['toast'] = ['msg'=>'Registro ainda aguarda liberação.','type'=>'error'];
    header('Location: devolucoes.php'); exit;
}

$eff = $d['eff_status'] ?? $d['status'];
$sub = $d['sub_status'] ?? '';

// Salvar comentário
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['comentario']) && trim($_POST['comentario'])) {
    $pdo->prepare("INSERT INTO cancelamento_comentarios (cancelamento_id,usuario_id,texto) VALUES (?,?,?)")
        ->execute([$id,$uid,trim($_POST['comentario'])]);
    header("Location: detalhes_devolucao.php?id=$id"); exit;
}

$motivo_exib = $d['motivo_outro'] ?? '—';
$tipo_lbl    = $d['tipo']==='devolucao_parcial' ? 'Devolução Parcial' : 'Devolução Total';

// Status display map — alinhado com devolucoes.php
$status_map = [
    'aguardando_liberacao' => ['Aguardando',        'bg-yellow-600', 'fa-clock'],
    'aprovado'             => ['Aprovado',           'bg-blue-600',   'fa-thumbs-up'],
    'em_recolhimento'      => ['Em Recolhimento',   'bg-purple-700', 'fa-truck'],
    'ag_conferencia'       => ['Ag. Conferência',   'bg-orange-500', 'fa-clipboard-check'],
    'liberado_exped'       => ['Lib. Expedição',    'bg-blue-500',   'fa-thumbs-up'],
    'liberado_gestor'      => ['Lib. Gestor',       'bg-purple-600', 'fa-unlock'],
    'devolvido'            => ['Finalizada',        'bg-green-600',  'fa-check-circle'],
    'rejeitado'            => ['Rejeitado',         'bg-gray-600',   'fa-xmark'],
];
[$slbl,$scls,$sico] = $status_map[$eff] ?? ['?','bg-gray-500','fa-circle'];

// Itens FQ
try {
    $itens = $pdo->prepare("SELECT * FROM devolucao_itens_folha WHERE cancelamento_id=? ORDER BY id");
    $itens->execute([$id]); $itens = $itens->fetchAll();
    if (empty($itens)) {
        $si2 = $pdo->prepare("SELECT * FROM cancelamentos_itens WHERE cancelamento_id=? ORDER BY id");
        $si2->execute([$id]); $itens = $si2->fetchAll();
    }
} catch(Throwable $e) { $itens = []; }

// Comentários
try {
    $coments = $pdo->prepare("SELECT cc.*,u.nome AS autor_nome,u.role AS autor_role FROM cancelamento_comentarios cc LEFT JOIN usuarios u ON cc.usuario_id=u.id WHERE cc.cancelamento_id=? ORDER BY cc.created_at ASC");
    $coments->execute([$id]); $coments = $coments->fetchAll();
} catch(Throwable $e) { $coments = []; }
?>
<?php include 'includes/header.php'; ?>

<div class="max-w-2xl mx-auto">

    <!-- Header -->
    <div class="flex justify-between items-start mb-6 gap-4 flex-wrap">
        <div>
            <div class="flex items-center gap-3 mb-1">
                <i class="fas fa-rotate-left text-2xl text-blue-400"></i>
                <h1 class="text-2xl font-bold"><?= $tipo_lbl ?> #<?= htmlspecialchars($d['numero_pedido']) ?></h1>
            </div>
            <p class="text-gray-400 text-sm"><?= htmlspecialchars($d['cliente_nome']) ?></p>
        </div>
        <div class="flex items-center gap-3 shrink-0 flex-wrap justify-end">
            <span class="px-3 py-1.5 rounded-full text-sm font-bold <?= $scls ?> text-white">
                <i class="fas <?= $sico ?> mr-1"></i><?= $slbl ?>
            </span>
            <a href="folha_devolucao.php?id=<?= $id ?>" target="_blank"
               class="bg-blue-700 hover:bg-blue-600 text-white text-sm px-4 py-2 rounded-xl font-bold transition flex items-center gap-2">
                <i class="fas fa-print"></i> Folha FQ
            </a>
            <a href="devolucoes.php" class="text-gray-400 hover:text-white text-sm">
                <i class="fas fa-arrow-left mr-1"></i>Voltar
            </a>
        </div>
    </div>

    <?php if ($eff==='ag_conferencia' && $d['conferencia_status']==='divergente' && $d['conferencia_obs']): ?>
    <div class="bg-red-900/30 border border-red-600 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-red-300">
        <i class="fas fa-triangle-exclamation text-xl shrink-0"></i>
        <div><strong>Divergência:</strong> <?= htmlspecialchars($d['conferencia_obs']) ?></div>
    </div>
    <?php endif; ?>

    <!-- Dados -->
    <div class="bg-gray-800 rounded-2xl border border-gray-700 divide-y divide-gray-700 mb-5">
        <?php
        $rows = [
            ['Vendedor',       $d['vendedor_nome']],
            ['Cliente',        $d['cliente_nome']],
            ['Nº Pedido',      '#' . $d['numero_pedido']],
            ['Valor',          $d['valor_pedido']>0 ? 'R$ '.number_format($d['valor_pedido'],2,',','.') : '—'],
            ['Motivo FQ',      $motivo_exib],
            ['Cadastrado em',  date('d/m/Y H:i', strtotime($d['data_cadastro']))],
        ];
        if ($d['nf_origem']) $rows[] = ['NF',  $d['nf_origem'].($d['data_nf']?' · '.date('d/m/Y',strtotime($d['data_nf'])):'')];
        if ($d['observacoes']) $rows[] = ['Obs.', $d['observacoes']];
        foreach ($rows as [$k,$v]): ?>
        <div class="px-6 py-3 flex gap-4">
            <span class="text-gray-500 text-sm w-32 shrink-0"><?= $k ?></span>
            <span class="text-sm font-medium"><?= htmlspecialchars($v) ?></span>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Itens FQ -->
    <?php if (!empty($itens)): ?>
    <div class="bg-gray-800 rounded-2xl border border-blue-700/40 mb-5">
        <div class="px-6 py-4 border-b border-gray-700 flex items-center justify-between">
            <h2 class="font-bold text-blue-400"><i class="fas fa-boxes-stacked mr-2"></i>Itens da Folha FQ</h2>
            <span class="text-xs text-gray-500"><?= count(array_filter($itens, fn($i) => !empty($i['codigo_item']??$i['codigo']??''))) ?> itens</span>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-700/50 text-xs text-gray-400">
                <tr>
                    <th class="px-4 py-2 text-left">Código</th>
                    <th class="px-4 py-2 text-left">Descrição</th>
                    <th class="px-4 py-2 text-center">Qtd</th>
                    <th class="px-4 py-2 text-center">Motivo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-700">
                <?php foreach ($itens as $item):
                    $cod = $item['codigo_item'] ?? $item['codigo'] ?? '';
                    if (!$cod) continue; ?>
                <tr>
                    <td class="px-4 py-2.5 font-mono font-bold text-blue-300"><?= htmlspecialchars($cod) ?></td>
                    <td class="px-4 py-2.5 text-gray-300 text-xs"><?= htmlspecialchars($item['descricao'] ?? '') ?></td>
                    <td class="px-4 py-2.5 text-center"><?= rtrim(rtrim(number_format((float)($item['quantidade']??1),3,',','.'), '0'),',') ?></td>
                    <td class="px-4 py-2.5 text-center text-xs text-orange-300"><?= htmlspecialchars($item['motivo_codigo'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Timeline -->
    <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 mb-5">
        <h2 class="font-bold mb-5"><i class="fas fa-timeline mr-2 text-[var(--primary)]"></i>Histórico</h2>
        <div class="space-y-4">

            <div class="flex gap-4 items-start">
                <div class="w-9 h-9 bg-yellow-600 rounded-full flex items-center justify-center shrink-0">
                    <i class="fas fa-plus text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-semibold text-sm">Devolução cadastrada</p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($d['vendedor_nome']) ?> · <?= date('d/m/Y H:i', strtotime($d['data_cadastro'])) ?></p>
                </div>
            </div>

            <?php if ($d['liberado_em']): ?>
            <div class="flex gap-4 items-start">
                <div class="w-9 h-9 <?= $d['status']==='rejeitado' ? 'bg-gray-600' : 'bg-blue-600' ?> rounded-full flex items-center justify-center shrink-0">
                    <i class="fas <?= $d['status']==='rejeitado' ? 'fa-xmark' : 'fa-check' ?> text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-semibold text-sm"><?= $d['status']==='rejeitado' ? 'Rejeitada pelo gestor' : 'Aprovada pelo gestor' ?></p>
                    <?php if ($d['status']==='rejeitado' && !empty($d['motivo_rejeicao'])): ?>
                    <p class="text-red-300 text-xs mt-0.5"><i class="fas fa-circle-info mr-1"></i><?= htmlspecialchars($d['motivo_rejeicao']) ?></p>
                    <?php endif; ?>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($d['liberado_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($d['liberado_em'])) ?></p>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($d['recolhimento_em']): ?>
            <div class="flex gap-4 items-start">
                <div class="w-9 h-9 bg-purple-700 rounded-full flex items-center justify-center shrink-0">
                    <i class="fas fa-truck text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-semibold text-sm">Saiu para recolhimento</p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($d['rec_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($d['recolhimento_em'])) ?></p>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($d['conferido_em']): ?>
            <div class="flex gap-4 items-start">
                <div class="w-9 h-9 <?= $d['conferencia_status']==='ok' ? 'bg-blue-500' : 'bg-red-600' ?> rounded-full flex items-center justify-center shrink-0">
                    <i class="fas fa-clipboard-check text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-semibold text-sm">Conferência: <?= $d['conferencia_status']==='ok' ? '✅ Material OK' : '⚠️ Divergência' ?></p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($d['cnf_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($d['conferido_em'])) ?></p>
                    <?php if ($d['conferencia_obs']): ?>
                    <p class="text-xs <?= $d['conferencia_status']==='ok' ? 'text-blue-300' : 'text-red-400' ?> mt-1 italic">"<?= htmlspecialchars($d['conferencia_obs']) ?>"</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($d['finalizado_em']): ?>
            <div class="flex gap-4 items-start">
                <div class="w-9 h-9 bg-<?= $d['status']==='devolvido' ? 'green' : 'purple' ?>-600 rounded-full flex items-center justify-center shrink-0">
                    <i class="fas <?= $d['status']==='devolvido' ? 'fa-check-double' : 'fa-unlock' ?> text-white text-xs"></i>
                </div>
                <div>
                    <p class="font-semibold text-sm"><?= $d['status']==='devolvido' ? 'Devolução finalizada' : 'Liberada pelo gestor' ?></p>
                    <p class="text-gray-400 text-xs"><?= htmlspecialchars($d['finalizado_nome'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($d['finalizado_em'])) ?></p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Próxima Ação (expedição/admin) -->
    <?php if (($is_exped||$is_admin) && $d['status']==='aprovado'): ?>
    <div class="bg-gray-800 rounded-2xl border border-gray-700 p-5 mb-5">
        <h2 class="font-bold mb-4 text-sm text-gray-400 uppercase tracking-wide">Próxima Ação</h2>

        <?php if ($sub === ''): ?>
        <!-- Aprovado sem sub_status: escolher Recolher ou Conferir -->
        <p class="text-gray-400 text-sm mb-4">Selecione a próxima etapa:</p>
        <div class="grid grid-cols-2 gap-3">
            <form method="POST" action="devolucoes.php" onsubmit="return confirm('Sair para recolhimento?')">
                <input type="hidden" name="canc_id" value="<?= $id ?>">
                <button name="acao" value="recolher" class="w-full bg-purple-700 hover:bg-purple-600 text-white py-3 rounded-xl font-bold transition">
                    <i class="fas fa-truck mr-2"></i>Recolher
                    <p class="text-xs font-normal mt-0.5 opacity-75">Material no cliente</p>
                </button>
            </form>
            <button onclick="document.getElementById('modal-conf').classList.remove('hidden')"
                    class="bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-clipboard-check mr-2"></i>Conferir
                <p class="text-xs font-normal mt-0.5 opacity-75">Material na loja</p>
            </button>
        </div>

        <?php elseif ($sub === 'em_recolhimento'): ?>
        <div class="bg-purple-900/20 border border-purple-700 rounded-xl p-4 mb-3 text-sm text-purple-300">
            <i class="fas fa-truck mr-2"></i>Em recolhimento desde <?= $d['recolhimento_em'] ? date('d/m H:i',strtotime($d['recolhimento_em'])) : '—' ?>.
        </div>
        <form method="POST" action="devolucoes.php" onsubmit="return confirm('Material chegou?')">
            <input type="hidden" name="canc_id" value="<?= $id ?>">
            <button name="acao" value="chegou" class="w-full bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-box-open mr-2"></i>Material Chegou — Registrar
            </button>
        </form>

        <?php elseif ($sub === 'ag_conferencia'): ?>
        <div class="bg-orange-900/20 border border-orange-700 rounded-xl p-4 mb-3 text-sm text-orange-300">
            <?php if ($d['conferencia_status'] === 'divergente'): ?>
            <i class="fas fa-triangle-exclamation mr-2"></i>Divergência anterior: <?= htmlspecialchars($d['conferencia_obs'] ?? '') ?>. Reconferira após resolução.
            <?php else: ?>
            <i class="fas fa-clipboard-check mr-2"></i>Material disponível. Realize a conferência.
            <?php endif; ?>
        </div>
        <button onclick="document.getElementById('modal-conf').classList.remove('hidden')"
                class="w-full bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
            <i class="fas fa-clipboard-check mr-2"></i><?= $d['conferencia_status']==='divergente' ? 'Reconferir' : 'Realizar Conferência' ?>
        </button>

        <?php elseif ($sub === 'liberado_exped' && $is_admin): ?>
        <div class="bg-blue-900/20 border border-blue-700 rounded-xl p-4 mb-3 text-sm text-blue-300">
            <i class="fas fa-clipboard-check mr-2"></i>Conferência OK pela expedição. Libere para finalização.
        </div>
        <form method="POST" action="devolucoes.php">
            <input type="hidden" name="canc_id" value="<?= $id ?>">
            <button name="acao" value="liberar" class="w-full bg-purple-700 hover:bg-purple-600 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-unlock mr-2"></i>Liberar para Expedição Finalizar
            </button>
        </form>

        <?php elseif ($sub === 'liberado_exped' && !$is_admin): ?>
        <div class="bg-blue-900/20 border border-blue-700 rounded-xl p-4 text-sm text-blue-300">
            <i class="fas fa-clock mr-2"></i>Conferência OK. Aguardando liberação do gestor.
        </div>

        <?php elseif ($sub === 'liberado_gestor'): ?>
        <div class="bg-green-900/20 border border-green-700 rounded-xl p-4 mb-3 text-sm text-green-300">
            <i class="fas fa-unlock mr-2"></i>Liberada pelo gestor. Informe a NFe e finalize.
        </div>
        <button onclick="document.getElementById('modal-finalizar').classList.remove('hidden')"
                class="w-full bg-green-700 hover:bg-green-600 text-white py-3 rounded-xl font-bold transition">
            <i class="fas fa-check-double mr-2"></i>Finalizar Devolução
        </button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- NFe -->
    <?php if (($is_exped||$is_admin) && $d['status'] !== 'devolvido' && $d['status'] !== 'rejeitado'): ?>
    <div class="bg-gray-800 rounded-2xl border border-gray-700 p-5 mb-5">
        <h2 class="font-bold mb-4 text-sm text-gray-400 uppercase tracking-wide"><i class="fas fa-file-invoice mr-2"></i>Nota Fiscal</h2>
        <form method="POST" action="devolucoes.php" class="grid grid-cols-2 gap-4">
            <input type="hidden" name="canc_id" value="<?= $id ?>">
            <input type="hidden" name="acao" value="salvar_nf">
            <div>
                <label class="block mb-1.5 text-gray-300 text-sm">Nº NF</label>
                <input type="text" name="nf_origem" value="<?= htmlspecialchars($d['nf_origem'] ?? '') ?>"
                       placeholder="Ex: 4324"
                       class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none text-sm">
            </div>
            <div>
                <label class="block mb-1.5 text-gray-300 text-sm">Data da NF</label>
                <input type="date" name="data_nf" value="<?= htmlspecialchars($d['data_nf'] ?? '') ?>"
                       class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none text-sm">
            </div>
            <div class="col-span-2">
                <button type="submit" class="bg-blue-700 hover:bg-blue-600 text-white px-6 py-2.5 rounded-xl font-bold transition text-sm">
                    <i class="fas fa-save mr-1"></i>Salvar NF
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- Comentários -->
    <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 mb-5">
        <h2 class="font-bold mb-4"><i class="fas fa-comments mr-2 text-[var(--primary)]"></i>Comentários (<?= count($coments) ?>)</h2>
        <?php if (empty($coments)): ?>
        <p class="text-gray-500 text-sm text-center py-4">Nenhum comentário ainda.</p>
        <?php else: ?>
        <div class="space-y-4 mb-4">
            <?php foreach ($coments as $cm):
                $rc = ['admin'=>'text-orange-400','expedicao'=>'text-blue-400','vendedor'=>'text-green-400'][$cm['autor_role']] ?? 'text-gray-400'; ?>
            <div class="flex gap-3 items-start">
                <div class="w-8 h-8 bg-gray-700 rounded-full flex items-center justify-center shrink-0">
                    <i class="fas fa-user text-gray-400 text-xs"></i>
                </div>
                <div class="flex-1 bg-gray-700/50 rounded-xl p-3">
                    <div class="flex justify-between items-center mb-1">
                        <span class="text-sm font-medium <?= $rc ?>"><?= htmlspecialchars($cm['autor_nome']) ?></span>
                        <span class="text-xs text-gray-500"><?= date('d/m H:i',strtotime($cm['created_at'])) ?></span>
                    </div>
                    <p class="text-sm text-gray-300"><?= nl2br(htmlspecialchars($cm['texto'])) ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <form method="POST" class="flex gap-3">
            <textarea name="comentario" rows="2" placeholder="Escrever comentário..."
                      class="flex-1 p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm resize-none"></textarea>
            <button type="submit" class="btn-primary px-4 py-2 rounded-xl font-bold text-sm hover:opacity-90 self-end">
                <i class="fas fa-paper-plane"></i>
            </button>
        </form>
    </div>
</div>

<!-- Modal Conferência -->
<?php if ($is_exped||$is_admin): ?>
<div id="modal-conf" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70" onclick="document.getElementById('modal-conf').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-md shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-xl font-bold text-orange-400"><i class="fas fa-clipboard-check mr-2"></i>Conferência do Material</h2>
                <button onclick="document.getElementById('modal-conf').classList.add('hidden')" class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <form method="POST" action="devolucoes.php" id="form-conf" class="p-5 space-y-4">
                <input type="hidden" name="canc_id" value="<?= $id ?>">
                <input type="hidden" name="acao" value="conferir">
                <input type="hidden" name="conf_status" id="conf-status" value="">
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" id="btn-ok" onclick="selConf('ok')"
                            class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500">
                        <i id="ico-ok" class="fas fa-check-circle text-3xl text-gray-500 block mb-2"></i>
                        <span class="text-sm font-bold text-gray-300 block">Material OK</span>
                        <span class="text-xs text-gray-500">Liberar para gestor</span>
                    </button>
                    <button type="button" id="btn-div" onclick="selConf('divergente')"
                            class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500">
                        <i id="ico-div" class="fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2"></i>
                        <span class="text-sm font-bold text-gray-300 block">Divergente</span>
                        <span class="text-xs text-gray-500">Registrar problema</span>
                    </button>
                </div>
                <div>
                    <label class="block mb-1.5 text-gray-300 text-sm">Observações <span id="obs-req" class="text-red-400 text-xs hidden">* obrigatório</span></label>
                    <textarea name="conf_obs" id="conf-obs" rows="3"
                              class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none text-sm"
                              placeholder="Descreva o estado do material..."></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="submit" class="flex-1 bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition"><i class="fas fa-save mr-2"></i>Registrar</button>
                    <button type="button" onclick="document.getElementById('modal-conf').classList.add('hidden')" class="flex-1 bg-gray-700 py-3 rounded-xl font-bold transition">Cancelar</button>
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
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Nº NF Devolução</label>
                        <input type="text" name="nf_origem" value="<?= htmlspecialchars($d['nf_origem']??'') ?>" placeholder="Ex: 4324"
                               class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-green-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Data da NF</label>
                        <input type="date" name="data_nf" value="<?= htmlspecialchars($d['data_nf']??'') ?>"
                               class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-green-400 focus:outline-none">
                    </div>
                </div>
                <button type="submit" class="w-full bg-green-700 hover:bg-green-600 text-white py-3 rounded-xl font-bold transition"
                        onclick="return confirm('Confirmar finalização?')">
                    <i class="fas fa-check-double mr-2"></i>Finalizar
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function selConf(val) {
    document.getElementById('conf-status').value = val;
    if (val==='ok') {
        document.getElementById('btn-ok').className  = 'border-2 border-green-500 bg-green-900/30 rounded-xl p-4 text-center transition';
        document.getElementById('btn-div').className = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
        document.getElementById('ico-ok').className  = 'fas fa-check-circle text-3xl text-green-400 block mb-2';
        document.getElementById('ico-div').className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
        document.getElementById('obs-req').classList.add('hidden');
    } else {
        document.getElementById('btn-div').className = 'border-2 border-red-500 bg-red-900/30 rounded-xl p-4 text-center transition';
        document.getElementById('btn-ok').className  = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500';
        document.getElementById('ico-div').className = 'fas fa-triangle-exclamation text-3xl text-red-400 block mb-2';
        document.getElementById('ico-ok').className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
        document.getElementById('obs-req').classList.remove('hidden');
        document.getElementById('conf-obs').focus();
    }
}
document.getElementById('form-conf')?.addEventListener('submit', function(e) {
    const s = document.getElementById('conf-status').value;
    if (!s) { e.preventDefault(); alert('Selecione OK ou Divergente.'); return; }
    if (s==='divergente' && !document.getElementById('conf-obs').value.trim()) {
        e.preventDefault(); alert('Descreva a divergência.'); document.getElementById('conf-obs').focus();
    }
});
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
