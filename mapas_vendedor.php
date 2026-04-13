<?php
/**
 * mapas_vendedor.php - Detalhes do mapa de entrega para vendedor
 *
 * Mostra todos os pedidos do mapa
 * Não mostra: OTIF, % Frete, edição
 */
require_once 'includes/config.php';

if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
if ($_SESSION['role'] !== 'vendedor') { header('Location: index.php'); exit; }

$uid = $_SESSION['user_id'];
$mapa_id = (int)($_GET['id'] ?? 0);

if ($mapa_id <= 0) die("Mapa inválido.");

// Buscar mapa
$mapa_stmt = $pdo->prepare("
    SELECT m.id, m.numero_mapa, m.data_entrega, m.rota_id, m.motorista_id, m.status,
           m.total_entregas, m.total_divergencias,
           rt.nome AS rota_nome, mt.nome AS motorista_nome, mt.placa
    FROM otif_mapas m
    LEFT JOIN rotas rt ON m.rota_id = rt.id
    LEFT JOIN motoristas mt ON m.motorista_id = mt.id
    WHERE m.id = ?
    LIMIT 1
");
$mapa_stmt->execute([$mapa_id]);
$mapa = $mapa_stmt->fetch(PDO::FETCH_ASSOC);

if (!$mapa) die("Mapa não encontrado.");

// Buscar TODOS os pedidos do mapa (não filtra por vendedor)
$pedidos_stmt = $pdo->prepare("
    SELECT mp.id, mp.numero_pedido, mp.cliente_nome, mp.valor_pedido, mp.tem_divergencia,
           p.vendedor_id, p.status AS pedido_status,
           mp.obs_divergencia, om.nome AS motivo_nome,
           u.nome AS vendedor_nome
    FROM otif_mapa_pedidos mp
    LEFT JOIN pedidos p ON mp.numero_pedido = p.numero_pedido
    LEFT JOIN otif_motivos_divergencia om ON mp.motivo_id = om.id
    LEFT JOIN usuarios u ON p.vendedor_id = u.id
    WHERE mp.mapa_id = ?
    ORDER BY mp.id
");
$pedidos_stmt->execute([$mapa_id]);
$pedidos_raw = $pedidos_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calcular número de entrega por cliente
$cliente_entrega = [];
$pedidos = [];
foreach ($pedidos_raw as $p) {
    $cliente = $p['cliente_nome'] ?: '—';
    if (!isset($cliente_entrega[$cliente])) {
        $cliente_entrega[$cliente] = 0;
    }
    $cliente_entrega[$cliente]++;
    $p['numero_entrega'] = $cliente_entrega[$cliente];
    $pedidos[] = $p;
}

$return_url = $_GET['return_url'] ?? 'meus_mapas.php';

include 'includes/header.php';
?>

<div class="max-w-4xl mx-auto">
    <!-- Cabeçalho -->
    <div class="flex justify-between items-start mb-6">
        <div>
            <h1 class="text-3xl font-bold text-[var(--primary)] mb-2">Mapa #<?= htmlspecialchars($mapa['numero_mapa']) ?></h1>
            <p class="text-gray-400">Detalhes da entrega e seus pedidos</p>
        </div>
        <a href="<?= htmlspecialchars($return_url) ?>" class="text-gray-400 hover:text-white flex items-center gap-2 text-sm transition">
            <i class="fas fa-arrow-left"></i> Voltar
        </a>
    </div>

    <!-- Informações do Mapa -->
    <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">📅 Data de Entrega</p>
                <p class="text-lg font-bold"><?= date('d/m/Y', strtotime($mapa['data_entrega'])) ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">🚗 Motorista</p>
                <p class="text-lg font-bold"><?= htmlspecialchars($mapa['motorista_nome'] ?? '—') ?></p>
                <p class="text-xs text-gray-600"><?= htmlspecialchars($mapa['placa'] ?? '—') ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">🛣️ Rota</p>
                <p class="text-lg font-bold"><?= htmlspecialchars($mapa['rota_nome'] ?? '—') ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">Status</p>
                <p class="text-lg font-bold">
                    <?php
                    if ($mapa['status'] === 'finalizado') {
                        echo '<span class="text-green-400"><i class="fas fa-check-circle mr-1"></i>Finalizado</span>';
                    } else {
                        echo '<span class="text-blue-400"><i class="fas fa-truck mr-1"></i>Aberto</span>';
                    }
                    ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Pedidos no Mapa -->
    <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700">
        <h2 class="text-xl font-bold mb-4"><i class="fas fa-box mr-2 text-blue-400"></i>Pedidos no Mapa</h2>

        <?php if (empty($pedidos)): ?>
            <p class="text-gray-500 text-center py-8">Nenhum pedido neste mapa</p>
        <?php else: ?>
            <div class="space-y-3">
                <?php foreach ($pedidos as $p):
                    $tem_divergencia = (int)$p['tem_divergencia'] === 1;
                    $border_class = $tem_divergencia ? 'border-red-700/40 bg-red-950/20' : 'border-gray-700';
                    $status_badge = '';

                    if ($tem_divergencia) {
                        $status_badge = '<span class="px-2 py-1 rounded text-xs font-bold bg-red-900/50 text-red-400"><i class="fas fa-warning mr-1"></i>Com Divergência</span>';
                    } else {
                        $status_badge = '<span class="px-2 py-1 rounded text-xs font-bold bg-emerald-900/50 text-emerald-400"><i class="fas fa-check-circle mr-1"></i>OK</span>';
                    }
                ?>
                <div class="border-2 <?= $border_class ?> rounded-xl p-4">
                    <div class="flex justify-between items-start mb-2">
                        <div>
                            <p class="font-bold text-lg">#<?= htmlspecialchars($p['numero_pedido']) ?></p>
                            <p class="text-sm text-gray-400">
                                <?= htmlspecialchars($p['cliente_nome']) ?>
                                <span class="ml-2 text-xs text-gray-600">
                                    (<?= $p['numero_entrega'] ?>ª entrega)
                                </span>
                            </p>
                        </div>
                        <div class="text-right">
                            <?php echo $status_badge; ?>
                        </div>
                    </div>

                    <div class="flex justify-between items-end pt-2 border-t border-gray-700/40">
                        <div>
                            <p class="text-xs text-gray-500 mb-0.5">Valor</p>
                            <p class="font-bold"><?= $p['valor_pedido'] ? 'R$ ' . number_format($p['valor_pedido'], 2, ',', '.') : '—' ?></p>
                        </div>

                        <?php if ($tem_divergencia): ?>
                        <div class="text-right">
                            <p class="text-xs text-red-400 font-bold mb-0.5">⚠️ DIVERGÊNCIA</p>
                            <p class="text-sm text-red-300"><?= htmlspecialchars($p['motivo_nome'] ?? $p['motivo_outro'] ?? 'Motivo não especificado') ?></p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Resumo -->
            <?php
            $qtd_pedidos = count($pedidos);
            $qtd_divergencias = array_sum(array_map(fn($p) => (int)$p['tem_divergencia'] === 1 ? 1 : 0, $pedidos));
            $valor_total = array_sum(array_map(fn($p) => $p['valor_pedido'] ?? 0, $pedidos));
            ?>
            <div class="mt-6 pt-4 border-t border-gray-700 grid grid-cols-3 gap-4">
                <div class="text-center">
                    <p class="text-xs text-gray-500 mb-1">Total de Pedidos</p>
                    <p class="text-xl font-bold"><?= $qtd_pedidos ?></p>
                </div>
                <div class="text-center">
                    <p class="text-xs text-gray-500 mb-1">Com Divergência</p>
                    <p class="text-xl font-bold <?= $qtd_divergencias > 0 ? 'text-red-400' : 'text-gray-400' ?>">
                        <?= $qtd_divergencias ?>
                    </p>
                </div>
                <div class="text-center">
                    <p class="text-xs text-gray-500 mb-1">Valor Total</p>
                    <p class="text-xl font-bold">R$ <?= number_format($valor_total, 2, ',', '.') ?></p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
