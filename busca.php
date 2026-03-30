<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
if (!in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php'); exit;
}

$q    = trim($_GET['q'] ?? '');
$role = $_SESSION['role'];
$uid  = $_SESSION['user_id'];

$pedidos = [];
$cancelamentos = [];
$devolucoes = [];

if (strlen($q) >= 2) {
    // Busca pedidos
    $pWhere = "(p.numero_pedido LIKE ? OR p.cliente_nome LIKE ?)";
    $pParams = ["%$q%", "%$q%"];
    if ($role === 'vendedor') { $pWhere .= " AND p.vendedor_id=?"; $pParams[] = $uid; }

    $stmt = $pdo->prepare("
        SELECT p.id, p.numero_pedido, p.cliente_nome, p.status, p.data_fechamento,
               u.nome AS vendedor_nome, r.nome AS rota_nome
        FROM pedidos p
        LEFT JOIN usuarios u ON p.vendedor_id=u.id
        LEFT JOIN rotas r ON p.rota_id=r.id
        WHERE $pWhere ORDER BY p.data_cadastro DESC LIMIT 20
    ");
    $stmt->execute($pParams);
    $pedidos = $stmt->fetchAll();

    // Busca cancelamentos (is_devolucao = 0)
    $cWhere = "c.is_devolucao=0 AND (c.numero_pedido LIKE ? OR c.cliente_nome LIKE ? OR u.nome LIKE ? OR c.vendedor_nome_manual LIKE ?)";
    $cParams = ["%$q%", "%$q%", "%$q%", "%$q%"];
    if ($role === 'vendedor') { $cWhere .= " AND c.vendedor_id=?"; $cParams[] = $uid; }
    if ($role === 'expedicao') { $cWhere .= " AND c.status IN('aprovado','cancelado')"; }

    $stmt2 = $pdo->prepare("
        SELECT c.id, c.tipo, c.status, c.numero_pedido, c.cliente_nome, c.valor_pedido, c.is_devolucao,
               COALESCE(u.nome, c.vendedor_nome_manual, '—') AS vendedor_nome
        FROM cancelamentos c
        LEFT JOIN usuarios u ON c.vendedor_id=u.id
        WHERE $cWhere ORDER BY c.data_cadastro DESC LIMIT 15
    ");
    $stmt2->execute($cParams);
    $cancelamentos = $stmt2->fetchAll();

    // Busca devoluções (is_devolucao = 1)
    $dWhere = "c.is_devolucao=1 AND (c.numero_pedido LIKE ? OR c.cliente_nome LIKE ? OR u.nome LIKE ? OR c.vendedor_nome_manual LIKE ?)";
    $dParams = ["%$q%", "%$q%", "%$q%", "%$q%"];
    if ($role === 'vendedor') { $dWhere .= " AND c.vendedor_id=?"; $dParams[] = $uid; }
    if ($role === 'expedicao') { $dWhere .= " AND c.status IN('aprovado','devolvido')"; }

    $stmt3 = $pdo->prepare("
        SELECT c.id, c.tipo, c.status, c.numero_pedido, c.cliente_nome, c.valor_pedido, c.is_devolucao,
               COALESCE(u.nome, c.vendedor_nome_manual, '—') AS vendedor_nome
        FROM cancelamentos c
        LEFT JOIN usuarios u ON c.vendedor_id=u.id
        WHERE $dWhere ORDER BY c.data_cadastro DESC LIMIT 15
    ");
    $stmt3->execute($dParams);
    $devolucoes = $stmt3->fetchAll();

    // Busca pedidos de corte
    $cortes = [];
    try {
        $stmtc = $pdo->prepare("
            SELECT pc.*, u.nome AS vnome
            FROM pedidos_corte pc
            LEFT JOIN usuarios u ON pc.vendedor_id = u.id
            WHERE (pc.numero_pedido LIKE ? OR pc.cliente_nome LIKE ?)
              -- inclui arquivados na busca
            LIMIT 10
        ");
        $stmtc->execute(["%$q%", "%$q%"]);
        $cortes = $stmtc->fetchAll();
    } catch (Exception $e) { $cortes = []; }
}

$tipo_labels   = ['cancelamento'=>'Cancelamento','devolucao_total'=>'Dev. Total','devolucao_parcial'=>'Dev. Parcial','edicao_pedido'=>'Edição Pedido'];
$status_cls    = ['agendado_vendedor'=>'bg-yellow-600','agendado_expedicao'=>'bg-blue-600','em_rota'=>'bg-purple-600','entregue'=>'bg-green-600',
                  'aguardando_liberacao'=>'bg-yellow-600','aprovado'=>'bg-blue-600','cancelado'=>'bg-red-600','devolvido'=>'bg-green-600','rejeitado'=>'bg-gray-600'];
?>
<?php include 'includes/header.php'; ?>

<div class="max-w-3xl mx-auto">
    <!-- Barra de busca -->
    <form method="GET" class="mb-8">
        <div class="relative">
            <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>"
                   autofocus placeholder="Buscar pedidos, cancelamentos, clientes, vendedores..."
                   class="w-full pl-12 pr-4 py-4 bg-gray-800 border border-gray-700 rounded-2xl text-lg focus:border-[var(--primary)] focus:outline-none">
        </div>
    </form>

    <?php if ($q && strlen($q) < 2): ?>
        <p class="text-gray-400 text-center">Digite ao menos 2 caracteres.</p>
    <?php elseif ($q): ?>
        <p class="text-gray-400 text-sm mb-6">
            <?= count($pedidos) + count($cancelamentos) + count($devolucoes) + count($cortes) ?> resultado(s) para
            "<strong class="text-white"><?= htmlspecialchars($q) ?></strong>"
        </p>

        <!-- Pedidos -->
        <?php if (!empty($pedidos)): ?>
        <h2 class="text-lg font-bold mb-3 flex items-center gap-2">
            <i class="fas fa-boxes-stacked text-[var(--primary)]"></i> Pedidos (<?= count($pedidos) ?>)
        </h2>
        <div class="space-y-3 mb-8">
            <?php foreach ($pedidos as $p):
                [$stxt,$scls,$sico] = getStatusDisplay($p); ?>
                <a href="detalhes_pedido.php?id=<?= $p['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
                   class="block bg-gray-800 border <?= $p['arquivado'] ? 'border-gray-600 opacity-70' : 'border-gray-700 hover:border-[var(--primary)]' ?> rounded-xl p-4 transition">
                    <div class="flex justify-between items-start gap-3">
                        <?php if ($p['arquivado']): ?>
                        <span class="text-[10px] bg-gray-700 text-gray-400 px-2 py-0.5 rounded-full font-medium absolute">
                            <i class="fas fa-archive mr-1"></i>Arquivado
                        </span>
                        <?php endif; ?>
                        <div>
                            <p class="font-bold">#<?= htmlspecialchars($p['numero_pedido']) ?> — <?= htmlspecialchars($p['cliente_nome']) ?></p>
                            <p class="text-gray-400 text-sm mt-1 flex flex-wrap gap-x-3">
                                <span><i class="fas fa-user mr-1"></i><?= htmlspecialchars($p['vendedor_nome'] ?? '—') ?></span>
                                <span><i class="fas fa-route mr-1"></i><?= htmlspecialchars($p['rota_nome'] ?? '—') ?></span>
                                <?php if ($p['data_fechamento']): ?>
                                    <span><i class="fas fa-calendar mr-1"></i><?= date('d/m/Y', strtotime($p['data_fechamento'])) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-bold <?= $scls ?> shrink-0">
                            <i class="fas <?= $sico ?> mr-1"></i><?= $stxt ?>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Cancelamentos (separado) -->
        <?php if (!empty($cancelamentos)): ?>
        <h2 class="text-lg font-bold mb-3 flex items-center gap-2">
            <i class="fas fa-ban text-rose-400"></i> Cancelamentos (<?= count($cancelamentos) ?>)
        </h2>
        <div class="space-y-3 mb-8">
            <?php foreach ($cancelamentos as $c):
                $scls = $status_cls[$c['status']] ?? 'bg-gray-600';
                $status_label = ['aguardando_liberacao'=>'Aguardando Liberação','aprovado'=>'Aprovado','cancelado'=>'Cancelado','rejeitado'=>'Rejeitado'][$c['status']] ?? ucfirst(str_replace('_',' ',$c['status']));
            ?>
                <a href="detalhes_cancelamento.php?id=<?= $c['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
                   class="block bg-gray-800 border border-rose-900/40 hover:border-rose-600 rounded-xl p-4 transition">
                    <div class="flex justify-between items-start gap-3">
                        <div>
                            <div class="flex gap-2 mb-1 flex-wrap">
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-rose-700 text-white"><i class="fas fa-ban mr-1"></i>Cancelamento</span>
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $scls ?> text-white"><?= $status_label ?></span>
                            </div>
                            <p class="font-bold">#<?= htmlspecialchars($c['numero_pedido']) ?> — <?= htmlspecialchars($c['cliente_nome']) ?></p>
                            <p class="text-gray-400 text-sm mt-0.5">
                                <i class="fas fa-user mr-1"></i><?= htmlspecialchars($c['vendedor_nome']) ?>
                                <?php if ($c['valor_pedido'] > 0): ?>
                                    <span class="ml-3 text-rose-400">R$ <?= number_format($c['valor_pedido'],2,',','.') ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <i class="fas fa-chevron-right text-gray-600 mt-1 shrink-0"></i>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Devoluções (separado) -->
        <?php if (!empty($devolucoes)): ?>
        <h2 class="text-lg font-bold mb-3 flex items-center gap-2">
            <i class="fas fa-rotate-left text-blue-400"></i> Devoluções (<?= count($devolucoes) ?>)
        </h2>
        <div class="space-y-3 mb-8">
            <?php foreach ($devolucoes as $c):
                $tcls = ['devolucao_total'=>'bg-blue-700','devolucao_parcial'=>'bg-purple-700'][$c['tipo']] ?? 'bg-blue-700';
                $tlbl = ['devolucao_total'=>'Dev. Total','devolucao_parcial'=>'Dev. Parcial'][$c['tipo']] ?? 'Devolução';
                $scls = $status_cls[$c['status']] ?? 'bg-gray-600';
                $status_label = ['aguardando_liberacao'=>'Aguardando Liberação','aprovado'=>'Aprovado','devolvido'=>'Devolvido','rejeitado'=>'Rejeitado'][$c['status']] ?? ucfirst(str_replace('_',' ',$c['status']));
            ?>
                <a href="detalhes_cancelamento.php?id=<?= $c['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
                   class="block bg-gray-800 border border-blue-900/40 hover:border-blue-600 rounded-xl p-4 transition">
                    <div class="flex justify-between items-start gap-3">
                        <div>
                            <div class="flex gap-2 mb-1 flex-wrap">
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $tcls ?> text-white"><i class="fas fa-rotate-left mr-1"></i><?= $tlbl ?></span>
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $scls ?> text-white"><?= $status_label ?></span>
                            </div>
                            <p class="font-bold">#<?= htmlspecialchars($c['numero_pedido']) ?> — <?= htmlspecialchars($c['cliente_nome']) ?></p>
                            <p class="text-gray-400 text-sm mt-0.5">
                                <i class="fas fa-user mr-1"></i><?= htmlspecialchars($c['vendedor_nome']) ?>
                                <?php if ($c['valor_pedido'] > 0): ?>
                                    <span class="ml-3 text-blue-400">R$ <?= number_format($c['valor_pedido'],2,',','.') ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <i class="fas fa-chevron-right text-gray-600 mt-1 shrink-0"></i>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($cortes)): ?>
        <h2 class="text-base font-bold text-gray-300 mb-3 flex items-center gap-2 mt-6">
            <i class="fas fa-scissors text-yellow-400"></i> Pedidos de Corte (<?= count($cortes) ?>)
        </h2>
        <div class="space-y-2">
        <?php foreach ($cortes as $ct):
            $vnome = $ct['vnome'] ?? '—';
            $tipo_cls = $ct['tipo']==='PJ' ? 'text-sky-400' : 'text-purple-400';
        ?>
        <a href="/detalhes_pedido_corte.php?id=<?= $ct['id'] ?>"
           class="block bg-gray-800 border border-gray-700 hover:border-yellow-600 rounded-xl p-4 transition">
            <div class="flex justify-between items-start">
                <div>
                    <p class="font-bold text-sm">
                        <span class="<?= $tipo_cls ?> text-xs font-black mr-2">[Corte <?= $ct['tipo'] ?>]</span>
                        #<?= htmlspecialchars($ct['numero_pedido']) ?> — <?= htmlspecialchars($ct['cliente_nome']) ?>
                    </p>
                    <p class="text-gray-500 text-xs mt-0.5"><i class="fas fa-user mr-1"></i><?= htmlspecialchars($vnome) ?></p>
                </div>
                <span class="text-xs text-gray-600"><?= date('d/m/Y', strtotime($ct['created_at'])) ?></span>
            </div>
        </a>
        <?php endforeach; ?>
        </div>
<?php endif; ?>

<?php if (empty($pedidos) && empty($cancelamentos) && empty($devolucoes) && empty($cortes)): ?>
            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-16 text-center">
                <i class="fas fa-magnifying-glass text-5xl text-gray-600 mb-4"></i>
                <p class="text-gray-400">Nenhum resultado encontrado para "<strong><?= htmlspecialchars($q) ?></strong>".</p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="text-center text-gray-500 py-16">
            <i class="fas fa-search text-5xl mb-4 block"></i>
            <p>Digite algo para começar a buscar.</p>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
