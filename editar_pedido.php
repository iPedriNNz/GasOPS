<?php
require_once 'includes/config.php';

if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}



$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("Pedido inválido.");

$stmt = $pdo->prepare("
    SELECT p.*, r.nome AS rota_nome
    FROM pedidos p
    LEFT JOIN rotas r ON p.rota_id = r.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$pedido = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$pedido) die("Pedido não encontrado.");

$role = $_SESSION['role'];
$podeEditarTudo    = $role === 'admin';
$podeEditarStatus  = in_array($role, ['admin', 'expedicao']);
$podeAdicionarData = ($role === 'vendedor' && $pedido['status'] === 'agendado_vendedor' && !$pedido['data_fechamento'] && $pedido['vendedor_id'] == $_SESSION['user_id']);
$podeEditarObs     = ($role === 'vendedor' && $pedido['status'] === 'agendado_vendedor' && $pedido['vendedor_id'] == $_SESSION['user_id']); // Permite editar obs mesmo apos data

if (!$podeEditarTudo && !$podeEditarStatus && !$podeAdicionarData && !$podeEditarObs) {
    die("Sem permissão.");
}

$rotas = $podeEditarTudo
    ? $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC)
    : [];

// Busca configuração "envia whatsapp" do usuário logado
$stmt_eu = $pdo->prepare("SELECT envia_whatsapp FROM usuarios WHERE id = ?");
$stmt_eu->execute([$_SESSION['user_id']]);
$eu = $stmt_eu->fetch(PDO::FETCH_ASSOC);
$eu_envia_whatsapp = (bool)($eu['envia_whatsapp'] ?? true); // default true

