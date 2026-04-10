<?php
/**
 * relatorio_diario_v2.php — Relatório Diário Completo v2 com Melhorias
 * Seções:
 *   1. Cortes (enviados à fábrica, recebidos, em rota)
 *   2. Agendamentos (agendados pela expedição, em rota, todas as movimentações com status log)
 *   3. Mapas OTIF (cadastrados no dia, tabela com motorista/peso/aproveitamento)
 *   4. Meta de Tons Semanais (redistribuição dinâmica)
 *   5. Cancelamentos e Devoluções
 *
 * PDF: botão por seção (?pdf=secao) ou geral (?pdf=geral)
 */
require_once 'includes/config.php';
require_once 'includes/relatorio_helpers.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}

// ════════════════════════════════════════════════════════════════
// FUNÇÕES AUXILIARES
// ════════════════════════════════════════════════════════════════

// Calcular próximo dia útil (segunda-sexta)
function calcularProximoDiaUtil(string $data_base): string {
    $ts = strtotime($data_base);
    $prox_dia = strtotime('+1 day', $ts);
    $dow = (int)date('N', $prox_dia);

    // Se for sábado (6), pula para segunda (adiciona 2 dias)
    if ($dow === 6) {
        $prox_dia = strtotime('+2 days', $prox_dia);
    }
    // Se for domingo (7), pula para segunda (adiciona 1 dia)
    elseif ($dow === 7) {
        $prox_dia = strtotime('+1 day', $prox_dia);
    }

    return date('Y-m-d', $prox_dia);
}

// Helper para data projetada de entrega
function calcularDataProjetada(string $data_fechamento): string {
    $prox_util = calcularProximoDiaUtil($data_fechamento);

    global $DIAS_SEMANA_ABREV;
    $dia = date('d/m', strtotime($prox_util));
    $dia_semana = $DIAS_SEMANA_ABREV[date('l', strtotime($prox_util))] ?? date('D', strtotime($prox_util));

    return $dia . ' ' . $dia_semana;
}

// ════════════════════════════════════════════════════════════════
// INICIALIZAÇÃO E QUERIES
// ════════════════════════════════════════════════════════════════
$data_sel = $_GET['data'] ?? date('Y-m-d');
$data_sel = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_sel) ? $data_sel : date('Y-m-d');
$periodo_tipo = $_GET['periodo'] ?? 'dia';
$data_ant = date('Y-m-d', strtotime($data_sel.' -1 day'));
$data_prx = date('Y-m-d', strtotime($data_sel.' +1 day'));
$data_fmt = date('d/m/Y', strtotime($data_sel));
$is_hoje  = $data_sel === date('Y-m-d');

$dow      = (int)date('N', strtotime($data_sel));
$sem_ini  = date('Y-m-d', strtotime($data_sel.' -'.($dow-1).' days'));
$sem_fim  = date('Y-m-d', strtotime($sem_ini.' +6 days'));

// Calcular próximo dia útil para mostrar nos mapas/pedidos em rota
$prox_dia_util = calcularProximoDiaUtil($data_sel);

$periodo_range = getPeriodoDatas($periodo_tipo, $data_sel);
$data_range_ini = $periodo_range['inicio'];
$data_range_fim = $periodo_range['fim'];

$exportar = $_GET['pdf'] ?? '';
$app_name = file_exists(__DIR__.'/app_name.txt') ? trim(file_get_contents(__DIR__.'/app_name.txt')) : 'Gasômetro Madeiras';
$gerado_em = date('d/m/Y H:i');
$gerado_por = htmlspecialchars($_SESSION['nome'] ?? '');

// ════════════════════════════════════════════════════════════════
// QUERIES
// ════════════════════════════════════════════════════════════════

