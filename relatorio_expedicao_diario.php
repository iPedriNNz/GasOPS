<?php
/**
 * relatorio_expedicao_diario.php — Relatório Completo da Expedição
 *
 * Roles: admin, expedicao, gestor
 * Exibe: Cortes, Agendamentos, Alterações de Status, Mapas/OTIF, Tons Semanais, Devoluções
 */

require_once 'includes/config.php';
require_once 'includes/relatorio_helpers.php';

// Verificar acesso
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php');
    exit;
}

// ─── Parâmetros de Filtro ──────────────────────────────────────
$data_selecionada = $_GET['data'] ?? date('Y-m-d');
$periodo_tipo = $_GET['periodo'] ?? 'dia'; // dia, semana, mês
$periodo_datas = getPeriodoDatas($periodo_tipo, $data_selecionada);
$data_inicio = $periodo_datas['inicio'];
$data_fim = $periodo_datas['fim'];
$periodo_formatado = formatPeriodo($data_inicio, $data_fim);

// ─── 1. CORTES (enviados, recebidos, em rota) ──────────────────
try {
    $cortes = $pdo->prepare("
        SELECT
            COUNT(CASE WHEN status = 'pendente' THEN 1 END) AS enviados,
            COUNT(CASE WHEN status IN ('carregado', 'recebido') THEN 1 END) AS recebidos,
            COUNT(CASE WHEN status = 'em_rota' THEN 1 END) AS em_rota,
            COUNT(*) AS total
        FROM pedidos_corte
        WHERE DATE(updated_at) BETWEEN ? AND ? AND arquivado = 0
    ");
    $cortes->execute([$data_inicio, $data_fim]);
    $cortes_data = $cortes->fetch();
} catch (Throwable $e) {
    $cortes_data = ['enviados' => 0, 'recebidos' => 0, 'em_rota' => 0, 'total' => 0];
    error_log("Erro ao buscar cortes: " . $e->getMessage());
}

// ─── 2. AGENDAMENTOS (expedição, rota, entregues) ──────────────
try {
    $agendamentos = $pdo->prepare("
        SELECT
            COUNT(CASE WHEN status = 'agendado_expedicao' THEN 1 END) AS agendados_exp,
            COUNT(CASE WHEN status = 'em_rota' THEN 1 END) AS em_rota,
            COUNT(CASE WHEN status = 'entregue' THEN 1 END) AS entregues,
            COUNT(*) AS total
        FROM pedidos
        WHERE DATE(COALESCE(hora_entrega, updated_at, created_at)) BETWEEN ? AND ?
          AND arquivado = 0
    ");
    $agendamentos->execute([$data_inicio, $data_fim]);
    $agendamentos_data = $agendamentos->fetch();
} catch (Throwable $e) {
    $agendamentos_data = ['agendados_exp' => 0, 'em_rota' => 0, 'entregues' => 0, 'total' => 0];
    error_log("Erro ao buscar agendamentos: " . $e->getMessage());
}

// ─── 3. ALTERAÇÕES DE STATUS (audit_log, últimas 50) ───────────
try {
    $alteracoes = $pdo->prepare("
        SELECT
            a.created_at,
            p.numero_pedido,
            p.cliente_nome,
            a.detalhe,
            u.nome AS responsavel,
            u.apelido AS responsavel_apelido
        FROM audit_log a
        LEFT JOIN pedidos p ON a.registro_id = p.id
        LEFT JOIN usuarios u ON a.usuario_id = u.id
        WHERE a.tabela = 'pedidos'
          AND a.acao IN ('status_massa', 'status_manual')
          AND DATE(a.created_at) BETWEEN ? AND ?
        ORDER BY a.created_at DESC
        LIMIT 50
    ");
    $alteracoes->execute([$data_inicio, $data_fim]);
    $alteracoes_list = $alteracoes->fetchAll();
} catch (Throwable $e) {
    $alteracoes_list = [];
    error_log("Erro ao buscar alterações: " . $e->getMessage());
}

// ─── 4. MAPAS COM OTIF ────────────────────────────────────────
try {
    $mapas = $pdo->prepare("
        SELECT
            m.id,
            m.numero_mapa,
            m.rota_id,
            r.nome AS rota_nome,
            m.motorista_id,
            mo.nome AS motorista_nome,
            mo.placa,
            mo.peso_max_kg,
            m.peso_total_kg,
            m.total_entregas,
            m.total_divergencias,
            m.status,
            m.data_entrega,
            m.created_at
        FROM otif_mapas m
        LEFT JOIN rotas r ON m.rota_id = r.id
        LEFT JOIN motoristas mo ON m.motorista_id = mo.id
        WHERE DATE(m.data_entrega) BETWEEN ? AND ?
        ORDER BY m.data_entrega DESC, m.numero_mapa
        LIMIT 100
    ");
    $mapas->execute([$data_inicio, $data_fim]);
    $mapas_list = $mapas->fetchAll();
} catch (Throwable $e) {
    $mapas_list = [];
    error_log("Erro ao buscar mapas: " . $e->getMessage());
}

// ─── 5. TOTALIZAÇÕES DE MAPAS ──────────────────────────────────
try {
    $totalizacoes = $pdo->prepare("
        SELECT
            COUNT(*) AS total_mapas,
            SUM(m.peso_total_kg) AS peso_total,
            SUM(mo.peso_max_kg) AS capacidade_total,
            SUM(m.total_entregas) AS total_entregas,
            SUM(m.total_divergencias) AS total_divergencias
        FROM otif_mapas m
        LEFT JOIN motoristas mo ON m.motorista_id = mo.id
        WHERE DATE(m.data_entrega) BETWEEN ? AND ?
    ");
    $totalizacoes->execute([$data_inicio, $data_fim]);
    $total_data = $totalizacoes->fetch();
} catch (Throwable $e) {
    $total_data = ['total_mapas' => 0, 'peso_total' => 0, 'capacidade_total' => 0];
    error_log("Erro ao buscar totalizações: " . $e->getMessage());
}

// ─── 6. TONS SEMANAIS ──────────────────────────────────────────
try {
    // Para semana da data selecionada
    $timestamp = strtotime($data_selecionada);
    $semana_inicio = strtotime('monday this week', $timestamp);
    $semana_fim = strtotime('sunday this week', $timestamp);

    $tons_semanais = $pdo->prepare("
        SELECT
            DATE(m.data_entrega) AS data,
            ROUND(SUM(m.peso_total_kg) / 1000, 2) AS tons
        FROM otif_mapas m
        WHERE m.data_entrega >= ? AND m.data_entrega <= ?
        GROUP BY DATE(m.data_entrega)
        ORDER BY m.data_entrega
    ");
    $tons_semanais->execute([date('Y-m-d', $semana_inicio), date('Y-m-d', $semana_fim)]);
    $tons_list = $tons_semanais->fetchAll();
} catch (Throwable $e) {
    $tons_list = [];
    error_log("Erro ao buscar tons semanais: " . $e->getMessage());
}

// ─── 7. DEVOLUÇÕES ────────────────────────────────────────────
try {
    $devolucoes = $pdo->prepare("
        SELECT
            c.id,
            c.numero_pedido,
            p.cliente_nome,
            c.tipo,
            c.motivo_outro AS motivo,
            c.status,
            c.created_at,
            c.conferencia_obs
        FROM cancelamentos c
        LEFT JOIN pedidos p ON c.numero_pedido = p.numero_pedido
        WHERE c.tipo IN ('devolucao_total', 'devolucao_parcial')
          AND DATE(c.created_at) BETWEEN ? AND ?
        ORDER BY c.created_at DESC
        LIMIT 50
    ");
    $devolucoes->execute([$data_inicio, $data_fim]);
    $devolucoes_list = $devolucoes->fetchAll();
} catch (Throwable $e) {
    $devolucoes_list = [];
    error_log("Erro ao buscar devoluções: " . $e->getMessage());
}

// Cálculos adicionais
$peso_total = $total_data['peso_total'] ?? 0;
$capacidade_total = $total_data['capacidade_total'] ?? 0;
$aproveitamento_geral = ($capacidade_total > 0) ? round(($peso_total / $capacidade_total) * 100, 1) : 0;
$total_entregas_geral = $total_data['total_entregas'] ?? 0;
$total_divergencias_geral = $total_data['total_divergencias'] ?? 0;
$otif_geral = ($total_entregas_geral > 0)
    ? round((($total_entregas_geral - $total_divergencias_geral) / $total_entregas_geral) * 100, 1)
    : 0;

?>
<?php include 'includes/header.php'; ?>

<main class="max-w-7xl mx-auto px-4 py-6">

    <!-- Cabeçalho com Filtros -->
    <div class="mb-8">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
            <div>
                <h1 class="text-4xl font-bold text-[var(--primary)]">📊 Expedição</h1>
                <p class="text-gray-400 mt-2">Período: <strong><?= htmlspecialchars($periodo_formatado) ?></strong></p>
            </div>

            <!-- Filtros e Botões -->
            <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                <form method="GET" class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                    <input type="date" name="data" value="<?= $data_selecionada ?>"
                           class="px-3 py-2 bg-gray-700 rounded-lg border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">

                    <select name="periodo" class="px-3 py-2 bg-gray-700 rounded-lg border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                        <option value="dia" <?= $periodo_tipo === 'dia' ? 'selected' : '' ?>>Dia</option>
                        <option value="semana" <?= $periodo_tipo === 'semana' ? 'selected' : '' ?>>Semana</option>
                        <option value="mes" <?= $periodo_tipo === 'mes' ? 'selected' : '' ?>>Mês</option>
                    </select>

                    <button type="submit" class="px-4 py-2 bg-[var(--primary)] hover:bg-orange-600 rounded-lg text-white font-medium transition">
                        <i class="fas fa-filter mr-2"></i>Filtrar
                    </button>
                </form>

                <!-- Botão Exportar -->
                <button onclick="exportarRelatorio('csv')" class="px-4 py-2 bg-green-600 hover:bg-green-700 rounded-lg text-white font-medium transition" title="Exportar CSV">
                    <i class="fas fa-download mr-2"></i>CSV
                </button>
                <button onclick="window.print()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 rounded-lg text-white font-medium transition" title="Imprimir/PDF">
                    <i class="fas fa-print mr-2"></i>PDF
                </button>
            </div>
        </div>
    </div>

    <!-- Cards de Resumo -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        <!-- Cortes -->
        <div class="bg-gray-800 border border-gray-700 rounded-lg p-4">
            <p class="text-gray-400 text-sm mb-2"><i class="fas fa-scissors text-red-500 mr-2"></i>Cortes Enviados</p>
            <p class="text-3xl font-bold text-red-400"><?= $cortes_data['enviados'] ?? 0 ?></p>
            <p class="text-xs text-gray-500 mt-2">de <?= $cortes_data['total'] ?? 0 ?> total</p>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-lg p-4">
            <p class="text-gray-400 text-sm mb-2"><i class="fas fa-box text-blue-500 mr-2"></i>Agendados Expedição</p>
            <p class="text-3xl font-bold text-blue-400"><?= $agendamentos_data['agendados_exp'] ?? 0 ?></p>
            <p class="text-xs text-gray-500 mt-2">de <?= $agendamentos_data['total'] ?? 0 ?> pedidos</p>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-lg p-4">
            <p class="text-gray-400 text-sm mb-2"><i class="fas fa-truck text-purple-500 mr-2"></i>Em Rota</p>
            <p class="text-3xl font-bold text-purple-400"><?= $agendamentos_data['em_rota'] ?? 0 ?></p>
            <p class="text-xs text-gray-500 mt-2">saídas do dia</p>
        </div>

        <div class="bg-gray-800 border border-gray-700 rounded-lg p-4">
            <p class="text-gray-400 text-sm mb-2"><i class="fas fa-circle-check text-green-500 mr-2"></i>Entregues</p>
            <p class="text-3xl font-bold text-green-400"><?= $agendamentos_data['entregues'] ?? 0 ?></p>
            <p class="text-xs text-gray-500 mt-2">finalizadas</p>
        </div>
    </div>

    <!-- SEÇÃO: Alterações de Status -->
    <div class="bg-gray-800 border border-gray-700 rounded-lg p-6 mb-8">
        <h2 class="text-xl font-bold text-white mb-4"><i class="fas fa-history text-[var(--primary)] mr-2"></i>Alterações de Status</h2>

        <?php if (!empty($alteracoes_list)): ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-700 border-b border-gray-600">
                        <tr>
                            <th class="text-left px-4 py-3 text-gray-300">Hora</th>
                            <th class="text-left px-4 py-3 text-gray-300">#Pedido</th>
                            <th class="text-left px-4 py-3 text-gray-300">Cliente</th>
                            <th class="text-left px-4 py-3 text-gray-300">Mudança</th>
                            <th class="text-left px-4 py-3 text-gray-300">Responsável</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($alteracoes_list as $alt): ?>
                        <tr class="border-b border-gray-700 hover:bg-gray-750 transition">
                            <td class="px-4 py-3 text-gray-400"><?= formatDateTimePTBR($alt['created_at']) ?></td>
                            <td class="px-4 py-3">
                                <a href="/detalhes_pedido.php?id=<?= htmlspecialchars($alt['numero_pedido']) ?>"
                                   class="text-blue-400 hover:underline font-mono">
                                    #<?= htmlspecialchars($alt['numero_pedido']) ?>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-gray-300"><?= htmlspecialchars(substr($alt['cliente_nome'] ?? '', 0, 30)) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($anterior = extractStatusFromAuditPrevious($alt['detalhe'] ?? '')): ?>
                                    <?php if ($novo = extractStatusFromAudit($alt['detalhe'] ?? '')): ?>
                                        <div class="flex items-center gap-2">
                                            <?= getStatusTag($anterior) ?>
                                            <span class="text-gray-500">→</span>
                                            <?= getStatusTag($novo) ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-gray-500 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-gray-300"><?= htmlspecialchars($alt['responsavel_apelido'] ?? $alt['responsavel'] ?? 'Sistema') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-gray-400 text-center py-6"><i class="fas fa-inbox text-gray-500 mr-2"></i>Nenhuma alteração neste período</p>
        <?php endif; ?>
    </div>

    <!-- SEÇÃO: Mapas e OTIF -->
    <div class="bg-gray-800 border border-gray-700 rounded-lg p-6 mb-8">
        <h2 class="text-xl font-bold text-white mb-4"><i class="fas fa-map text-[var(--primary)] mr-2"></i>Mapas e Carregamentos (OTIF)</h2>

        <?php if (!empty($mapas_list)): ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-700 border-b border-gray-600">
                        <tr>
                            <th class="text-left px-4 py-3 text-gray-300">Mapa</th>
                            <th class="text-left px-4 py-3 text-gray-300">Rota</th>
                            <th class="text-left px-4 py-3 text-gray-300">Motorista</th>
                            <th class="text-right px-4 py-3 text-gray-300">Peso</th>
                            <th class="text-center px-4 py-3 text-gray-300">% Uso</th>
                            <th class="text-center px-4 py-3 text-gray-300">OTIF %</th>
                            <th class="text-center px-4 py-3 text-gray-300">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mapas_list as $mapa): ?>
                        <?php
                            $aproveitamento = calcularAproveitamento($mapa['peso_total_kg'], $mapa['peso_max_kg']);
                            $otif = calcularOTIF($mapa['total_entregas'], $mapa['total_divergencias']);
                        ?>
                        <tr class="border-b border-gray-700 hover:bg-gray-750 transition">
                            <td class="px-4 py-3 font-mono text-[var(--primary)] font-bold">#<?= htmlspecialchars($mapa['numero_mapa']) ?></td>
                            <td class="px-4 py-3 text-gray-300"><?= htmlspecialchars($mapa['rota_nome'] ?? '—') ?></td>
                            <td class="px-4 py-3 text-gray-300">
                                <?= htmlspecialchars($mapa['motorista_nome'] ?? '—') ?>
                                <?php if (!empty($mapa['placa'])): ?>
                                    <span class="text-xs text-gray-500"> (<?= htmlspecialchars($mapa['placa']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right text-gray-300"><?= formatPeso($mapa['peso_total_kg']) ?></td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs <?= $aproveitamento >= 80 ? 'bg-green-900 text-green-300' : ($aproveitamento >= 60 ? 'bg-blue-900 text-blue-300' : 'bg-gray-700 text-gray-300') ?>">
                                    <?= $aproveitamento ?>%
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs <?= $otif >= 95 ? 'bg-green-900 text-green-300' : ($otif >= 85 ? 'bg-yellow-900 text-yellow-300' : 'bg-red-900 text-red-300') ?>">
                                    <?= $otif ?>%
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php if ($mapa['status'] === 'finalizado'): ?>
                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs bg-green-900 text-green-300">
                                        <i class="fas fa-check-circle mr-1"></i>Finalizado
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs bg-blue-900 text-blue-300">
                                        <i class="fas fa-hourglass-end mr-1"></i>Aberto
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Totalizações -->
            <div class="mt-6 pt-6 border-t border-gray-700 grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div>
                    <p class="text-gray-400 text-xs mb-1">Total de Mapas</p>
                    <p class="text-2xl font-bold text-white"><?= $total_data['total_mapas'] ?? 0 ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs mb-1">Peso Total Carregado</p>
                    <p class="text-2xl font-bold text-blue-400"><?= formatPeso($peso_total) ?></p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs mb-1">Aproveitamento Geral</p>
                    <p class="text-2xl font-bold text-green-400"><?= $aproveitamento_geral ?>%</p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs mb-1">OTIF Geral</p>
                    <p class="text-2xl font-bold <?= $otif_geral >= 95 ? 'text-green-400' : 'text-orange-400' ?>"><?= $otif_geral ?>%</p>
                </div>
            </div>

        <?php else: ?>
            <p class="text-gray-400 text-center py-6"><i class="fas fa-inbox text-gray-500 mr-2"></i>Nenhum mapa neste período</p>
        <?php endif; ?>
    </div>

    <!-- SEÇÃO: Tons Semanais -->
    <?php if (!empty($tons_list)): ?>
    <div class="bg-gray-800 border border-gray-700 rounded-lg p-6 mb-8">
        <h2 class="text-xl font-bold text-white mb-4"><i class="fas fa-chart-line text-[var(--primary)] mr-2"></i>Tons Carregados por Dia (Semana)</h2>

        <div class="grid grid-cols-7 gap-2">
            <?php foreach ($tons_list as $ton): ?>
            <div class="bg-gray-700 rounded-lg p-3 text-center">
                <p class="text-xs text-gray-400 mb-2"><?= substr($ton['data'], 5) ?></p>
                <p class="text-lg font-bold text-[var(--primary)]"><?= $ton['tons'] ?> t</p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- SEÇÃO: Devoluções -->
    <?php if (!empty($devolucoes_list)): ?>
    <div class="bg-gray-800 border border-gray-700 rounded-lg p-6">
        <h2 class="text-xl font-bold text-white mb-4"><i class="fas fa-undo text-[var(--primary)] mr-2"></i>Devoluções</h2>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-700 border-b border-gray-600">
                    <tr>
                        <th class="text-left px-4 py-3 text-gray-300">#Pedido</th>
                        <th class="text-left px-4 py-3 text-gray-300">Cliente</th>
                        <th class="text-left px-4 py-3 text-gray-300">Tipo</th>
                        <th class="text-left px-4 py-3 text-gray-300">Status</th>
                        <th class="text-left px-4 py-3 text-gray-300">Data</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($devolucoes_list as $dev): ?>
                    <tr class="border-b border-gray-700 hover:bg-gray-750 transition">
                        <td class="px-4 py-3 font-mono text-blue-400">#<?= htmlspecialchars($dev['numero_pedido']) ?></td>
                        <td class="px-4 py-3 text-gray-300"><?= htmlspecialchars(substr($dev['cliente_nome'] ?? '', 0, 30)) ?></td>
                        <td class="px-4 py-3">
                            <span class="text-xs text-gray-400"><?= $dev['tipo'] === 'devolucao_total' ? 'Total' : 'Parcial' ?></span>
                        </td>
                        <td class="px-4 py-3"><?= getStatusTag($dev['status'], 'devolucao') ?></td>
                        <td class="px-4 py-3 text-gray-400"><?= formatDateTimePTBR($dev['created_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</main>

<!-- Script de Exportação -->
<script>
function exportarRelatorio(formato) {
    const dataInicio = document.querySelector('input[name="data"]').value;
    const periodo = document.querySelector('select[name="periodo"]').value;

    const url = `/api/relatorio_export.php?data=${encodeURIComponent(dataInicio)}&periodo=${encodeURIComponent(periodo)}&formato=${encodeURIComponent(formato)}`;

    if (formato === 'csv') {
        window.location.href = url;
    } else if (formato === 'pdf') {
        window.print();
    }
}
</script>

<!-- Estilos para Impressão/PDF -->
<style media="print">
    @page {
        size: A4;
        margin: 10mm;
    }

    body {
        background: white;
        color: black;
    }

    .nav-item, .no-print {
        display: none !important;
    }

    main {
        max-width: 100%;
    }

    .bg-gray-800 {
        background: white;
        border: 1px solid #ccc;
        break-inside: avoid;
    }

    table {
        page-break-inside: avoid;
    }

    h1, h2 {
        color: black;
    }

    .text-\[\var\(--primary\)\] {
        color: #ff9500 !important;
    }
</style>

<?php include 'includes/footer.php'; ?>
