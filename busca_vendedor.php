<?php
/**
 * busca_vendedor.php - Busca de pedidos e mapas para vendedores
 *
 * Lógica:
 * 1. Busca por número de pedido
 * 2. Se está em um mapa OTIF → mostra card do mapa (clicável → mapas_vendedor.php?id=X)
 * 3. Se não está em mapa, busca agendamento do vendedor logado → mostra card de agendamento
 * 4. Filtro automático por vendedor_id para agendamentos
 */
require_once 'includes/config.php';

if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
if ($_SESSION['role'] !== 'vendedor') { header('Location: index.php'); exit; }

$uid = $_SESSION['user_id'];
$q   = trim($_GET['q'] ?? '');

// ── Limpeza do input ─────────────────────────────────────────
// Remove pontos, hífens e zero à esquerda; aceita variações
$q_clean = preg_replace('/[^\d]/', '', $q);  // Remove tudo que não é dígito
$q_clean = ltrim($q_clean, '0') ?: '0';      // Remove zeros à esquerda

$resultado = null;
$tipo_resultado = null;  // 'mapa' ou 'agendamento' ou null

if (strlen($q_clean) >= 2) {
    // 1. Buscar se está em algum mapa (qualquer mapa, não filtra por vendedor)
    $mapa_stmt = $pdo->prepare("
        SELECT m.id, m.numero_mapa, m.data_entrega, mt.nome AS motorista, mt.placa, r.nome AS rota,
               COUNT(mp.id) AS qtd_pedidos
        FROM otif_mapas m
        LEFT JOIN otif_mapa_pedidos mp ON m.id = mp.mapa_id
        LEFT JOIN motoristas mt ON m.motorista_id = mt.id
        LEFT JOIN rotas r ON m.rota_id = r.id
        WHERE mp.numero_pedido = ? OR mp.numero_pedido = LPAD(?, 6, '0')
        GROUP BY m.id
        LIMIT 1
    ");
    $mapa_stmt->execute([$q_clean, $q_clean]);
    $mapa = $mapa_stmt->fetch(PDO::FETCH_ASSOC);

    if ($mapa) {
        $resultado = $mapa;
        $tipo_resultado = 'mapa';
    } else {
        // 2. Se não está em mapa, buscar agendamento (filtra por vendedor)
        $agen_stmt = $pdo->prepare("
            SELECT 'agendamento' AS tipo, p.id, p.numero_pedido, p.cliente_nome, p.status,
                   r.nome AS rota_nome, p.data_fechamento, 'detalhes_pedido.php' AS link_detalhes
            FROM pedidos p
            LEFT JOIN rotas r ON p.rota_id = r.id
            WHERE (p.numero_pedido = ? OR p.numero_pedido = LPAD(?, 6, '0')) AND p.vendedor_id = ? AND p.arquivado = 0
            LIMIT 1
        ");
        $agen_stmt->execute([$q_clean, $q_clean, $uid]);
        $agendamento = $agen_stmt->fetch(PDO::FETCH_ASSOC);

        if ($agendamento) {
            $resultado = $agendamento;
            $tipo_resultado = 'agendamento';
        }
    }
}

include 'includes/header.php';
?>

<div class="max-w-2xl mx-auto">
    <!-- Cabeçalho -->
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-[var(--primary)] mb-2">Buscar Pedido</h1>
        <p class="text-gray-400">Pesquise por número de pedido para ver mapas e agendamentos</p>
    </div>

    <!-- Form de busca -->
    <div class="bg-gray-800 rounded-2xl p-6 border border-gray-700 mb-6">
        <form method="GET" class="flex gap-3">
            <div class="relative flex-1">
                <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-500"></i>
                <input type="text" name="q" value="<?= htmlspecialchars($q) ?>"
                       placeholder="Digite o número do pedido (ex: 12345)..."
                       autofocus
                       class="w-full pl-10 pr-4 py-3 bg-gray-700 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:border-[var(--primary)] focus:outline-none transition">
            </div>
            <button type="submit" class="btn-primary px-6 py-3 rounded-xl font-bold hover:opacity-90 transition">
                <i class="fas fa-magnifying-glass"></i> Buscar
            </button>
        </form>
    </div>

    <!-- Resultado -->
    <?php if (strlen($q_clean) < 2): ?>
        <!-- Instrução inicial -->
        <div class="bg-gray-800 rounded-2xl p-12 border border-gray-700 text-center">
            <i class="fas fa-inbox text-5xl text-gray-600 mb-4"></i>
            <p class="text-gray-400">Digite o número do pedido para começar a buscar</p>
            <p class="text-sm text-gray-500 mt-2">Formato: 123456 ou 087651 (com ou sem zeros à esquerda, com ou sem pontos)</p>
        </div>
    <?php elseif ($resultado === null): ?>
        <!-- Nenhum resultado -->
        <div class="bg-gray-800 rounded-2xl p-12 border border-gray-700 text-center">
            <i class="fas fa-search text-5xl text-gray-600 mb-4"></i>
            <p class="text-gray-400">Nenhum pedido encontrado para "<?= htmlspecialchars($q) ?>"</p>
            <p class="text-sm text-gray-500 mt-2">Verifique o número e tente novamente</p>
        </div>
    <?php elseif ($tipo_resultado === 'mapa'): ?>
        <!-- Card do Mapa -->
        <a href="mapas_vendedor.php?id=<?= $resultado['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
           class="block group">
            <div class="bg-gradient-to-r from-blue-900/40 to-indigo-900/40 rounded-2xl p-6 border-2 border-blue-700/50 hover:border-blue-500 transition">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <p class="text-sm text-gray-400 mb-1"><i class="fas fa-map mr-2"></i>Mapa</p>
                        <p class="text-3xl font-bold text-blue-400 group-hover:text-blue-300">
                            #<?= htmlspecialchars($resultado['numero_mapa']) ?>
                        </p>
                    </div>
                    <span class="px-4 py-2 bg-blue-700/50 text-blue-300 font-bold rounded-lg text-sm group-hover:bg-blue-600 transition">
                        Ver Detalhes <i class="fas fa-arrow-right ml-2"></i>
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-4 pt-4 border-t border-blue-700/30">
                    <div>
                        <p class="text-xs text-gray-500 mb-1">📅 Data de Entrega</p>
                        <p class="font-bold text-gray-200"><?= date('d/m/Y', strtotime($resultado['data_entrega'])) ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500 mb-1">🚗 Motorista</p>
                        <p class="font-bold text-gray-200"><?= htmlspecialchars($resultado['motorista']) ?></p>
                        <p class="text-xs text-gray-500"><?= htmlspecialchars($resultado['placa'] ?? '—') ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500 mb-1">🛣️ Rota</p>
                        <p class="font-bold text-gray-200"><?= htmlspecialchars($resultado['rota'] ?? '—') ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500 mb-1">📦 Pedidos</p>
                        <p class="font-bold text-gray-200"><?= $resultado['qtd_pedidos'] ?> pedido<?= $resultado['qtd_pedidos'] != 1 ? 's' : '' ?></p>
                    </div>
                </div>
            </div>
        </a>
    <?php elseif ($tipo_resultado === 'agendamento'): ?>
        <!-- Card de Agendamento -->
        <a href="detalhes_pedido.php?id=<?= $resultado['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
           class="block group">
            <div class="bg-gradient-to-r from-yellow-900/40 to-orange-900/40 rounded-2xl p-6 border-2 border-yellow-700/50 hover:border-yellow-500 transition">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <p class="text-sm text-gray-400 mb-1"><i class="fas fa-file-invoice mr-2"></i>Agendamento</p>
                        <p class="text-3xl font-bold text-yellow-400 group-hover:text-yellow-300">
                            #<?= htmlspecialchars($resultado['numero_pedido']) ?>
                        </p>
                    </div>
                    <span class="px-4 py-2 bg-yellow-700/50 text-yellow-300 font-bold rounded-lg text-sm group-hover:bg-yellow-600 transition">
                        Ver Detalhes <i class="fas fa-arrow-right ml-2"></i>
                    </span>
                </div>

                <p class="text-gray-300 mb-4">Cliente: <span class="font-bold"><?= htmlspecialchars($resultado['cliente_nome']) ?></span></p>

                <div class="grid grid-cols-2 gap-4 pt-4 border-t border-yellow-700/30">
                    <div>
                        <p class="text-xs text-gray-500 mb-1">Status</p>
                        <p class="font-bold">
                            <?php
                            $status_map = [
                                'agendado_vendedor' => '📋 Agendado (Vendedor)',
                                'agendado_expedicao' => '📦 Agendado (Expedição)',
                                'em_rota' => '🚚 Em Rota',
                                'entregue' => '✅ Entregue',
                            ];
                            echo $status_map[$resultado['status']] ?? $resultado['status'];
                            ?>
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500 mb-1">Rota</p>
                        <p class="font-bold text-gray-200"><?= htmlspecialchars($resultado['rota_nome'] ?? '—') ?></p>
                    </div>
                    <?php if ($resultado['data_fechamento'] && $resultado['data_fechamento'] != '0000-00-00'): ?>
                    <div>
                        <p class="text-xs text-gray-500 mb-1">Data de Fechamento</p>
                        <p class="font-bold text-gray-200"><?= date('d/m/Y', strtotime($resultado['data_fechamento'])) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </a>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
