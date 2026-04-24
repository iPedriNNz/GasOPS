<?php
/**
 * dashboard_otif.php — Dashboard OTIF Completo
 *
 * Seções:
 *  1. Semáforo geral + KPIs
 *  2. Evolução diária (barras + linha OTIF%)
 *  3. OTIF por Rota — pizza
 *  4. OTIF por Motorista — pizza
 *  5. Valor em Risco — entregas OK vs divergentes (barras)
 *  6. Top Clientes com Divergências — ranking
 *  7. Top Clientes por Volume — concentração de valor
 *  8. Ticket Médio por Rota — barras
 *  9. Top Motivos de Divergência — barras horizontais
 * 10. Análise de Frete — lista
 * 11. Tabela detalhada por Motorista
 *
 * Padrão de entrada: mês atual (redireciona se sem parâmetros)
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','gestor'])) {
    header('Location: index.php'); exit;
}

/* ── Redireciona para mês completo se sem range ou range=hoje ── */
if (!isset($_GET['range']) || $_GET['range'] === 'hoje') {
    $ini_mes = date('Y-m-01');
    $fim_mes = date('Y-m-t');
    header("Location: dashboard_otif.php?range=custom&ini={$ini_mes}&fim={$fim_mes}");
    exit;
}

/* ── Range de datas ──────────────────────────────────────────── */
$range = $_GET['range'] ?? 'custom';
switch ($range) {
    case '7d':  $di = date('Y-m-d', strtotime('-6 days'));  $df = date('Y-m-d'); break;
    case '15d': $di = date('Y-m-d', strtotime('-14 days')); $df = date('Y-m-d'); break;
    case 'mes': $di = date('Y-m-01'); $df = date('Y-m-t'); break;  // mês inteiro até fim
    default:
        $di = $_GET['ini'] ?? date('Y-m-01');
        $df = $_GET['fim'] ?? date('Y-m-t');
        $range = 'custom';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $di)) $di = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) $df = date('Y-m-t');
$di_label = date('d/m/Y', strtotime($di));
$df_label = date('d/m/Y', strtotime($df));

/* ── Configurações ───────────────────────────────────────────── */
function cfgOtif(PDO $pdo, string $k, $def) {
    $s = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave=?");
    $s->execute([$k]); $v = $s->fetchColumn(); return $v !== false ? $v : $def;
}
$otif_meta    = (float)cfgOtif($pdo, 'otif_meta_pct',    95);
$otif_alerta  = (float)cfgOtif($pdo, 'otif_alerta_pct',  85);
$otif_critico = (float)cfgOtif($pdo, 'otif_critico_pct', 70);

