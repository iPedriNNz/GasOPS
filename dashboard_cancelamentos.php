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

// Totais
$tot = $pdo->prepare("
    SELECT COUNT(*) AS total,
           SUM(status='aguardando_liberacao') AS aguardando,
           SUM(status='aprovado') AS aprovado,
           SUM(status='cancelado') AS cancelado,
           SUM(status='rejeitado') AS rejeitado,
           COALESCE(SUM(CASE WHEN status='cancelado' THEN valor_pedido END),0) AS valor_total
    FROM cancelamentos WHERE is_devolucao=0 AND DATE(data_cadastro) BETWEEN ? AND ?");
$tot->execute([$di,$df]); $tot = $tot->fetch();

// Evolução diária
$evol = $pdo->prepare("
    SELECT DATE(data_cadastro) AS dia, COUNT(*) AS total,
           SUM(status='cancelado') AS cancelados,
           SUM(status='rejeitado') AS rejeitados
    FROM cancelamentos WHERE is_devolucao=0 AND DATE(data_cadastro) BETWEEN ? AND ?
    GROUP BY dia ORDER BY dia");
$evol->execute([$di,$df]); $evol = $evol->fetchAll();

// Tempo médio aprovação (em minutos)
$tempo = $pdo->prepare("
    SELECT ROUND(AVG(TIMESTAMPDIFF(MINUTE,data_cadastro,liberado_em)),0) AS media_min
    FROM cancelamentos WHERE is_devolucao=0 AND liberado_em IS NOT NULL
      AND DATE(data_cadastro) BETWEEN ? AND ?");
$tempo->execute([$di,$df]); $tempo_med = (int)$tempo->fetchColumn();

// Top motivos
$top_mot = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(c.motivo_outro),''),m.nome,'Não informado') AS motivo, COUNT(*) AS total
    FROM cancelamentos c LEFT JOIN motivos_cancelamento m ON c.motivo_id=m.id
    WHERE c.is_devolucao=0 AND DATE(c.data_cadastro) BETWEEN ? AND ?
    GROUP BY motivo ORDER BY total DESC LIMIT 5");
$top_mot->execute([$di,$df]); $top_mot = $top_mot->fetchAll();

// Por vendedor
$por_vend = $pdo->prepare("
    SELECT u.nome, u.apelido, COUNT(*) AS total,
           SUM(c.status='cancelado') AS cancelados,
           SUM(c.status='rejeitado') AS rejeitados,
           COALESCE(SUM(CASE WHEN c.status='cancelado' THEN c.valor_pedido END),0) AS valor
    FROM cancelamentos c JOIN usuarios u ON c.vendedor_id=u.id
    WHERE c.is_devolucao=0 AND DATE(c.data_cadastro) BETWEEN ? AND ?
    GROUP BY u.id ORDER BY total DESC LIMIT 10");
$por_vend->execute([$di,$df]); $por_vend = $por_vend->fetchAll();

// Meta cancelamentos por vendedor
$meta_canc = (int)($pdo->query("SELECT valor FROM configuracoes WHERE chave='meta_cancelamentos_mes'")->fetchColumn() ?: 0);

$by_dia = array_column($evol, null, 'dia');
$data_total    = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['total'] : 0, $date_range));
$data_canc     = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['cancelados'] : 0, $date_range));
$data_rej      = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['rejeitados'] : 0, $date_range));
$mot_labels    = json_encode(array_map(fn($m) => mb_substr($m['motivo'],0,30), $top_mot));
$mot_data      = json_encode(array_column($top_mot,'total'));
$vend_labels   = json_encode(array_map(fn($v) => $v['apelido'] ?: mb_substr($v['nome'],0,12), $por_vend));
$vend_data     = json_encode(array_map(fn($v) => (int)$v['total'], $por_vend));
$meta_line     = $meta_canc > 0 ? json_encode(array_fill(0, count($por_vend), $meta_canc)) : 'null';

include 'includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="/cancelamentos.php" class="text-gray-500 hover:text-gray-300 text-sm"><i class="fas fa-arrow-left mr-1"></i>Cancelamentos</a>
        <span class="text-gray-700">/</span>
        <h1 class="text-xl font-black text-rose-400 flex items-center gap-2"><i class="fas fa-chart-bar"></i> Dashboard Cancelamentos</h1>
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
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">
<?php foreach ([
    ['Total Solicitados', $tot['total'],     'text-rose-400',   'fa-ban'],
    ['Aguardando',        $tot['aguardando'],'text-yellow-400', 'fa-clock'],
    ['Aprovados',         $tot['aprovado'],  'text-blue-400',   'fa-thumbs-up'],
    ['Cancelados',        $tot['cancelado'], 'text-rose-400',   'fa-check'],
    ['Rejeitados',        $tot['rejeitado'], 'text-gray-400',   'fa-xmark'],
    ['Valor Cancelado',   'R$ '.number_format($tot['valor_total'],0,',','.'), 'text-orange-400','fa-dollar-sign'],
] as [$lbl,$val,$cor,$ico]): ?>
<div class="glass-card rounded-2xl p-4 text-center">
    <i class="fas <?= $ico ?> text-2xl <?= $cor ?> mb-2 block"></i>
    <p class="text-xl font-black <?= $cor ?>"><?= $val ?></p>
    <p class="text-xs text-gray-500 mt-0.5"><?= $lbl ?></p>
</div>
<?php endforeach; ?>
</div>

