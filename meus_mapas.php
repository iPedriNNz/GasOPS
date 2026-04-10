<?php
/**
 * meus_mapas.php - Listagem de mapas para vendedores
 *
 * Mostra todos os mapas com filtro de data (padrão = hoje, D+1)
 * Similar ao OTIF mas simplificado: sem frete, sem edição, read-only
 * Mostra: número mapa, data, motorista, rota, pedidos, divergências
 */
require_once 'includes/config.php';

if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
if ($_SESSION['role'] !== 'vendedor') { header('Location: index.php'); exit; }

$uid = $_SESSION['user_id'];

// ── Função para calcular D+1 (mesmo padrão que otif.php) ──────
function calcFinalizacao(string $data_entrega): string {
    $dow = (int)date('N', strtotime($data_entrega));
    if ($dow === 5) return date('Y-m-d', strtotime($data_entrega . ' +3 days'));
    if ($dow === 6) return date('Y-m-d', strtotime($data_entrega . ' +2 days'));
    return date('Y-m-d', strtotime($data_entrega . ' +1 day'));
}

// Determinar data padrão (hoje para D+1)
$data_hoje = date('Y-m-d');
$data_selecionada = $_GET['data'] ?? $data_hoje;

// Buscar mapas com a data selecionada (ou próximos 7 dias se vazio)
$mapas_stmt = $pdo->prepare("
    SELECT m.id, m.numero_mapa, m.data_entrega, m.status, m.valor_total,
           m.total_entregas, m.total_divergencias,
           rt.nome AS rota_nome,
           mt.nome AS motorista_nome, mt.placa,
           (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id = m.id AND numero_pedido IN
               (SELECT numero_pedido FROM pedidos WHERE vendedor_id = ?)) AS qtd_pedidos_meu,
           (SELECT COUNT(DISTINCT numero_pedido) FROM otif_mapa_pedidos WHERE mapa_id = m.id AND tem_divergencia = 1) AS qtd_div
    FROM otif_mapas m
    LEFT JOIN rotas rt ON m.rota_id = rt.id
    LEFT JOIN motoristas mt ON m.motorista_id = mt.id
    WHERE m.data_entrega = ?
    ORDER BY m.data_entrega DESC, m.id DESC
");
$mapas_stmt->execute([$uid, $data_selecionada]);
$mapas = $mapas_stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>

<div class="max-w-6xl mx-auto">
    <!-- Cabeçalho -->
    <div class="mb-6">
        <h1 class="text-3xl font-bold text-[var(--primary)] mb-2 flex items-center gap-2">
            <i class="fas fa-truck"></i> Meus Mapas de Entrega
        </h1>
        <p class="text-gray-400">Visualize os mapas de entrega e seus pedidos</p>
    </div>

    <!-- Seletor de Data -->
    <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700 mb-6">
        <form method="GET" class="flex gap-4 items-end">
            <div>
                <label class="block text-sm text-gray-400 mb-2 font-bold">
                    <i class="fas fa-calendar mr-2"></i>Data de Entrega
                </label>
                <input type="date" name="data" value="<?= $data_selecionada ?>"
                       class="px-4 py-2 bg-gray-700 border border-gray-600 rounded-xl text-white focus:border-[var(--primary)] focus:outline-none">
            </div>
            <button type="submit" class="btn-primary px-6 py-2 rounded-xl font-bold">
                <i class="fas fa-filter mr-2"></i>Filtrar
            </button>
            <a href="?data=<?= date('Y-m-d') ?>" class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl text-sm font-bold transition">
                <i class="fas fa-calendar-day mr-1"></i>Hoje
            </a>
            <a href="?data=<?= date('Y-m-d', strtotime('-1 day')) ?>" class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl text-sm font-bold transition">
                <i class="fas fa-calendar-minus mr-1"></i>Ontem
            </a>
        </form>
    </div>

    <!-- Resumo -->
    <?php
    $total_mapas = count($mapas);
    $total_entregas = array_sum(array_column($mapas, 'total_entregas'));
    $total_divergencias = array_sum(array_column($mapas, 'qtd_div'));
    ?>
    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 text-center">
            <i class="fas fa-map text-2xl text-orange-400 mb-2 block"></i>
            <p class="text-2xl font-black text-white"><?= $total_mapas ?></p>
            <p class="text-xs text-gray-500">Mapas</p>
        </div>
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 text-center">
            <i class="fas fa-boxes-stacked text-2xl text-blue-400 mb-2 block"></i>
            <p class="text-2xl font-black text-white"><?= $total_entregas ?></p>
            <p class="text-xs text-gray-500">Total de Pedidos</p>
        </div>
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 text-center">
            <i class="fas fa-triangle-exclamation text-2xl text-red-400 mb-2 block"></i>
            <p class="text-2xl font-black text-white"><?= $total_divergencias ?></p>
            <p class="text-xs text-gray-500">Divergências</p>
        </div>
    </div>

    <!-- Grid de Mapas -->
    <?php if (empty($mapas)): ?>
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-16 text-center">
            <i class="fas fa-inbox text-5xl text-gray-600 mb-4"></i>
            <p class="text-gray-400">Nenhum mapa para <?= date('d/m/Y', strtotime($data_selecionada)) ?></p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($mapas as $m):
                $status_cor = $m['status'] === 'finalizado' ? 'text-green-400' : 'text-blue-400';
                $status_bg = $m['status'] === 'finalizado' ? 'bg-green-900/30' : 'bg-blue-900/30';
                $tem_div = (int)($m['qtd_div'] ?? 0) > 0;
            ?>
            <a href="mapas_vendedor.php?id=<?= $m['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
               class="block group">
                <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 hover:border-[var(--primary)]/60 transition-all">
                    <!-- Header -->
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Mapa Número</p>
                            <p class="text-2xl font-black text-[var(--primary)] group-hover:text-orange-400">
                                #<?= htmlspecialchars($m['numero_mapa']) ?>
                            </p>
                        </div>
                        <div class="text-right">
                            <span class="px-3 py-1 rounded-full text-xs font-bold <?= $status_bg . ' ' . $status_cor ?>">
                                <?= $m['status'] === 'finalizado' ? '✅ Finalizado' : '🔵 Em Aberto' ?>
                            </span>
                        </div>
                    </div>

                    <!-- Info principal -->
                    <div class="space-y-3 text-sm mb-4 pb-4 border-b border-gray-700">
                        <div class="flex items-center gap-2 text-gray-400">
                            <i class="fas fa-calendar-day w-4 text-gray-600"></i>
                            <span><?= date('d/m/Y', strtotime($m['data_entrega'])) ?></span>
                        </div>
                        <div class="flex items-center gap-2 text-gray-400">
                            <i class="fas fa-user w-4 text-gray-600"></i>
                            <span><?= htmlspecialchars($m['motorista_nome'] ?? '—') ?></span>
                            <span class="text-xs text-gray-600"><?= htmlspecialchars($m['placa'] ?? '') ?></span>
                        </div>
                        <?php if ($m['rota_nome']): ?>
                        <div class="flex items-center gap-2 text-gray-400">
                            <i class="fas fa-route w-4 text-gray-600"></i>
                            <span><?= htmlspecialchars($m['rota_nome']) ?></span>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Métricas -->
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="bg-gray-900/50 rounded-lg p-3">
                            <p class="text-gray-500 mb-1">Pedidos</p>
                            <p class="text-lg font-bold text-blue-400"><?= $m['total_entregas'] ?></p>
                        </div>
                        <div class="bg-gray-900/50 rounded-lg p-3">
                            <p class="text-gray-500 mb-1">Valor Total</p>
                            <p class="text-lg font-bold text-emerald-400">
                                R$ <?= number_format($m['valor_total'] ?? 0, 2, ',', '.') ?>
                            </p>
                        </div>
                    </div>

                    <!-- Divergências -->
                    <?php if ($tem_div): ?>
                    <div class="mt-3 p-2 bg-red-900/30 border border-red-800/50 rounded-lg">
                        <p class="text-xs text-red-400 font-bold">
                            <i class="fas fa-triangle-exclamation mr-1"></i><?= $m['qtd_div'] ?> divergência<?= $m['qtd_div'] != 1 ? 's' : '' ?>
                        </p>
                    </div>
                    <?php endif; ?>

                    <!-- CTA -->
                    <div class="mt-4 pt-4 border-t border-gray-700">
                        <p class="text-xs text-[var(--primary)] font-bold flex items-center gap-1">
                            Ver Detalhes <i class="fas fa-arrow-right"></i>
                        </p>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
