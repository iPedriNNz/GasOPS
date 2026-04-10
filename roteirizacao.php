<?php
/**
 * roteirizacao.php — Sequência de Referência para Roteirização
 * Roles: admin, expedicao, gestor
 *
 * Mostra a sequência histórica de clientes por rota com base nos
 * pares de precedência acumulados nos mapas OTIF importados.
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}

$rota_id  = (int)($_GET['rota'] ?? 0);
$busca    = trim($_GET['q'] ?? '');

// Rotas disponíveis (que têm histórico de precedência)
try {
    $rotas_com_hist = $pdo->query("
        SELECT r.id, r.nome, COUNT(DISTINCT cr.cliente_nome) AS total_clientes,
               COUNT(DISTINCT p.mapa_id_proxy) AS total_mapas
        FROM rotas r
        JOIN otif_cliente_rota cr ON cr.rota_id = r.id
        -- proxy para contar mapas únicos via ultimo_mapa
        LEFT JOIN (SELECT DISTINCT rota_id, ultimo_mapa AS mapa_id_proxy FROM otif_cliente_rota WHERE ultimo_mapa IS NOT NULL) p
               ON p.rota_id = r.id
        GROUP BY r.id, r.nome
        ORDER BY r.nome
    ")->fetchAll();
} catch (Throwable $e) {
    $rotas_com_hist = [];
}

// Todas as rotas para o select (incluindo sem histórico ainda)
try {
    $todas_rotas = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll();
} catch (Throwable $e) {
    $todas_rotas = [];
}

// ── Calcular sequência de referência para a rota selecionada ──
$sequencia      = [];   // lista ordenada de clientes
$sem_historico  = false;

if ($rota_id) {
    try {
        // 1. Buscar todos os clientes da rota com frequência
        $clientes_rota = $pdo->prepare("
            SELECT cliente_nome, total_mapas
            FROM otif_cliente_rota
            WHERE rota_id = ?
            ORDER BY total_mapas DESC
        ");
        $clientes_rota->execute([$rota_id]);
        $clientes_rota = $clientes_rota->fetchAll(PDO::FETCH_KEY_PAIR); // nome => total_mapas

        if (empty($clientes_rota)) {
            $sem_historico = true;
        } else {
            // 2. Buscar posição média de cada cliente (sem depender de VIEW)
            $posicoes = $pdo->prepare("
                SELECT cliente_nome,
                       ROUND(SUM(posicao * frequencia) / SUM(frequencia), 2) AS posicao_media,
                       SUM(frequencia) AS total_aparicoes,
                       MIN(posicao) AS posicao_minima,
                       MAX(posicao) AS posicao_maxima
                FROM otif_cliente_posicao
                WHERE rota_id = ?
                GROUP BY cliente_nome
            ");
            $posicoes->execute([$rota_id]);
            $posicoes = $posicoes->fetchAll(PDO::FETCH_KEY_PAIR); // nome => [posicao_media, total_aparicoes, ...]

            // 3. Buscar todos os pares de precedência da rota
            $pares = $pdo->prepare("
                SELECT cliente_a, cliente_b, contagem
                FROM otif_precedencia
                WHERE rota_id = ?
            ");
            $pares->execute([$rota_id]);
            $pares = $pares->fetchAll();

            // 4. Montar matriz de "vitórias": score[A][B] = contagem de vezes que A precedeu B
            $score = [];
            foreach ($pares as $p) {
                $score[$p['cliente_a']][$p['cliente_b']] = (int)$p['contagem'];
            }

            // 5. Ordenar clientes:
            //    Prioridade 1: Usar posição média se disponível (clientes com histórico de posição)
            //    Prioridade 2: Usar precedência (pares de clientes)
            //    Prioridade 3: Usar frequência (mais mapas = mais confiável)
            $nomes = array_keys($clientes_rota);
            usort($nomes, function($a, $b) use ($score, $clientes_rota, $posicoes) {
                // Se ambos têm posição média, ordenar por ela
                $pos_a = $posicoes[$a]['posicao_media'] ?? null;
                $pos_b = $posicoes[$b]['posicao_media'] ?? null;

                if ($pos_a !== null && $pos_b !== null) {
                    // Diferença > 0.5 = diferença significativa, usar posição
                    if (abs($pos_a - $pos_b) > 0.5) {
                        return $pos_a <=> $pos_b; // menor posição vem primeiro
                    }
                }

                // Fallback para precedência
                $a_vence_b = $score[$a][$b] ?? 0;
                $b_vence_a = $score[$b][$a] ?? 0;
                if ($a_vence_b !== $b_vence_a) return $b_vence_a - $a_vence_b; // maior vitória vem antes

                // Fallback para frequência
                return ($clientes_rota[$b] ?? 0) - ($clientes_rota[$a] ?? 0);
            });

            // 6. Montar array final com metadados
            foreach ($nomes as $pos => $nome) {
                $freq       = $clientes_rota[$nome] ?? 1;
                // Flag: cliente novo = apareceu em apenas 1 mapa
                $is_novo    = $freq === 1;
                $sequencia[] = [
                    'nome'    => $nome,
                    'freq'    => $freq,
                    'is_novo' => $is_novo,
                    'pos'     => $pos + 1,
                ];
            }
        }
    } catch (Throwable $e) {
        $sem_historico = true;
        error_log("[roteirizacao] " . $e->getMessage());
    }
}

// Nome da rota selecionada
$rota_nome = '';
foreach ($todas_rotas as $r) {
    if ($r['id'] === $rota_id) { $rota_nome = $r['nome']; break; }
}

include 'includes/header.php';
?>

<!-- ══ Cabeçalho ══════════════════════════════════════════════ -->
<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="/otif.php" class="text-gray-500 hover:text-gray-300 text-sm transition">
            <i class="fas fa-arrow-left mr-1"></i>OTIF
        </a>
        <span class="text-gray-700">/</span>
        <h1 class="text-xl font-black text-[var(--primary)] flex items-center gap-2">
            <i class="fas fa-route"></i> Roteirização
        </h1>
    </div>
</div>

<!-- ══ Seletor de Rota ════════════════════════════════════════ -->
<div class="glass-card rounded-2xl p-5 mb-5">
    <form method="GET" class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs text-gray-400 mb-1.5 font-semibold">Selecione a Rota</label>
            <select name="rota" onchange="this.form.submit()"
                    class="w-full px-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                <option value="">— Selecione uma rota —</option>
                <?php foreach ($todas_rotas as $r):
                    $tem_hist = false;
                    foreach ($rotas_com_hist as $rh) { if ($rh['id'] == $r['id']) { $tem_hist = true; break; } }
                ?>
                <option value="<?= $r['id'] ?>" <?= $r['id']==$rota_id?'selected':'' ?>>
                    <?= htmlspecialchars($r['nome']) ?><?= $tem_hist ? '' : ' (sem histórico)' ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($rota_id && !empty($sequencia)): ?>
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs text-gray-400 mb-1.5 font-semibold">Buscar cliente na lista</label>
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs"></i>
                <input type="text" id="busca-live" placeholder="Digite o nome..."
                       value="<?= htmlspecialchars($busca) ?>"
                       class="w-full pl-8 pr-3 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"
                       autocomplete="off">
            </div>
        </div>
        <?php endif; ?>
        <?php if ($rota_id): ?>
        <a href="?rota=<?= $rota_id ?>" class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-4 py-2.5 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-rotate-left"></i> Limpar seleção
        </a>
        <?php endif; ?>
    </form>

    <!-- Resumo da rota selecionada -->
    <?php if ($rota_id && !empty($sequencia)):
        $total_novos = count(array_filter($sequencia, fn($c) => $c['is_novo']));
        $total_freq  = count($sequencia) - $total_novos;
        foreach ($rotas_com_hist as $rh) {
            if ($rh['id'] == $rota_id) { $hist = $rh; break; }
        }
        $n_mapas = $hist['total_mapas'] ?? '—';
    ?>
    <div class="mt-4 pt-4 border-t border-gray-700 flex flex-wrap gap-4 text-sm">
        <div class="flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 flex-shrink-0"></span>
            <span class="text-gray-400"><span class="text-emerald-400 font-bold"><?= $total_freq ?></span> clientes frequentes</span>
        </div>
        <div class="flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-yellow-500 flex-shrink-0"></span>
            <span class="text-gray-400"><span class="text-yellow-400 font-bold"><?= $total_novos ?></span> clientes novos (1 aparição)</span>
        </div>
        <div class="flex items-center gap-2">
            <i class="fas fa-map text-gray-600 text-xs"></i>
            <span class="text-gray-500">Baseado em <span class="text-gray-300 font-semibold"><?= $n_mapas ?></span> mapas históricos</span>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if (!$rota_id): ?>
<!-- ══ Estado inicial: Cards de rotas com histórico ══════════ -->
<?php if (!empty($rotas_com_hist)): ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($rotas_com_hist as $rh): ?>
    <a href="?rota=<?= $rh['id'] ?>"
       class="glass-card rounded-2xl p-5 hover:border-[var(--primary)] border border-gray-700 transition cursor-pointer group">
        <div class="flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
                <p class="font-bold text-white group-hover:text-[var(--primary)] transition truncate">
                    <?= htmlspecialchars($rh['nome']) ?>
                </p>
                <p class="text-xs text-gray-500 mt-1">
                    <?= $rh['total_clientes'] ?> clientes · <?= $rh['total_mapas'] ?> mapas
                </p>
            </div>
            <i class="fas fa-chevron-right text-gray-600 group-hover:text-[var(--primary)] transition flex-shrink-0 mt-1"></i>
        </div>
    </a>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="glass-card rounded-2xl p-12 text-center">
    <i class="fas fa-route text-4xl text-gray-700 mb-4 block"></i>
    <p class="text-gray-400 font-semibold mb-1">Nenhum histórico ainda</p>
    <p class="text-gray-600 text-sm">Importe mapas via CSV no módulo OTIF para construir o histórico de sequências.</p>
    <a href="/otif.php" class="inline-flex items-center gap-2 mt-4 btn-primary px-5 py-2.5 rounded-xl text-sm font-bold">
        <i class="fas fa-file-csv"></i> Ir para OTIF
    </a>
</div>
<?php endif; ?>

<?php elseif ($sem_historico): ?>
<!-- ══ Rota sem histórico ══════════════════════════════════════ -->
<div class="glass-card rounded-2xl p-12 text-center">
    <i class="fas fa-inbox text-4xl text-gray-700 mb-4 block"></i>
    <p class="text-gray-400 font-semibold mb-1">Sem histórico para esta rota</p>
    <p class="text-gray-600 text-sm">Nenhum mapa desta rota foi importado ainda. Importe CSVs com a rota <strong class="text-gray-400"><?= htmlspecialchars($rota_nome) ?></strong> selecionada.</p>
</div>

<?php else: ?>
<!-- ══ Sequência de Referência ════════════════════════════════ -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

    <!-- Lista completa de referência -->
    <div class="glass-card rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-700 flex justify-between items-center">
            <h2 class="font-bold text-gray-200 flex items-center gap-2">
                <i class="fas fa-list-ol text-[var(--primary)]"></i>
                Sequência de Referência
                <span class="text-xs font-normal text-gray-500 ml-1">(<?= count($sequencia) ?> clientes)</span>
            </h2>
            <button onclick="selecionarTodos()" class="text-xs text-gray-500 hover:text-[var(--primary)] transition">
                Marcar todos
            </button>
        </div>

        <!-- Lista scrollável -->
        <div class="max-h-[65vh] overflow-y-auto" id="lista-referencia">
            <?php foreach ($sequencia as $item): ?>
            <label id="row-<?= $item['pos'] ?>"
                   data-nome="<?= htmlspecialchars(strtolower($item['nome'])) ?>"
                   class="flex items-center gap-3 px-4 py-3 border-b border-gray-700/50 last:border-0 cursor-pointer hover:bg-gray-700/30 transition select-none group cliente-row
                          <?= $item['is_novo'] ? 'bg-yellow-950/10' : '' ?>">

                <!-- Checkbox -->
                <input type="checkbox"
                       class="cliente-check w-4 h-4 rounded accent-[var(--primary)] flex-shrink-0"
                       data-nome="<?= htmlspecialchars($item['nome']) ?>"
                       data-pos="<?= $item['pos'] ?>"
                       data-novo="<?= $item['is_novo'] ? '1' : '0' ?>"
                       onchange="atualizarRota()">

                <!-- Número da posição -->
                <span class="text-gray-600 text-xs font-mono w-6 flex-shrink-0 text-right"><?= $item['pos'] ?>.</span>

                <!-- Nome do cliente -->
                <span class="flex-1 text-sm <?= $item['is_novo'] ? 'text-yellow-300' : 'text-gray-200' ?> font-medium truncate"
                      title="<?= htmlspecialchars($item['nome']) ?>">
                    <?= htmlspecialchars($item['nome']) ?>
                </span>

                <!-- Badge frequência / novo -->
                <?php if ($item['is_novo']): ?>
                <span class="flex-shrink-0 bg-yellow-900/60 text-yellow-400 text-[10px] font-bold px-2 py-0.5 rounded-full border border-yellow-700/50"
                      title="Apareceu em apenas 1 mapa — posição estimada">
                    provável
                </span>
                <?php else: ?>
                <span class="flex-shrink-0 text-[10px] text-gray-600" title="Apareceu em <?= $item['freq'] ?> mapas">
                    <?= $item['freq'] ?>× 
                </span>
                <?php endif; ?>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Rota do dia montada -->
    <div class="glass-card rounded-2xl overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-gray-700 flex justify-between items-center flex-shrink-0">
            <h2 class="font-bold text-gray-200 flex items-center gap-2">
                <i class="fas fa-truck text-emerald-400"></i>
                Rota do Dia
                <span class="text-xs font-normal text-gray-500 ml-1" id="rota-count">(0 paradas)</span>
            </h2>
            <div class="flex gap-2">
                <button onclick="copiarRota()" id="btn-copiar"
                        class="hidden text-xs bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg transition flex items-center gap-1.5">
                    <i class="fas fa-copy"></i> Copiar
                </button>
                <button onclick="limparRota()"
                        class="text-xs text-gray-600 hover:text-red-400 transition">
                    Limpar
                </button>
            </div>
        </div>

        <!-- Estado vazio -->
        <div id="rota-vazia" class="flex-1 flex flex-col items-center justify-center p-8 text-center">
            <i class="fas fa-map-pin text-3xl text-gray-700 mb-3 block"></i>
            <p class="text-gray-500 text-sm">Marque os clientes que fizeram pedido hoje</p>
            <p class="text-gray-700 text-xs mt-1">A rota será montada automaticamente na sequência sugerida</p>
        </div>

        <!-- Lista da rota do dia -->
        <div id="rota-lista" class="hidden flex-1 overflow-y-auto max-h-[65vh]"></div>

        <!-- Rodapé com totais -->
        <div id="rota-footer" class="hidden px-5 py-3 border-t border-gray-700 flex-shrink-0">
            <div class="flex justify-between text-xs text-gray-500">
                <span id="rota-resumo-freq" class="text-emerald-500"></span>
                <span id="rota-resumo-novo" class="text-yellow-500"></span>
            </div>
            <p class="text-[10px] text-gray-700 mt-1">
                <i class="fas fa-circle-info mr-1"></i>
                Clientes marcados como "provável" tiveram posição estimada com base em 1 aparição.
            </p>
        </div>
    </div>

</div>

<!-- ══ Legenda ════════════════════════════════════════════════ -->
<div class="mt-4 flex flex-wrap gap-4 text-xs text-gray-600">
    <span class="flex items-center gap-1.5">
        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
        Cliente frequente — posição baseada em múltiplos mapas
    </span>
    <span class="flex items-center gap-1.5">
        <span class="w-2 h-2 rounded-full bg-yellow-500"></span>
        Cliente novo — posição estimada por 1 aparição (verificar antes de usar)
    </span>
</div>

<script>
// ── Estado ────────────────────────────────────────────────────
// Sequência completa de referência (ordem da lista PHP)
const SEQ_REF = <?= json_encode(array_map(fn($c) => [
    'nome' => $c['nome'],
    'pos'  => $c['pos'],
    'novo' => $c['is_novo'],
    'freq' => $c['freq'],
], $sequencia), JSON_HEX_TAG|JSON_UNESCAPED_UNICODE) ?>;

// Mapa de posição para lookup rápido: nome → pos na sequência de referência
const POS_MAP = {};
SEQ_REF.forEach(c => { POS_MAP[c.nome] = c.pos; });

// ── Busca ao vivo ─────────────────────────────────────────────
const buscaInput = document.getElementById('busca-live');
if (buscaInput) {
    buscaInput.addEventListener('input', () => {
        const q = buscaInput.value.toLowerCase().trim();
        document.querySelectorAll('.cliente-row').forEach(row => {
            const nome = row.getAttribute('data-nome') || '';
            row.style.display = (!q || nome.includes(q)) ? '' : 'none';
        });
    });
}

// ── Atualizar rota do dia ─────────────────────────────────────
function atualizarRota() {
    const checks = [...document.querySelectorAll('.cliente-check:checked')];

    const rotaVazia  = document.getElementById('rota-vazia');
    const rotaLista  = document.getElementById('rota-lista');
    const rotaFooter = document.getElementById('rota-footer');
    const rotaCount  = document.getElementById('rota-count');
    const btnCopiar  = document.getElementById('btn-copiar');

    if (checks.length === 0) {
        rotaVazia.classList.remove('hidden');
        rotaLista.classList.add('hidden');
        rotaFooter.classList.add('hidden');
        btnCopiar.classList.add('hidden');
        rotaCount.textContent = '(0 paradas)';
        return;
    }

    // Ordenar pela posição de referência
    const selecionados = checks.map(ch => ({
        nome: ch.getAttribute('data-nome'),
        pos:  parseInt(ch.getAttribute('data-pos')),
        novo: ch.getAttribute('data-novo') === '1',
    })).sort((a, b) => a.pos - b.pos);

    // Renderizar
    let html = '';
    let nFreq = 0, nNovo = 0;
    selecionados.forEach((c, i) => {
        if (c.novo) nNovo++; else nFreq++;
        html += `
        <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-700/50 last:border-0 ${c.novo ? 'bg-yellow-950/10' : ''}">
            <span class="text-gray-600 text-xs font-mono w-5 text-right flex-shrink-0">${i + 1}.</span>
            <span class="flex-1 text-sm ${c.novo ? 'text-yellow-300' : 'text-gray-200'} font-medium truncate" title="${c.nome.replace(/"/g,'&quot;')}">${c.nome}</span>
            ${c.novo ? '<span class="flex-shrink-0 bg-yellow-900/50 text-yellow-400 text-[10px] font-bold px-2 py-0.5 rounded-full border border-yellow-700/50">provável</span>' : ''}
        </div>`;
    });

    rotaVazia.classList.add('hidden');
    rotaLista.classList.remove('hidden');
    rotaLista.innerHTML = html;
    rotaFooter.classList.remove('hidden');
    btnCopiar.classList.remove('hidden');

    rotaCount.textContent = `(${selecionados.length} parada${selecionados.length !== 1 ? 's' : ''})`;
    document.getElementById('rota-resumo-freq').textContent = nFreq > 0 ? `${nFreq} frequente${nFreq > 1 ? 's' : ''}` : '';
    document.getElementById('rota-resumo-novo').textContent = nNovo > 0 ? `${nNovo} ${nNovo > 1 ? 'prováveis' : 'provável'}` : '';
}

// ── Copiar rota ───────────────────────────────────────────────
function copiarRota() {
    const checks = [...document.querySelectorAll('.cliente-check:checked')];
    const selecionados = checks.map(ch => ({
        nome: ch.getAttribute('data-nome'),
        pos:  parseInt(ch.getAttribute('data-pos')),
        novo: ch.getAttribute('data-novo') === '1',
    })).sort((a, b) => a.pos - b.pos);

    const texto = selecionados.map((c, i) =>
        `${i + 1}. ${c.nome}${c.novo ? ' ⚠️' : ''}`
    ).join('\n');

    navigator.clipboard.writeText(`Rota do dia — <?= htmlspecialchars(addslashes($rota_nome)) ?>\n\n${texto}`)
        .then(() => {
            const btn = document.getElementById('btn-copiar');
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check text-emerald-400"></i> Copiado!';
            setTimeout(() => { btn.innerHTML = orig; }, 2000);
        });
}

// ── Marcar todos ──────────────────────────────────────────────
function selecionarTodos() {
    const checks = document.querySelectorAll('.cliente-check');
    // Toggle: se todos marcados, desmarca; senão marca todos visíveis
    const visiveis = [...checks].filter(ch => ch.closest('.cliente-row').style.display !== 'none');
    const todosMarcados = visiveis.every(ch => ch.checked);
    visiveis.forEach(ch => { ch.checked = !todosMarcados; });
    atualizarRota();
}

// ── Limpar seleção ────────────────────────────────────────────
function limparRota() {
    document.querySelectorAll('.cliente-check:checked').forEach(ch => { ch.checked = false; });
    atualizarRota();
}
</script>

<?php endif; ?>

<?php include 'includes/footer.php'; ?>