<!-- Tempo médio de aprovação -->
<?php if ($tempo_med > 0): ?>
<div class="glass-card rounded-2xl p-4 mb-5 flex items-center gap-4">
    <div class="w-12 h-12 rounded-full bg-blue-900/40 border border-blue-700 flex items-center justify-center flex-shrink-0">
        <i class="fas fa-stopwatch text-blue-400 text-lg"></i>
    </div>
    <div>
        <p class="font-bold text-gray-200">Tempo médio de aprovação</p>
        <p class="text-2xl font-black text-blue-400"><?= $tempo_med ?> minutos</p>
    </div>
    <?php if ($meta_canc > 0): ?>
    <div class="ml-auto text-right">
        <p class="text-xs text-gray-500">Meta cancelamentos/vendedor/mês</p>
        <p class="text-2xl font-black text-yellow-400"><?= $meta_canc ?></p>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-calendar-days text-rose-400"></i> Evolução Diária</h2>
        <div style="position:relative;height:240px"><canvas id="chartEvol"></canvas></div>
    </div>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-ranking-star text-rose-400"></i> Top Motivos</h2>
        <div style="position:relative;height:240px"><canvas id="chartMot"></canvas></div>
    </div>
</div>

<!-- Por vendedor -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-users text-rose-400"></i> Por Vendedor</h2>
    <div style="position:relative;height:220px"><canvas id="chartVend"></canvas></div>
</div>

<!-- Tabela por vendedor -->
<div class="glass-card rounded-2xl overflow-hidden">
    <table class="w-full text-sm">
        <thead><tr class="text-xs text-gray-500 uppercase border-b border-gray-700">
            <th class="px-4 py-3 text-left">Vendedor</th>
            <th class="px-4 py-3 text-center">Solicitados</th>
            <th class="px-4 py-3 text-center">Cancelados</th>
            <th class="px-4 py-3 text-center">Rejeitados</th>
            <th class="px-4 py-3 text-right">Valor Cancelado</th>
            <?php if ($meta_canc): ?><th class="px-4 py-3 text-center">vs. Meta</th><?php endif; ?>
        </tr></thead>
        <tbody class="divide-y divide-gray-700/50">
        <?php foreach ($por_vend as $v): $acima = $meta_canc > 0 && $v['total'] >= $meta_canc; ?>
        <tr class="hover:bg-gray-700/30 <?= $acima ? 'bg-red-950/20' : '' ?>">
            <td class="px-4 py-3 font-semibold flex items-center gap-2">
                <?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?>
                <?php if ($acima): ?><span class="text-[10px] bg-red-900/50 text-red-400 px-1.5 py-0.5 rounded-full">⚠ Meta</span><?php endif; ?>
            </td>
            <td class="px-4 py-3 text-center font-bold text-rose-400"><?= $v['total'] ?></td>
            <td class="px-4 py-3 text-center"><?= $v['cancelados'] ?></td>
            <td class="px-4 py-3 text-center text-gray-500"><?= $v['rejeitados'] ?></td>
            <td class="px-4 py-3 text-right text-orange-400">R$ <?= number_format($v['valor'],2,',','.') ?></td>
            <?php if ($meta_canc): ?>
            <td class="px-4 py-3 text-center">
                <span class="<?= $acima ? 'text-red-400 font-bold' : 'text-green-400' ?> text-xs">
                    <?= $v['total'] ?>/<?= $meta_canc ?>
                </span>
            </td>
            <?php endif; ?>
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
        {label:'Solicitados',data:<?= $data_total ?>,backgroundColor:'rgba(239,68,68,0.5)',borderColor:'#ef4444',borderWidth:1,borderRadius:3},
        {label:'Cancelados', data:<?= $data_canc  ?>,backgroundColor:'rgba(249,115,22,0.5)',borderColor:'#f97316',borderWidth:1,borderRadius:3},
        {label:'Rejeitados', data:<?= $data_rej   ?>,type:'line',borderColor:'#94a3b8',borderWidth:2,pointRadius:3,fill:false},
    ]},options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10},maxRotation:45}}}}
});
new Chart(document.getElementById('chartMot').getContext('2d'),{
    type:'bar',data:{labels:<?= $mot_labels ?>,datasets:[
        {label:'Ocorrências',data:<?= $mot_data ?>,
         backgroundColor:['rgba(234,179,8,0.7)','rgba(148,163,184,0.7)','rgba(180,83,9,0.7)','rgba(99,102,241,0.6)','rgba(100,116,139,0.5)'],
         borderWidth:0,borderRadius:4}
    ]},options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',
        plugins:{legend:{display:false}},
        scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10}}}}}
});
const metaLine = <?= $meta_line ?? 'null' ?>;
const vDatasets = [
    {label:'Solicitados',data:<?= $vend_data ?>,backgroundColor:'rgba(239,68,68,0.6)',borderColor:'#ef4444',borderWidth:1,borderRadius:3}
];
if (metaLine) vDatasets.push({label:'Meta',data:metaLine,type:'line',borderColor:'rgba(234,179,8,0.8)',borderWidth:2,borderDash:[6,4],pointRadius:0,fill:false});
new Chart(document.getElementById('chartVend').getContext('2d'),{
    type:'bar',data:{labels:<?= $vend_labels ?>,datasets:vDatasets},
    options:{responsive:true,maintainAspectRatio:false,
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10},maxRotation:30}}}}
});
</script>
<?php include 'includes/footer.php'; ?>
