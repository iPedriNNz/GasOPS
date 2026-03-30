<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}


if ($_SESSION['role'] === 'expedicao') { header('Location: todos_pedidos.php'); exit; }

$role        = $_SESSION['role'];
$is_exped    = $role === 'expedicao';
$is_admin    = $role === 'admin';
$is_vendedor = $role === 'vendedor';
$cadastro_rapido = $is_exped || $is_admin;

$motivos    = $pdo->query("SELECT * FROM motivos_cancelamento WHERE ativo=1 ORDER BY nome")->fetchAll();
$vendedores = $pdo->query("SELECT id, nome, apelido FROM usuarios WHERE role='vendedor' ORDER BY nome")->fetchAll();
$rotas      = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll();
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo_raw = $_POST['tipo'] ?? 'cancelamento';
    $tipo     = ($tipo_raw === 'edicao_pedido' && $is_admin) ? 'edicao_pedido' : 'cancelamento';
    $numero_pedido = trim($_POST['numero_pedido'] ?? '');
    $cliente_nome  = trim($_POST['cliente_nome']  ?? '');
    $valor_pedido  = (float)str_replace(['.', ','], ['', '.'], trim($_POST['valor_pedido'] ?? '0'));
    $motivo_id     = !empty($_POST['motivo_id']) && $_POST['motivo_id'] !== 'outro' ? (int)$_POST['motivo_id'] : null;
    $motivo_outro  = ($motivo_id === null) ? trim($_POST['motivo_outro'] ?? '') : null;
    $observacoes   = trim($_POST['observacoes'] ?? '');
    $pedido_ref_id    = !empty($_POST['pedido_ref_id']) ? (int)$_POST['pedido_ref_id'] : null;
    $campo_editar     = $tipo === 'edicao_pedido' ? trim($_POST['campo_editar'] ?? '') : null;
    $valor_solicitado = $tipo === 'edicao_pedido' ? trim($_POST['valor_solicitado'] ?? '') : null;
    $vendedor_id_post = $cadastro_rapido ? ((int)($_POST['vendedor_id'] ?? 0) ?: null) : (int)$_SESSION['user_id'];
    $vendedor_nome_manual = null;
    if ($cadastro_rapido && !$vendedor_id_post) $vendedor_nome_manual = trim($_POST['vendedor_nome_manual'] ?? '');

    if (!$numero_pedido || !$cliente_nome)                              $erro = "Preencha número do pedido e nome do cliente.";
    elseif ($tipo === 'edicao_pedido' && !$campo_editar)                $erro = "Selecione qual campo deseja alterar.";
    elseif ($tipo === 'edicao_pedido' && !$valor_solicitado)            $erro = "Informe o valor solicitado.";
    elseif ($tipo === 'cancelamento' && !$motivo_id && !$motivo_outro)  $erro = "Selecione ou descreva o motivo.";
    elseif ($cadastro_rapido && !$vendedor_id_post && !$vendedor_nome_manual) $erro = "Informe o vendedor.";

    // Verificar duplicatas
    if (!$erro && $tipo === 'cancelamento') {
        $dup = $pdo->prepare("SELECT id FROM cancelamentos WHERE numero_pedido=? AND tipo='cancelamento' AND status NOT IN('cancelado','rejeitado') LIMIT 1");
        $dup->execute([$numero_pedido]);
        if ($dup->fetch()) $erro = "Já existe um cancelamento ativo para o pedido #{$numero_pedido}.";
    }

    if (!$erro) {
        $tipo_label = ['cancelamento'=>'Cancelamento','edicao_pedido'=>'Edição de Pedido'][$tipo];
        if ($cadastro_rapido && $tipo !== 'edicao_pedido') {
            $pdo->prepare("INSERT INTO cancelamentos (tipo,status,numero_pedido,cliente_nome,vendedor_id,vendedor_nome_manual,valor_pedido,motivo_id,motivo_outro,observacoes,liberado_por,liberado_em,finalizado_por,finalizado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?,NOW())")->execute([$tipo,'cancelado',$numero_pedido,$cliente_nome,$vendedor_id_post,$vendedor_nome_manual,$valor_pedido,$motivo_id,$motivo_outro,$observacoes,$_SESSION['user_id'],$_SESSION['user_id']]);
        } else {
            $pdo->prepare("INSERT INTO cancelamentos (tipo,status,numero_pedido,cliente_nome,vendedor_id,vendedor_nome_manual,valor_pedido,motivo_id,motivo_outro,observacoes,pedido_ref_id,campo_editar,valor_solicitado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$tipo,'aguardando_liberacao',$numero_pedido,$cliente_nome,$vendedor_id_post?:(int)$_SESSION['user_id'],$vendedor_nome_manual,$valor_pedido,$motivo_id,$motivo_outro,$observacoes,$pedido_ref_id,$campo_editar,$valor_solicitado]);
        }
        $cid = (int)$pdo->lastInsertId();
        audit($pdo, 'cancelamento_novo', 'cancelamentos', $cid, "{$tipo_label}: #{$numero_pedido} ({$cliente_nome})");
        if ($cadastro_rapido && $tipo !== 'edicao_pedido') {
            $msg = "Cancelamento registrado pela expedição: #{$numero_pedido} ({$cliente_nome})";
            foreach ($pdo->query("SELECT id FROM usuarios WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN) as $adm)
                $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$adm,$msg]);
            if ($vendedor_id_post) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$vendedor_id_post,$msg]);
            $_SESSION['toast'] = ['msg'=>"Cancelamento registrado!",'type'=>'success'];
        } else {
            $msg = "{$tipo_label} solicitado: #{$numero_pedido} ({$cliente_nome}) por {$_SESSION['nome']}";
            foreach ($pdo->query("SELECT id FROM usuarios WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN) as $adm)
                $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$adm,$msg]);
            $_SESSION['toast'] = ['msg'=>"{$tipo_label} solicitado! Aguardando aprovação.",'type'=>'success'];
        }
        header('Location: cancelamentos.php'); exit;
    }
}
?>
<?php include 'includes/header.php'; ?>
<div class="max-w-2xl mx-auto">
<div class="flex justify-between items-center mb-6">
    <h1 class="text-3xl font-bold text-red-400"><?= $cadastro_rapido ? 'Registrar Cancelamento' : 'Solicitar Cancelamento' ?></h1>
    <a href="cancelamentos.php" class="text-gray-400 hover:text-white text-sm flex items-center gap-2"><i class="fas fa-arrow-left"></i> Voltar</a>
