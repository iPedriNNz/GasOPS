<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

$role = $_SESSION['role'];
$uid  = $_SESSION['user_id'];

// Salvar observações (vendedor nos próprios agendamentos)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_obs'])) {
    $pedido_id = (int)($_POST['pedido_id'] ?? 0);
    $obs = trim($_POST['observacoes'] ?? '');
    $chk = $pdo->prepare("SELECT vendedor_id FROM pedidos WHERE id = ?");
    $chk->execute([$pedido_id]);
    $p = $chk->fetch();
    if ($p && $p['vendedor_id'] == $uid) {
        $pdo->prepare("UPDATE pedidos SET observacoes = ? WHERE id = ?")->execute([$obs, $pedido_id]);
        $_SESSION['toast'] = ['msg' => 'Observação salva!', 'type' => 'success'];
    }
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}

$where  = $role === 'vendedor' ? "AND p.vendedor_id = $uid" : "";
$busca  = trim($_GET['busca'] ?? '');
$bwhere = $busca ? "AND (p.numero_pedido LIKE ? OR p.cliente_nome LIKE ?)" : "";
$params = $busca ? ["%$busca%", "%$busca%"] : [];

// ── Abas: Ativos / Finalizados ────────────────────────────────
$aba_ativa = $_GET['aba'] ?? 'ativos';
$arquivado_where = $aba_ativa === 'finalizados' ? "AND p.arquivado = 1" : "AND p.arquivado = 0";

