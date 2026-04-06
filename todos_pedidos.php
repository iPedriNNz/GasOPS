<?php
require_once 'includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php'); exit;
}

if (!in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php'); exit;
}

// Gestor: somente leitura
if ($_SESSION['role'] === 'gestor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode editar pedidos.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

$role          = $_SESSION['role'];
$is_admin      = $role === 'admin';
$ver_arquivados = $is_admin && isset($_GET['arquivados']);

// ── Admin: cadastrar agendamento direto pelo modal ────────────
if ($is_admin && isset($_POST['_acao']) && $_POST['_acao'] === 'novo_agendamento_admin') {
    $numero_pedido = cleanPedido($_POST['numero_pedido'] ?? '');
    $cliente_nome  = trim($_POST['cliente_nome']  ?? '');
    $rota_id       = (int)($_POST['rota_id']      ?? 0);
    $observacoes   = trim($_POST['observacoes']   ?? '');
    $vendedor_id_o = (int)($_POST['vendedor_id_override'] ?? 0);
    $tem_data      = !empty($_POST['tem_data_fechamento']);
    $data_fech     = $tem_data && !empty($_POST['data_fechamento']) ? $_POST['data_fechamento'] : null;

    $erro_modal = '';
    if (!$numero_pedido || !$cliente_nome || $rota_id <= 0 || $vendedor_id_o <= 0) {
        $erro_modal = 'Preencha todos os campos obrigatórios.';
    } else {
        $dup = $pdo->prepare("SELECT id FROM pedidos WHERE numero_pedido=? AND status NOT IN('entregue') AND arquivado=0 LIMIT 1");
        $dup->execute([$numero_pedido]);
        if ($dup->fetch()) $erro_modal = "Já existe agendamento ativo para o pedido #{$numero_pedido}.";
    }

    if (!$erro_modal) {
        try {
            $ins = $pdo->prepare("
                INSERT INTO pedidos
                    (numero_pedido, cliente_nome, rota_id, data_fechamento, observacoes, vendedor_id, status, data_cadastro, data_entrega)
                VALUES (?, ?, ?, ?, ?, ?, 'agendado_expedicao', NOW(), NULL)
            ");
            $ins->execute([$numero_pedido, $cliente_nome, $rota_id, $data_fech, $observacoes, $vendedor_id_o]);
            $novo_id = $pdo->lastInsertId();

            // Notifica expedição
            $msg_n = "Novo agendamento (admin): #{$numero_pedido} — {$cliente_nome}";
            $nst = $pdo->prepare("SELECT id FROM usuarios WHERE role='expedicao'");
            $nst->execute();
            foreach ($nst->fetchAll(PDO::FETCH_COLUMN) as $dest) {
                $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?,?,?)")
                    ->execute([$dest, $msg_n, $novo_id]);
            }
            audit($pdo, 'pedido_novo', 'pedidos', $novo_id, "Admin cadastrou: #{$numero_pedido} ({$cliente_nome})");

            $_SESSION['toast'] = ['msg' => "Agendamento #{$numero_pedido} cadastrado com sucesso!", 'type' => 'success'];
            header('Location: todos_pedidos.php'); exit;
        } catch (PDOException $e) {
            $erro_modal = strpos($e->getMessage(),'Duplicate')!==false
                ? "Pedido #{$numero_pedido} já cadastrado."
                : "Erro: " . $e->getMessage();
        }
    }
    // Se chegou aqui é erro — vai exibir modal aberto com mensagem
    $_SESSION['modal_erro'] = $erro_modal;
    header('Location: todos_pedidos.php?abrir_modal=1'); exit;
}

// Restaurar pedido arquivado
if ($is_admin && isset($_POST['restaurar_id'])) {
    try {
        $pdo->prepare("UPDATE pedidos SET arquivado = 0, arquivado_em = NULL WHERE id = ?")
            ->execute([(int)$_POST['restaurar_id']]);
        $_SESSION['toast'] = ['msg' => 'Pedido restaurado com sucesso!', 'type' => 'success'];
    } catch (Throwable $e) {
        $_SESSION['toast'] = ['msg' => 'Erro ao restaurar pedido.', 'type' => 'error'];
    }
    header('Location: todos_pedidos.php?arquivados'); exit;
}

$status_filtro = $_GET['status'] ?? 'all';
$data_inicio   = $_GET['data_inicio'] ?? '';
$data_fim      = $_GET['data_fim'] ?? '';
$vendedor_id   = $_GET['vendedor_id'] ?? '';
$busca         = trim($_GET['busca'] ?? '');
$pagina        = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina    = 20;
$offset        = ($pagina - 1) * $por_pagina;

$where  = [$ver_arquivados ? "p.arquivado = 1" : "p.arquivado = 0"];
$params = [];

if (!$ver_arquivados) {
    if ($status_filtro !== 'all') {
        if ($status_filtro === 'atrasados') {
            $where[] = "p.data_fechamento <= CURDATE() AND p.status NOT IN ('em_rota','entregue')";
        } else {
            $where[] = "p.status = ?"; $params[] = $status_filtro;
        }
    }
}
if ($data_inicio) { $where[] = "p.data_cadastro >= ?"; $params[] = $data_inicio . ' 00:00:00'; }
if ($data_fim)    { $where[] = "p.data_cadastro <= ?"; $params[] = $data_fim . ' 23:59:59'; }
if ($vendedor_id) { $where[] = "p.vendedor_id = ?";    $params[] = $vendedor_id; }
if ($busca)       { $where[] = "(p.numero_pedido LIKE ? OR p.cliente_nome LIKE ?)"; $params[] = "%$busca%"; $params[] = "%$busca%"; }

$where_sql = 'WHERE ' . implode(' AND ', $where);

try {
    $vendedores = $pdo->query("SELECT id, nome FROM usuarios WHERE role = 'vendedor' ORDER BY nome")->fetchAll();
} catch (Throwable $e) { $vendedores = []; }

// Total arquivados (para badge no botão)
try {
    $total_arquivados = $is_admin
        ? (int)$pdo->query("SELECT COUNT(*) FROM pedidos WHERE arquivado = 1")->fetchColumn()
        : 0;
} catch (Throwable $e) { $total_arquivados = 0; }

// Total para paginação
try {
    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM pedidos p $where_sql");
    $stmt_count->execute($params);
    $total_registros = (int)$stmt_count->fetchColumn();
} catch (Throwable $e) { $total_registros = 0; }
$total_paginas = max(1, ceil($total_registros / $por_pagina));

// Pedidos paginados
$order   = $ver_arquivados
    ? "p.arquivado_em DESC"
    : "CASE
         WHEN p.data_fechamento IS NOT NULL AND p.data_fechamento != '0000-00-00'
              AND p.data_fechamento < CURDATE()
              AND p.status NOT IN ('em_rota','entregue') THEN 0
         ELSE 1
       END ASC,
       CASE p.status
         WHEN 'agendado_vendedor'  THEN 1
         WHEN 'agendado_expedicao' THEN 2
         WHEN 'em_rota'            THEN 3
         WHEN 'entregue'           THEN 4
         ELSE 5
       END ASC,
       p.data_fechamento ASC,
       p.data_cadastro DESC";
$pedidos = [];
try {
    $stmt = $pdo->prepare("
        SELECT p.*, r.nome AS rota_nome, u.nome AS vendedor_nome, u.apelido AS vendedor_apelido
        FROM pedidos p
        LEFT JOIN rotas r ON p.rota_id = r.id
        LEFT JOIN usuarios u ON p.vendedor_id = u.id
        $where_sql
        ORDER BY $order
        LIMIT $por_pagina OFFSET $offset
    ");
    $stmt->execute($params);
    $pedidos = $stmt->fetchAll();
} catch (Throwable $e) { $pedidos = []; }

// Exportação CSV (pedidos ativos com filtros)
if (isset($_GET['exportar']) && $_GET['exportar'] === 'csv') {
    $w2    = ["p.arquivado = 0"];
    $p2    = [];
    if ($status_filtro !== 'all') {
        if ($status_filtro === 'atrasados') $w2[] = "p.data_fechamento <= CURDATE() AND p.status NOT IN ('em_rota','entregue')";
        else { $w2[] = "p.status = ?"; $p2[] = $status_filtro; }
    }
    if ($data_inicio) { $w2[] = "p.data_cadastro >= ?"; $p2[] = $data_inicio . ' 00:00:00'; }
    if ($data_fim)    { $w2[] = "p.data_cadastro <= ?"; $p2[] = $data_fim . ' 23:59:59'; }
    if ($vendedor_id) { $w2[] = "p.vendedor_id = ?";    $p2[] = $vendedor_id; }
    if ($busca)       { $w2[] = "(p.numero_pedido LIKE ? OR p.cliente_nome LIKE ?)"; $p2[] = "%$busca%"; $p2[] = "%$busca%"; }
    $w2_sql = 'WHERE ' . implode(' AND ', $w2);

    try {
        $stmt_all = $pdo->prepare("
            SELECT p.numero_pedido, p.cliente_nome, u.nome AS vendedor, r.nome AS rota,
                   p.status, p.data_fechamento, p.hora_entrega, p.data_cadastro, p.observacoes
            FROM pedidos p
            LEFT JOIN rotas r ON p.rota_id = r.id
            LEFT JOIN usuarios u ON p.vendedor_id = u.id
            $w2_sql ORDER BY
                CASE
                  WHEN p.data_fechamento IS NOT NULL AND p.data_fechamento != '0000-00-00'
                       AND p.data_fechamento < CURDATE()
                       AND p.status NOT IN ('em_rota','entregue') THEN 0
                  ELSE 1
                END ASC,
                CASE p.status
                  WHEN 'agendado_vendedor'  THEN 1
                  WHEN 'agendado_expedicao' THEN 2
                  WHEN 'em_rota'            THEN 3
                  WHEN 'entregue'           THEN 4
                  ELSE 5
                END ASC,
                p.data_fechamento ASC,
                p.data_cadastro DESC
        ");
        $stmt_all->execute($p2);
        $rows = $stmt_all->fetchAll();
    } catch (Throwable $e) { $rows = []; }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pedidos_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Nº Pedido','Cliente','Vendedor','Rota','Status','Data Entrega','Hora Entregue','Data Cadastro','Observações'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['numero_pedido'], $r['cliente_nome'], $r['vendedor'], $r['rota'],
            $r['status'],
            $r['data_fechamento'] ? date('d/m/Y', strtotime($r['data_fechamento'])) : '',
            $r['hora_entrega']    ? date('d/m/Y H:i', strtotime($r['hora_entrega'])) : '',
            $r['data_cadastro']   ? date('d/m/Y H:i', strtotime($r['data_cadastro'])) : '',
            $r['observacoes']
        ], ';');
    }
    fclose($out); exit;
}

