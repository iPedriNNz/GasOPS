<?php
require_once 'includes/config.php';

// ── Pré-preencher dados de um pedido de corte (when exported to scheduling) ──
$prefill = ['numero_pedido'=>'','cliente_nome'=>'','obs_corte'=>''];
if (!empty($_GET['from_corte'])) {
    try {
        $pc = $pdo->prepare("SELECT * FROM pedidos_corte WHERE id=?");
        $pc->execute([(int)$_GET['from_corte']]);
        $pc = $pc->fetch();
        if ($pc) {
            $prefill['numero_pedido'] = $pc['numero_pedido'];
            $prefill['cliente_nome']  = $pc['cliente_nome'];
            $prefill['obs_corte']     = "[Pedido Corte {$pc['tipo']} #{$pc['numero_pedido']}]";
        }
    } catch (Exception $e) {}
}

// Proteção: só vendedores logados
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'vendedor') {
    header('Location: index.php');
    exit;
}

$vendedor_id = $_SESSION['user_id'];

// Busca todas as rotas para o select
$stmt_rotas = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome");
$rotas = $stmt_rotas->fetchAll(PDO::FETCH_ASSOC);

$sucesso = '';
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido. Recarregue a página e tente novamente.";
    } else {
        $numero_pedido   = cleanPedido($_POST['numero_pedido'] ?? '');
        $cliente_nome    = trim($_POST['cliente_nome'] ?? '');
        $rota_id         = (int)($_POST['rota_id'] ?? 0);
        $observacoes     = trim($_POST['observacoes'] ?? '');
        $tem_data_fechamento = isset($_POST['tem_data_fechamento']) ? 1 : 0;
        $data_fechamento = $tem_data_fechamento && !empty($_POST['data_fechamento']) ? $_POST['data_fechamento'] : null;

        // Validações básicas
        if (empty($numero_pedido) || empty($cliente_nome) || $rota_id <= 0) {
            $erro = "Preencha os campos obrigatórios: Número do Pedido, Nome do Cliente e Rota.";
        } elseif ($tem_data_fechamento && empty($_POST['data_fechamento'])) {
            $erro = "Se você marcou que já tem data de fechamento, deve informar a data.";
        } else {
            // Verificar duplicata — mesmo número de pedido não pode ter dois agendamentos ativos
            $dup = $pdo->prepare("SELECT id FROM pedidos WHERE numero_pedido=? AND status NOT IN('entregue') AND arquivado=0 LIMIT 1");
            $dup->execute([$numero_pedido]);
            if ($dup->fetch()) $erro = "Já existe um agendamento ativo para o pedido #{$numero_pedido}.";
        }

        if (!$erro) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO pedidos (
                        numero_pedido, cliente_nome, rota_id, data_fechamento, observacoes,
                        vendedor_id, status, data_cadastro, data_entrega
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, 'agendado_vendedor', NOW(), NULL
                    )
                ");
                $stmt->execute([
                    $numero_pedido,
                    $cliente_nome,
                    $rota_id,
                    $data_fechamento,
                    $observacoes,
                    $vendedor_id
                ]);

                $novo_id = $pdo->lastInsertId();
                $sucesso = "Pedido cadastrado com sucesso! ID: " . $novo_id;

                // Notifica SOMENTE expedição quando pedido é cadastrado
                $mensagem = "Novo agendamento: #{$numero_pedido} — {$cliente_nome} (por {$_SESSION['nome']})";
                $stmt_notify = $pdo->prepare("SELECT id FROM usuarios WHERE role = 'expedicao'");
                $stmt_notify->execute();
                foreach ($stmt_notify->fetchAll(PDO::FETCH_COLUMN) as $dest_id) {
                    $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?,?,?)")
                        ->execute([$dest_id, $mensagem, $novo_id]);
                }
                audit($pdo, 'pedido_novo', 'pedidos', $novo_id, "Cadastrado: #{$numero_pedido} ({$cliente_nome})");

                // Redireciona para editar_pedido para permitir adicionar observações
                $_SESSION['toast'] = ['msg'=>"Agendamento #{$numero_pedido} cadastrado com sucesso!", 'type'=>'success'];
                header('Location: editar_pedido.php?id='.$novo_id); exit;
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate') !== false || $e->getCode() == 23000) {
                    $erro = "Pedido #{$numero_pedido} já está cadastrado nos agendamentos.";
                } else {
                    $erro = "Erro ao cadastrar: " . $e->getMessage();
                }
            }
        }
    }
}
}
?>

