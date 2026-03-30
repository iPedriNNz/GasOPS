<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { header('Location: ../index.php'); exit; }

$sucesso = $erro = '';

if (isset($_POST['criar_usuario'])) {
    $nome    = trim($_POST['nome'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $senha   = $_POST['senha'] ?? '';
    $role    = $_POST['role'] ?? 'vendedor';
    $apelido = trim($_POST['apelido'] ?? '');
    if ($nome && $email && $senha) {
        $hash = password_hash($senha, PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO usuarios (nome, apelido, email, senha, role, aprovado) VALUES (?,?,?,?,?,1)")
            ->execute([$nome, $apelido, $email, $hash, $role]);
        $_SESSION['toast'] = ['msg' => 'Usuário criado e aprovado!', 'type' => 'success'];
        header('Location: usuarios.php'); exit;
    } else { $erro = "Preencha nome, email e senha."; }
}
if (isset($_GET['aprovar'])) {
    $pdo->prepare("UPDATE usuarios SET aprovado = 1 WHERE id = ?")->execute([(int)$_GET['aprovar']]);
    $_SESSION['toast'] = ['msg' => 'Usuário aprovado!', 'type' => 'success'];
    header('Location: usuarios.php'); exit;
}
if (isset($_GET['excluir'])) {
    $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND role != 'admin'")->execute([(int)$_GET['excluir']]);
    $_SESSION['toast'] = ['msg' => 'Usuário excluído.', 'type' => 'info'];
    header('Location: usuarios.php'); exit;
}
if (isset($_POST['resetar_senha_id'])) {
    $rid = (int)$_POST['resetar_senha_id'];
    $stmt_u = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
    $stmt_u->execute([$rid]);
    $nome_reset = $stmt_u->fetchColumn();
    $pdo->prepare("UPDATE usuarios SET senha = ?, reset_token = NULL, reset_expiry = NULL WHERE id = ?")
        ->execute([password_hash('123mudar', PASSWORD_BCRYPT), $rid]);
    $_SESSION['toast'] = ['msg' => "Senha de {$nome_reset} resetada para: 123mudar", 'type' => 'info'];
    header('Location: usuarios.php'); exit;
}

$usuarios = $pdo->query("SELECT * FROM usuarios ORDER BY aprovado ASC, nome ASC")->fetchAll(PDO::FETCH_ASSOC);
$pendentes = array_filter($usuarios, fn($u) => !$u['aprovado']);
?>
<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>

<h1 class="text-3xl font-bold mb-6 text-[var(--primary)]">Gerenciar Usuários</h1>

<?php if ($erro): ?>
    <div class="bg-red-900/50 border border-red-500 p-4 rounded-xl mb-6 text-sm flex gap-3 items-center">
        <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
    </div>
<?php endif; ?>

<?php if (!empty($pendentes)): ?>
    <div class="bg-yellow-900/30 border border-yellow-600 rounded-2xl p-5 mb-8">
        <h2 class="font-bold text-yellow-400 mb-3"><i class="fas fa-clock mr-2"></i>Aguardando Aprovação (<?= count($pendentes) ?>)</h2>
        <div class="space-y-2">
            <?php foreach ($pendentes as $u): ?>
                <div class="flex items-center justify-between bg-gray-800 px-4 py-3 rounded-xl">
                    <div>
                        <p class="font-medium"><?= htmlspecialchars($u['nome']) ?></p>
                        <p class="text-gray-400 text-sm"><?= htmlspecialchars($u['email']) ?></p>
                    </div>
                    <div class="flex gap-3">
                        <a href="?aprovar=<?= $u['id'] ?>" class="bg-green-700 hover:bg-green-600 px-4 py-2 rounded-lg text-sm font-bold transition">
                            <i class="fas fa-check mr-1"></i>Aprovar
                        </a>
                        <a href="?excluir=<?= $u['id'] ?>" onclick="return confirm('Recusar e excluir este usuário?')"
                           class="bg-red-700 hover:bg-red-600 px-4 py-2 rounded-lg text-sm font-bold transition">
                            <i class="fas fa-xmark mr-1"></i>Recusar
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Form criar -->
<div class="bg-gray-800 p-6 rounded-2xl mb-8 border border-gray-700">
    <h2 class="text-lg font-bold mb-5"><i class="fas fa-user-plus mr-2 text-[var(--primary)]"></i>Criar Novo Usuário</h2>
    <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <input type="text" name="nome" placeholder="Nome *" required class="p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        <input type="text" name="apelido" placeholder="Apelido" class="p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        <input type="email" name="email" placeholder="Email *" required class="p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        <input type="password" name="senha" placeholder="Senha *" required class="p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        <select name="role" class="p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
            <option value="vendedor">Vendedor</option>
            <option value="expedicao">Expedição</option>
            <option value="gestor">Gestor (somente leitura)</option>
            <option value="admin">Admin</option>
        </select>
        <button type="submit" name="criar_usuario" class="btn-primary py-3 rounded-xl font-bold hover:opacity-90">
            <i class="fas fa-plus mr-2"></i>Criar Usuário
        </button>
    </form>
</div>

<!-- Tabela (desktop) / Cards (mobile) -->
<div class="bg-gray-800 rounded-2xl border border-gray-700">
    <!-- Desktop -->
    <div class="hidden md:block overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-700">
                <tr>
                    <th class="p-4 text-sm font-semibold text-gray-300">Nome</th>
                    <th class="p-4 text-sm font-semibold text-gray-300">Email</th>
                    <th class="p-4 text-sm font-semibold text-gray-300">Role</th>
                    <th class="p-4 text-sm font-semibold text-gray-300">Status</th>
                    <th class="p-4 text-sm font-semibold text-gray-300">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-700">
                <?php foreach ($usuarios as $u): ?>
                    <tr class="hover:bg-gray-700/30 transition">
                        <td class="p-4">
                            <p class="font-medium"><?= htmlspecialchars($u['nome']) ?></p>
                            <?php if ($u['apelido']): ?><p class="text-gray-500 text-xs"><?= htmlspecialchars($u['apelido']) ?></p><?php endif; ?>
                        </td>
                        <td class="p-4 text-gray-300"><?= htmlspecialchars($u['email']) ?></td>
                        <td class="p-4">
                            <span class="px-3 py-1 rounded-full text-xs font-medium
                                <?= $u['role'] === 'admin' ? 'bg-orange-900/50 text-orange-400' :
                                   ($u['role'] === 'expedicao' ? 'bg-blue-900/50 text-blue-400' : 'bg-green-900/50 text-green-400') ?>">
                                <?= ucfirst($u['role']) ?>
                            </span>
                        </td>
                        <td class="p-4">
                            <?= $u['aprovado']
                                ? '<span class="text-green-400 text-sm"><i class="fas fa-circle-check mr-1"></i>Aprovado</span>'
                                : '<span class="text-yellow-400 text-sm"><i class="fas fa-clock mr-1"></i>Pendente</span>' ?>
                        </td>
                        <td class="p-4">
                            <div class="flex gap-3 items-center">
                                <a href="editar_usuario.php?id=<?= $u['id'] ?>" title="Editar" class="text-blue-400 hover:text-blue-300 text-sm"><i class="fas fa-pen"></i></a>
                                <?php if (!$u['aprovado']): ?>
                                    <a href="?aprovar=<?= $u['id'] ?>" title="Aprovar" class="text-green-400 hover:text-green-300 text-sm"><i class="fas fa-check"></i></a>
                                <?php endif; ?>
                                <form method="POST" class="inline" onsubmit="return confirm('Resetar senha de <?= htmlspecialchars(addslashes($u['nome'])) ?> para 123mudar?')">
                                    <input type="hidden" name="resetar_senha_id" value="<?= $u['id'] ?>">
                                    <button type="submit" title="Resetar senha para 123mudar" class="text-yellow-400 hover:text-yellow-300 text-sm">
                                        <i class="fas fa-rotate-left"></i>
                                    </button>
                                </form>
                                <?php if ($u['role'] !== 'admin'): ?>
                                    <a href="?excluir=<?= $u['id'] ?>" onclick="return confirm('Excluir <?= htmlspecialchars($u['nome']) ?>?')"
                                       class="text-red-400 hover:text-red-300 text-sm"><i class="fas fa-trash"></i></a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <!-- Mobile: cards -->
    <div class="md:hidden divide-y divide-gray-700">
        <?php foreach ($usuarios as $u): ?>
            <div class="p-4 flex justify-between items-start gap-3">
                <div>
                    <p class="font-medium"><?= htmlspecialchars($u['nome']) ?></p>
                    <p class="text-gray-400 text-sm"><?= htmlspecialchars($u['email']) ?></p>
                    <div class="flex items-center gap-2 mt-2">
                        <span class="px-2 py-0.5 rounded-full text-xs <?= $u['role'] === 'admin' ? 'bg-orange-900/50 text-orange-400' : ($u['role'] === 'expedicao' ? 'bg-blue-900/50 text-blue-400' : 'bg-green-900/50 text-green-400') ?>">
                            <?= ucfirst($u['role']) ?>
                        </span>
                        <?= $u['aprovado'] ? '<span class="text-green-400 text-xs">✓ Aprovado</span>' : '<span class="text-yellow-400 text-xs">⏳ Pendente</span>' ?>
                    </div>
                </div>
                <div class="flex gap-3 items-center">
                    <a href="editar_usuario.php?id=<?= $u['id'] ?>" title="Editar" class="text-blue-400 text-sm"><i class="fas fa-pen"></i></a>
                    <?php if (!$u['aprovado']): ?>
                        <a href="?aprovar=<?= $u['id'] ?>" title="Aprovar" class="text-green-400 text-sm"><i class="fas fa-check"></i></a>
                    <?php endif; ?>
                    <form method="POST" class="inline" onsubmit="return confirm('Resetar senha de <?= htmlspecialchars(addslashes($u['nome'])) ?> para 123mudar?')">
                        <input type="hidden" name="resetar_senha_id" value="<?= $u['id'] ?>">
                        <button type="submit" title="Resetar senha" class="text-yellow-400 text-sm">
                            <i class="fas fa-rotate-left"></i>
                        </button>
                    </form>
                    <?php if ($u['role'] !== 'admin'): ?>
                        <a href="?excluir=<?= $u['id'] ?>" onclick="return confirm('Excluir?')" class="text-red-400 text-sm"><i class="fas fa-trash"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
