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

// Meta devoluções
$meta_dev = null;
try {
    $s = $pdo->prepare("SELECT * FROM metas WHERE tipo='devolucoes' AND escopo='geral' AND ativo=1 LIMIT 1");
    $s->execute(); $meta_dev = $s->fetch() ?: null;
} catch (Exception $e) {}
$dev_meta_val    = (float)($meta_dev['valor']         ?? 5000);
$dev_alerta_val  = (float)($meta_dev['valor_alerta']  ?? 3000);
$dev_critico_val = (float)($meta_dev['valor_critico'] ?? 1000);

// Totais
$tot = $pdo->prepare("
    SELECT COUNT(*) AS total,
           SUM(tipo='devolucao_total') AS totais,
           SUM(tipo='devolucao_parcial') AS parciais,
           SUM(status='devolvido') AS finalizadas,
           SUM(status='aguardando_liberacao') AS aguardando,
           SUM(status='rejeitado') AS rejeitadas,
           COALESCE(SUM(CASE WHEN status='devolvido' THEN valor_pedido END),0) AS valor_total
    FROM cancelamentos WHERE is_devolucao=1 AND DATE(data_cadastro) BETWEEN ? AND ?");
$tot->execute([$di,$df]); $tot = $tot->fetch();
$valor_total = (float)$tot['valor_total'];

// Cor semáforo
// Lógica correta:
// abaixo de alerta = verde, entre alerta e meta = amarelo, acima de meta = vermelho, acima de critico = vermelho piscando
$dev_cor = 'emerald';
if ($valor_total > $dev_critico_val)    $dev_cor = 'red_blink';
elseif ($valor_total > $dev_meta_val)   $dev_cor = 'red';
elseif ($valor_total > $dev_alerta_val) $dev_cor = 'yellow';

// Evolução diária em R$
$evol = $pdo->prepare("
    SELECT DATE(data_cadastro) AS dia,
           COUNT(*) AS qtd,
           COALESCE(SUM(CASE WHEN status='devolvido' THEN valor_pedido END),0) AS valor
    FROM cancelamentos WHERE is_devolucao=1 AND DATE(data_cadastro) BETWEEN ? AND ?
    GROUP BY dia ORDER BY dia");
$evol->execute([$di,$df]); $evol = $evol->fetchAll();

// Top motivos
$top_mot = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(motivo_outro),''),'Não informado') AS motivo, COUNT(*) AS total
    FROM cancelamentos WHERE is_devolucao=1 AND DATE(data_cadastro) BETWEEN ? AND ?
    GROUP BY motivo ORDER BY total DESC LIMIT 5");
$top_mot->execute([$di,$df]); $top_mot = $top_mot->fetchAll();

// Por vendedor
$por_vend = $pdo->prepare("
    SELECT u.nome, u.apelido, COUNT(*) AS total,
           COALESCE(SUM(CASE WHEN c.status='devolvido' THEN c.valor_pedido END),0) AS valor
    FROM cancelamentos c JOIN usuarios u ON c.vendedor_id=u.id
    WHERE c.is_devolucao=1 AND DATE(c.data_cadastro) BETWEEN ? AND ?
    GROUP BY u.id ORDER BY valor DESC LIMIT 10");
$por_vend->execute([$di,$df]); $por_vend = $por_vend->fetchAll();

// Metas individuais
$metas_ind = [];
try {
    $s = $pdo->query("SELECT m.*, u.nome AS vnome, u.apelido AS vapelido FROM metas m JOIN usuarios u ON m.vendedor_id=u.id WHERE m.tipo='devolucoes' AND m.escopo='vendedor' AND m.ativo=1");
    $metas_ind = array_column($s->fetchAll(), null, 'vendedor_id');
} catch (Exception $e) {}

$by_dia    = array_column($evol, null, 'dia');
$data_val  = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? round((float)$by_dia[$d]['valor'],2) : 0, $date_range));
$data_qtd  = json_encode(array_map(fn($d) => isset($by_dia[$d]) ? (int)$by_dia[$d]['qtd'] : 0, $date_range));
$meta_line = json_encode(array_fill(0, count($date_range), $dev_meta_val));
$alerta_line = json_encode(array_fill(0, count($date_range), $dev_alerta_val));
$mot_labels = json_encode(array_map(fn($m) => mb_substr($m['motivo'],0,30), $top_mot));
$mot_data   = json_encode(array_column($top_mot,'total'));
$vend_labels = json_encode(array_map(fn($v) => $v['apelido'] ?: mb_substr($v['nome'],0,12), $por_vend));
$vend_vals  = json_encode(array_map(fn($v) => round((float)$v['valor'],2), $por_vend));

