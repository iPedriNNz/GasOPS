<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { header('Location: ../index.php'); exit; }

$sucesso = $erro = '';

// Filtros
$busca_f   = trim($_GET['busca'] ?? '');
$role_f    = $_GET['role'] ?? '';
$status_f  = $_GET['status'] ?? '';
$order_f   = $_GET['order'] ?? 'nome';
$dir_f     = $_GET['dir'] ?? 'ASC';
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina = 15;
$offset    = ($pagina - 1) * $por_pagina;

// Validar ordenação
$order_valido = in_array($order_f, ['nome', 'email', 'role', 'aprovado', 'created_at']);
$dir_valido   = in_array($dir_f, ['ASC', 'DESC']);
if (!$order_valido) $order_f = 'nome';
if (!$dir_valido) $dir_f = 'ASC';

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

// Construir WHERE com filtros
$where  = [];
$params = [];
if ($busca_f) {
    $where[] = "(nome LIKE ? OR email LIKE ? OR apelido LIKE ?)";
    $params[] = "%$busca_f%";
    $params[] = "%$busca_f%";
    $params[] = "%$busca_f%";
}
if ($role_f) {
    $where[] = "role = ?";
    $params[] = $role_f;
}
if ($status_f) {
    $where[] = "aprovado = ?";
    $params[] = ($status_f === 'aprovado' ? 1 : 0);
}

$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Contar total
$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM usuarios $where_sql");
$stmt_count->execute($params);
$total = (int)$stmt_count->fetchColumn();
$total_paginas = max(1, ceil($total / $por_pagina));

