<?php
/**
 * api/relatorio_export.php — API de Exportação CSV/PDF
 *
 * GET /api/relatorio_export.php?data=YYYY-MM-DD&periodo=dia/semana/mes&formato=csv/pdf
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/relatorio_helpers.php';

// Verificar acesso
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    http_response_code(403);
    die('Acesso negado');
}

// Parâmetros
$data_selecionada = $_GET['data'] ?? date('Y-m-d');
$periodo_tipo = $_GET['periodo'] ?? 'dia';
$formato = $_GET['formato'] ?? 'csv'; // csv ou pdf

// Validar período
$periodo_datas = getPeriodoDatas($periodo_tipo, $data_selecionada);
$data_inicio = $periodo_datas['inicio'];
$data_fim = $periodo_datas['fim'];

// Headers para CSV
if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="relatorio_expedicao_' . date('Ymd_Hi') . '.csv"');
    ob_start();
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM
}

// ─── Coleta dados ──────────────────────────────────────────────

// 1. CORTES
try {
    $cortes = $pdo->prepare("
        SELECT
            COUNT(CASE WHEN status = 'pendente' THEN 1 END) AS enviados,
            COUNT(CASE WHEN status IN ('carregado', 'recebido') THEN 1 END) AS recebidos,
            COUNT(CASE WHEN status = 'em_rota' THEN 1 END) AS em_rota
        FROM pedidos_corte
        WHERE DATE(updated_at) BETWEEN ? AND ? AND arquivado = 0
    ");
    $cortes->execute([$data_inicio, $data_fim]);
    $cortes_data = $cortes->fetch();
} catch (Throwable $e) {
    $cortes_data = ['enviados' => 0, 'recebidos' => 0, 'em_rota' => 0];
}

// 2. AGENDAMENTOS
try {
    $agendamentos = $pdo->prepare("
        SELECT
            COUNT(CASE WHEN status = 'agendado_expedicao' THEN 1 END) AS agendados_exp,
            COUNT(CASE WHEN status = 'em_rota' THEN 1 END) AS em_rota,
            COUNT(CASE WHEN status = 'entregue' THEN 1 END) AS entregues
        FROM pedidos
        WHERE DATE(COALESCE(hora_entrega, updated_at, created_at)) BETWEEN ? AND ?
          AND arquivado = 0
    ");
    $agendamentos->execute([$data_inicio, $data_fim]);
    $agendamentos_data = $agendamentos->fetch();
} catch (Throwable $e) {
    $agendamentos_data = ['agendados_exp' => 0, 'em_rota' => 0, 'entregues' => 0];
}

// 3. MAPAS
try {
    $mapas = $pdo->prepare("
        SELECT
            m.id, m.numero_mapa, r.nome AS rota_nome,
            mo.nome AS motorista_nome, mo.peso_max_kg,
            m.peso_total_kg, m.total_entregas, m.total_divergencias,
            m.status, m.data_entrega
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
}

// 4. TOTALIZAÇÕES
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
}

// ─── Gerar CSV ───────────────────────────────────────────────
if ($formato === 'csv') {
    // Título
    fputcsv($out, ['=== RELATÓRIO DA EXPEDIÇÃO ==='], ';');
    fputcsv($out, ['Período: ' . $data_inicio . ' até ' . $data_fim], ';');
    fputcsv($out, ['Data de Geração: ' . date('d/m/Y H:i')], ';');
    fputcsv($out, [], ';');

    // SEÇÃO: RESUMO
    fputcsv($out, ['RESUMO EXECUTIVO'], ';');
    fputcsv($out, ['Métrica', 'Valor'], ';');
    fputcsv($out, ['Cortes Enviados', $cortes_data['enviados'] ?? 0], ';');
    fputcsv($out, ['Cortes Recebidos', $cortes_data['recebidos'] ?? 0], ';');
    fputcsv($out, ['Cortes em Rota', $cortes_data['em_rota'] ?? 0], ';');
    fputcsv($out, ['Pedidos Agendados Expedição', $agendamentos_data['agendados_exp'] ?? 0], ';');
    fputcsv($out, ['Pedidos em Rota', $agendamentos_data['em_rota'] ?? 0], ';');
    fputcsv($out, ['Pedidos Entregues', $agendamentos_data['entregues'] ?? 0], ';');
    fputcsv($out, ['Total de Mapas', $total_data['total_mapas'] ?? 0], ';');
    fputcsv($out, ['Peso Total Carregado (kg)', number_format($total_data['peso_total'] ?? 0, 2) ], ';');
    fputcsv($out, [], ';');

    // SEÇÃO: DETALHES DE MAPAS
    fputcsv($out, ['DETALHES DOS MAPAS'], ';');
    fputcsv($out, ['Mapa', 'Rota', 'Motorista', 'Peso Total (kg)', 'Peso Máximo (kg)', '% Uso', 'Entregas', 'Divergências', 'OTIF %', 'Status', 'Data'], ';');

    foreach ($mapas_list as $mapa) {
        $aproveitamento = calcularAproveitamento($mapa['peso_total_kg'], $mapa['peso_max_kg']);
        $otif = calcularOTIF($mapa['total_entregas'], $mapa['total_divergencias']);

        fputcsv($out, [
            $mapa['numero_mapa'],
            $mapa['rota_nome'] ?? '—',
            $mapa['motorista_nome'] ?? '—',
            number_format($mapa['peso_total_kg'] ?? 0, 2),
            number_format($mapa['peso_max_kg'] ?? 0, 2),
            $aproveitamento . '%',
            $mapa['total_entregas'] ?? 0,
            $mapa['total_divergencias'] ?? 0,
            $otif . '%',
            ucfirst($mapa['status']),
            $mapa['data_entrega'],
        ], ';');
    }

    $peso_total = $total_data['peso_total'] ?? 0;
    $capacidade_total = $total_data['capacidade_total'] ?? 0;
    $aproveitamento_geral = ($capacidade_total > 0) ? round(($peso_total / $capacidade_total) * 100, 1) : 0;
    $total_entregas_geral = $total_data['total_entregas'] ?? 0;
    $total_divergencias_geral = $total_data['total_divergencias'] ?? 0;
    $otif_geral = ($total_entregas_geral > 0) ? round((($total_entregas_geral - $total_divergencias_geral) / $total_entregas_geral) * 100, 1) : 0;

    fputcsv($out, [], ';');
    fputcsv($out, ['TOTALIZAÇÕES'], ';');
    fputcsv($out, ['Métrica', 'Valor'], ';');
    fputcsv($out, ['Total de Mapas', $total_data['total_mapas'] ?? 0], ';');
    fputcsv($out, ['Peso Total Carregado (kg)', number_format($peso_total, 2)], ';');
    fputcsv($out, ['Capacidade Total (kg)', number_format($capacidade_total, 2)], ';');
    fputcsv($out, ['Aproveitamento Geral (%)', $aproveitamento_geral . '%'], ';');
    fputcsv($out, ['OTIF Geral (%)', $otif_geral . '%'], ';');

    fclose($out);
    ob_end_flush();
    exit;
}

// ─── PDF (via print) ───────────────────────────────────────────
if ($formato === 'pdf') {
    // Redirecionar para página principal que suporta print
    header('Location: /relatorio_expedicao_diario.php?data=' . urlencode($data_selecionada) . '&periodo=' . urlencode($periodo_tipo));
    exit;
}
?>
