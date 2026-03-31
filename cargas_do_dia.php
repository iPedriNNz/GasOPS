<?php
require_once 'includes/config.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php'); exit;
}

// ── Troca de status em massa ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['_acao']) && $_POST['_acao'] === 'trocar_status_massa') {
    $ids         = array_filter(array_map('intval', $_POST['ids'] ?? []));
    $novo_status = $_POST['novo_status'] ?? '';
    $validos     = ['agendado_expedicao', 'em_rota', 'entregue'];
    if (!empty($ids) && in_array($novo_status, $validos)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $p  = array_merge([$novo_status], $ids);

        // Busca status antigo de cada pedido para registrar no log corretamente
        $stmt_status = $pdo->prepare("SELECT id, status FROM pedidos WHERE id IN ($ph) AND arquivado=0");
        $stmt_status->execute($ids);
        $pedidos_antes = $stmt_status->fetchAll(PDO::FETCH_KEY_PAIR);

        if ($novo_status === 'entregue') {
            $pdo->prepare("UPDATE pedidos SET status=?, hora_entrega=NOW() WHERE id IN ($ph) AND arquivado=0")->execute($p);
        } else {
            $pdo->prepare("UPDATE pedidos SET status=? WHERE id IN ($ph) AND arquivado=0")->execute($p);
        }

        // Registra em pedido_logs com MESMO formato das mudanças individuais (não em audit_log)
        foreach ($ids as $pid) {
            $status_antigo = $pedidos_antes[$pid] ?? '?';
            $descricao = "status: {$status_antigo} → {$novo_status}";
            $pdo->prepare("INSERT INTO pedido_logs (pedido_id, usuario_id, descricao) VALUES (?, ?, ?)")
                ->execute([$pid, $_SESSION['user_id'], $descricao]);
        }

        $_SESSION['toast'] = ['msg' => count($ids)." pedido(s) → ".ucfirst(str_replace('_',' ',$novo_status)), 'type'=>'success'];
    }
    header('Location: cargas_do_dia.php?data='.($_POST['data_sel'] ?? date('Y-m-d'))); exit;
}

// ── Filtro de data ────────────────────────────────────────────
$data_selecionada = $_GET['data'] ?? date('Y-m-d');
$data_formatada   = date('d/m/Y', strtotime($data_selecionada));
$filtro_status    = $_GET['fstatus'] ?? 'all';
$filtro_rota      = $_GET['frota']   ?? '';
$filtro_busca     = trim($_GET['fbusca'] ?? '');

