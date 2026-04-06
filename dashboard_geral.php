<?php
/**
 * dashboard_geral.php — Dashboard Principal
 *
 * Layout (ordem):
 *  1. OTIF Diário — dois gráficos lado a lado:
 *     a) Entregas totais × Divergências (período filtrado)
 *     b) Entregas por Mapa × Divergências — D-1 fixo (sempre ontem)
 *  2. Mapas do dia (cadastrados hoje)
 *  3. Devoluções
 *  4. Status de Pedidos
 *  5. Top Motivos
 *
 * Filtro padrão: mensal (redireciona para custom com 1º até hoje)
 * Gráfico D-1: não responde ao filtro — sempre D-1
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php'); exit;
}
if (!in_array($_SESSION['role'], ['admin', 'gestor'])) {
    $dest = $_SESSION['role'] === 'vendedor' ? 'meus_agendamentos.php' : 'todos_pedidos.php';
    header("Location: $dest"); exit;
}

/* ── Redireciona para custom mensal se nenhum range informado ── */
if (!isset($_GET['range'])) {
    $ini_mes = date('Y-m-01');
    $fim_mes = date('Y-m-t');
    header("Location: dashboard_geral.php?range=custom&ini={$ini_mes}&fim={$fim_mes}");
    exit;
}

/* ── Range de datas (filtro principal) ──────────────────────── */
$range = $_GET['range'] ?? 'custom';
switch ($range) {
    case '7d':  $di = date('Y-m-d', strtotime('-6 days')); $df = date('Y-m-d'); break;
    case '15d': $di = date('Y-m-d', strtotime('-14 days')); $df = date('Y-m-d'); break;
    case 'mes': $di = date('Y-m-01'); $df = date('Y-m-d'); break;
    default:
        $di = $_GET['ini'] ?? date('Y-m-01');
        $df = $_GET['fim'] ?? date('Y-m-t');
        $range = 'custom';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $di)) $di = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) $df = date('Y-m-t');
$di_label = date('d/m/Y', strtotime($di));
$df_label = date('d/m/Y', strtotime($df));

/* ── D-1 fixo para gráfico de mapas (regra fim de semana) ──────
 * Sábado (6), Domingo (7) e Segunda (1) → mostra dados de Sexta
 * porque não há entregas no fim de semana.
 * Mapas da sexta são entregues na segunda, divergências chegam no fim do dia.
 * Demais dias → D-1 normal (ontem).
 */
$dow_hoje = (int)date('N'); // 1=seg … 7=dom
if ($dow_hoje === 1) {
    // Segunda → sexta passada (3 dias atrás)
    $d1 = date('Y-m-d', strtotime('-3 days'));
    $d1_contexto = 'Sex anterior';
} elseif ($dow_hoje === 6) {
    // Sábado → sexta (ontem)
    $d1 = date('Y-m-d', strtotime('-1 day'));
    $d1_contexto = 'Sex (ontem)';
} elseif ($dow_hoje === 7) {
    // Domingo → sexta (2 dias atrás)
    $d1 = date('Y-m-d', strtotime('-2 days'));
    $d1_contexto = 'Sex passada';
} else {
    // Dias úteis normais → ontem
    $d1 = date('Y-m-d', strtotime('-1 day'));
    $d1_contexto = null;
}
$d1_label = date('d/m/Y', strtotime($d1));

/* ── Helpers ─────────────────────────────────────────────────── */
function cfg(PDO $pdo, string $chave, $default = null) {
    $s = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave=?");
    $s->execute([$chave]);
    $v = $s->fetchColumn();
    return $v !== false ? $v : $default;
}
function getMeta(PDO $pdo, string $tipo, string $escopo = 'geral'): ?array {
    try {
        $s = $pdo->prepare("SELECT * FROM metas WHERE tipo=? AND escopo=? AND ativo=1 LIMIT 1");
        $s->execute([$tipo, $escopo]);
        return $s->fetch() ?: null;
    } catch (Exception $e) { return null; }
}

/* ── Configurações ───────────────────────────────────────────── */
$refresh_seg  = max(30, (int)cfg($pdo, 'dashboard_refresh_segundos', 300));
$otif_meta    = (float)cfg($pdo, 'otif_meta_pct', 95);
$otif_alerta  = (float)cfg($pdo, 'otif_alerta_pct', 85);
$otif_critico = (float)cfg($pdo, 'otif_critico_pct', 70);
$meta_dev     = getMeta($pdo, 'devolucoes', 'geral');
$dev_meta_val    = (float)($meta_dev['valor']         ?? 5000);
$dev_alerta_val  = (float)($meta_dev['valor_alerta']  ?? 3000);
$dev_critico_val = (float)($meta_dev['valor_critico'] ?? 1000);

