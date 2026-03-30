<?php
/**
 * cadastro_pedido_corte.php — Cadastro de novo pedido de corte
 *
 * Todos os roles podem criar pedidos de corte.
 * Vendedor tem o campo vendedor_id preenchido automaticamente.
 * Admin/Expedicao podem escolher o vendedor.
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}


if ($_SESSION['role'] === 'expedicao') { header('Location: todos_pedidos.php'); exit; }

$role     = $_SESSION['role'];
$user_id  = $_SESSION['user_id'];
$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';
$is_vend  = $role === 'vendedor';

// Busca vendedores para o select (admin/expedicao)
$vendedores = [];
if ($is_admin || $is_exped) {
    $vendedores = $pdo->query("SELECT id, nome, apelido FROM usuarios WHERE role='vendedor' AND ativo=1 ORDER BY nome")
                      ->fetchAll();
}

$errors = [];
$form   = [
    'numero_pedido'       => '',
    'cliente_nome'        => '',
    'tipo'                => 'PJ',
    'vendedor_id'         => $is_vend ? $user_id : '',
    'data_criacao_pedido' => date('Y-m-d'),
    'observacoes'         => '',
    'agendar_agora'       => false,
    'data_agendamento'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['numero_pedido']       = cleanPedido($_POST['numero_pedido'] ?? '');
    $form['cliente_nome']        = trim($_POST['cliente_nome']  ?? '');
    $form['tipo']                = in_array($_POST['tipo'] ?? '', ['PJ','PF']) ? $_POST['tipo'] : 'PJ';
    $form['data_criacao_pedido'] = $_POST['data_criacao_pedido'] ?? date('Y-m-d');
    $form['observacoes']         = trim($_POST['observacoes'] ?? '');
    $form['vendedor_id']         = $is_vend ? $user_id : (int)($_POST['vendedor_id'] ?? 0);
    $form['agendar_agora']       = isset($_POST['agendar_agora']);
    $form['data_agendamento']    = $_POST['data_agendamento'] ?? '';

    // Validações
    if (!$form['numero_pedido']) $errors[] = 'Número do pedido é obrigatório.';
    if (!$form['cliente_nome'])  $errors[] = 'Nome do cliente é obrigatório.';
    if (!$form['vendedor_id'])   $errors[] = 'Vendedor é obrigatório.';

    if (empty($errors)) {
        // Verificar duplicata — mesmo número de pedido não pode ter dois cortes ativos
        $dup = $pdo->prepare("SELECT id FROM pedidos_corte WHERE numero_pedido=? AND status NOT IN('carregado') AND arquivado=0 LIMIT 1");
        $dup->execute([$form['numero_pedido']]);
        if ($dup->fetch()) $errors[] = "Já existe um pedido de corte ativo para o pedido #{$form['numero_pedido']}.";
    }

    if (empty($errors)) {
        // Status inicial baseado no tipo — VENDEDOR NUNCA MUDA O STATUS
        // PF: aguardando_envio (expedição envia para fábrica)
        // PJ: aguardando_fabrica (já está na fábrica, aguardando retorno)
        $status_inicial = $form['tipo'] === 'PF' ? 'aguardando_envio' : 'aguardando_fabrica';

        $pdo->prepare("
            INSERT INTO pedidos_corte
            (numero_pedido, cliente_nome, tipo, vendedor_id, data_criacao_pedido, observacoes, status, 
             data_agendamento)
            VALUES (?,?,?,?,?,?,?,?)
        ")->execute([
            $form['numero_pedido'], $form['cliente_nome'], $form['tipo'],
            $form['vendedor_id'],   $form['data_criacao_pedido'], $form['observacoes'],
            $status_inicial,
            $form['agendar_agora'] ? ($form['data_agendamento'] ?: null) : null,
        ]);
        $cid = $pdo->lastInsertId();

        // Notifica expedição/admin
        $nus = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ('expedicao','admin') AND ativo=1");
        $nus->execute();
        $ins = $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_corte_id) VALUES (?,?,?)");
        $notif_msg = "✂️ Novo Pedido de Corte {$form['tipo']} #{$form['numero_pedido']} ({$form['cliente_nome']}) cadastrado.";
        
        // Mencionar data agendada se foi definida
        if ($form['agendar_agora'] && $form['data_agendamento']) {
            $data_agend = date('d/m/Y', strtotime($form['data_agendamento']));
            $notif_msg .= " [Data agendada: {$data_agend}]";
        }
        
        foreach ($nus->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $ins->execute([$uid, $notif_msg, $cid]);
        }

        // Log auditoria
        audit($pdo, 'corte_novo', 'pedidos_corte', (int)$cid,
              "Cadastrado: #{$form['numero_pedido']} ({$form['cliente_nome']})");

        $_SESSION['toast'] = ['msg' => 'Pedido de corte cadastrado!', 'type' => 'success'];
        header('Location: detalhes_pedido_corte.php?id='.$cid); exit;
    }
}

include 'includes/header.php';
?>

<div class="max-w-2xl mx-auto">
    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-5">
        <a href="/pedidos_corte.php" class="hover:text-yellow-400 transition flex items-center gap-1">
            <i class="fas fa-scissors text-yellow-400"></i> Pedidos de Corte
        </a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span class="text-gray-300">Novo Pedido</span>
    </nav>

    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
        <h1 class="text-lg font-black text-yellow-400 mb-6 flex items-center gap-2">
            <i class="fas fa-scissors"></i> Novo Pedido de Corte
        </h1>

        <?php if ($errors): ?>
        <div class="bg-red-900/40 border border-red-700 rounded-xl p-4 mb-5">
            <?php foreach ($errors as $e): ?>
            <p class="text-red-300 text-sm flex items-center gap-2">
                <i class="fas fa-circle-xmark"></i><?= htmlspecialchars($e) ?>
            </p>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST" class="space-y-5">

            <!-- Tipo de pedido -->
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-3">Tipo de Pedido *</label>
                <div class="grid grid-cols-2 gap-3" x-data="{ tipo: '<?= $form['tipo'] ?>' }">
                    <label class="cursor-pointer">
                        <input type="radio" name="tipo" value="PJ"
                               <?= $form['tipo']==='PJ'?'checked':'' ?>
                               @change="tipo='PJ'"
                               class="sr-only peer">
                        <div class="border-2 rounded-xl p-4 transition peer-checked:border-sky-500 peer-checked:bg-sky-900/20
                                    border-gray-600 hover:border-gray-500 text-center">
                            <i class="fas fa-building text-2xl text-sky-400 mb-2 block"></i>
                            <p class="font-bold text-sky-300 text-sm">Pessoa Jurídica (PJ)</p>
                            <p class="text-xs text-gray-500 mt-1">Material faturado na fábrica e vem direto para carga</p>
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="tipo" value="PF"
                               <?= $form['tipo']==='PF'?'checked':'' ?>
                               @change="tipo='PF'"
                               class="sr-only peer">
                        <div class="border-2 rounded-xl p-4 transition peer-checked:border-purple-500 peer-checked:bg-purple-900/20
                                    border-gray-600 hover:border-gray-500 text-center">
                            <i class="fas fa-person text-2xl text-purple-400 mb-2 block"></i>
                            <p class="font-bold text-purple-300 text-sm">Pessoa Física (PF)</p>
                            <p class="text-xs text-gray-500 mt-1">Sai da loja → fábrica → volta para loja</p>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Número do pedido e Cliente -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                        Número do Pedido *
                    </label>
                    <input type="text" name="numero_pedido" value="<?= htmlspecialchars($form['numero_pedido']) ?>"
                           placeholder="Ex: 12345" required
                           class="w-full bg-gray-900 border border-gray-600 rounded-xl px-4 py-2.5 text-sm
                                  focus:border-yellow-500 focus:outline-none text-white">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                        Nome do Cliente *
                    </label>
                    <input type="text" name="cliente_nome" value="<?= htmlspecialchars($form['cliente_nome']) ?>"
                           placeholder="Nome do cliente" required
                           class="w-full bg-gray-900 border border-gray-600 rounded-xl px-4 py-2.5 text-sm
                                  focus:border-yellow-500 focus:outline-none text-white">
                </div>
            </div>

            <!-- Vendedor (admin/expedicao escolhem; vendedor é fixo) -->
            <?php if ($is_admin || $is_exped): ?>
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-1.5">Vendedor *</label>
                <select name="vendedor_id" required
                        class="w-full bg-gray-900 border border-gray-600 rounded-xl px-4 py-2.5 text-sm
                               focus:border-yellow-500 focus:outline-none text-white">
                    <option value="">Selecione o vendedor</option>
                    <?php foreach ($vendedores as $v): ?>
                    <option value="<?= $v['id'] ?>" <?= $form['vendedor_id']==$v['id']?'selected':'' ?>>
                        <?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <input type="hidden" name="vendedor_id" value="<?= $user_id ?>">
            <?php endif; ?>

            <!-- Data de criação do pedido -->
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                    Data de Criação do Pedido *
                </label>
                <input type="date" name="data_criacao_pedido" value="<?= $form['data_criacao_pedido'] ?>" required
                       class="w-full bg-gray-900 border border-gray-600 rounded-xl px-4 py-2.5 text-sm
                              focus:border-yellow-500 focus:outline-none text-white">
            </div>

            <!-- Observações -->
            <div>
                <label class="block text-sm font-semibold text-gray-300 mb-1.5">Observações</label>
                <textarea name="observacoes" rows="3"
                          placeholder="Informações adicionais sobre o pedido..."
                          class="w-full bg-gray-900 border border-gray-600 rounded-xl px-4 py-2.5 text-sm
                                 focus:border-yellow-500 focus:outline-none text-white resize-none"
                ><?= htmlspecialchars($form['observacoes']) ?></textarea>
            </div>

            <!-- Opções de Agendamento -->
            <div x-data="{ 
                agendar: <?= $form['agendar_agora'] ? 'true' : 'false' ?>,
                tipo: '<?= $form['tipo'] ?>'
            }" class="bg-gray-700/30 border border-gray-600 rounded-xl p-4">
                <label class="flex items-center gap-3 cursor-pointer mb-3">
                    <input type="checkbox" name="agendar_agora" value="1"
                           x-model="agendar"
                           <?= $form['agendar_agora'] ? 'checked' : '' ?>
                           class="w-5 h-5 rounded border-gray-500 text-blue-600 focus:ring-blue-500">
                    <span class="text-sm font-semibold text-gray-200">Agendar entrega agora</span>
                </label>
                
                <div x-show="agendar" class="ml-8 mt-2 space-y-2" @transition>
                    <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                        Data de Agendamento
                    </label>
                    <input type="date" name="data_agendamento" 
                           value="<?= htmlspecialchars($form['data_agendamento']) ?>"
                           min="<?= date('Y-m-d') ?>"
                           placeholder="Selecione a data"
                           class="w-full bg-gray-900 border border-gray-600 rounded-xl px-4 py-2.5 text-sm
                                  focus:border-blue-500 focus:outline-none text-white">
                    <p class="text-xs text-gray-500 mt-1">Se não preenchida, o pedido fica agendado mas sem data definida</p>
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="submit" class="btn-primary flex-1 py-3 rounded-xl font-bold text-sm hover:opacity-90">
                    <i class="fas fa-plus mr-2"></i> Cadastrar Pedido de Corte
                </button>
                <a href="/pedidos_corte.php"
                   class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-6 py-3 rounded-xl font-bold text-sm transition text-center">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
