<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}
$formato  = $_GET['formato'] ?? 'csv';
$data_ini = $_GET['ini'] ?? date('Y-m-01');
$data_fim = $_GET['fim'] ?? date('Y-m-d');
$rota_f   = (int)($_GET['rota'] ?? 0);

$name_file = $_SERVER['DOCUMENT_ROOT'].'/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Gasômetro';
$gerado_em = date('d/m/Y \à\s H:i');

$where  = ['m.data_entrega BETWEEN ? AND ?'];
$params = [$data_ini, $data_fim];
if ($rota_f) { $where[] = "m.rota_id=?"; $params[] = $rota_f; }
$where_sql = implode(' AND ', $where);

$resumo = $pdo->prepare("SELECT COUNT(*) AS total_mapas,SUM(total_entregas) AS total_entregas,SUM(total_divergencias) AS total_diverg,SUM(total_entregas-total_divergencias) AS total_ok FROM otif_mapas m WHERE $where_sql");
$resumo->execute($params); $r = $resumo->fetch();
$otif_pct = $r['total_entregas'] > 0 ? round(($r['total_ok']/$r['total_entregas'])*100,1) : 0;

$por_rota = $pdo->prepare("SELECT rt.nome AS rota,SUM(m.total_entregas) AS entregas,SUM(m.total_divergencias) AS diverg,ROUND(SUM(m.total_entregas-m.total_divergencias)/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id WHERE $where_sql GROUP BY m.rota_id ORDER BY pct DESC");
$por_rota->execute($params); $por_rota = $por_rota->fetchAll();

$mapas = $pdo->prepare("SELECT m.*,rt.nome AS rota_nome,u.nome AS usuario_nome FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id LEFT JOIN usuarios u ON m.usuario_id=u.id WHERE $where_sql ORDER BY m.data_entrega DESC");
$mapas->execute($params); $mapas = $mapas->fetchAll();