$erro = '';
$whatsapp_data = null; // dados para abrir WhatsApp após salvar

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status_antigo   = $pedido['status'];
    $numero_pedido   = trim($_POST['numero_pedido'] ?? $pedido['numero_pedido']);
    $cliente_nome    = trim($_POST['cliente_nome']   ?? $pedido['cliente_nome']);
    $rota_id         = (int)($_POST['rota_id']       ?? $pedido['rota_id']);
    $observacoes     = trim($_POST['observacoes']    ?? $pedido['observacoes']);
    $status          = $_POST['status']              ?? $pedido['status'];
    // Trata string vazia como null para evitar data inválida (30/11/-0001) no banco
    $data_fechamento_raw = $_POST['data_fechamento'] ?? $pedido['data_fechamento'];
    $data_fechamento = ($data_fechamento_raw !== '' && $data_fechamento_raw !== null) ? $data_fechamento_raw : null;

    if ($podeEditarTudo) {
        $pdo->prepare("UPDATE pedidos SET numero_pedido=?,cliente_nome=?,rota_id=?,observacoes=?,status=?,data_fechamento=? WHERE id=?")
            ->execute([$numero_pedido,$cliente_nome,$rota_id,$observacoes,$status,$data_fechamento,$id]);

        $changes = [];
        if ($numero_pedido !== $pedido['numero_pedido']) $changes[] = "número: {$pedido['numero_pedido']} → {$numero_pedido}";
        if ($cliente_nome  !== $pedido['cliente_nome'])  $changes[] = "cliente: {$pedido['cliente_nome']} → {$cliente_nome}";
        if ($status        !== $status_antigo)           $changes[] = "status: {$status_antigo} → {$status}";
        if ($data_fechamento !== $pedido['data_fechamento']) $changes[] = "data fechamento alterada";
        if (!empty($changes)) {
            $pdo->prepare("INSERT INTO pedido_logs (pedido_id, usuario_id, descricao) VALUES (?, ?, ?)")
                ->execute([$id, $_SESSION['user_id'], 'Editado: ' . implode('; ', $changes)]);
        }
        audit($pdo, 'pedido_edit', 'pedidos', $id, 'Editado: ' . implode('; ', $changes ?: ['sem mudanças']));
        $_SESSION['toast'] = ['msg' => 'Pedido atualizado com sucesso!', 'type' => 'success'];

    } elseif ($podeEditarStatus) {
        // Registra hora_entrega automaticamente ao marcar como entregue
        $hora_entrega_sql = ($status === 'entregue' && $status_antigo !== 'entregue') ? ', hora_entrega = NOW()' : '';
        $pdo->prepare("UPDATE pedidos SET status=?, data_fechamento=?, observacoes=? {$hora_entrega_sql} WHERE id=?")
            ->execute([$status, $data_fechamento, $observacoes, $id]);

        if ($status !== $status_antigo) {
            $pdo->prepare("INSERT INTO pedido_logs (pedido_id, usuario_id, descricao) VALUES (?, ?, ?)")
                ->execute([$id, $_SESSION['user_id'], "Status: {$status_antigo} → {$status}"]);
            audit($pdo, 'pedido_status', 'pedidos', $id, "Status: {$status_antigo} → {$status}");

            $status_labels = [
                'agendado_vendedor'  => 'Agendado Vendedor 📑',
                'agendado_expedicao' => 'Agendado Expedição 📦',
                'em_rota'            => 'Em Rota 🚚',
                'entregue'           => 'Entregue ✅',
            ];
            $label    = $status_labels[$status] ?? $status;
            $quem     = $_SESSION['nome'];
            $mensagem_notif = "Agendamento #{$pedido['numero_pedido']} ({$pedido['cliente_nome']}) → {$label} (por {$quem})";

            // Vendedor recebe notificação sobre mudança de status do próprio pedido
            // (exceto quando é o próprio vendedor que mudou)
            if ($pedido['vendedor_id'] && $pedido['vendedor_id'] != $_SESSION['user_id']) {
                $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?,?,?)")
                    ->execute([$pedido['vendedor_id'], $mensagem_notif, $id]);
            }

            // ── WhatsApp: só para admin/expedição, só se mudou status ──
            if ($eu_envia_whatsapp && in_array($role, ['admin', 'expedicao']) && $pedido['vendedor_id']) {
                $stmt_vend = $pdo->prepare("SELECT nome, telefone, aceitar_whatsapp FROM usuarios WHERE id = ?");
                $stmt_vend->execute([$pedido['vendedor_id']]);
                $vendedor = $stmt_vend->fetch(PDO::FETCH_ASSOC);

                if ($vendedor && $vendedor['aceitar_whatsapp'] && !empty($vendedor['telefone'])) {
                    // Sanitiza telefone: mantém só números
                    $tel_limpo = preg_replace('/\D/', '', $vendedor['telefone']);
                    // Adiciona DDI 55 se não tiver
                    if (strlen($tel_limpo) <= 11) {
                        $tel_limpo = '55' . $tel_limpo;
                    }

                    $status_texto = [
                        'agendado_vendedor'  => 'Agendado Vendedor',
                        'agendado_expedicao' => 'Agendado Expedição',
                        'em_rota'            => 'Em Rota 🚚',
                        'entregue'           => 'Entregue ✅',
                    ][$status] ?? $status;

                    $msg = "Olá {$vendedor['nome']}! 👋\n\nO pedido *#{$numero_pedido}* do cliente *{$cliente_nome}* mudou de status para *{$status_texto}*.\n\nDúvidas? Entre em contato com a expedição. 😊";

                    $whatsapp_data = [
                        'tel'           => $tel_limpo,
                        'msg'           => $msg,
                        'vendedor_nome' => $vendedor['nome'],
                    ];
                    // Passa para a página via sessão (redirect-safe)
                    $_SESSION['whatsapp_pending'] = $whatsapp_data;
                }
            }
        }
        $_SESSION['toast'] = ['msg' => 'Pedido atualizado!', 'type' => 'success'];

    } elseif ($podeAdicionarData) {
        if ($data_fechamento && !$pedido['data_fechamento']) {
            $pdo->prepare("UPDATE pedidos SET data_fechamento=? WHERE id=?")->execute([$data_fechamento,$id]);
            $pdo->prepare("INSERT INTO pedido_logs (pedido_id, usuario_id, descricao) VALUES (?,?,?)")
                ->execute([$id, $_SESSION['user_id'], "Data de fechamento adicionada: " . date('d/m/Y', strtotime($data_fechamento))]);

            $mensagem = "Vendedor " . $_SESSION['nome'] . " adicionou data de fechamento (" . date('d/m/Y', strtotime($data_fechamento)) . ") ao pedido #{$pedido['numero_pedido']}";
            $stmt_n = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ('expedicao','admin')");
            $stmt_n->execute();
            foreach ($stmt_n->fetchAll(PDO::FETCH_COLUMN) as $dest) {
                $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?,?,?)")
                    ->execute([$dest, $mensagem, $id]);
            }
            $_SESSION['toast'] = ['msg' => 'Data de fechamento adicionada!', 'type' => 'success'];
        } else {
            $erro = "Informe uma data válida ou o pedido já tem data definida.";
        }
    } elseif ($podeEditarObs) {
        // Vendedor editando apenas observação e data de fechamento
        $ou_data = $pedido['data_fechamento'];
        $ou_obs = $pedido['observacoes'];
        
        $changes = [];
        if ($data_fechamento && !$ou_data) {
            $changes[] = "data de fechamento adicionada: " . date('d/m/Y', strtotime($data_fechamento));
        } elseif ($data_fechamento && $data_fechamento !== $ou_data) {
            $changes[] = "data de fechamento alterada: " . date('d/m/Y', strtotime($ou_data ?? '')) . " → " . date('d/m/Y', strtotime($data_fechamento));
        }
        if ($observacoes !== $ou_obs) {
            $changes[] = "observação alterada";
        }
        
        $pdo->prepare("UPDATE pedidos SET data_fechamento=?, observacoes=? WHERE id=?")
            ->execute([$data_fechamento, $observacoes, $id]);
        
        if (!empty($changes)) {
            $pdo->prepare("INSERT INTO pedido_logs (pedido_id, usuario_id, descricao) VALUES (?, ?, ?)")
                ->execute([$id, $_SESSION['user_id'], "Vendedor editou: " . implode('; ', $changes)]);
            audit($pdo, 'pedido_edit', 'pedidos', $id, "Vendedor editou: " . implode('; ', $changes));
        }
        
        $_SESSION['toast'] = ['msg' => 'Pedido atualizado com sucesso!', 'type' => 'success'];
    }

    if (!$erro) {
        $return_url = $_GET['return_url'] ?? 'detalhes_pedido.php?id=' . $id;
        header('Location: ' . $return_url); exit;
    }
}

