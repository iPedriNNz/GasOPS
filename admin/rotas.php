<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { header('Location: ../index.php'); exit; }

$sucesso = $erro = '';

// Adicionar
if (isset($_POST['adicionar'])) {
    $nome = trim($_POST['nome'] ?? '');
    if ($nome) {
        $pdo->prepare("INSERT INTO rotas (nome) VALUES (?)")->execute([$nome]);
        $_SESSION['toast'] = ['msg' => 'Rota adicionada!', 'type' => 'success'];
        header('Location: rotas.php'); exit;
    } else { $erro = "Nome da rota é obrigatório."; }
}

// Editar nome
if (isset($_POST['editar'])) {
    $id   = (int)$_POST['id'];
    $nome = trim($_POST['nome'] ?? '');
    if ($id && $nome) {
        $pdo->prepare("UPDATE rotas SET nome = ? WHERE id = ?")->execute([$nome, $id]);
        $_SESSION['toast'] = ['msg' => 'Rota atualizada!', 'type' => 'success'];
        header('Location: rotas.php'); exit;
    } else { $erro = "Nome inválido."; }
}

// Excluir
if (isset($_GET['excluir'])) {
    $id = (int)$_GET['excluir'];
    // Verifica se há pedidos vinculados
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE rota_id = ?");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) {
        $erro = "Não é possível excluir: há pedidos vinculados a esta rota.";
    } else {
        $pdo->prepare("DELETE FROM rotas WHERE id = ?")->execute([$id]);
        $_SESSION['toast'] = ['msg' => 'Rota excluída!', 'type' => 'info'];
        header('Location: rotas.php'); exit;
    }
}

$rotas = $pdo->query("
    SELECT r.*, COUNT(p.id) AS total_pedidos
    FROM rotas r
    LEFT JOIN pedidos p ON p.rota_id = r.id
    GROUP BY r.id ORDER BY r.nome
")->fetchAll(PDO::FETCH_ASSOC);
?>
<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>

<h1 class="text-3xl font-bold mb-6 text-[var(--primary)]">Gerenciar Rotas</h1>

<?php if ($erro): ?>
    <div class="bg-red-900/50 border border-red-500 p-4 rounded-xl mb-6 flex gap-3 items-center text-sm">
        <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
    </div>
<?php endif; ?>

<!-- Adicionar rota -->
<form method="POST" class="bg-gray-800 p-6 rounded-2xl mb-8 border border-gray-700 flex gap-4 items-end">
    <div class="flex-1">
        <label class="block mb-2 text-gray-300 text-sm font-medium">Nome da Nova Rota</label>
        <input type="text" name="nome" required placeholder="Ex: Rota Sul"
               class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
    </div>
    <button type="submit" name="adicionar" class="btn-primary px-6 py-3 rounded-xl font-bold hover:opacity-90">
        <i class="fas fa-plus mr-2"></i>Adicionar
    </button>
</form>

<!-- Lista de rotas com edição inline -->
<div class="bg-gray-800 rounded-2xl border border-gray-700 overflow-hidden">
    <?php if (empty($rotas)): ?>
        <div class="p-10 text-center text-gray-400">
            <i class="fas fa-route text-4xl mb-3 text-gray-600"></i>
            <p>Nenhuma rota cadastrada ainda.</p>
        </div>
    <?php else: ?>
        <div class="divide-y divide-gray-700">
            <?php foreach ($rotas as $r): ?>
                <div class="flex items-center justify-between px-6 py-4 hover:bg-gray-700/30 transition" x-data="{ editing: false }">
                    <!-- Modo visualização -->
                    <div x-show="!editing" class="flex items-center gap-4 flex-1 min-w-0">
                        <i class="fas fa-route text-[var(--primary)]"></i>
                        <div>
                            <p class="font-medium"><?= htmlspecialchars($r['nome']) ?></p>
                            <p class="text-gray-500 text-xs"><?= $r['total_pedidos'] ?> pedido(s) vinculado(s)</p>
                        </div>
                    </div>
                    <!-- Modo edição -->
                    <form x-show="editing" method="POST" class="flex items-center gap-3 flex-1">
                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                        <input type="text" name="nome" value="<?= htmlspecialchars($r['nome']) ?>"
                               class="flex-1 p-2 bg-gray-700 rounded-lg border border-[var(--primary)] focus:outline-none text-sm">
                        <button type="submit" name="editar" class="btn-primary px-4 py-2 rounded-lg text-sm font-bold hover:opacity-90">Salvar</button>
                        <button type="button" @click="editing = false" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded-lg text-sm transition">Cancelar</button>
                    </form>
                    <!-- Ações -->
                    <div x-show="!editing" class="flex gap-3 ml-4">
                        <button @click="editing = true" class="text-blue-400 hover:text-blue-300 text-sm">
                            <i class="fas fa-pen"></i>
                        </button>
                        <a href="?excluir=<?= $r['id'] ?>"
                           onclick="return confirm('Excluir a rota <?= htmlspecialchars($r['nome']) ?>?')"
                           class="text-red-400 hover:text-red-300 text-sm">
                            <i class="fas fa-trash"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
