<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}

$formato  = $_GET['formato'] ?? 'csv';
$tab      = in_array($_GET['tab'] ?? '', ['cancelamentos','devolucoes']) ? $_GET['tab'] : 'cancelamentos';
$data_ini = $_GET['ini'] ?? date('Y-m-d', strtotime('-30 days'));
$data_fim = $_GET['fim'] ?? date('Y-m-d');
// Compatibilidade retroativa com ?periodo=
if (isset($_GET['periodo']) && !isset($_GET['ini'])) {
    $periodo  = (int)$_GET['periodo'];
    $data_ini = date('Y-m-d', strtotime("-{$periodo} days"));
    $data_fim = date('Y-m-d');
}
$desde = $data_ini; // retrocompat


$name_file = $_SERVER['DOCUMENT_ROOT'] . '/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Agendamentos Gasômetro';
$gerado_em = date('d/m/Y às H:i');
$tab_sql   = $tab === 'devolucoes' ? "tipo IN('devolucao_total','devolucao_parcial')" : "tipo='cancelamento'";
$tab_nome  = $tab === 'devolucoes' ? 'Devoluções' : 'Cancelamentos';

$stmt_geral = $pdo->prepare("SELECT COUNT(*) AS total, SUM(tipo='cancelamento') AS cancelamentos, SUM(tipo IN('devolucao_total','devolucao_parcial')) AS devolucoes, COALESCE(SUM(CASE WHEN status IN('cancelado','devolvido') THEN valor_pedido ELSE 0 END),0) AS valor_total FROM cancelamentos WHERE DATE(data_cadastro) BETWEEN ? AND ? AND arquivado=0");
$stmt_geral->execute([$data_ini, $data_fim]);
$g = $stmt_geral->fetch();

$lista = $pdo->prepare("
    SELECT c.tipo, c.status, c.numero_pedido, c.cliente_nome, u.nome AS vendedor,
           c.valor_pedido, COALESCE(m.nome, c.motivo_outro,'') AS motivo,
           c.observacoes, c.data_cadastro, c.liberado_em, c.finalizado_em
    FROM cancelamentos c
    LEFT JOIN usuarios u ON c.vendedor_id=u.id
    LEFT JOIN motivos_cancelamento m ON c.motivo_id=m.id
    WHERE DATE(c.data_cadastro) BETWEEN ? AND ? AND c.arquivado=0
    ORDER BY c.data_cadastro DESC
");
$lista->execute([$data_ini, $data_fim]);
$lista = $lista->fetchAll();

$ranking = $pdo->prepare("SELECT u.nome, u.apelido, COUNT(c.id) AS total, SUM(c.tipo='cancelamento') AS cancelamentos, COALESCE(SUM(CASE WHEN c.status IN('cancelado','devolvido') THEN c.valor_pedido ELSE 0 END),0) AS valor FROM usuarios u LEFT JOIN cancelamentos c ON c.vendedor_id=u.id AND DATE(c.data_cadastro) BETWEEN ? AND ? AND c.arquivado=0 WHERE u.role='vendedor' GROUP BY u.id HAVING total>0 ORDER BY total DESC");
$ranking->execute([$data_ini, $data_fim]);
$ranking = $ranking->fetchAll();
$tipo_labels   = ['cancelamento'=>'Cancelamento','devolucao_total'=>'Dev. Total','devolucao_parcial'=>'Dev. Parcial'];
$status_labels = ['aguardando_liberacao'=>'Aguardando','aprovado'=>'Aprovado','cancelado'=>'Cancelado','devolvido'=>'Devolvido','rejeitado'=>'Rejeitado'];

// ── CSV ───────────────────────────────────────────────────────
if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cancelamentos_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($out, ["=== {$app_name} — Cancelamentos e Devoluções — Período: últimos {$periodo} dias — {$gerado_em} ==="], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['Resumo',''], ';');
    fputcsv($out, ['Total registros', $g['total']], ';');
    fputcsv($out, ['Cancelamentos',   $g['cancelamentos']], ';');
    fputcsv($out, ['Devoluções',      $g['devolucoes']], ';');
    fputcsv($out, ['Valor total finalizado', 'R$ ' . number_format($g['valor_total'],2,',','.')], ';');

    fputcsv($out, [], ';');
    fputcsv($out, ['=== REGISTROS DETALHADOS ==='], ';');
    fputcsv($out, ['Tipo','Status','Nº Pedido','Cliente','Vendedor','Valor','Motivo','Observações','Cadastrado','Aprovado','Finalizado'], ';');
    foreach ($lista as $r) {
        fputcsv($out, [
            $tipo_labels[$r['tipo']] ?? $r['tipo'],
            $status_labels[$r['status']] ?? $r['status'],
            $r['numero_pedido'], $r['cliente_nome'], $r['vendedor'],
            $r['valor_pedido'] > 0 ? 'R$ '.number_format($r['valor_pedido'],2,',','.') : '',
            $r['motivo'], $r['observacoes'],
            $r['data_cadastro'] ? date('d/m/Y H:i', strtotime($r['data_cadastro'])) : '',
            $r['liberado_em']   ? date('d/m/Y H:i', strtotime($r['liberado_em']))   : '',
            $r['finalizado_em'] ? date('d/m/Y H:i', strtotime($r['finalizado_em'])) : '',
        ], ';');
    }

    fputcsv($out, [], ';');
    fputcsv($out, ['=== RANKING DE VENDEDORES ==='], ';');
    fputcsv($out, ['Vendedor','Total','Cancelamentos','Valor Finalizado'], ';');
    foreach ($ranking as $r) {
        fputcsv($out, [
            $r['apelido'] ?: $r['nome'],
            $r['total'], $r['cancelamentos'],
            'R$ '.number_format($r['valor'],2,',','.')
        ], ';');
    }
    fclose($out); exit;
}