$return_url = $_GET['return_url'] ?? 'detalhes_pedido.php?id=' . $id;

// Recupera dados de WhatsApp pendente (após redirect)
$whatsapp_pending = $_SESSION['whatsapp_pending'] ?? null;
unset($_SESSION['whatsapp_pending']);
?>
<?php include 'includes/header.php'; ?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold text-[var(--primary)]">Editar Pedido #<?= htmlspecialchars($pedido['numero_pedido']) ?></h1>
        <a href="<?= htmlspecialchars($return_url) ?>" class="text-gray-400 hover:text-white flex items-center gap-2 text-sm">
            <i class="fas fa-arrow-left"></i> Voltar
        </a>
    </div>

    <?php if ($erro): ?>
        <div class="bg-red-900/50 border border-red-500 p-4 rounded-xl mb-6 flex gap-3 items-center text-sm">
            <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
        </div>
    <?php endif; ?>

    <?php if ($podeEditarObs && !$podeEditarStatus && !$podeEditarTudo): ?>
        <div class="bg-blue-900/20 border border-blue-700/50 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-blue-400">
            <i class="fas fa-info-circle"></i>
            <span>Você pode editar apenas a <strong>data de fechamento</strong> e <strong>observações</strong> deste pedido.</span>
        </div>
    <?php endif; ?>

    <?php if ($podeEditarStatus && $eu_envia_whatsapp): ?>
        <div class="bg-green-900/20 border border-green-700/50 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-green-400">
            <i class="fab fa-whatsapp text-xl"></i>
            <span>Ao alterar o status, o WhatsApp do vendedor será aberto automaticamente (se ele tiver número cadastrado e aceitar mensagens).</span>
            <a href="/perfil.php" class="ml-auto text-xs text-gray-400 hover:text-white underline whitespace-nowrap">Desativar</a>
        </div>
    <?php elseif ($podeEditarStatus && !$eu_envia_whatsapp): ?>
        <div class="bg-gray-700/30 border border-gray-600 rounded-xl px-5 py-3 mb-5 flex items-center gap-3 text-sm text-gray-400">
            <i class="fab fa-whatsapp text-xl"></i>
            <span>Envio de WhatsApp desativado no seu perfil.</span>
            <a href="/perfil.php" class="ml-auto text-xs text-[var(--primary)] hover:underline whitespace-nowrap">Ativar</a>
        </div>
    <?php endif; ?>

    <form method="POST" class="bg-gray-800 p-8 rounded-2xl border border-gray-700 space-y-6">
        <?php if ($podeEditarTudo): ?>
            <div>
                <label class="block mb-2 text-gray-300 text-sm font-medium">Número do Pedido</label>
                <input type="text" name="numero_pedido" value="<?= htmlspecialchars($pedido['numero_pedido']) ?>" required
                       class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
            </div>
            <div>
                <label class="block mb-2 text-gray-300 text-sm font-medium">Nome do Cliente</label>
                <input type="text" name="cliente_nome" value="<?= htmlspecialchars($pedido['cliente_nome']) ?>" required
                       class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
            </div>
            <div>
                <label class="block mb-2 text-gray-300 text-sm font-medium">Rota</label>
                <select name="rota_id" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                    <?php foreach ($rotas as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= $pedido['rota_id'] == $r['id'] ? 'selected' : '' ?>><?= htmlspecialchars($r['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php elseif ($podeEditarObs || $podeAdicionarData): ?>
            <!-- Vendedor: mostrar informações do pedido em read-only -->
            <div class="space-y-4">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Número do Pedido</p>
                    <p class="text-lg font-semibold"><?= htmlspecialchars($pedido['numero_pedido']) ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Cliente</p>
                    <p class="text-lg font-semibold"><?= htmlspecialchars($pedido['cliente_nome']) ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Rota</p>
                    <p class="text-lg font-semibold"><?= htmlspecialchars($pedido['rota_nome'] ?? '—') ?></p>
                </div>
            </div>
        <?php endif; ?>

        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Data de Fechamento</label>
            <input type="date" name="data_fechamento" value="<?= htmlspecialchars($pedido['data_fechamento'] ?? '') ?>"
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none"
                   <?= !$podeEditarStatus && !$podeAdicionarData && !$podeEditarObs ? 'readonly' : '' ?>>
        </div>

        <?php if ($podeEditarStatus): ?>
            <div>
                <label class="block mb-2 text-gray-300 text-sm font-medium">Status</label>
                <select name="status" id="statusSelect"
                        class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                    <?php
                    $status_opts = [
                        'agendado_vendedor'  => '📑 Agendado Vendedor',
                        'agendado_expedicao' => '📦 Agendado Expedição',
                        'em_rota'            => '🚚 Em Rota',
                        'entregue'           => '✅ Entregue',
                    ];
                    foreach ($status_opts as $val => $lbl): ?>
                        <option value="<?= $val ?>" <?= $pedido['status'] === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Observações</label>
            <textarea name="observacoes" rows="4"
                      class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none"
                      <?= (!$podeEditarTudo && !$podeEditarStatus && !$podeEditarObs) ? 'readonly' : '' ?>><?= htmlspecialchars($pedido['observacoes'] ?? '') ?></textarea>
        </div>

        <button type="submit" class="w-full btn-primary py-4 rounded-xl font-bold text-lg hover:opacity-90 transition">
            <i class="fas fa-floppy-disk mr-2"></i>Salvar Alterações
        </button>
    </form>
</div>

<?php if ($whatsapp_pending): ?>
<!-- Modal WhatsApp -->
<div id="wppModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm flex items-center justify-center z-50 p-4">
    <div class="bg-gray-800 border border-green-700 rounded-2xl shadow-2xl max-w-md w-full overflow-hidden">
        <!-- Cabeçalho -->
        <div class="bg-green-700 px-6 py-5 flex items-center gap-4">
            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center">
                <i class="fab fa-whatsapp text-white text-3xl"></i>
            </div>
            <div>
                <h2 class="text-white font-bold text-lg">Notificar via WhatsApp</h2>
                <p class="text-green-200 text-sm">para <?= htmlspecialchars($whatsapp_pending['vendedor_nome']) ?></p>
            </div>
        </div>

        <!-- Prévia da mensagem -->
        <div class="px-6 py-5">
            <p class="text-gray-400 text-xs uppercase tracking-wider mb-2 font-semibold">Prévia da mensagem</p>
            <div class="bg-gray-900 rounded-xl p-4 border border-gray-700">
                <p class="text-gray-200 text-sm whitespace-pre-line leading-relaxed"><?= htmlspecialchars($whatsapp_pending['msg']) ?></p>
            </div>
        </div>

        <!-- Ações -->
        <div class="px-6 pb-6 flex flex-col gap-3">
            <button onclick="abrirWhatsApp()"
                    class="w-full bg-green-600 hover:bg-green-500 text-white py-4 rounded-xl font-bold text-lg transition flex items-center justify-center gap-3">
                <i class="fab fa-whatsapp text-2xl"></i>
                Abrir WhatsApp e Enviar
            </button>
            <button onclick="fecharModal()"
                    class="w-full bg-gray-700 hover:bg-gray-600 text-gray-300 py-3 rounded-xl font-medium transition text-sm">
                Pular — não enviar agora
            </button>
        </div>
    </div>
</div>

<script>
const WPP_URL = "https://wa.me/<?= $whatsapp_pending['tel'] ?>?text=<?= rawurlencode($whatsapp_pending['msg']) ?>";

function abrirWhatsApp() {
    window.open(WPP_URL, '_blank', 'noopener,noreferrer');
    fecharModal();
}
function fecharModal() {
    document.getElementById('wppModal').style.display = 'none';
}
// Fecha com ESC
document.addEventListener('keydown', e => { if (e.key === 'Escape') fecharModal(); });
// Fecha clicando fora do card
document.getElementById('wppModal').addEventListener('click', function(e) {
    if (e.target === this) fecharModal();
});
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>