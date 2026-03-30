<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}

$modo     = $_GET['modo'] ?? 'dia';
$data_sel = $_GET['data'] ?? date('Y-m-d');
$data_ini = $_GET['ini']  ?? date('Y-m-d');
$data_fim = $_GET['fim']  ?? date('Y-m-d');
// Valida datas do período
if ($data_fim < $data_ini) $data_fim = $data_ini;
$data_ant = date('Y-m-d', strtotime($data_sel . ' -1 day'));
$data_prx = date('Y-m-d', strtotime($data_sel . ' +1 day'));
$data_fmt = date('d/m/Y', strtotime($data_sel));
$is_hoje  = $data_sel === date('Y-m-d');
// Unifica modo
$q_ini = $modo === 'periodo' ? $data_ini : $data_sel;
$q_fim = $modo === 'periodo' ? $data_fim : $data_sel;

// ── Pedidos do dia ────────────────────────────────────────────
$ped = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status='entregue') AS entregues,
        SUM(status='em_rota') AS em_rota,
        SUM(status='agendado_expedicao') AS ag_exped,
        SUM(status='agendado_vendedor') AS ag_vend,
        SUM(data_fechamento<=? AND status NOT IN('em_rota','entregue') AND arquivado=0) AS atrasados
    FROM pedidos
    WHERE DATE(data_cadastro) BETWEEN ? AND ? AND arquivado=0
");
$ped->execute([$data_sel, $q_ini, $q_fim]);
$p = $ped->fetch();

// ── Cancelamentos/Devoluções do dia ───────────────────────────
$canc = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(tipo='cancelamento') AS cancelamentos,
        SUM(tipo IN('devolucao_total','devolucao_parcial')) AS devolucoes,
        SUM(status='aguardando_liberacao') AS aguardando,
        SUM(status='aprovado') AS aprovados,
        SUM(status='cancelado') AS cancelados,
        SUM(status='devolvido') AS devolvidos,
        SUM(status='rejeitado') AS rejeitados,
        COALESCE(SUM(CASE WHEN status IN('cancelado','devolvido') THEN valor_pedido ELSE 0 END),0) AS valor_total,
        COALESCE(SUM(CASE WHEN tipo='cancelamento' AND status='cancelado' THEN valor_pedido ELSE 0 END),0) AS valor_cancelado,
        COALESCE(SUM(CASE WHEN tipo IN('devolucao_total','devolucao_parcial') AND status='devolvido' THEN valor_pedido ELSE 0 END),0) AS valor_devolvido
    FROM cancelamentos
    WHERE DATE(data_cadastro) BETWEEN ? AND ? AND arquivado=0
");
$canc->execute([$q_ini, $q_fim]);
$c = $canc->fetch();

