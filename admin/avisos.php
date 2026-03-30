<?php
require_once '../includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'gestor'])) {
    header('Location: ../index.php'); exit;
}

// Block POST for gestor (read-only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: avisos.php'); exit;
}
if ((isset($_GET['excluir']) || isset($_GET['editar'])) && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: avisos.php'); exit;
}

$erro = ''; $sucesso = '';

// ── Excluir ──────────────────────────────────────────────────
if (isset($_GET['excluir']) && is_numeric($_GET['excluir'])) {
    $pdo->prepare("DELETE FROM avisos WHERE id=?")->execute([(int)$_GET['excluir']]);
    $_SESSION['toast'] = ['msg'=>'Aviso excluído.','type'=>'info'];
    header('Location: avisos.php'); exit;
}

// ── Salvar (criar ou editar) ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo     = trim($_POST['titulo']     ?? '');
    $mensagem   = trim($_POST['mensagem']   ?? '');
    $prioridade = $_POST['prioridade']      ?? 'info';
    $data_ini   = $_POST['data_inicio']     ?? '';
    $data_fim   = $_POST['data_fim']        ?? '';
    $ativo      = isset($_POST['ativo'])    ? 1 : 0;
    $id_edit    = (int)($_POST['id_edit']   ?? 0);

    if (!$titulo || !$mensagem || !$data_ini || !$data_fim) {
        $erro = 'Preencha todos os campos obrigatórios.';
    } elseif ($data_fim < $data_ini) {
        $erro = 'A data de fim não pode ser anterior à data de início.';
    } else {
        if ($id_edit > 0) {
            $pdo->prepare("UPDATE avisos SET titulo=?,mensagem=?,prioridade=?,data_inicio=?,data_fim=?,ativo=? WHERE id=?")
                ->execute([$titulo,$mensagem,$prioridade,$data_ini,$data_fim,$ativo,$id_edit]);
            $_SESSION['toast'] = ['msg'=>'Aviso atualizado.','type'=>'success'];
        } else {
            $pdo->prepare("INSERT INTO avisos (titulo,mensagem,prioridade,data_inicio,data_fim,ativo,criado_por) VALUES (?,?,?,?,?,?,?)")
                ->execute([$titulo,$mensagem,$prioridade,$data_ini,$data_fim,$ativo,$_SESSION['user_id']]);
            $_SESSION['toast'] = ['msg'=>'Aviso criado.','type'=>'success'];
        }
        header('Location: avisos.php'); exit;
    }
}

// ── Editar: pré-carregar ──────────────────────────────────────
$editando = null;
if (isset($_GET['editar']) && is_numeric($_GET['editar'])) {
    $editando = $pdo->prepare("SELECT * FROM avisos WHERE id=?")->execute([(int)$_GET['editar']]);
    $editando = $pdo->prepare("SELECT * FROM avisos WHERE id=?");
    $editando->execute([(int)$_GET['editar']]);
    $editando = $editando->fetch();
}

$avisos = $pdo->query("SELECT a.*, u.nome AS autor FROM avisos a LEFT JOIN usuarios u ON a.criado_por=u.id ORDER BY a.created_at DESC")->fetchAll();

include '../includes/header.php';
?>

<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-[var(--primary)] flex items-center gap-2">
        <i class="fas fa-bullhorn"></i> Avisos do Sistema
    </h1>
    <?php if (!$editando): ?>
    <button onclick="document.getElementById('form-aviso').classList.toggle('hidden')"
            class="btn-primary px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2">
        <i class="fas fa-plus"></i> Novo Aviso
    </button>
    <?php endif; ?>
</div>

<?php if ($erro): ?>
<div class="bg-red-900/50 border border-red-700 text-red-300 px-4 py-3 rounded-xl mb-4 text-sm">
    <i class="fas fa-circle-exclamation mr-2"></i><?= htmlspecialchars($erro) ?>
</div>
<?php endif; ?>