// ── 1. CORTES ─────────────────────────────────────────────────
$cortes_enviados = $pdo->prepare("
    SELECT pc.*, COALESCE(u.apelido, u.nome, pc.vendedor_nome_manual, '—') AS vend_nome
    FROM pedidos_corte pc
    LEFT JOIN usuarios u ON pc.vendedor_id = u.id
    WHERE pc.tipo = 'PF'
      AND DATE(pc.data_envio_fabrica) = ?
      AND pc.arquivado = 0
    ORDER BY pc.data_envio_fabrica
");
$cortes_enviados->execute([$data_sel]);
$cortes_enviados = $cortes_enviados->fetchAll();

$cortes_recebidos = $pdo->prepare("
    SELECT pc.*, COALESCE(u.apelido, u.nome, pc.vendedor_nome_manual, '—') AS vend_nome,
           CASE WHEN pc.tipo='PF' THEN pc.data_retorno_fabrica ELSE pc.data_chegada_fabrica END AS data_chegada
    FROM pedidos_corte pc
    LEFT JOIN usuarios u ON pc.vendedor_id = u.id
    WHERE (
        (pc.tipo='PF' AND DATE(pc.data_retorno_fabrica) = ?) OR
        (pc.tipo='PJ' AND DATE(pc.data_chegada_fabrica) = ?)
    )
    AND pc.arquivado = 0
    ORDER BY data_chegada
");
$cortes_recebidos->execute([$data_sel, $data_sel]);
$cortes_recebidos = $cortes_recebidos->fetchAll();

$cortes_em_rota = $pdo->prepare("
    SELECT pc.*, COALESCE(u.apelido, u.nome, pc.vendedor_nome_manual, '—') AS vend_nome,
           uc.nome AS carregado_nome
    FROM pedidos_corte pc
    LEFT JOIN usuarios u  ON pc.vendedor_id = u.id
    LEFT JOIN usuarios uc ON pc.carregado_por = uc.id
    WHERE DATE(pc.carregado_em) = ?
      AND pc.arquivado = 0
    ORDER BY pc.carregado_em
");
$cortes_em_rota->execute([$data_sel]);
$cortes_em_rota = $cortes_em_rota->fetchAll();

// ── 2. MOVIMENTAÇÕES COM STATUS LOG ────────────────────────────
// Busca todas as mudanças de status registradas
$status_logs = $pdo->prepare("
    SELECT pl.*, p.numero_pedido, p.cliente_nome, p.status AS status_atual,
           COALESCE(u.apelido, u.nome, '—') AS oper_nome,
           COALESCE(uv.apelido, uv.nome, p.vendedor_id, '—') AS vend_nome
    FROM pedido_logs pl
    JOIN pedidos p ON pl.pedido_id = p.id
    LEFT JOIN usuarios u ON pl.usuario_id = u.id
    LEFT JOIN usuarios uv ON p.vendedor_id = uv.id
    WHERE DATE(pl.created_at) BETWEEN ? AND ?
      AND pl.descricao LIKE '%→%'
    ORDER BY pl.created_at DESC
");
$status_logs->execute([$data_range_ini, $data_range_fim]);
$status_logs = $status_logs->fetchAll();

$movimentacoes = $pdo->prepare("
    SELECT pl.*, p.numero_pedido, p.cliente_nome,
           COALESCE(u.apelido, u.nome, '—') AS oper_nome,
           COALESCE(uv.apelido, uv.nome, p.vendedor_id, '—') AS vend_nome,
           r.nome AS rota_nome
    FROM pedido_logs pl
    JOIN pedidos p ON pl.pedido_id = p.id
    LEFT JOIN usuarios u  ON pl.usuario_id  = u.id
    LEFT JOIN usuarios uv ON p.vendedor_id  = uv.id
    LEFT JOIN rotas r     ON p.rota_id      = r.id
    WHERE DATE(pl.created_at) = ?
    ORDER BY pl.created_at DESC
");
$movimentacoes->execute([$data_sel]);
$movimentacoes = $movimentacoes->fetchAll();

$mov_ag_exped = array_filter($movimentacoes, fn($m) => str_contains($m['descricao'], '→ agendado_expedicao'));
$mov_em_rota  = array_filter($movimentacoes, fn($m) => str_contains($m['descricao'], '→ em_rota'));
$mov_entregue = array_filter($movimentacoes, fn($m) => str_contains($m['descricao'], '→ entregue'));

// ── 3. PEDIDOS EM ROTA HOJE (para calcular data projetada) ──────
$pedidos_em_rota_hoje = $pdo->prepare("
    SELECT p.*, r.nome AS rota_nome,
           COALESCE(u.apelido, u.nome, '—') AS vend_nome
    FROM pedidos p
    LEFT JOIN rotas r    ON p.rota_id = r.id
    LEFT JOIN usuarios u ON p.vendedor_id = u.id
    WHERE p.status = 'em_rota' AND p.data_fechamento = ? AND p.arquivado = 0
    ORDER BY r.nome, p.numero_pedido
");
$pedidos_em_rota_hoje->execute([$data_sel]);
$pedidos_em_rota_hoje = $pedidos_em_rota_hoje->fetchAll();

// ── 4. PEDIDOS PREVISTOS PARA O DIA ───────────────────────────
$pedidos_hoje = $pdo->prepare("
    SELECT p.*, r.nome AS rota_nome,
           COALESCE(u.apelido, u.nome, '—') AS vend_nome
    FROM pedidos p
    LEFT JOIN rotas r    ON p.rota_id = r.id
    LEFT JOIN usuarios u ON p.vendedor_id = u.id
    WHERE p.data_fechamento = ? AND p.arquivado = 0
    ORDER BY r.nome, p.numero_pedido
");
$pedidos_hoje->execute([$data_sel]);
$pedidos_hoje = $pedidos_hoje->fetchAll();

$cnt_ped = ['total'=>0,'entregue'=>0,'em_rota'=>0,'ag_exped'=>0,'ag_vend'=>0,'atrasado'=>0];
foreach ($pedidos_hoje as $p) {
    $cnt_ped['total']++;
    if ($p['status'] === 'entregue') $cnt_ped['entregue']++;
    elseif ($p['status'] === 'em_rota') $cnt_ped['em_rota']++;
    elseif ($p['status'] === 'agendado_expedicao') $cnt_ped['ag_exped']++;
    elseif ($p['status'] === 'agendado_vendedor') $cnt_ped['ag_vend']++;
    if (isAtrasado($p['data_fechamento'], $p['status'])) $cnt_ped['atrasado']++;
}

// ── 5. MAPAS OTIF ──────────────────────────────────────────────
$mapas_dia = $pdo->prepare("
    SELECT m.*, r.nome AS rota_nome,
           COALESCE(u.apelido, u.nome, '—') AS operador_nome,
           mt.nome AS motorista_nome, mt.placa, mt.peso_max_kg
    FROM otif_mapas m
    LEFT JOIN rotas r      ON m.rota_id       = r.id
    LEFT JOIN usuarios u   ON m.usuario_id    = u.id
    LEFT JOIN motoristas mt ON m.motorista_id = mt.id
    WHERE m.data_entrega = ?
    ORDER BY m.created_at
");
try {
    $mapas_dia->execute([$prox_dia_util]);
    $mapas_dia = $mapas_dia->fetchAll();
} catch (Throwable $e) {
    $mapas_dia2 = $pdo->prepare("
        SELECT m.*, r.nome AS rota_nome,
               COALESCE(u.apelido, u.nome, '—') AS operador_nome,
               NULL AS motorista_nome, NULL AS placa, NULL AS peso_max_kg
        FROM otif_mapas m
        LEFT JOIN rotas r    ON m.rota_id    = r.id
        LEFT JOIN usuarios u ON m.usuario_id = u.id
        WHERE m.data_entrega = ?
        ORDER BY m.created_at
    ");
    $mapas_dia2->execute([$prox_dia_util]);
    $mapas_dia = $mapas_dia2->fetchAll();
}

$total_mapas     = count($mapas_dia);
$total_entregas  = array_sum(array_column($mapas_dia, 'total_entregas'));
$total_diverg    = array_sum(array_column($mapas_dia, 'total_divergencias'));
$otif_pct_dia    = $total_entregas > 0 ? round(($total_entregas-$total_diverg)/$total_entregas*100,1) : 0;

$peso_total_carregado = 0;
$capacidade_total     = 0;
foreach ($mapas_dia as $m) {
    $peso_total_carregado += (float)($m['peso_total_kg'] ?? 0);
    $capacidade_total     += (float)($m['peso_max_kg']   ?? 0);
}
$aproveitamento_geral = $capacidade_total > 0 ? round($peso_total_carregado/$capacidade_total*100,1) : null;

// ── DIVERGÊNCIAS CADASTRADAS DO DIA ANTERIOR (D-1) ──
$mapas_dia_anterior = $pdo->prepare("
    SELECT
        SUM(total_entregas) AS entregas,
        SUM(total_divergencias) AS diverg
    FROM otif_mapas
    WHERE data_entrega = ?
");
$mapas_dia_anterior->execute([$data_ant]);
$diverg_anterior = $mapas_dia_anterior->fetch();
$diverg_d1 = $diverg_anterior['diverg'] ?? 0;
$entrega_d1 = $diverg_anterior['entregas'] ?? 0;

// ── 6. META DE TONS SEMANAIS (seg-sex) ────────────────────────
// Usa created_at (data de cadastro) porque queremos registrar quando o mapa foi DECIDIDO
// Mesmo que seja entregue mais tarde (ex: sexta→segunda)
$semana_dados = $pdo->prepare("
    SELECT
        DATE(created_at) AS data_cadastro,
        SUM(total_entregas) AS entregas,
        SUM(total_divergencias) AS diverg,
        COALESCE(SUM(peso_total_kg),0) AS peso_kg
    FROM otif_mapas
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY DATE(created_at)
");
$semana_dados->execute([$sem_ini, date('Y-m-d', strtotime($sem_ini.' +4 days'))]);
$semana_dados = $semana_dados->fetchAll();

$meta_total_tons = 200;
$dias_uteis = 5;

// Calcular realizado de cada dia da semana (usando data de cadastro)
$realizado_por_dia = [];
foreach ($semana_dados as $dia) {
    $realizado_por_dia[$dia['data_cadastro']] = round($dia['peso_kg'] / 1000, 2);
}

// Calcular total acumulado até HOJE (inclusive)
$peso_acumulado = 0;
$dias_processados = 0;
for ($i = 0; $i < 5; $i++) {
    $data_dia = date('Y-m-d', strtotime($sem_ini.' +'.$i.' days'));
    if ($data_dia > date('Y-m-d')) break; // Para no dia atual
    $peso_acumulado += $realizado_por_dia[$data_dia] ?? 0;
    $dias_processados++;
}

// ── 7. CANCELAMENTOS ─────────────────────────────────────────
$canc = $pdo->prepare("
    SELECT ca.*, m.nome AS motivo_nome,
           COALESCE(u.nome, ca.vendedor_nome_manual, '—') AS vendedor_nome
    FROM cancelamentos ca
    LEFT JOIN usuarios u ON ca.vendedor_id = u.id
    LEFT JOIN motivos_cancelamento m ON ca.motivo_id = m.id
    WHERE DATE(ca.data_cadastro) = ? AND ca.arquivado = 0
    ORDER BY ca.data_cadastro DESC
");
$canc->execute([$data_sel]);
$canc_rows = $canc->fetchAll();

$cnt_canc = ['total'=>0,'cancelamentos'=>0,'devolucoes'=>0,'aguardando'=>0,'finalizados'=>0,'valor'=>0];
foreach ($canc_rows as $cr) {
    $cnt_canc['total']++;
    if ($cr['tipo'] === 'cancelamento') $cnt_canc['cancelamentos']++;
    else $cnt_canc['devolucoes']++;
    if ($cr['status'] === 'aguardando_liberacao') $cnt_canc['aguardando']++;
    if (in_array($cr['status'], ['cancelado','devolvido'])) {
        $cnt_canc['finalizados']++;
        $cnt_canc['valor'] += (float)$cr['valor_pedido'];
    }
}

function statusCorte(string $s): string {
    return match($s) {
        'aguardando_envio'       => '<span class="badge bg-orange-700">Ag. Envio</span>',
        'aguardando_fabrica'     => '<span class="badge bg-slate-600">Ag. Retorno</span>',
        'chegou_fabrica'         => '<span class="badge bg-yellow-600 text-black">Chegou</span>',
        'agendado'               => '<span class="badge bg-blue-600">Agendado</span>',
        'liberado_carregamento'  => '<span class="badge bg-cyan-600">Lib. Carga</span>',
        'em_rota'                => '<span class="badge bg-purple-600">Em Rota</span>',
        'carregado'              => '<span class="badge bg-green-600">Entregue</span>',
        default                  => "<span class=\"badge bg-gray-600\">{$s}</span>",
    };
}

function pctBar(float $pct, string $type = 'otif'): string {
    if ($type === 'otif') {
        $cor = $pct >= 95 ? 'bg-green-500' : ($pct >= 85 ? 'bg-yellow-500' : 'bg-red-500');
    } else {
        $cor = $pct > 100 ? 'bg-red-500' : ($pct >= 85 ? 'bg-yellow-500' : 'bg-green-500');
    }
    $w = min(100, $pct);
    return "<div class=\"flex items-center gap-2\">
        <div class=\"flex-1 bg-gray-700 rounded-full h-2\"><div class=\"{$cor} h-2 rounded-full\" style=\"width:{$w}%\"></div></div>
        <span class=\"text-xs font-bold w-12 text-right\">{$pct}%</span>
    </div>";
}

// ════════════════════════════════════════════════════════════════
// PDF EXPORT
// ════════════════════════════════════════════════════════════════
if ($exportar) {
    $secoes_disponiveis = ['cortes','agendamentos','otif','cancelamentos','geral'];
    if (!in_array($exportar, $secoes_disponiveis)) { header('Location: relatorio_diario_v2.php?data='.$data_sel); exit; }
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<title>Relatório Expedição <?= $data_fmt ?><?= $exportar !== 'geral' ? ' — '.ucfirst($exportar) : '' ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
    * { font-family: Arial, sans-serif; }
    body { background: white; color: #1f2937; font-size: 13px; }
    @media print {
        .no-print { display: none !important; }
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .page-break { page-break-before: always; }
    }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #e5e7eb; padding: 7px 10px; font-size: 12px; }
    thead tr { background: #1f2937; color: white; }
    tr:nth-child(even) td { background: #f9fafb; }
    .sec-title { font-size: 14px; font-weight: 900; text-transform: uppercase;
                 color: #ea580c; border-bottom: 3px solid #ea580c;
                 padding-bottom: 6px; margin: 24px 0 12px; }
    .kpi { display: inline-block; padding: 10px 16px; border-radius: 10px;
           border: 1px solid #e5e7eb; text-align: center; min-width: 90px; margin: 4px; }
    .kpi-val { font-size: 22px; font-weight: 900; display: block; }
    .kpi-lbl { font-size: 10px; color: #6b7280; }
    .pct-bar { background: #e5e7eb; border-radius: 4px; height: 8px; overflow: hidden; display: inline-block; width: 60px; vertical-align: middle; }
    .pct-fill { height: 100%; border-radius: 4px; }
</style>
</head>
<body class="p-8 max-w-5xl mx-auto">

<div class="no-print mb-6 flex gap-3 flex-wrap">
    <button onclick="window.print()" class="bg-orange-500 text-white px-6 py-3 rounded-xl font-bold text-sm hover:bg-orange-400">🖨️ Imprimir / Salvar PDF</button>
    <a href="relatorio_diario_v2.php?data=<?= $data_sel ?>" class="bg-gray-200 text-gray-700 px-6 py-3 rounded-xl font-bold text-sm hover:bg-gray-300">← Voltar</a>
</div>

<div style="border-bottom: 4px solid #ea580c; padding-bottom: 12px; margin-bottom: 20px;">
    <h1 style="font-size: 24px; font-weight: 900; color: #ea580c; margin: 0;"><?= htmlspecialchars($app_name) ?> — Relatório Expedição</h1>
    <p style="color: #6b7280; font-size: 12px; margin: 4px 0 0;"><?= $data_fmt ?> · Gerado em <?= $gerado_em ?> por <?= $gerado_por ?></p>
</div>

<?php if ($exportar === 'cortes' || $exportar === 'geral'): ?>
<div>
<p class="sec-title">✂️ Pedidos de Corte</p>

<?php if (!empty($cortes_enviados)): ?>
<p style="font-weight:700;margin:12px 0 6px;color:#374151;">Enviados à Fábrica (<?= count($cortes_enviados) ?>)</p>
<table><thead><tr><th>Nº Pedido</th><th>Cliente</th><th>Tipo</th><th>Vendedor</th><th>Data Envio</th></tr></thead>
<tbody><?php foreach ($cortes_enviados as $c): ?>
<tr><td><strong>#<?= htmlspecialchars($c['numero_pedido']) ?></strong></td>
    <td><?= htmlspecialchars($c['cliente_nome']) ?></td>
    <td><?= $c['tipo'] ?></td>
    <td><?= htmlspecialchars($c['vend_nome']) ?></td>
    <td><?= date('d/m H:i', strtotime($c['data_envio_fabrica'])) ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php else: ?><p style="color:#9ca3af;font-style:italic;margin:6px 0">Nenhum corte enviado à fábrica neste dia.</p><?php endif; ?>

<?php if (!empty($cortes_recebidos)): ?>
<p style="font-weight:700;margin:16px 0 6px;color:#374151;">Recebidos da Fábrica (<?= count($cortes_recebidos) ?>)</p>
<table><thead><tr><th>Nº Pedido</th><th>Cliente</th><th>Tipo</th><th>Vendedor</th><th>Data Chegada</th></tr></thead>
<tbody><?php foreach ($cortes_recebidos as $c): ?>
<tr><td><strong>#<?= htmlspecialchars($c['numero_pedido']) ?></strong></td>
    <td><?= htmlspecialchars($c['cliente_nome']) ?></td>
    <td><?= $c['tipo'] ?></td>
    <td><?= htmlspecialchars($c['vend_nome']) ?></td>
    <td><?= date('d/m', strtotime($c['data_chegada'])) ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php else: ?><p style="color:#9ca3af;font-style:italic;margin:6px 0">Nenhum corte recebido da fábrica neste dia.</p><?php endif; ?>

<?php if (!empty($cortes_em_rota)): ?>
<p style="font-weight:700;margin:16px 0 6px;color:#374151;">Carregados / Em Rota (<?= count($cortes_em_rota) ?>)</p>
<table><thead><tr><th>Nº Pedido</th><th>Cliente</th><th>Tipo</th><th>Vendedor</th><th>Operador</th><th>Hora</th></tr></thead>
<tbody><?php foreach ($cortes_em_rota as $c): ?>
<tr><td><strong>#<?= htmlspecialchars($c['numero_pedido']) ?></strong></td>
    <td><?= htmlspecialchars($c['cliente_nome']) ?></td>
    <td><?= $c['tipo'] ?></td>
    <td><?= htmlspecialchars($c['vend_nome']) ?></td>
    <td><?= htmlspecialchars($c['carregado_nome'] ?? '—') ?></td>
    <td><?= date('H:i', strtotime($c['carregado_em'])) ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php else: ?><p style="color:#9ca3af;font-style:italic;margin:6px 0">Nenhum corte saiu para entrega neste dia.</p><?php endif; ?>
</div>
<?php if ($exportar === 'geral'): ?><div class="page-break"></div><?php endif; ?>
<?php endif; ?>

<?php if ($exportar === 'agendamentos' || $exportar === 'geral'): ?>
<p class="sec-title">📦 Agendamentos com Histórico de Status</p>
<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
    <?php foreach ([
        ['Total Hoje',     $cnt_ped['total'],    '#6b7280'],
        ['Entregues',      $cnt_ped['entregue'], '#16a34a'],
        ['Em Rota',        $cnt_ped['em_rota'],  '#7c3aed'],
        ['Ag. Expedição',  $cnt_ped['ag_exped'], '#2563eb'],
        ['Ag. Vendedor',   $cnt_ped['ag_vend'],  '#d97706'],
        ['Atrasados',      $cnt_ped['atrasado'], '#dc2626'],
    ] as [$lbl, $val, $cor]): ?>
    <div class="kpi"><span class="kpi-val" style="color:<?= $cor ?>"><?= $val ?></span><span class="kpi-lbl"><?= $lbl ?></span></div>
    <?php endforeach; ?>
</div>

<?php if (!empty($status_logs)): ?>
<p style="font-weight:700;margin:12px 0 6px;color:#374151;">Histórico de Mudanças de Status</p>
<table><thead><tr><th>Hora</th><th>Nº Pedido</th><th>Cliente</th><th>Vendedor</th><th>Transição de Status</th><th>Responsável</th></tr></thead>
<tbody><?php foreach ($status_logs as $log):
    preg_match('/(\w+)\s*→\s*(\w+)/', $log['descricao'], $match);
    $de = $match[1] ?? '?';
    $para = $match[2] ?? '?';
?>
<tr><td><?= date('H:i', strtotime($log['created_at'])) ?></td>
    <td><strong>#<?= htmlspecialchars($log['numero_pedido']) ?></strong></td>
    <td><?= htmlspecialchars($log['cliente_nome']) ?></td>
    <td style="font-size:11px"><?= htmlspecialchars($log['vend_nome']) ?></td>
    <td style="font-size:11px"><?php
        // Usar getStatusTag para formatar os status
        $de_tag = getStatusTag($de);
        $para_tag = getStatusTag($para);
        echo strip_tags($de_tag) . ' → ' . strip_tags($para_tag);
    ?></td>
    <td><?= htmlspecialchars($log['oper_nome']) ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php else: ?><p style="color:#9ca3af;font-style:italic">Nenhuma mudança de status registrada.</p><?php endif; ?>

<?php if (!empty($pedidos_em_rota_hoje)): ?>
<p style="font-weight:700;margin:16px 0 6px;color:#374151;">Pedidos em Rota - Data Projetada de Entrega (<?= count($pedidos_em_rota_hoje) ?>)</p>
<table><thead><tr><th>Nº Pedido</th><th>Cliente</th><th>Rota</th><th>Vendedor</th><th>Entrega Projetada</th></tr></thead>
<tbody><?php foreach ($pedidos_em_rota_hoje as $p): ?>
<tr><td><strong>#<?= htmlspecialchars($p['numero_pedido']) ?></strong></td>
    <td><?= htmlspecialchars($p['cliente_nome']) ?></td>
    <td style="font-size:11px"><?= htmlspecialchars($p['rota_nome'] ?? '—') ?></td>
    <td><?= htmlspecialchars($p['vend_nome']) ?></td>
    <td><?= calcularDataProjetada($p['data_fechamento']) ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
<?php if ($exportar === 'geral'): ?><div class="page-break"></div><?php endif; ?>
<?php endif; ?>

<?php if ($exportar === 'otif' || $exportar === 'geral'): ?>
<p class="sec-title">🗺️ Mapas OTIF e Meta de Tons</p>
<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
    <div class="kpi"><span class="kpi-val" style="color:#ea580c"><?= $total_mapas ?></span><span class="kpi-lbl">Mapas</span></div>
    <div class="kpi"><span class="kpi-val" style="color:#16a34a"><?= $total_entregas ?></span><span class="kpi-lbl">Entregas</span></div>
    <div class="kpi"><span class="kpi-val" style="color:#dc2626"><?= $total_diverg ?></span><span class="kpi-lbl">Divergências</span></div>
    <?php $cor_otif = $otif_pct_dia >= 95 ? '#16a34a' : ($otif_pct_dia >= 85 ? '#d97706' : '#dc2626'); ?>
    <div class="kpi"><span class="kpi-val" style="color:<?= $cor_otif ?>"><?= $otif_pct_dia ?>%</span><span class="kpi-lbl">% OTIF</span></div>
    <?php if ($diverg_d1 > 0): ?>
    <div class="kpi"><span class="kpi-val" style="color:#f97316"><?= $diverg_d1 ?></span><span class="kpi-lbl">Diverg. D-1</span></div>
    <?php endif; ?>
    <?php if ($peso_total_carregado > 0): ?>
    <div class="kpi"><span class="kpi-val" style="color:#2563eb"><?= number_format($peso_total_carregado/1000, 2, ',', '.') ?>t</span><span class="kpi-lbl">Peso Total</span></div>
    <?php endif; ?>
</div>

<?php if (!empty($mapas_dia)): ?>
<table>
<thead><tr>
    <th>Nº Mapa</th><th>Rota</th><th>Motorista</th><th>Placa</th>
    <th>Entregas</th><th>Diverg.</th><th>OTIF</th>
    <th>Peso (kg)</th><th>Cap. (kg)</th><th>Aproveit.</th>
    <th>Operador</th>
</tr></thead>
<tbody><?php foreach ($mapas_dia as $m):
    $pct_mapa   = $m['total_entregas']>0 ? round(($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas']*100,1) : 0;
    $cor_m      = $pct_mapa>=95?'#16a34a':($pct_mapa>=85?'#d97706':'#dc2626');
    $peso_m     = (float)($m['peso_total_kg'] ?? 0);
    $cap_m      = (float)($m['peso_max_kg']   ?? 0);
    $ap_m       = $cap_m > 0 ? round($peso_m/$cap_m*100,1) : null;
    $cor_ap_m   = $ap_m === null ? '#6b7280' : ($ap_m>100?'#dc2626':($ap_m>=85?'#d97706':'#16a34a'));
?>
<tr>
    <td><strong>#<?= htmlspecialchars($m['numero_mapa']) ?></strong></td>
    <td><?= htmlspecialchars($m['rota_nome'] ?? '—') ?></td>
    <td><?= htmlspecialchars($m['motorista_nome'] ?? '—') ?></td>
    <td style="font-size:11px"><?= htmlspecialchars($m['placa'] ?? '—') ?></td>
    <td style="text-align:center;font-weight:700;color:#16a34a"><?= $m['total_entregas'] ?></td>
    <td style="text-align:center;font-weight:700;color:#dc2626"><?= $m['total_divergencias'] ?></td>
    <td style="text-align:center;font-weight:700;color:<?= $cor_m ?>"><?= $pct_mapa ?>%</td>
    <td style="text-align:center"><?= $peso_m > 0 ? number_format($peso_m, 0, ',', '.') : '—' ?></td>
    <td style="text-align:center"><?= $cap_m > 0 ? number_format($cap_m, 0, ',', '.') : '—' ?></td>
    <td style="text-align:center">
        <?php if ($ap_m !== null): ?>
        <span style="color:<?= $cor_ap_m ?>;font-weight:700"><?= $ap_m ?>%</span>
        <?php else: ?>—<?php endif; ?>
    </td>
    <td style="font-size:11px"><?= htmlspecialchars($m['operador_nome']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php else: ?><p style="color:#9ca3af;font-style:italic">Nenhum mapa registrado neste dia.</p><?php endif; ?>

<p style="font-weight:700;margin:20px 0 8px;color:#374151;">📊 Meta de Tons Semanais (Seg-Sex)</p>
<table>
<thead><tr><th>Dia</th><th>Meta/Dia (T)</th><th>Realizado (T)</th><th>Meta Acumulada (T)</th></tr></thead>
<tbody>
<?php
$dias_nomes = ['Monday'=>'Seg', 'Tuesday'=>'Ter', 'Wednesday'=>'Qua', 'Thursday'=>'Qui', 'Friday'=>'Sex'];

for ($i = 0; $i < 5; $i++) {
    $data_dia = date('Y-m-d', strtotime($sem_ini.' +'.$i.' days'));
    $dia_nome = $dias_nomes[date('l', strtotime($data_dia))];

    $realizado = $realizado_por_dia[$data_dia] ?? 0;

    // Calcular acumulado ATÉ O DIA ANTERIOR
    $acumulado_anterior = 0;
    for ($j = 0; $j < $i; $j++) {
        $data_anterior = date('Y-m-d', strtotime($sem_ini.' +'.$j.' days'));
        $acumulado_anterior += $realizado_por_dia[$data_anterior] ?? 0;
    }

    // Meta do dia = (200 - acumulado_anterior) / dias_restantes_a_partir_deste_dia
    $dias_restantes_deste = $dias_uteis - $i;
    $meta_dia = ($meta_total_tons - $acumulado_anterior) / $dias_restantes_deste;
    $meta_acumulada = $meta_total_tons - $acumulado_anterior;
?>
<tr>
    <td><?= $dia_nome ?> (<?= date('d/m', strtotime($data_dia)) ?>)</td>
    <td style="text-align:center;font-weight:700"><?= number_format($meta_dia, 2, ',', '.') ?></td>
    <td style="text-align:center;font-weight:700;color:#2563eb"><?= number_format($realizado, 2, ',', '.') ?></td>
    <td style="text-align:center;font-weight:700"><?= number_format($meta_acumulada, 2, ',', '.') ?></td>
</tr>
<?php } ?>
</tbody>
<tfoot><tr style="background:#1f2937;color:white;font-weight:700">
    <td>TOTAL SEMANA</td>
    <td style="text-align:center"><?= number_format($meta_total_tons, 2, ',', '.') ?> T</td>
    <td style="text-align:center;color:#16a34a"><?= number_format($peso_acumulado, 2, ',', '.') ?> T</td>
    <td style="text-align:center;color:#f97316"><strong><?= number_format(max(0, $meta_total_tons - $peso_acumulado), 2, ',', '.') ?> T Restante</strong></td>
</tr></tfoot>
</table>
<?php if ($exportar === 'geral'): ?><div class="page-break"></div><?php endif; ?>
<?php endif; ?>

<?php if ($exportar === 'cancelamentos' || $exportar === 'geral'): ?>
<p class="sec-title">🚫 Devoluções</p>
<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
    <div class="kpi"><span class="kpi-val" style="color:#2563eb"><?= $cnt_canc['devolucoes'] ?></span><span class="kpi-lbl">Devoluções</span></div>
    <div class="kpi"><span class="kpi-val" style="color:#d97706"><?= $cnt_canc['aguardando'] ?></span><span class="kpi-lbl">Aguardando</span></div>
    <div class="kpi"><span class="kpi-val" style="color:#16a34a"><?= $cnt_canc['finalizados'] ?></span><span class="kpi-lbl">Finalizados</span></div>
    <?php if ($cnt_canc['valor'] > 0): ?>
    <div class="kpi"><span class="kpi-val" style="color:#dc2626;font-size:14px">R$ <?= number_format($cnt_canc['valor'],0,',','.') ?></span><span class="kpi-lbl">Valor Finalizado</span></div>
    <?php endif; ?>
</div>
<?php if (!empty($canc_rows)): ?>
<table><thead><tr><th>Hora</th><th>Tipo</th><th>Status</th><th>Nº Pedido</th><th>Cliente</th><th>Vendedor</th><th>Valor</th></tr></thead>
<tbody><?php
$tipo_map = ['devolucao_total'=>['Dev. Total','#2563eb'],'devolucao_parcial'=>['Dev. Parcial','#7c3aed']];
$st_map2  = ['aguardando_liberacao'=>['Aguardando','#d97706'],'aprovado'=>['Aprovado','#2563eb'],'devolvido'=>['Devolvido','#16a34a'],'rejeitado'=>['Rejeitado','#6b7280']];
foreach ($canc_rows as $cr):
    if ($cr['tipo'] === 'cancelamento') continue; // pula cancelamentos
    [$tp_lbl,$tp_cor] = $tipo_map[$cr['tipo']] ?? [$cr['tipo'],'#6b7280'];
    [$st_lbl,$st_cor] = $st_map2[$cr['status']] ?? [$cr['status'],'#6b7280'];
?>
<tr>
    <td><?= date('H:i', strtotime($cr['data_cadastro'])) ?></td>
    <td style="color:<?= $tp_cor ?>;font-weight:700"><?= $tp_lbl ?></td>
    <td style="color:<?= $st_cor ?>;font-weight:700"><?= $st_lbl ?></td>
    <td><strong>#<?= htmlspecialchars($cr['numero_pedido']) ?></strong></td>
    <td><?= htmlspecialchars($cr['cliente_nome']) ?></td>
    <td><?= htmlspecialchars($cr['vendedor_nome']) ?></td>
    <td><?= $cr['valor_pedido']>0 ? 'R$ '.number_format($cr['valor_pedido'],2,',','.') : '—' ?></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php else: ?><p style="color:#9ca3af;font-style:italic">Nenhuma devolução neste dia.</p><?php endif; ?>
<?php endif; ?>

<div style="margin-top:32px;padding-top:12px;border-top:1px solid #e5e7eb;text-align:center;color:#9ca3af;font-size:11px;">
    <?= htmlspecialchars($app_name) ?> · Relatório Expedição · <?= $data_fmt ?> · <?= $gerado_em ?>
</div>
</body></html>
<?php exit; }

include 'includes/header.php'; ?>

<style>
.badge { display:inline-block; font-size:11px; font-weight:700; padding:2px 8px; border-radius:9999px; color:white; }
.sec-card { @apply bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden mb-6; }
</style>

<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-3">
        <h1 class="text-xl font-black text-[var(--primary)] flex items-center gap-2">
            <i class="fas fa-clipboard-list"></i> Relatório Expedição
        </h1>
        <?php if ($is_hoje): ?>
        <span class="bg-green-700/40 text-green-400 text-xs px-3 py-1 rounded-full font-bold border border-green-700">HOJE</span>
        <?php endif; ?>
    </div>
    <div class="flex gap-2">
        <a href="?data=<?= $data_sel ?>&pdf=cortes" target="_blank"
           class="bg-red-700 hover:bg-red-600 text-white px-3 py-2 rounded-lg text-xs font-bold transition">
            📄 Cortes
        </a>
        <a href="?data=<?= $data_sel ?>&pdf=agendamentos" target="_blank"
           class="bg-red-700 hover:bg-red-600 text-white px-3 py-2 rounded-lg text-xs font-bold transition">
            📄 Agendamentos
        </a>
        <a href="?data=<?= $data_sel ?>&pdf=otif" target="_blank"
           class="bg-red-700 hover:bg-red-600 text-white px-3 py-2 rounded-lg text-xs font-bold transition">
            📄 OTIF
        </a>
        <a href="?data=<?= $data_sel ?>&pdf=cancelamentos" target="_blank"
           class="bg-red-700 hover:bg-red-600 text-white px-3 py-2 rounded-lg text-xs font-bold transition">
            📄 Devoluções
        </a>
        <a href="?data=<?= $data_sel ?>&pdf=geral" target="_blank"
           class="bg-orange-700 hover:bg-orange-600 text-white px-4 py-2 rounded-lg text-xs font-bold transition">
            📄 Todos
        </a>
    </div>
</div>

<div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 mb-6">
    <div class="mb-4">
        <label class="text-sm font-bold text-gray-400 mb-2 block">Filtrar por Período</label>
        <form method="GET" class="flex gap-3 items-center flex-wrap">
            <select name="periodo" onchange="this.form.submit()" class="bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-sm focus:border-[var(--primary)] focus:outline-none">
                <option value="dia" <?= $periodo_tipo === 'dia' ? 'selected' : '' ?>>Por Dia</option>
                <option value="semana" <?= $periodo_tipo === 'semana' ? 'selected' : '' ?>>Por Semana</option>
                <option value="mes" <?= $periodo_tipo === 'mes' ? 'selected' : '' ?>>Por Mês</option>
            </select>

            <?php if ($periodo_tipo === 'dia'): ?>
            <input type="date" name="data" value="<?= $data_sel ?>"
                   class="bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-sm focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-4 py-2 rounded-lg text-sm font-bold">
                <i class="fas fa-search"></i>
            </button>
            <?php elseif ($periodo_tipo === 'semana'): ?>
            <input type="date" name="data" value="<?= $data_sel ?>"
                   class="bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-sm focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-4 py-2 rounded-lg text-sm font-bold">
                <i class="fas fa-search"></i>
            </button>
            <span class="text-gray-400 text-sm">Semana de <?= date('d/m', strtotime($data_range_ini)) ?> a <?= date('d/m', strtotime($data_range_fim)) ?></span>
            <?php else: ?>
            <input type="month" name="data" value="<?= date('Y-m', strtotime($data_sel)) ?>"
                   class="bg-gray-700 border border-gray-600 rounded-lg px-4 py-2 text-sm focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-4 py-2 rounded-lg text-sm font-bold">
                <i class="fas fa-search"></i>
            </button>
            <span class="text-gray-400 text-sm"><?= date('F/Y', strtotime($data_sel)) ?></span>
            <?php endif; ?>
        </form>
    </div>

    <div class="flex items-center gap-3">
        <a href="?data=<?= $data_ant ?>&periodo=<?= $periodo_tipo ?>" class="bg-gray-700 hover:bg-gray-600 px-4 py-2.5 rounded-lg text-sm font-bold transition">
            <i class="fas fa-chevron-left"></i>
        </a>
        <span class="text-gray-300 text-sm">
            <?php if ($periodo_tipo === 'dia'): ?>
                <?= $data_fmt ?>
            <?php elseif ($periodo_tipo === 'semana'): ?>
                Semana de <?= date('d/m/Y', strtotime($data_range_ini)) ?> a <?= date('d/m/Y', strtotime($data_range_fim)) ?>
            <?php else: ?>
                <?= date('F/Y', strtotime($data_sel)) ?>
            <?php endif; ?>
        </span>
        <a href="?data=<?= $data_prx ?>&periodo=<?= $periodo_tipo ?>" <?= $data_prx > date('Y-m-d') ? 'style="opacity:.3;pointer-events:none"' : '' ?>
           class="bg-gray-700 hover:bg-gray-600 px-4 py-2.5 rounded-lg text-sm font-bold transition">
            <i class="fas fa-chevron-right"></i>
        </a>
    </div>
</div>

<div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-gray-700 flex justify-between items-center">
        <h2 class="font-bold text-lg flex items-center gap-2"><i class="fas fa-cut text-yellow-400"></i> Pedidos de Corte</h2>
        <a href="?data=<?= $data_sel ?>&pdf=cortes" target="_blank"
           class="text-xs bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
    </div>
    <div class="p-5 space-y-5">
        <div class="grid grid-cols-3 gap-3">
            <?php foreach ([
                ['Enviados à Fábrica', count($cortes_enviados), 'text-orange-400', 'fa-truck-arrow-right'],
                ['Recebidos',          count($cortes_recebidos),'text-blue-400',   'fa-box-open'],
                ['Carregados/Rota',    count($cortes_em_rota),  'text-green-400',  'fa-truck'],
            ] as [$l,$v,$c,$i]): ?>
            <div class="bg-gray-700/50 rounded-xl p-4 text-center">
                <i class="fas <?= $i ?> <?= $c ?> text-2xl mb-1"></i>
                <p class="text-2xl font-black <?= $c ?>"><?= $v ?></p>
                <p class="text-gray-500 text-xs mt-0.5"><?= $l ?></p>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($cortes_enviados)): ?>
        <div>
            <h3 class="text-sm font-bold text-orange-400 mb-2"><i class="fas fa-truck-arrow-right mr-1"></i>Enviados à Fábrica (<?= count($cortes_enviados) ?>)</h3>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr><th class="p-2.5 text-left">Nº Pedido</th><th class="p-2.5 text-left">Cliente</th><th class="p-2.5 text-center">Tipo</th><th class="p-2.5 text-left">Vendedor</th><th class="p-2.5 text-center">Hora</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php foreach ($cortes_enviados as $c): ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 font-bold"><a href="detalhes_pedido_corte.php?id=<?= $c['id'] ?>" class="text-blue-400 hover:underline">#<?= htmlspecialchars($c['numero_pedido']) ?></a></td>
                    <td class="p-2.5"><?= htmlspecialchars($c['cliente_nome']) ?></td>
                    <td class="p-2.5 text-center"><span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $c['tipo']==='PF'?'bg-purple-700':'bg-blue-700' ?> text-white"><?= $c['tipo'] ?></span></td>
                    <td class="p-2.5 text-gray-400 text-xs"><?= htmlspecialchars($c['vend_nome']) ?></td>
                    <td class="p-2.5 text-center text-gray-400 text-xs"><?= date('H:i', strtotime($c['data_envio_fabrica'])) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <?php else: ?>
        <p class="text-gray-600 text-sm italic">Nenhum corte enviado à fábrica neste dia.</p>
        <?php endif; ?>

        <?php if (!empty($cortes_recebidos)): ?>
        <div>
            <h3 class="text-sm font-bold text-blue-400 mb-2"><i class="fas fa-box-open mr-1"></i>Recebidos da Fábrica (<?= count($cortes_recebidos) ?>)</h3>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr><th class="p-2.5 text-left">Nº Pedido</th><th class="p-2.5 text-left">Cliente</th><th class="p-2.5 text-center">Tipo</th><th class="p-2.5 text-left">Vendedor</th><th class="p-2.5 text-center">Data</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php foreach ($cortes_recebidos as $c): ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 font-bold"><a href="detalhes_pedido_corte.php?id=<?= $c['id'] ?>" class="text-blue-400 hover:underline">#<?= htmlspecialchars($c['numero_pedido']) ?></a></td>
                    <td class="p-2.5"><?= htmlspecialchars($c['cliente_nome']) ?></td>
                    <td class="p-2.5 text-center"><span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $c['tipo']==='PF'?'bg-purple-700':'bg-blue-700' ?> text-white"><?= $c['tipo'] ?></span></td>
                    <td class="p-2.5 text-gray-400 text-xs"><?= htmlspecialchars($c['vend_nome']) ?></td>
                    <td class="p-2.5 text-center text-gray-400 text-xs"><?= date('d/m', strtotime($c['data_chegada'])) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <?php else: ?>
        <p class="text-gray-600 text-sm italic">Nenhum corte recebido da fábrica neste dia.</p>
        <?php endif; ?>

        <?php if (!empty($cortes_em_rota)): ?>
        <div>
            <h3 class="text-sm font-bold text-green-400 mb-2"><i class="fas fa-truck mr-1"></i>Carregados / Saíram para Entrega (<?= count($cortes_em_rota) ?>)</h3>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr><th class="p-2.5 text-left">Nº Pedido</th><th class="p-2.5 text-left">Cliente</th><th class="p-2.5 text-center">Tipo</th><th class="p-2.5 text-left">Vendedor</th><th class="p-2.5 text-left">Operador</th><th class="p-2.5 text-center">Hora</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php foreach ($cortes_em_rota as $c): ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 font-bold"><a href="detalhes_pedido_corte.php?id=<?= $c['id'] ?>" class="text-blue-400 hover:underline">#<?= htmlspecialchars($c['numero_pedido']) ?></a></td>
                    <td class="p-2.5"><?= htmlspecialchars($c['cliente_nome']) ?></td>
                    <td class="p-2.5 text-center"><span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $c['tipo']==='PF'?'bg-purple-700':'bg-blue-700' ?> text-white"><?= $c['tipo'] ?></span></td>
                    <td class="p-2.5 text-gray-400 text-xs"><?= htmlspecialchars($c['vend_nome']) ?></td>
                    <td class="p-2.5 text-gray-400 text-xs"><?= htmlspecialchars($c['carregado_nome'] ?? '—') ?></td>
                    <td class="p-2.5 text-center text-gray-400 text-xs"><?= date('H:i', strtotime($c['carregado_em'])) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <?php else: ?>
        <p class="text-gray-600 text-sm italic">Nenhum corte saiu para entrega neste dia.</p>
        <?php endif; ?>
    </div>
</div>

<div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-gray-700 flex justify-between items-center">
        <h2 class="font-bold text-lg flex items-center gap-2"><i class="fas fa-boxes-stacking text-blue-400"></i> Agendamentos com Histórico de Status</h2>
        <a href="?data=<?= $data_sel ?>&pdf=agendamentos" target="_blank"
           class="text-xs bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
    </div>
    <div class="p-5 space-y-5">
        <div class="grid grid-cols-3 sm:grid-cols-6 gap-3">
            <?php foreach ([
                ['Total Hoje',    $cnt_ped['total'],    'text-white',      'fa-list'],
                ['Entregues',     $cnt_ped['entregue'], 'text-green-400',  'fa-circle-check'],
                ['Em Rota',       $cnt_ped['em_rota'],  'text-purple-400', 'fa-truck'],
                ['Ag. Expedição', $cnt_ped['ag_exped'], 'text-blue-400',   'fa-box'],
                ['Ag. Vendedor',  $cnt_ped['ag_vend'],  'text-yellow-400', 'fa-file-pen'],
                ['Atrasados',     $cnt_ped['atrasado'], 'text-red-400',    'fa-circle-exclamation'],
            ] as [$l,$v,$c,$i]): ?>
            <div class="bg-gray-700/50 rounded-xl p-3 text-center">
                <i class="fas <?= $i ?> <?= $c ?> text-xl mb-1"></i>
                <p class="text-xl font-black <?= $c ?>"><?= $v ?></p>
                <p class="text-gray-500 text-xs mt-0.5"><?= $l ?></p>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($status_logs)): ?>
        <div>
            <h3 class="text-sm font-bold text-gray-300 mb-2"><i class="fas fa-history mr-1 text-[var(--primary)]"></i>Histórico de Mudanças de Status (<?= count($status_logs) ?>)</h3>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr><th class="p-2.5 text-left">Hora</th><th class="p-2.5 text-left">Pedido</th><th class="p-2.5 text-left">Cliente</th><th class="p-2.5 text-left">Vendedor</th><th class="p-2.5 text-left">Transição</th><th class="p-2.5 text-left">Responsável</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php foreach ($status_logs as $log):
                    preg_match('/(\w+)\s*→\s*(\w+)/', $log['descricao'], $match);
                    $de = $match[1] ?? '?';
                    $para = $match[2] ?? '?';
                ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 text-gray-400 text-xs"><?= date('H:i', strtotime($log['created_at'])) ?></td>
                    <td class="p-2.5 font-bold"><a href="detalhes_pedido.php?id=<?= $log['pedido_id'] ?>" class="text-blue-400 hover:underline">#<?= htmlspecialchars($log['numero_pedido']) ?></a></td>
                    <td class="p-2.5 text-sm"><?= htmlspecialchars($log['cliente_nome']) ?></td>
                    <td class="p-2.5 text-xs text-gray-400"><?= htmlspecialchars($log['vend_nome']) ?></td>
                    <td class="p-2.5 text-xs"><?= getStatusTag($de) ?> <span class="text-gray-400">→</span> <?= getStatusTag($para) ?></td>
                    <td class="p-2.5 text-xs text-gray-400"><?= htmlspecialchars($log['oper_nome']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <?php else: ?>
        <p class="text-gray-600 text-sm italic">Nenhuma mudança de status registrada.</p>
        <?php endif; ?>

        <?php if (!empty($pedidos_em_rota_hoje)): ?>
        <div>
            <h3 class="text-sm font-bold text-gray-300 mb-2"><i class="fas fa-calendar-day mr-1 text-[var(--primary)]"></i>Pedidos em Rota - Data Projetada de Entrega: <?= date('d/m (D)', strtotime($prox_dia_util)) ?> (<?= count($pedidos_em_rota_hoje) ?>)</h3>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr><th class="p-2.5 text-left">Nº Pedido</th><th class="p-2.5 text-left">Cliente</th><th class="p-2.5 text-left">Rota</th><th class="p-2.5 text-left">Vendedor</th><th class="p-2.5 text-center">Entrega Projetada</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php foreach ($pedidos_em_rota_hoje as $p): ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 font-bold"><a href="detalhes_pedido.php?id=<?= $p['id'] ?>" class="text-blue-400 hover:underline">#<?= htmlspecialchars($p['numero_pedido']) ?></a></td>
                    <td class="p-2.5"><?= htmlspecialchars($p['cliente_nome']) ?></td>
                    <td class="p-2.5 text-xs text-gray-400"><?= htmlspecialchars($p['rota_nome'] ?? '—') ?></td>
                    <td class="p-2.5 text-xs text-gray-400"><?= htmlspecialchars($p['vend_nome']) ?></td>
                    <td class="p-2.5 text-center"><span class="text-xs font-bold px-2 py-0.5 rounded-full bg-green-600 text-white"><?= calcularDataProjetada($p['data_fechamento']) ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-gray-700 flex justify-between items-center">
        <h2 class="font-bold text-lg flex items-center gap-2"><i class="fas fa-map-marked-alt text-emerald-400"></i> Mapas OTIF para <?= date('d/m (D)', strtotime($prox_dia_util)) ?></h2>
        <a href="?data=<?= $data_sel ?>&pdf=otif" target="_blank"
           class="text-xs bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
    </div>
    <div class="p-5 space-y-5">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <?php
            $cor_otif_cls = $otif_pct_dia >= 95 ? 'text-green-400' : ($otif_pct_dia >= 85 ? 'text-yellow-400' : 'text-red-400');
            $kpis_otif = [
                ['Mapas',       $total_mapas,    'text-white',          'fa-map'],
                ['Entregas',    $total_entregas, 'text-green-400',      'fa-circle-check'],
                ['Divergências',$total_diverg,   'text-red-400',        'fa-triangle-exclamation'],
                ['% OTIF',      $otif_pct_dia.'%',$cor_otif_cls,        'fa-chart-line'],
            ];
            if ($diverg_d1 > 0)
                $kpis_otif[] = ['Diverg. D-1', $diverg_d1, 'text-orange-400', 'fa-history'];
            if ($peso_total_carregado > 0)
                $kpis_otif[] = ['Peso Total', number_format($peso_total_carregado/1000,2,',','.').'t', 'text-blue-400', 'fa-weight-hanging'];
            if ($aproveitamento_geral !== null) {
                $cor_ap_cls = $aproveitamento_geral > 100 ? 'text-red-400' : ($aproveitamento_geral >= 85 ? 'text-yellow-400' : 'text-green-400');
                $kpis_otif[] = ['Aproveit.', $aproveitamento_geral.'%', $cor_ap_cls, 'fa-percent'];
            }
            foreach ($kpis_otif as [$l,$v,$c,$i]): ?>
            <div class="bg-gray-700/50 rounded-xl p-3 text-center">
                <i class="fas <?= $i ?> <?= $c ?> text-xl mb-1"></i>
                <p class="text-xl font-black <?= $c ?>"><?= $v ?></p>
                <p class="text-gray-500 text-xs mt-0.5"><?= $l ?></p>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($mapas_dia)): ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr>
                        <th class="p-2.5 text-left">Nº Mapa</th>
                        <th class="p-2.5 text-left">Rota</th>
                        <th class="p-2.5 text-left">Motorista</th>
                        <th class="p-2.5 text-center">Entregas</th>
                        <th class="p-2.5 text-center">Diverg.</th>
                        <th class="p-2.5 text-center">OTIF</th>
                        <th class="p-2.5 text-right">Peso (kg)</th>
                        <th class="p-2.5 text-right">Cap. (kg)</th>
                        <th class="p-2.5 text-left" style="min-width:120px">Aproveit.</th>
                        <th class="p-2.5 text-left">Operador</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php
                $tot_peso_cap = 0;
                foreach ($mapas_dia as $m):
                    $pct_m  = $m['total_entregas']>0 ? round(($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas']*100,1) : 0;
                    $cor_m  = $pct_m>=95?'text-green-400':($pct_m>=85?'text-yellow-400':'text-red-400');
                    $peso_m = (float)($m['peso_total_kg'] ?? 0);
                    $cap_m  = (float)($m['peso_max_kg']   ?? 0);
                    $ap_m   = $cap_m > 0 ? round($peso_m/$cap_m*100,1) : null;
                    $cor_ap = $ap_m === null ? '' : ($ap_m>100?'text-red-400':($ap_m>=85?'text-yellow-400':'text-green-400'));
                    $tot_peso_cap += $cap_m;
                ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 font-bold text-[var(--primary)]">#<?= htmlspecialchars($m['numero_mapa']) ?></td>
                    <td class="p-2.5 text-sm"><?= htmlspecialchars($m['rota_nome'] ?? '—') ?></td>
                    <td class="p-2.5 text-xs text-gray-300">
                        <?= htmlspecialchars($m['motorista_nome'] ?? '—') ?>
                        <?php if ($m['placa']): ?><br><span class="text-gray-500"><?= htmlspecialchars($m['placa']) ?></span><?php endif; ?>
                    </td>
                    <td class="p-2.5 text-center font-bold text-green-400"><?= $m['total_entregas'] ?></td>
                    <td class="p-2.5 text-center font-bold text-red-400"><?= $m['total_divergencias'] ?></td>
                    <td class="p-2.5 text-center font-bold <?= $cor_m ?>"><?= $pct_m ?>%</td>
                    <td class="p-2.5 text-right text-sm"><?= $peso_m>0 ? number_format($peso_m,0,',','.') : '—' ?></td>
                    <td class="p-2.5 text-right text-sm text-gray-400"><?= $cap_m>0 ? number_format($cap_m,0,',','.') : '—' ?></td>
                    <td class="p-2.5"><?= $ap_m !== null ? pctBar($ap_m, 'peso') : '<span class="text-gray-600 text-xs">—</span>' ?></td>
                    <td class="p-2.5 text-xs text-gray-400"><?= htmlspecialchars($m['operador_nome']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if ($capacidade_total > 0): ?>
                <tfoot class="bg-gray-700/60 font-bold">
                    <tr>
                        <td colspan="3" class="p-2.5 text-sm">TOTAL DO DIA</td>
                        <td class="p-2.5 text-center text-green-400"><?= $total_entregas ?></td>
                        <td class="p-2.5 text-center text-red-400"><?= $total_diverg ?></td>
                        <td class="p-2.5 text-center <?= $cor_otif_cls ?>"><?= $otif_pct_dia ?>%</td>
                        <td class="p-2.5 text-right text-blue-400"><?= number_format($peso_total_carregado,0,',','.') ?></td>
                        <td class="p-2.5 text-right text-gray-400"><?= number_format($capacidade_total,0,',','.') ?></td>
                        <td class="p-2.5"><?= $aproveitamento_geral !== null ? pctBar($aproveitamento_geral,'peso') : '—' ?></td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?php else: ?>
        <p class="text-gray-600 text-sm italic">Nenhum mapa OTIF registrado neste dia.</p>
        <?php endif; ?>

            <h3 class="text-sm font-bold text-gray-300 mb-3 flex items-center gap-2">
                <i class="fas fa-chart-bar text-[var(--primary)]"></i>
                Meta de Tons Semanais (Seg-Sex) — <?= date('d/m', strtotime($sem_ini)) ?> a <?= date('d/m', strtotime(date('Y-m-d', strtotime($sem_ini.' +4 days')))) ?>
            </h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-700/60 text-xs text-gray-400">
                        <tr><th class="p-2.5 text-left">Dia</th><th class="p-2.5 text-center">Meta Base/Dia (t)</th><th class="p-2.5 text-center">Realizado (t)</th><th class="p-2.5 text-center">Meta Restante/Dia (t)</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700">
                    <?php
                    $dias_nomes = ['Monday'=>'Seg', 'Tuesday'=>'Ter', 'Wednesday'=>'Qua', 'Thursday'=>'Qui', 'Friday'=>'Sex'];

                    for ($i = 0; $i < 5; $i++) {
                        $data_dia = date('Y-m-d', strtotime($sem_ini.' +'.$i.' days'));
                        $dia_nome = $dias_nomes[date('l', strtotime($data_dia))];

                        $realizado = $realizado_por_dia[$data_dia] ?? 0;

                        // Calcular acumulado ATÉ O DIA ANTERIOR (não incluindo hoje)
                        $acumulado_anterior = 0;
                        for ($j = 0; $j < $i; $j++) {
                            $data_anterior = date('Y-m-d', strtotime($sem_ini.' +'.$j.' days'));
                            $acumulado_anterior += $realizado_por_dia[$data_anterior] ?? 0;
                        }

                        // Meta do dia = (200 - acumulado_anterior) / dias_restantes_a_partir_deste_dia
                        $dias_restantes_deste = $dias_uteis - $i;
                        $meta_dia = ($meta_total_tons - $acumulado_anterior) / $dias_restantes_deste;

                        $status_cor = $realizado >= $meta_dia ? 'text-green-400' : 'text-yellow-400';
                    ?>
                    <tr class="hover:bg-gray-700/30">
                        <td class="p-2.5 font-bold"><?= $dia_nome ?> (<?= date('d/m', strtotime($data_dia)) ?>)</td>
                        <td class="p-2.5 text-center font-semibold"><?= number_format($meta_dia, 2, ',', '.') ?></td>
                        <td class="p-2.5 text-center font-bold <?= $status_cor ?>"><?= number_format($realizado, 2, ',', '.') ?></td>
                        <td class="p-2.5 text-center font-semibold" title="Meta acumulada: você pode carregar neste e nos próximos dias"><?= number_format(max(0, $meta_total_tons - $acumulado_anterior), 2, ',', '.') ?></td>
                    </tr>
                    <?php } ?>
                    </tbody>
                    <tfoot class="bg-gray-700/60 font-bold">
                        <tr>
                            <td class="p-2.5">TOTAL SEMANA</td>
                            <td class="p-2.5 text-center text-blue-400"><?= number_format($meta_total_tons, 2, ',', '.') ?> T</td>
                            <td class="p-2.5 text-center text-green-400"><?= number_format($peso_acumulado, 2, ',', '.') ?> T</td>
                            <td class="p-2.5 text-center text-orange-400 font-bold"><span title="Tons faltando para atingir meta de 200T semanais"><?= number_format(max(0, $meta_total_tons - $peso_acumulado), 2, ',', '.') ?> T Restante</span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-gray-700 flex justify-between items-center">
        <h2 class="font-bold text-lg flex items-center gap-2"><i class="fas fa-ban text-red-400"></i> Devoluções</h2>
        <a href="?data=<?= $data_sel ?>&pdf=cancelamentos" target="_blank"
           class="text-xs bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
    </div>
    <div class="p-5">
        <div class="grid grid-cols-3 sm:grid-cols-6 gap-3 mb-5">
            <?php foreach ([
                ['Total',         $cnt_canc['devolucoes'],      'text-white',     'fa-list'],
                ['Devoluções',    $cnt_canc['devolucoes'],      'text-blue-400',  'fa-rotate-left'],
                ['Aguardando',    $cnt_canc['aguardando'],      'text-yellow-400','fa-clock'],
                ['Finalizados',   $cnt_canc['finalizados'],     'text-green-400', 'fa-check-double'],
                ['Valor',         'R$ '.number_format($cnt_canc['valor'],0,',','.'), 'text-red-300','fa-dollar-sign'],
            ] as [$l,$v,$c,$i]): ?>
            <div class="bg-gray-700/50 rounded-xl p-3 text-center">
                <i class="fas <?= $i ?> <?= $c ?> text-xl mb-1"></i>
                <p class="text-lg font-black <?= $c ?>"><?= $v ?></p>
                <p class="text-gray-500 text-xs mt-0.5"><?= $l ?></p>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($canc_rows)): ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-700/60 text-xs text-gray-400">
                    <tr><th class="p-2.5 text-left">Hora</th><th class="p-2.5 text-left">Tipo</th><th class="p-2.5 text-left">Status</th><th class="p-2.5 text-left">Nº Pedido</th><th class="p-2.5 text-left">Cliente</th><th class="p-2.5 text-left">Vendedor</th><th class="p-2.5 text-right">Valor</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                <?php
                $tipo_m = ['devolucao_total'=>['Dev. Total','bg-blue-700'],'devolucao_parcial'=>['Dev. Parcial','bg-purple-700']];
                $st_m   = ['aguardando_liberacao'=>['Aguardando','bg-yellow-600'],'aprovado'=>['Aprovado','bg-blue-600'],'devolvido'=>['Devolvido','bg-green-600'],'rejeitado'=>['Rejeitado','bg-gray-600']];
                foreach ($canc_rows as $cr):
                    if ($cr['tipo'] === 'cancelamento') continue; // pula cancelamentos
                    [$tp_lbl,$tp_cls] = $tipo_m[$cr['tipo']] ?? [$cr['tipo'],'bg-gray-700'];
                    [$st_lbl,$st_cls] = $st_m[$cr['status']] ?? [$cr['status'],'bg-gray-600'];
                ?>
                <tr class="hover:bg-gray-700/30">
                    <td class="p-2.5 text-gray-400 text-xs"><?= date('H:i', strtotime($cr['data_cadastro'])) ?></td>
                    <td class="p-2.5"><span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $tp_cls ?> text-white"><?= $tp_lbl ?></span></td>
                    <td class="p-2.5"><span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $st_cls ?> text-white"><?= $st_lbl ?></span></td>
                    <td class="p-2.5 font-bold"><a href="detalhes_cancelamento.php?id=<?= $cr['id'] ?>" class="text-blue-400 hover:underline">#<?= htmlspecialchars($cr['numero_pedido']) ?></a></td>
                    <td class="p-2.5"><?= htmlspecialchars($cr['cliente_nome']) ?></td>
                    <td class="p-2.5 text-xs text-gray-400"><?= htmlspecialchars($cr['vendedor_nome']) ?></td>
                    <td class="p-2.5 text-right text-sm"><?= $cr['valor_pedido']>0 ? 'R$ '.number_format($cr['valor_pedido'],2,',','.') : '—' ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p class="text-gray-600 text-sm italic text-center py-6">Nenhuma devolução registrada neste dia.</p>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