// ── Por vendedor (cancelamentos do dia) ───────────────────────
$por_vendedor = $pdo->prepare("
    SELECT
        COALESCE(u.apelido, u.nome, ca.vendedor_nome_manual, '—') AS vendedor,
        COUNT(*) AS total,
        SUM(ca.tipo='cancelamento') AS cancelamentos,
        SUM(ca.tipo IN('devolucao_total','devolucao_parcial')) AS devolucoes,
        COALESCE(SUM(CASE WHEN ca.status IN('cancelado','devolvido') THEN ca.valor_pedido ELSE 0 END),0) AS valor
    FROM cancelamentos ca
    LEFT JOIN usuarios u ON ca.vendedor_id=u.id
    WHERE DATE(ca.data_cadastro) BETWEEN ? AND ? AND ca.arquivado=0
    GROUP BY COALESCE(u.id, ca.vendedor_nome_manual)
    ORDER BY total DESC
");
$por_vendedor->execute([$q_ini, $q_fim]);
$por_vendedor = $por_vendedor->fetchAll();

// ── Registros detalhados do dia ───────────────────────────────
$detalhes = $pdo->prepare("
    SELECT ca.*, m.nome AS motivo_nome,
           COALESCE(u.nome, ca.vendedor_nome_manual, '—') AS vendedor_nome
    FROM cancelamentos ca
    LEFT JOIN usuarios u ON ca.vendedor_id=u.id
    LEFT JOIN motivos_cancelamento m ON ca.motivo_id=m.id
    WHERE DATE(ca.data_cadastro) BETWEEN ? AND ? AND ca.arquivado=0
    ORDER BY ca.data_cadastro DESC
");
$detalhes->execute([$q_ini, $q_fim]);
$detalhes = $detalhes->fetchAll();

$tipo_labels   = ['cancelamento'=>'Cancelamento','devolucao_total'=>'Dev. Total','devolucao_parcial'=>'Dev. Parcial'];
$status_labels = ['aguardando_liberacao'=>'Aguardando','aprovado'=>'Aprovado','cancelado'=>'Cancelado','devolvido'=>'Devolvido','rejeitado'=>'Rejeitado'];
$status_cls    = ['aguardando_liberacao'=>'bg-yellow-600','aprovado'=>'bg-blue-600','cancelado'=>'bg-red-600','devolvido'=>'bg-green-600','rejeitado'=>'bg-gray-600'];
?>
<?php include 'includes/header.php'; ?>

<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <div class="flex items-center gap-3">
        <a href="cancelamentos.php" class="text-gray-400 hover:text-white"><i class="fas fa-arrow-left"></i></a>
        <h1 class="text-3xl font-bold text-[var(--primary)]">Relatório Diário</h1>
        <?php if ($is_hoje): ?>
            <span class="bg-green-700/40 text-green-400 text-xs px-3 py-1 rounded-full font-bold border border-green-700">HOJE</span>
        <?php endif; ?>
    </div>
    <div class="flex gap-3">
        <a href="?data=<?= $data_sel ?>&exportar=csv"
           class="bg-green-700 hover:bg-green-600 px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-file-csv"></i> CSV
        </a>
        <a href="?data=<?= $data_sel ?>&exportar=pdf" target="_blank"
           class="bg-red-700 hover:bg-red-600 px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
    </div>
</div>

<!-- Navegação de data / período -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 mb-8" x-data="{ modo: '<?= $modo ?>' }">
    <!-- Toggle modo -->
    <div class="flex gap-2 mb-4">
        <button type="button" @click="modo='dia'"
                :class="modo==='dia' ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 text-gray-300 hover:bg-gray-600'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition">
            <i class="fas fa-calendar-day mr-1"></i>Dia específico
        </button>
        <button type="button" @click="modo='periodo'"
                :class="modo==='periodo' ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 text-gray-300 hover:bg-gray-600'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition">
            <i class="fas fa-calendar-week mr-1"></i>Período
        </button>
    </div>
    <!-- Dia específico -->
    <div x-show="modo==='dia'" class="flex items-center gap-3">
        <a href="?modo=dia&data=<?= $data_ant ?>"
           class="bg-gray-700 hover:bg-gray-600 px-4 py-2.5 rounded-xl text-sm font-bold transition">
            <i class="fas fa-chevron-left"></i>
        </a>
        <form method="GET" class="flex flex-1 items-center gap-2 justify-center">
            <input type="hidden" name="modo" value="dia">
            <input type="date" name="data" value="<?= $data_sel ?>"
                   class="bg-gray-700 border border-gray-600 rounded-xl px-4 py-2.5 text-sm focus:border-[var(--primary)] focus:outline-none">
            <button type="submit" class="btn-primary px-4 py-2.5 rounded-xl text-sm font-bold hover:opacity-90">
                <i class="fas fa-search"></i>
            </button>
        </form>
        <a href="?modo=dia&data=<?= $data_prx ?>" <?= $data_prx > date('Y-m-d') ? 'style="opacity:.3;pointer-events:none"' : '' ?>
           class="bg-gray-700 hover:bg-gray-600 px-4 py-2.5 rounded-xl text-sm font-bold transition">
            <i class="fas fa-chevron-right"></i>
        </a>
    </div>
    <!-- Período -->
    <div x-show="modo==='periodo'">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <input type="hidden" name="modo" value="periodo">
            <div class="flex items-center gap-2">
                <label class="text-gray-400 text-sm">De</label>
                <input type="date" name="ini" value="<?= $data_ini ?>"
                       class="bg-gray-700 border border-gray-600 rounded-xl px-4 py-2.5 text-sm focus:border-[var(--primary)] focus:outline-none">
            </div>
            <div class="flex items-center gap-2">
                <label class="text-gray-400 text-sm">até</label>
                <input type="date" name="fim" value="<?= $data_fim ?>" max="<?= date('Y-m-d') ?>"
                       class="bg-gray-700 border border-gray-600 rounded-xl px-4 py-2.5 text-sm focus:border-[var(--primary)] focus:outline-none">
            </div>
            <button type="submit" class="btn-primary px-5 py-2.5 rounded-xl text-sm font-bold hover:opacity-90">
                <i class="fas fa-search mr-1"></i>Filtrar
            </button>
            <!-- Atalhos rápidos -->
            <div class="flex gap-2 flex-wrap">
                <?php
                $atalhos = [
                    'Hoje'     => [date('Y-m-d'), date('Y-m-d')],
                    '7 dias'   => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
                    'Mês atual'=> [date('Y-m-01'), date('Y-m-d')],
                ];
                foreach ($atalhos as $label => [$ai, $af]):
                ?>
                    <a href="?modo=periodo&ini=<?= $ai ?>&fim=<?= $af ?>"
                       class="bg-gray-600 hover:bg-gray-500 px-3 py-2 rounded-lg text-xs font-medium transition
                              <?= ($data_ini===$ai && $data_fim===$af) ? 'ring-2 ring-[var(--primary)]' : '' ?>">
                        <?= $label ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </form>
    </div>
    <!-- Label período ativo -->
    <?php if ($modo === 'periodo'): ?>
        <p class="text-gray-400 text-xs mt-3">
            Período: <strong class="text-white"><?= date('d/m/Y', strtotime($q_ini)) ?> — <?= date('d/m/Y', strtotime($q_fim)) ?></strong>
        </p>
    <?php else: ?>
        <p class="text-gray-400 text-xs mt-3"><?= $data_fmt ?><?= $is_hoje ? ' — Hoje' : '' ?></p>
    <?php endif; ?>
</div>

<!-- Seção Pedidos -->
<h2 class="text-lg font-bold mb-4 flex items-center gap-2">
    <i class="fas fa-truck text-[var(--primary)]"></i> Pedidos do Dia
</h2>
<div class="grid grid-cols-3 sm:grid-cols-6 gap-3 mb-8">
    <?php
    $pcards = [
        ['Total',       $p['total'],    'text-white',      'fa-list'],
        ['Entregues',   $p['entregues'],'text-green-400',  'fa-check-circle'],
        ['Em Rota',     $p['em_rota'],  'text-purple-400', 'fa-truck'],
        ['Ag. Exped.',  $p['ag_exped'], 'text-blue-400',   'fa-box'],
        ['Ag. Vendedor',$p['ag_vend'],  'text-yellow-400', 'fa-file-pen'],
        ['Atrasados',   $p['atrasados'],'text-red-400',    'fa-circle-exclamation'],
    ];
    foreach ($pcards as [$lbl,$val,$cor,$ico]): ?>
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 text-center">
            <i class="fas <?= $ico ?> <?= $cor ?> text-xl mb-1"></i>
            <p class="text-2xl font-bold <?= $cor ?>"><?= $val ?></p>
            <p class="text-gray-500 text-xs mt-0.5"><?= $lbl ?></p>
        </div>
    <?php endforeach; ?>
</div>

<!-- Seção Cancelamentos -->
<h2 class="text-lg font-bold mb-4 flex items-center gap-2">
    <i class="fas fa-ban text-red-400"></i> Cancelamentos e Devoluções do Dia
</h2>

<?php if ($c['total'] == 0): ?>
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-10 text-center mb-8">
        <i class="fas fa-circle-check text-green-400 text-4xl mb-3"></i>
        <p class="text-gray-400">Nenhum cancelamento ou devolução neste dia.</p>
    </div>
<?php else: ?>
    <!-- Contadores -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
        <?php
        $ccards = [
            ['Cancelamentos', $c['cancelamentos'], 'text-red-400',   'fa-ban'],
            ['Devoluções',    $c['devolucoes'],    'text-blue-400',  'fa-rotate-left'],
            ['Aguardando',    $c['aguardando'],    'text-yellow-400','fa-clock'],
            ['Finalizados',   (int)$c['cancelados']+(int)$c['devolvidos'], 'text-green-400','fa-check-double'],
        ];
        foreach ($ccards as [$lbl,$val,$cor,$ico]): ?>
            <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 text-center">
                <i class="fas <?= $ico ?> <?= $cor ?> text-xl mb-1"></i>
                <p class="text-2xl font-bold <?= $cor ?>"><?= $val ?></p>
                <p class="text-gray-500 text-xs"><?= $lbl ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Valores -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <?php
        $valores = [
            ['Valor Total Finalizado', $c['valor_total'],    'text-white'],
            ['Valor Cancelado',        $c['valor_cancelado'],'text-red-400'],
            ['Valor Devolvido',        $c['valor_devolvido'],'text-blue-400'],
        ];
        foreach ($valores as [$lbl,$val,$cor]): ?>
            <div class="bg-gray-800 border border-gray-700 rounded-xl px-5 py-4 flex items-center gap-3">
                <i class="fas fa-dollar-sign text-2xl text-gray-600"></i>
                <div>
                    <p class="text-gray-400 text-xs"><?= $lbl ?></p>
                    <p class="text-lg font-bold <?= $cor ?>">R$ <?= number_format((float)$val,2,',','.') ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Por vendedor -->
    <?php if (!empty($por_vendedor)): ?>
        <h3 class="font-bold text-gray-300 mb-3 text-sm uppercase tracking-wide">Por Vendedor</h3>
        <div class="bg-gray-800 rounded-2xl border border-gray-700 mb-6 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-700/60">
                    <tr>
                        <th class="p-4 text-left text-gray-400 font-medium">Vendedor</th>
                        <th class="p-4 text-center text-gray-400 font-medium">Total</th>
                        <th class="p-4 text-center text-red-400 font-medium">Cancelamentos</th>
                        <th class="p-4 text-center text-blue-400 font-medium">Devoluções</th>
                        <th class="p-4 text-right text-green-400 font-medium">Valor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-700">
                    <?php foreach ($por_vendedor as $v): ?>
                        <tr class="hover:bg-gray-700/30 transition">
                            <td class="p-4 font-medium"><?= htmlspecialchars($v['vendedor']) ?></td>
                            <td class="p-4 text-center font-bold"><?= $v['total'] ?></td>
                            <td class="p-4 text-center text-red-400 font-bold"><?= $v['cancelamentos'] ?></td>
                            <td class="p-4 text-center text-blue-400 font-bold"><?= $v['devolucoes'] ?></td>
                            <td class="p-4 text-right text-green-400 font-medium">
                                <?= $v['valor'] > 0 ? 'R$ '.number_format($v['valor'],2,',','.') : '—' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- Registros detalhados -->
    <h3 class="font-bold text-gray-300 mb-3 text-sm uppercase tracking-wide">Registros Detalhados (<?= count($detalhes) ?>)</h3>
    <div class="space-y-3">
        <?php foreach ($detalhes as $d):
            $motivo_exib = $d['motivo_nome'] ?? ($d['motivo_outro'] ? "Outro: {$d['motivo_outro']}" : '—');
            $tipo_lbl    = $tipo_labels[$d['tipo']] ?? $d['tipo'];
            $st_lbl      = $status_labels[$d['status']] ?? $d['status'];
            $st_cls      = $status_cls[$d['status']] ?? 'bg-gray-600';
        ?>
            <a href="detalhes_cancelamento.php?id=<?= $d['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
               class="block bg-gray-800 border border-gray-700 hover:border-[var(--primary)] rounded-xl p-4 transition">
                <div class="flex justify-between items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap mb-1">
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full
                                <?= $d['tipo']==='cancelamento' ? 'bg-red-700' : ($d['tipo']==='devolucao_total' ? 'bg-blue-700' : 'bg-purple-700') ?> text-white">
                                <?= $tipo_lbl ?>
                            </span>
                            <span class="text-xs font-bold px-2 py-0.5 rounded-full <?= $st_cls ?> text-white">
                                <?= $st_lbl ?>
                            </span>
                        </div>
                        <p class="font-bold text-sm">#<?= htmlspecialchars($d['numero_pedido']) ?> — <?= htmlspecialchars($d['cliente_nome']) ?></p>
                        <p class="text-gray-400 text-xs mt-0.5 flex flex-wrap gap-x-3">
                            <span><i class="fas fa-user mr-1"></i><?= htmlspecialchars($d['vendedor_nome']) ?></span>
                            <span><i class="fas fa-tag mr-1"></i><?= htmlspecialchars($motivo_exib) ?></span>
                            <?php if ($d['valor_pedido'] > 0): ?>
                                <span class="text-green-400">R$ <?= number_format($d['valor_pedido'],2,',','.') ?></span>
                            <?php endif; ?>
                            <span class="text-gray-600"><?= date('H:i', strtotime($d['data_cadastro'])) ?></span>
                        </p>
                    </div>
                    <i class="fas fa-chevron-right text-gray-600 text-sm mt-1"></i>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
// ── Exportação CSV ────────────────────────────────────────────
if (isset($_GET['exportar']) && $_GET['exportar'] === 'csv'):
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="relatorio_' . str_replace('-','',$data_sel) . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ["=== Relatório Diário — {$data_fmt} ==="], ';');
    fputcsv($out, [], ';');
    // Pedidos
    fputcsv($out, ['PEDIDOS DO DIA'], ';');
    fputcsv($out, ['Total','Entregues','Em Rota','Ag. Expedição','Ag. Vendedor','Atrasados'], ';');
    fputcsv($out, [$p['total'],$p['entregues'],$p['em_rota'],$p['ag_exped'],$p['ag_vend'],$p['atrasados']], ';');
    fputcsv($out, [], ';');
    // Cancelamentos resumo
    fputcsv($out, ['CANCELAMENTOS E DEVOLUÇÕES'], ';');
    fputcsv($out, ['Total','Cancelamentos','Devoluções','Aguardando','Finalizados','Valor Total','Valor Cancelado','Valor Devolvido'], ';');
    fputcsv($out, [
        $c['total'],$c['cancelamentos'],$c['devolucoes'],$c['aguardando'],
        (int)$c['cancelados']+(int)$c['devolvidos'],
        'R$ '.number_format($c['valor_total'],2,',','.'),
        'R$ '.number_format($c['valor_cancelado'],2,',','.'),
        'R$ '.number_format($c['valor_devolvido'],2,',','.'),
    ], ';');
    fputcsv($out, [], ';');
    // Por vendedor
    if (!empty($por_vendedor)) {
        fputcsv($out, ['POR VENDEDOR'], ';');
        fputcsv($out, ['Vendedor','Total','Cancelamentos','Devoluções','Valor'], ';');
        foreach ($por_vendedor as $v) {
            fputcsv($out, [$v['vendedor'],$v['total'],$v['cancelamentos'],$v['devolucoes'],'R$ '.number_format($v['valor'],2,',','.')], ';');
        }
        fputcsv($out, [], ';');
    }
    // Detalhes
    if (!empty($detalhes)) {
        fputcsv($out, ['REGISTROS DETALHADOS'], ';');
        fputcsv($out, ['Tipo','Status','Nº Pedido','Cliente','Vendedor','Valor','Motivo','Hora'], ';');
        foreach ($detalhes as $d) {
            $motivo_exib = $d['motivo_nome'] ?? ($d['motivo_outro'] ? "Outro: {$d['motivo_outro']}" : '—');
            fputcsv($out, [
                $tipo_labels[$d['tipo']]??$d['tipo'],
                $status_labels[$d['status']]??$d['status'],
                $d['numero_pedido'],$d['cliente_nome'],$d['vendedor_nome'],
                $d['valor_pedido']>0 ? 'R$ '.number_format($d['valor_pedido'],2,',','.') : '',
                $motivo_exib,
                date('H:i',strtotime($d['data_cadastro']))
            ], ';');
        }
    }
    fclose($out);
    exit;
endif;

// ── Exportação PDF ────────────────────────────────────────────
if (isset($_GET['exportar']) && $_GET['exportar'] === 'pdf'):
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Relatório <?= $data_fmt ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * { font-family: Arial, sans-serif; }
        body { background: white; color: #1f2937; }
        @media print {
            .no-print { display:none !important; }
            body { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
        }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 12px; font-size: 12px; }
        thead tr { background: #1f2937; color: white; }
    </style>
</head>
<body class="p-8 max-w-4xl mx-auto">
    <div class="no-print mb-6 flex gap-3">
        <button onclick="window.print()" class="bg-orange-500 text-white px-6 py-3 rounded-xl font-bold text-sm">
            🖨️ Imprimir / Salvar PDF
        </button>
        <a href="relatorio_diario.php?data=<?= $data_sel ?>" class="bg-gray-200 text-gray-700 px-6 py-3 rounded-xl font-bold text-sm">
            ← Voltar
        </a>
    </div>
    <div class="border-b-4 border-orange-500 pb-4 mb-6">
        <h1 class="text-2xl font-black text-orange-500">Relatório Diário — <?= $data_fmt ?></h1>
        <p class="text-gray-500 text-sm">Gerado em <?= date('d/m/Y H:i') ?> por <?= htmlspecialchars($_SESSION['nome']) ?></p>
    </div>
    <!-- Pedidos -->
    <h2 class="font-black text-gray-700 mb-2 uppercase text-sm">📦 Pedidos</h2>
    <table class="mb-6"><thead><tr>
        <th>Total</th><th>Entregues</th><th>Em Rota</th><th>Ag. Exped.</th><th>Ag. Vendedor</th><th>Atrasados</th>
    </tr></thead><tbody><tr style="text-align:center;background:#f9fafb">
        <td><?= $p['total'] ?></td><td style="color:#16a34a;font-weight:700"><?= $p['entregues'] ?></td>
        <td><?= $p['em_rota'] ?></td><td><?= $p['ag_exped'] ?></td><td><?= $p['ag_vend'] ?></td>
        <td style="color:<?= $p['atrasados']>0?'#dc2626':'#6b7280' ?>;font-weight:700"><?= $p['atrasados'] ?></td>
    </tr></tbody></table>
    <!-- Cancelamentos resumo -->
    <h2 class="font-black text-gray-700 mb-2 uppercase text-sm">🚫 Cancelamentos e Devoluções</h2>
    <table class="mb-4"><thead><tr>
        <th>Total</th><th>Cancelamentos</th><th>Devoluções</th><th>Aguardando</th><th>Finalizados</th><th>Valor Total</th>
    </tr></thead><tbody><tr style="text-align:center;background:#f9fafb">
        <td><?= $c['total'] ?></td>
        <td style="color:#dc2626;font-weight:700"><?= $c['cancelamentos'] ?></td>
        <td style="color:#2563eb;font-weight:700"><?= $c['devolucoes'] ?></td>
        <td style="color:#d97706;font-weight:700"><?= $c['aguardando'] ?></td>
        <td style="color:#16a34a;font-weight:700"><?= (int)$c['cancelados']+(int)$c['devolvidos'] ?></td>
        <td style="font-weight:700">R$ <?= number_format($c['valor_total'],2,',','.') ?></td>
    </tr></tbody></table>
    <!-- Por vendedor -->
    <?php if (!empty($por_vendedor)): ?>
    <h2 class="font-black text-gray-700 mb-2 uppercase text-sm mt-6">👤 Por Vendedor</h2>
    <table class="mb-6"><thead><tr>
        <th>Vendedor</th><th>Total</th><th>Cancelamentos</th><th>Devoluções</th><th>Valor</th>
    </tr></thead><tbody>
        <?php foreach ($por_vendedor as $i=>$v): ?>
        <tr style="background:<?= $i%2?'white':'#f9fafb' ?>;text-align:center">
            <td style="text-align:left;font-weight:600"><?= htmlspecialchars($v['vendedor']) ?></td>
            <td><?= $v['total'] ?></td>
            <td style="color:#dc2626;font-weight:700"><?= $v['cancelamentos'] ?></td>
            <td style="color:#2563eb;font-weight:700"><?= $v['devolucoes'] ?></td>
            <td><?= $v['valor']>0?'R$ '.number_format($v['valor'],2,',','.'):'—' ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
    <!-- Detalhes -->
    <?php if (!empty($detalhes)): ?>
    <h2 class="font-black text-gray-700 mb-2 uppercase text-sm mt-6">📋 Detalhes (<?= count($detalhes) ?>)</h2>
    <table><thead><tr>
        <th>Tipo</th><th>Status</th><th>Nº Pedido</th><th>Cliente</th><th>Vendedor</th><th>Valor</th><th>Hora</th>
    </tr></thead><tbody>
        <?php foreach ($detalhes as $i=>$d): ?>
        <tr style="background:<?= $i%2?'white':'#f9fafb' ?>">
            <td><?= $tipo_labels[$d['tipo']]??$d['tipo'] ?></td>
            <td><?= $status_labels[$d['status']]??$d['status'] ?></td>
            <td style="font-weight:700">#<?= htmlspecialchars($d['numero_pedido']) ?></td>
            <td><?= htmlspecialchars($d['cliente_nome']) ?></td>
            <td><?= htmlspecialchars($d['vendedor_nome']) ?></td>
            <td><?= $d['valor_pedido']>0?'R$ '.number_format($d['valor_pedido'],2,',','.'):'—' ?></td>
            <td><?= date('H:i',strtotime($d['data_cadastro'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
    <div class="mt-8 pt-4 border-t border-gray-200 text-center text-xs text-gray-400">
        Relatório Diário <?= $data_fmt ?> · Gerado em <?= date('d/m/Y H:i') ?>
    </div>
</body></html>
<?php exit; endif; ?>

<?php include 'includes/footer.php'; ?>
