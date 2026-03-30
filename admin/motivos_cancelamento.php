<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php'); exit;
}

// Adicionar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adicionar'])) {
    $nome = trim($_POST['nome'] ?? '');
    if ($nome) {
        $pdo->prepare("INSERT INTO motivos_cancelamento (nome) VALUES (?)")->execute([$nome]);
        $_SESSION['toast'] = ['msg' => 'Motivo adicionado!', 'type' => 'success'];
    }
    header('Location: motivos_cancelamento.php'); exit;
}
// Ativar/Desativar
if (isset($_GET['toggle'])) {
    $pdo->prepare("UPDATE motivos_cancelamento SET ativo = NOT ativo WHERE id = ?")->execute([(int)$_GET['toggle']]);
    header('Location: motivos_cancelamento.php'); exit;
}
// Editar (inline via POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_id'])) {
    $nome = trim($_POST['nome_edit'] ?? '');
    if ($nome) {
        $pdo->prepare("UPDATE motivos_cancelamento SET nome = ? WHERE id = ?")->execute([$nome, (int)$_POST['editar_id']]);
        $_SESSION['toast'] = ['msg' => 'Motivo atualizado!', 'type' => 'success'];
    }
    header('Location: motivos_cancelamento.php'); exit;
}
// Excluir
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['excluir_id'])) {
    $mid = (int)$_POST['excluir_id'];
    // Verifica uso antes de excluir
    $uso_stmt = $pdo->prepare("SELECT COUNT(*) FROM cancelamentos WHERE motivo_id=?");
    $uso_stmt->execute([$mid]);
    $uso = (int)$uso_stmt->fetchColumn();
    if ($uso > 0) {
        $_SESSION['toast'] = ['msg' => "Não é possível excluir: motivo usado em $uso cancelamento(s). Desative-o.", 'type' => 'error'];
    } else {
        $pdo->prepare("DELETE FROM motivos_cancelamento WHERE id=?")->execute([$mid]);
        audit($pdo, 'motivo_excluido', 'motivos_cancelamento', $mid, 'Excluído pelo admin');
        $_SESSION['toast'] = ['msg' => 'Motivo excluído.', 'type' => 'info'];
    }
    header('Location: motivos_cancelamento.php'); exit;
}

$busca   = trim($_GET['busca'] ?? '');
$where   = $busca ? "WHERE nome LIKE ?" : "";
$params  = $busca ? ["%$busca%"] : [];
$stmt    = $pdo->prepare("SELECT * FROM motivos_cancelamento $where ORDER BY ativo DESC, nome ASC");
$stmt->execute($params);
$motivos = $stmt->fetchAll();
?>
<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold text-[var(--primary)]">Motivos de Cancelamento</h1>
        <a href="index.php" class="text-gray-400 hover:text-white text-sm flex items-center gap-2">
            <i class="fas fa-arrow-left"></i> Painel Admin
        </a>
    </div>

    <!-- Adicionar -->
    <form method="POST" class="bg-gray-800 p-6 rounded-2xl border border-gray-700 mb-6 flex gap-3">
        <input type="text" name="nome" placeholder="Nome do motivo (ex: Cliente não quer mais)" required
               class="flex-1 p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm">
        <button type="submit" name="adicionar"
                class="btn-primary px-5 py-3 rounded-xl font-bold text-sm hover:opacity-90 transition whitespace-nowrap">
            <i class="fas fa-plus mr-1"></i> Adicionar
        </button>
    </form>

    <!-- Busca -->
    <form method="GET" class="mb-4 relative">
        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
        <input type="text" name="busca" value="<?= htmlspecialchars($busca) ?>" placeholder="Pesquisar motivos..."
               class="w-full pl-9 pr-4 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
    </form>

    <!-- Lista -->
    <?php if (empty($motivos)): ?>
        <div class="bg-gray-800 p-12 rounded-2xl text-center border border-gray-700">
            <i class="fas fa-list text-4xl text-gray-600 mb-3"></i>
            <p class="text-gray-400">Nenhum motivo encontrado.</p>
        </div>
    <?php else: ?>
        <div class="bg-gray-800 rounded-2xl border border-gray-700 divide-y divide-gray-700" x-data="{ editando: null }">
            <?php foreach ($motivos as $m): ?>
                <div class="p-4 flex items-center gap-3">
                    <!-- Modo visualização -->
                    <div x-show="editando !== <?= $m['id'] ?>" class="flex-1 flex items-center gap-3">
                        <span class="<?= $m['ativo'] ? 'text-white' : 'text-gray-500 line-through' ?> text-sm font-medium flex-1">
                            <?= htmlspecialchars($m['nome']) ?>
                        </span>
                        <?php
                        // Contar quantos cancelamentos usam esse motivo
                        $uso = $pdo->prepare("SELECT COUNT(*) FROM cancelamentos WHERE motivo_id = ?");
                        $uso->execute([$m['id']]);
                        $cnt = (int)$uso->fetchColumn();
                        ?>
                        <?php if ($cnt > 0): ?>
                            <span class="text-xs text-gray-500 bg-gray-700 px-2 py-0.5 rounded-full"><?= $cnt ?> uso<?= $cnt > 1 ? 's' : '' ?></span>
                        <?php endif; ?>
                        <button @click="editando = <?= $m['id'] ?>" class="text-blue-400 hover:text-blue-300 text-sm p-1" title="Editar">
                            <i class="fas fa-pen"></i>
                        </button>
                        <a href="?toggle=<?= $m['id'] ?>"
                           class="text-sm p-1 <?= $m['ativo'] ? 'text-yellow-400 hover:text-yellow-300' : 'text-green-400 hover:text-green-300' ?>"
                           title="<?= $m['ativo'] ? 'Desativar' : 'Ativar' ?>">
                            <i class="fas <?= $m['ativo'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
                        </a>
                        <?php if ($cnt === 0): ?>
                        <form method="POST" class="inline" onsubmit="return confirm('Excluir o motivo \'<?= htmlspecialchars(addslashes($m['nome'])) ?>\'? Esta ação não pode ser desfeita.')">
                            <input type="hidden" name="excluir_id" value="<?= $m['id'] ?>">
                            <button type="submit" class="text-red-500 hover:text-red-400 text-sm p-1" title="Excluir">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                        <?php else: ?>
                        <span class="text-gray-700 text-sm p-1" title="Não é possível excluir: motivo em uso">
                            <i class="fas fa-trash"></i>
                        </span>
                        <?php endif; ?>
                    </div>
                    <!-- Modo edição inline -->
                    <form method="POST" x-show="editando === <?= $m['id'] ?>" class="flex-1 flex gap-2" x-cloak>
                        <input type="hidden" name="editar_id" value="<?= $m['id'] ?>">
                        <input type="text" name="nome_edit" value="<?= htmlspecialchars($m['nome']) ?>"
                               class="flex-1 p-2 bg-gray-700 rounded-lg border border-orange-500 text-sm focus:outline-none">
                        <button type="submit" class="text-green-400 hover:text-green-300 px-3 text-sm font-bold">
                            <i class="fas fa-check"></i>
                        </button>
                        <button type="button" @click="editando = null" class="text-gray-400 hover:text-white px-2 text-sm">
                            <i class="fas fa-xmark"></i>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="text-gray-500 text-xs mt-2 text-center">
            Motivos desativados não aparecem para vendedores, mas histórico é preservado.
        </p>
    <?php endif; ?>
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