/* ── 1. KPIs Gerais ──────────────────────────────────────────── */
$geral = $pdo->prepare("
    SELECT
        ROUND((SUM(total_entregas)-SUM(total_divergencias))/NULLIF(SUM(total_entregas),0)*100,1) AS pct,
        SUM(total_entregas) AS entregas, SUM(total_divergencias) AS diverg,
        COUNT(*) AS mapas,
        COALESCE(SUM(valor_total),0)  AS total_valor,
        COALESCE(SUM(valor_frete),0)  AS total_frete,
        SUM(CASE WHEN valor_total > 0 AND valor_frete > 0 THEN 1 ELSE 0 END) AS mapas_com_frete,
        SUM(CASE WHEN valor_total > 0 AND (valor_frete IS NULL OR valor_frete <= 0) THEN 1 ELSE 0 END) AS mapas_sem_frete,
        COALESCE(SUM(CASE WHEN valor_total > 0 AND valor_frete > 0 THEN valor_total ELSE 0 END),0) AS total_valor_com_frete,
        COALESCE(SUM(CASE WHEN valor_total > 0 AND (valor_frete IS NULL OR valor_frete <= 0) THEN valor_total ELSE 0 END),0) AS total_valor_sem_frete
    FROM otif_mapas WHERE data_entrega BETWEEN ? AND ?
");
$geral->execute([$di,$df]); $geral = $geral->fetch();
$otif_pct = (float)($geral['pct'] ?? 0);
$otif_cor = $otif_pct >= $otif_meta ? 'emerald' : ($otif_pct >= $otif_alerta ? 'yellow' : 'red');
$pct_frete_geral = ($geral['total_valor_com_frete'] ?? 0) > 0
    ? round($geral['total_frete'] / $geral['total_valor_com_frete'] * 100, 2) : null;

/* ── 2. Evolução diária ──────────────────────────────────────── */
$evol = $pdo->prepare("
    SELECT data_entrega AS dia,
           ROUND((SUM(total_entregas)-SUM(total_divergencias))/NULLIF(SUM(total_entregas),0)*100,1) AS pct,
           ROUND(
               SUM(CASE WHEN valor_total > 0 AND valor_frete > 0 THEN valor_frete ELSE 0 END)
               / NULLIF(SUM(CASE WHEN valor_total > 0 AND valor_frete > 0 THEN valor_total ELSE 0 END),0) * 100
           ,2) AS pct_frete,
           SUM(total_entregas) AS entregas, SUM(total_divergencias) AS diverg
    FROM otif_mapas WHERE data_entrega BETWEEN ? AND ?
    GROUP BY dia ORDER BY dia
");
$evol->execute([$di,$df]); $evol = $evol->fetchAll();

/* ── 3. OTIF por Rota ────────────────────────────────────────── */
$por_rota = $pdo->prepare("
    SELECT COALESCE(r.nome,'Sem rota') AS rota,
           ROUND((SUM(m.total_entregas)-SUM(m.total_divergencias))/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct,
           SUM(m.total_entregas) AS entregas, SUM(m.total_divergencias) AS diverg,
           COUNT(*) AS mapas,
           COALESCE(SUM(m.valor_total),0) AS total_valor
    FROM otif_mapas m LEFT JOIN rotas r ON m.rota_id=r.id
    WHERE m.data_entrega BETWEEN ? AND ?
    GROUP BY m.rota_id, r.nome ORDER BY pct DESC LIMIT 12
");
$por_rota->execute([$di,$df]); $por_rota = $por_rota->fetchAll();

/* ── 4. OTIF por Motorista ───────────────────────────────────── */
$por_motor = $pdo->prepare("
    SELECT COALESCE(mt.nome,'Sem motorista') AS motorista,
           COALESCE(mt.placa,'—') AS placa,
           ROUND((SUM(m.total_entregas)-SUM(m.total_divergencias))/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct,
           SUM(m.total_entregas) AS entregas, SUM(m.total_divergencias) AS diverg,
           COUNT(*) AS mapas,
           COALESCE(SUM(m.valor_total),0) AS total_valor,
           COALESCE(SUM(m.valor_frete),0) AS total_frete
    FROM otif_mapas m LEFT JOIN motoristas mt ON m.motorista_id=mt.id
    WHERE m.data_entrega BETWEEN ? AND ?
    GROUP BY m.motorista_id, mt.nome, mt.placa ORDER BY pct DESC LIMIT 12
");
$por_motor->execute([$di,$df]); $por_motor = $por_motor->fetchAll();

/* ── 4b. Motoristas com maior % frete ────────────────────────── */
$motores_frete = $pdo->prepare("
    SELECT COALESCE(mt.nome,'Sem motorista') AS motorista,
           COALESCE(mt.placa,'—') AS placa,
           COUNT(*) AS mapas,
           COALESCE(SUM(m.valor_total),0) AS total_valor,
           COALESCE(SUM(m.valor_frete),0) AS total_frete,
           ROUND(COALESCE(SUM(m.valor_frete),0)/NULLIF(SUM(m.valor_total),0)*100,2) AS pct_frete_motor
    FROM otif_mapas m LEFT JOIN motoristas mt ON m.motorista_id=mt.id
    WHERE m.data_entrega BETWEEN ? AND ?
      AND m.valor_total > 0 AND m.valor_frete > 0
    GROUP BY m.motorista_id, mt.nome, mt.placa
    ORDER BY pct_frete_motor DESC LIMIT 50
");
$motores_frete->execute([$di,$df]); $motores_frete = $motores_frete->fetchAll();

/* ── 4c. Distribuição de fretes por faixas ───────────────────── */
$dist_frete = $pdo->prepare("
    SELECT
        SUM(CASE WHEN valor_total > 0 AND (valor_frete/valor_total*100) <= 2 THEN 1 ELSE 0 END) AS ate_2,
        SUM(CASE WHEN valor_total > 0 AND (valor_frete/valor_total*100) > 2 AND (valor_frete/valor_total*100) <= 3 THEN 1 ELSE 0 END) AS de_2_3,
        SUM(CASE WHEN valor_total > 0 AND (valor_frete/valor_total*100) > 3 AND (valor_frete/valor_total*100) <= 4 THEN 1 ELSE 0 END) AS de_3_4,
        SUM(CASE WHEN valor_total > 0 AND (valor_frete/valor_total*100) > 4 THEN 1 ELSE 0 END) AS acima_4
    FROM otif_mapas
    WHERE data_entrega BETWEEN ? AND ?
      AND valor_total > 0 AND valor_frete > 0
");
$dist_frete->execute([$di,$df]); $dist_frete = $dist_frete->fetch();

/* ── 5. Valor em risco (OK vs Divergência) ───────────────────── */
$valor_risco = $pdo->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN mp.tem_divergencia=0 THEN mp.valor_pedido ELSE 0 END), 0) AS valor_ok,
        COALESCE(SUM(CASE WHEN mp.tem_divergencia=1 THEN mp.valor_pedido ELSE 0 END), 0) AS valor_div,
        COUNT(CASE WHEN mp.tem_divergencia=0 THEN 1 END) AS qtd_ok,
        COUNT(CASE WHEN mp.tem_divergencia=1 THEN 1 END) AS qtd_div
    FROM otif_mapa_pedidos mp
    JOIN otif_mapas m ON mp.mapa_id = m.id
    WHERE m.data_entrega BETWEEN ? AND ?
      AND mp.valor_pedido IS NOT NULL AND mp.valor_pedido > 0
");
$valor_risco->execute([$di,$df]); $valor_risco = $valor_risco->fetch();

/* ── 6. Top clientes com mais divergências ───────────────────── */
$top_cli_div = $pdo->prepare("
    SELECT
        MIN(src.cliente_display) AS cliente,
        src.cliente_key,
        COUNT(*) AS total_div,
        COALESCE(SUM(src.valor_pedido), 0) AS valor_total_div
    FROM (
        SELECT
            UPPER(TRIM(COALESCE(
                NULLIF(mp.cliente_nome,''),
                NULLIF(mp.nome_cliente,''),
                NULLIF(p.cliente_nome,''),
                CONCAT('Pedido #', mp.numero_pedido),
                'Não identificado'
            ))) AS cliente_key,
            TRIM(COALESCE(
                NULLIF(mp.cliente_nome,''),
                NULLIF(mp.nome_cliente,''),
                NULLIF(p.cliente_nome,''),
                CONCAT('Pedido #', mp.numero_pedido),
                'Não identificado'
            )) AS cliente_display,
            mp.valor_pedido
        FROM otif_mapa_pedidos mp
        JOIN otif_mapas m ON mp.mapa_id = m.id
        LEFT JOIN pedidos p ON p.numero_pedido = mp.numero_pedido
        WHERE m.data_entrega BETWEEN ? AND ?
          AND (
                mp.tem_divergencia = 1
                OR mp.motivo_id IS NOT NULL
                OR NULLIF(TRIM(mp.obs_divergencia),'') IS NOT NULL
              )
    ) src
    GROUP BY src.cliente_key
    ORDER BY total_div DESC, valor_total_div DESC
    LIMIT 8
");
$top_cli_div->execute([$di,$df]); $top_cli_div = $top_cli_div->fetchAll();

/* ── 7. Top clientes por volume entregue (sem divergência) ────── */
$top_cli_vol = $pdo->prepare("
    SELECT
        COALESCE(NULLIF(TRIM(mp.cliente_nome),''), 'Não identificado') AS cliente,
        COUNT(*) AS total_pedidos,
        COALESCE(SUM(mp.valor_pedido), 0) AS valor_total,
        COUNT(CASE WHEN mp.tem_divergencia=1 THEN 1 END) AS qtd_div
    FROM otif_mapa_pedidos mp
    JOIN otif_mapas m ON mp.mapa_id = m.id
    WHERE m.data_entrega BETWEEN ? AND ?
      AND mp.valor_pedido IS NOT NULL AND mp.valor_pedido > 0
      AND mp.cliente_nome IS NOT NULL AND mp.cliente_nome != ''
    GROUP BY cliente ORDER BY valor_total DESC
    LIMIT 8
");
$top_cli_vol->execute([$di,$df]); $top_cli_vol = $top_cli_vol->fetchAll();

/* ── 8. Ticket médio por rota ────────────────────────────────── */
$ticket_rota = $pdo->prepare("
    SELECT
        COALESCE(r.nome,'Sem rota') AS rota,
        COUNT(mp.id) AS total_pedidos,
        SUM(CASE WHEN mp.valor_pedido IS NOT NULL AND mp.valor_pedido > 0 THEN 1 ELSE 0 END) AS pedidos_com_valor,
        COALESCE(SUM(mp.valor_pedido), 0) AS valor_total,
        ROUND(COALESCE(AVG(CASE WHEN mp.valor_pedido > 0 THEN mp.valor_pedido END), 0), 2) AS ticket_medio
    FROM otif_mapas m
    LEFT JOIN otif_mapa_pedidos mp ON mp.mapa_id = m.id
    LEFT JOIN rotas r ON m.rota_id = r.id
    WHERE m.data_entrega BETWEEN ? AND ?
    GROUP BY m.rota_id, r.nome
    ORDER BY ticket_medio DESC
");
$ticket_rota->execute([$di,$df]); $ticket_rota = $ticket_rota->fetchAll();

/* ── 9. Top motivos de divergência ──────────────────────────── */
$top_div = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(d.motivo_outro),''), om.nome, 'Não especificado') AS motivo,
           SUM(d.quantidade) AS total
    FROM otif_mapa_divergencias d
    LEFT JOIN otif_motivos_divergencia om ON d.motivo_id=om.id
    JOIN otif_mapas m ON d.mapa_id=m.id
    WHERE m.data_entrega BETWEEN ? AND ?
    GROUP BY motivo ORDER BY total DESC LIMIT 8
");
$top_div->execute([$di,$df]); $top_div = $top_div->fetchAll();

/* ── 10. Análise de frete ────────────────────────────────────── */
$frete_mapas = $pdo->prepare("
    SELECT numero_mapa, valor_total, valor_frete,
           ROUND(valor_frete/NULLIF(valor_total,0)*100,2) AS pct_frete,
           data_entrega
    FROM otif_mapas
    WHERE data_entrega BETWEEN ? AND ?
      AND valor_total > 0 AND valor_frete > 0
    ORDER BY pct_frete DESC LIMIT 10
");
$frete_mapas->execute([$di,$df]); $frete_mapas = $frete_mapas->fetchAll();

/* ── Prepara JSON para Chart.js ──────────────────────────────── */
$date_range = [];
$d = new DateTime($di); $end = new DateTime($df);
while ($d <= $end) { $date_range[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
$labels_js = json_encode(array_map(fn($d) => date('d/m', strtotime($d)), $date_range));

$by_dia       = array_column($evol, null, 'dia');
$data_pct     = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (float)$by_dia[$d]['pct'] : null, $date_range));
$data_pct_frete = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (float)$by_dia[$d]['pct_frete'] : null, $date_range));
$data_ent     = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['entregas'] : 0, $date_range));
$data_div     = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['diverg'] : 0, $date_range));
$meta_line    = json_encode(array_fill(0, count($date_range), $otif_meta));
$alerta_line  = json_encode(array_fill(0, count($date_range), $otif_alerta));

// Pizza rotas
$rota_pizza_labels = json_encode(array_map(fn($r) => mb_substr($r['rota'],0,20), $por_rota));
$rota_pizza_pct    = json_encode(array_map(fn($r) => (float)$r['pct'], $por_rota));
$rota_pizza_ent    = json_encode(array_map(fn($r) => (int)$r['entregas'], $por_rota));
$rota_pizza_div    = json_encode(array_map(fn($r) => (int)$r['diverg'], $por_rota));

// Pizza motoristas
$motor_pizza_labels = json_encode(array_map(fn($m) => mb_substr($m['motorista'],0,14), $por_motor));
$motor_pizza_pct    = json_encode(array_map(fn($m) => (float)$m['pct'], $por_motor));
$motor_pizza_ent    = json_encode(array_map(fn($m) => (int)$m['entregas'], $por_motor));
$motor_pizza_div    = json_encode(array_map(fn($m) => (int)$m['diverg'], $por_motor));

// Ticket médio por rota (barras)
$ticket_labels = json_encode(array_map(fn($r) => mb_substr($r['rota'],0,18), $ticket_rota));
$ticket_data   = json_encode(array_map(fn($r) => round((float)$r['ticket_medio'],2), $ticket_rota));
$ticket_qtd    = json_encode(array_map(fn($r) => (int)$r['total_pedidos'], $ticket_rota));

// Motivos divergência
$div_labels = json_encode(array_map(fn($d) => mb_substr($d['motivo'],0,30), $top_div));
$div_data   = json_encode(array_column($top_div,'total'));

// Distribuição de fretes (para gráfico pizza)
$dist_frete_labels = json_encode(['0-2%', '2-3%', '3-4%', '>4%']);
$dist_frete_data   = json_encode([
    (int)($dist_frete['ate_2'] ?? 0),
    (int)($dist_frete['de_2_3'] ?? 0),
    (int)($dist_frete['de_3_4'] ?? 0),
    (int)($dist_frete['acima_4'] ?? 0),
]);

// Motoristas por frete (para tabela)
$motores_frete_labels = json_encode(array_map(fn($m) => mb_substr($m['motorista'],0,12), $motores_frete));
$motores_frete_data   = json_encode(array_map(fn($m) => (float)$m['pct_frete_motor'], $motores_frete));

// Paleta de pizzas
$pizza_colors = json_encode([
    '#f97316','#3b82f6','#34d399','#f59e0b','#8b5cf6',
    '#ec4899','#06b6d4','#84cc16','#ef4444','#a78bfa',
    '#fb923c','#60a5fa'
]);

include 'includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<!-- ══ Cabeçalho ══════════════════════════════════════════════ -->
<div class="rounded-2xl p-6 mb-5 bg-gradient-to-r from-orange-950/40 via-gray-900/40 to-gray-900/40 border border-orange-600/40">
    <div class="flex flex-wrap justify-between items-start gap-4 mb-4">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-orange-600 to-orange-500 flex items-center justify-center">
                <i class="fas fa-chart-bar text-white text-xl"></i>
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <a href="/otif.php" class="text-orange-500 hover:text-orange-400 text-xs font-semibold transition">
                        <i class="fas fa-arrow-left"></i> OTIF
                    </a>
                    <span class="text-gray-700">/</span>
                    <h1 class="text-2xl font-black text-orange-400">Dashboard OTIF</h1>
                </div>
                <p class="text-xs text-gray-500 mt-1">Monitoramento de entregas e performance</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 items-center">
            <?php foreach(['7d'=>'7d','15d'=>'15d','mes'=>'Mês'] as $r=>$rl): ?>
            <a href="?range=<?=$r?>"
               class="px-3 py-2 rounded-lg text-xs font-semibold transition border <?=$range===$r?'bg-orange-600/40 border-orange-500 text-orange-300 shadow-lg shadow-orange-500/20':'bg-gray-800/50 border-gray-700 hover:bg-gray-700/50 text-gray-400'?>">
                <?=$rl?>
            </a>
            <?php endforeach; ?>

            <div class="h-6 w-px bg-gradient-to-b from-orange-600/40 to-transparent"></div>

            <form method="GET" class="flex gap-1 items-center">
                <input type="hidden" name="range" value="custom">
                <input type="date" name="ini" value="<?=$di?>" class="bg-gray-800/60 border border-orange-600/30 rounded-lg px-2 py-1.5 text-xs focus:border-orange-500 focus:outline-none text-gray-200">
                <span class="text-gray-600">→</span>
                <input type="date" name="fim" value="<?=$df?>" class="bg-gray-800/60 border border-orange-600/30 rounded-lg px-2 py-1.5 text-xs focus:border-orange-500 focus:outline-none text-gray-200">
                <button type="submit" class="bg-orange-600 hover:bg-orange-700 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition"><i class="fas fa-filter mr-1"></i>Filtrar</button>
            </form>

            <a href="/exportar_otif.php?formato=pdf&ini=<?=$di?>&fim=<?=$df?>&tipo=dashboard" target="_blank"
               class="bg-red-700 hover:bg-red-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
                <i class="fas fa-file-pdf"></i> Exportar
            </a>
        </div>
    </div>

    <!-- Datas resumidas -->
    <div class="flex items-center justify-between p-3 bg-gray-800/40 rounded-xl border border-orange-600/20">
        <div class="flex items-center gap-3">
            <i class="fas fa-calendar-days text-orange-400 text-lg"></i>
            <div>
                <p class="text-xs text-gray-500">Período analisado:</p>
                <p class="font-bold text-gray-200"><?=$di_label?> <span class="text-orange-400">→</span> <?=$df_label?></p>
            </div>
        </div>
        <div class="text-right">
            <p class="text-xs text-gray-500">Dias:</p>
            <p class="text-xl font-black text-orange-400"><?php echo (strtotime($df) - strtotime($di)) / 86400 + 1; ?></p>
        </div>
    </div>
</div>

<!-- ══ 1. KPI Principal + Fretes Distribuição ═════════════════ -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
    <!-- Coluna 1: OTIF Principal (2/3 em lg) -->
    <div class="lg:col-span-2 glass-card border-2 rounded-2xl p-6
         <?=$otif_cor==='emerald'?'border-emerald-700/50 bg-emerald-950/20':($otif_cor==='yellow'?'border-yellow-700/50 bg-yellow-950/20':'border-red-700/50 bg-red-950/20 blink-urgent')?>">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <!-- Bloco OTIF (lado esquerdo) -->
            <div class="flex flex-col justify-center items-center sm:items-start sm:justify-center py-6 sm:py-0">
                <p class="text-xs text-gray-500 mb-2 uppercase tracking-wide">OTIF do Período</p>
                <p class="text-xs text-gray-600 mb-4"><?=$di_label?> → <?=$df_label?></p>

                <div class="relative w-40 h-40 mx-auto sm:mx-0">
                    <div class="absolute inset-0 rounded-full border-8 <?=$otif_cor==='emerald'?'border-emerald-500/20':($otif_cor==='yellow'?'border-yellow-500/20':'border-red-500/20')?>"></div>
                    <div class="flex items-center justify-center h-full">
                        <div class="text-center">
                            <p class="text-5xl font-black <?=$otif_cor==='emerald'?'text-emerald-400':($otif_cor==='yellow'?'text-yellow-400':'text-red-400')?>">
                                <?=$otif_pct?>%
                            </p>
                        </div>
                    </div>
                </div>

                <p class="text-sm font-bold mt-4 text-center sm:text-left <?=$otif_cor==='emerald'?'text-emerald-400':($otif_cor==='yellow'?'text-yellow-400':'text-red-400')?>">
                    <?=$otif_cor==='emerald'?'✅ Acima da Meta':($otif_cor==='yellow'?'⚠️ Em Alerta':'🔴 Crítico')?>
                </p>
            </div>

            <!-- KPIs Grid (lado direito) -->
            <div class="grid grid-cols-2 gap-3">
                <?php
                $kpis = [
                    ['Mapas', $geral['mapas'], 'blue', 'fa-map'],
                    ['Entregas', $geral['entregas'], 'cyan', 'fa-box'],
                    ['Divergências', $geral['diverg'], 'red', 'fa-triangle-exclamation'],
                    ['OK', (int)$geral['entregas']-(int)$geral['diverg'], 'emerald', 'fa-circle-check'],
                ];
                foreach($kpis as [$label, $valor, $cor, $icon]):
                    $cor_map = ['blue'=>'bg-blue-900/40 text-blue-300', 'cyan'=>'bg-cyan-900/40 text-cyan-300',
                                'red'=>'bg-red-900/40 text-red-300', 'emerald'=>'bg-emerald-900/40 text-emerald-300'];
                ?>
                <div class="<?=$cor_map[$cor]?> rounded-xl p-3 text-center border border-<?=$cor?>-700/30">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas <?=$icon?> mr-1"></i><?=$label?></p>
                    <p class="text-2xl font-black"><?=$valor?></p>
                </div>
                <?php endforeach; ?>

                <!-- Valor Entregue -->
                <?php if($geral['total_valor']>0): ?>
                <div class="col-span-2 bg-emerald-900/40 text-emerald-300 rounded-xl p-3 border border-emerald-700/30">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-dollar-sign mr-1"></i>Valor Entregue</p>
                    <p class="text-xl font-black">R$ <?=number_format($geral['total_valor'],0,',','.')?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Metas no rodapé -->
        <div class="mt-6 pt-4 border-t border-gray-700/40 flex justify-around">
            <div class="text-center"><p class="text-xs text-gray-500">Meta</p><p class="font-black text-emerald-400"><?=$otif_meta?>%</p></div>
            <div class="text-center"><p class="text-xs text-gray-500">Alerta</p><p class="font-black text-yellow-400"><?=$otif_alerta?>%</p></div>
            <div class="text-center"><p class="text-xs text-gray-500">Crítico</p><p class="font-black text-red-400"><?=$otif_critico?>%</p></div>
            <?php if($pct_frete_geral!==null): ?>
            <div class="text-center">
                <p class="text-xs text-gray-500">% Frete Pago (mapas fechados)</p>
                <p class="font-black <?=$pct_frete_geral>4?'text-red-400':($pct_frete_geral>3?'text-yellow-400':'text-emerald-400')?>"><?=$pct_frete_geral?>%</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Coluna 2: Distribuição de Fretes (1/3 em lg) -->
    <div class="glass-card rounded-2xl p-5 border border-orange-700/40 bg-orange-950/20">
        <h3 class="font-bold text-orange-400 mb-4 flex items-center gap-2 text-sm">
            <i class="fas fa-chart-pie"></i> Distribuição de Fretes
        </h3>
        <div style="position:relative;height:160px"><canvas id="chartDistFrete"></canvas></div>

        <!-- Legenda -->
        <div class="mt-4 space-y-2 text-xs">
            <div class="flex justify-between items-center p-2 bg-emerald-900/30 rounded-lg">
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-emerald-400"></span> Ótima Margem (0-2%)</span>
                <span class="font-black text-emerald-400">Mapas: <?=(int)($dist_frete['ate_2'] ?? 0)?></span>
            </div>
            <div class="flex justify-between items-center p-2 bg-lime-900/30 rounded-lg">
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-lime-400"></span> Boa Margem (2-3%)</span>
                <span class="font-black text-lime-400">Mapas: <?=(int)($dist_frete['de_2_3'] ?? 0)?></span>
            </div>
            <div class="flex justify-between items-center p-2 bg-yellow-900/30 rounded-lg">
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-yellow-400"></span> Margem Apertada (3-4%)</span>
                <span class="font-black text-yellow-400">Mapas: <?=(int)($dist_frete['de_3_4'] ?? 0)?></span>
            </div>
            <div class="flex justify-between items-center p-2 bg-red-900/30 rounded-lg">
                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-red-400"></span> Margem Crítica (>4%)</span>
                <span class="font-black text-red-400">Mapas: <?=(int)($dist_frete['acima_4'] ?? 0)?></span>
            </div>
        </div>
    </div>
</div>

<!-- ══ Separação Frete Pago x Pendente ═════════════════════════ -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
    <div class="glass-card rounded-2xl p-4 border border-emerald-700/30 bg-emerald-950/20">
        <p class="text-xs text-emerald-300 uppercase tracking-wide mb-2">
            <i class="fas fa-circle-check mr-1"></i>Mapas com frete informado (frete já fechado e cadastrado)
        </p>
        <div class="flex justify-between text-sm mb-1">
            <span class="text-gray-400">Qtd. mapas</span>
            <span class="font-black text-emerald-400"><?= (int)($geral['mapas_com_frete'] ?? 0) ?></span>
        </div>
        <div class="flex justify-between text-sm mb-1">
            <span class="text-gray-400">Valor dos mapas</span>
            <span class="font-bold text-gray-200">R$ <?= number_format((float)($geral['total_valor_com_frete'] ?? 0),0,',','.') ?></span>
        </div>
        <div class="flex justify-between text-sm">
            <span class="text-gray-400">Frete pago</span>
            <span class="font-bold text-orange-300">R$ <?= number_format((float)($geral['total_frete'] ?? 0),0,',','.') ?></span>
        </div>
    </div>
    <div class="glass-card rounded-2xl p-4 border border-yellow-700/30 bg-yellow-950/20">
        <p class="text-xs text-yellow-300 uppercase tracking-wide mb-2">
            <i class="fas fa-hourglass-half mr-1"></i>Mapas sem frete informado (pendentes de pagamento)
        </p>
        <div class="flex justify-between text-sm mb-1">
            <span class="text-gray-400">Qtd. mapas</span>
            <span class="font-black text-yellow-400"><?= (int)($geral['mapas_sem_frete'] ?? 0) ?></span>
        </div>
        <div class="flex justify-between text-sm">
            <span class="text-gray-400">Valor dos mapas pendentes</span>
            <span class="font-bold text-gray-200">R$ <?= number_format((float)($geral['total_valor_sem_frete'] ?? 0),0,',','.') ?></span>
        </div>
        <p class="text-[11px] text-yellow-200/80 mt-2">Estes mapas nao entram no denominador da % de frete pago.</p>
    </div>
</div>

<!-- ══ 1b+Análise. Motoristas + Análise de Pedidos ══════════════ -->

<!-- Top Motoristas por Frete (linha horizontal) -->
<?php if(!empty($motores_frete)): ?>
<div class="glass-card rounded-2xl p-5 border border-orange-700/30 mb-5">
    <h2 class="font-bold text-orange-400 mb-4 flex items-center gap-2">
        <i class="fas fa-person-hiking"></i> Top Motoristas por Frete
    </h2>
    <div class="overflow-x-auto">
        <div class="flex gap-3 min-w-max pb-2">
            <?php foreach($motores_frete as $mt):
                $pct_fc = (float)$mt['pct_frete_motor'];
                $fc_cor = $pct_fc > 4 ? 'text-red-400 bg-red-900/20' : ($pct_fc > 3 ? 'text-yellow-400 bg-yellow-900/20' : 'text-emerald-400 bg-emerald-900/20');
                $pct_bar = $motores_frete[0]['pct_frete_motor'] > 0 ? round($pct_fc / $motores_frete[0]['pct_frete_motor'] * 100) : 0;
            ?>
            <div class="bg-gray-900/40 rounded-lg p-3 border border-gray-700/30 min-w-[280px]">
                <div class="flex justify-between items-start mb-2">
                    <div class="min-w-0 flex-1">
                        <p class="font-bold text-gray-200 text-sm truncate"><?=htmlspecialchars(mb_substr($mt['motorista'],0,20))?></p>
                        <p class="text-xs text-gray-600 font-mono"><?=htmlspecialchars($mt['placa'])?></p>
                    </div>
                    <span class="px-2 py-0.5 rounded text-xs font-black <?=$fc_cor?> flex-shrink-0 ml-2"><?=$mt['pct_frete_motor']?>%</span>
                </div>

                <div class="w-full bg-gray-700 rounded-full h-1.5 mb-1.5">
                    <div class="bg-gradient-to-r from-emerald-500 to-red-500 h-1.5 rounded-full" style="width:<?=$pct_bar?>%"></div>
                </div>

                <div class="grid grid-cols-3 gap-1 text-xs">
                    <div><p class="text-gray-600">Mapas</p><p class="font-black text-blue-300"><?=$mt['mapas']?></p></div>
                    <div><p class="text-gray-600">Valor</p><p class="font-black text-gray-300">R$ <?=number_format($mt['total_valor'],0,',','.')?></p></div>
                    <div><p class="text-gray-600">Frete</p><p class="font-black text-orange-300">R$ <?=number_format($mt['total_frete'],0,',','.')?></p></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Análise de Pedidos (linha horizontal) -->
<?php
$vok  = (float)($valor_risco['valor_ok']  ?? 0);
$vdiv = (float)($valor_risco['valor_div'] ?? 0);
$vtot = $vok + $vdiv;
if ($vtot > 0):
$pct_em_risco = round($vdiv / $vtot * 100, 1);
?>
<div class="glass-card rounded-2xl p-5 border border-orange-700/30 mb-5">
    <h2 class="font-bold text-orange-400 mb-4 flex items-center gap-2">
        <i class="fas fa-package"></i> Análise de Pedidos
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-xl p-4 text-center border border-emerald-800/40 bg-emerald-950/20">
            <p class="text-xs text-gray-500 mb-2">✅ Pedidos OK</p>
            <p class="text-3xl font-black text-emerald-400"><?=$valor_risco['qtd_ok']?></p>
            <p class="text-sm text-gray-400 mt-2">R$ <?=number_format($vok,0,',','.')?></p>
        </div>
        <div class="rounded-xl p-4 text-center border border-red-800/40 bg-red-950/20">
            <p class="text-xs text-gray-500 mb-2">⚠️ Com Divergência</p>
            <p class="text-3xl font-black text-red-400"><?=$valor_risco['qtd_div']?></p>
            <p class="text-sm text-gray-400 mt-2">R$ <?=number_format($vdiv,0,',','.')?><br><span class="font-bold text-red-500"><?=$pct_em_risco?>%</span></p>
        </div>
        <div class="rounded-xl p-4 text-center border border-blue-800/40 bg-blue-950/20">
            <p class="text-xs text-gray-500 mb-2">📦 Total</p>
            <p class="text-3xl font-black text-blue-400"><?=(int)$valor_risco['qtd_ok']+(int)$valor_risco['qtd_div']?></p>
            <p class="text-sm text-gray-400 mt-2">R$ <?=number_format($vtot,0,',','.')?></p>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ══ 2. Evolução Diária ══════════════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-calendar-days text-emerald-400"></i> Evolução Diária
    </h2>
    <div style="position:relative;height:240px"><canvas id="chartEvol"></canvas></div>
</div>

<!-- ══ 3. OTIF por Rota ════════════════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-route text-orange-400"></i> OTIF por Rota
    </h2>
    <?php if(empty($por_rota)): ?>
    <p class="text-gray-600 text-sm text-center py-8">Nenhum dado no período.</p>
    <?php else: ?>
    <?php
    $cores_pizza = ['#f97316','#3b82f6','#34d399','#f59e0b','#8b5cf6','#ec4899','#06b6d4','#84cc16','#ef4444','#a78bfa','#fb923c','#60a5fa'];
    ?>
    <div class="flex flex-col md:flex-row items-start gap-6">
        <!-- Pizza -->
        <div class="flex-shrink-0 flex justify-center w-full md:w-auto">
            <div style="position:relative;width:220px;height:220px">
                <canvas id="chartRotaPizza"></canvas>
            </div>
        </div>
        <!-- Legenda em grid -->
        <div class="flex-1 w-full">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-2">
                <?php foreach($por_rota as $i=>$r):
                    $c     = $cores_pizza[$i % count($cores_pizza)];
                    $pct_r = (float)$r['pct'];
                    $cor_r = $pct_r>=$otif_meta?'text-emerald-400':($pct_r>=$otif_alerta?'text-yellow-400':'text-red-400');
                    $ok_r  = (int)$r['entregas'] - (int)$r['diverg'];
                ?>
                <div class="flex items-center gap-3 py-1.5 border-b border-gray-700/40">
                    <span class="w-3 h-3 rounded-full flex-shrink-0" style="background:<?=$c?>"></span>
                    <span class="text-gray-300 text-xs truncate flex-1 font-medium" title="<?=htmlspecialchars($r['rota'])?>"><?=htmlspecialchars(mb_substr($r['rota'],0,22))?></span>
                    <span class="font-black text-sm <?=$cor_r?> flex-shrink-0"><?=$pct_r?>%</span>
                    <div class="flex-shrink-0 text-right text-[11px] leading-tight text-gray-500 min-w-[70px]">
                        <div><span class="text-blue-400 font-semibold"><?=$r['entregas']?></span> entregas</div>
                        <div><span class="<?=$r['diverg']>0?'text-red-400 font-semibold':'text-gray-600'?>"><?=$r['diverg']?></span> div.</div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ══ 4. OTIF por Motorista ══════════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-id-card text-blue-400"></i> OTIF por Motorista
    </h2>
    <?php if(empty($por_motor)): ?>
    <p class="text-gray-600 text-sm text-center py-8">Nenhum mapa com motorista no período.</p>
    <?php else: ?>
    <div class="flex flex-col md:flex-row items-start gap-6">
        <!-- Pizza -->
        <div class="flex-shrink-0 flex justify-center w-full md:w-auto">
            <div style="position:relative;width:220px;height:220px">
                <canvas id="chartMotorPizza"></canvas>
            </div>
        </div>
        <!-- Legenda em grid -->
        <div class="flex-1 w-full">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-2">
                <?php foreach($por_motor as $i=>$mt):
                    $c     = $cores_pizza[$i % count($cores_pizza)];
                    $pct_m = (float)$mt['pct'];
                    $cor_m = $pct_m>=$otif_meta?'text-emerald-400':($pct_m>=$otif_alerta?'text-yellow-400':'text-red-400');
                ?>
                <div class="flex items-center gap-3 py-1.5 border-b border-gray-700/40">
                    <span class="w-3 h-3 rounded-full flex-shrink-0" style="background:<?=$c?>"></span>
                    <div class="flex-1 min-w-0">
                        <div class="text-gray-300 text-xs font-medium truncate" title="<?=htmlspecialchars($mt['motorista'])?>"><?=htmlspecialchars(mb_substr($mt['motorista'],0,22))?></div>
                        <div class="font-mono text-[10px] text-gray-600"><?=htmlspecialchars($mt['placa'])?></div>
                    </div>
                    <span class="font-black text-sm <?=$cor_m?> flex-shrink-0"><?=$pct_m?>%</span>
                    <div class="flex-shrink-0 text-right text-[11px] leading-tight text-gray-500 min-w-[70px]">
                        <div><span class="text-blue-400 font-semibold"><?=$mt['entregas']?></span> entregas</div>
                        <div><span class="<?=$mt['diverg']>0?'text-red-400 font-semibold':'text-gray-600'?>"><?=$mt['diverg']?></span> div.</div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ══ 6+7. Clientes: divergências + volume ══════════════════ -->
<?php if(!empty($top_cli_div) || !empty($top_cli_vol)): ?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">

    <!-- Top clientes com divergências -->
    <?php if(!empty($top_cli_div)): ?>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
            <i class="fas fa-triangle-exclamation text-red-400"></i> Clientes com Mais Divergências
        </h2>
        <div class="space-y-2">
            <?php foreach($top_cli_div as $i=>$cli):
                $medalhas = ['🥇','🥈','🥉'];
                $pct_bar  = $top_cli_div[0]['total_div'] > 0 ? round($cli['total_div']/$top_cli_div[0]['total_div']*100) : 0;
            ?>
            <div class="flex items-center gap-2">
                <span class="text-sm w-6 flex-shrink-0 text-center"><?=$medalhas[$i] ?? '<span class="text-gray-600 text-xs font-bold">'.($i+1).'</span>'?></span>
                <div class="flex-1 min-w-0">
                    <div class="flex justify-between items-center mb-0.5">
                        <span class="text-xs text-gray-300 truncate" title="<?=htmlspecialchars($cli['cliente'])?>"><?=htmlspecialchars(mb_substr($cli['cliente'],0,24))?></span>
                        <span class="text-xs font-black text-red-400 flex-shrink-0 ml-2"><?=$cli['total_div']?> div.</span>
                    </div>
                    <div class="w-full bg-gray-700 rounded-full h-1.5">
                        <div class="bg-red-500 h-1.5 rounded-full" style="width:<?=$pct_bar?>%"></div>
                    </div>
                    <?php if($cli['valor_total_div']>0): ?>
                    <p class="text-[10px] text-gray-600 mt-0.5">R$ <?=number_format($cli['valor_total_div'],0,',','.')?> em divergências</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Top clientes por volume -->
    <?php if(!empty($top_cli_vol)): ?>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
            <i class="fas fa-ranking-star text-emerald-400"></i> Maior Volume Entregue
        </h2>
        <?php
        $max_vol = $top_cli_vol[0]['valor_total'] ?? 1;
        ?>
        <div class="space-y-2">
            <?php foreach($top_cli_vol as $i=>$cli):
                $pct_bar = $max_vol > 0 ? round($cli['valor_total']/$max_vol*100) : 0;
                $tem_div = $cli['qtd_div'] > 0;
            ?>
            <div class="flex items-center gap-2">
                <span class="text-sm w-6 flex-shrink-0 text-center text-gray-500 font-bold text-xs"><?=$i+1?></span>
                <div class="flex-1 min-w-0">
                    <div class="flex justify-between items-center mb-0.5">
                        <span class="text-xs text-gray-300 truncate" title="<?=htmlspecialchars($cli['cliente'])?>"><?=htmlspecialchars(mb_substr($cli['cliente'],0,24))?></span>
                        <span class="text-xs font-black text-emerald-400 flex-shrink-0 ml-2">R$ <?=number_format($cli['valor_total'],0,',','.')?></span>
                    </div>
                    <div class="w-full bg-gray-700 rounded-full h-1.5">
                        <div class="bg-emerald-500 h-1.5 rounded-full" style="width:<?=$pct_bar?>%"></div>
                    </div>
                    <p class="text-[10px] text-gray-600 mt-0.5">
                        <?=$cli['total_pedidos']?> pedidos
                        <?php if($tem_div): ?> · <span class="text-red-500"><?=$cli['qtd_div']?> div.</span><?php endif; ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ══ 9. Top 3 Motivos de Divergência (com medalhas) ═════════ -->
<?php if(!empty($top_div)): ?>
<div class="glass-card rounded-2xl p-5 mb-5 border border-yellow-700/30">
    <h2 class="font-bold text-yellow-400 mb-4 flex items-center gap-2">
        <i class="fas fa-ranking-star"></i> Top 3 Motivos de Divergência
    </h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <?php foreach($top_div as $i=>$div):
            if($i >= 3) break; // Mostrar apenas top 3
            $medalhas = ['🥇', '🥈', '🥉'];
            $cores = ['border-yellow-700/40 bg-yellow-950/20', 'border-gray-600/40 bg-gray-900/20', 'border-orange-700/40 bg-orange-950/20'];
            $cor = $cores[$i] ?? 'border-gray-700/40';
        ?>
        <div class="rounded-xl p-5 text-center border <?=$cor?>">
            <p class="text-4xl mb-2"><?=$medalhas[$i]?></p>
            <p class="text-sm font-bold text-gray-300 mb-2" title="<?=htmlspecialchars($div['motivo'])?>"><?=htmlspecialchars(mb_substr($div['motivo'],0,20))?></p>
            <p class="text-3xl font-black text-gray-200"><?=$div['total']?></p>
            <p class="text-xs text-gray-500 mt-2">ocorrências</p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Gráfico de todos os motivos abaixo -->
    <div class="pt-4 border-t border-gray-700/40">
        <p class="text-sm font-bold text-gray-400 mb-3">📊 Distribuição de Todos os Motivos</p>
        <div style="position:relative;height:280px"><canvas id="chartDiv"></canvas></div>
    </div>
</div>
<?php else: ?>
<div class="glass-card rounded-2xl p-5 mb-5 border border-yellow-700/30">
    <h2 class="font-bold text-yellow-400 mb-4 flex items-center gap-2">
        <i class="fas fa-ranking-star"></i> Top Motivos de Divergência
    </h2>
    <p class="text-gray-600 text-center py-8">Sem divergências — OTIF perfeito! ✅</p>
</div>
<?php endif; ?>

<!-- ══ 8. Ticket Médio por Rota ═══════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-coins text-amber-400"></i> Ticket Médio por Rota
    </h2>
    <?php if(empty($ticket_rota)): ?>
    <p class="text-gray-600 text-sm text-center py-8">Dados insuficientes — nenhum pedido com valor registrado no período.</p>
    <?php else: ?>
    <div style="position:relative;height:240px"><canvas id="chartTicket"></canvas></div>
    <?php endif; ?>
</div>

<!-- ══ 10. Análise de Frete Detalhada ═════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5 border border-orange-700/30">
    <h2 class="font-bold text-orange-400 mb-4 flex items-center gap-2">
        <i class="fas fa-truck text-orange-400"></i> Análise de Frete (Top 10 - Maior %)
    </h2>

    <!-- Legenda -->
    <div class="mb-5 grid grid-cols-2 sm:grid-cols-4 gap-3 pb-4 border-b border-gray-700/40">
        <div class="flex items-center gap-2 text-xs">
            <span class="w-3 h-3 rounded-full bg-emerald-400"></span>
            <span class="text-gray-400">Ótima (0-2%)</span>
        </div>
        <div class="flex items-center gap-2 text-xs">
            <span class="w-3 h-3 rounded-full bg-lime-400"></span>
            <span class="text-gray-400">Boa (2-3%)</span>
        </div>
        <div class="flex items-center gap-2 text-xs">
            <span class="w-3 h-3 rounded-full bg-yellow-400"></span>
            <span class="text-gray-400">Apertada (3-4%)</span>
        </div>
        <div class="flex items-center gap-2 text-xs">
            <span class="w-3 h-3 rounded-full bg-red-400"></span>
            <span class="text-gray-400">Crítica (>4%)</span>
        </div>
    </div>

    <?php if(empty($frete_mapas)): ?>
    <p class="text-gray-600 text-sm text-center py-8">Sem dados de frete no período.</p>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php foreach($frete_mapas as $fm):
            $pct_frete = (float)$fm['pct_frete'];
            if($pct_frete > 4) {
                $cor_bg = 'border-red-700/40 bg-red-950/20';
                $cor_badge = 'bg-red-900/50 text-red-300';
                $cor_dot = 'bg-red-400';
                $status = '🔴 Crítica';
            } elseif($pct_frete > 3) {
                $cor_bg = 'border-yellow-700/40 bg-yellow-950/20';
                $cor_badge = 'bg-yellow-900/50 text-yellow-300';
                $cor_dot = 'bg-yellow-400';
                $status = '⚠️ Apertada';
            } elseif($pct_frete > 2) {
                $cor_bg = 'border-lime-700/40 bg-lime-950/20';
                $cor_badge = 'bg-lime-900/50 text-lime-300';
                $cor_dot = 'bg-lime-400';
                $status = '✅ Boa';
            } else {
                $cor_bg = 'border-emerald-700/40 bg-emerald-950/20';
                $cor_badge = 'bg-emerald-900/50 text-emerald-300';
                $cor_dot = 'bg-emerald-400';
                $status = '✅ Ótima';
            }
        ?>
        <div class="border rounded-xl p-4 <?=$cor_bg?>">
            <div class="flex justify-between items-start mb-3">
                <div>
                    <p class="font-black text-white text-lg">#<?=htmlspecialchars($fm['numero_mapa'])?></p>
                    <p class="text-xs text-gray-500 mt-0.5"><?=date('d/m/Y',strtotime($fm['data_entrega']))?></p>
                </div>
                <span class="px-3 py-1.5 rounded-lg text-sm font-black <?=$cor_badge?>"><?=$pct_frete?>%</span>
            </div>

            <div class="flex items-center gap-2 mb-3">
                <span class="w-2 h-2 rounded-full <?=$cor_dot?>"></span>
                <p class="text-sm font-bold text-gray-300"><?=$status?></p>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-3 border-t border-gray-700/40">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Valor Mapa</p>
                    <p class="font-black text-gray-200">R$ <?=number_format($fm['valor_total'],0,',','.')?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Frete</p>
                    <p class="font-black text-gray-200">R$ <?=number_format($fm['valor_frete'],0,',','.')?></p>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>


<!-- ══ 11. Detalhamento por Motorista ══════════════════════════ -->
<div class="glass-card rounded-2xl p-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-person text-blue-400"></i> Detalhamento por Motorista
    </h2>
    <?php if(empty($por_motor)): ?>
    <p class="text-gray-600 text-sm text-center py-4">Nenhum dado disponível.</p>
    <?php else: ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
        <?php foreach($por_motor as $mt):
            $mc  = (float)$mt['pct']>=$otif_meta?'text-emerald-400':((float)$mt['pct']>=$otif_alerta?'text-yellow-400':'text-red-400');
            $mc_cor = (float)$mt['pct']>=$otif_meta?'border-emerald-700/40 bg-emerald-950/20':((float)$mt['pct']>=$otif_alerta?'border-yellow-700/40 bg-yellow-950/20':'border-red-700/40 bg-red-950/20');
            $pf_m= $mt['total_valor']>0 ? round($mt['total_frete']/$mt['total_valor']*100,1) : null;
            $pfc = $pf_m===null?'text-gray-600':($pf_m>4?'text-red-400':($pf_m>3?'text-yellow-400':'text-emerald-400'));
            $pf_bg = $pf_m===null?'bg-gray-900/20':($pf_m>4?'border-red-700/40 bg-red-950/20':($pf_m>3?'border-yellow-700/40 bg-yellow-950/20':'border-emerald-700/40 bg-emerald-950/20'));
            $ok_ent = (int)$mt['entregas'] - (int)$mt['diverg'];
            $taxa_div = $mt['entregas'] > 0 ? round(((int)$mt['diverg']/(int)$mt['entregas'])*100, 1) : 0;
        ?>
        <div class="border rounded-lg p-3 <?=$mc_cor?>">
            <!-- Header com Nome e Placa -->
            <div class="flex justify-between items-start mb-2">
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-gray-100 text-sm"><?=htmlspecialchars(mb_substr($mt['motorista'],0,18))?></p>
                    <p class="text-xs text-gray-500 font-mono"><?=htmlspecialchars($mt['placa'])?></p>
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="text-xs text-gray-500 mb-0">OTIF</p>
                    <p class="text-2xl font-black <?=$mc?>"><?=$mt['pct']?>%</p>
                </div>
            </div>

            <!-- Grid de Métricas -->
            <div class="grid grid-cols-4 gap-2 mb-3 pb-2 border-b border-gray-700/40">
                <div class="text-center">
                    <p class="text-[10px] text-gray-500">Mapas</p>
                    <p class="text-sm font-black text-blue-300"><?=$mt['mapas']?></p>
                </div>
                <div class="text-center">
                    <p class="text-[10px] text-gray-500">OK</p>
                    <p class="text-sm font-black text-emerald-400"><?=$ok_ent?></p>
                </div>
                <div class="text-center">
                    <p class="text-[10px] text-gray-500">Div.</p>
                    <p class="text-sm font-black text-red-400"><?=$mt['diverg']?></p>
                </div>
                <div class="text-center">
                    <p class="text-[10px] text-gray-500">Taxa</p>
                    <p class="text-sm font-black <?=$taxa_div>5?'text-red-400':($taxa_div>2?'text-yellow-400':'text-emerald-400')?>"><?=$taxa_div?>%</p>
                </div>
            </div>

            <!-- Valor e Frete -->
            <div class="grid grid-cols-3 gap-2 text-xs">
                <div class="bg-gray-800/50 rounded p-2 border border-gray-700/30">
                    <p class="text-gray-600 mb-0.5">Valor</p>
                    <p class="font-black text-gray-200">R$ <?=number_format($mt['total_valor']/1000,0,',','.')?>k</p>
                </div>
                <div class="bg-gray-800/50 rounded p-2 border border-gray-700/30">
                    <p class="text-gray-600 mb-0.5">Frete</p>
                    <p class="font-black text-orange-300">R$ <?=number_format($mt['total_frete']/1000,0,',','.')?>k</p>
                </div>
                <div class="<?=$pf_bg?> rounded p-2 border">
                    <p class="text-gray-600 mb-0.5">% Frete</p>
                    <p class="font-black <?=$pfc?>"><?=$pf_m!==null?$pf_m.'%':'—'?></p>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ══ Scripts ════════════════════════════════════════════════ -->
<script>
Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = 'rgba(255,255,255,0.06)';
Chart.defaults.font.family = "'Segoe UI',Arial,sans-serif";

const PIZZA_COLORS = <?= $pizza_colors ?>;
const OTIF_META    = <?= $otif_meta ?>;
const OTIF_ALERTA  = <?= $otif_alerta ?>;

// ── Distribuição de Fretes (Pizza) ─────────────────────────────
new Chart(document.getElementById('chartDistFrete'), {
    type: 'doughnut',
    data: {
        labels: <?=$dist_frete_labels?>,
        datasets: [{
            data: <?=$dist_frete_data?>,
            backgroundColor: ['#34d399', '#86efac', '#fbbf24', '#ef4444'],
            borderColor: '#1e293b', borderWidth: 2,
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '62%',
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (ctx) => ` Mapas: ${ctx.parsed}`
                }
            }
        }
    }
});

// ── Evolução Diária ────────────────────────────────────────────
new Chart(document.getElementById('chartEvol'), {
    type: 'bar',
    data: {
        labels: <?=$labels_js?>,
        datasets: [
            {
                label: 'Entregas',
                data: <?=$data_ent?>,
                backgroundColor: 'rgba(96,165,250,0.5)',
                borderColor: '#60a5fa', borderWidth: 1, borderRadius: 3, order: 2,
            },
            {
                label: 'Divergências',
                data: <?=$data_div?>,
                backgroundColor: 'rgba(239,68,68,0.5)',
                borderColor: '#ef4444', borderWidth: 1, borderRadius: 3, order: 2,
            },
            {
                label: 'OTIF %',
                data: <?=$data_pct?>,
                type: 'line', borderColor: '#34d399', borderWidth: 2.5,
                pointRadius: 4, tension: 0.3, fill: false, spanGaps: true,
                yAxisID: 'yPct', order: 1,
            },
            {
                label: '% Frete',
                data: <?=$data_pct_frete?>,
                type: 'line', borderColor: '#f97316', borderWidth: 2,
                pointRadius: 4, tension: 0.3, fill: false, spanGaps: true,
                yAxisID: 'yFrete', order: 1,
            },
            {
                label: 'Meta <?=$otif_meta?>%',
                data: <?=$meta_line?>,
                type: 'line', borderColor: 'rgba(52,211,153,.4)',
                borderWidth: 1.5, borderDash: [6,4], pointRadius: 0,
                fill: false, yAxisID: 'yPct',
            },
            {
                label: 'Crítico <?=$otif_critico?>%',
                data: <?=$alerta_line?>,
                type: 'line', borderColor: 'rgba(239,68,68,.3)',
                borderWidth: 1.5, borderDash: [3,3], pointRadius: 0,
                fill: false, yAxisID: 'yPct',
            },
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'top', labels: { boxWidth: 10, font: { size: 9 } } } },
        scales: {
            y:     { ticks: { font: { size: 9 }, stepSize: 1 }, grid: { color: 'rgba(255,255,255,.04)' } },
            yPct:  { position: 'right', min: 0, max: 100, ticks: { callback: v => v+'%', font: { size: 9 } }, grid: { display: false } },
            yFrete: { position: 'right', min: 0, max: 8, ticks: { callback: v => v+'%', font: { size: 9 } }, grid: { display: false } },
            x:     { ticks: { font: { size: 9 }, maxRotation: 45 } }
        }
    }
});