// CSV
if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="otif_'.date('Ymd_His').'.csv"');
    $out = fopen('php://output','w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ["=== {$app_name} — OTIF — {$data_ini} a {$data_fim} — {$gerado_em} ==="], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['Resumo'], ';');
    fputcsv($out, ['% OTIF', $otif_pct.'%'], ';');
    fputcsv($out, ['Total Mapas', $r['total_mapas']], ';');
    fputcsv($out, ['Total Entregas', $r['total_entregas']], ';');
    fputcsv($out, ['Divergências', $r['total_diverg']], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['=== POR ROTA ==='], ';');
    fputcsv($out, ['Rota','Entregas','Divergências','% OTIF'], ';');
    foreach ($por_rota as $row) fputcsv($out, [$row['rota']??'—',$row['entregas'],$row['diverg'],$row['pct'].'%'], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['=== MAPAS DETALHADOS ==='], ';');
    fputcsv($out, ['Data','Nº Mapa','Rota','Entregas','Divergências','% OTIF','Obs','Registrado por'], ';');
    foreach ($mapas as $m) {
        $p = $m['total_entregas']>0 ? round(($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas']*100,1) : 0;
        fputcsv($out, [date('d/m/Y',strtotime($m['data_entrega'])),$m['numero_mapa'],$m['rota_nome']??'—',$m['total_entregas'],$m['total_divergencias'],$p.'%',$m['observacoes'],$m['usuario_nome']??'—'], ';');
    }
    fclose($out); exit;
}

// PDF
?><!DOCTYPE html>
<html lang="pt-br"><head><meta charset="UTF-8"><title>Relatório OTIF — <?=htmlspecialchars($app_name)?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>*{font-family:Arial,sans-serif;}body{background:white;color:#1f2937;}@media print{.no-print{display:none!important}body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}</style>
</head><body class="p-8 max-w-5xl mx-auto">
<div class="no-print mb-6 flex gap-3">
    <button onclick="window.print()" class="bg-orange-500 hover:bg-orange-400 text-white px-6 py-3 rounded-xl font-bold text-sm">🖨️ Imprimir / Salvar PDF</button>
    <a href="otif.php" class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-6 py-3 rounded-xl font-bold text-sm">← Voltar</a>
</div>
<div class="border-b-4 border-orange-500 pb-4 mb-6">
    <h1 class="text-3xl font-black text-orange-500"><?=htmlspecialchars($app_name)?></h1>
    <p class="text-gray-500 text-sm">Relatório OTIF · <?=date('d/m/Y',strtotime($data_ini))?> a <?=date('d/m/Y',strtotime($data_fim))?> · <?=$gerado_em?></p>
</div>
<div class="grid grid-cols-4 gap-4 mb-8">
    <?php foreach ([['% OTIF',$otif_pct.'%','#f97316','#fff7ed'],['Mapas',$r['total_mapas'],'#2563eb','#eff6ff'],['Entregas',$r['total_entregas'],'#16a34a','#f0fdf4'],['Divergências',$r['total_diverg'],'#dc2626','#fef2f2']] as [$l,$v,$c,$bg]):?>
    <div style="background:<?=$bg?>;border:1px solid <?=$c?>33;border-radius:12px;padding:16px;text-align:center">
        <p style="color:<?=$c?>;font-size:22px;font-weight:900;margin:0"><?=$v?></p>
        <p style="color:#6b7280;font-size:11px;margin:4px 0 0"><?=$l?></p>
    </div>
    <?php endforeach;?>
</div>
<?php if(!empty($por_rota)):?>
<h2 class="text-lg font-black text-gray-700 mb-3 uppercase">📍 Por Rota</h2>
<table class="w-full border-collapse text-sm mb-8">
    <thead><tr style="background:#1f2937;color:white"><th class="p-3 text-left">Rota</th><th class="p-3 text-center">Entregas</th><th class="p-3 text-center">Diverg.</th><th class="p-3 text-center">% OTIF</th></tr></thead>
    <tbody><?php foreach ($por_rota as $i=>$row): $cor=$row['pct']>=95?'#16a34a':($row['pct']>=85?'#d97706':'#dc2626');?>
    <tr style="background:<?=$i%2===0?'#f9fafb':'white'?>">
        <td class="p-3"><?=htmlspecialchars($row['rota']??'—')?></td>
        <td class="p-3 text-center"><?=$row['entregas']?></td>
        <td class="p-3 text-center" style="color:#dc2626;font-weight:700"><?=$row['diverg']?></td>
        <td class="p-3 text-center" style="color:<?=$cor?>;font-weight:700"><?=$row['pct']?>%</td>
    </tr><?php endforeach;?></tbody>
</table>
<?php endif;?>
<h2 class="text-lg font-black text-gray-700 mb-3 uppercase mt-6">📋 Mapas Detalhados (<?=count($mapas)?>)</h2>
<table class="w-full border-collapse text-xs">
    <thead><tr style="background:#1f2937;color:white"><th class="p-2 text-left">Data</th><th class="p-2 text-left">Nº Mapa</th><th class="p-2 text-left">Rota</th><th class="p-2 text-center">Entregas</th><th class="p-2 text-center">Diverg.</th><th class="p-2 text-center">% OTIF</th><th class="p-2 text-left">Obs</th></tr></thead>
    <tbody><?php foreach ($mapas as $i=>$m):
        $p=$m['total_entregas']>0?round(($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas']*100,1):0;
        $cor=$p>=95?'#16a34a':($p>=85?'#d97706':'#dc2626');?>
    <tr style="background:<?=$i%2===0?'#f9fafb':'white'?>">
        <td class="p-2"><?=date('d/m/Y',strtotime($m['data_entrega']))?></td>
        <td class="p-2 font-bold">#<?=htmlspecialchars($m['numero_mapa'])?></td>
        <td class="p-2"><?=htmlspecialchars($m['rota_nome']??'—')?></td>
        <td class="p-2 text-center"><?=$m['total_entregas']?></td>
        <td class="p-2 text-center" style="color:#dc2626;font-weight:700"><?=$m['total_divergencias']?></td>
        <td class="p-2 text-center" style="color:<?=$cor?>;font-weight:700"><?=$p?>%</td>
        <td class="p-2"><?=htmlspecialchars(mb_substr($m['observacoes']??'',0,40))?></td>
    </tr><?php endforeach;?></tbody>
</table>
<div class="mt-8 pt-4 border-t border-gray-200 text-center text-xs text-gray-400"><?=htmlspecialchars($app_name)?> · <?=$gerado_em?> · Uso interno</div>
</body></html>
