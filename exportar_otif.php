<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}

$formato  = $_GET['formato'] ?? 'pdf';
$data_ini = $_GET['ini'] ?? date('Y-m-01');
$data_fim = $_GET['fim'] ?? date('Y-m-t');
$rota_f   = (int)($_GET['rota'] ?? 0);

$name_file = $_SERVER['DOCUMENT_ROOT'].'/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Gasômetro';
$gerado_em = date('d/m/Y \à\s H:i');
$di_label  = date('d/m/Y', strtotime($data_ini));
$df_label  = date('d/m/Y', strtotime($data_fim));

$where  = ['m.data_entrega BETWEEN ? AND ?'];
$params = [$data_ini, $data_fim];
if ($rota_f) { $where[] = "m.rota_id=?"; $params[] = $rota_f; }
$ws = implode(' AND ', $where);

function cfgExp(PDO $pdo, string $k, $def) {
    $s = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave=?");
    $s->execute([$k]); $v = $s->fetchColumn(); return $v !== false ? $v : $def;
}
$otif_meta   = (float)cfgExp($pdo,'otif_meta_pct',95);
$otif_alerta = (float)cfgExp($pdo,'otif_alerta_pct',85);

/* ── KPIs Gerais ── */
$resumo = $pdo->prepare("
    SELECT COUNT(*) AS total_mapas,
           SUM(total_entregas) AS total_entregas, SUM(total_divergencias) AS total_diverg,
           SUM(total_entregas-total_divergencias) AS total_ok,
           COALESCE(SUM(valor_total),0) AS total_valor,
           COALESCE(SUM(valor_frete),0) AS total_frete
    FROM otif_mapas m WHERE $ws");
$resumo->execute($params); $r = $resumo->fetch();
$otif_pct   = $r['total_entregas'] > 0 ? round(($r['total_ok']/$r['total_entregas'])*100,1) : 0;
$pct_frete  = $r['total_valor'] > 0 ? round($r['total_frete']/$r['total_valor']*100,2) : null;
$cor_otif   = $otif_pct >= $otif_meta ? '#16a34a' : ($otif_pct >= $otif_alerta ? '#d97706' : '#dc2626');

/* ── Por Rota ── */
$por_rota = $pdo->prepare("
    SELECT COALESCE(rt.nome,'Sem rota') AS rota,
           SUM(m.total_entregas) AS entregas, SUM(m.total_divergencias) AS diverg,
           ROUND((SUM(m.total_entregas)-SUM(m.total_divergencias))/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct,
           COALESCE(SUM(m.valor_total),0) AS total_valor
    FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id
    WHERE $ws GROUP BY m.rota_id, rt.nome ORDER BY pct DESC");
$por_rota->execute($params); $por_rota = $por_rota->fetchAll();

/* ── Por Motorista ── */
$por_motor = $pdo->prepare("
    SELECT COALESCE(mt.nome,'Sem motorista') AS motorista, COALESCE(mt.placa,'—') AS placa,
           COUNT(*) AS mapas, SUM(m.total_entregas) AS entregas, SUM(m.total_divergencias) AS diverg,
           ROUND((SUM(m.total_entregas)-SUM(m.total_divergencias))/NULLIF(SUM(m.total_entregas),0)*100,1) AS pct,
           COALESCE(SUM(m.valor_total),0) AS total_valor, COALESCE(SUM(m.valor_frete),0) AS total_frete
    FROM otif_mapas m LEFT JOIN motoristas mt ON m.motorista_id=mt.id
    WHERE $ws GROUP BY m.motorista_id, mt.nome, mt.placa ORDER BY pct DESC");
$por_motor->execute($params); $por_motor = $por_motor->fetchAll();

/* ── Valor em risco ── */
$vr_stmt = $pdo->prepare("
    SELECT COALESCE(SUM(CASE WHEN mp.tem_divergencia=0 THEN mp.valor_pedido ELSE 0 END),0) AS valor_ok,
           COALESCE(SUM(CASE WHEN mp.tem_divergencia=1 THEN mp.valor_pedido ELSE 0 END),0) AS valor_div,
           COUNT(CASE WHEN mp.tem_divergencia=0 THEN 1 END) AS qtd_ok,
           COUNT(CASE WHEN mp.tem_divergencia=1 THEN 1 END) AS qtd_div
    FROM otif_mapa_pedidos mp JOIN otif_mapas m ON mp.mapa_id=m.id
    WHERE $ws AND mp.valor_pedido IS NOT NULL AND mp.valor_pedido > 0");
$vr_stmt->execute($params); $vr = $vr_stmt->fetch();
$vtot = (float)$vr['valor_ok'] + (float)$vr['valor_div'];
$pct_em_risco = $vtot > 0 ? round((float)$vr['valor_div']/$vtot*100,1) : 0;

/* ── Top clientes com divergências ── */
$top_cli_div = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(mp.cliente_nome),''),'Não identificado') AS cliente,
           COUNT(*) AS total_div, COALESCE(SUM(mp.valor_pedido),0) AS valor_total_div
    FROM otif_mapa_pedidos mp JOIN otif_mapas m ON mp.mapa_id=m.id
    WHERE $ws AND mp.tem_divergencia=1
      AND mp.cliente_nome IS NOT NULL AND mp.cliente_nome != ''
    GROUP BY cliente ORDER BY total_div DESC LIMIT 8");
$top_cli_div->execute($params); $top_cli_div = $top_cli_div->fetchAll();

/* ── Top clientes por volume ── */
$top_cli_vol = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(mp.cliente_nome),''),'Não identificado') AS cliente,
           COUNT(*) AS total_pedidos, COALESCE(SUM(mp.valor_pedido),0) AS valor_total,
           COUNT(CASE WHEN mp.tem_divergencia=1 THEN 1 END) AS qtd_div
    FROM otif_mapa_pedidos mp JOIN otif_mapas m ON mp.mapa_id=m.id
    WHERE $ws AND mp.valor_pedido IS NOT NULL AND mp.valor_pedido > 0
      AND mp.cliente_nome IS NOT NULL AND mp.cliente_nome != ''
    GROUP BY cliente ORDER BY valor_total DESC LIMIT 8");
$top_cli_vol->execute($params); $top_cli_vol = $top_cli_vol->fetchAll();

/* ── Ticket médio por rota ── */
$ticket_rota = $pdo->prepare("
    SELECT COALESCE(r.nome,'Sem rota') AS rota,
           COUNT(mp.id) AS total_pedidos,
           SUM(CASE WHEN mp.valor_pedido IS NOT NULL AND mp.valor_pedido > 0 THEN 1 ELSE 0 END) AS pedidos_com_valor,
           COALESCE(SUM(mp.valor_pedido),0) AS valor_total,
           ROUND(COALESCE(AVG(CASE WHEN mp.valor_pedido > 0 THEN mp.valor_pedido END), 0),2) AS ticket_medio
    FROM otif_mapas m
    LEFT JOIN otif_mapa_pedidos mp ON mp.mapa_id = m.id
    LEFT JOIN rotas r ON m.rota_id=r.id
    WHERE $ws
    GROUP BY m.rota_id, r.nome
    ORDER BY ticket_medio DESC");
$ticket_rota->execute($params); $ticket_rota = $ticket_rota->fetchAll();

/* ── Motivos de divergência ── */
$top_div = $pdo->prepare("
    SELECT COALESCE(NULLIF(TRIM(d.motivo_outro),''), om.nome, 'Não especificado') AS motivo,
           SUM(d.quantidade) AS total
    FROM otif_mapa_divergencias d
    LEFT JOIN otif_motivos_divergencia om ON d.motivo_id=om.id
    JOIN otif_mapas m ON d.mapa_id=m.id
    WHERE $ws GROUP BY motivo ORDER BY total DESC LIMIT 8");
$top_div->execute($params); $top_div = $top_div->fetchAll();

/* ── Mapas detalhados ── */
$mapas = $pdo->prepare("
    SELECT m.*, rt.nome AS rota_nome, mt.nome AS motorista_nome, u.nome AS usuario_nome
    FROM otif_mapas m
    LEFT JOIN rotas rt ON m.rota_id=rt.id
    LEFT JOIN motoristas mt ON m.motorista_id=mt.id
    LEFT JOIN usuarios u ON m.usuario_id=u.id
    WHERE $ws ORDER BY m.data_entrega DESC");
$mapas->execute($params); $mapas = $mapas->fetchAll();

/* ── CSV ── */
if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="otif_'.date('Ymd_His').'.csv"');
    $out = fopen('php://output','w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ["=== {$app_name} — OTIF — {$di_label} a {$df_label} — {$gerado_em} ==="], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['RESUMO GERAL'], ';');
    fputcsv($out, ['% OTIF', $otif_pct.'%'], ';');
    fputcsv($out, ['Total Mapas', $r['total_mapas']], ';');
    fputcsv($out, ['Total Entregas', $r['total_entregas']], ';');
    fputcsv($out, ['Divergências', $r['total_diverg']], ';');
    fputcsv($out, ['OK', (int)$r['total_ok']], ';');
    fputcsv($out, ['Valor Total', 'R$ '.number_format($r['total_valor'],2,',','.')], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['POR ROTA'], ';');
    fputcsv($out, ['Rota','Entregas','Divergências','OTIF%','Valor Total'], ';');
    foreach ($por_rota as $row) fputcsv($out, [$row['rota']??'—',$row['entregas'],$row['diverg'],$row['pct'].'%','R$ '.number_format($row['total_valor'],2,',','.')], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['POR MOTORISTA'], ';');
    fputcsv($out, ['Motorista','Placa','Mapas','Entregas','Divergências','OTIF%'], ';');
    foreach ($por_motor as $row) fputcsv($out, [$row['motorista'],$row['placa'],$row['mapas'],$row['entregas'],$row['diverg'],$row['pct'].'%'], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['MAPAS DETALHADOS'], ';');
    fputcsv($out, ['Data','Nº Mapa','Rota','Motorista','Entregas','Divergências','OTIF%','Valor Total','Obs'], ';');
    foreach ($mapas as $m) {
        $p = $m['total_entregas']>0 ? round(($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas']*100,1) : 0;
        fputcsv($out, [date('d/m/Y',strtotime($m['data_entrega'])),$m['numero_mapa'],$m['rota_nome']??'—',$m['motorista_nome']??'—',$m['total_entregas'],$m['total_divergencias'],$p.'%','R$ '.number_format($m['valor_total']??0,2,',','.'),$m['observacoes']], ';');
    }
    fclose($out); exit;
}

/* helpers PDF */
function cor_otif_pdf(float $pct, float $meta, float $alerta): string {
    return $pct >= $meta ? '#16a34a' : ($pct >= $alerta ? '#d97706' : '#dc2626');
}
function bg_pdf(int $i): string { return $i % 2 === 0 ? '#f9fafb' : '#ffffff'; }
?><!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<title>Relatório OTIF — <?=htmlspecialchars($app_name)?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
  * { font-family: Arial, sans-serif; }
  body { background: white; color: #1f2937; }
  @page { size: A4; margin: 1.4cm; }
  @media print {
    .no-print { display: none !important; }
    .page-break { page-break-before: always; }
    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
  table { border-collapse: collapse; width: 100%; }
  th, td { padding: 6px 9px; font-size: 11.5px; }
  thead tr { background: #1e293b !important; color: white; }
  .st { font-size: 13px; font-weight: 900; color: #374151; text-transform: uppercase;
        letter-spacing: .04em; border-left: 4px solid #f97316; padding-left: 10px;
        margin: 22px 0 10px; }
  .kpi { border-radius: 10px; padding: 13px; text-align: center; }
  .kpi-v { font-size: 19px; font-weight: 900; margin: 0; }
  .kpi-l { color: #6b7280; font-size: 10px; margin: 3px 0 0; }
</style>
</head>
<body class="p-6 max-w-5xl mx-auto">

<div class="no-print mb-5 flex gap-3">
    <button onclick="window.print()" style="background:#f97316;color:white;padding:10px 20px;border-radius:10px;font-weight:700;font-size:13px;border:none;cursor:pointer">🖨️ Imprimir / Salvar PDF</button>
    <a href="dashboard_otif.php?range=custom&ini=<?=$data_ini?>&fim=<?=$data_fim?>" style="background:#e5e7eb;color:#374151;padding:10px 18px;border-radius:10px;font-weight:700;font-size:13px;text-decoration:none">← Dashboard</a>
    <a href="otif.php" style="background:#f3f4f6;color:#6b7280;padding:10px 18px;border-radius:10px;font-weight:700;font-size:13px;text-decoration:none">← Mapas</a>
</div>

<!-- Cabeçalho -->
<div style="border-bottom:4px solid #f97316;padding-bottom:14px;margin-bottom:20px;display:flex;justify-content:space-between;align-items:flex-end">
    <div>
        <div style="font-size:24px;font-weight:900;color:#f97316"><?=htmlspecialchars($app_name)?></div>
        <div style="color:#6b7280;font-size:12px;margin-top:3px">Relatório OTIF · <?=$di_label?> a <?=$df_label?></div>
    </div>
    <div style="text-align:right;color:#9ca3af;font-size:11px">
        <div>Gerado em <?=$gerado_em?></div>
        <div>Uso interno</div>
    </div>
</div>

<!-- KPIs -->
<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:9px;margin-bottom:18px">
<?php $kpis=[['OTIF',$otif_pct.'%',$cor_otif,'#fff7ed','#fed7aa'],['Mapas',$r['total_mapas'],'#2563eb','#eff6ff','#bfdbfe'],['Entregas',$r['total_entregas'],'#16a34a','#f0fdf4','#bbf7d0'],['Divergências',$r['total_diverg'],'#dc2626','#fef2f2','#fecaca'],['OK',(int)$r['total_ok'],'#059669','#ecfdf5','#a7f3d0']];
foreach ($kpis as [$l,$v,$c,$bg,$bd]): ?>
<div class="kpi" style="background:<?=$bg?>;border:1px solid <?=$bd?>">
    <p class="kpi-v" style="color:<?=$c?>"><?=$v?></p>
    <p class="kpi-l"><?=$l?></p>
</div>
<?php endforeach; ?>
</div>

<!-- Linha: Valor + Frete + Risco -->
<?php if($r['total_valor'] > 0): ?>
<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:9px;margin-bottom:18px">
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:11px;text-align:center">
        <p style="color:#1e293b;font-size:15px;font-weight:900;margin:0">R$ <?=number_format($r['total_valor'],0,',','.')?></p>
        <p style="color:#6b7280;font-size:10px;margin:3px 0 0">Valor Total Entregue</p>
    </div>
    <?php if($pct_frete!==null): $cf=$pct_frete>4?'#dc2626':($pct_frete>3?'#d97706':'#16a34a'); ?>
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:11px;text-align:center">
        <p style="color:<?=$cf?>;font-size:15px;font-weight:900;margin:0"><?=$pct_frete?>%</p>
        <p style="color:#6b7280;font-size:10px;margin:3px 0 0">% Frete Médio</p>
    </div>
    <?php endif; ?>
    <?php if($vtot > 0): ?>
    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:11px;text-align:center">
        <p style="color:#dc2626;font-size:15px;font-weight:900;margin:0">R$ <?=number_format((float)$vr['valor_div'],0,',','.')?></p>
        <p style="color:#6b7280;font-size:10px;margin:3px 0 0">Valor com Divergência (<?=$pct_em_risco?>%)</p>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Por Rota -->
<?php if(!empty($por_rota)): ?>
<p class="st">📍 OTIF por Rota</p>
<table>
    <thead><tr><th>Rota</th><th style="text-align:center">Entregas</th><th style="text-align:center">Div.</th><th style="text-align:center">OTIF</th><th style="text-align:right">Valor Total</th></tr></thead>
    <tbody>
    <?php foreach ($por_rota as $i=>$row): $c=cor_otif_pdf((float)$row['pct'],$otif_meta,$otif_alerta); ?>
    <tr style="background:<?=bg_pdf($i)?>">
        <td><?=htmlspecialchars($row['rota']??'—')?></td>
        <td style="text-align:center;color:#2563eb;font-weight:700"><?=$row['entregas']?></td>
        <td style="text-align:center;color:<?=$row['diverg']>0?'#dc2626':'#9ca3af'?>;font-weight:<?=$row['diverg']>0?'700':'400'?>"><?=$row['diverg']?></td>
        <td style="text-align:center;color:<?=$c?>;font-weight:900"><?=$row['pct']?>%</td>
        <td style="text-align:right"><?=$row['total_valor']>0?'R$ '.number_format($row['total_valor'],0,',','.'):' — '?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- Por Motorista -->
<?php if(!empty($por_motor)): ?>
<p class="st">🚛 OTIF por Motorista</p>
<table>
    <thead><tr><th>Motorista</th><th>Placa</th><th style="text-align:center">Mapas</th><th style="text-align:center">Entregas</th><th style="text-align:center">Div.</th><th style="text-align:center">OTIF</th><th style="text-align:right">% Frete</th></tr></thead>
    <tbody>
    <?php foreach ($por_motor as $i=>$mt):
        $c  = cor_otif_pdf((float)$mt['pct'],$otif_meta,$otif_alerta);
        $pfm= $mt['total_valor']>0 ? round($mt['total_frete']/$mt['total_valor']*100,1) : null;
        $cf = $pfm===null?'#9ca3af':($pfm>4?'#dc2626':($pfm>3?'#d97706':'#16a34a'));
    ?>
    <tr style="background:<?=bg_pdf($i)?>">
        <td style="font-weight:600"><?=htmlspecialchars($mt['motorista'])?></td>
        <td style="font-family:monospace;color:#6b7280"><?=htmlspecialchars($mt['placa'])?></td>
        <td style="text-align:center"><?=$mt['mapas']?></td>
        <td style="text-align:center;color:#2563eb;font-weight:700"><?=$mt['entregas']?></td>
        <td style="text-align:center;color:<?=$mt['diverg']>0?'#dc2626':'#9ca3af'?>;font-weight:<?=$mt['diverg']>0?'700':'400'?>"><?=$mt['diverg']?></td>
        <td style="text-align:center;color:<?=$c?>;font-weight:900"><?=$mt['pct']?>%</td>
        <td style="text-align:right;color:<?=$cf?>;font-weight:700"><?=$pfm!==null?$pfm.'%':'—'?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- Clientes: div + volume lado a lado -->
<?php if(!empty($top_cli_div) || !empty($top_cli_vol)): ?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:18px">

<?php if(!empty($top_cli_div)): ?>
<div>
    <p class="st" style="font-size:11px">⚠️ Clientes com Mais Divergências</p>
    <table>
        <thead><tr><th>#</th><th>Cliente</th><th style="text-align:center">Div.</th><th style="text-align:right">Valor</th></tr></thead>
        <tbody>
        <?php foreach ($top_cli_div as $i=>$cli): ?>
        <tr style="background:<?=bg_pdf($i)?>">
            <td style="color:#9ca3af;width:18px"><?=$i+1?></td>
            <td><?=htmlspecialchars(mb_substr($cli['cliente'],0,24))?></td>
            <td style="text-align:center;color:#dc2626;font-weight:700"><?=$cli['total_div']?></td>
            <td style="text-align:right;color:#6b7280"><?=$cli['valor_total_div']>0?'R$ '.number_format($cli['valor_total_div'],0,',','.'):' — '?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if(!empty($top_cli_vol)): ?>
<div>
    <p class="st" style="font-size:11px">🏆 Maior Volume Entregue</p>
    <table>
        <thead><tr><th>#</th><th>Cliente</th><th style="text-align:center">Ped.</th><th style="text-align:right">Valor</th></tr></thead>
        <tbody>
        <?php foreach ($top_cli_vol as $i=>$cli): ?>
        <tr style="background:<?=bg_pdf($i)?>">
            <td style="color:#9ca3af;width:18px"><?=$i+1?></td>
            <td><?=htmlspecialchars(mb_substr($cli['cliente'],0,24))?><?=$cli['qtd_div']>0?' <span style="color:#dc2626;font-size:10px">('.$cli['qtd_div'].' div.)</span>':''?></td>
            <td style="text-align:center;color:#2563eb"><?=$cli['total_pedidos']?></td>
            <td style="text-align:right;color:#16a34a;font-weight:700">R$ <?=number_format($cli['valor_total'],0,',','.')?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

</div>
<?php endif; ?>

<!-- Ticket Médio + Motivos -->
<?php if(!empty($ticket_rota) || !empty($top_div)): ?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:18px">

<?php if(!empty($ticket_rota)): ?>
<div>
    <p class="st" style="font-size:11px">💰 Ticket Médio por Rota</p>
    <table>
        <thead><tr><th>Rota</th><th style="text-align:center">Pedidos</th><th style="text-align:right">Ticket Médio</th></tr></thead>
        <tbody>
        <?php foreach ($ticket_rota as $i=>$tr): ?>
        <tr style="background:<?=bg_pdf($i)?>">
            <td><?=htmlspecialchars(mb_substr($tr['rota'],0,22))?></td>
            <td style="text-align:center;color:#6b7280"><?=$tr['total_pedidos']?></td>
            <td style="text-align:right;color:#f59e0b;font-weight:700">R$ <?=number_format((float)$tr['ticket_medio'],0,',','.')?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if(!empty($top_div)): ?>
<div>
    <p class="st" style="font-size:11px">📋 Top Motivos de Divergência</p>
    <table>
        <thead><tr><th>Motivo</th><th style="text-align:center">Ocorrências</th></tr></thead>
        <tbody>
        <?php foreach ($top_div as $i=>$d): ?>
        <tr style="background:<?=bg_pdf($i)?>">
            <td><?=htmlspecialchars(mb_substr($d['motivo'],0,32))?></td>
            <td style="text-align:center;color:#d97706;font-weight:700"><?=$d['total']?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

</div>
<?php endif; ?>

<!-- Mapas Detalhados -->
<p class="st page-break">📋 Mapas Detalhados (<?=count($mapas)?>)</p>
<table>
    <thead><tr>
        <th>Data</th><th>Nº Mapa</th><th>Rota</th><th>Motorista</th>
        <th style="text-align:center">Ent.</th><th style="text-align:center">Div.</th>
        <th style="text-align:center">OTIF</th><th style="text-align:right">Valor</th>
    </tr></thead>
    <tbody>
    <?php foreach ($mapas as $i=>$m):
        $p = $m['total_entregas']>0 ? round(($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas']*100,1) : 0;
        $c = cor_otif_pdf($p,$otif_meta,$otif_alerta);
    ?>
    <tr style="background:<?=bg_pdf($i)?>">
        <td style="white-space:nowrap"><?=date('d/m/Y',strtotime($m['data_entrega']))?></td>
        <td style="font-weight:700;font-family:monospace">#<?=htmlspecialchars($m['numero_mapa'])?></td>
        <td><?=htmlspecialchars(mb_substr($m['rota_nome']??'—',0,16))?></td>
        <td><?=htmlspecialchars(mb_substr($m['motorista_nome']??'—',0,13))?></td>
        <td style="text-align:center;color:#2563eb;font-weight:600"><?=$m['total_entregas']?></td>
        <td style="text-align:center;color:<?=$m['total_divergencias']>0?'#dc2626':'#9ca3af'?>;font-weight:<?=$m['total_divergencias']>0?'700':'400'?>"><?=$m['total_divergencias']?></td>
        <td style="text-align:center;color:<?=$c?>;font-weight:900"><?=$p?>%</td>
        <td style="text-align:right">R$ <?=number_format($m['valor_total']??0,0,',','.')?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<div style="margin-top:28px;padding-top:10px;border-top:1px solid #e5e7eb;text-align:center;color:#9ca3af;font-size:10px">
    <?=htmlspecialchars($app_name)?> · Relatório OTIF · <?=$di_label?> a <?=$df_label?> · <?=$gerado_em?> · Uso interno
</div>

</body>
</html>