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
    SELECT p.*, r.nome AS rota_nome, u.nome AS vendedor_nome, u.apelido AS vendedor_apelido
    FROM pedidos p
    LEFT JOIN rotas r ON p.rota_id = r.id
    LEFT JOIN usuarios u ON p.vendedor_id = u.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$pedido = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$pedido) die("Pedido não encontrado.");

$role = $_SESSION['role'];
$return_url = $_GET['return_url'] ?? ($role === 'vendedor' ? 'meus_agendamentos.php' : 'todos_pedidos.php');

// Salvar observações (expedição em qualquer pedido)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_obs_exp'])) {
    if (in_array($role, ['admin', 'expedicao'])) {
        $obs = trim($_POST['observacoes'] ?? '');
        $pdo->prepare("UPDATE pedidos SET observacoes=? WHERE id=?")
            ->execute([$obs, $id]);
        $_SESSION['toast'] = ['msg' => 'Observação salva!', 'type' => 'success'];
        header('Location: ' . $_SERVER['REQUEST_URI']); exit;
    }
}

// Excluir via POST (admin)
// Gestor: bloquear edições
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode editar pedidos.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

if ($role === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['excluir_pedido'])) {
    // Registrar log antes de excluir
    $pdo->prepare("INSERT INTO pedido_logs (pedido_id, usuario_id, descricao) VALUES (?, ?, ?)")
        ->execute([$id, $_SESSION['user_id'], "Pedido excluído pelo admin"]);

    $pdo->prepare("DELETE FROM pedidos WHERE id = ?")->execute([$id]);
    $_SESSION['toast'] = ['msg' => 'Pedido excluído com sucesso.', 'type' => 'info'];
    header('Location: ' . $return_url); exit;
}

// Adicionar comentário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comentario'])) {
    $texto = trim($_POST['comentario']);
    if ($texto) {
        $pdo->prepare("INSERT INTO pedido_comentarios (pedido_id, usuario_id, texto) VALUES (?, ?, ?)")
            ->execute([$id, $_SESSION['user_id'], $texto]);
        $_SESSION['toast'] = ['msg' => 'Comentário adicionado.', 'type' => 'success'];
    }
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

// Salvar observações (vendedor)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_obs_vendedor'])) {
    if ($role === 'vendedor' && $pedido['vendedor_id'] == $_SESSION['user_id']) {
        $obs = trim($_POST['observacoes'] ?? '');
        $data_fech = trim($_POST['data_fechamento'] ?? '');

        // Atualizar pedido
        $pdo->prepare("UPDATE pedidos SET observacoes=?, data_fechamento=? WHERE id=?")
            ->execute([$obs, $data_fech ?: null, $id]);

        // Enviar notificação para admin + expedicao
        $admin_expedicao = $pdo->query("SELECT id FROM usuarios WHERE role IN('admin','expedicao')")->fetchAll();
        $msg = "Vendedor {$_SESSION['user_nome']} editou pedido #{$pedido['numero_pedido']}";
        if ($data_fech) $msg .= " - data agora é " . date('d/m/Y', strtotime($data_fech));
        foreach ($admin_expedicao as $dest) {
            $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?, ?, ?)")
                ->execute([$dest['id'], $msg, $id]);
        }

        $_SESSION['toast'] = ['msg' => 'Observação salva com sucesso!', 'type' => 'success'];
    }
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