</div>
<?php if ($cadastro_rapido): ?>
<div class="bg-blue-900/30 border border-blue-600 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-blue-300">
    <i class="fas fa-bolt text-blue-400"></i>
    <span>Modo Expedição — cancelamentos são finalizados <strong>imediatamente</strong>.<?= $is_admin?' Edições de pedido aguardam aprovação.':'' ?></span>
</div>
<?php endif; ?>
<?php if (!empty($erro)): ?>
<div class="bg-red-900/40 border border-red-600 p-4 rounded-xl mb-5 text-sm flex gap-3 items-center">
    <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
</div>
<?php endif; ?>

<form method="POST" action="cadastro_cancelamento.php" class="bg-gray-800 p-6 rounded-2xl border border-gray-700 space-y-5"
      x-data="{tipo:'<?= htmlspecialchars($_POST['tipo'] ?? 'cancelamento') ?>',motivoSel:'<?= htmlspecialchars($_POST['motivo_id'] ?? '') ?>',campoEditar:'<?= htmlspecialchars($_POST['campo_editar'] ?? '') ?>'}">

    <?php if ($is_admin): ?>
    <div>
        <label class="block mb-3 text-gray-300 text-sm font-medium">Tipo de Solicitação</label>
        <div class="grid grid-cols-2 gap-3">
            <label class="cursor-pointer"><input type="radio" name="tipo" value="cancelamento" x-model="tipo" class="sr-only">
                <div :class="tipo==='cancelamento'?'border-red-500 bg-red-900/30 text-red-400':'border-gray-600 text-gray-400 hover:border-gray-500'" class="border-2 rounded-xl p-4 text-center transition cursor-pointer">
                    <i class="fas fa-ban text-2xl mb-1 block"></i><span class="text-sm font-bold">Cancelamento</span>
                </div>
            </label>
            <label class="cursor-pointer"><input type="radio" name="tipo" value="edicao_pedido" x-model="tipo" class="sr-only">
                <div :class="tipo==='edicao_pedido'?'border-orange-500 bg-orange-900/30 text-orange-400':'border-gray-600 text-gray-400 hover:border-gray-500'" class="border-2 rounded-xl p-4 text-center transition cursor-pointer">
                    <i class="fas fa-pen-to-square text-2xl mb-1 block"></i><span class="text-sm font-bold">Editar Pedido</span>
                </div>
            </label>
        </div>
    </div>
    <?php else: ?><input type="hidden" name="tipo" value="cancelamento"><?php endif; ?>

    <div>
        <label class="block mb-2 text-gray-300 text-sm font-medium">Número do Pedido *</label>
        <div class="relative">
            <input type="text" name="numero_pedido" id="canc_np" value="<?= htmlspecialchars($_POST['numero_pedido'] ?? '') ?>"
                   oninput="buscarPedidoCanc(this)" required autocomplete="off"
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-red-400 focus:outline-none pr-8">
            <i id="canc-sp" class="fas fa-spinner fa-spin absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs hidden"></i>
        </div>
        <div id="canc-fb" class="mt-1 min-h-[16px] text-xs"></div>
        <input type="hidden" name="pedido_ref_id" id="canc_ref">
    </div>

    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Cliente *</label>
            <input type="text" name="cliente_nome" id="canc_cli" value="<?= htmlspecialchars($_POST['cliente_nome'] ?? '') ?>" required
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-red-400 focus:outline-none">
        </div>
        <div x-show="tipo !== 'edicao_pedido'">
            <label class="block mb-2 text-gray-300 text-sm font-medium">Valor (R$)</label>
            <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">R$</span>
                <input type="text" name="valor_pedido" value="<?= htmlspecialchars($_POST['valor_pedido'] ?? '') ?>" placeholder="0,00"
                       class="w-full pl-9 p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-red-400 focus:outline-none">
            </div>
        </div>
    </div>

    <?php if ($cadastro_rapido): ?>
    <div x-data="{modo:'<?= !empty($_POST['vendedor_id']) ? 'lista' : 'manual' ?>'}">
        <label class="block mb-2 text-gray-300 text-sm font-medium">Vendedor *</label>
        <div class="flex gap-2 mb-3">
            <button type="button" @click="modo='lista'" :class="modo==='lista'?'bg-red-700 text-white':'bg-gray-700 text-gray-300 hover:bg-gray-600'" class="px-4 py-2 rounded-lg text-sm font-medium transition"><i class="fas fa-list mr-1"></i>Da lista</button>
            <button type="button" @click="modo='manual'" :class="modo==='manual'?'bg-red-700 text-white':'bg-gray-700 text-gray-300 hover:bg-gray-600'" class="px-4 py-2 rounded-lg text-sm font-medium transition"><i class="fas fa-pen mr-1"></i>Digitar</button>
        </div>
        <div x-show="modo==='lista'">
            <select name="vendedor_id" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-red-400 focus:outline-none text-sm">
                <option value="">— Selecione o vendedor —</option>
                <?php foreach ($vendedores as $v): ?>
                <option value="<?= $v['id'] ?>" <?= ($_POST['vendedor_id'] ?? '') == $v['id'] ? 'selected' : '' ?>><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div x-show="modo==='manual'">
            <input type="text" name="vendedor_nome_manual" value="<?= htmlspecialchars($_POST['vendedor_nome_manual'] ?? '') ?>" placeholder="Nome do vendedor..."
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-red-400 focus:outline-none">
        </div>
    </div>
    <?php else: ?>
    <div>
        <label class="block mb-2 text-gray-300 text-sm font-medium">Vendedor</label>
        <div class="w-full p-3 bg-gray-700/50 rounded-xl border border-gray-700 text-gray-300 flex items-center gap-2">
            <i class="fas fa-user text-gray-500"></i><?= htmlspecialchars($_SESSION['nome']) ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($is_admin): ?>
    <div x-show="tipo === 'edicao_pedido'" x-transition class="bg-orange-900/20 border border-orange-700 rounded-xl p-4 space-y-4">
        <p class="text-orange-300 text-sm font-medium flex items-center gap-2"><i class="fas fa-pen-to-square"></i> Solicitar alteração — requer aprovação.</p>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Campo a alterar *</label>
            <div class="grid grid-cols-3 gap-2">
                <?php foreach (['data_fechamento'=>['Data Fechamento','fa-calendar'],'observacoes'=>['Observações','fa-note-sticky'],'rota'=>['Rota','fa-route']] as $c=>[$cl,$ci]): ?>
                <label class="cursor-pointer"><input type="radio" name="campo_editar" value="<?= $c ?>" x-model="campoEditar" class="sr-only">
                    <div :class="campoEditar==='<?= $c ?>'?'border-orange-500 bg-orange-900/30 text-orange-400':'border-gray-600 text-gray-400 hover:border-gray-500'" class="border-2 rounded-xl p-3 text-center transition">
                        <i class="fas <?= $ci ?> block text-lg mb-1"></i><span class="text-xs font-bold"><?= $cl ?></span>
                    </div>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div x-show="campoEditar==='data_fechamento'"><label class="block mb-2 text-gray-300 text-sm font-medium">Nova data *</label>
            <input type="date" name="valor_solicitado" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none"></div>
        <div x-show="campoEditar==='observacoes'"><label class="block mb-2 text-gray-300 text-sm font-medium">Nova observação *</label>
            <textarea name="valor_solicitado" rows="3" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none text-sm" placeholder="Descreva a alteração..."></textarea></div>
        <div x-show="campoEditar==='rota'"><label class="block mb-2 text-gray-300 text-sm font-medium">Nova rota *</label>
            <select name="valor_solicitado" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none text-sm">
                <option value="">— Selecione —</option>
                <?php foreach ($rotas as $r): ?><option value="<?= htmlspecialchars($r['nome']) ?>"><?= htmlspecialchars($r['nome']) ?></option><?php endforeach; ?>
            </select></div>
    </div>
    <?php endif; ?>

    <div x-show="tipo === 'cancelamento'" x-transition>
        <label class="block mb-2 text-gray-300 text-sm font-medium">Motivo *</label>
        <div x-data="{busca:''}">
            <div class="relative mb-2"><i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                <input type="text" x-model="busca" placeholder="Pesquisar motivo..."
                       class="w-full pl-9 pr-4 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-red-400 focus:outline-none">
            </div>
            <div class="space-y-1.5 max-h-44 overflow-y-auto pr-1">
                <?php foreach ($motivos as $m): ?>
                <label class="flex items-center gap-3 p-3 bg-gray-700/50 rounded-xl hover:bg-gray-700 cursor-pointer border border-transparent transition"
                       :class="motivoSel==='<?= $m['id'] ?>'?'border-red-500':''"
                       x-show="busca===''||'<?= strtolower(addslashes($m['nome'])) ?>'.includes(busca.toLowerCase())">
                    <input type="radio" name="motivo_id" value="<?= $m['id'] ?>" x-model="motivoSel" class="accent-red-500">
                    <span class="text-sm"><?= htmlspecialchars($m['nome']) ?></span>
                </label>
                <?php endforeach; ?>
                <label class="flex items-center gap-3 p-3 bg-gray-700/50 rounded-xl hover:bg-gray-700 cursor-pointer border border-transparent transition"
                       :class="motivoSel==='outro'?'border-red-500':''"
                       x-show="busca===''||'outro'.includes(busca.toLowerCase())">
                    <input type="radio" name="motivo_id" value="outro" x-model="motivoSel" class="accent-red-500">
                    <span class="text-sm text-orange-400 font-medium"><i class="fas fa-pen mr-1"></i>Outro motivo...</span>
                </label>
            </div>
        </div>
        <div x-show="motivoSel==='outro'" x-transition class="mt-3">
            <input type="text" name="motivo_outro" placeholder="Descreva o motivo..." value="<?= htmlspecialchars($_POST['motivo_outro'] ?? '') ?>"
                   class="w-full p-3 bg-gray-700 rounded-xl border border-orange-500 focus:outline-none text-sm">
        </div>
    </div>

    <div x-show="tipo !== 'edicao_pedido'">
        <label class="block mb-2 text-gray-300 text-sm font-medium">Observações</label>
        <textarea name="observacoes" rows="3" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-red-400 focus:outline-none text-sm" placeholder="Informações adicionais..."><?= htmlspecialchars($_POST['observacoes'] ?? '') ?></textarea>
    </div>

    <button type="submit" class="w-full btn-primary py-4 rounded-xl font-bold text-lg hover:opacity-90 transition">
        <template x-if="tipo==='edicao_pedido'"><span><i class="fas fa-paper-plane mr-2"></i>Enviar Solicitação de Edição</span></template>
        <template x-if="tipo==='cancelamento' && <?= $cadastro_rapido?'true':'false' ?>"><span><i class="fas fa-check-double mr-2"></i>Registrar e Finalizar</span></template>
        <template x-if="tipo==='cancelamento' && !<?= $cadastro_rapido?'true':'false' ?>"><span><i class="fas fa-paper-plane mr-2"></i>Enviar Solicitação</span></template>
    </button>