include 'includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="/devolucoes.php" class="text-gray-500 hover:text-gray-300 text-sm"><i class="fas fa-arrow-left mr-1"></i>Devoluções</a>
        <span class="text-gray-700">/</span>
        <h1 class="text-xl font-black text-blue-400 flex items-center gap-2"><i class="fas fa-chart-bar"></i> Dashboard Devoluções</h1>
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

<!-- KPIs + Semáforo Meta -->
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">
<?php foreach ([
    ['Total',       $tot['total'],     'text-blue-400',   'fa-rotate-left'],
    ['Totais',      $tot['totais'],    'text-sky-400',    'fa-arrow-up'],
    ['Parciais',    $tot['parciais'],  'text-indigo-400', 'fa-arrow-down'],
    ['Finalizadas', $tot['finalizadas'],'text-green-400', 'fa-circle-check'],
    ['Aguardando',  $tot['aguardando'],'text-yellow-400', 'fa-clock'],
    ['Rejeitadas',  $tot['rejeitadas'],'text-gray-400',   'fa-xmark'],
] as [$lbl,$val,$cor,$ico]): ?>
<div class="glass-card rounded-2xl p-4 text-center">
    <i class="fas <?= $ico ?> text-2xl <?= $cor ?> mb-2 block"></i>
    <p class="text-2xl font-black <?= $cor ?>"><?= $val ?></p>
    <p class="text-xs text-gray-500 mt-0.5"><?= $lbl ?></p>
</div>
<?php endforeach; ?>
</div>

<!-- Semáforo valor total vs meta -->
<div class="glass-card border-2 rounded-2xl p-5 mb-5 flex flex-wrap items-center gap-6
            <?= in_array($dev_cor,['red','red_blink']) ? 'border-red-700'.($dev_cor==='red_blink'?' blink-urgent':'') : ($dev_cor==='yellow' ? 'border-yellow-700' : 'border-emerald-700') ?>">
    <div>
        <p class="text-xs text-gray-500 mb-1">Total devolvido no período</p>
        <p class="text-4xl font-black <?= in_array($dev_cor,['red','red_blink']) ? 'text-red-400' : ($dev_cor==='yellow' ? 'text-yellow-400' : 'text-emerald-400') ?>">
            R$ <?= number_format($valor_total,2,',','.') ?>
        </p>
    </div>
    <div class="flex gap-6 flex-wrap">
        <div class="text-center">
            <p class="text-xs text-gray-500">Alerta (acima = amarelo)</p>
            <p class="font-black text-yellow-400">R$ <?= number_format($dev_alerta_val,0,',','.') ?></p>
        </div>
        <div class="text-center">
            <p class="text-xs text-gray-500">Meta (acima = vermelho)</p>
            <p class="font-black text-emerald-400">R$ <?= number_format($dev_meta_val,0,',','.') ?></p>
        </div>
        <div class="text-center">
            <p class="text-xs text-gray-500">Crítico (acima = piscando)</p>
            <p class="font-black text-red-400">R$ <?= number_format($dev_critico_val,0,',','.') ?></p>
        </div>
    </div>
    <div class="ml-auto">
        <span class="text-sm font-bold px-4 py-2 rounded-full
                     <?= in_array($dev_cor,['red','red_blink']) ? 'bg-red-900/50 text-red-400' : ($dev_cor==='yellow' ? 'bg-yellow-900/50 text-yellow-400' : 'bg-emerald-900/50 text-emerald-400') ?>">
            <?= $dev_cor === 'emerald' ? '✅ Abaixo do alerta' : ($dev_cor === 'yellow' ? '⚠️ Atenção — entre alerta e meta' : ($dev_cor === 'red_blink' ? '🚨 CRÍTICO — muito acima da meta' : '🔴 Acima da meta')) ?>
        </span>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-calendar-days text-blue-400"></i> Valor Devolvido por Dia (R$)</h2>
        <div style="position:relative;height:240px"><canvas id="chartEvol"></canvas></div>
    </div>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-ranking-star text-blue-400"></i> Top Motivos</h2>
        <div style="position:relative;height:240px"><canvas id="chartMot"></canvas></div>
    </div>