// ── Pedidos com filtros ───────────────────────────────────────
$where  = ['p.data_fechamento = ?'];
$params = [$data_selecionada];
if ($filtro_status !== 'all') { $where[] = 'p.status = ?';  $params[] = $filtro_status; }
if ($filtro_rota)             { $where[] = 'p.rota_id = ?'; $params[] = (int)$filtro_rota; }
if ($filtro_busca) {
    $where[] = '(p.numero_pedido LIKE ? OR p.cliente_nome LIKE ?)';
    $params[] = "%$filtro_busca%"; $params[] = "%$filtro_busca%";
}
$ws   = implode(' AND ', $where);
$stmt = $pdo->prepare("SELECT p.*, r.nome AS rota_nome, u.nome AS vendedor_nome, u.apelido AS vendedor_apelido
    FROM pedidos p
    LEFT JOIN rotas r ON p.rota_id = r.id
    LEFT JOIN usuarios u ON p.vendedor_id = u.id
    WHERE $ws ORDER BY r.nome, p.numero_pedido");
$stmt->execute($params);
$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contadores por status (sem filtro de status)
try {
    $cr = $pdo->prepare("SELECT status, COUNT(*) AS n FROM pedidos WHERE data_fechamento=? GROUP BY status");
    $cr->execute([$data_selecionada]);
    $cnts = $cr->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Exception $e) { $cnts = []; }
$cnt_total = array_sum($cnts);

try { $rotas_f = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll(); }
catch (Exception $e) { $rotas_f = []; }

// ── Cortes do dia ─────────────────────────────────────────────
$cortes_hoje = [];
try {
    $cst = $pdo->prepare("SELECT pc.*, u.nome AS vnome, u.apelido AS vapelido
        FROM pedidos_corte pc LEFT JOIN usuarios u ON pc.vendedor_id=u.id
        WHERE ((pc.status='liberado_carregamento' AND pc.data_agendamento=?) OR (pc.status='agendado' AND pc.data_agendamento=?))
        AND pc.arquivado=0 ORDER BY pc.tipo, pc.numero_pedido");
    $cst->execute([$data_selecionada, $data_selecionada]);
    $cortes_hoje = $cst->fetchAll();
} catch (Exception $e) { $cortes_hoje = []; }

$ontem   = date('Y-m-d', strtotime($data_selecionada.' -1 day'));
$amanha  = date('Y-m-d', strtotime($data_selecionada.' +1 day'));
$eh_hoje = $data_selecionada === date('Y-m-d');
$return  = urlencode('/cargas_do_dia.php?data='.$data_selecionada);
?>
<?php include 'includes/header.php'; ?>

<!-- Cabeçalho -->
<div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
    <div>
        <h1 class="text-3xl font-bold text-[var(--primary)]">Cargas do Dia</h1>
        <p class="text-gray-400 mt-1">
            <?= $eh_hoje ? '<span class="text-green-400 font-medium">Hoje</span> — ' : '' ?><?= $data_formatada ?>
            — <strong><?= $cnt_total ?></strong> agendamento(s)
            <?php if (!empty($cortes_hoje)): ?>
                <span class="text-yellow-400 ml-2"><i class="fas fa-scissors mr-1"></i><strong><?= count($cortes_hoje) ?></strong> corte(s)</span>
            <?php endif; ?>
        </p>
    </div>
    <div class="flex items-center gap-2">
        <a href="?data=<?= $ontem ?>" class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl text-sm transition"><i class="fas fa-chevron-left"></i></a>
        <form method="GET">
            <input type="date" name="data" value="<?= $data_selecionada ?>"
                   class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"
                   onchange="this.form.submit()">
        </form>
        <a href="?data=<?= $amanha ?>" class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl text-sm transition"><i class="fas fa-chevron-right"></i></a>
        <?php if (!$eh_hoje): ?>
            <a href="cargas_do_dia.php" class="btn-primary px-4 py-2 rounded-xl text-sm font-medium">Hoje</a>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros -->
<div class="glass-card rounded-2xl p-4 mb-6 space-y-3">
    <div class="flex flex-wrap gap-2">
        <?php
        $pills = [
            'all'                => ['Todos',         'fa-list',         $cnt_total],
            'agendado_expedicao' => ['Ag. Expedição', 'fa-box',          $cnts['agendado_expedicao'] ?? 0],
            'agendado_vendedor'  => ['Ag. Vendedor',  'fa-file-pen',     $cnts['agendado_vendedor']  ?? 0],
            'em_rota'            => ['Em Rota',       'fa-truck',        $cnts['em_rota']            ?? 0],
            'entregue'           => ['Entregue',      'fa-circle-check', $cnts['entregue']           ?? 0],
        ];
        foreach ($pills as $val => [$lbl, $ico, $cnt]):
            $active = $filtro_status === $val;
            $href   = '?'.http_build_query(['data'=>$data_selecionada,'fstatus'=>$val,'frota'=>$filtro_rota,'fbusca'=>$filtro_busca]);
        ?>
        <a href="<?= htmlspecialchars($href) ?>"
           class="px-3 py-1.5 rounded-full text-sm font-medium flex items-center gap-1.5 transition
                  <?= $active ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <i class="fas <?= $ico ?>"></i><?= $lbl ?>
            <span class="<?= $active?'bg-black/20':'bg-gray-600' ?> text-xs px-1.5 py-0.5 rounded-full font-bold"><?= $cnt ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <input type="hidden" name="data"    value="<?= $data_selecionada ?>">
        <input type="hidden" name="fstatus" value="<?= htmlspecialchars($filtro_status) ?>">
        <div class="relative flex-1 min-w-[160px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
            <input type="text" name="fbusca" value="<?= htmlspecialchars($filtro_busca) ?>"
                   placeholder="Nº pedido ou cliente"
                   class="w-full pl-9 pr-4 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <select name="frota" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todas as rotas</option>
            <?php foreach ($rotas_f as $r): ?>
                <option value="<?= $r['id'] ?>" <?= $filtro_rota==$r['id']?'selected':'' ?>><?= htmlspecialchars($r['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-primary px-4 py-2 rounded-xl text-sm font-bold"><i class="fas fa-filter mr-1"></i>Filtrar</button>
        <?php if ($filtro_busca || $filtro_rota): ?>
            <a href="?data=<?= $data_selecionada ?>&fstatus=<?= $filtro_status ?>" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded-xl text-sm font-bold"><i class="fas fa-xmark mr-1"></i>Limpar</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!empty($pedidos)): ?>
<!-- Formulário de seleção em massa -->
<form method="POST" id="form-massa" action="/cargas_do_dia.php">
    <input type="hidden" name="_acao"       value="trocar_status_massa">
    <input type="hidden" name="data_sel"    value="<?= $data_selecionada ?>">
    <input type="hidden" name="novo_status" id="campo-novo-status">

    <!-- Barra em massa -->
    <div id="barra-massa" class="hidden mb-4 bg-gray-900 border border-[var(--primary)]/50 rounded-2xl px-5 py-3 flex flex-wrap items-center gap-3">
        <span class="text-sm text-gray-300 font-medium">
            <strong id="qtd-sel" class="text-[var(--primary)]">0</strong> selecionado(s)
        </span>
        <div class="ml-auto flex flex-wrap gap-2 items-center">
            <span class="text-gray-500 text-xs font-bold uppercase tracking-wide hidden sm:inline">Alterar para:</span>
            <button type="button" onclick="trocarMassa('agendado_expedicao')"
                    class="bg-blue-700 hover:bg-blue-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5">
                <i class="fas fa-box"></i> Ag. Expedição
            </button>
            <button type="button" onclick="trocarMassa('em_rota')"
                    class="bg-purple-700 hover:bg-purple-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5">
                <i class="fas fa-truck"></i> Em Rota
            </button>
            <button type="button" onclick="trocarMassa('entregue')"
                    class="bg-green-700 hover:bg-green-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5">
                <i class="fas fa-circle-check"></i> Entregue
            </button>
            <button type="button" onclick="desmarcarTodos()" title="Cancelar"
                    class="bg-gray-700 hover:bg-gray-600 text-gray-400 px-2.5 py-1.5 rounded-lg text-xs font-bold transition">
                <i class="fas fa-xmark"></i>
            </button>
        </div>
    </div>

    <!-- Selecionar todos -->
    <div class="flex items-center gap-2 mb-3 px-1">
        <input type="checkbox" id="sel-todos" onchange="toggleTodos(this)"
               class="w-4 h-4 rounded accent-orange-500 cursor-pointer">
        <label for="sel-todos" class="text-sm text-gray-500 cursor-pointer select-none">
            Selecionar todos <span class="text-gray-600">(<?= count($pedidos) ?>)</span>
        </label>
    </div>

    <!-- Grid de cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($pedidos as $p):
        $atrasado = isAtrasado($p['data_fechamento'], $p['status']);
        [$stxt, $scls, $sico] = getStatusDisplay($p);
        $border_cls = $atrasado ? 'border-red-500'
            : ($p['status']==='em_rota'   ? 'border-purple-600'
            : ($p['status']==='entregue'  ? 'border-green-700' : 'border-gray-700'));
        $vnome     = $p['vendedor_apelido'] ?: $p['vendedor_nome'] ?: '—';
        $url_det   = 'detalhes_pedido.php?id='.$p['id'].'&return_url='.$return;
        $url_edit  = 'editar_pedido.php?id='.$p['id'].'&return_url='.$return;
    ?>
    <!-- Card wrapper: div clicável, sem <a> aninhado -->
    <div onclick="window.location='<?= $url_det ?>'"
         class="relative glass-card border-2 <?= $border_cls ?> rounded-2xl p-5 cursor-pointer
                hover:border-[var(--primary)] transition group flex flex-col">

        <!-- Checkbox no canto superior esquerdo -->
        <div class="absolute top-3 left-3" onclick="event.stopPropagation()">
            <input type="checkbox" name="ids[]" value="<?= $p['id'] ?>"
                   class="check-pedido w-4 h-4 rounded accent-orange-500 cursor-pointer"
                   onchange="atualizarSelecao()">
        </div>

        <!-- Header: número + status -->
        <div class="flex justify-between items-start mb-3 pl-6">
            <div class="min-w-0 pr-2">
                <p class="font-bold text-base leading-tight group-hover:text-[var(--primary)] transition">
                    #<?= htmlspecialchars($p['numero_pedido']) ?>
                </p>
                <p class="text-gray-300 text-sm font-medium mt-0.5 truncate"><?= htmlspecialchars($p['cliente_nome']) ?></p>
            </div>
            <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $scls ?> flex items-center gap-1 shrink-0 ml-2">
                <i class="fas <?= $sico ?>"></i><?= $stxt ?>
            </span>
        </div>

        <!-- Detalhes -->
        <div class="space-y-1.5 text-sm text-gray-400 flex-1">
            <div class="flex items-center gap-2">
                <i class="fas fa-user w-4 text-gray-600 shrink-0"></i>
                <span class="truncate"><?= htmlspecialchars($vnome) ?></span>
            </div>
            <?php if ($p['rota_nome']): ?>
            <div class="flex items-center gap-2">
                <i class="fas fa-route w-4 text-gray-600 shrink-0"></i>
                <span class="truncate"><?= htmlspecialchars($p['rota_nome']) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($p['data_fechamento']): ?>
            <div class="flex items-center gap-2 <?= $atrasado?'text-red-400 font-semibold':'' ?>">
                <i class="fas fa-calendar w-4 <?= $atrasado?'text-red-400':'text-gray-600' ?> shrink-0"></i>
                <span><?= date('d/m/Y', strtotime($p['data_fechamento'])) ?></span>
                <?php if ($atrasado): ?><span class="text-xs text-red-400">⚠ ATRASADO</span><?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($p['observacoes'])): ?>
            <div class="flex items-start gap-2">
                <i class="fas fa-note-sticky w-4 text-yellow-600 shrink-0 mt-0.5"></i>
                <span class="text-xs text-yellow-400/80 leading-snug"><?= htmlspecialchars(mb_strimwidth($p['observacoes'],0,65,'…')) ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Footer -->
        <div class="mt-3 pt-3 border-t border-gray-700 flex justify-between items-center">
            <span class="text-xs text-gray-600">Cad. <?= date('d/m H:i', strtotime($p['data_cadastro'])) ?></span>
            <div class="flex items-center gap-3" onclick="event.stopPropagation()">
                <a href="<?= $url_edit ?>"
                   class="text-[var(--primary)] hover:text-orange-400 text-sm" title="Editar">
                    <i class="fas fa-pen-to-square"></i>
                </a>
                <i class="fas fa-chevron-right text-xs text-gray-600 group-hover:text-[var(--primary)] transition"></i>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</form>

<?php else: ?>
<div class="glass-card p-16 rounded-2xl text-center flex flex-col items-center gap-4">
    <i class="fas fa-truck text-5xl text-gray-600"></i>
    <p class="text-gray-400 text-lg">
        <?= ($filtro_busca || $filtro_rota || $filtro_status !== 'all')
            ? 'Nenhum pedido encontrado com os filtros aplicados.'
            : "Nenhuma carga marcada para {$data_formatada}." ?>
    </p>
    <?php if ($filtro_busca || $filtro_rota || $filtro_status !== 'all'): ?>
        <a href="?data=<?= $data_selecionada ?>" class="text-[var(--primary)] hover:underline text-sm">Limpar filtros</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Pedidos de Corte -->
<?php if (!empty($cortes_hoje)): ?>
<div class="mt-8">
    <h2 class="text-lg font-bold text-yellow-400 mb-4 flex items-center gap-2">
        <i class="fas fa-scissors"></i> Pedidos de Corte para Carregar
        <span class="text-sm font-normal text-gray-500">(<?= count($cortes_hoje) ?> pedido<?= count($cortes_hoje)!=1?'s':'' ?>)</span>
    </h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($cortes_hoje as $ct):
        $vnome       = $ct['vapelido'] ?: $ct['vnome'] ?: '—';
        $is_liberado = $ct['status'] === 'liberado_carregamento';
        $border_cor  = $is_liberado ? 'border-green-700' : 'border-yellow-700';
        $url_corte   = '/detalhes_pedido_corte.php?id='.$ct['id'];
    ?>
    <!-- Corte: div clicável sem <a> aninhado -->
    <div onclick="window.location='<?= $url_corte ?>'"
         class="relative glass-card border-2 <?= $border_cor ?> rounded-2xl p-5 cursor-pointer
                hover:border-yellow-400 transition group flex flex-col">

        <!-- Header -->
        <div class="flex justify-between items-start mb-3">
            <div class="min-w-0 pr-2">
                <p class="font-bold text-base leading-tight group-hover:text-yellow-300 transition">
                    #<?= htmlspecialchars($ct['numero_pedido']) ?>
                </p>
                <p class="text-gray-300 text-sm font-medium mt-0.5 truncate"><?= htmlspecialchars($ct['cliente_nome']) ?></p>
            </div>
            <div class="flex flex-col items-end gap-1 shrink-0 ml-2">
                <span class="text-xs font-bold px-2 py-0.5 rounded-full
                    <?= $ct['tipo']==='PJ' ? 'bg-sky-900 text-sky-300 border border-sky-700' : 'bg-purple-900 text-purple-300 border border-purple-700' ?>">
                    Corte <?= $ct['tipo'] ?>
                </span>
                <?php if ($is_liberado): ?>
                <span class="text-xs font-bold bg-green-900 text-green-300 border border-green-700 px-2 py-0.5 rounded-full whitespace-nowrap">
                    <i class="fas fa-truck-ramp-box mr-1"></i>Liberado
                </span>
                <?php else: ?>
                <span class="text-xs font-bold bg-blue-900 text-blue-300 border border-blue-700 px-2 py-0.5 rounded-full whitespace-nowrap">
                    <i class="fas fa-calendar-check mr-1"></i>Agendado
                </span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Detalhes -->
        <div class="space-y-1.5 text-sm text-gray-400 flex-1">
            <div class="flex items-center gap-2">
                <i class="fas fa-user w-4 text-gray-600 shrink-0"></i>
                <span class="truncate"><?= htmlspecialchars($vnome) ?></span>
            </div>
            <?php if (!empty($ct['observacoes'])): ?>
            <div class="flex items-start gap-2">
                <i class="fas fa-note-sticky w-4 text-yellow-600 shrink-0 mt-0.5"></i>
                <span class="text-xs text-yellow-400/80 leading-snug"><?= htmlspecialchars(mb_strimwidth($ct['observacoes'],0,65,'…')) ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Footer com botão carregado -->
        <div class="mt-3 pt-3 border-t border-gray-700 flex justify-between items-center"
             onclick="event.stopPropagation()">
            <span class="text-xs text-gray-500 group-hover:text-yellow-400 transition flex items-center gap-1">
                <i class="fas fa-chevron-right text-xs"></i> Ver detalhes
            </span>
            <form method="POST" action="/pedidos_corte.php">
                <input type="hidden" name="corte_id" value="<?= $ct['id'] ?>">
                <input type="hidden" name="acao"     value="carregado">
                <button type="submit"
                        onclick="return confirm('Confirmar carregamento do corte #<?= htmlspecialchars($ct['numero_pedido']) ?>?')"
                        class="bg-emerald-700 hover:bg-emerald-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition">
                    <i class="fas fa-circle-check mr-1"></i>Carregado
                </button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<script>
function getChecks()  { return document.querySelectorAll('.check-pedido'); }
function getChecked() { return [...document.querySelectorAll('.check-pedido:checked')]; }
function atualizarSelecao() {
    const sel = getChecked(), todos = getChecks();
    document.getElementById('qtd-sel').textContent = sel.length;
    document.getElementById('barra-massa').classList.toggle('hidden', sel.length === 0);
    const cb = document.getElementById('sel-todos');
    cb.indeterminate = sel.length > 0 && sel.length < todos.length;
    cb.checked = todos.length > 0 && sel.length === todos.length;
}
function toggleTodos(cb) { getChecks().forEach(c => c.checked = cb.checked); atualizarSelecao(); }
function desmarcarTodos() { getChecks().forEach(c => c.checked = false); document.getElementById('sel-todos').checked = false; atualizarSelecao(); }
function trocarMassa(s) {
    const sel = getChecked();
    if (!sel.length) return;
    const labels = { agendado_expedicao:'Agendado Expedição', em_rota:'Em Rota', entregue:'Entregue' };
    if (!confirm(`Alterar ${sel.length} pedido(s) para "${labels[s]}"?`)) return;
    document.getElementById('campo-novo-status').value = s;
    document.getElementById('form-massa').submit();
}
</script>

<?php include 'includes/footer.php'; ?>