</form>
</div>
<script>
let cancTimer=null;
function buscarPedidoCanc(input){
    clearTimeout(cancTimer);
    const n=input.value.trim(),fb=document.getElementById('canc-fb'),sp=document.getElementById('canc-sp'),ri=document.getElementById('canc_ref');
    ri.value=''; if(n.length<2){fb.innerHTML='';return;} sp.classList.remove('hidden');
    cancTimer=setTimeout(()=>{
        fetch('/api/pedido_info.php?numero='+encodeURIComponent(n)).then(r=>r.json()).then(data=>{
            sp.classList.add('hidden');
            if(data.found_in_db && data.pedido){
                const p=data.pedido;
                document.getElementById('canc_cli').value=p.cliente_nome;
                ri.value=p.id;
                fb.innerHTML=`<span class="text-green-400"><i class="fas fa-check mr-1"></i>${p.cliente_nome}</span>`;
            } else {
                // Pedido não está no DB — OK, apenas limpa o feedback
                fb.innerHTML='<span class="text-gray-400 text-xs"><i class="fas fa-info-circle mr-1"></i>Preencha o cliente manualmente.</span>';
            }
        }).catch(()=>sp.classList.add('hidden'));
    },400);
}
</script>
<?php include 'includes/footer.php'; ?>