</div>

<!-- Por vendedor -->
<div class="glass-card rounded-2xl overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-700"><h2 class="font-bold text-gray-200">Por Vendedor</h2></div>
    <table class="w-full text-sm">
        <thead><tr class="text-xs text-gray-500 uppercase border-b border-gray-700">
            <th class="px-4 py-3 text-left">Vendedor</th>
            <th class="px-4 py-3 text-center">Devoluções</th>
            <th class="px-4 py-3 text-right">Valor</th>
            <?php if (!empty($metas_ind)): ?><th class="px-4 py-3 text-center">Meta Indiv.</th><?php endif; ?>
            <th class="px-4 py-3 text-center">vs. Meta Geral</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-700/50">
        <?php foreach ($por_vend as $v):
            $pct_meta = $dev_meta_val > 0 ? round($v['valor']/$dev_meta_val*100) : 0;
            $meta_ind = $metas_ind[$v['id'] ?? ''] ?? null;
        ?>
        <tr class="hover:bg-gray-700/30">
            <td class="px-4 py-3 font-semibold"><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></td>
            <td class="px-4 py-3 text-center text-blue-400"><?= $v['total'] ?></td>
            <td class="px-4 py-3 text-right <?= $v['valor']>$dev_meta_val?'text-red-400':($v['valor']>$dev_alerta_val?'text-yellow-400':'text-green-400') ?>">
                R$ <?= number_format($v['valor'],2,',','.') ?>
            </td>
            <?php if (!empty($metas_ind)): ?>
            <td class="px-4 py-3 text-center text-xs">
                <?php if ($meta_ind): ?>
                <span class="<?= $v['valor']>$meta_ind['valor']?'text-red-400':'text-gray-400' ?>">
                    R$ <?= number_format($meta_ind['valor'],0,',','.') ?>
                </span>
                <?php else: ?><span class="text-gray-600">—</span><?php endif; ?>
            </td>
            <?php endif; ?>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <div class="flex-1 bg-gray-700 rounded-full h-2 overflow-hidden">
                        <div class="<?= $pct_meta<=100?'bg-blue-500':($pct_meta<=120?'bg-yellow-500':'bg-red-500') ?> h-2 rounded-full"
                             style="width:<?= min(100,$pct_meta) ?>%"></div>
                    </div>
                    <span class="text-xs w-10 text-gray-400"><?= $pct_meta ?>%</span>
                </div>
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
        {label:'Valor Devolvido (R$)',data:<?= $data_val ?>,backgroundColor:'rgba(96,165,250,0.6)',borderColor:'#60a5fa',borderWidth:1,borderRadius:3},
        {label:'Meta máx. (R$ <?= number_format($dev_meta_val,0,',','.') ?>)',data:<?= $meta_line ?>,type:'line',borderColor:'rgba(239,68,68,0.7)',borderWidth:2,borderDash:[6,4],pointRadius:0,fill:false},
        {label:'Alerta (R$ <?= number_format($dev_alerta_val,0,',','.') ?>)',data:<?= $alerta_line ?>,type:'line',borderColor:'rgba(234,179,8,0.5)',borderWidth:1.5,borderDash:[3,3],pointRadius:0,fill:false},
    ]},options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
        plugins:{legend:{position:'top',labels:{boxWidth:12,font:{size:10}}}},
        scales:{y:{ticks:{callback:v=>'R$ '+v.toLocaleString('pt-BR'),font:{size:10}}},x:{ticks:{font:{size:10},maxRotation:45}}}}
});
new Chart(document.getElementById('chartMot').getContext('2d'),{
    type:'bar',data:{labels:<?= $mot_labels ?>,datasets:[
        {label:'Ocorrências',data:<?= $mot_data ?>,
         backgroundColor:['rgba(234,179,8,0.7)','rgba(148,163,184,0.7)','rgba(180,83,9,0.7)','rgba(99,102,241,0.6)','rgba(100,116,139,0.5)'],
         borderWidth:0,borderRadius:4}
    ]},options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',
        plugins:{legend:{display:false}},scales:{y:{ticks:{font:{size:10}}},x:{ticks:{font:{size:10}}}}}
});
</script>
<?php include 'includes/footer.php'; ?>