try {

/* ── OTIF: evolução diária (período filtrado) ────────────────── */
$otif_evol = $pdo->prepare("
    SELECT data_entrega AS dia,
           SUM(total_entregas) AS entregas,
           SUM(total_divergencias) AS diverg,
           ROUND((SUM(total_entregas)-SUM(total_divergencias))/NULLIF(SUM(total_entregas),0)*100,1) AS pct
    FROM otif_mapas
    WHERE data_entrega BETWEEN ? AND ?
    GROUP BY dia ORDER BY dia
");
$otif_evol->execute([$di, $df]); $otif_evol = $otif_evol->fetchAll();

$otif_geral = $pdo->prepare("
    SELECT ROUND((SUM(total_entregas)-SUM(total_divergencias))/NULLIF(SUM(total_entregas),0)*100,1) AS pct,
           SUM(total_entregas) AS entregas, SUM(total_divergencias) AS diverg
    FROM otif_mapas WHERE data_entrega BETWEEN ? AND ?
");
$otif_geral->execute([$di, $df]); $otif_geral = $otif_geral->fetch();
$otif_pct = (float)($otif_geral['pct'] ?? 0);
$otif_cor = $otif_pct >= $otif_meta ? 'emerald' : ($otif_pct >= $otif_alerta ? 'yellow' : 'red');

/* ── Mapas D-1: entregas por mapa × divergências ──────────────── */
$mapas_d1 = [];
try {
    $md1 = $pdo->prepare("
        SELECT m.id, m.numero_mapa, m.total_entregas, m.total_divergencias,
               rt.nome AS rota_nome, mt.nome AS motorista_nome
        FROM otif_mapas m
        LEFT JOIN rotas rt ON m.rota_id = rt.id
        LEFT JOIN motoristas mt ON m.motorista_id = mt.id
        WHERE m.data_entrega = ?
        ORDER BY m.numero_mapa ASC
    ");
    $md1->execute([$d1]); $mapas_d1 = $md1->fetchAll();
} catch (Throwable $e) { $mapas_d1 = []; }

// % OTIF calculado a partir dos mapas do D-1
$d1_total_ent  = array_sum(array_column($mapas_d1, 'total_entregas'));
$d1_total_div  = array_sum(array_column($mapas_d1, 'total_divergencias'));
$d1_otif_pct   = $d1_total_ent > 0
    ? round(($d1_total_ent - $d1_total_div) / $d1_total_ent * 100, 1) : null;
$d1_otif_cor   = $d1_otif_pct === null ? 'gray'
    : ($d1_otif_pct >= $otif_meta ? 'emerald'
    : ($d1_otif_pct >= $otif_alerta ? 'yellow' : 'red'));

/* ── Devoluções: evolução diária em R$ ──────────────────────── */
$dev_evol = $pdo->prepare("
    SELECT DATE(data_cadastro) AS dia,
           COUNT(*) AS qtd,
           COALESCE(SUM(valor_pedido),0) AS valor
    FROM cancelamentos
    WHERE is_devolucao=1 AND status='devolvido' AND arquivado=0
      AND DATE(data_cadastro) BETWEEN ? AND ?
    GROUP BY dia ORDER BY dia
");
$dev_evol->execute([$di, $df]); $dev_evol = $dev_evol->fetchAll();
$dev_total_val = array_sum(array_column($dev_evol, 'valor'));
$dev_cor = 'emerald';
if ($dev_total_val > $dev_critico_val)     $dev_cor = 'red_blink';
elseif ($dev_total_val > $dev_meta_val)    $dev_cor = 'red';
elseif ($dev_total_val > $dev_alerta_val)  $dev_cor = 'yellow';

/* ── Totais por área (status atual) ─────────────────────────── */
$ag_counts = $pdo->query("
    SELECT COUNT(*) AS total,
           SUM(status='agendado_vendedor') AS ag_vend,
           SUM(status='agendado_expedicao') AS ag_exped,
           SUM(status='em_rota') AS em_rota,
           SUM(data_fechamento < CURDATE() AND status NOT IN('entregue','em_rota')) AS atrasados
    FROM pedidos WHERE arquivado=0
")->fetch();

$dev_counts = $pdo->query("
    SELECT COUNT(*) AS total,
           SUM(status='aguardando_liberacao') AS aguardando,
           SUM(status='aprovado') AS aprovado
    FROM cancelamentos WHERE is_devolucao=1 AND arquivado=0
")->fetch();

$corte_counts = ['total'=>0,'aguardando_acao'=>0,'em_andamento'=>0];
try {
    $cc = $pdo->query("SELECT status, COUNT(*) AS n FROM pedidos_corte WHERE arquivado=0 GROUP BY status");
    foreach ($cc->fetchAll() as $r) {
        $corte_counts['total'] += $r['n'];
        if ($r['status'] === 'chegou_fabrica') $corte_counts['aguardando_acao'] += $r['n'];
        if (in_array($r['status'],['agendado','liberado_carregamento','em_rota'])) $corte_counts['em_andamento'] += $r['n'];
    }
} catch (Exception $e) {}

/* ── Top 3 motivos devoluções ───────────────────────────────── */
$top_dev = $pdo->prepare("
    SELECT
        CASE
            WHEN TRIM(c.motivo_outro) != '' AND c.motivo_outro IS NOT NULL
                THEN TRIM(c.motivo_outro)
            WHEN m.nome IS NOT NULL THEN m.nome
            ELSE 'Não informado'
        END AS motivo,
        COUNT(*) AS total
    FROM cancelamentos c
    LEFT JOIN motivos_cancelamento m ON c.motivo_id = m.id
    WHERE c.is_devolucao = 1
      AND DATE(c.data_cadastro) BETWEEN ? AND ?
    GROUP BY motivo
    ORDER BY total DESC LIMIT 3
");
$top_dev->execute([$di, $df]); $top_dev = $top_dev->fetchAll();

/* ── Top 3 divergências OTIF ────────────────────────────────── */
$top_otif = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(d.motivo_outro),''), om.nome, 'Não especificado') AS motivo,
           SUM(d.quantidade) AS total
    FROM otif_mapa_divergencias d
    LEFT JOIN otif_motivos_divergencia om ON d.motivo_id=om.id
    JOIN otif_mapas m ON d.mapa_id=m.id
    WHERE m.data_entrega BETWEEN ? AND ?
    GROUP BY motivo ORDER BY total DESC LIMIT 3
");
$top_otif->execute([$di,$df]); $top_otif = $top_otif->fetchAll();

/* ── Mapas do dia (hoje) ─────────────────────────────────────── */
$mapas_hoje = [];
try {
    $mh = $pdo->prepare("
        SELECT m.numero_mapa, m.status, m.total_entregas, m.total_divergencias,
               m.valor_total, m.valor_frete,
               rt.nome AS rota_nome, mt.nome AS motorista_nome, mt.placa
        FROM otif_mapas m
        LEFT JOIN rotas rt ON m.rota_id = rt.id
        LEFT JOIN motoristas mt ON m.motorista_id = mt.id
        WHERE m.data_entrega = CURDATE()
        ORDER BY m.id DESC
    ");
    $mh->execute(); $mapas_hoje = $mh->fetchAll();
} catch (Throwable $e) { $mapas_hoje = []; }

} catch (Throwable $e) {
    error_log('[dashboard_geral] ' . $e->getMessage());
}

/* ── Alertas ticker ──────────────────────────────────────────── */
$alertas = [];
if (($ag_counts['atrasados'] ?? 0) > 0)
    $alertas[] = "⚠️ {$ag_counts['atrasados']} agendamento(s) atrasado(s)";
if ($otif_pct > 0 && $otif_pct < $otif_meta)
    $alertas[] = "📉 OTIF abaixo da meta: {$otif_pct}% (meta: {$otif_meta}%)";
if ($dev_total_val > $dev_meta_val)
    $alertas[] = "💸 Devoluções acima da meta: R$ " . number_format($dev_total_val,2,',','.');
$corte_dias = 0;
try {
    $corte_dias = (int)$pdo->query("
        SELECT COUNT(*) FROM pedidos_corte
        WHERE status='chegou_fabrica' AND arquivado=0
          AND updated_at <= DATE_SUB(NOW(), INTERVAL 2 DAY)
    ")->fetchColumn();
    if ($corte_dias > 0) $alertas[] = "✂️ {$corte_dias} corte(s) aguardando agendamento há mais de 2 dias";
} catch (Exception $e) {}
if (empty($alertas)) $alertas[] = "✅ Sem alertas críticos no momento";

/* ── Prepara JSON para Chart.js ──────────────────────────────── */
// Range completo de datas (filtro)
$date_range = [];
$d = new DateTime($di); $end = new DateTime($df);
while ($d <= $end) { $date_range[] = $d->format('Y-m-d'); $d->modify('+1 day'); }

$otif_by_day   = array_column($otif_evol, 'pct',      'dia');
$otif_ent_day  = array_column($otif_evol, 'entregas', 'dia');
$otif_div_day  = array_column($otif_evol, 'diverg',   'dia');
$otif_labels   = array_map(fn($d) => date('d/m', strtotime($d)), $date_range);
$otif_ent_data = array_map(fn($d) => isset($otif_ent_day[$d]) ? (int)$otif_ent_day[$d] : 0, $date_range);
$otif_div_data = array_map(fn($d) => isset($otif_div_day[$d]) ? (int)$otif_div_day[$d] : 0, $date_range);

// Devoluções
$dev_by_day  = array_column($dev_evol, 'valor', 'dia');
$dev_data    = array_map(fn($d) => isset($dev_by_day[$d]) ? round((float)$dev_by_day[$d], 2) : 0, $date_range);
$dev_meta_line = array_fill(0, count($date_range), $dev_meta_val);

// Gráfico D-1: por mapa
$d1_mapa_labels  = [];
$d1_mapa_ent     = [];
$d1_mapa_div     = [];
$d1_mapa_info    = []; // array com numero_mapa, rota, motorista
foreach ($mapas_d1 as $m) {
    $d1_mapa_labels[] = '#' . $m['numero_mapa'];
    $d1_mapa_ent[]    = (int)($m['total_entregas'] ?? 0);
    $d1_mapa_div[]    = (int)($m['total_divergencias'] ?? 0);
    $d1_mapa_info[]   = [
        'mapa'      => $m['numero_mapa'],
        'rota'      => $m['rota_nome'] ?? '—',
        'motorista' => $m['motorista_nome'] ?? '—',
    ];
}

$chart_labels      = json_encode($otif_labels);
$chart_otif_ent    = json_encode($otif_ent_data);
$chart_otif_div    = json_encode($otif_div_data);
$chart_dev         = json_encode($dev_data);
$chart_dev_meta    = json_encode($dev_meta_line);
$chart_d1_labels   = json_encode($d1_mapa_labels);
$chart_d1_ent      = json_encode($d1_mapa_ent);
$chart_d1_div      = json_encode($d1_mapa_div);
$chart_d1_info     = json_encode($d1_mapa_info);

// Doughnut
$doughnut_labels = json_encode(['Ag. Vendedor','Ag. Expedição','Em Rota','Atrasados','Dev. Pendentes','Cortes Ativos']);
$doughnut_data   = json_encode([
    (int)($ag_counts['ag_vend']??0),
    (int)($ag_counts['ag_exped']??0),
    (int)($ag_counts['em_rota']??0),
    (int)($ag_counts['atrasados']??0),
    (int)($dev_counts['aguardando']??0) + (int)($dev_counts['aprovado']??0),
    (int)($corte_counts['total']),
]);
$doughnut_colors = json_encode(['#f59e0b','#3b82f6','#8b5cf6','#ef4444','#60a5fa','#fbbf24']);

$modo_tv = isset($_GET['tv']);
include 'includes/header.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<?php if ($modo_tv): ?>
<style>
    nav.topnav { display: none !important; }
    .page-body { padding: 16px !important; max-width: 100% !important; }
    body { background: #0a0f1e !important; }
</style>
<?php endif; ?>

<!-- ══ Cabeçalho ════════════════════════════════════════════════ -->
<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-3">
        <h1 class="text-xl font-black text-[var(--primary)] flex items-center gap-2">
            <i class="fas fa-gauge"></i> Dashboard
        </h1>
        <span class="text-gray-600 text-sm"><?= $di_label ?> → <?= $df_label ?></span>
        <span class="px-3 py-1 rounded-full text-xs font-black flex items-center gap-1.5
                     <?= $otif_cor === 'emerald' ? 'bg-emerald-900/50 text-emerald-400 border border-emerald-700'
                       : ($otif_cor === 'yellow'  ? 'bg-yellow-900/50 text-yellow-400 border border-yellow-700'
                       : 'bg-red-900/50 text-red-400 border border-red-700 blink-urgent') ?>">
            <i class="fas fa-circle text-[8px]"></i>
            OTIF <?= $otif_pct ?>%
        </span>
    </div>
    <div class="flex flex-wrap gap-2 items-center">
        <?php foreach (['7d'=>'7 dias','15d'=>'15 dias','mes'=>'Mês'] as $r=>$rl): ?>
        <a href="?range=<?= $r ?>"
           class="px-3 py-1.5 rounded-xl text-xs font-medium transition
                  <?= $range===$r ? 'bg-[var(--primary)] text-black' : 'bg-gray-800 hover:bg-gray-700 text-gray-400' ?>">
            <?= $rl ?>
        </a>
        <?php endforeach; ?>
        <form method="GET" class="flex gap-1.5 items-center">
            <input type="hidden" name="range" value="custom">
            <input type="date" name="ini" value="<?= $di ?>"
                   class="glass-card rounded-lg px-2 py-1.5 text-xs focus:border-[var(--primary)] focus:outline-none">
            <input type="date" name="fim" value="<?= $df ?>"
                   class="glass-card rounded-lg px-2 py-1.5 text-xs focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-3 py-1.5 rounded-lg text-xs font-bold">
                <i class="fas fa-filter"></i>
            </button>
        </form>
        <a href="exportar_dashboard.php?formato=pdf&ini=<?= $di ?>&fim=<?= $df ?>"
           target="_blank"
           class="bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
        <?php if (!$modo_tv): ?>
        <a href="?range=<?= $range ?>&ini=<?= $di ?>&fim=<?= $df ?>&tv=1"
           class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1"
           title="Modo TV — Fullscreen">
            <i class="fas fa-tv"></i> TV
        </a>
        <?php else: ?>
        <a href="?range=<?= $range ?>&ini=<?= $di ?>&fim=<?= $df ?>"
           class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-compress"></i> Sair TV
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- ══ Ticker de alertas ══════════════════════════════════════ -->
<div class="flex items-center gap-0 overflow-hidden rounded-xl mb-5 border border-gray-700"
     style="height:34px;background:#0f172a">
    <div class="flex-shrink-0 px-3 py-1 bg-[var(--primary)] text-black text-xs font-black flex items-center gap-1.5 h-full rounded-l-xl">
        <i class="fas fa-satellite-dish"></i> AO VIVO
    </div>
    <div class="flex-1 overflow-hidden relative h-full">
        <div class="ticker-inner flex items-center gap-8 h-full text-xs text-gray-300 whitespace-nowrap absolute"
             id="tickerInner">
            <?php foreach ($alertas as $alerta): ?>
            <span class="flex-shrink-0 px-4"><?= htmlspecialchars($alerta) ?></span>
            <span class="text-gray-700 flex-shrink-0">•</span>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="flex-shrink-0 px-3 text-gray-500 text-xs flex items-center gap-1.5 border-l border-gray-700 h-full">
        <i class="fas fa-clock text-[10px]"></i>
        <span id="lastUpdate"><?= date('H:i:s') ?></span>
    </div>
</div>

<!-- ══ ROW 1: OTIF Diário — dois gráficos ═══════════════════════ -->
<div class="mb-2">
    <h2 class="font-bold text-gray-200 flex items-center gap-2 mb-3">
        <i class="fas fa-chart-line text-emerald-400"></i> OTIF Diário
        <span class="text-xs text-gray-500 font-normal">Meta: ≥<?= $otif_meta ?>% · Alerta: <?= $otif_alerta ?>%</span>
        <span class="ml-auto text-3xl font-black <?= $otif_cor === 'emerald' ? 'text-emerald-400' : ($otif_cor === 'yellow' ? 'text-yellow-400' : 'text-red-400') ?>">
            <?= $otif_pct ?>%
        </span>
        <span class="text-xs <?= $otif_cor === 'emerald' ? 'text-emerald-600' : ($otif_cor === 'yellow' ? 'text-yellow-600' : 'text-red-600') ?>">
            <?= $otif_cor === 'emerald' ? '✅ Acima da meta' : ($otif_cor === 'yellow' ? '⚠️ Alerta' : '🔴 Crítico') ?>
        </span>
    </h2>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">

    <!-- Gráfico 1: Entregas totais × Divergências (período filtrado) -->
    <div class="glass-card rounded-2xl p-5">
        <div class="flex justify-between items-center mb-3">
            <div>
                <p class="text-sm font-semibold text-gray-300">Entregas Totais × Divergências</p>
                <span class="text-xs text-gray-500"><?= $di_label ?> → <?= $df_label ?></span>
            </div>
            <!-- % OTIF do período (mensal/filtrado) -->
            <div class="text-right flex-shrink-0">
                <p class="text-2xl font-black <?= $otif_cor === 'emerald' ? 'text-emerald-400' : ($otif_cor === 'yellow' ? 'text-yellow-400' : 'text-red-400') ?>">
                    <?= $otif_pct ?>%
                </p>
                <p class="text-[10px] <?= $otif_cor === 'emerald' ? 'text-emerald-700' : ($otif_cor === 'yellow' ? 'text-yellow-700' : 'text-red-700') ?>">
                    OTIF do período
                </p>
            </div>
        </div>
        <div style="position:relative;height:200px">
            <canvas id="chartOTIF"></canvas>
        </div>
    </div>

    <!-- Gráfico 2: Entregas por Mapa × Divergências (D-1 fixo) -->
    <div class="glass-card rounded-2xl p-5">
        <div class="flex justify-between items-center mb-3">
            <div>
                <p class="text-sm font-semibold text-gray-300">Entregas por Mapa × Divergências</p>
                <span class="text-xs px-2 py-0.5 rounded-full bg-blue-900/50 text-blue-400 border border-blue-800 font-bold">
                    <?= $d1_contexto ? $d1_contexto . ' · ' : 'D-1 · ' ?><?= $d1_label ?>
                </span>
            </div>
            <!-- % OTIF do D-1 -->
            <?php if ($d1_otif_pct !== null): ?>
            <div class="text-right flex-shrink-0">
                <p class="text-2xl font-black <?= $d1_otif_cor === 'emerald' ? 'text-emerald-400' : ($d1_otif_cor === 'yellow' ? 'text-yellow-400' : 'text-red-400') ?>">
                    <?= $d1_otif_pct ?>%
                </p>
                <p class="text-[10px] <?= $d1_otif_cor === 'emerald' ? 'text-emerald-700' : ($d1_otif_cor === 'yellow' ? 'text-yellow-700' : 'text-red-700') ?>">
                    OTIF do dia
                </p>
            </div>
            <?php endif; ?>
        </div>
        <?php if (empty($mapas_d1)): ?>
        <div class="flex items-center justify-center h-48 text-gray-600 text-sm">
            <i class="fas fa-inbox mr-2"></i> Nenhum mapa registrado em <?= $d1_label ?>
        </div>
        <?php else: ?>
        <div style="position:relative;height:200px">
            <canvas id="chartD1"></canvas>
        </div>
        <!-- Rótulos por mapa abaixo do gráfico -->
        <div class="mt-3 grid gap-1" style="grid-template-columns: repeat(<?= count($mapas_d1) ?>, 1fr)">
            <?php foreach ($mapas_d1 as $m): ?>
            <div class="text-center px-1">
                <p class="text-[10px] font-black text-[var(--primary)] leading-tight">#<?= htmlspecialchars($m['numero_mapa']) ?></p>
                <p class="text-[9px] text-gray-400 leading-tight truncate" title="<?= htmlspecialchars($m['rota_nome'] ?? '') ?>"><?= htmlspecialchars(mb_substr($m['rota_nome'] ?? '—', 0, 12)) ?></p>
                <p class="text-[9px] text-gray-500 leading-tight truncate" title="<?= htmlspecialchars($m['motorista_nome'] ?? '') ?>"><?= htmlspecialchars(mb_substr($m['motorista_nome'] ?? '—', 0, 12)) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ══ ROW 2: Mapas do dia (hoje) ═══════════════════════════════ -->
<?php if (!empty($mapas_hoje)): ?>
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-map text-[var(--primary)]"></i> Mapas de Entrega de Hoje
        <span class="text-xs text-gray-500 font-normal">(<?= count($mapas_hoje) ?> mapa<?= count($mapas_hoje)!=1?'s':'' ?>)</span>
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
    <?php foreach ($mapas_hoje as $mh):
        $otif_mh = ($mh['total_entregas']??0) > 0
            ? round((($mh['total_entregas']-$mh['total_divergencias'])/$mh['total_entregas'])*100,1) : null;
        $pct_fh  = ($mh['valor_total']>0 && $mh['valor_frete']>0)
            ? round(($mh['valor_frete']/$mh['valor_total'])*100,2) : null;
        $fh_cor  = $pct_fh===null ? 'text-gray-500' : ($pct_fh>4?'text-red-400':($pct_fh>3?'text-yellow-400':'text-emerald-400'));
    ?>
    <a href="/otif.php" class="bg-gray-900/60 border border-gray-700 rounded-xl p-3 hover:border-[var(--primary)] transition block">
        <div class="flex justify-between items-start mb-2">
            <span class="font-black text-white">#<?= htmlspecialchars($mh['numero_mapa']) ?></span>
            <span class="text-xs px-2 py-0.5 rounded-full font-bold border
                <?= $mh['status']==='finalizado' ? 'bg-green-900/50 text-green-400 border-green-700' : 'bg-blue-900/50 text-blue-400 border-blue-700' ?>">
                <?= $mh['status']==='finalizado' ? '✅ Finalizado' : '🔵 Em Aberto' ?>
            </span>
        </div>
        <div class="text-xs text-gray-400 space-y-0.5">
            <?php if ($mh['rota_nome']): ?><div><i class="fas fa-route w-3.5 text-gray-600"></i> <?= htmlspecialchars($mh['rota_nome']) ?></div><?php endif; ?>
            <?php if ($mh['motorista_nome']): ?><div><i class="fas fa-id-card w-3.5 text-gray-600"></i> <?= htmlspecialchars($mh['motorista_nome']) ?> · <span class="font-mono"><?= htmlspecialchars($mh['placa']??'') ?></span></div><?php endif; ?>
            <div class="flex gap-3 mt-1 flex-wrap">
                <?php if ($mh['total_entregas']>0): ?>
                <span><i class="fas fa-boxes-stacked text-gray-600 mr-0.5"></i><?= $mh['total_entregas'] ?> ent. / <span class="text-red-400"><?= $mh['total_divergencias'] ?> div.</span></span>
                <?php endif; ?>
                <?php if ($otif_mh !== null): ?>
                <span class="font-bold <?= $otif_mh>=95?'text-emerald-400':($otif_mh>=85?'text-yellow-400':'text-red-400') ?>">OTIF <?= $otif_mh ?>%</span>
                <?php endif; ?>
                <?php if ($pct_fh !== null): ?>
                <span class="font-bold <?= $fh_cor ?>"><i class="fas fa-truck mr-0.5"></i><?= $pct_fh ?>% frete</span>
                <?php endif; ?>
            </div>
        </div>
    </a>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- ══ ROW 3: Devoluções ══════════════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <div class="flex justify-between items-start mb-4">
        <div>
            <h2 class="font-bold text-gray-200 flex items-center gap-2">
                <i class="fas fa-rotate-left text-blue-400"></i> Devoluções
            </h2>
            <p class="text-xs text-gray-500 mt-0.5">Meta: não ultrapassar R$ <?= number_format($dev_meta_val,0,',','.') ?></p>
        </div>
        <div class="text-right">
            <p class="text-3xl font-black <?= in_array($dev_cor,['red','red_blink']) ? 'text-red-400' : ($dev_cor === 'yellow' ? 'text-yellow-400' : 'text-emerald-400') ?>">
                R$ <?= number_format($dev_total_val,0,',','.') ?>
            </p>
            <p class="text-xs <?= in_array($dev_cor,['red','red_blink']) ? 'text-red-600' : ($dev_cor === 'yellow' ? 'text-yellow-600' : 'text-emerald-600') ?>">
                <?= $dev_cor === 'emerald' ? '✅ Abaixo do alerta' : ($dev_cor === 'yellow' ? '⚠️ Atenção — acima do alerta' : ($dev_cor === 'red_blink' ? '🚨 CRÍTICO' : '🔴 Acima da meta')) ?>
            </p>
        </div>
    </div>
    <div style="position:relative;height:180px">
        <canvas id="chartDev"></canvas>
    </div>
</div>

<!-- ══ ROW 4: Status de Pedidos ══════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-circle-nodes text-[var(--primary)]"></i> Status de Pedidos
    </h2>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-center">
        <div style="position:relative;height:220px">
            <canvas id="chartStatus"></canvas>
        </div>
        <div class="grid grid-cols-2 gap-2 text-xs">
            <?php
            $st_items = [
                ['Ag. Vendedor',  $ag_counts['ag_vend']??0,    'text-yellow-400',  'todos_pedidos.php?status=agendado_vendedor'],
                ['Ag. Expedição', $ag_counts['ag_exped']??0,   'text-blue-400',    'todos_pedidos.php?status=agendado_expedicao'],
                ['Em Rota',       $ag_counts['em_rota']??0,    'text-purple-400',  'todos_pedidos.php?status=em_rota'],
                ['Atrasados',     $ag_counts['atrasados']??0,  'text-red-400',     'todos_pedidos.php?status=atrasado'],
                ['Devoluções',    ($dev_counts['aguardando']??0)+($dev_counts['aprovado']??0), 'text-sky-400', 'devolucoes.php'],
                ['Cortes',        $corte_counts['total'],       'text-amber-400',  'pedidos_corte.php'],
            ];
            foreach ($st_items as [$lbl,$val,$cor,$link]):
            ?>
            <a href="<?= $link ?>" class="flex justify-between items-center bg-gray-900/60 rounded-xl px-3 py-2.5 hover:bg-gray-900 transition">
                <span class="text-gray-400"><?= $lbl ?></span>
                <span class="font-black text-lg <?= $cor ?>"><?= $val ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ══ ROW 5: Top Motivos ═════════════════════════════════════ -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2">
        <i class="fas fa-ranking-star text-[var(--primary)]"></i> Top Motivos do Período
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
        <?php
        $medalhas = ['🥇','🥈','🥉'];
        $medal_colors = ['text-yellow-400','text-gray-400','text-amber-700'];
        $tops = [
            ['Devoluções',     'text-blue-400',   'fa-rotate-left',  $top_dev],
            ['Div. OTIF',      'text-emerald-400','fa-chart-line',   $top_otif],
        ];
        foreach ($tops as [$titulo, $cor, $ico, $data]):
        ?>
        <div>
            <p class="text-xs font-bold <?= $cor ?> mb-2 flex items-center gap-1">
                <i class="fas <?= $ico ?> text-[10px]"></i><?= $titulo ?>
            </p>
            <?php if (empty($data)): ?>
            <p class="text-gray-600 text-xs">Sem dados no período.</p>
            <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($data as $i => $item): ?>
                <div class="flex items-start gap-2 bg-gray-900/60 rounded-xl px-3 py-2">
                    <span class="text-lg leading-none flex-shrink-0 <?= $medal_colors[$i] ?? 'text-gray-600' ?>">
                        <?= $medalhas[$i] ?? '' ?>
                    </span>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs text-gray-300 leading-tight truncate"
                           title="<?= htmlspecialchars($item['motivo']) ?>">
                            <?= htmlspecialchars(mb_substr($item['motivo'],0,40)) ?>
                        </p>
                        <p class="text-xs font-black <?= $cor ?> mt-0.5"><?= $item['total'] ?> ocorrência<?= $item['total']!=1?'s':'' ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ══ Scripts Chart.js ═════════════════════════════════════════ -->
<script>
Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = 'rgba(255,255,255,0.06)';
Chart.defaults.font.family = "'Segoe UI', Arial, sans-serif";

const labels = <?= $chart_labels ?>;

// ── Gráfico 1: Entregas totais × Divergências (período filtrado) ──
new Chart(document.getElementById('chartOTIF').getContext('2d'), {
    type: 'bar',
    data: {
        labels,
        datasets: [
            {
                label: 'Entregas',
                data: <?= $chart_otif_ent ?>,
                backgroundColor: 'rgba(52,211,153,0.55)',
                borderColor: '#34d399',
                borderWidth: 1,
                borderRadius: 4,
                order: 2,
            },
            {
                label: 'Divergências',
                data: <?= $chart_otif_div ?>,
                type: 'line',
                borderColor: '#f87171',
                backgroundColor: 'rgba(248,113,113,0.15)',
                borderWidth: 2.5,
                pointRadius: 5,
                pointBackgroundColor: '#f87171',
                tension: 0.3,
                fill: false,
                spanGaps: true,
                order: 1,
            },
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: true, position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
            tooltip: {
                callbacks: {
                    label: ctx => ctx.datasetIndex === 0
                        ? ` Entregas: ${ctx.parsed.y}`
                        : ` Divergências: ${ctx.parsed.y}`
                }
            }
        },
        scales: {
            y: { beginAtZero: true, ticks: { font: { size: 10 }, stepSize: 1 }, grid: { color: 'rgba(255,255,255,0.05)' } },
            x: { ticks: { font: { size: 10 }, maxRotation: 45 } }
        }
    }
});

// ── Gráfico 2: Entregas por Mapa × Divergências (D-1 fixo) ──────
<?php if (!empty($mapas_d1)): ?>
const d1Labels  = <?= $chart_d1_labels ?>;
const d1Info    = <?= $chart_d1_info ?>;

new Chart(document.getElementById('chartD1').getContext('2d'), {
    type: 'bar',
    data: {
        labels: d1Labels,
        datasets: [
            {
                label: 'Entregas',
                data: <?= $chart_d1_ent ?>,
                backgroundColor: 'rgba(99,179,237,0.6)',
                borderColor: '#63b3ed',
                borderWidth: 1,
                borderRadius: 4,
                order: 2,
            },
            {
                label: 'Divergências',
                data: <?= $chart_d1_div ?>,
                type: 'line',
                borderColor: '#f87171',
                backgroundColor: 'rgba(248,113,113,0.15)',
                borderWidth: 2.5,
                pointRadius: 6,
                pointBackgroundColor: '#f87171',
                tension: 0.2,
                fill: false,
                order: 1,
            },
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: true, position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
            tooltip: {
                callbacks: {
                    title: (items) => {
                        const idx = items[0].dataIndex;
                        const info = d1Info[idx];
                        return [`Mapa #${info.mapa}`, `Rota: ${info.rota}`, `Motorista: ${info.motorista}`];
                    },
                    label: ctx => ctx.datasetIndex === 0
                        ? ` Entregas: ${ctx.parsed.y}`
                        : ` Divergências: ${ctx.parsed.y}`
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { font: { size: 10 }, stepSize: 1 },
                grid: { color: 'rgba(255,255,255,0.05)' }
            },
            x: {
                ticks: {
                    font: { size: 10 },
                    // Oculta labels do eixo X (já mostrado nos rótulos HTML abaixo)
                    display: false
                }
            }
        }
    }
});
<?php endif; ?>

// ── Gráfico Devoluções ────────────────────────────────────────
new Chart(document.getElementById('chartDev').getContext('2d'), {
    type: 'bar',
    data: {
        labels,
        datasets: [
            {
                label: 'Devoluções (R$)',
                data: <?= $chart_dev ?>,
                backgroundColor: 'rgba(96,165,250,0.7)',
                borderColor: '#60a5fa',
                borderWidth: 1,
                borderRadius: 4,
            },
            {
                label: 'Meta máx. (R$ <?= number_format($dev_meta_val,0,',','.') ?>)',
                data: <?= $chart_dev_meta ?>,
                type: 'line',
                borderColor: 'rgba(239,68,68,0.6)',
                borderWidth: 2,
                borderDash: [6,4],
                pointRadius: 0,
                fill: false,
            }
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: true, position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
            tooltip: {
                callbacks: {
                    label: ctx => ctx.datasetIndex === 0
                        ? ` ${ctx.dataset.label}: R$ ${ctx.parsed.y.toLocaleString('pt-BR',{minimumFractionDigits:2})}`
                        : ` ${ctx.dataset.label}`
                }
            }
        },
        scales: {
            y: { ticks: { callback: v => 'R$ ' + v.toLocaleString('pt-BR'), font: { size: 10 } } },
            x: { ticks: { font: { size: 10 }, maxRotation: 45 } }
        }
    }
});

// ── Gráfico Status Doughnut ───────────────────────────────────
new Chart(document.getElementById('chartStatus').getContext('2d'), {
    type: 'doughnut',
    data: {
        labels: <?= $doughnut_labels ?>,
        datasets: [{
            data: <?= $doughnut_data ?>,
            backgroundColor: <?= $doughnut_colors ?>,
            borderWidth: 2,
            borderColor: '#1e293b',
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        cutout: '65%',
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: ctx => ` ${ctx.label}: ${ctx.parsed}` } }
        },
        onClick: (e, elements) => {
            if (!elements.length) return;
            const links = [
                'todos_pedidos.php?status=agendado_vendedor',
                'todos_pedidos.php?status=agendado_expedicao',
                'todos_pedidos.php?status=em_rota',
                'todos_pedidos.php?status=atrasado',
                'devolucoes.php',
                'pedidos_corte.php'
            ];
            const idx = elements[0].index;
            if (links[idx]) window.location.href = links[idx];
        }
    }
});

// ── Ticker ────────────────────────────────────────────────────
(function() {
    const inner = document.getElementById('tickerInner');
    if (!inner) return;
    inner.innerHTML = inner.innerHTML + inner.innerHTML;
    let pos = 0;
    const half = inner.scrollWidth / 2;
    function tick() {
        pos -= 0.5;
        if (Math.abs(pos) >= half) pos = 0;
        inner.style.transform = `translateX(${pos}px)`;
        requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
})();

// ── Timestamp ao vivo ─────────────────────────────────────────
setInterval(() => {
    document.getElementById('lastUpdate').textContent =
        new Date().toLocaleTimeString('pt-BR');
}, 1000);

// ── Auto-refresh ──────────────────────────────────────────────
const REFRESH_SEC = <?= $refresh_seg ?>;
let refreshTimer = setTimeout(() => location.reload(), REFRESH_SEC * 1000);
document.addEventListener('visibilitychange', () => {
    clearTimeout(refreshTimer);
    if (!document.hidden) refreshTimer = setTimeout(() => location.reload(), REFRESH_SEC * 1000);
});

<?php if ($modo_tv): ?>
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        window.location.href = '<?= "dashboard_geral.php?range=$range&ini=$di&fim=$df" ?>';
    }
});
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>