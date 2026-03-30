<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'gestor'])) { header('Location: index.php'); exit; }

$range = $_GET['range'] ?? 'mes';
switch ($range) {
    case '7d':  $di = date('Y-m-d', strtotime('-6 days')); $df = date('Y-m-d'); break;
    case '15d': $di = date('Y-m-d', strtotime('-14 days')); $df = date('Y-m-d'); break;
    case 'mes': $di = date('Y-m-01'); $df = date('Y-m-d'); break;
    default:    $di = $_GET['ini'] ?? date('Y-m-01'); $df = $_GET['fim'] ?? date('Y-m-d'); $range='custom';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $di)) $di = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) $df = date('Y-m-d');

$date_range = []; $d = new DateTime($di); $end = new DateTime($df);
while ($d <= $end) { $date_range[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
$labels_js = json_encode(array_map(fn($d) => date('d/m', strtotime($d)), $date_range));

// Totais por status e tipo
$tot = $pdo->query("
    SELECT COUNT(*) AS total,
           SUM(tipo='PJ') AS pj, SUM(tipo='PF') AS pf,
           SUM(status='aguardando_envio') AS ag_envio,
           SUM(status='aguardando_fabrica') AS ag_fab,
           SUM(status='chegou_fabrica') AS chegou,
           SUM(status IN('liberado_carregamento','agendado')) AS pronto,
           SUM(status='em_rota') AS em_rota,
           SUM(status='carregado') AS carregado,
           SUM(status='cancelado') AS cancelado
    FROM pedidos_corte WHERE arquivado=0
")->fetch();

// Evolução de cadastros diários
$evol = $pdo->prepare("
    SELECT DATE(created_at) AS dia, COUNT(*) AS total,
           SUM(tipo='PJ') AS pj, SUM(tipo='PF') AS pf,
           SUM(status='carregado') AS carregado
    FROM pedidos_corte WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY dia ORDER BY dia");
$evol->execute([$di,$df]); $evol = $evol->fetchAll();

// Tempo médio do ciclo (dias: criação → carregado)
$ciclo = $pdo->prepare("
    SELECT tipo,
           ROUND(AVG(DATEDIFF(carregado_em, created_at)),1) AS media_dias,
           MIN(DATEDIFF(carregado_em, created_at)) AS min_dias,
           MAX(DATEDIFF(carregado_em, created_at)) AS max_dias,
           COUNT(*) AS total
    FROM pedidos_corte
    WHERE status='carregado' AND carregado_em IS NOT NULL
      AND DATE(created_at) BETWEEN ? AND ?
    GROUP BY tipo");
$ciclo->execute([$di,$df]); $ciclo = $ciclo->fetchAll();

// Ciclo PJ: criação → chegada → entrega
$ciclo_pj_fab = $pdo->prepare("
    SELECT ROUND(AVG(DATEDIFF(data_chegada_fabrica, data_criacao_pedido)),1) AS media_fab,
           ROUND(AVG(DATEDIFF(carregado_em, data_chegada_fabrica)),1) AS media_loja
    FROM pedidos_corte WHERE tipo='PJ' AND status='carregado' AND carregado_em IS NOT NULL
      AND data_chegada_fabrica IS NOT NULL AND DATE(created_at) BETWEEN ? AND ?");
$ciclo_pj_fab->execute([$di,$df]); $ciclo_pj = $ciclo_pj_fab->fetch();

// Ciclo PF: criação → envio → retorno → entrega
$ciclo_pf_fab = $pdo->prepare("
    SELECT ROUND(AVG(DATEDIFF(data_envio_fabrica, data_criacao_pedido)),1) AS media_espera_envio,
           ROUND(AVG(DATEDIFF(data_retorno_fabrica, data_envio_fabrica)),1) AS media_fab,
           ROUND(AVG(DATEDIFF(carregado_em, data_retorno_fabrica)),1) AS media_loja
    FROM pedidos_corte WHERE tipo='PF' AND status='carregado' AND carregado_em IS NOT NULL
      AND data_envio_fabrica IS NOT NULL AND data_retorno_fabrica IS NOT NULL
      AND DATE(created_at) BETWEEN ? AND ?");
$ciclo_pf_fab->execute([$di,$df]); $ciclo_pf = $ciclo_pf_fab->fetch();

// Por vendedor
$por_vend = $pdo->prepare("
    SELECT u.nome, u.apelido,
           COUNT(*) AS total,
           SUM(pc.tipo='PJ') AS pj, SUM(pc.tipo='PF') AS pf,
           SUM(pc.status='carregado') AS carregado,
           ROUND(AVG(CASE WHEN pc.status='carregado' AND pc.carregado_em IS NOT NULL
                          THEN DATEDIFF(pc.carregado_em, pc.created_at) END),1) AS ciclo_medio
    FROM pedidos_corte pc JOIN usuarios u ON pc.vendedor_id=u.id
    WHERE DATE(pc.created_at) BETWEEN ? AND ?
    GROUP BY u.id ORDER BY total DESC LIMIT 10");
$por_vend->execute([$di,$df]); $por_vend = $por_vend->fetchAll();

$by_dia     = array_column($evol, null, 'dia');
$data_total = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['total'] : 0, $date_range));
$data_pj    = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['pj'] : 0, $date_range));
$data_pf    = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['pf'] : 0, $date_range));
$data_ent   = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['carregado'] : 0, $date_range));
$ciclo_by_tipo = array_column($ciclo, null, 'tipo');
$vend_labels = json_encode(array_map(fn($v) => $v['apelido'] ?: mb_substr($v['nome'],0,12), $por_vend));
$vend_total  = json_encode(array_map(fn($v) => (int)$v['total'], $por_vend));
$vend_carr   = json_encode(array_map(fn($v) => (int)$v['carregado'], $por_vend));

