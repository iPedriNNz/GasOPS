<?php
require_once 'includes/config.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php'); exit;
}

$formato = $_GET['formato'] ?? 'csv';

// ── Dados ─────────────────────────────────────────────────────
// Stats históricos
$stats = $pdo->query("
    SELECT data_ref, total, entregues, atrasados, em_rota, agendado_vendedor, agendado_expedicao
    FROM pedidos_stats ORDER BY data_ref DESC LIMIT 90
")->fetchAll();

// Contadores ao vivo
$ao_vivo = [
    'total'              => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE arquivado=0")->fetchColumn(),
    'entregues'          => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE status='entregue' AND arquivado=0")->fetchColumn(),
    'atrasados'          => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE data_fechamento<=CURDATE() AND status NOT IN('em_rota','entregue') AND arquivado=0")->fetchColumn(),
    'em_rota'            => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE status='em_rota' AND arquivado=0")->fetchColumn(),
    'agendado_vendedor'  => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE status='agendado_vendedor' AND arquivado=0")->fetchColumn(),
    'agendado_expedicao' => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE status='agendado_expedicao' AND arquivado=0")->fetchColumn(),
    'arquivados'         => $pdo->query("SELECT COUNT(*) FROM pedidos WHERE arquivado=1")->fetchColumn(),
];

// Totais acumulados do histórico
$totais = $pdo->query("SELECT SUM(total) AS t, SUM(entregues) AS e FROM pedidos_stats")->fetch();

// Ranking de vendedores
$ranking = $pdo->query("
    SELECT u.nome, u.apelido,
           COUNT(p.id) AS total,
           SUM(p.status='entregue') AS entregues,
           SUM(p.data_fechamento<=CURDATE() AND p.status NOT IN('em_rota','entregue')) AS atrasados
    FROM usuarios u
    LEFT JOIN pedidos p ON p.vendedor_id=u.id AND p.arquivado=0
    WHERE u.role='vendedor'
    GROUP BY u.id ORDER BY total DESC LIMIT 10
")->fetchAll();

// Atrasados detalhados
$atrasados = $pdo->query("
    SELECT p.numero_pedido, p.cliente_nome, p.data_fechamento, u.nome AS vendedor, r.nome AS rota
    FROM pedidos p
    LEFT JOIN usuarios u ON p.vendedor_id=u.id
    LEFT JOIN rotas r ON p.rota_id=r.id
    WHERE p.data_fechamento<=CURDATE() AND p.status NOT IN('em_rota','entregue') AND p.arquivado=0
    ORDER BY p.data_fechamento ASC LIMIT 20
")->fetchAll();

$name_file = $_SERVER['DOCUMENT_ROOT'] . '/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Agendamentos Gasômetro';
$gerado_em = date('d/m/Y \à\s H:i');

// ════════════════════════════════════════════════════════════
// CSV
// ════════════════════════════════════════════════════════════
if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dashboard_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

    // Resumo atual
    fputcsv($out, ["=== RESUMO ATUAL — {$app_name} — {$gerado_em} ==="], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['Indicador', 'Valor'], ';');
    fputcsv($out, ['Total ativos',              $ao_vivo['total']], ';');
    fputcsv($out, ['Entregues (ativos)',         $ao_vivo['entregues']], ';');
    fputcsv($out, ['Atrasados',                  $ao_vivo['atrasados']], ';');
    fputcsv($out, ['Em Rota',                    $ao_vivo['em_rota']], ';');
    fputcsv($out, ['Agendado Vendedor',          $ao_vivo['agendado_vendedor']], ';');
    fputcsv($out, ['Agendado Expedição',         $ao_vivo['agendado_expedicao']], ';');
    fputcsv($out, ['Arquivados (entregues >7d)', $ao_vivo['arquivados']], ';');
    fputcsv($out, ['Total histórico (acumulado)',$totais['t'] ?? 0], ';');
    fputcsv($out, ['Entregues histórico',        $totais['e'] ?? 0], ';');

    // Ranking
    fputcsv($out, [], ';');
    fputcsv($out, ["=== RANKING DE VENDEDORES ==="], ';');
    fputcsv($out, ['Vendedor', 'Total Pedidos', 'Entregues', 'Atrasados'], ';');
    foreach ($ranking as $r) {
        fputcsv($out, [
            $r['apelido'] ?: $r['nome'],
            $r['total'], $r['entregues'], $r['atrasados']
        ], ';');
    }

    // Atrasados
    if (!empty($atrasados)) {
        fputcsv($out, [], ';');
        fputcsv($out, ["=== PEDIDOS ATRASADOS ==="], ';');
        fputcsv($out, ['Nº Pedido', 'Cliente', 'Vendedor', 'Rota', 'Data Prevista', 'Dias de Atraso'], ';');
        foreach ($atrasados as $a) {
            $dias = (int)floor((time() - strtotime($a['data_fechamento'])) / 86400);
            fputcsv($out, [
                $a['numero_pedido'], $a['cliente_nome'], $a['vendedor'], $a['rota'],
                date('d/m/Y', strtotime($a['data_fechamento'])), $dias . ' dias'
            ], ';');
        }
    }

    // Histórico diário
    if (!empty($stats)) {
        fputcsv($out, [], ';');
        fputcsv($out, ["=== HISTÓRICO DIÁRIO (últimos 90 dias) ==="], ';');
        fputcsv($out, ['Data', 'Total', 'Entregues', 'Atrasados', 'Em Rota', 'Ag. Vendedor', 'Ag. Expedição'], ';');
        foreach (array_reverse($stats) as $s) {
            fputcsv($out, [
                date('d/m/Y', strtotime($s['data_ref'])),
                $s['total'], $s['entregues'], $s['atrasados'],
                $s['em_rota'], $s['agendado_vendedor'], $s['agendado_expedicao']
            ], ';');
        }
    }

    fclose($out); exit;
}

// ════════════════════════════════════════════════════════════
// PDF (HTML → print)
// ════════════════════════════════════════════════════════════
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Relatório Dashboard — <?= htmlspecialchars($app_name) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * { font-family: Arial, sans-serif; }
        body { background: white; color: #1f2937; margin: 0; padding: 0; }
        @media print {
            .no-print { display: none !important; }
            .page-break { page-break-before: always; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
    </style>
</head>
<body class="p-8 max-w-4xl mx-auto">

    <!-- Botão imprimir -->
    <div class="no-print mb-6 flex gap-3">
        <button onclick="window.print()"
                class="bg-orange-500 hover:bg-orange-400 text-white px-6 py-3 rounded-xl font-bold text-sm flex items-center gap-2">
            🖨️ Imprimir / Salvar como PDF
        </button>
        <a href="dashboard.php"
           class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-6 py-3 rounded-xl font-bold text-sm flex items-center gap-2">
            ← Voltar ao Dashboard
        </a>
    </div>

    <!-- Cabeçalho -->
    <div class="border-b-4 border-orange-500 pb-6 mb-8">
        <div class="flex justify-between items-end">
            <div>
                <h1 class="text-3xl font-black text-orange-500"><?= htmlspecialchars($app_name) ?></h1>
                <p class="text-gray-500 text-sm mt-1">Relatório do Dashboard — gerado em <?= $gerado_em ?></p>
            </div>
            <div class="text-right">
                <p class="text-xs text-gray-400">Gerado por</p>
                <p class="font-bold text-gray-700"><?= htmlspecialchars($_SESSION['nome']) ?></p>
                <p class="text-xs text-gray-400"><?= ucfirst($_SESSION['role']) ?></p>
            </div>
        </div>
    </div>

    <!-- Contadores -->
    <h2 class="text-lg font-black text-gray-700 mb-4 uppercase tracking-wide">📊 Situação Atual</h2>
    <div class="grid grid-cols-4 gap-4 mb-8">
        <?php
        $cards = [
            ['Total Ativos',       $ao_vivo['total'],              '#f97316', '#fff7ed'],
            ['Entregues',          $ao_vivo['entregues'],          '#16a34a', '#f0fdf4'],
            ['Atrasados',          $ao_vivo['atrasados'],          '#dc2626', '#fef2f2'],
            ['Em Rota',            $ao_vivo['em_rota'],            '#7c3aed', '#f5f3ff'],
            ['Ag. Vendedor',       $ao_vivo['agendado_vendedor'],  '#d97706', '#fffbeb'],
            ['Ag. Expedição',      $ao_vivo['agendado_expedicao'], '#2563eb', '#eff6ff'],
            ['Arquivados',         $ao_vivo['arquivados'],         '#6b7280', '#f9fafb'],
            ['Total Histórico',    $totais['t'] ?? 0,              '#059669', '#ecfdf5'],
        ];
        foreach ($cards as [$lbl, $val, $cor, $bg]): ?>
            <div class="card text-center" style="background:<?= $bg ?>; border-color:<?= $cor ?>33">
                <p style="color:<?= $cor ?>; font-size:28px; font-weight:900; margin:0"><?= number_format((int)$val) ?></p>
                <p style="color:#6b7280; font-size:11px; margin:4px 0 0"><?= $lbl ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Ranking de vendedores -->
    <?php if (!empty($ranking)): ?>
    <h2 class="text-lg font-black text-gray-700 mb-4 uppercase tracking-wide">🏆 Ranking de Vendedores</h2>
    <table class="w-full border-collapse mb-8 text-sm">
        <thead>
            <tr style="background:#1f2937; color:white">
                <th class="p-3 text-left rounded-tl-lg">#</th>
                <th class="p-3 text-left">Vendedor</th>
                <th class="p-3 text-center">Total</th>
                <th class="p-3 text-center">Entregues</th>
                <th class="p-3 text-center">Atrasados</th>
                <th class="p-3 text-center rounded-tr-lg">Taxa Entrega</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($ranking as $i => $v):
                $taxa = $v['total'] > 0 ? round(($v['entregues'] / $v['total']) * 100) : 0;
                $medals = ['🥇','🥈','🥉'];
                $bg = $i % 2 === 0 ? '#f9fafb' : 'white'; ?>
                <tr style="background:<?= $bg ?>">
                    <td class="p-3 font-bold text-center"><?= $medals[$i] ?? ($i+1).'º' ?></td>
                    <td class="p-3 font-semibold"><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></td>
                    <td class="p-3 text-center font-bold"><?= $v['total'] ?></td>
                    <td class="p-3 text-center" style="color:#16a34a; font-weight:700"><?= $v['entregues'] ?></td>
                    <td class="p-3 text-center" style="color:<?= $v['atrasados'] > 0 ? '#dc2626' : '#6b7280' ?>; font-weight:700">
                        <?= $v['atrasados'] > 0 ? $v['atrasados'] : '—' ?>
                    </td>
                    <td class="p-3 text-center">
                        <span style="background:<?= $taxa >= 80 ? '#16a34a' : ($taxa >= 50 ? '#d97706' : '#dc2626') ?>; color:white"
                              class="badge"><?= $taxa ?>%</span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <!-- Atrasados -->
    <?php if (!empty($atrasados)): ?>
    <h2 class="text-lg font-black text-gray-700 mb-4 uppercase tracking-wide">⚠️ Pedidos Atrasados</h2>
    <table class="w-full border-collapse mb-8 text-sm">
        <thead>
            <tr style="background:#7f1d1d; color:white">
                <th class="p-3 text-left rounded-tl-lg">Nº Pedido</th>
                <th class="p-3 text-left">Cliente</th>
                <th class="p-3 text-left">Vendedor</th>
                <th class="p-3 text-left">Rota</th>
                <th class="p-3 text-center">Data Prevista</th>
                <th class="p-3 text-center rounded-tr-lg">Atraso</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($atrasados as $i => $a):
                $dias = (int)floor((time() - strtotime($a['data_fechamento'])) / 86400);
                $bg = $i % 2 === 0 ? '#fff1f2' : 'white'; ?>
                <tr style="background:<?= $bg ?>">
                    <td class="p-3 font-bold">#<?= htmlspecialchars($a['numero_pedido']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($a['cliente_nome']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($a['vendedor'] ?? '—') ?></td>
                    <td class="p-3"><?= htmlspecialchars($a['rota'] ?? '—') ?></td>
                    <td class="p-3 text-center"><?= date('d/m/Y', strtotime($a['data_fechamento'])) ?></td>
                    <td class="p-3 text-center">
                        <span class="badge" style="background:#dc2626;color:white"><?= $dias ?>d</span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <!-- Histórico diário -->
    <?php if (!empty($stats)): ?>
    <div class="page-break"></div>
    <h2 class="text-lg font-black text-gray-700 mb-4 uppercase tracking-wide mt-8">📅 Histórico Diário (últimos 90 dias)</h2>
    <table class="w-full border-collapse text-sm">
        <thead>
            <tr style="background:#1f2937; color:white">
                <th class="p-2 text-left">Data</th>
                <th class="p-2 text-center">Total</th>
                <th class="p-2 text-center" style="color:#86efac">Entregues</th>
                <th class="p-2 text-center" style="color:#fca5a5">Atrasados</th>
                <th class="p-2 text-center" style="color:#c4b5fd">Em Rota</th>
                <th class="p-2 text-center" style="color:#fde68a">Ag. Vendedor</th>
                <th class="p-2 text-center" style="color:#93c5fd">Ag. Expedição</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach (array_reverse($stats) as $i => $s): ?>
                <tr style="background:<?= $i % 2 === 0 ? '#f9fafb' : 'white' ?>">
                    <td class="p-2 font-medium"><?= date('d/m/Y', strtotime($s['data_ref'])) ?></td>
                    <td class="p-2 text-center font-bold"><?= $s['total'] ?></td>
                    <td class="p-2 text-center" style="color:#16a34a; font-weight:700"><?= $s['entregues'] ?></td>
                    <td class="p-2 text-center" style="color:<?= $s['atrasados'] > 0 ? '#dc2626' : '#9ca3af' ?>; font-weight:<?= $s['atrasados'] > 0 ? '700' : '400' ?>"><?= $s['atrasados'] ?: '—' ?></td>
                    <td class="p-2 text-center"><?= $s['em_rota'] ?></td>
                    <td class="p-2 text-center"><?= $s['agendado_vendedor'] ?></td>
                    <td class="p-2 text-center"><?= $s['agendado_expedicao'] ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="mt-10 pt-4 border-t border-gray-200 text-center text-xs text-gray-400">
        <?= htmlspecialchars($app_name) ?> · Relatório gerado em <?= $gerado_em ?> · Uso interno
    </div>
</body>
</html>
