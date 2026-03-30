<?php
/**
 * cadastro_devolucao.php — Registrar Devolução
 * Vendedor: cria devolução, indica se material está na loja, imprime folha FQ
 * Admin: pode criar também
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}




$role        = $_SESSION['role'];
$is_admin    = $role === 'admin';
$is_vendedor = $role === 'vendedor';
$is_popup    = isset($_GET['popup']);
$erro        = null;

$vendedores = [];
if ($is_admin) {
    try { $vendedores = $pdo->query("SELECT id, nome, apelido FROM usuarios WHERE role='vendedor' ORDER BY nome")->fetchAll(); } catch(Throwable $e) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo             = in_array($_POST['tipo'] ?? '', ['devolucao_total','devolucao_parcial']) ? $_POST['tipo'] : 'devolucao_total';
    $numero_pedido    = trim($_POST['numero_pedido'] ?? '');
    $cliente_nome     = trim($_POST['cliente_nome']  ?? '');
    $valor_pedido     = (float)str_replace(['.', ','], ['', '.'], trim($_POST['valor_pedido'] ?? '0'));
    $observacoes      = trim($_POST['observacoes'] ?? '');

    // FQ
    $codigo_cliente   = trim($_POST['codigo_cliente']   ?? '');
    $endereco_cliente = trim($_POST['endereco_cliente'] ?? '');
    $bairro_cliente   = trim($_POST['bairro_cliente']   ?? '');
    $cidade_cliente   = trim($_POST['cidade_cliente']   ?? '');
    $nf_origem        = trim($_POST['nf_origem']        ?? '');
    $data_nf          = !empty($_POST['data_nf']) ? $_POST['data_nf'] : null;
    $folha_itens      = $_POST['folha_itens'] ?? [];

    $vendedor_id   = $is_admin ? ((int)($_POST['vendedor_id'] ?? 0) ?: null) : (int)$_SESSION['user_id'];
    $vend_manual   = ($is_admin && !$vendedor_id) ? trim($_POST['vendedor_nome_manual'] ?? '') : null;

    // Validações
    if (!$numero_pedido || !$cliente_nome)
        $erro = "Preencha número do pedido e nome do cliente.";
    elseif (!$codigo_cliente)
        $erro = "O Código do Cliente é obrigatório para a Folha FQ.";
    else {
        $tem_item = false;
        foreach ($folha_itens as $fi) {
            if (trim($fi['codigo'] ?? $fi['codigo_item'] ?? '') !== '') { $tem_item = true; break; }
        }
        if (!$tem_item) $erro = "Informe ao menos um item na Folha FQ.";
    }

    if (!$erro) {
        $dup = $pdo->prepare("SELECT id FROM cancelamentos WHERE numero_pedido=? AND tipo IN('devolucao_total','devolucao_parcial') AND status NOT IN('devolvido','rejeitado') LIMIT 1");
        $dup->execute([$numero_pedido]);
        if ($dup->fetch()) $erro = "Já existe uma devolução ativa para o pedido #{$numero_pedido}.";
    }

    if (!$erro) {
        $tipo_label = ['devolucao_total'=>'Devolução Total','devolucao_parcial'=>'Devolução Parcial'][$tipo];

        // motivo_outro do primeiro item
        $fq_map = ['D01'=>'PRODUTO C/ DEFEITO DE FABRICAÇÃO','D02'=>'PRODUTO DANIFICADO',
            'D03'=>'FALTA DE PAGAMENTO','D04'=>'PEDIDO NÃO CONFORME','D05'=>'ATRASO NA ENTREGA',
            'D06'=>'PRODUTO CHEGOU DANIFICADO DO CD','D07'=>'ACERTO FINANCEIRO',
            'D08'=>'EMISSÃO DO PEDIDO DE FORMA ERRADA','D09'=>'LOGÍSTICA CARREGOU ERRADO O PRODUTO',
            'D10'=>'PRODUTOS COMPRADOS A MAIOR','D11'=>'SISTEMA COM SALDO - FÍSICO INSUFICIENTE LOJA',
            'D12'=>'SISTEMA COM SALDO - FÍSICO INSUFICIENTE NO CD','D13'=>'PRODUTO RESERVA 40 NÃO ATENDIDO',
            'D14'=>'ATRASO DA ENTREGA DO PEDIDO DO CD','T2'=>'TROCA DE PRODUTOS'];
        $mc_global    = strtoupper(trim($_POST['motivo_fq_global'] ?? ''));
        $motivo_outro = null;
        foreach ($folha_itens as $fi) {
            $mc = strtoupper(trim($fi['motivo_codigo'] ?? '')) ?: $mc_global;
            if ($mc) {
                $desc = trim($fi['motivo_descricao'] ?? '') ?: ($fq_map[$mc] ?? '');
                $motivo_outro = $desc ? "$mc - $desc" : $mc;
                break;
            }
        }
        if (!$motivo_outro && $mc_global) {
            $desc = $fq_map[$mc_global] ?? '';
            $motivo_outro = $desc ? "$mc_global - $desc" : $mc_global;
        }

        try {
            $pdo->prepare("INSERT INTO cancelamentos
                (tipo, status, numero_pedido, cliente_nome, vendedor_id, vendedor_nome_manual,
                 valor_pedido, motivo_id, motivo_outro, observacoes,
                 codigo_cliente, endereco_cliente, bairro_cliente, cidade_cliente,
                 nf_origem, data_nf, is_devolucao)
                VALUES (?,?,?,?,?,?,?,NULL,?,?,?,?,?,?,?,?,1)")
            ->execute([$tipo, 'aguardando_liberacao', $numero_pedido, $cliente_nome,
                $is_admin ? $vendedor_id : (int)$_SESSION['user_id'],
                $vend_manual, $valor_pedido, $motivo_outro, $observacoes,
                $codigo_cliente, $endereco_cliente, $bairro_cliente, $cidade_cliente,
                $nf_origem, $data_nf]);
            $cid = (int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            $erro = "Erro ao salvar: " . $e->getMessage();
        }

        if (!$erro) {
            // Salvar itens FQ
            $stmt_fq = $pdo->prepare("INSERT INTO devolucao_itens_folha (cancelamento_id, codigo_item, quantidade, descricao, motivo_codigo, motivo_descricao) VALUES (?,?,?,?,?,?)");
            $stmt_ci = $pdo->prepare("INSERT INTO cancelamentos_itens (cancelamento_id, codigo_item, quantidade) VALUES (?,?,?)");
            foreach ($folha_itens as $fi) {
                $cod = trim($fi['codigo'] ?? $fi['codigo_item'] ?? '');
                if (!$cod) continue;
                $qty   = (float)str_replace(',', '.', $fi['quantidade'] ?? 1);
                $desc  = trim($fi['descricao'] ?? '');
                $mcod  = strtoupper(trim($fi['motivo_codigo'] ?? '')) ?: $mc_global;
                $mdesc = trim($fi['motivo_descricao'] ?? '') ?: ($fq_map[$mcod] ?? '');
                $stmt_fq->execute([$cid, $cod, $qty, $desc, $mcod, $mdesc]);
                $stmt_ci->execute([$cid, $cod, $qty]);
            }

            audit($pdo, 'devolucao_nova', 'cancelamentos', $cid, "{$tipo_label} #{$numero_pedido} ({$cliente_nome})");
            $msg = "{$tipo_label} registrada: #{$numero_pedido} ({$cliente_nome})";
            foreach ($pdo->query("SELECT id FROM usuarios WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN) as $adm)
                $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$adm, $msg]);
            $_SESSION['toast'] = ['msg'=>"Devolução registrada! Aguardando aprovação do gestor.",'type'=>'success'];

            if ($is_popup) { echo json_encode(['ok'=>true,'id'=>$cid]); exit; }
            // Redirect to folha for printing
            header("Location: folha_devolucao.php?id=$cid&recém_criada=1"); exit;
        }
    }
    if ($is_popup) { echo json_encode(['ok'=>false,'erro'=>$erro]); exit; }
}
?>
<?php if (!$is_popup): include 'includes/header.php'; ?>
<div class="max-w-2xl mx-auto">
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-blue-400"><i class="fas fa-rotate-left mr-2"></i>Solicitar Devolução</h1>
    <a href="devolucoes.php" class="text-gray-400 hover:text-white text-sm flex items-center gap-2"><i class="fas fa-arrow-left"></i> Voltar</a>
</div>
<?php endif; ?>

<?php if (!empty($erro)): ?>
<div class="bg-red-900/40 border border-red-600 p-4 rounded-xl mb-5 text-sm flex gap-3 items-center">
    <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
</div>
<?php endif; ?>

<form method="POST" action="cadastro_devolucao.php"
      class="bg-gray-800 p-6 rounded-2xl border border-gray-700 space-y-5"
      x-data="{
        tipo: '<?= htmlspecialchars($_POST['tipo'] ?? 'devolucao_total') ?>',
        fqMotivo: '<?= htmlspecialchars($_POST['motivo_fq_global'] ?? '') ?>'
      }">

    <!-- Tipo -->
    <div>
        <label class="block mb-3 text-gray-300 text-sm font-medium">Tipo de Devolução</label>
        <div class="grid grid-cols-2 gap-3">
            <?php foreach (['devolucao_total'=>['Dev. Total','fa-rotate-left','blue'],'devolucao_parcial'=>['Dev. Parcial','fa-code-branch','purple']] as $val=>[$label,$icon,$cor]): ?>
            <label class="cursor-pointer">
                <input type="radio" name="tipo" value="<?= $val ?>" x-model="tipo" class="sr-only">
                <div :class="tipo==='<?= $val ?>' ? 'border-<?= $cor ?>-500 bg-<?= $cor ?>-900/30 text-<?= $cor ?>-400' : 'border-gray-600 text-gray-400 hover:border-gray-500'"
                     class="border-2 rounded-xl p-4 text-center transition cursor-pointer">
                    <i class="fas <?= $icon ?> text-2xl mb-1 block"></i>
                    <span class="text-sm font-bold"><?= $label ?></span>
                </div>
            </label>
            <?php endforeach; ?>
        </div>
    </div>



    <!-- Nº Pedido + Cliente -->
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Número do Pedido *</label>
            <div class="relative">
                <input type="text" name="numero_pedido" id="dev_numero_pedido"
                       value="<?= htmlspecialchars($_POST['numero_pedido'] ?? '') ?>"
                       oninput="buscarPedidoDev(this)" required autocomplete="off"
                       class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none pr-8">
                <i id="dev-spinner" class="fas fa-spinner fa-spin absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs hidden"></i>
            </div>
            <div id="dev-pedido-fb" class="mt-1 min-h-[16px] text-xs"></div>
            <input type="hidden" name="pedido_ref_id" id="dev_pedido_ref_id">
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Cliente *</label>
            <input type="text" name="cliente_nome" id="dev_cliente_nome"
                   value="<?= htmlspecialchars($_POST['cliente_nome'] ?? '') ?>" required
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none">
        </div>
    </div>

    <!-- Valor -->
    <div>
        <label class="block mb-2 text-gray-300 text-sm font-medium">Valor do Pedido (R$)</label>
        <div class="relative">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">R$</span>
            <input type="text" name="valor_pedido" value="<?= htmlspecialchars($_POST['valor_pedido'] ?? '') ?>"
                   placeholder="0,00"
                   class="w-full pl-9 p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none">
        </div>
    </div>

    <!-- Vendedor (só admin) -->
    <?php if ($is_admin): ?>
    <div>
        <label class="block mb-2 text-gray-300 text-sm font-medium">Vendedor *</label>
        <select name="vendedor_id" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none text-sm">
            <option value="">— Selecione —</option>
            <?php foreach ($vendedores as $v): ?>
            <option value="<?= $v['id'] ?>" <?= ($_POST['vendedor_id'] ?? '') == $v['id'] ? 'selected' : '' ?>><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php else: ?>
    <div class="flex items-center gap-2 text-gray-400 text-sm">
        <i class="fas fa-user text-gray-600"></i>
        Registrado como: <strong class="text-white"><?= htmlspecialchars($_SESSION['nome']) ?></strong>
    </div>
    <?php endif; ?>

    <!-- Dados FQ -->
    <div class="bg-blue-900/20 border border-blue-700 rounded-xl p-4 space-y-4">
        <p class="text-blue-300 text-sm font-semibold flex items-center gap-2">
            <i class="fas fa-file-lines"></i> Dados Folha FQ
        </p>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block mb-1.5 text-gray-300 text-xs font-medium">Código do Cliente *</label>
                <input type="text" name="codigo_cliente" value="<?= htmlspecialchars($_POST['codigo_cliente'] ?? '') ?>"
                       placeholder="Ex: 26763" required
                       class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-blue-400 focus:outline-none">
            </div>
            <div>
                <label class="block mb-1.5 text-gray-300 text-xs font-medium">Bairro</label>
                <input type="text" name="bairro_cliente" value="<?= htmlspecialchars($_POST['bairro_cliente'] ?? '') ?>"
                       class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-blue-400 focus:outline-none">
            </div>
        </div>
        <div>
            <label class="block mb-1.5 text-gray-300 text-xs font-medium">Endereço</label>
            <input type="text" name="endereco_cliente" value="<?= htmlspecialchars($_POST['endereco_cliente'] ?? '') ?>"
                   class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-blue-400 focus:outline-none">
        </div>
        <div>
            <label class="block mb-1.5 text-gray-300 text-xs font-medium">Cidade / UF</label>
            <input type="text" name="cidade_cliente" value="<?= htmlspecialchars($_POST['cidade_cliente'] ?? '') ?>"
                   placeholder="Ex: Pouso Alegre / MG"
                   class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-blue-400 focus:outline-none">
        </div>
        <div>
            <label class="block mb-1.5 text-gray-300 text-xs font-medium">Cód. Motivo FQ <span class="text-gray-500">(D01–T2)</span></label>
            <?php
            $motivos_fq = ['D01'=>'D01 - PRODUTO C/ DEFEITO DE FABRICAÇÃO','D02'=>'D02 - PRODUTO DANIFICADO','D03'=>'D03 - FALTA DE PAGAMENTO','D04'=>'D04 - PEDIDO NÃO CONFORME','D05'=>'D05 - ATRASO NA ENTREGA','D06'=>'D06 - PRODUTO DANIFICADO NO CD','D07'=>'D07 - ACERTO FINANCEIRO','D08'=>'D08 - EMISSÃO DE PEDIDO ERRADA','D09'=>'D09 - LOGÍSTICA CARREGOU ERRADO','D10'=>'D10 - PRODUTOS COMPRADOS A MAIOR','D11'=>'D11 - SALDO SISTEMA / FÍSICO INSUF. LOJA','D12'=>'D12 - SALDO SISTEMA / FÍSICO INSUF. CD','D13'=>'D13 - PRODUTO RESERVA 40 NÃO ATENDIDO','D14'=>'D14 - ATRASO ENTREGA DO CD','T2'=>'T2 - TROCA DE PRODUTOS'];
            ?>
            <select name="motivo_fq_global" x-model="fqMotivo"
                    @change="document.querySelectorAll('.fq-motivo-hidden').forEach(el => el.value = fqMotivo)"
                    class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-blue-400 focus:outline-none">
                <option value="">— Selecione o motivo —</option>
                <?php foreach ($motivos_fq as $cod => $desc): ?>
                <option value="<?= $cod ?>" <?= ($_POST['motivo_fq_global'] ?? '') === $cod ? 'selected' : '' ?>><?= htmlspecialchars($desc) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Itens FQ -->
        <div>
            <div class="flex justify-between items-center mb-3">
                <label class="text-gray-200 text-sm font-semibold">Itens *</label>
                <button type="button" onclick="addFolhaItem()"
                        class="bg-blue-700 hover:bg-blue-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition flex items-center gap-1">
                    <i class="fas fa-plus text-xs"></i> Adicionar item
                </button>
            </div>
            <div class="overflow-x-auto rounded-xl border border-gray-600">
                <table class="w-full text-xs" id="folha-itens-table">
                    <thead class="bg-gray-700">
                        <tr class="text-gray-300">
                            <th class="text-left px-3 py-2">Código *</th>
                            <th class="text-left px-2 py-2 w-16">Qtd</th>
                            <th class="text-left px-2 py-2">Descrição</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody id="folha-itens-body">
                        <tr class="folha-item-row border-t border-gray-700">
                            <td class="px-2 py-2"><input type="text" name="folha_itens[0][codigo]" placeholder="Ex: 1234" class="w-full p-2 bg-gray-700 rounded-lg border border-gray-600 text-xs focus:border-blue-400 focus:outline-none"></td>
                            <td class="px-2 py-2"><input type="number" name="folha_itens[0][quantidade]" value="1" min="0.001" step="0.001" class="w-full p-2 bg-gray-700 rounded-lg border border-gray-600 text-xs text-center focus:outline-none"></td>
                            <td class="px-2 py-2"><input type="text" name="folha_itens[0][descricao]" placeholder="Nome do produto..." class="w-full p-2 bg-gray-700 rounded-lg border border-gray-600 text-xs focus:outline-none"></td>
                            <td class="px-2 py-2 text-center"><button type="button" onclick="remFolhaItem(this)" class="text-red-400 hover:text-red-300"><i class="fas fa-xmark text-xs"></i></button></td>
                            <input type="hidden" name="folha_itens[0][motivo_codigo]" class="fq-motivo-hidden" :value="fqMotivo">
                            <input type="hidden" name="folha_itens[0][motivo_descricao]" value="">
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Observações -->
    <div>
        <label class="block mb-2 text-gray-300 text-sm font-medium">Observações</label>
        <textarea name="observacoes" rows="3"
                  class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-400 focus:outline-none text-sm"
                  placeholder="Informações adicionais..."><?= htmlspecialchars($_POST['observacoes'] ?? '') ?></textarea>
    </div>

    <button type="submit" class="w-full bg-blue-700 hover:bg-blue-600 text-white py-4 rounded-xl font-bold text-lg transition">
        <i class="fas fa-paper-plane mr-2"></i>Registrar e Imprimir Folha FQ
    </button>
</form>

<script>
let devTimer = null;
function buscarPedidoDev(input) {
    clearTimeout(devTimer);
    const n = input.value.trim(), fb = document.getElementById('dev-pedido-fb'),
          sp = document.getElementById('dev-spinner'), ri = document.getElementById('dev_pedido_ref_id');
    ri.value = '';
    if (n.length < 2) { fb.innerHTML = ''; return; }
    sp.classList.remove('hidden');
    devTimer = setTimeout(() => {
        fetch('/api/pedido_info.php?numero=' + encodeURIComponent(n))
            .then(r => r.json()).then(data => {
                sp.classList.add('hidden');
                if (data.found_in_db && data.pedido) {
                    document.getElementById('dev_cliente_nome').value = data.pedido.cliente_nome;
                    ri.value = data.pedido.id;
                    fb.innerHTML = `<span class="text-green-400"><i class="fas fa-check mr-1"></i>${data.pedido.cliente_nome}</span>`;
                } else {
                    fb.innerHTML = '<span class="text-gray-400"><i class="fas fa-info-circle mr-1"></i>Preencha o cliente manualmente.</span>';
                }
            }).catch(() => sp.classList.add('hidden'));
    }, 400);
}

let folhaIdx = 1;
function addFolhaItem() {
    const tbody = document.getElementById('folha-itens-body');
    const i = folhaIdx++;
    const motivoVal = document.querySelector('[name="motivo_fq_global"]')?.value || '';
    const tr = document.createElement('tr');
    tr.className = 'folha-item-row border-t border-gray-700';
    tr.innerHTML = `
        <td class="px-2 py-2"><input type="text" name="folha_itens[${i}][codigo]" placeholder="Ex: 1234" class="w-full p-2 bg-gray-700 rounded-lg border border-gray-600 text-xs focus:outline-none"></td>
        <td class="px-2 py-2"><input type="number" name="folha_itens[${i}][quantidade]" value="1" min="0.001" step="0.001" class="w-full p-2 bg-gray-700 rounded-lg border border-gray-600 text-xs text-center focus:outline-none"></td>
        <td class="px-2 py-2"><input type="text" name="folha_itens[${i}][descricao]" placeholder="Nome do produto..." class="w-full p-2 bg-gray-700 rounded-lg border border-gray-600 text-xs focus:outline-none"></td>
        <td class="px-2 py-2 text-center"><button type="button" onclick="remFolhaItem(this)" class="text-red-400 hover:text-red-300"><i class="fas fa-xmark text-xs"></i></button></td>
        <input type="hidden" name="folha_itens[${i}][motivo_codigo]" class="fq-motivo-hidden" value="${motivoVal}">
        <input type="hidden" name="folha_itens[${i}][motivo_descricao]" value="">`;
    tbody.appendChild(tr);
}
document.addEventListener('DOMContentLoaded', () => {
    const sel = document.querySelector('[name="motivo_fq_global"]');
    if (sel) sel.addEventListener('change', () => {
        document.querySelectorAll('.fq-motivo-hidden').forEach(el => el.value = sel.value);
    });
});
function remFolhaItem(btn) {
    if (document.querySelectorAll('.folha-item-row').length > 1) btn.closest('tr').remove();
}
</script>

<?php if (!$is_popup): ?>
</div>
<?php include 'includes/footer.php'; ?>
<?php endif; ?>
