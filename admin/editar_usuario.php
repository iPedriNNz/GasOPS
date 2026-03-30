<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php'); exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("Usuário inválido.");

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) die("Usuário não encontrado.");

$erro = '';

// ── Salvar dados ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar'])) {
    $nome     = trim($_POST['nome']    ?? $user['nome']);
    $apelido  = trim($_POST['apelido'] ?? '');
    $email    = trim($_POST['email']   ?? $user['email']);
    $role     = $_POST['role']         ?? $user['role'];
    $aprovado = isset($_POST['aprovado']) ? 1 : 0;

    $pdo->prepare("UPDATE usuarios SET nome=?, apelido=?, email=?, role=?, aprovado=? WHERE id=?")
        ->execute([$nome, $apelido, $email, $role, $aprovado, $id]);
    $_SESSION['toast'] = ['msg' => 'Usuário atualizado!', 'type' => 'success'];
    header('Location: usuarios.php'); exit;
}

// ── Resetar senha (seta 123mudar) ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resetar_senha'])) {
    $senha_padrao = '123mudar';
    $hash = password_hash($senha_padrao, PASSWORD_BCRYPT);
    $pdo->prepare("UPDATE usuarios SET senha = ?, reset_token = NULL, reset_expiry = NULL WHERE id = ?")
        ->execute([$hash, $id]);
    $_SESSION['toast'] = ['msg' => "Senha de {$user['nome']} resetada para: {$senha_padrao}", 'type' => 'info'];
    header('Location: editar_usuario.php?id=' . $id); exit;
}
?>
<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>

<div class="max-w-lg mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold text-[var(--primary)]">Editar Usuário</h1>
        <a href="usuarios.php" class="text-gray-400 hover:text-white text-sm flex items-center gap-2">
            <i class="fas fa-arrow-left"></i> Voltar
        </a>
    </div>

    <?php if ($erro): ?>
        <div class="bg-red-900/40 border border-red-600 p-4 rounded-xl mb-6 text-sm flex gap-3 items-center">
            <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
        </div>
    <?php endif; ?>

    <!-- Dados do usuário -->
    <form method="POST" class="bg-gray-800 p-8 rounded-2xl border border-gray-700 space-y-5 mb-6">
        <h2 class="text-lg font-bold mb-2"><i class="fas fa-user mr-2 text-[var(--primary)]"></i>Dados</h2>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Nome</label>
            <input type="text" name="nome" value="<?= htmlspecialchars($user['nome']) ?>" required
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Apelido</label>
            <input type="text" name="apelido" value="<?= htmlspecialchars($user['apelido'] ?? '') ?>"
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Email</label>
            <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Role</label>
            <select name="role" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                <option value="vendedor"  <?= $user['role'] === 'vendedor'  ? 'selected' : '' ?>>Vendedor</option>
                <option value="expedicao" <?= $user['role'] === 'expedicao' ? 'selected' : '' ?>>Expedição</option>
                <option value="admin"     <?= $user['role'] === 'admin'     ? 'selected' : '' ?>>Admin</option>
                <option value="gestor"     <?= $user['role'] === 'gestor'     ? 'selected' : '' ?>>Gestor</option>
            </select>
        </div>
        <label class="flex items-center gap-3 cursor-pointer">
            <input type="checkbox" name="aprovado" <?= $user['aprovado'] ? 'checked' : '' ?> class="w-5 h-5 rounded accent-orange-500">
            <span class="text-gray-300 text-sm">Conta aprovada</span>
        </label>
        <button type="submit" name="salvar" class="w-full btn-primary py-3 rounded-xl font-bold text-lg hover:opacity-90 transition">
            <i class="fas fa-floppy-disk mr-2"></i>Salvar
        </button>
    </form>

    <!-- Reset de senha -->
    <div class="bg-gray-800 p-6 rounded-2xl border border-red-900/50">
        <h2 class="text-lg font-bold mb-2 text-red-400"><i class="fas fa-rotate-left mr-2"></i>Resetar Senha</h2>
        <p class="text-gray-400 text-sm mb-4">
            Define a senha de <strong class="text-white"><?= htmlspecialchars($user['nome']) ?></strong> para
            <code class="bg-gray-700 px-2 py-0.5 rounded text-orange-400 font-mono">123mudar</code>.
            O usuário deverá alterá-la no próximo acesso.
        </p>
        <form method="POST" onsubmit="return confirm('Resetar a senha de <?= htmlspecialchars($user['nome']) ?> para 123mudar?')">
            <button type="submit" name="resetar_senha"
                    class="w-full bg-red-700 hover:bg-red-600 text-white py-3 rounded-xl font-bold transition">
                <i class="fas fa-rotate-left mr-2"></i>Resetar para 123mudar
            </button>
        </form>
    </div>
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
