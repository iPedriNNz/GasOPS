<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','gestor'])) {
    header('Location: index.php'); exit;
}

$range = $_GET['range'] ?? 'mes';
switch ($range) {
    case '7d':  $di = date('Y-m-d', strtotime('-6 days'));  $df = date('Y-m-d'); break;
    case '15d': $di = date('Y-m-d', strtotime('-14 days')); $df = date('Y-m-d'); break;
    case 'mes': $di = date('Y-m-01'); $df = date('Y-m-d'); break;
    default:    $di = $_GET['ini'] ?? date('Y-m-01'); $df = $_GET['fim'] ?? date('Y-m-d'); $range='custom';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $di)) $di = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) $df = date('Y-m-d');

$date_range = [];
$d = new DateTime($di); $end = new DateTime($df);
while ($d <= $end) { $date_range[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
$labels_js = json_encode(array_map(fn($d) => date('d/m', strtotime($d)), $date_range));

function cfgOtif(PDO $pdo, string $k, $def) {
    $s=$pdo->prepare("SELECT valor FROM configuracoes WHERE chave=?"); $s->execute([$k]); $v=$s->fetchColumn(); return $v!==false?$v:$def;
}
$otif_meta   = (float)cfgOtif($pdo,'otif_meta_pct',95);
$otif_alerta = (float)cfgOtif($pdo,'otif_alerta_pct',85);
$otif_critico= (float)cfgOtif($pdo,'otif_critico_pct',70);

$geral = $pdo->prepare("SELECT ROUND((SUM(total_entregas)-SUM(total_divergencias))/NULLIF(SUM(total_entregas),0)*100,1) AS pct, SUM(total_entregas) AS entregas, SUM(total_divergencias) AS diverg, COUNT(*) AS mapas, COALESCE(SUM(valor_total),0) AS total_valor, COALESCE(SUM(valor_frete),0) AS total_frete FROM otif_mapas WHERE data_entrega BETWEEN ? AND ?");
$geral->execute([$di,$df]); $geral=$geral->fetch();
$otif_pct=(float)($geral['pct']??0);
$otif_cor=$otif_pct>=$otif_meta?'emerald':($otif_pct>=$otif_alerta?'yellow':'red');
$pct_frete_geral=$geral['total_valor']>0?round($geral['total_frete']/$geral['total_valor']*100,2):null;

$evol=$pdo->prepare("SELECT data_entrega AS dia, ROUND((SUM(total_entregas)-SUM(total_divergencias))/NULLIF(SUM(total_entregas),0)*100,1) AS pct, SUM(total_entregas) AS entregas, SUM(total_divergencias) AS diverg FROM otif_mapas WHERE data_entrega BETWEEN ? AND ? GROUP BY dia ORDER BY dia");
$evol->execute([$di,$df]); $evol=$evol->fetchAll();

$por_rota=$pdo->prepare("SELECT COALESCE(r.nome,'Sem rota') AS rota, ROUND((SUM(m.total_entregas)-SUM(m.total_divergencias))/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct, SUM(m.total_entregas) AS entregas, SUM(m.total_divergencias) AS diverg, COUNT(*) AS mapas FROM otif_mapas m LEFT JOIN rotas r ON m.rota_id=r.id WHERE m.data_entrega BETWEEN ? AND ? GROUP BY m.rota_id,r.nome ORDER BY pct ASC LIMIT 10");
$por_rota->execute([$di,$df]); $por_rota=$por_rota->fetchAll();

$por_motor=$pdo->prepare("SELECT COALESCE(mt.nome,'Sem motorista') AS motorista, COALESCE(mt.placa,'—') AS placa, ROUND((SUM(m.total_entregas)-SUM(m.total_divergencias))/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct, SUM(m.total_entregas) AS entregas, SUM(m.total_divergencias) AS diverg, COUNT(*) AS mapas, COALESCE(SUM(m.valor_total),0) AS total_valor, COALESCE(SUM(m.valor_frete),0) AS total_frete FROM otif_mapas m LEFT JOIN motoristas mt ON m.motorista_id=mt.id WHERE m.data_entrega BETWEEN ? AND ? GROUP BY m.motorista_id,mt.nome,mt.placa ORDER BY pct DESC LIMIT 10");
$por_motor->execute([$di,$df]); $por_motor=$por_motor->fetchAll();

$top_div=$pdo->prepare("SELECT COALESCE(NULLIF(TRIM(d.motivo_outro),''),om.nome,'Não especificado') AS motivo, SUM(d.quantidade) AS total FROM otif_mapa_divergencias d LEFT JOIN otif_motivos_divergencia om ON d.motivo_id=om.id JOIN otif_mapas m ON d.mapa_id=m.id WHERE m.data_entrega BETWEEN ? AND ? GROUP BY motivo ORDER BY total DESC LIMIT 6");
$top_div->execute([$di,$df]); $top_div=$top_div->fetchAll();

$frete_mapas=$pdo->prepare("SELECT numero_mapa, valor_total, valor_frete, ROUND(valor_frete/NULLIF(valor_total,0)*100,2) AS pct_frete, data_entrega FROM otif_mapas WHERE data_entrega BETWEEN ? AND ? AND valor_total>0 AND valor_frete>0 ORDER BY pct_frete DESC LIMIT 10");
$frete_mapas->execute([$di,$df]); $frete_mapas=$frete_mapas->fetchAll();

$by_dia=array_column($evol,null,'dia');
$data_pct     =json_encode(array_map(fn($d)=>isset($by_dia[$d])?(float)$by_dia[$d]['pct']:null,$date_range));
$data_entregas=json_encode(array_map(fn($d)=>isset($by_dia[$d])?(int)$by_dia[$d]['entregas']:0,$date_range));
$data_diverg  =json_encode(array_map(fn($d)=>isset($by_dia[$d])?(int)$by_dia[$d]['diverg']:0,$date_range));
$meta_line    =json_encode(array_fill(0,count($date_range),$otif_meta));
$alerta_line  =json_encode(array_fill(0,count($date_range),$otif_alerta));
$rota_labels  =json_encode(array_map(fn($r)=>mb_substr($r['rota'],0,22),$por_rota));
$rota_pct     =json_encode(array_map(fn($r)=>(float)$r['pct'],$por_rota));
$rota_colors  =json_encode(array_map(fn($r)=>$r['pct']>=$otif_meta?'rgba(52,211,153,0.75)':($r['pct']>=$otif_alerta?'rgba(234,179,8,0.75)':'rgba(239,68,68,0.75)'),$por_rota));
$motor_labels =json_encode(array_map(fn($m)=>mb_substr($m['motorista'],0,16),$por_motor));
$motor_pct    =json_encode(array_map(fn($m)=>(float)$m['pct'],$por_motor));
$motor_colors =json_encode(array_map(fn($m)=>$m['pct']>=$otif_meta?'rgba(52,211,153,0.75)':($m['pct']>=$otif_alerta?'rgba(234,179,8,0.75)':'rgba(239,68,68,0.75)'),$por_motor));
$motor_diverg =json_encode(array_map(fn($m)=>(int)$m['diverg'],$por_motor));
$div_labels   =json_encode(array_map(fn($d)=>mb_substr($d['motivo'],0,28),$top_div));
$div_data     =json_encode(array_column($top_div,'total'));

include 'includes/header.php';
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="/otif.php" class="text-gray-500 hover:text-gray-300 text-sm"><i class="fas fa-arrow-left mr-1"></i>OTIF</a>
        <span class="text-gray-700">/</span>
        <h1 class="text-xl font-black text-emerald-400 flex items-center gap-2"><i class="fas fa-chart-bar"></i> Dashboard OTIF</h1>
    </div>
    <div class="flex flex-wrap gap-2 items-center">
        <?php foreach(['7d'=>'7 dias','15d'=>'15 dias','mes'=>'Mês'] as $r=>$rl): ?>
        <a href="?range=<?=$r?>" class="px-3 py-1.5 rounded-xl text-xs font-medium transition <?=$range===$r?'bg-[var(--primary)] text-black':'bg-gray-800 hover:bg-gray-700 text-gray-400'?>"><?=$rl?></a>
        <?php endforeach; ?>
        <form method="GET" class="flex gap-1.5 items-center">
            <input type="hidden" name="range" value="custom">
            <input type="date" name="ini" value="<?=$di?>" class="glass-card rounded-lg px-2 py-1.5 text-xs focus:border-[var(--primary)] focus:outline-none">
            <input type="date" name="fim" value="<?=$df?>" class="glass-card rounded-lg px-2 py-1.5 text-xs focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-3 py-1.5 rounded-lg text-xs font-bold"><i class="fas fa-filter"></i></button>
        </form>
        <a href="/exportar_otif.php?formato=pdf&ini=<?=$di?>&fim=<?=$df?>" target="_blank"
           class="bg-red-800 hover:bg-red-700 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
    </div>
</div>

<!-- Semáforo -->
<div class="glass-card border-2 rounded-2xl p-5 mb-5 flex flex-wrap items-center gap-5 <?=$otif_cor==='emerald'?'border-emerald-700':($otif_cor==='yellow'?'border-yellow-700':'border-red-700 blink-urgent')?>">
    <div>
        <p class="text-xs text-gray-500 mb-1">OTIF do Período</p>
        <p class="text-5xl font-black <?=$otif_cor==='emerald'?'text-emerald-400':($otif_cor==='yellow'?'text-yellow-400':'text-red-400')?>"><?=$otif_pct?>%</p>
        <p class="text-sm font-bold mt-1 <?=$otif_cor==='emerald'?'text-emerald-600':($otif_cor==='yellow'?'text-yellow-600':'text-red-600')?>"><?=$otif_cor==='emerald'?'✅ Acima da meta':($otif_cor==='yellow'?'⚠️ Em alerta':'🔴 Situação crítica')?></p>
    </div>
    <div class="flex gap-5 flex-wrap">
        <?php foreach([['Mapas',$geral['mapas'],'text-gray-300'],['Entregas',$geral['entregas'],'text-blue-400'],['Divergências',$geral['diverg'],'text-red-400']] as [$l,$v,$c]): ?>
        <div class="text-center"><p class="text-xs text-gray-500"><?=$l?></p><p class="text-2xl font-black <?=$c?>"><?=$v?></p></div>
        <?php endforeach; ?>
        <?php if($pct_frete_geral!==null): ?>
        <div class="text-center"><p class="text-xs text-gray-500">% Frete Médio</p><p class="text-2xl font-black <?=$pct_frete_geral>4?'text-red-400':($pct_frete_geral>3?'text-yellow-400':'text-emerald-400')?>"><?=$pct_frete_geral?>%</p></div>
        <?php endif; ?>
    </div>
    <div class="ml-auto flex gap-4 text-sm">
        <div class="text-center"><p class="text-xs text-gray-500">Meta</p><p class="font-black text-emerald-400"><?=$otif_meta?>%</p></div>
        <div class="text-center"><p class="text-xs text-gray-500">Alerta</p><p class="font-black text-yellow-400"><?=$otif_alerta?>%</p></div>
        <div class="text-center"><p class="text-xs text-gray-500">Crítico</p><p class="font-black text-red-400"><?=$otif_critico?>%</p></div>
    </div>
</div>

<!-- Evolução + Por rota -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-calendar-days text-emerald-400"></i> Evolução Diária</h2>
        <div style="position:relative;height:230px"><canvas id="chartEvol"></canvas></div>
    </div>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-route text-emerald-400"></i> OTIF por Rota</h2>
        <div style="position:relative;height:230px"><canvas id="chartRota"></canvas></div>
    </div>
</div>

<!-- Por motorista + Frete -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-id-card text-emerald-400"></i> OTIF por Motorista</h2>
        <?php if(empty($por_motor)): ?><p class="text-gray-600 text-center py-8 text-sm">Nenhum mapa com motorista no período.</p><?php else: ?>
        <div style="position:relative;height:230px"><canvas id="chartMotor"></canvas></div><?php endif; ?>
    </div>
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-truck text-orange-400"></i> Análise de Frete (Top % alto)</h2>
        <?php if(empty($frete_mapas)): ?><p class="text-gray-600 text-center py-8 text-sm">Sem dados de frete no período.</p><?php else: ?>
        <div class="space-y-2 max-h-52 overflow-y-auto">
            <?php foreach($frete_mapas as $fm): $fc=$fm['pct_frete']>4?'text-red-400 bg-red-900/30':($fm['pct_frete']>3?'text-yellow-400 bg-yellow-900/30':'text-emerald-400 bg-emerald-900/30'); ?>
            <div class="flex justify-between items-center bg-gray-900/60 rounded-xl px-3 py-2 text-sm">
                <span class="font-mono font-bold text-white">#<?=htmlspecialchars($fm['numero_mapa'])?></span>
                <span class="text-gray-500 text-xs"><?=date('d/m',strtotime($fm['data_entrega']))?></span>
                <span class="text-gray-400 text-xs">R$ <?=number_format($fm['valor_total'],0,',','.')?></span>
                <span class="px-2 py-0.5 rounded-full text-xs font-black <?=$fc?>"><?=$fm['pct_frete']?>%<?=$fm['pct_frete']>4?' ⚠️':''?></span>
            </div>
            <?php endforeach; ?>
        </div><?php endif; ?>
    </div>
</div>

<!-- Divergências + Tabela motoristas -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <div class="glass-card rounded-2xl p-5">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-ranking-star text-emerald-400"></i> Top Motivos de Divergência</h2>
        <?php if(empty($top_div)): ?><p class="text-gray-600 text-center py-8">Sem divergências — OTIF perfeito! ✅</p><?php else: ?>
        <div style="position:relative;height:200px"><canvas id="chartDiv"></canvas></div><?php endif; ?>
    </div>
    <div class="glass-card rounded-2xl p-5 overflow-x-auto">
        <h2 class="font-bold text-gray-200 mb-4 flex items-center gap-2"><i class="fas fa-table text-emerald-400"></i> Detalhamento por Motorista</h2>
        <?php if(empty($por_motor)): ?><p class="text-gray-600 text-sm text-center py-4">Nenhum dado disponível.</p><?php else: ?>
        <table class="w-full text-xs">
            <thead><tr class="text-gray-500 uppercase border-b border-gray-700">
                <th class="py-2 text-left">Motorista</th><th class="py-2 text-center">Mapas</th><th class="py-2 text-center">Ent.</th><th class="py-2 text-center">Div.</th><th class="py-2 text-center">OTIF</th><th class="py-2 text-right">%Frete</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-700/50">
            <?php foreach($por_motor as $mt):
                $mc=(float)$mt['pct']>=$otif_meta?'text-emerald-400':((float)$mt['pct']>=$otif_alerta?'text-yellow-400':'text-red-400');
                $pf_m=$mt['total_valor']>0?round($mt['total_frete']/$mt['total_valor']*100,1):null;
                $pfc=$pf_m===null?'text-gray-600':($pf_m>4?'text-red-400':($pf_m>3?'text-yellow-400':'text-emerald-400'));
            ?>
            <tr class="hover:bg-gray-700/30">
                <td class="py-2"><div class="font-semibold text-gray-200"><?=htmlspecialchars(mb_substr($mt['motorista'],0,14))?></div><div class="font-mono text-gray-600"><?=htmlspecialchars($mt['placa'])?></div></td>
                <td class="py-2 text-center text-gray-300"><?=$mt['mapas']?></td>
                <td class="py-2 text-center text-blue-400"><?=$mt['entregas']?></td>
                <td class="py-2 text-center text-red-400"><?=$mt['diverg']?></td>
                <td class="py-2 text-center font-black <?=$mc?>"><?=$mt['pct']?>%</td>
                <td class="py-2 text-right font-bold <?=$pfc?>"><?=$pf_m!==null?$pf_m.'%':'—'?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table><?php endif; ?>
    </div>
</div>

<script>
Chart.defaults.color='#94a3b8'; Chart.defaults.borderColor='rgba(255,255,255,0.06)'; Chart.defaults.font.family="'Segoe UI',Arial,sans-serif";
const labels=<?=$labels_js?>;
new Chart(document.getElementById('chartEvol').getContext('2d'),{type:'bar',data:{labels,datasets:[
    {label:'Entregas',data:<?=$data_entregas?>,backgroundColor:'rgba(96,165,250,0.5)',borderColor:'#60a5fa',borderWidth:1,borderRadius:3,order:2},
    {label:'Divergências',data:<?=$data_diverg?>,backgroundColor:'rgba(239,68,68,0.5)',borderColor:'#ef4444',borderWidth:1,borderRadius:3,order:2},
    {label:'OTIF %',data:<?=$data_pct?>,type:'line',borderColor:'#34d399',borderWidth:2.5,pointRadius:4,tension:0.3,fill:false,spanGaps:true,yAxisID:'yPct',order:1},
    {label:'Meta',data:<?=$meta_line?>,type:'line',borderColor:'rgba(52,211,153,0.35)',borderWidth:1.5,borderDash:[6,4],pointRadius:0,fill:false,yAxisID:'yPct'},
    {label:'Alerta',data:<?=$alerta_line?>,type:'line',borderColor:'rgba(234,179,8,0.3)',borderWidth:1,borderDash:[3,3],pointRadius:0,fill:false,yAxisID:'yPct'},
]},options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
    plugins:{legend:{position:'top',labels:{boxWidth:10,font:{size:9}}}},
    scales:{y:{ticks:{font:{size:9},stepSize:1},grid:{color:'rgba(255,255,255,0.04)'}},yPct:{position:'right',min:0,max:100,ticks:{callback:v=>v+'%',font:{size:9}},grid:{display:false}},x:{ticks:{font:{size:9},maxRotation:45}}}}});
new Chart(document.getElementById('chartRota').getContext('2d'),{type:'bar',data:{labels:<?=$rota_labels?>,datasets:[
    {label:'OTIF %',data:<?=$rota_pct?>,backgroundColor:<?=$rota_colors?>,borderWidth:0,borderRadius:4},
    {label:'Meta',data:Array(<?=count($por_rota)?>).fill(<?=$otif_meta?>),type:'line',borderColor:'rgba(52,211,153,0.5)',borderWidth:2,borderDash:[5,3],pointRadius:0,fill:false}
]},options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',plugins:{legend:{position:'top',labels:{boxWidth:10,font:{size:9}}}},scales:{x:{min:0,max:100,ticks:{callback:v=>v+'%',font:{size:9}}},y:{ticks:{font:{size:9}}}}}});
<?php if(!empty($por_motor)):?>
new Chart(document.getElementById('chartMotor').getContext('2d'),{type:'bar',data:{labels:<?=$motor_labels?>,datasets:[
    {label:'OTIF %',data:<?=$motor_pct?>,backgroundColor:<?=$motor_colors?>,borderWidth:0,borderRadius:4},
    {label:'Divergências',data:<?=$motor_diverg?>,backgroundColor:'rgba(239,68,68,0.5)',borderColor:'#ef4444',borderWidth:1,borderRadius:3,yAxisID:'yDiv'},
]},options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',interaction:{mode:'index',intersect:false},plugins:{legend:{position:'top',labels:{boxWidth:10,font:{size:9}}}},scales:{y:{ticks:{font:{size:9}}},yDiv:{position:'right',display:false}}}});
<?php endif;?>
<?php if(!empty($top_div)):?>
new Chart(document.getElementById('chartDiv').getContext('2d'),{type:'bar',data:{labels:<?=$div_labels?>,datasets:[
    {label:'Ocorrências',data:<?=$div_data?>,backgroundColor:['rgba(234,179,8,0.75)','rgba(148,163,184,0.7)','rgba(180,83,9,0.7)','rgba(99,102,241,0.65)','rgba(100,116,139,0.55)','rgba(239,68,68,0.55)'],borderWidth:0,borderRadius:4}
]},options:{responsive:true,maintainAspectRatio:false,indexAxis:'y',plugins:{legend:{display:false}},scales:{y:{ticks:{font:{size:9}}},x:{ticks:{font:{size:9}}}}}});
<?php endif;?>
</script>
<?php include 'includes/footer.php'; ?>