include 'includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="/pedidos_corte.php" class="text-gray-500 hover:text-gray-300 text-sm"><i class="fas fa-arrow-left mr-1"></i>Pedidos de Corte</a>
        <span class="text-gray-700">/</span>
        <h1 class="text-xl font-black text-yellow-400 flex items-center gap-2"><i class="fas fa-chart-bar"></i> Dashboard Cortes</h1>
    </div>
    <div class="flex flex-wrap gap-2 items-center">
        <?php foreach (['7d'=>'7 dias','15d'=>'15 dias','mes'=>'Mês'] as $r=>$rl): ?>
        <a href="?range=<?= $r ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium transition <?= $range===$r ? 'bg-[var(--primary)] text-black' : 'bg-gray-800 hover:bg-gray-700 text-gray-400' ?>"><?= $rl ?></a>
        <?php endforeach; ?>
        <form method="GET" class="flex gap-1.5">
            <input type="hidden" name="range" value="custom">
            <input type="date" name="ini" value="<?= $di ?>" class="glass-card rounded-lg px-2 py-1.5 text-xs focus:border-[var(--primary)] focus:outline-none">
            <input type="date" name="fim" value="<?= $df ?>" class="glass-card rounded-lg px-2 py-1.5 text-xs focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-3 py-1.5 rounded-lg text-xs font-bold"><i class="fas fa-filter"></i></button>
        </form>
    </div>
</div>

<!-- KPIs -->
<div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-5 gap-3 mb-5">
<?php foreach ([
    ['Total Ativos', $tot['total'],    'text-yellow-400','fa-scissors'],
    ['PJ',           $tot['pj'],       'text-sky-400',   'fa-building'],
    ['PF',           $tot['pf'],       'text-purple-400','fa-person'],
    ['Ag. Ação',     $tot['chegou'],   'text-orange-400','fa-triangle-exclamation'],
    ['Entregues',    $tot['carregado'],'text-emerald-400','fa-circle-check'],
] as [$lbl,$val,$cor,$ico]): ?>
<div class="glass-card rounded-2xl p-4 text-center">
    <i class="fas <?= $ico ?> text-2xl <?= $cor ?> mb-2 block"></i>
    <p class="text-2xl font-black <?= $cor ?>"><?= $val ?></p>
    <p class="text-xs text-gray-500 mt-0.5"><?= $lbl ?></p>
</div>
<?php endforeach; ?>
</div>

