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
$mapas = [];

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

    // Para cada pedido, buscar quais mapas o contêm
    $pedidos_mapas = [];
    if (!empty($pedidos)) {
        $numeros_pedidos = array_map(fn($p) => $p['numero_pedido'], $pedidos);
        $placeholders = implode(',', array_fill(0, count($numeros_pedidos), '?'));

        try {
            $stmt_ped_mapas = $pdo->prepare("
                SELECT omp.mapa_id, omp.numero_pedido, om.numero_mapa, om.data_entrega,
                       om.status, r.nome AS rota_nome, mo.nome AS motorista_nome, mo.placa
                FROM otif_mapa_pedidos omp
                JOIN otif_mapas om ON omp.mapa_id = om.id
                LEFT JOIN rotas r ON om.rota_id = r.id
                LEFT JOIN motoristas mo ON om.motorista_id = mo.id
                WHERE omp.numero_pedido IN ($placeholders)
                ORDER BY om.data_entrega DESC
            ");
            $stmt_ped_mapas->execute($numeros_pedidos);
            $resultado_mapas = $stmt_ped_mapas->fetchAll();

            // Agrupar mapas por número de pedido
            foreach ($resultado_mapas as $rm) {
                $num_ped = $rm['numero_pedido'];
                if (!isset($pedidos_mapas[$num_ped])) {
                    $pedidos_mapas[$num_ped] = [];
                }
                $pedidos_mapas[$num_ped][] = $rm;
            }
        } catch (Exception $e) {
            // Silenciar erro
        }
    }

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

    // Busca OTIF/Mapas
    try {
        $stmt_mapas = $pdo->prepare("
            SELECT om.*, r.nome AS rota_nome, mo.nome AS motorista_nome
            FROM otif_mapas om
            LEFT JOIN rotas r ON om.rota_id = r.id
            LEFT JOIN motoristas mo ON om.motorista_id = mo.id
            WHERE (om.numero_mapa LIKE ? OR mo.nome LIKE ? OR r.nome LIKE ?)
            ORDER BY om.data_entrega DESC LIMIT 15
        ");
        $stmt_mapas->execute(["%$q%", "%$q%", "%$q%"]);
        $mapas = $stmt_mapas->fetchAll();
    } catch (Exception $e) { $mapas = []; }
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
                   autofocus placeholder="Buscar pedidos, cancelamentos, clientes, vendedores, mapas..."
                   class="w-full pl-12 pr-4 py-4 bg-gray-800 border border-gray-700 rounded-2xl text-lg focus:border-[var(--primary)] focus:outline-none">
        </div>
    </form>

    <?php if ($q && strlen($q) < 2): ?>
        <p class="text-gray-400 text-center">Digite ao menos 2 caracteres.</p>
    <?php elseif ($q): ?>
        <div class="mb-8 p-4 bg-blue-950/40 border border-blue-900/50 rounded-2xl">
            <p class="text-blue-200 text-sm flex items-center gap-2">
                <i class="fas fa-info-circle"></i>
                <strong><?= count($pedidos) + count($cancelamentos) + count($devolucoes) + count($cortes) + count($mapas) ?> resultado(s)</strong>
                para "<strong><?= htmlspecialchars($q) ?></strong>"
            </p>
        </div>

        <!-- Agendamentos (Pedidos) -->
        <?php if (!empty($pedidos)): ?>
        <div class="mb-1">
            <h2 class="text-xl font-bold mb-1 flex items-center gap-2">
                <i class="fas fa-calendar-check text-blue-400"></i>
                <span>Agendamentos</span>
                <span class="text-sm font-normal text-gray-500">(Pedidos em Sistema)</span>
            </h2>
            <p class="text-xs text-gray-500 mb-4 ml-7">Pedidos que ainda estão em agendamento e podem estar ou não incluídos em mapas de entrega</p>
        </div>
        <div class="space-y-4 mb-8">
            <?php foreach ($pedidos as $p):
                [$stxt,$scls,$sico] = getStatusDisplay($p);
                $mapas_do_pedido = $pedidos_mapas[$p['numero_pedido']] ?? [];
            ?>
                <div>
                    <a href="detalhes_pedido.php?id=<?= $p['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
                       class="block bg-gradient-to-r from-blue-900/30 to-blue-800/20 border border-blue-700/60 hover:border-blue-500 hover:from-blue-900/50 hover:to-blue-800/40 rounded-xl p-4 transition">
                        <div class="flex justify-between items-start gap-3">
                            <?php if ($p['arquivado']): ?>
                            <span class="text-[10px] bg-gray-700 text-gray-400 px-2 py-0.5 rounded-full font-medium">
                                <i class="fas fa-archive mr-1"></i>Arquivado
                            </span>
                            <?php endif; ?>
                            <div class="flex-1">
                                <p class="font-bold text-lg">
                                    <i class="fas fa-ticket text-blue-400 mr-2"></i>#<?= htmlspecialchars($p['numero_pedido']) ?>
                                </p>
                                <p class="text-blue-100 font-semibold mt-1"><?= htmlspecialchars($p['cliente_nome']) ?></p>
                                <p class="text-gray-400 text-xs mt-2 flex flex-wrap gap-x-4 gap-y-1">
                                    <span><i class="fas fa-user mr-1"></i><?= htmlspecialchars($p['vendedor_nome'] ?? '—') ?></span>
                                    <span><i class="fas fa-route mr-1"></i><?= htmlspecialchars($p['rota_nome'] ?? '—') ?></span>
                                    <?php if ($p['data_fechamento']): ?>
                                        <span><i class="fas fa-calendar mr-1"></i><?= date('d/m/Y', strtotime($p['data_fechamento'])) ?></span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <span class="px-3 py-1 rounded-full text-xs font-bold <?= $scls ?> shrink-0 whitespace-nowrap">
                                <i class="fas <?= $sico ?> mr-1"></i><?= $stxt ?>
                            </span>
                        </div>
                    </a>

                    <!-- Mapas contendo este pedido -->
                    <?php if (!empty($mapas_do_pedido)): ?>
                    <div class="ml-6 mt-3 pt-3 border-t border-blue-800/40 space-y-2">
                        <p class="text-xs text-blue-300 font-semibold mb-2"><i class="fas fa-location-dot mr-1"></i>Incluído em mapa(s):</p>
                        <?php foreach ($mapas_do_pedido as $m):
                            $status_cor = $m['status'] === 'finalizado' ? 'border-green-600 bg-green-950/40' : 'border-green-700/60 bg-green-900/20';
                            $status_badge = $m['status'] === 'finalizado' ? 'bg-green-700/50 text-green-300' : 'bg-green-700/30 text-green-200';
                        ?>
                        <a href="otif.php?modal_detalhes=<?= $m['mapa_id'] ?>"
                           class="flex items-start gap-3 bg-gradient-to-r from-green-950/50 to-green-900/30 border <?= $status_cor ?> hover:from-green-900/60 hover:to-green-800/40 rounded-lg p-3 text-xs transition">
                            <div class="flex-1">
                                <p class="text-green-100 font-bold flex items-center gap-2">
                                    <i class="fas fa-map text-green-400"></i>Mapa #<?= htmlspecialchars($m['numero_mapa']) ?>
                                </p>
                                <p class="text-gray-300 mt-0.5 text-[11px]">
                                    <span class="block">→ <?= htmlspecialchars($m['rota_nome'] ?? '—') ?></span>
                                    <span class="block mt-0.5"><i class="fas fa-user mr-1"></i><?= htmlspecialchars($m['motorista_nome'] ?? '—') ?> <span class="text-gray-600"><?= htmlspecialchars($m['placa'] ?? '') ?></span></span>
                                    <span class="block mt-0.5"><i class="fas fa-calendar-day mr-1"></i><?= $m['data_entrega'] ? date('d/m/Y', strtotime($m['data_entrega'])) : '—' ?></span>
                                </p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full <?= $status_badge ?> font-semibold whitespace-nowrap text-[10px]">
                                <?= ucfirst($m['status']) ?>
                            </span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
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

        <!-- OTIF/Mapas SEPARAÇÃO CLARA -->
        <?php if (!empty($mapas)): ?>
        <div class="my-8 border-t-2 border-green-700/50 pt-8">
            <div class="mb-2">
                <h2 class="text-xl font-bold mb-1 flex items-center gap-2">
                    <i class="fas fa-truck text-green-400"></i>
                    <span>Mapas de Entrega (OTIF)</span>
                    <span class="text-sm font-normal text-gray-500">(Rotas em Circulação)</span>
                </h2>
                <p class="text-xs text-gray-500 ml-7">Mapas que foram criados independentemente ou que receberam pedidos agendados</p>
            </div>
        </div>
        <div class="space-y-2 mb-8">
        <?php foreach ($mapas as $m):
            $otif_pct = !empty($m['total_entregas']) && $m['total_entregas'] > 0
                ? round((($m['total_entregas'] - ($m['total_divergencias'] ?? 0)) / $m['total_entregas']) * 100, 1)
                : 0;
            $otif_color = $otif_pct >= 95 ? 'text-green-400' : ($otif_pct >= 80 ? 'text-yellow-400' : 'text-red-400');
            $status_display = ucfirst(str_replace('_', ' ', $m['status'] ?? 'pendente'));
            $status_color = $m['status'] === 'finalizado' ? 'bg-green-700' : 'bg-blue-700';
        ?>
        <a href="/otif.php?modal_detalhes=<?= $m['id'] ?>"
           class="block bg-gradient-to-r from-green-900/40 to-green-800/30 border border-green-700/60 hover:border-green-500 hover:from-green-900/60 hover:to-green-800/50 rounded-xl p-4 transition">
            <div class="flex justify-between items-start gap-3">
                <div class="flex-1">
                    <p class="font-bold text-lg text-green-100 flex items-center gap-2">
                        <i class="fas fa-map text-green-400"></i>Mapa #<?= htmlspecialchars($m['numero_mapa']) ?>
                    </p>
                    <p class="text-gray-200 font-semibold mt-1"><?= htmlspecialchars($m['rota_nome'] ?? '—') ?></p>
                    <p class="text-gray-400 text-sm mt-2 space-y-0.5">
                        <span class="block"><i class="fas fa-user mr-2"></i><?= htmlspecialchars($m['motorista_nome'] ?? '—') ?> <span class="text-gray-600">• <?= htmlspecialchars($m['motorista_placa'] ?? '') ?></span></span>
                        <span class="block"><i class="fas fa-weight mr-2"></i><?= number_format($m['peso_total_kg'] ?? 0, 0, ',', '.') ?> kg <span class="text-gray-600">• R$ <?= number_format($m['valor_total'] ?? 0, 2, ',', '.') ?></span></span>
                        <span class="block"><i class="fas fa-calendar-day mr-2"></i><?= $m['data_entrega'] ? date('d/m/Y', strtotime($m['data_entrega'])) : '—' ?> <span class="text-gray-600">• <?= $m['qtd_pedidos'] ?? 0 ?> pedidos</span></span>
                    </p>
                </div>
                <div class="text-right shrink-0">
                    <span class="text-xs font-bold px-3 py-1.5 rounded-full <?= $m['status'] === 'finalizado' ? 'bg-green-700 text-green-100' : 'bg-orange-700 text-orange-100' ?> block mb-2 whitespace-nowrap">
                        <?= ucfirst(str_replace('_', ' ', $m['status'] ?? 'pendente')) ?>
                    </span>
                    <span class="text-sm font-bold <?= $otif_color ?> block">
                        OTIF: <?= $otif_pct ?>%
                    </span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>

<?php if (empty($pedidos) && empty($cancelamentos) && empty($devolucoes) && empty($cortes) && empty($mapas)): ?>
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