<?php if(!empty($por_rota)): ?>
// ── Pizza Rotas ────────────────────────────────────────────────
new Chart(document.getElementById('chartRotaPizza'), {
    type: 'doughnut',
    data: {
        labels: <?=$rota_pizza_labels?>,
        datasets: [{
            data: <?=$rota_pizza_ent?>,
            backgroundColor: PIZZA_COLORS.slice(0, <?=count($por_rota)?>),
            borderWidth: 2, borderColor: '#1e293b',
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '58%',
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (ctx) => {
                        const pcts = <?=$rota_pizza_pct?>;
                        const divs = <?=$rota_pizza_div?>;
                        return [
                            ` Entregas: ${ctx.parsed}`,
                            ` OTIF: ${pcts[ctx.dataIndex]}%`,
                            ` Divergências: ${divs[ctx.dataIndex]}`,
                        ];
                    }
                }
            }
        }
    }
});
<?php endif; ?>

<?php if(!empty($por_motor)): ?>
// ── Pizza Motoristas ───────────────────────────────────────────
new Chart(document.getElementById('chartMotorPizza'), {
    type: 'doughnut',
    data: {
        labels: <?=$motor_pizza_labels?>,
        datasets: [{
            data: <?=$motor_pizza_ent?>,
            backgroundColor: PIZZA_COLORS.slice(0, <?=count($por_motor)?>),
            borderWidth: 2, borderColor: '#1e293b',
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: '58%',
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (ctx) => {
                        const pcts = <?=$motor_pizza_pct?>;
                        const divs = <?=$motor_pizza_div?>;
                        return [
                            ` Entregas: ${ctx.parsed}`,
                            ` OTIF: ${pcts[ctx.dataIndex]}%`,
                            ` Divergências: ${divs[ctx.dataIndex]}`,
                        ];
                    }
                }
            }
        }
    }
});
<?php endif; ?>

