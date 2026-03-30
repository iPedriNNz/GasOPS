<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'gestor'])) {
    header('Location: /index.php'); exit;
}

$acao_f    = $_GET['acao']    ?? '';
$usuario_f = $_GET['usuario'] ?? '';
$data_f    = $_GET['data']    ?? '';
$busca_f   = trim($_GET['busca'] ?? '');
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina = 50;
$offset    = ($pagina - 1) * $por_pagina;

$where  = ['1=1'];
$params = [];
if ($acao_f)    { $where[] = "a.acao = ?";           $params[] = $acao_f; }
if ($usuario_f) { $where[] = "a.usuario_id = ?";     $params[] = $usuario_f; }
if ($data_f)    { $where[] = "DATE(a.created_at)=?"; $params[] = $data_f; }
if ($busca_f)   { $where[] = "(a.detalhe LIKE ? OR u.nome LIKE ? OR a.acao LIKE ?)"; $params = array_merge($params, ["%$busca_f%","%$busca_f%","%$busca_f%"]); }

$where_sql = implode(' AND ', $where);

$stmt_count = $pdo->prepare("SELECT COUNT(*) FROM audit_log a LEFT JOIN usuarios u ON a.usuario_id=u.id WHERE $where_sql");
$stmt_count->execute($params);
$total = (int)$stmt_count->fetchColumn();
$total_paginas = max(1, ceil($total / $por_pagina));

$stmt = $pdo->prepare("
    SELECT a.*, u.nome AS usuario_nome, u.role AS usuario_role
    FROM audit_log a
    LEFT JOIN usuarios u ON a.usuario_id=u.id
    WHERE $where_sql
    ORDER BY a.created_at DESC
    LIMIT $por_pagina OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$usuarios = $pdo->query("SELECT id, nome FROM usuarios ORDER BY nome")->fetchAll();
$acoes    = $pdo->query("SELECT DISTINCT acao FROM audit_log ORDER BY acao")->fetchAll(PDO::FETCH_COLUMN);

$acao_cls = [
    'login'               => 'bg-green-700 text-white',
    'logout'              => 'bg-gray-600 text-white',
    'pedido_edit'         => 'bg-blue-700 text-white',
    'pedido_status'       => 'bg-purple-700 text-white',
    'cancelamento_status' => 'bg-red-700 text-white',
    'cancelamento_novo'   => 'bg-orange-700 text-white',
];

$query_base = $_GET; unset($query_base['pagina']);
$base_url = '?' . http_build_query($query_base) . '&pagina=';
?>
<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php'; ?>

<div class="flex justify-between items-center mb-6">
    <h1 class="text-3xl font-bold text-[var(--primary)]">Log de Auditoria</h1>
    <a href="/admin/" class="text-gray-400 hover:text-white text-sm flex items-center gap-2">
        <i class="fas fa-arrow-left"></i> Painel Admin
    </a>
</div>

<!-- Filtros -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-5 mb-6 space-y-3">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
            <input type="text" name="busca" value="<?= htmlspecialchars($busca_f) ?>" placeholder="Buscar detalhe..."
                   class="w-full pl-9 pr-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <select name="usuario" class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todos os usuários</option>
            <?php foreach ($usuarios as $u): ?>
                <option value="<?= $u['id'] ?>" <?= $usuario_f == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($u['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="acao" class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todas as ações</option>
            <?php foreach ($acoes as $a): ?>
                <option value="<?= $a ?>" <?= $acao_f === $a ? 'selected' : '' ?>><?= $a ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="data" value="<?= htmlspecialchars($data_f) ?>"
               class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        <div class="flex gap-2">
            <button type="submit" class="btn-primary flex-1 py-2.5 rounded-xl text-sm font-bold hover:opacity-90">
                <i class="fas fa-filter mr-1"></i>Filtrar
            </button>
            <a href="auditoria.php" class="bg-gray-600 hover:bg-gray-500 px-4 py-2.5 rounded-xl text-sm font-bold transition">
                <i class="fas fa-xmark"></i>
            </a>
        </div>
    </form>
</div>

<p class="text-gray-400 text-sm mb-4">
    <strong class="text-white"><?= $total ?></strong> registro(s)
    <?= $total_paginas > 1 ? "— Página {$pagina} de {$total_paginas}" : '' ?>
</p>

<?php if (empty($logs)): ?>
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-12 text-center">
        <i class="fas fa-list-check text-4xl text-gray-600 mb-3"></i>
        <p class="text-gray-400">Nenhum registro encontrado.</p>
    </div>
<?php else: ?>
    <div class="bg-gray-800 rounded-2xl border border-gray-700 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-700/60">
                <tr>
                    <th class="p-4 text-left text-gray-400 font-medium">Data/Hora</th>
                    <th class="p-4 text-left text-gray-400 font-medium">Usuário</th>
                    <th class="p-4 text-left text-gray-400 font-medium">Ação</th>
                    <th class="p-4 text-left text-gray-400 font-medium">Detalhe</th>
                    <th class="p-4 text-left text-gray-400 font-medium">IP</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-700">
                <?php foreach ($logs as $l): ?>
                    <tr class="hover:bg-gray-700/30 transition">
                        <td class="p-4 text-gray-400 whitespace-nowrap text-xs">
                            <?= date('d/m/Y H:i:s', strtotime($l['created_at'])) ?>
                        </td>
                        <td class="p-4">
                            <span class="font-medium"><?= htmlspecialchars($l['usuario_nome'] ?? 'Sistema') ?></span>
                            <?php if ($l['usuario_role']): ?>
                                <span class="text-xs text-gray-500 ml-1">(<?= $l['usuario_role'] ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-4">
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold <?= $acao_cls[$l['acao']] ?? 'bg-gray-700 text-gray-300' ?>">
                                <?= htmlspecialchars($l['acao']) ?>
                            </span>
                        </td>
                        <td class="p-4 text-gray-300 max-w-xs truncate" title="<?= htmlspecialchars($l['detalhe'] ?? '') ?>">
                            <?= htmlspecialchars(mb_substr($l['detalhe'] ?? '—', 0, 80)) ?>
                            <?php if ($l['registro_id']): ?>
                                <span class="text-gray-600 text-xs ml-1">#<?= $l['registro_id'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="p-4 text-gray-500 text-xs font-mono"><?= htmlspecialchars($l['ip'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_paginas > 1): ?>
        <div class="flex justify-center items-center gap-2 mt-6">
            <?php if ($pagina > 1): ?>
                <a href="<?= $base_url.($pagina-1) ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm transition">
                    <i class="fas fa-chevron-left"></i>
                </a>
            <?php endif; ?>
            <?php for ($i = max(1,$pagina-2); $i <= min($total_paginas,$pagina+2); $i++): ?>
                <a href="<?= $base_url.$i ?>"
                   class="px-4 py-2 rounded-xl text-sm font-medium transition <?= $i===$pagina ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600' ?>">
                    <?= $i ?>
                </a>
            <?php endfor; ?>
            <?php if ($pagina < $total_paginas): ?>
                <a href="<?= $base_url.($pagina+1) ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm transition">
                    <i class="fas fa-chevron-right"></i>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