<!-- Tempo médio do ciclo -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5">
    <?php foreach ([['PJ','sky'], ['PF','purple']] as [$tipo, $color]):
        $cd = $ciclo_by_tipo[$tipo] ?? null;
        $extra = $tipo === 'PJ' ? $ciclo_pj : $ciclo_pf;
    ?>
    <div class="bg-gray-800 border border-<?= $color ?>-700/50 rounded-2xl p-5">
        <h3 class="font-bold text-<?= $color ?>-400 mb-3">
            <?= $tipo === 'PJ' ? '🏢' : '👤' ?> Ciclo Médio — <?= $tipo ?>
        </h3>
        <?php if ($cd): ?>
        <div class="text-center mb-3">
            <p class="text-4xl font-black text-<?= $color ?>-400"><?= $cd['media_dias'] ?></p>
            <p class="text-xs text-gray-500">dias médios (<?= $cd['total'] ?> pedidos)</p>
            <p class="text-xs text-gray-600 mt-1">Mín: <?= $cd['min_dias'] ?>d · Máx: <?= $cd['max_dias'] ?>d</p>
        </div>
        <?php if ($extra): ?>
        <div class="grid grid-cols-<?= $tipo==='PF'?'3':'2' ?> gap-2 text-center">
            <?php if ($tipo==='PJ'): ?>
            <div class="bg-gray-900 rounded-lg p-2">
                <p class="text-xs text-gray-500">Fáb. → Loja</p>
                <p class="font-bold text-sky-400 text-sm"><?= $extra['media_fab'] ?? '—' ?>d</p>
            </div>
            <div class="bg-gray-900 rounded-lg p-2">
                <p class="text-xs text-gray-500">Loja → Entrega</p>
                <p class="font-bold text-sky-400 text-sm"><?= $extra['media_loja'] ?? '—' ?>d</p>
            </div>
            <?php else: ?>
            <div class="bg-gray-900 rounded-lg p-2">
                <p class="text-xs text-gray-500">Criação → Envio</p>
                <p class="font-bold text-purple-400 text-sm"><?= $extra['media_espera_envio'] ?? '—' ?>d</p>
            </div>
            <div class="bg-gray-900 rounded-lg p-2">
                <p class="text-xs text-gray-500">Na Fábrica</p>
                <p class="font-bold text-purple-400 text-sm"><?= $extra['media_fab'] ?? '—' ?>d</p>
            </div>
            <div class="bg-gray-900 rounded-lg p-2">
                <p class="text-xs text-gray-500">Retorno → Entrega</p>
                <p class="font-bold text-purple-400 text-sm"><?= $extra['media_loja'] ?? '—' ?>d</p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <p class="text-gray-600 text-center py-6">Sem pedidos concluídos no período.</p>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- Gráficos -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-calendar-days text-yellow-400"></i> Evolução de Cadastros</h2>
        <div style="position:relative;height:240px"><canvas id="chartEvol"></canvas></div>
    </div>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-users text-yellow-400"></i> Por Vendedor</h2>
        <div style="position:relative;height:240px"><canvas id="chartVend"></canvas></div>
    </div>
</div>

<!-- Tabela vendedores -->
<div class="glass-card rounded-2xl overflow-hidden">
    <table class="w-full text-sm">
        <thead><tr class="text-xs text-gray-500 uppercase border-b border-gray-700">
            <th class="px-4 py-3 text-left">Vendedor</th>
            <th class="px-4 py-3 text-center">Total</th>
            <th class="px-4 py-3 text-center">PJ</th>
            <th class="px-4 py-3 text-center">PF</th>
            <th class="px-4 py-3 text-center">Entregues</th>
            <th class="px-4 py-3 text-center">Ciclo Médio</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-700/50">
        <?php foreach ($por_vend as $v): ?>
        <tr class="hover:bg-gray-700/30">
            <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></td>
            <td class="px-4 py-3 text-center font-bold text-yellow-400"><?= $v['total'] ?></td>
            <td class="px-4 py-3 text-center text-sky-400"><?= $v['pj'] ?></td>
            <td class="px-4 py-3 text-center text-purple-400"><?= $v['pf'] ?></td>
            <td class="px-4 py-3 text-center text-emerald-400"><?= $v['carregado'] ?></td>
            <td class="px-4 py-3 text-center text-gray-400">
                <?= $v['ciclo_medio'] ? $v['ciclo_medio'].'d' : '—' ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
Chart.defaults.color='#94a3b8'; Chart.defaults.borderColor='rgba(255,255,255,0.06)'; Chart.defaults.font.family="'Segoe UI',Arial,sans-serif";
const labels = <?= $labels_js ?>;
new Chart(document.getElementById('chartEvol').getContext('2d'),{
    type:'bar',data:{labels,datasets:[
        {label:'PJ',data:<?= $data_pj ?>,backgroundColor:'rgba(56,189,248,0.6)',borderColor:'#38bdf8',borderWidth:1,borderRadius:3,stack:'s'},
        {label:'PF',data:<?= $data_pf ?>,backgroundColor:'rgba(167,139,250,0.6)',borderColor:'#a78bfa',borderWidth:1,borderRadius:3,stack:'s'},
        {label:'Entregues',data:<?= $data_ent ?>,type:'line',borderColor:'#34d399',borderWidth:2,pointRadius:3,tension:0.3,fill:false},
    ]},options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{stacked:false,ticks:{font:{size:10}}},x:{ticks:{font:{size:10},maxRotation:45}}}}
});
new Chart(document.getElementById('chartVend').getContext('2d'),{
    type:'bar',data:{labels:<?= $vend_labels ?>,datasets:[
        {label:'Total',data:<?= $vend_total ?>,backgroundColor:'rgba(234,179,8,0.6)',borderColor:'#eab308',borderWidth:1,borderRadius:3},
        {label:'Entregues',data:<?= $vend_carr ?>,backgroundColor:'rgba(52,211,153,0.6)',borderColor:'#34d399',borderWidth:1,borderRadius:3},
    ]},options:{responsive:true,maintainAspectRatio:false,
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10},maxRotation:30}}}}
});
</script>
<?php include 'includes/footer.php'; ?>