// Buscar dados
$stmt = $pdo->prepare("
    SELECT * FROM usuarios
    $where_sql
    ORDER BY $order_f $dir_f
    LIMIT $por_pagina OFFSET $offset
");
$stmt->execute($params);
$usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Todos os usuários (para seção pendentes)
$stmt_todos = $pdo->prepare("SELECT * FROM usuarios ORDER BY aprovado ASC, nome ASC");
$stmt_todos->execute();
$todos_usuarios = $stmt_todos->fetchAll(PDO::FETCH_ASSOC);
$pendentes = array_filter($todos_usuarios, fn($u) => !$u['aprovado']);

// URL base para paginação
$query_base = $_GET;
unset($query_base['pagina']);
$base_url = '?' . http_build_query($query_base) . '&pagina=';

// Função para toogle ordenação
function getOrderUrl($coluna, $params, $order_f, $dir_f) {
    $novo_dir = ($order_f === $coluna && $dir_f === 'ASC') ? 'DESC' : 'ASC';
    return '?' . http_build_query(array_merge($params, ['order' => $coluna, 'dir' => $novo_dir]));
}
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

<!-- Filtros e Pesquisa -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-5 mb-6 space-y-3">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div class="relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
            <input type="text" name="busca" value="<?= htmlspecialchars($busca_f) ?>" placeholder="Buscar nome/email..."
                   class="w-full pl-9 pr-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <select name="role" class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todos os roles</option>
            <option value="vendedor" <?= $role_f === 'vendedor' ? 'selected' : '' ?>>Vendedor</option>
            <option value="expedicao" <?= $role_f === 'expedicao' ? 'selected' : '' ?>>Expedição</option>
            <option value="gestor" <?= $role_f === 'gestor' ? 'selected' : '' ?>>Gestor</option>
            <option value="admin" <?= $role_f === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>
        <select name="status" class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todos os status</option>
            <option value="aprovado" <?= $status_f === 'aprovado' ? 'selected' : '' ?>>Aprovado</option>
            <option value="pendente" <?= $status_f === 'pendente' ? 'selected' : '' ?>>Pendente</option>
        </select>
        <div class="flex gap-2">
            <button type="submit" class="btn-primary flex-1 py-2.5 rounded-xl text-sm font-bold hover:opacity-90">
                <i class="fas fa-filter mr-1"></i>Filtrar
            </button>
            <a href="usuarios.php" class="bg-gray-600 hover:bg-gray-500 px-4 py-2.5 rounded-xl text-sm font-bold transition">
                <i class="fas fa-xmark"></i>
            </a>
        </div>
    </form>
</div>

<!-- Info e Paginação superior -->
<div class="flex justify-between items-center mb-4">
    <p class="text-gray-400 text-sm">
        <strong class="text-white"><?= $total ?></strong> usuário(s)
        <?= $total_paginas > 1 ? "— Página {$pagina} de {$total_paginas}" : '' ?>
    </p>
</div>

<!-- Tabela (desktop) / Cards (mobile) -->
<div class="bg-gray-800 rounded-2xl border border-gray-700">
    <!-- Desktop -->
    <div class="hidden md:block overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-700">
                <tr>
                    <th class="p-4 text-sm font-semibold text-gray-300">
                        <a href="<?= getOrderUrl('nome', $_GET, $order_f, $dir_f) ?>" class="hover:text-white flex items-center gap-1">
                            Nome
                            <?php if ($order_f === 'nome'): ?>
                                <i class="fas fa-arrow-<?= $dir_f === 'ASC' ? 'up' : 'down' ?>"></i>
                            <?php endif; ?>
                        </a>
                    </th>
                    <th class="p-4 text-sm font-semibold text-gray-300">
                        <a href="<?= getOrderUrl('email', $_GET, $order_f, $dir_f) ?>" class="hover:text-white flex items-center gap-1">
                            Email
                            <?php if ($order_f === 'email'): ?>
                                <i class="fas fa-arrow-<?= $dir_f === 'ASC' ? 'up' : 'down' ?>"></i>
                            <?php endif; ?>
                        </a>
                    </th>
                    <th class="p-4 text-sm font-semibold text-gray-300">
                        <a href="<?= getOrderUrl('role', $_GET, $order_f, $dir_f) ?>" class="hover:text-white flex items-center gap-1">
                            Role
                            <?php if ($order_f === 'role'): ?>
                                <i class="fas fa-arrow-<?= $dir_f === 'ASC' ? 'up' : 'down' ?>"></i>
                            <?php endif; ?>
                        </a>
                    </th>
                    <th class="p-4 text-sm font-semibold text-gray-300">
                        <a href="<?= getOrderUrl('aprovado', $_GET, $order_f, $dir_f) ?>" class="hover:text-white flex items-center gap-1">
                            Status
                            <?php if ($order_f === 'aprovado'): ?>
                                <i class="fas fa-arrow-<?= $dir_f === 'ASC' ? 'up' : 'down' ?>"></i>
                            <?php endif; ?>
                        </a>
                    </th>
                    <th class="p-4 text-sm font-semibold text-gray-300">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-700">
                <?php if (empty($usuarios)): ?>
                <tr><td colspan="5" class="p-8 text-center text-gray-400"><i class="fas fa-inbox text-2xl mb-2 block"></i>Nenhum usuário encontrado</td></tr>
                <?php else: foreach ($usuarios as $u): ?>
                    <tr class="hover:bg-gray-700/30 transition">
                        <td class="p-4">
                            <p class="font-medium"><?= htmlspecialchars($u['nome']) ?></p>
                            <?php if ($u['apelido']): ?><p class="text-gray-500 text-xs"><?= htmlspecialchars($u['apelido']) ?></p><?php endif; ?>
                        </td>
                        <td class="p-4 text-gray-300 text-sm"><?= htmlspecialchars($u['email']) ?></td>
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
                                    <a href="?<?= http_build_query(array_merge($_GET, ['aprovar' => $u['id']])) ?>" title="Aprovar" class="text-green-400 hover:text-green-300 text-sm"><i class="fas fa-check"></i></a>
                                <?php endif; ?>
                                <form method="POST" class="inline" onsubmit="return confirm('Resetar senha de <?= htmlspecialchars(addslashes($u['nome'])) ?> para 123mudar?')">
                                    <input type="hidden" name="resetar_senha_id" value="<?= $u['id'] ?>">
                                    <button type="submit" title="Resetar senha para 123mudar" class="text-yellow-400 hover:text-yellow-300 text-sm">
                                        <i class="fas fa-rotate-left"></i>
                                    </button>
                                </form>
                                <?php if ($u['role'] !== 'admin'): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, ['excluir' => $u['id']])) ?>" onclick="return confirm('Excluir <?= htmlspecialchars($u['nome']) ?>?')"
                                       class="text-red-400 hover:text-red-300 text-sm"><i class="fas fa-trash"></i></a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <!-- Mobile: cards -->
    <div class="md:hidden divide-y divide-gray-700">
        <?php if (empty($usuarios)): ?>
        <div class="p-8 text-center text-gray-400"><i class="fas fa-inbox text-2xl mb-2 block"></i>Nenhum usuário encontrado</div>
        <?php else: foreach ($usuarios as $u): ?>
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
                        <a href="?<?= http_build_query(array_merge($_GET, ['aprovar' => $u['id']])) ?>" title="Aprovar" class="text-green-400 text-sm"><i class="fas fa-check"></i></a>
                    <?php endif; ?>
                    <form method="POST" class="inline" onsubmit="return confirm('Resetar senha de <?= htmlspecialchars(addslashes($u['nome'])) ?> para 123mudar?')">
                        <input type="hidden" name="resetar_senha_id" value="<?= $u['id'] ?>">
                        <button type="submit" title="Resetar senha" class="text-yellow-400 text-sm">
                            <i class="fas fa-rotate-left"></i>
                        </button>
                    </form>
                    <?php if ($u['role'] !== 'admin'): ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['excluir' => $u['id']])) ?>" onclick="return confirm('Excluir?')" class="text-red-400 text-sm"><i class="fas fa-trash"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<!-- Paginação inferior -->
<?php if ($total_paginas > 1): ?>
<div class="flex justify-center items-center gap-2 mt-6">
    <?php if ($pagina > 1): ?>
        <a href="<?= $base_url . ($pagina - 1) ?>" class="px-3 py-2 rounded-lg bg-gray-700 hover:bg-gray-600 text-sm font-bold transition">
            <i class="fas fa-chevron-left"></i>
        </a>
    <?php endif; ?>

    <?php for ($p = max(1, $pagina - 2); $p <= min($total_paginas, $pagina + 2); $p++): ?>
        <?php if ($p === $pagina): ?>
            <button class="px-4 py-2 rounded-lg btn-primary text-sm font-bold"><?= $p ?></button>
        <?php else: ?>
            <a href="<?= $base_url . $p ?>" class="px-4 py-2 rounded-lg bg-gray-700 hover:bg-gray-600 text-sm font-bold transition"><?= $p ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($pagina < $total_paginas): ?>
        <a href="<?= $base_url . ($pagina + 1) ?>" class="px-3 py-2 rounded-lg bg-gray-700 hover:bg-gray-600 text-sm font-bold transition">
            <i class="fas fa-chevron-right"></i>
        </a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