// Logs de alteração
$logs = $pdo->prepare("
    SELECT pl.*, u.nome AS usuario_nome
    FROM pedido_logs pl
    LEFT JOIN usuarios u ON pl.usuario_id = u.id
    WHERE pl.pedido_id = ?
    ORDER BY pl.created_at DESC
");
$logs->execute([$id]);
$logs = $logs->fetchAll(PDO::FETCH_ASSOC);

// Comentários
$comentarios = $pdo->prepare("
    SELECT pc.*, u.nome AS usuario_nome, u.role AS usuario_role
    FROM pedido_comentarios pc
    LEFT JOIN usuarios u ON pc.usuario_id = u.id
    WHERE pc.pedido_id = ?
    ORDER BY pc.created_at ASC
");
$comentarios->execute([$id]);
$comentarios = $comentarios->fetchAll(PDO::FETCH_ASSOC);

// Buscar se pedido está em algum mapa
$mapa_info = $pdo->prepare("
    SELECT m.id, m.numero_mapa, m.data_entrega, m.rota_id, m.motorista_id,
           rt.nome AS rota_nome, mt.nome AS motorista_nome, mt.placa
    FROM otif_mapas m
    LEFT JOIN rotas rt ON m.rota_id = rt.id
    LEFT JOIN motoristas mt ON m.motorista_id = mt.id
    WHERE m.id = (SELECT mapa_id FROM otif_mapa_pedidos WHERE numero_pedido = ? LIMIT 1)
    LIMIT 1
");
$mapa_info->execute([$pedido['numero_pedido']]);
$mapa = $mapa_info->fetch(PDO::FETCH_ASSOC);

[$stxt, $scls, $sico] = getStatusDisplay($pedido);
?>
<?php include 'includes/header.php'; ?>

<div class="max-w-3xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold text-[var(--primary)]">Pedido #<?= htmlspecialchars($pedido['numero_pedido']) ?></h1>
        <a href="<?= htmlspecialchars($return_url) ?>" class="text-gray-400 hover:text-white flex items-center gap-2 text-sm">
            <i class="fas fa-arrow-left"></i> Voltar
        </a>
    </div>

    <?php if ($role === 'admin'): ?>
        <div class="mb-6 flex justify-end">
            <form method="POST" onsubmit="return confirm('Excluir o pedido #<?= htmlspecialchars($pedido['numero_pedido']) ?> permanentemente?')">
                <input type="hidden" name="excluir_pedido" value="1">
                <button type="submit" class="bg-red-700 hover:bg-red-800 px-5 py-2.5 rounded-xl font-bold text-sm text-white transition">
                    <i class="fas fa-trash mr-2"></i>Excluir Pedido
                </button>
            </form>
        </div>
    <?php endif; ?>

    <!-- Card principal -->
    <div class="bg-gray-800 rounded-2xl p-8 shadow-2xl border border-gray-700 space-y-8 mb-6">
        <div class="flex justify-center">
            <span class="px-6 py-3 rounded-full text-lg font-bold <?= $scls ?>">
                <i class="fas <?= $sico ?> mr-2"></i><?= $stxt ?>
            </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="space-y-5">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Número do Pedido</p>
                    <p class="text-2xl font-semibold"><?= htmlspecialchars($pedido['numero_pedido']) ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Cliente</p>
                    <p class="text-xl"><?= htmlspecialchars($pedido['cliente_nome']) ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Vendedor</p>
                    <p class="text-xl"><?= htmlspecialchars($pedido['vendedor_nome']) ?>
                        <?php if ($pedido['vendedor_apelido']): ?>
                            <span class="text-gray-400 text-base">(<?= htmlspecialchars($pedido['vendedor_apelido']) ?>)</span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="space-y-5">
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Rota</p>
                    <p class="text-xl"><?= htmlspecialchars($pedido['rota_nome'] ?? '—') ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Data de Fechamento</p>
                    <p class="text-xl font-medium">
                        <?= $pedido['data_fechamento'] ? date('d/m/Y', strtotime($pedido['data_fechamento'])) : '<span class="text-red-400 text-base">Não definida</span>' ?>
                    </p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase tracking-wide mb-1">Data de Cadastro</p>
                    <p class="text-xl"><?= date('d/m/Y H:i', strtotime($pedido['data_cadastro'])) ?></p>
                </div>
            </div>
        </div>

        <div>
            <div class="flex justify-between items-center mb-2">
                <p class="text-gray-400 text-xs uppercase tracking-wide">Observações</p>
                <?php if (in_array($role, ['admin', 'expedicao'])): ?>
                    <button onclick="document.getElementById('modal-editar-obs-pedido').classList.remove('hidden')"
                            class="text-xs text-yellow-400 hover:text-yellow-300 transition">
                        <i class="fas fa-pen-to-square mr-1"></i>Editar
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($pedido['observacoes']): ?>
                <div class="bg-gray-900 p-5 rounded-xl border border-gray-700 text-gray-200">
                    <?= nl2br(htmlspecialchars($pedido['observacoes'])) ?>
                </div>
            <?php else: ?>
                <p class="text-gray-500 text-sm italic">Nenhuma observação.</p>
            <?php endif; ?>
        </div>

        <!-- Ações -->
        <div class="flex flex-wrap gap-3 pt-4 border-t border-gray-700">
            <?php if (in_array($role, ['admin', 'expedicao'])): ?>
                <a href="editar_pedido.php?id=<?= $id ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
                   class="flex-1 text-center btn-primary hover:opacity-90 transition py-3 rounded-xl font-bold">
                    <i class="fas fa-pen-to-square mr-2"></i>Editar
                </a>
            <?php endif; ?>
            <?php if ($role === 'vendedor' && $pedido['status'] === 'agendado_vendedor' && $pedido['vendedor_id'] == $_SESSION['user_id']): ?>
                <a href="editar_pedido.php?id=<?= $id ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
                   class="flex-1 text-center bg-yellow-600 hover:bg-yellow-500 transition py-3 rounded-xl font-bold">
                    <i class="fas fa-pen-to-square mr-2"></i>Editar Observação e Data
                </a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($return_url) ?>"
               class="flex-1 text-center bg-gray-700 hover:bg-gray-600 transition py-3 rounded-xl font-bold">
                <i class="fas fa-arrow-left mr-2"></i>Voltar
            </a>
        </div>
    </div>

    <!-- 📍 Localização no Mapa -->
    <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700 mb-6">
        <h2 class="text-lg font-bold mb-4"><i class="fas fa-map-location-dot mr-2 text-blue-400"></i>Localização no Mapa</h2>
        <?php if ($mapa): ?>
            <a href="mapas_vendedor.php?id=<?= $mapa['id'] ?>" class="block group hover:opacity-90 transition">
                <div class="bg-blue-900/20 border border-blue-700/40 rounded-xl p-5 group-hover:border-blue-500/60">
                    <div class="flex justify-between items-start mb-3">
                        <div>
                            <p class="text-sm text-gray-400 mb-1">Mapa Número</p>
                            <p class="text-2xl font-bold text-blue-400 group-hover:text-blue-300">#<?= htmlspecialchars($mapa['numero_mapa']) ?></p>
                        </div>
                        <span class="px-3 py-1 bg-blue-700/50 text-blue-300 text-xs font-bold rounded-lg">
                            <i class="fas fa-arrow-right mr-1"></i>Ver Detalhes
                        </span>
                    </div>
                    <div class="grid grid-cols-2 gap-4 pt-3 border-t border-blue-700/30">
                        <div>
                            <p class="text-xs text-gray-500 mb-1">Data de Entrega</p>
                            <p class="font-bold text-gray-300"><?= date('d/m/Y', strtotime($mapa['data_entrega'])) ?></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 mb-1">Motorista</p>
                            <p class="font-bold text-gray-300"><?= htmlspecialchars($mapa['motorista_nome']) ?> <span class="text-gray-500"><?= htmlspecialchars($mapa['placa']) ?></span></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 mb-1">Rota</p>
                            <p class="font-bold text-gray-300"><?= htmlspecialchars($mapa['rota_nome'] ?? '—') ?></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 mb-1">Status</p>
                            <p class="font-bold text-green-400">🚚 Em Entrega</p>
                        </div>
                    </div>
                </div>
            </a>
        <?php else: ?>
            <div class="bg-gray-900 rounded-xl p-5 border border-gray-700 text-center">
                <i class="fas fa-inbox text-3xl text-gray-600 mb-3"></i>
                <p class="text-gray-400">Ainda não foi incluído em um mapa</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Comentários -->
    <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700 mb-6">
        <h2 class="text-lg font-bold mb-5"><i class="fas fa-comments mr-2 text-[var(--primary)]"></i>Comentários</h2>

        <?php if (empty($comentarios)): ?>
            <p class="text-gray-500 text-sm text-center py-4">Nenhum comentário ainda.</p>
        <?php else: ?>
            <div class="space-y-4 mb-6">
                <?php foreach ($comentarios as $c):
                    $is_me = $c['usuario_id'] == $_SESSION['user_id'];
                    $role_colors = ['admin' => 'text-orange-400', 'expedicao' => 'text-blue-400', 'vendedor' => 'text-green-400'];
                    $role_color = $role_colors[$c['usuario_role']] ?? 'text-gray-400';
                ?>
                    <div class="flex gap-3 <?= $is_me ? 'flex-row-reverse' : '' ?>">
                        <div class="w-8 h-8 rounded-full bg-gray-700 flex items-center justify-center shrink-0 text-sm font-bold <?= $role_color ?>">
                            <?= strtoupper(substr($c['usuario_nome'], 0, 1)) ?>
                        </div>
                        <div class="max-w-sm <?= $is_me ? 'items-end' : '' ?> flex flex-col gap-1">
                            <div class="bg-gray-700 rounded-2xl <?= $is_me ? 'rounded-tr-none' : 'rounded-tl-none' ?> px-4 py-3">
                                <p class="text-xs <?= $role_color ?> font-medium mb-1"><?= htmlspecialchars($c['usuario_nome']) ?></p>
                                <p class="text-sm text-gray-200"><?= nl2br(htmlspecialchars($c['texto'])) ?></p>
                            </div>
                            <span class="text-xs text-gray-500"><?= date('d/m H:i', strtotime($c['created_at'])) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Form comentário -->
        <form method="POST" class="flex gap-3">
            <input type="text" name="comentario" placeholder="Escreva um comentário..."
                   class="flex-1 px-4 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-5 py-2.5 rounded-xl font-bold text-sm hover:opacity-90 transition">
                <i class="fas fa-paper-plane"></i>
            </button>
        </form>
    </div>

    <!-- Log de alterações -->
    <?php if (!empty($logs)): ?>
        <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700">
            <h2 class="text-lg font-bold mb-4"><i class="fas fa-clock-rotate-left mr-2 text-[var(--primary)]"></i>Histórico de Alterações</h2>
            <div class="space-y-3">
                <?php foreach ($logs as $log): ?>
                    <div class="flex items-start gap-3 text-sm">
                        <div class="w-2 h-2 rounded-full bg-[var(--primary)] mt-2 shrink-0"></div>
                        <div>
                            <span class="text-gray-300"><?= htmlspecialchars($log['descricao']) ?></span>
                            <span class="text-gray-500 ml-2 text-xs">
                                — <?= htmlspecialchars($log['usuario_nome']) ?> · <?= date('d/m/Y H:i', strtotime($log['created_at'])) ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Editar Observação (Expedição) -->
<div id="modal-editar-obs-pedido" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="glass-card rounded-2xl max-w-2xl w-full p-6">
        <h2 class="text-lg font-bold text-gray-200 mb-4">
            <i class="fas fa-sticky-note text-yellow-400 mr-2"></i>Editar Observação
        </h2>
        <form method="POST">
            <input type="hidden" name="salvar_obs_exp" value="1">
            
            <textarea name="observacoes" rows="6"
                      placeholder="Adicione uma observação..."
                      class="w-full p-3 bg-gray-900 border border-gray-600 rounded-xl text-sm focus:border-yellow-400 focus:outline-none text-white"
            ><?= htmlspecialchars($pedido['observacoes'] ?? '') ?></textarea>
            
            <div class="flex gap-3 mt-4">
                <button type="submit" class="flex-1 btn-primary py-2 rounded-lg font-bold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i>Salvar
                </button>
                <button type="button" 
                        onclick="document.getElementById('modal-editar-obs-pedido').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 py-2 rounded-lg font-bold transition">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
