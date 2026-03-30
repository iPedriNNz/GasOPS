<?php
require_once '../includes/config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php'); exit;
}

// Excluir
if (isset($_GET['excluir']) && is_numeric($_GET['excluir'])) {
    $pdo->prepare("UPDATE motoristas SET ativo=0 WHERE id=?")->execute([(int)$_GET['excluir']]);
    $_SESSION['toast'] = ['msg'=>'Motorista desativado.','type'=>'info'];
    header('Location: motoristas.php'); exit;
}

// Reativar
if (isset($_GET['ativar']) && is_numeric($_GET['ativar'])) {
    $pdo->prepare("UPDATE motoristas SET ativo=1 WHERE id=?")->execute([(int)$_GET['ativar']]);
    $_SESSION['toast'] = ['msg'=>'Motorista reativado.','type'=>'success'];
    header('Location: motoristas.php'); exit;
}

// Salvar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome      = trim($_POST['nome']      ?? '');
    $placa     = strtoupper(trim($_POST['placa'] ?? ''));
    $peso_max  = (float)str_replace(',', '.', $_POST['peso_max_kg'] ?? 0);
    $id_edit   = (int)($_POST['id_edit'] ?? 0);
    $erro = '';
    if (!$nome || !$placa) $erro = 'Nome e placa são obrigatórios.';
    if (!$erro) {
        if ($id_edit > 0) {
            $pdo->prepare("UPDATE motoristas SET nome=?,placa=?,peso_max_kg=? WHERE id=?")
                ->execute([$nome,$placa,$peso_max,$id_edit]);
            $_SESSION['toast'] = ['msg'=>'Motorista atualizado.','type'=>'success'];
        } else {
            $pdo->prepare("INSERT INTO motoristas (nome,placa,peso_max_kg) VALUES (?,?,?)")
                ->execute([$nome,$placa,$peso_max]);
            $_SESSION['toast'] = ['msg'=>'Motorista cadastrado.','type'=>'success'];
        }
        header('Location: motoristas.php'); exit;
    }
}

$editando = null;
if (isset($_GET['editar']) && is_numeric($_GET['editar'])) {
    $st = $pdo->prepare("SELECT * FROM motoristas WHERE id=?");
    $st->execute([(int)$_GET['editar']]);
    $editando = $st->fetch();
}

$motoristas = $pdo->query("SELECT * FROM motoristas ORDER BY ativo DESC, nome ASC")->fetchAll();
include '../includes/header.php';
?>

<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-[var(--primary)] flex items-center gap-2">
        <i class="fas fa-truck"></i> Motoristas
    </h1>
    <?php if (!$editando): ?>
    <button onclick="document.getElementById('form-motor').classList.toggle('hidden')"
            class="btn-primary px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2">
        <i class="fas fa-plus"></i> Novo Motorista
    </button>
    <?php endif; ?>
</div>

<!-- Formulário -->
<div id="form-motor" class="<?= $editando ? '' : 'hidden' ?> bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-6">
    <h2 class="font-bold text-gray-200 mb-4"><?= $editando ? 'Editar Motorista' : 'Novo Motorista' ?></h2>
    <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <input type="hidden" name="id_edit" value="<?= $editando['id'] ?? 0 ?>">
        <div>
            <label class="block text-sm text-gray-400 mb-1">Nome *</label>
            <input type="text" name="nome" required value="<?= htmlspecialchars($editando['nome'] ?? '') ?>"
                   class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block text-sm text-gray-400 mb-1">Placa *</label>
            <input type="text" name="placa" required maxlength="10" placeholder="ABC-1234"
                   value="<?= htmlspecialchars($editando['placa'] ?? '') ?>"
                   style="text-transform:uppercase"
                   class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block text-sm text-gray-400 mb-1">Peso máx. (kg)</label>
            <input type="number" name="peso_max_kg" step="0.01" min="0"
                   value="<?= $editando['peso_max_kg'] ?? '' ?>"
                   placeholder="Ex: 3500"
                   class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div class="sm:col-span-3 flex gap-3">
            <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-bold">
                <i class="fas fa-check mr-1"></i><?= $editando ? 'Salvar' : 'Cadastrar' ?>
            </button>
            <a href="motoristas.php" class="bg-gray-700 hover:bg-gray-600 px-5 py-2 rounded-xl text-sm font-bold transition">Cancelar</a>
        </div>
    </form>
</div>

<!-- Lista -->
<?php if (empty($motoristas)): ?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-12 text-center text-gray-500">
    <i class="fas fa-truck text-4xl mb-3 block"></i>Nenhum motorista cadastrado.
</div>
<?php else: ?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden">
    <table class="w-full text-sm">
        <thead><tr class="text-xs text-gray-500 uppercase border-b border-gray-700">
            <th class="px-4 py-3 text-left">Nome</th>
            <th class="px-4 py-3 text-left">Placa</th>
            <th class="px-4 py-3 text-right">Peso Máx.</th>
            <th class="px-4 py-3 text-center">Status</th>
            <th class="px-4 py-3 text-center">Ações</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-700/50">
        <?php foreach ($motoristas as $m): ?>
        <tr class="hover:bg-gray-700/30 <?= !$m['ativo'] ? 'opacity-50' : '' ?>">
            <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($m['nome']) ?></td>
            <td class="px-4 py-3 font-mono text-gray-300"><?= htmlspecialchars($m['placa']) ?></td>
            <td class="px-4 py-3 text-right text-gray-300"><?= $m['peso_max_kg'] > 0 ? number_format($m['peso_max_kg'],0,',','.') . ' kg' : '—' ?></td>
            <td class="px-4 py-3 text-center">
                <span class="px-2 py-0.5 rounded-full text-xs font-bold <?= $m['ativo'] ? 'bg-green-900/50 text-green-400' : 'bg-gray-700 text-gray-500' ?>">
                    <?= $m['ativo'] ? 'Ativo' : 'Inativo' ?>
                </span>
            </td>
            <td class="px-4 py-3 text-center flex justify-center gap-2">
                <a href="?editar=<?= $m['id'] ?>" class="text-[var(--primary)] hover:text-orange-400 text-sm"><i class="fas fa-pen-to-square"></i></a>
                <?php if ($m['ativo']): ?>
                <a href="?excluir=<?= $m['id'] ?>" onclick="return confirm('Desativar motorista?')"
                   class="text-red-400 hover:text-red-300 text-sm"><i class="fas fa-ban"></i></a>
                <?php else: ?>
                <a href="?ativar=<?= $m['id'] ?>" class="text-green-400 hover:text-green-300 text-sm"><i class="fas fa-check"></i></a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