<?php if(!empty($top_div)): ?>
// ── Top Motivos Divergência ────────────────────────────────────
new Chart(document.getElementById('chartDiv'), {
    type: 'bar',
    data: {
        labels: <?=$div_labels?>,
        datasets: [{
            label: 'Ocorrências',
            data: <?=$div_data?>,
            backgroundColor: ['rgba(234,179,8,.75)','rgba(148,163,184,.7)','rgba(180,83,9,.7)',
                              'rgba(99,102,241,.65)','rgba(100,116,139,.55)','rgba(239,68,68,.55)',
                              'rgba(249,115,22,.65)','rgba(52,211,153,.55)'],
            borderWidth: 0, borderRadius: 4,
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, indexAxis: 'y',
        plugins: { legend: { display: false } },
        scales: {
            y: { ticks: { font: { size: 9 } } },
            x: { ticks: { font: { size: 9 }, stepSize: 1 } }
        }
    }
});
<?php endif; ?>

<?php if(!empty($ticket_rota)): ?>
// ── Ticket Médio por Rota ──────────────────────────────────────
new Chart(document.getElementById('chartTicket'), {
    type: 'bar',
    data: {
        labels: <?=$ticket_labels?>,
        datasets: [
            {
                label: 'Ticket Médio (R$)',
                data: <?=$ticket_data?>,
                backgroundColor: 'rgba(251,191,36,.65)',
                borderColor: '#fbbf24', borderWidth: 1, borderRadius: 4, order: 2,
            },
            {
                label: 'Qtd Pedidos',
                data: <?=$ticket_qtd?>,
                type: 'line',
                borderColor: 'rgba(96,165,250,.7)',
                borderWidth: 2, pointRadius: 4, tension: 0.2,
                fill: false, yAxisID: 'yQtd', order: 1,
            },
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'top', labels: { boxWidth: 10, font: { size: 9 } } } },
        scales: {
            y:    { ticks: { callback: v => 'R$ '+v.toLocaleString('pt-BR'), font: { size: 9 } } },
            yQtd: { position: 'right', ticks: { stepSize: 1, font: { size: 9 } }, grid: { display: false } },
            x:    { ticks: { font: { size: 9 }, maxRotation: 30 } }
        }
    }
});
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