// ── PDF ───────────────────────────────────────────────────────
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Relatório Cancelamentos — <?= htmlspecialchars($app_name) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * { font-family: Arial, sans-serif; }
        body { background: white; color: #1f2937; }
        @media print {
            .no-print { display:none !important; }
            body { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
            .page-break { page-break-before: always; }
        }
    </style>
</head>
<body class="p-8 max-w-5xl mx-auto">
    <div class="no-print mb-6 flex gap-3">
        <button onclick="window.print()"
                class="bg-orange-500 hover:bg-orange-400 text-white px-6 py-3 rounded-xl font-bold text-sm">
            🖨️ Imprimir / Salvar PDF
        </button>
        <a href="dashboard_cancelamentos.php?periodo=<?= $periodo ?>"
           class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-6 py-3 rounded-xl font-bold text-sm">
            ← Voltar
        </a>
    </div>

    <div class="border-b-4 border-orange-500 pb-4 mb-6">
        <h1 class="text-3xl font-black text-orange-500"><?= htmlspecialchars($app_name) ?></h1>
        <p class="text-gray-500 text-sm">Relatório de Cancelamentos e Devoluções · Últimos <?= $periodo ?> dias · <?= $gerado_em ?></p>
    </div>

    <!-- Resumo -->
    <div class="grid grid-cols-4 gap-4 mb-8">
        <?php
        $rcards = [
            ['Total',       $g['total'],          '#f97316','#fff7ed'],
            ['Cancelamentos',$g['cancelamentos'],  '#dc2626','#fef2f2'],
            ['Devoluções',  $g['devolucoes'],      '#2563eb','#eff6ff'],
            ['Valor Total', 'R$ '.number_format($g['valor_total'],2,',','.'), '#16a34a','#f0fdf4'],
        ];
        foreach ($rcards as [$l,$v,$c,$bg]): ?>
            <div style="background:<?= $bg ?>;border:1px solid <?= $c ?>33;border-radius:12px;padding:16px;text-align:center">
                <p style="color:<?= $c ?>;font-size:22px;font-weight:900;margin:0"><?= $v ?></p>
                <p style="color:#6b7280;font-size:11px;margin:4px 0 0"><?= $l ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Ranking -->
    <?php if (!empty($ranking)): ?>
    <h2 class="text-lg font-black text-gray-700 mb-3 uppercase">🏆 Ranking de Vendedores</h2>
    <table class="w-full border-collapse text-sm mb-8">
        <thead><tr style="background:#1f2937;color:white">
            <th class="p-3 text-left">#</th><th class="p-3 text-left">Vendedor</th>
            <th class="p-3 text-center">Total</th><th class="p-3 text-center">Cancelamentos</th>
            <th class="p-3 text-right">Valor Finalizado</th>
        </tr></thead>
        <tbody>
            <?php foreach ($ranking as $i => $v):
                $medals = ['🥇','🥈','🥉']; ?>
                <tr style="background:<?= $i%2===0?'#f9fafb':'white' ?>">
                    <td class="p-3"><?= $medals[$i] ?? ($i+1).'º' ?></td>
                    <td class="p-3 font-semibold"><?= htmlspecialchars($v['apelido']?:$v['nome']) ?></td>
                    <td class="p-3 text-center font-bold"><?= $v['total'] ?></td>
                    <td class="p-3 text-center" style="color:#dc2626;font-weight:700"><?= $v['cancelamentos'] ?></td>
                    <td class="p-3 text-right" style="color:#16a34a;font-weight:700">R$ <?= number_format($v['valor'],2,',','.') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <!-- Registros -->
    <div class="page-break"></div>
    <h2 class="text-lg font-black text-gray-700 mb-3 uppercase mt-6">📋 Registros Detalhados (<?= count($lista) ?>)</h2>
    <table class="w-full border-collapse text-xs">
        <thead><tr style="background:#1f2937;color:white">
            <th class="p-2 text-left">Tipo</th><th class="p-2 text-left">Status</th>
            <th class="p-2 text-left">Nº Pedido</th><th class="p-2 text-left">Cliente</th>
            <th class="p-2 text-left">Vendedor</th><th class="p-2 text-right">Valor</th>
            <th class="p-2 text-left">Motivo</th><th class="p-2 text-center">Data</th>
        </tr></thead>
        <tbody>
            <?php foreach ($lista as $i => $r):
                $cor_tipo = ['cancelamento'=>'#dc2626','devolucao_total'=>'#2563eb','devolucao_parcial'=>'#7c3aed'][$r['tipo']] ?? '#6b7280'; ?>
                <tr style="background:<?= $i%2===0?'#f9fafb':'white' ?>">
                    <td class="p-2"><span style="color:<?= $cor_tipo ?>;font-weight:700"><?= $tipo_labels[$r['tipo']] ?></span></td>
                    <td class="p-2"><?= $status_labels[$r['status']] ?? $r['status'] ?></td>
                    <td class="p-2 font-bold">#<?= htmlspecialchars($r['numero_pedido']) ?></td>
                    <td class="p-2"><?= htmlspecialchars($r['cliente_nome']) ?></td>
                    <td class="p-2"><?= htmlspecialchars($r['vendedor']) ?></td>
                    <td class="p-2 text-right"><?= $r['valor_pedido']>0 ? 'R$ '.number_format($r['valor_pedido'],2,',','.') : '—' ?></td>
                    <td class="p-2"><?= htmlspecialchars(mb_substr($r['motivo'],0,30)) ?></td>
                    <td class="p-2 text-center"><?= $r['data_cadastro'] ? date('d/m/Y',strtotime($r['data_cadastro'])) : '' ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="mt-8 pt-4 border-t border-gray-200 text-center text-xs text-gray-400">
        <?= htmlspecialchars($app_name) ?> · Relatório gerado em <?= $gerado_em ?> · Uso interno
    </div>
</body></html>