<!-- Formulário criar/editar -->
<div id="form-aviso" class="<?= $editando ? '' : 'hidden' ?> bg-gray-800 border border-gray-700 rounded-2xl p-6 mb-6">
    <h2 class="font-bold text-gray-200 mb-4">
        <?= $editando ? 'Editar Aviso' : 'Novo Aviso' ?>
    </h2>
    <form method="POST" class="space-y-4">
        <input type="hidden" name="id_edit" value="<?= $editando['id'] ?? 0 ?>">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2">
                <label class="block text-sm text-gray-400 mb-1">Título *</label>
                <input type="text" name="titulo" required maxlength="120"
                       value="<?= htmlspecialchars($editando['titulo'] ?? '') ?>"
                       class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm text-gray-400 mb-1">Mensagem *</label>
                <textarea name="mensagem" required rows="3"
                          class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"><?= htmlspecialchars($editando['mensagem'] ?? '') ?></textarea>
            </div>
            <div>
                <label class="block text-sm text-gray-400 mb-1">Prioridade</label>
                <select name="prioridade" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                    <?php foreach (['info'=>'ℹ️ Informativo','alerta'=>'⚠️ Alerta','urgente'=>'🚨 Urgente'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= ($editando['prioridade']??'info')===$v?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm text-gray-400 mb-1">Vigência *</label>
                <div class="flex gap-2 items-center">
                    <input type="date" name="data_inicio" required value="<?= $editando['data_inicio'] ?? date('Y-m-d') ?>"
                           class="flex-1 px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                    <span class="text-gray-500 text-sm">até</span>
                    <input type="date" name="data_fim" required value="<?= $editando['data_fim'] ?? date('Y-m-d', strtotime('+7 days')) ?>"
                           class="flex-1 px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                </div>
            </div>
            <div class="flex items-center gap-3">
                <input type="checkbox" name="ativo" id="ck_ativo" <?= ($editando['ativo'] ?? 1) ? 'checked' : '' ?>
                       class="w-4 h-4 rounded accent-orange-500">
                <label for="ck_ativo" class="text-sm text-gray-300">Aviso ativo</label>
            </div>
        </div>
        <div class="flex gap-3 pt-2">
            <button type="submit" class="btn-primary px-5 py-2 rounded-xl text-sm font-bold">
                <i class="fas fa-check mr-1"></i><?= $editando ? 'Salvar' : 'Criar Aviso' ?>
            </button>
            <a href="avisos.php" class="bg-gray-700 hover:bg-gray-600 px-5 py-2 rounded-xl text-sm font-bold transition">Cancelar</a>
        </div>
    </form>
</div>

<!-- Lista de avisos -->
<?php if (empty($avisos)): ?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-12 text-center text-gray-500">
    <i class="fas fa-bullhorn text-4xl mb-3 block"></i>Nenhum aviso cadastrado.
</div>
<?php else: ?>
<div class="space-y-3">
<?php
$prio_cfg = [
    'info'    => ['ℹ️', 'border-blue-700',   'text-blue-300',   'bg-blue-900/30'],
    'alerta'  => ['⚠️', 'border-yellow-700', 'text-yellow-300', 'bg-yellow-900/30'],
    'urgente' => ['🚨', 'border-red-700',    'text-red-300',    'bg-red-900/30'],
];
$hoje = date('Y-m-d');
foreach ($avisos as $av):
    [$emoji, $border, $text, $bg] = $prio_cfg[$av['prioridade']] ?? $prio_cfg['info'];
    $vigente = $av['ativo'] && $av['data_inicio'] <= $hoje && $av['data_fim'] >= $hoje;
?>
<div class="bg-gray-800 border <?= $border ?> rounded-2xl p-4 flex flex-wrap justify-between gap-3 <?= !$vigente?'opacity-50':'' ?>">
    <div class="flex-1 min-w-0">
        <div class="flex items-center gap-2 mb-1">
            <span><?= $emoji ?></span>
            <span class="font-bold <?= $text ?>"><?= htmlspecialchars($av['titulo']) ?></span>
            <?php if (!$vigente): ?>
                <span class="text-xs bg-gray-700 text-gray-500 px-2 py-0.5 rounded-full">Inativo/Expirado</span>
            <?php endif; ?>
        </div>
        <p class="text-gray-300 text-sm leading-snug"><?= nl2br(htmlspecialchars($av['mensagem'])) ?></p>
        <p class="text-gray-600 text-xs mt-1.5">
            <?= date('d/m/Y', strtotime($av['data_inicio'])) ?> → <?= date('d/m/Y', strtotime($av['data_fim'])) ?>
            · Por <?= htmlspecialchars($av['autor'] ?? '—') ?>
        </p>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <a href="?editar=<?= $av['id'] ?>"
           class="text-[var(--primary)] hover:text-orange-400 text-sm px-3 py-1.5 rounded-lg bg-gray-700 hover:bg-gray-600 transition">
            <i class="fas fa-pen-to-square"></i>
        </a>
        <a href="?excluir=<?= $av['id'] ?>" onclick="return confirm('Excluir este aviso?')"
           class="text-red-400 hover:text-red-300 text-sm px-3 py-1.5 rounded-lg bg-gray-700 hover:bg-gray-600 transition">
            <i class="fas fa-trash"></i>
        </a>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