$query_params = $_GET;
unset($query_params['pagina'], $query_params['exportar']);
$base_url = '?' . http_build_query($query_params) . '&pagina=';
?>
<?php include 'includes/header.php'; ?>

<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <div class="flex items-center gap-3">
        <h1 class="text-3xl font-bold text-[var(--primary)]">
            <?= $ver_arquivados ? 'Agendamentos Arquivados' : 'Todos os Agendamentos' ?>
        </h1>
        <?php if ($ver_arquivados): ?>
            <span class="bg-gray-600 text-gray-300 text-xs px-3 py-1 rounded-full">somente leitura via admin</span>
        <?php endif; ?>
    </div>
    <div class="flex gap-3 flex-wrap">
        <!-- Cargas do Dia — só admin e expedição -->
        <?php if (in_array($role ?? $_SESSION['role'], ['admin','expedicao']) && !$ver_arquivados): ?>
            <a href="cargas_do_dia.php"
               class="bg-purple-700 hover:bg-purple-600 px-4 py-2 rounded-xl font-bold text-sm transition flex items-center gap-2">
                <i class="fas fa-truck"></i> Cargas do Dia
            </a>
        <?php endif; ?>
        <?php if ($is_admin): ?>
            <?php if ($ver_arquivados): ?>
                <a href="todos_pedidos.php"
                   class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl font-bold text-sm transition flex items-center gap-2">
                    <i class="fas fa-arrow-left"></i> Voltar aos ativos
                </a>
            <?php else: ?>
                <a href="todos_pedidos.php?arquivados"
                   class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl font-bold text-sm transition flex items-center gap-2 relative">
                    <i class="fas fa-box-archive"></i> Arquivados
                    <?php if ($total_arquivados > 0): ?>
                        <span class="bg-orange-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center font-bold">
                            <?= $total_arquivados > 99 ? '99+' : $total_arquivados ?>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!$ver_arquivados): ?>
            <?php if ($role === 'admin'): ?>
            <a href="/dashboard_agendamentos.php"
               class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-chart-bar text-orange-400"></i> Dashboard
            </a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars('?' . http_build_query(array_merge($_GET, ['exportar' => 'csv']))) ?>"
               class="bg-green-700 hover:bg-green-600 px-4 py-2 rounded-xl font-bold text-sm transition flex items-center gap-2">
                <i class="fas fa-file-csv"></i> Exportar CSV
            </a>
        <?php endif; ?>
        <?php if ($is_admin && !$ver_arquivados): ?>
            <button onclick="document.getElementById('modal-novo-tp').classList.remove('hidden')"
                    class="btn-primary px-4 py-2 rounded-xl font-bold text-sm hover:opacity-90 flex items-center gap-2">
                <i class="fas fa-plus"></i> Novo Agendamento
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if (!$ver_arquivados): ?>
<!-- Filtros -->
<div class="glass-card p-6 rounded-2xl mb-8 space-y-6">
    <div>
        <h2 class="text-sm font-bold text-gray-400 mb-3 uppercase tracking-wide">Status</h2>
        <div class="flex flex-wrap gap-2">
            <?php
            $pills = [
                'all'                => ['Todos',             'fa-list'],
                'agendado_vendedor'  => ['Agend. Vendedor',   'fa-file-pen'],
                'agendado_expedicao' => ['Agend. Expedição',  'fa-box'],
                'em_rota'            => ['Em Rota',           'fa-truck'],
                'entregue'           => ['Entregue',          'fa-circle-check'],
                'atrasados'          => ['Atrasados',         'fa-circle-exclamation'],
            ];
            foreach ($pills as $val => [$label, $icon]):
                $active = $status_filtro === $val; ?>
                <a href="?status=<?= $val ?>"
                   class="px-4 py-2 rounded-full text-sm font-medium flex items-center gap-2 transition
                          <?= $active ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600 text-gray-200' ?>">
                    <i class="fas <?= $icon ?>"></i> <?= $label ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <form method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
        <input type="hidden" name="status" value="<?= htmlspecialchars($status_filtro) ?>">
        <div class="relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
            <input type="text" name="busca" value="<?= htmlspecialchars($busca) ?>"
                   placeholder="Nº pedido ou cliente"
                   class="w-full pl-9 pr-4 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <select name="vendedor_id" class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todos os vendedores</option>
            <?php foreach ($vendedores as $v): ?>
                <option value="<?= $v['id'] ?>" <?= $vendedor_id == $v['id'] ? 'selected' : '' ?>><?= htmlspecialchars($v['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="data_inicio" value="<?= htmlspecialchars($data_inicio) ?>"
               class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        <input type="date" name="data_fim" value="<?= htmlspecialchars($data_fim) ?>"
               class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        <div class="md:col-span-2 lg:col-span-4 flex gap-3">
            <button type="submit" class="btn-primary px-6 py-2.5 rounded-xl font-bold text-sm hover:opacity-90 transition">
                <i class="fas fa-filter mr-1"></i> Filtrar
            </button>
            <a href="todos_pedidos.php" class="bg-gray-600 hover:bg-gray-500 px-6 py-2.5 rounded-xl font-bold text-sm transition">
                <i class="fas fa-xmark mr-1"></i> Limpar
            </a>
        </div>
    </form>
</div>
<?php else: ?>
<!-- Filtro simplificado para arquivados -->
<div class="bg-gray-800/50 border border-gray-700 rounded-xl px-5 py-4 mb-6 flex items-center gap-3 text-sm text-gray-400">
    <i class="fas fa-circle-info text-[var(--primary)]"></i>
    Pedidos entregues há mais de 7 dias. Você pode restaurar qualquer um para a lista ativa.
</div>
<?php endif; ?>

<p class="text-gray-400 text-sm mb-4">
    <?= $ver_arquivados ? 'Arquivados:' : 'Mostrando' ?>
    <strong class="text-white"><?= count($pedidos) ?></strong> de
    <strong class="text-white"><?= $total_registros ?></strong>
    <?= $ver_arquivados ? 'pedidos arquivados' : 'pedidos' ?>
</p>

<?php if (empty($pedidos)): ?>
    <div class="glass-card p-16 rounded-2xl text-center flex flex-col items-center gap-4">
        <i class="fas <?= $ver_arquivados ? 'fa-box-archive' : 'fa-box-open' ?> text-5xl text-gray-600"></i>
        <p class="text-gray-400 text-lg">
            <?= $ver_arquivados ? 'Nenhum pedido arquivado.' : 'Nenhum pedido encontrado com os filtros aplicados.' ?>
        </p>
        <?php if (!$ver_arquivados): ?>
            <a href="todos_pedidos.php" class="text-[var(--primary)] hover:underline text-sm">Limpar filtros</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($pedidos as $pedido):
            $atrasado = isAtrasado($pedido['data_fechamento'], $pedido['status']);
            [$stxt, $scls, $sico] = getStatusDisplay($pedido);
            $border_cls = $ver_arquivados ? 'border-gray-600'
                : ($atrasado          ? 'border-red-500'
                : ($pedido['status']==='em_rota'  ? 'border-purple-600'
                : ($pedido['status']==='entregue' ? 'border-green-700' : 'border-gray-700')));
            $vnome    = $pedido['vendedor_apelido'] ?? $pedido['vendedor_nome'] ?? '—';
            $url_det  = 'detalhes_pedido.php?id='.$pedido['id'].'&return_url='.urlencode($_SERVER['REQUEST_URI']);
            $url_edit = 'editar_pedido.php?id='.$pedido['id'].'&return_url='.urlencode($_SERVER['REQUEST_URI']);
        ?>
        <div onclick="<?= !$ver_arquivados ? "window.location='{$url_det}'" : "window.location='{$url_det}'" ?>"
             class="glass-card rounded-2xl p-5 cursor-pointer border-2 <?= $border_cls ?>
                    <?= !$ver_arquivados ? 'hover:border-[var(--primary)]' : 'opacity-75' ?> transition group flex flex-col">

            <!-- Header -->
            <div class="flex justify-between items-start mb-3">
                <div class="min-w-0 pr-2">
                    <p class="font-bold text-base leading-tight group-hover:text-[var(--primary)] transition">
                        #<?= htmlspecialchars($pedido['numero_pedido']) ?>
                    </p>
                    <p class="text-gray-300 text-sm font-medium mt-0.5 truncate"><?= htmlspecialchars($pedido['cliente_nome']) ?></p>
                </div>
                <span class="status-badge <?php
                    if ($atrasado) echo 'error';
                    elseif ($pedido['status'] === 'em_rota') echo 'warning';
                    elseif ($pedido['status'] === 'entregue') echo 'success';
                    else echo 'info';
                ?>">
                    <i class="fas <?= $sico ?>"></i><?= $stxt ?>
                </span>
            </div>

            <!-- Detalhes -->
            <div class="space-y-1.5 text-sm text-gray-400 flex-1">
                <div class="flex items-center gap-2">
                    <i class="fas fa-user w-4 text-gray-600 shrink-0"></i>
                    <span class="truncate"><?= htmlspecialchars($vnome) ?></span>
                </div>
                <?php if ($pedido['rota_nome']): ?>
                <div class="flex items-center gap-2">
                    <i class="fas fa-route w-4 text-gray-600 shrink-0"></i>
                    <span class="truncate"><?= htmlspecialchars($pedido['rota_nome']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($pedido['data_fechamento']): ?>
                <div class="flex items-center gap-2 <?= $atrasado?'text-red-400 font-semibold':'' ?>">
                    <i class="fas fa-calendar w-4 <?= $atrasado?'text-red-400':'text-gray-600' ?> shrink-0"></i>
                    <span><?= date('d/m/Y', strtotime($pedido['data_fechamento'])) ?></span>
                    <?php if ($atrasado): ?><span class="text-xs text-red-400">⚠ ATRASADO</span><?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($pedido['hora_entrega']): ?>
                <div class="flex items-center gap-2 text-green-400">
                    <i class="fas fa-clock w-4 shrink-0"></i>
                    <span>Entregue <?= date('d/m H:i', strtotime($pedido['hora_entrega'])) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($ver_arquivados && $pedido['arquivado_em']): ?>
                <div class="flex items-center gap-2 text-gray-500">
                    <i class="fas fa-box-archive w-4 shrink-0"></i>
                    <span>Arquivado <?= date('d/m/Y', strtotime($pedido['arquivado_em'])) ?></span>
                </div>
                <?php endif; ?>
            </div>

            <!-- Observações -->
            <?php if ($pedido['observacoes']): ?>
                <div class="mt-2 p-2 bg-yellow-900/30 rounded border border-yellow-800/50">
                    <p class="text-yellow-400/80 text-xs">
                        <i class="fas fa-sticky-note text-yellow-600 mr-1"></i>
                        <?= htmlspecialchars(mb_strimwidth($pedido['observacoes'], 0, 120, '...')) ?>
                    </p>
                </div>
            <?php endif; ?>

            <!-- Footer -->
            <div class="mt-3 pt-3 border-t border-gray-700 flex justify-between items-center"
                 onclick="event.stopPropagation()">
                <span class="text-xs text-gray-600">Cad. <?= date('d/m H:i', strtotime($pedido['data_cadastro'])) ?></span>
                <div class="flex items-center gap-3">
                    <?php if ($ver_arquivados && $is_admin): ?>
                        <form method="POST" onsubmit="return confirm('Restaurar este pedido para a lista ativa?')">
                            <input type="hidden" name="restaurar_id" value="<?= $pedido['id'] ?>">
                            <button type="submit"
                                    class="text-blue-400 hover:text-blue-300 text-xs font-bold px-2 py-1 rounded-lg hover:bg-blue-900/30 transition">
                                <i class="fas fa-rotate-left mr-1"></i>Restaurar
                            </button>
                        </form>
                    <?php elseif (!$ver_arquivados): ?>
                        <a href="<?= $url_edit ?>"
                           class="text-[var(--primary)] hover:text-orange-400 text-sm" title="Editar">
                            <i class="fas fa-pen-to-square"></i>
                        </a>
                    <?php endif; ?>
                    <i class="fas fa-chevron-right text-xs text-gray-600 group-hover:text-[var(--primary)] transition"></i>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($total_paginas > 1): ?>
        <div class="flex justify-center items-center gap-2 mt-8">
            <?php if ($pagina > 1): ?>
                <a href="<?= $base_url . ($pagina - 1) ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm font-medium transition">
                    <i class="fas fa-chevron-left"></i>
                </a>
            <?php endif; ?>
            <?php for ($i = max(1,$pagina-2); $i <= min($total_paginas,$pagina+2); $i++): ?>
                <a href="<?= $base_url . $i ?>"
                   class="px-4 py-2 rounded-xl text-sm font-medium transition
                          <?= $i === $pagina ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600' ?>">
                    <?= $i ?>
                </a>
            <?php endfor; ?>
            <?php if ($pagina < $total_paginas): ?>
                <a href="<?= $base_url . ($pagina + 1) ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm font-medium transition">
                    <i class="fas fa-chevron-right"></i>
                </a>
            <?php endif; ?>
        </div>
        <p class="text-center text-gray-500 text-sm mt-3">Página <?= $pagina ?> de <?= $total_paginas ?></p>
    <?php endif; ?>
<?php endif; ?>


<!-- Modal: Novo Agendamento (admin) -->
<?php
$modal_erro  = $_SESSION['modal_erro'] ?? '';
$abrir_modal = isset($_GET['abrir_modal']) || $modal_erro;
unset($_SESSION['modal_erro']);
try {
    $rotas_tp = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll();
    $vends_tp  = $pdo->query("SELECT id, nome, apelido FROM usuarios WHERE role='vendedor' ORDER BY nome")->fetchAll();
} catch (Throwable $e) {
    $rotas_tp = [];
    $vends_tp  = [];
}
?>
<div id="modal-novo-tp" class="fixed inset-0 z-50 <?= $abrir_modal ? '' : 'hidden' ?>">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="document.getElementById('modal-novo-tp').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-lg shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center p-5 border-b border-gray-700 sticky top-0 bg-gray-900 z-10">
                <h2 class="text-xl font-bold text-[var(--primary)]"><i class="fas fa-plus mr-2"></i>Novo Agendamento</h2>
                <button onclick="document.getElementById('modal-novo-tp').classList.add('hidden')" class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <?php if ($modal_erro): ?>
            <div class="mx-5 mt-4 bg-red-900/60 border border-red-700 text-red-300 text-sm px-4 py-3 rounded-xl">
                <i class="fas fa-circle-exclamation mr-2"></i><?= htmlspecialchars($modal_erro) ?>
            </div>
            <?php endif; ?>
            <form method="POST" action="/todos_pedidos.php" class="p-5 space-y-4">
                <input type="hidden" name="_acao" value="novo_agendamento_admin">
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="block mb-2 text-gray-300 text-sm font-medium">Número do Pedido *</label>
                        <input type="text" name="numero_pedido" required class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none"></div>
                    <div><label class="block mb-2 text-gray-300 text-sm font-medium">Cliente *</label>
                        <input type="text" name="cliente_nome" required class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none"></div>
                </div>
                <div><label class="block mb-2 text-gray-300 text-sm font-medium">Vendedor *</label>
                    <select name="vendedor_id_override" required class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm">
                        <option value="">— Selecione o vendedor —</option>
                        <?php foreach ($vends_tp as $v): ?><option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['apelido']?:$v['nome']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div><label class="block mb-2 text-gray-300 text-sm font-medium">Rota *</label>
                    <select name="rota_id" required class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                        <option value="">Selecione</option>
                        <?php foreach ($rotas_tp as $r): ?><option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['nome']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-center gap-3">
                    <input type="checkbox" id="tp_tem_data" name="tem_data_fechamento" class="w-5 h-5 text-[var(--primary)] bg-gray-700 border-gray-600 rounded"
                           onchange="document.getElementById('tp_data_g').classList.toggle('hidden',!this.checked)">
                    <label for="tp_tem_data" class="text-gray-300 text-sm">Já tenho data de fechamento</label>
                </div>
                <div id="tp_data_g" class="hidden"><label class="block mb-2 text-gray-300 text-sm font-medium">Data de Fechamento</label>
                    <input type="date" name="data_fechamento" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none"></div>
                <textarea name="observacoes" rows="3" class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm" placeholder="Observações..."></textarea>
                <div class="flex gap-3">
                    <button type="submit" class="flex-1 btn-primary py-3 rounded-xl font-bold hover:opacity-90 transition"><i class="fas fa-check mr-2"></i>Cadastrar</button>
                    <button type="button" onclick="document.getElementById('modal-novo-tp').classList.add('hidden')" class="flex-1 bg-gray-700 hover:bg-gray-600 py-3 rounded-xl font-bold transition">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>