$pedidos = $pdo->prepare("
    SELECT p.*, r.nome AS rota_nome,
           u.nome AS vendedor_nome, u.apelido AS vendedor_apelido,
           'pedido' AS item_tipo
    FROM pedidos p
    LEFT JOIN rotas r ON p.rota_id = r.id
    LEFT JOIN usuarios u ON p.vendedor_id = u.id
    WHERE 1=1 $arquivado_where $where $bwhere
    ORDER BY
        CASE WHEN p.data_fechamento IS NOT NULL AND p.data_fechamento != '0000-00-00'
                  AND p.data_fechamento < CURDATE()
                  AND p.status NOT IN('em_rota','entregue') THEN 0 ELSE 1 END,
        CASE p.status
          WHEN 'agendado_vendedor'  THEN 1
          WHEN 'agendado_expedicao' THEN 2
          WHEN 'em_rota'            THEN 3
          WHEN 'entregue'           THEN 4
          ELSE 5
        END,
        p.data_fechamento ASC, p.data_cadastro DESC
    LIMIT 100
");
$pedidos->execute($params);
$pedidos = $pedidos->fetchAll();

// ── Cortes agendados do vendedor ──────────────────────────────
$cortes_agendados = [];
try {
    $stc = $pdo->prepare("
        SELECT pc.*,
               u.nome AS vendedor_nome, u.apelido AS vendedor_apelido,
               NULL AS rota_nome,
               pc.data_agendamento AS data_fechamento,
               pc.created_at      AS data_cadastro,
               'agendado'         AS status,
               CONCAT('corte_', LOWER(pc.tipo)) AS item_tipo
        FROM pedidos_corte pc
        LEFT JOIN usuarios u ON pc.vendedor_id = u.id
        WHERE pc.arquivado = 0
          AND pc.status = 'agendado'
          AND pc.data_agendamento IS NOT NULL
          AND pc.vendedor_id = ?
        ORDER BY pc.data_agendamento ASC
    ");
    $stc->execute([$uid]);
    $cortes_agendados = $stc->fetchAll();
} catch (Exception $e) { $cortes_agendados = []; }

// ── Mesclar e ordenar ─────────────────────────────────────────
$todos = array_merge($pedidos, $cortes_agendados);
usort($todos, function($a, $b) {
    $is_corte_a = str_starts_with($a['item_tipo'] ?? 'pedido', 'corte');
    $is_corte_b = str_starts_with($b['item_tipo'] ?? 'pedido', 'corte');
    $atrasado_a = !$is_corte_a && isAtrasado($a['data_fechamento'], $a['status']);
    $atrasado_b = !$is_corte_b && isAtrasado($b['data_fechamento'], $b['status']);

    if ($atrasado_a !== $atrasado_b) return $atrasado_a ? -1 : 1;

    $prioridade = ['agendado_vendedor'=>1,'agendado_expedicao'=>2,'em_rota'=>3,'entregue'=>4];
    $pa = $prioridade[$a['status'] ?? ''] ?? 5;
    $pb = $prioridade[$b['status'] ?? ''] ?? 5;
    if ($pa !== $pb) return $pa <=> $pb;

    return strtotime($a['data_fechamento'] ?? '2099-12-31')
       <=> strtotime($b['data_fechamento'] ?? '2099-12-31');
});
$pedidos = $todos;

// ── Contadores — BUG CORRIGIDO ────────────────────────────────
// Bug original: ($p['item_tipo'] ?? '' !== 'pedido') avaliava errado por precedência do ??
// Correto: checar se item_tipo NÃO é 'pedido' usando parênteses explícitos
$contadores = [];
foreach ($pedidos as $p) {
    $is_corte = str_starts_with($p['item_tipo'] ?? 'pedido', 'corte');
    if ($is_corte) {
        // Cortes agrupados num único contador 'corte'
        $s = 'corte';
    } elseif (isAtrasado($p['data_fechamento'], $p['status'])) {
        $s = 'atrasado';
    } else {
        $s = $p['status'];
    }
    $contadores[$s] = ($contadores[$s] ?? 0) + 1;
}
?>
<?php include 'includes/header.php'; ?>

<div class="flex flex-wrap justify-between items-start gap-4 mb-6">
    <div>
        <h1 class="text-3xl font-bold text-[var(--primary)] mb-3">
            <?= $role === 'vendedor' ? 'Meus Agendamentos' : 'Todos os Agendamentos' ?>
        </h1>

        <!-- Abas: Ativos / Finalizados -->
        <?php if ($role === 'vendedor'): ?>
        <div class="flex gap-2 mb-4 border-b border-gray-700">
            <a href="?aba=ativos<?= $busca ? '&busca=' . urlencode($busca) : '' ?>"
               class="px-4 py-2 font-bold transition <?= $aba_ativa === 'ativos' ? 'text-[var(--primary)] border-b-2 border-[var(--primary)]' : 'text-gray-400 hover:text-gray-300' ?>">
                <i class="fas fa-list-check mr-2"></i>Ativos
            </a>
            <a href="?aba=finalizados<?= $busca ? '&busca=' . urlencode($busca) : '' ?>"
               class="px-4 py-2 font-bold transition <?= $aba_ativa === 'finalizados' ? 'text-[var(--primary)] border-b-2 border-[var(--primary)]' : 'text-gray-400 hover:text-gray-300' ?>">
                <i class="fas fa-check-circle mr-2"></i>Finalizados
            </a>
        </div>
        <?php endif; ?>

        <!-- Filtros por status — BUG CORRIGIDO: contadores agora mapeiam corretamente -->
        <div class="flex flex-wrap gap-2" id="filtro-legenda">
            <?php
            $legendas = [
                'todos'              => ['Todos',           'bg-gray-600',   'fa-list',              array_sum($contadores)],
                'atrasado'           => ['Atrasados',       'bg-red-600',    'fa-circle-exclamation', $contadores['atrasado'] ?? 0],
                'agendado_vendedor'  => ['Ag. Vendedor',    'bg-yellow-600', 'fa-file-pen',           $contadores['agendado_vendedor'] ?? 0],
                'agendado_expedicao' => ['Ag. Expedição',   'bg-blue-600',   'fa-box',                $contadores['agendado_expedicao'] ?? 0],
                'em_rota'            => ['Em Rota',         'bg-purple-600', 'fa-truck',              $contadores['em_rota'] ?? 0],
                'entregue'           => ['Entregues',       'bg-green-600',  'fa-circle-check',       $contadores['entregue'] ?? 0],
                'corte'              => ['Cortes Ag.',      'bg-orange-600', 'fa-scissors',           $contadores['corte'] ?? 0],
            ];
            foreach ($legendas as $key => [$label, $cls, $icon, $cnt]):
                if ($cnt === 0 && $key !== 'todos') continue;
            ?>
            <button onclick="filtrarCards('<?= $key ?>')"
                    data-filtro="<?= $key ?>"
                    class="filtro-btn flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold transition text-white <?= $cls ?>
                           <?= $key === 'todos' ? 'ring-2 ring-white/50' : 'opacity-70 hover:opacity-100' ?>">
                <i class="fas <?= $icon ?>"></i>
                <?= $label ?>
                <span class="bg-black/30 rounded-full px-1.5"><?= $cnt ?></span>
            </button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="flex gap-3 items-start">
        <form method="GET" class="flex gap-2">
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="busca" value="<?= htmlspecialchars($busca) ?>"
                       placeholder="Buscar pedido..."
                       class="pl-8 pr-3 py-2 bg-gray-800 border border-gray-700 rounded-xl text-sm focus:border-[var(--primary)] focus:outline-none w-44">
            </div>
        </form>
        <?php if (in_array($role, ['vendedor','admin'])): ?>
        <button onclick="document.getElementById('modal-novo-ag').classList.remove('hidden')"
                class="btn-primary px-4 py-2.5 rounded-xl text-sm font-bold hover:opacity-90 flex items-center gap-2">
            <i class="fas fa-plus"></i> Novo Agendamento
        </button>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($pedidos)): ?>
<div class="glass-card rounded-2xl p-16 text-center">
    <i class="fas fa-inbox text-5xl text-gray-600 mb-4"></i>
    <p class="text-gray-400">Nenhum agendamento encontrado.</p>
    <?php if ($role !== 'expedicao'): ?>
    <a href="cadastro_pedido.php" class="btn-primary inline-block mt-4 px-6 py-3 rounded-xl font-bold hover:opacity-90">
        <i class="fas fa-plus mr-2"></i>Criar primeiro agendamento
    </a>
    <?php endif; ?>
</div>
<?php else: ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" id="cards-container">
<?php foreach ($pedidos as $p):
    // item_tipo agora é 'pedido' ou 'corte_pj' / 'corte_pf' (gerado via CONCAT no SQL)
    $is_corte   = str_starts_with($p['item_tipo'] ?? 'pedido', 'corte');
    $atrasado   = !$is_corte && isAtrasado($p['data_fechamento'], $p['status']);
    $link       = $is_corte ? 'detalhes_pedido_corte.php' : 'detalhes_pedido.php';
    $tipo_label = $is_corte ? ('CORTE ' . strtoupper($p['tipo'] ?? '')) : '';

    [$stxt, $scls, $sico] = $is_corte
        ? ['Agendado', 'bg-blue-700 text-white', 'fa-calendar-check']
        : getStatusDisplay($p);

    // data-status para filtro JS — cortes usam 'corte', pedidos usam status real
    $filtro_key = $is_corte
        ? 'corte'
        : ($atrasado ? 'atrasado' : $p['status']);

    $border_cls = $atrasado
        ? 'border-red-500 blink-urgent'
        : ($is_corte
            ? 'border-orange-600'
            : match($p['status']) {
                'em_rota'  => 'border-purple-600',
                'entregue' => 'border-green-700',
                default    => 'border-gray-700',
            });
?>
<a href="<?= $link ?>?id=<?= $p['id'] ?>&return_url=<?= urlencode($_SERVER['REQUEST_URI']) ?>"
   data-status="<?= $filtro_key ?>"
   class="card-pedido block glass-card border-2 <?= $border_cls ?> rounded-2xl p-5 transition group">

    <div class="flex justify-between items-start mb-3">
        <div>
            <p class="font-bold text-lg group-hover:text-[var(--primary)] transition">
                #<?= htmlspecialchars($p['numero_pedido']) ?>
            </p>
            <p class="text-gray-300 text-sm font-medium"><?= htmlspecialchars($p['cliente_nome']) ?></p>
        </div>
        <div class="flex flex-col gap-1.5 items-end">
            <?php if ($tipo_label): ?>
            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-orange-700 text-orange-200">
                <i class="fas fa-scissors"></i> <?= $tipo_label ?>
            </span>
            <?php endif; ?>
            <span class="status-badge <?php
                if ($atrasado)                   echo 'error';
                elseif ($is_corte)               echo 'success';
                elseif ($p['status']==='em_rota') echo 'warning';
                elseif ($p['status']==='entregue')echo 'success';
                else                              echo 'info';
            ?>">
                <i class="fas <?= $sico ?>"></i><?= $stxt ?>
            </span>
        </div>
    </div>

    <div class="space-y-1.5 text-sm text-gray-400">
        <?php if ($p['rota_nome']): ?>
        <div class="flex items-center gap-2">
            <i class="fas fa-route w-4 text-gray-600"></i>
            <span><?= htmlspecialchars($p['rota_nome']) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($p['data_fechamento'] && $p['data_fechamento'] != '0000-00-00'): ?>
        <div class="flex items-center gap-2 <?= $atrasado ? 'text-red-400 font-bold' : '' ?>">
            <i class="fas fa-calendar w-4 <?= $atrasado ? 'text-red-400' : 'text-gray-600' ?>"></i>
            <span><?= date('d/m/Y', strtotime($p['data_fechamento'])) ?></span>
            <?php if ($atrasado): ?>
            <span class="blink-urgent text-red-400 text-xs">⚠ ATRASADO</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($role !== 'vendedor' && ($p['vendedor_nome'] ?? '')): ?>
        <div class="flex items-center gap-2">
            <i class="fas fa-user w-4 text-gray-600"></i>
            <span><?= htmlspecialchars($p['vendedor_apelido'] ?: $p['vendedor_nome']) ?></span>
        </div>
        <?php endif; ?>

        <?php if ($p['observacoes'] ?? null): ?>
        <div class="mt-2 p-2 bg-yellow-900/30 rounded border border-yellow-800/50 flex justify-between items-start gap-2">
            <p class="text-yellow-400/80 text-xs flex-1">
                <i class="fas fa-sticky-note text-yellow-600 mr-1"></i>
                <?= htmlspecialchars(mb_strimwidth($p['observacoes'], 0, 100, '...')) ?>
            </p>
            <?php if ($role === 'vendedor' && !$is_corte): ?>
            <button onclick="event.stopPropagation(); editarObs(<?= $p['id'] ?>, `<?= addslashes($p['observacoes'] ?? '') ?>`)"
                    class="text-yellow-500 hover:text-yellow-300 text-xs shrink-0">
                <i class="fas fa-pen-to-square"></i>
            </button>
            <?php endif; ?>
        </div>
        <?php elseif ($role === 'vendedor' && !$is_corte): ?>
        <div class="mt-2 text-xs text-gray-500">
            <button onclick="event.stopPropagation(); editarObs(<?= $p['id'] ?>, '')"
                    class="text-blue-400 hover:text-blue-300">
                <i class="fas fa-plus mr-1"></i>Adicionar observação
            </button>
        </div>
        <?php endif; ?>
    </div>

    <div class="mt-3 pt-3 border-t border-gray-700 flex justify-between items-center">
        <span class="text-xs text-gray-600">
            Cadastrado <?= date('d/m H:i', strtotime($p['data_cadastro'])) ?>
        </span>
        <i class="fas fa-chevron-right text-gray-600 group-hover:text-[var(--primary)] transition text-xs"></i>
    </div>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<script>
let filtroAtivo = 'todos';

function filtrarCards(filtro) {
    filtroAtivo = filtro;

    // Atualiza visual dos botões
    document.querySelectorAll('.filtro-btn').forEach(btn => {
        const ativo = btn.dataset.filtro === filtro;
        btn.style.opacity    = ativo ? '1' : '0.5';
        btn.style.outline    = ativo ? '2px solid rgba(255,255,255,0.5)' : 'none';
        btn.style.outlineOffset = '2px';
    });

    // Mostra/oculta cards
    document.querySelectorAll('.card-pedido').forEach(card => {
        const match = filtro === 'todos' || card.dataset.status === filtro;
        card.style.display = match ? '' : 'none';
    });
}
</script>

<!-- Modal: Novo Agendamento -->
<?php $rotas_ag = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll(); ?>
<div id="modal-novo-ag" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm"
         onclick="document.getElementById('modal-novo-ag').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-lg shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center p-5 border-b border-gray-700 sticky top-0 bg-gray-900 z-10">
                <h2 class="text-xl font-bold text-[var(--primary)]"><i class="fas fa-plus mr-2"></i>Novo Agendamento</h2>
                <button onclick="document.getElementById('modal-novo-ag').classList.add('hidden')"
                        class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <form method="POST" action="cadastro_pedido.php" class="p-5 space-y-4">
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Número do Pedido *</label>
                    <input type="text" name="numero_pedido" required
                           class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                </div>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Cliente *</label>
                    <input type="text" name="cliente_nome" required
                           class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                </div>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Rota *</label>
                    <select name="rota_id" required
                            class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                        <option value="">Selecione uma rota</option>
                        <?php foreach ($rotas_ag as $rota): ?>
                        <option value="<?= $rota['id'] ?>"><?= htmlspecialchars($rota['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-center gap-3">
                    <input type="checkbox" id="modal_tem_data" name="tem_data_fechamento"
                           class="w-5 h-5 text-[var(--primary)] bg-gray-700 border-gray-600 rounded"
                           onchange="document.getElementById('modal_data_group').classList.toggle('hidden',!this.checked)">
                    <label for="modal_tem_data" class="text-gray-300 text-sm">
                        Marcar apenas se já tenho uma data de fechamento agendada
                    </label>
                </div>
                <div id="modal_data_group" class="hidden">
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Data de Fechamento</label>
                    <input type="date" name="data_fechamento"
                           class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                </div>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Observações</label>
                    <textarea name="observacoes" rows="3"
                              class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm"
                              placeholder="Informações adicionais..."></textarea>
                </div>
                <div class="flex gap-3 pt-2">
                    <button type="submit"
                            class="flex-1 btn-primary py-3 rounded-xl font-bold hover:opacity-90 transition">
                        <i class="fas fa-check mr-2"></i>Cadastrar Pedido
                    </button>
                    <button type="button"
                            onclick="document.getElementById('modal-novo-ag').classList.add('hidden')"
                            class="flex-1 bg-gray-700 hover:bg-gray-600 py-3 rounded-xl font-bold transition">
                        Cancelar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Editar Observação -->
<div id="modal-editar-obs" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-gray-800 border border-gray-700 rounded-2xl max-w-md w-full p-6">
        <h2 class="text-lg font-bold text-gray-200 mb-4">
            <i class="fas fa-sticky-note text-yellow-400 mr-2"></i>Editar Observação
        </h2>
        <form method="POST" id="form-editar-obs">
            <input type="hidden" name="pedido_id" id="obs-pedido-id">
            <input type="hidden" name="salvar_obs" value="1">
            <textarea name="observacoes" id="obs-texto" rows="4"
                      placeholder="Adicione uma observação..."
                      class="w-full p-3 bg-gray-900 border border-gray-600 rounded-xl text-sm
                             focus:border-yellow-400 focus:outline-none text-white"></textarea>
            <div class="flex gap-3 mt-4">
                <button type="submit" class="flex-1 btn-primary py-2 rounded-lg font-bold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i>Salvar
                </button>
                <button type="button" onclick="fecharModalObs()"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 py-2 rounded-lg font-bold transition">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function editarObs(pedidoId, obsText) {
    document.getElementById('obs-pedido-id').value = pedidoId;
    document.getElementById('obs-texto').value     = obsText;
    document.getElementById('modal-editar-obs').classList.remove('hidden');
    setTimeout(() => document.getElementById('obs-texto').focus(), 100);
}
function fecharModalObs() {
    document.getElementById('modal-editar-obs').classList.add('hidden');
}
document.getElementById('modal-editar-obs').addEventListener('click', function(e) {
    if (e.target === this) fecharModalObs();
});
</script>

<?php include 'includes/footer.php'; ?>