<?php include 'includes/header.php'; ?>

<h1 class="text-3xl font-bold mb-6 text-[var(--primary)]">Cadastrar Novo Pedido</h1>

<?php if ($sucesso): ?>
    <div class="bg-green-600 p-4 rounded-lg mb-6 text-center font-medium">
        <?= htmlspecialchars($sucesso) ?>
    </div>
<?php endif; ?>

<?php if ($erro): ?>
    <div class="bg-red-600 p-4 rounded-lg mb-6 text-center font-medium">
        <?= htmlspecialchars($erro) ?>
    </div>
<?php endif; ?>

<form method="POST" class="bg-gray-800 p-8 rounded-xl shadow-xl space-y-6 max-w-2xl mx-auto">
    <?= csrfField() ?>
    <div>
        <label class="block mb-2 text-gray-300 font-medium">Número do Pedido *</label>
        <input type="text" name="numero_pedido" required 
               value="<?= htmlspecialchars($_POST['numero_pedido'] ?? $prefill['numero_pedido']) ?>"
               class="w-full p-3 bg-gray-700 rounded-lg border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
    </div>

    <div>
        <label class="block mb-2 text-gray-300 font-medium">Nome do Cliente *</label>
        <input type="text" name="cliente_nome" required 
               value="<?= htmlspecialchars($_POST['cliente_nome'] ?? $prefill['cliente_nome']) ?>"
               class="w-full p-3 bg-gray-700 rounded-lg border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
    </div>

    <div>
        <label class="block mb-2 text-gray-300 font-medium">Rota *</label>
        <select name="rota_id" required 
                class="w-full p-3 bg-gray-700 rounded-lg border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
            <option value="">Selecione uma rota</option>
            <?php foreach ($rotas as $rota): ?>
                <option value="<?= $rota['id'] ?>" <?= (($_POST['rota_id'] ?? '') == $rota['id'] ? 'selected' : '') ?>>
                    <?= htmlspecialchars($rota['nome']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="flex items-center gap-3">
        <input type="checkbox" id="tem_data_fechamento" name="tem_data_fechamento" 
               <?= isset($_POST['tem_data_fechamento']) ? 'checked' : '' ?>
               class="w-5 h-5 text-[var(--primary)] bg-gray-700 border-gray-600 rounded focus:ring-[var(--primary)]">
        <label for="tem_data_fechamento" class="text-gray-300 font-medium">Marcar apenas se já tenho uma data de fechamento agendada</label>
    </div>

    <div id="data_fechamento_group" class="hidden">
        <label class="block mb-2 text-gray-300 font-medium">Data de Fechamento</label>
        <input type="date" name="data_fechamento" 
               value="<?= htmlspecialchars($_POST['data_fechamento'] ?? '') ?>"
               class="w-full p-3 bg-gray-700 rounded-lg border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
    </div>

    <div>
        <label class="block mb-2 text-gray-300 font-medium">Observações (opcional)</label>
        <textarea name="observacoes" rows="4"
                  class="w-full p-3 bg-gray-700 rounded-lg border border-gray-600 focus:border-[var(--primary)] focus:outline-none"><?= htmlspecialchars($_POST['observacoes'] ?? '') ?></textarea>
    </div>

    <button type="submit" 
            class="w-full btn-primary text-white py-4 rounded-lg font-bold text-lg hover:opacity-90 transition mt-4">
        Cadastrar Pedido
    </button>
</form>

<script>
// Mostrar/esconder campo de data com base no checkbox
document.getElementById('tem_data_fechamento').addEventListener('change', function() {
    document.getElementById('data_fechamento_group').classList.toggle('hidden', !this.checked);
    if (!this.checked) {
        document.querySelector('input[name="data_fechamento"]').value = '';
    }
});
// Inicializa estado
if (document.getElementById('tem_data_fechamento').checked) {
    document.getElementById('data_fechamento_group').classList.remove('hidden');
}
</script>

<?php include 'includes/footer.php'; ?>