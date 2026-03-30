<?php
/**
 * dashboard_agendamentos.php — Dashboard Agendamentos
 * Acesso restrito: somente admin
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'gestor'])) {
    header('Location: index.php'); exit;
}

$range = $_GET['range'] ?? 'mes';
switch ($range) {
    case '7d':  $di = date('Y-m-d', strtotime('-6 days')); $df = date('Y-m-d'); break;
    case '15d': $di = date('Y-m-d', strtotime('-14 days')); $df = date('Y-m-d'); break;
    case 'mes': $di = date('Y-m-01'); $df = date('Y-m-d'); break;
    default:    $di = $_GET['ini'] ?? date('Y-m-01'); $df = $_GET['fim'] ?? date('Y-m-d'); $range='custom';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $di)) $di = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) $df = date('Y-m-d');

// Range de datas para eixo X
$date_range = []; $d = new DateTime($di); $end = new DateTime($df);
while ($d <= $end) { $date_range[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
$labels_js = json_encode(array_map(fn($d) => date('d/m', strtotime($d)), $date_range));

// Evolução diária
$evol = $pdo->prepare("
    SELECT DATE(data_cadastro) AS dia,
           COUNT(*) AS total,
           SUM(status='entregue') AS entregues,
           SUM(data_fechamento < CURDATE() AND status NOT IN('entregue','em_rota')) AS atrasados
    FROM pedidos
    WHERE DATE(data_cadastro) BETWEEN ? AND ? AND arquivado=0
    GROUP BY dia ORDER BY dia");
$evol->execute([$di,$df]); $evol = $evol->fetchAll();

// Totais gerais
$tot = $pdo->prepare("
    SELECT COUNT(*) AS total,
           SUM(status='entregue') AS entregues,
           SUM(status='em_rota') AS em_rota,
           SUM(status='agendado_expedicao') AS ag_exped,
           SUM(status='agendado_vendedor') AS ag_vend,
           SUM(data_fechamento < CURDATE() AND status NOT IN('entregue','em_rota')) AS atrasados
    FROM pedidos WHERE DATE(data_cadastro) BETWEEN ? AND ? AND arquivado=0");
$tot->execute([$di,$df]); $tot = $tot->fetch();

// Por vendedor
$por_vend = $pdo->prepare("
    SELECT u.nome, u.apelido,
           COUNT(*) AS total,
           SUM(p.status='entregue') AS entregues,
           SUM(p.data_fechamento < CURDATE() AND p.status NOT IN('entregue','em_rota')) AS atrasados
    FROM pedidos p JOIN usuarios u ON p.vendedor_id=u.id
    WHERE DATE(p.data_cadastro) BETWEEN ? AND ? AND p.arquivado=0
    GROUP BY u.id ORDER BY total DESC LIMIT 10");
$por_vend->execute([$di,$df]); $por_vend = $por_vend->fetchAll();

// Chart data
$by_dia = array_column($evol, null, 'dia');
$data_total    = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['total'] : 0, $date_range));
$data_entregue = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['entregues'] : 0, $date_range));
$data_atrasado = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['atrasados'] : 0, $date_range));
$vend_labels   = json_encode(array_map(fn($v) => $v['apelido'] ?: mb_substr($v['nome'],0,12), $por_vend));
$vend_total    = json_encode(array_map(fn($v) => (int)$v['total'], $por_vend));
$vend_entregue = json_encode(array_map(fn($v) => (int)$v['entregues'], $por_vend));
$vend_atrasado = json_encode(array_map(fn($v) => (int)$v['atrasados'], $por_vend));

include 'includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<!-- Cabeçalho -->
<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="/todos_pedidos.php" class="text-gray-500 hover:text-gray-300 text-sm"><i class="fas fa-arrow-left mr-1"></i>Agendamentos</a>
        <span class="text-gray-700">/</span>
        <h1 class="text-xl font-black text-orange-400 flex items-center gap-2">
            <i class="fas fa-chart-bar"></i> Dashboard Agendamentos
        </h1>
    </div>
    <div class="flex flex-wrap gap-2 items-center">
        <?php foreach (['7d'=>'7 dias','15d'=>'15 dias','mes'=>'Mês'] as $r=>$rl): ?>
        <a href="?range=<?= $r ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium transition <?= $range===$r ? 'bg-[var(--primary)] text-black' : 'bg-gray-800 hover:bg-gray-700 text-gray-400' ?>"><?= $rl ?></a>
        <?php endforeach; ?>
        <form method="GET" class="flex gap-1.5 items-center">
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
    ['Total',        $tot['total'],     'text-orange-400','fa-boxes-stacked'],
    ['Entregues',    $tot['entregues'], 'text-green-400', 'fa-circle-check'],
    ['Em Rota',      $tot['em_rota'],   'text-purple-400','fa-truck'],
    ['Ag. Vendedor', $tot['ag_vend'],   'text-yellow-400','fa-file-pen'],
    ['Ag. Expedição',$tot['ag_exped'],  'text-blue-400',  'fa-box'],
    ['Atrasados',    $tot['atrasados'], 'text-red-400',   'fa-clock'],
] as [$lbl,$val,$cor,$ico]): ?>
<div class="glass-card rounded-2xl p-4 text-center">
    <i class="fas <?= $ico ?> text-2xl <?= $cor ?> mb-2 block"></i>
    <p class="text-2xl font-black <?= $cor ?>"><?= $val ?></p>
    <p class="text-xs text-gray-500 mt-0.5"><?= $lbl ?></p>
</div>
<?php endforeach; ?>
</div>

<!-- Gráficos -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-calendar-days text-orange-400"></i> Evolução Diária</h2>
        <div style="position:relative;height:260px"><canvas id="chartEvol"></canvas></div>
    </div>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-users text-orange-400"></i> Por Vendedor</h2>
        <div style="position:relative;height:260px"><canvas id="chartVend"></canvas></div>
    </div>
</div>

<!-- Tabela vendedores -->
<div class="glass-card rounded-2xl overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-700">
        <h2 class="font-bold text-gray-200">Detalhamento por Vendedor</h2>
    </div>
    <table class="w-full text-sm">
        <thead><tr class="text-xs text-gray-500 uppercase border-b border-gray-700">
            <th class="px-4 py-3 text-left">Vendedor</th>
            <th class="px-4 py-3 text-center">Total</th>
            <th class="px-4 py-3 text-center">Entregues</th>
            <th class="px-4 py-3 text-center">Atrasados</th>
            <th class="px-4 py-3 text-center">Taxa Entrega</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-700/50">
        <?php foreach ($por_vend as $v):
            $taxa = $v['total'] > 0 ? round($v['entregues']/$v['total']*100) : 0; ?>
        <tr class="hover:bg-gray-700/30">
            <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></td>
            <td class="px-4 py-3 text-center font-bold text-orange-400"><?= $v['total'] ?></td>
            <td class="px-4 py-3 text-center text-green-400"><?= $v['entregues'] ?></td>
            <td class="px-4 py-3 text-center <?= $v['atrasados']>0?'text-red-400':'text-gray-600' ?>"><?= $v['atrasados'] ?></td>
            <td class="px-4 py-3 text-center">
                <div class="flex items-center gap-2">
                    <div class="flex-1 bg-gray-700 rounded-full h-2 overflow-hidden">
                        <div class="<?= $taxa>=80?'bg-green-500':($taxa>=60?'bg-yellow-500':'bg-red-500') ?> h-2 rounded-full" style="width:<?= $taxa ?>%"></div>
                    </div>
                    <span class="text-xs w-9 text-gray-400"><?= $taxa ?>%</span>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
Chart.defaults.color='#94a3b8'; Chart.defaults.borderColor='rgba(255,255,255,0.06)';
Chart.defaults.font.family="'Segoe UI',Arial,sans-serif";
const labels = <?= $labels_js ?>;

new Chart(document.getElementById('chartEvol').getContext('2d'),{
    type:'bar', data:{ labels, datasets:[
        {label:'Cadastrados', data:<?= $data_total ?>, backgroundColor:'rgba(249,115,22,0.6)', borderColor:'#f97316', borderWidth:1, borderRadius:3},
        {label:'Entregues', data:<?= $data_entregue ?>, type:'line', borderColor:'#16a34a', borderWidth:2, pointRadius:3, tension:0.3, fill:false},
        {label:'Atrasados', data:<?= $data_atrasado ?>, type:'line', borderColor:'#ef4444', borderWidth:2, pointRadius:3, tension:0.3, fill:false},
    ]},
    options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10},maxRotation:45}}}}
});
new Chart(document.getElementById('chartVend').getContext('2d'),{
    type:'bar', data:{labels:<?= $vend_labels ?>, datasets:[
        {label:'Total', data:<?= $vend_total ?>, backgroundColor:'rgba(249,115,22,0.6)', borderColor:'#f97316', borderWidth:1, borderRadius:3},
        {label:'Entregues', data:<?= $vend_entregue ?>, backgroundColor:'rgba(22,163,74,0.6)', borderColor:'#16a34a', borderWidth:1, borderRadius:3},
        {label:'Atrasados', data:<?= $vend_atrasado ?>, backgroundColor:'rgba(239,68,68,0.5)', borderColor:'#ef4444', borderWidth:1, borderRadius:3},
    ]},
    options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10}}}}}
});
</script>
<?php include 'includes/footer.php'; ?>
