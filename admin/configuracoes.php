<?php
/**
 * admin/configuracoes.php — Configurações do App
 *
 * Gerencia:
 *   - Logo e nome do app
 *   - Meta de cancelamentos por vendedor
 *   - Metas de OTIF (% com patamares alerta/crítico)
 *   - Metas de Devoluções (R$ com patamares alerta/crítico)
 *   - Intervalo de auto-refresh do dashboard
 */
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php'); exit;
}

$upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/';
$logo_path  = $upload_dir . 'logo.png';
$name_file  = $_SERVER['DOCUMENT_ROOT'] . '/app_name.txt';
$sucesso = $erro = '';

/* ── Helpers ─────────────────────────────────────────────────── */
function setCfg(PDO $pdo, string $chave, $valor): void {
    $pdo->prepare("INSERT INTO configuracoes (chave,valor) VALUES (?,?)
                   ON DUPLICATE KEY UPDATE valor=?")
        ->execute([$chave, $valor, $valor]);
}
function getCfg(PDO $pdo, string $chave, $default = null) {
    $s = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave=?");
    $s->execute([$chave]);
    $v = $s->fetchColumn();
    return $v !== false ? $v : $default;
}
function getMeta(PDO $pdo, string $tipo, string $escopo = 'geral'): ?array {
    $s = $pdo->prepare("SELECT * FROM metas WHERE tipo=? AND escopo=? AND ativo=1 LIMIT 1");
    $s->execute([$tipo, $escopo]);
    return $s->fetch() ?: null;
}

/* ── POST: Logo ──────────────────────────────────────────────── */
if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $file = $_FILES['logo'];
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png','jpg','jpeg','gif']) && $file['size'] < 2000000) {
            if (move_uploaded_file($file['tmp_name'], $logo_path)) {
                $sucesso = "Logo atualizado!";
                audit($pdo,'config_logo','configuracoes',null,'Logo atualizado');
            } else { $erro = "Erro ao mover arquivo. Suba via File Manager em htdocs/uploads/logo.png"; }
        } else { $erro = "Arquivo inválido (PNG/JPG/GIF até 2MB)."; }
    }
}

/* ── POST: Nome do app ───────────────────────────────────────── */
if (isset($_POST['salvar_nome'])) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $nome = trim($_POST['nome_app'] ?? 'Gasômetro Madeiras');
        file_put_contents($name_file, $nome);
        setCfg($pdo, 'nome_app', $nome);
        audit($pdo,'config_nome','configuracoes',null,"Nome: $nome");
        $sucesso = "Nome do app atualizado!";
    }
}

/* ── POST: Configurações gerais ──────────────────────────────── */
if (isset($_POST['salvar_geral'])) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $meta_canc = $_POST['meta_cancelamentos'] !== '' ? (int)$_POST['meta_cancelamentos'] : '';
        $refresh   = max(30, (int)($_POST['dashboard_refresh'] ?? 300));
        setCfg($pdo, 'meta_cancelamentos_mes', $meta_canc);
        setCfg($pdo, 'dashboard_refresh_segundos', $refresh);
        audit($pdo,'config_geral','configuracoes',null,"Meta canc: $meta_canc | Refresh: {$refresh}s");
        $sucesso = "Configurações salvas!";
    }
}

/* ── POST: Meta OTIF ─────────────────────────────────────────── */
if (isset($_POST['salvar_otif'])) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $meta    = max(0, min(100, (float)($_POST['otif_meta']    ?? 95)));
        $alerta  = max(0, min(100, (float)($_POST['otif_alerta']  ?? 85)));
        $critico = max(0, min(100, (float)($_POST['otif_critico'] ?? 70)));
        setCfg($pdo, 'otif_meta_pct',    $meta);
        setCfg($pdo, 'otif_alerta_pct',  $alerta);
        setCfg($pdo, 'otif_critico_pct', $critico);
        // Atualiza/insere na tabela metas também
        $existing = getMeta($pdo, 'otif', 'geral');
        if ($existing) {
            $pdo->prepare("UPDATE metas SET valor=?,valor_alerta=?,valor_critico=?,updated_at=NOW() WHERE id=?")
                ->execute([$meta, $alerta, $critico, $existing['id']]);
        } else {
            $pdo->prepare("INSERT INTO metas (tipo,escopo,valor,valor_alerta,valor_critico,descricao) VALUES ('otif','geral',?,?,?,'Meta OTIF geral')")
                ->execute([$meta, $alerta, $critico]);
        }
        audit($pdo,'config_otif','metas',null,"OTIF meta:{$meta}% alerta:{$alerta}% crítico:{$critico}%");
        $sucesso = "Meta OTIF salva!";
    }
}

/* ── POST: Meta Devoluções ───────────────────────────────────── */
if (isset($_POST['salvar_dev'])) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $valor   = max(0, (float)str_replace(['.',',' ],['','.'], $_POST['dev_valor']   ?? 5000));
        $alerta  = max(0, (float)str_replace(['.',',' ],['','.'], $_POST['dev_alerta']  ?? 3000));
        $critico = max(0, (float)str_replace(['.',',' ],['','.'], $_POST['dev_critico'] ?? 1000));
        $desc    = trim($_POST['dev_descricao'] ?? 'Meta geral de devoluções');
        $existing = getMeta($pdo, 'devolucoes', 'geral');
        if ($existing) {
            $pdo->prepare("UPDATE metas SET valor=?,valor_alerta=?,valor_critico=?,descricao=?,updated_at=NOW() WHERE id=?")
                ->execute([$valor, $alerta, $critico, $desc, $existing['id']]);
        } else {
            $pdo->prepare("INSERT INTO metas (tipo,escopo,valor,valor_alerta,valor_critico,descricao) VALUES ('devolucoes','geral',?,?,?,?)")
                ->execute([$valor, $alerta, $critico, $desc]);
        }
        audit($pdo,'config_dev','metas',null,"Devol meta:R${valor} alerta:R${alerta} crítico:R${critico}");
        $sucesso = "Meta de Devoluções salva!";
    }
}

/* ── POST: Meta Devoluções individual (vendedor) ─────────────── */
if (isset($_POST['salvar_dev_vend'])) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $vid     = (int)($_POST['dev_vend_id'] ?? 0);
        $valor   = max(0, (float)str_replace(['.',',' ],['','.'], $_POST['dev_vend_valor']   ?? 0));
        $alerta  = max(0, (float)str_replace(['.',',' ],['','.'], $_POST['dev_vend_alerta']  ?? 0));
        $critico = max(0, (float)str_replace(['.',',' ],['','.'], $_POST['dev_vend_critico'] ?? 0));
        if ($vid) {
            $existing = $pdo->prepare("SELECT id FROM metas WHERE tipo='devolucoes' AND escopo='vendedor' AND vendedor_id=? LIMIT 1");
            $existing->execute([$vid]); $existing = $existing->fetch();
            if ($existing) {
                $pdo->prepare("UPDATE metas SET valor=?,valor_alerta=?,valor_critico=?,updated_at=NOW() WHERE id=?")
                    ->execute([$valor, $alerta, $critico, $existing['id']]);
            } else {
                $pdo->prepare("INSERT INTO metas (tipo,escopo,vendedor_id,valor,valor_alerta,valor_critico) VALUES ('devolucoes','vendedor',?,?,?,?)")
                    ->execute([$vid, $valor, $alerta, $critico]);
            }
        }
        $sucesso = "Meta individual salva!";
    }
}

/* ── POST: Excluir meta individual ───────────────────────────── */
if (isset($_POST['excluir_meta_id'])) {
    $mid = (int)$_POST['excluir_meta_id'];
    $pdo->prepare("DELETE FROM metas WHERE id=? AND escopo='vendedor'")->execute([$mid]);
    $sucesso = "Meta individual removida.";
}

/* ── Carrega valores atuais ──────────────────────────────────── */
$nome_app      = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Gasômetro Madeiras';
$logo_url      = file_exists($logo_path) ? '/uploads/logo.png?' . time() : null;
$meta_canc     = getCfg($pdo, 'meta_cancelamentos_mes', '');
$refresh_seg   = (int)getCfg($pdo, 'dashboard_refresh_segundos', 300);
$otif_meta     = (float)getCfg($pdo, 'otif_meta_pct',    95);
$otif_alerta   = (float)getCfg($pdo, 'otif_alerta_pct',  85);
$otif_critico  = (float)getCfg($pdo, 'otif_critico_pct', 70);
$meta_dev      = getMeta($pdo, 'devolucoes', 'geral');
$metas_vend    = $pdo->query("
    SELECT m.*, u.nome AS vnome, u.apelido AS vapelido
    FROM metas m JOIN usuarios u ON m.vendedor_id=u.id
    WHERE m.tipo='devolucoes' AND m.escopo='vendedor' AND m.ativo=1
    ORDER BY u.nome
")->fetchAll();
$vendedores    = $pdo->query("SELECT id,nome,apelido FROM usuarios WHERE role='vendedor' AND ativo=1 ORDER BY nome")->fetchAll();

include $_SERVER['DOCUMENT_ROOT'] . '/includes/header.php';
?>

<div class="max-w-3xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-black text-[var(--primary)] flex items-center gap-2">
            <i class="fas fa-sliders"></i> Configurações do App
        </h1>
        <a href="/admin/" class="text-gray-400 hover:text-white text-sm flex items-center gap-2">
            <i class="fas fa-arrow-left"></i> Painel Admin
        </a>
    </div>

    <?php if ($sucesso): ?>
    <div class="bg-green-800/40 border border-green-600 p-4 rounded-xl mb-5 text-green-300 flex items-center gap-2">
        <i class="fas fa-check-circle"></i><?= htmlspecialchars($sucesso) ?>
    </div>
    <?php endif; ?>
    <?php if ($erro): ?>
    <div class="bg-red-900/40 border border-red-600 p-4 rounded-xl mb-5 text-red-300 flex items-center gap-2">
        <i class="fas fa-circle-xmark"></i><?= htmlspecialchars($erro) ?>
    </div>
    <?php endif; ?>

    <div class="space-y-6">

        <!-- ══ LOGO ══════════════════════════════════════════════ -->
        <div class="bg-gray-800 p-6 rounded-2xl border border-gray-700">
            <h2 class="text-base font-bold mb-4 flex items-center gap-2">
                <i class="fas fa-image text-[var(--primary)]"></i> Logo do App
            </h2>
            <?php if ($logo_url): ?>
            <div class="text-center mb-4">
                <img src="<?= $logo_url ?>" alt="Logo" class="max-h-20 mx-auto rounded-lg">
            </div>
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data" class="flex gap-3">
                <?= csrfField() ?>
                <input type="file" name="logo" accept="image/*"
                       class="flex-1 p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm">
                <button type="submit" class="btn-primary px-5 py-2.5 rounded-xl font-bold text-sm">Upload</button>
            </form>
            <p class="text-gray-600 text-xs mt-2">Se falhar, envie via File Manager em <code class="text-orange-400">uploads/logo.png</code></p>
        </div>

        <!-- ══ NOME + GERAL ══════════════════════════════════════ -->
        <div class="bg-gray-800 p-6 rounded-2xl border border-gray-700">
            <h2 class="text-base font-bold mb-4 flex items-center gap-2">
                <i class="fas fa-gear text-gray-400"></i> Configurações Gerais
            </h2>
            <form method="POST" class="space-y-4">
                <?= csrfField() ?>
                <div>
                    <label class="block text-sm font-semibold text-gray-300 mb-1.5">Nome do App</label>
                    <input type="text" name="nome_app" value="<?= htmlspecialchars($nome_app) ?>" required
                           class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                            Meta de Cancelamentos <span class="text-gray-500 font-normal">(total geral/mês)</span>
                        </label>
                        <div class="relative">
                            <input type="number" name="meta_cancelamentos" min="1"
                                   value="<?= htmlspecialchars($meta_canc) ?>" placeholder="Ex: 5"
                                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm pr-24">
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs">cancel./mês</span>
                        </div>
                        <p class="text-gray-600 text-xs mt-1">Soma de todos os vendedores no mês. Deixe vazio para desativar.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-300 mb-1.5">
                            Auto-refresh Dashboard <span class="text-gray-500 font-normal">(segundos)</span>
                        </label>
                        <div class="relative">
                            <input type="number" name="dashboard_refresh" min="30" max="3600"
                                   value="<?= $refresh_seg ?>"
                                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none text-sm pr-20">
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-xs">seg.</span>
                        </div>
                        <p class="text-gray-600 text-xs mt-1">Mínimo 30s — atual: <?= $refresh_seg ?>s (<?= round($refresh_seg/60,1) ?>min)</p>
                    </div>
                </div>
                <button type="submit" name="salvar_geral" class="btn-primary px-5 py-2.5 rounded-xl font-bold text-sm">
                    <i class="fas fa-save mr-1"></i> Salvar Configurações Gerais
                </button>
            </form>
        </div>

        <!-- ══ META OTIF ═════════════════════════════════════════ -->
        <div class="bg-gray-800 p-6 rounded-2xl border border-gray-700">
            <h2 class="text-base font-bold mb-1 flex items-center gap-2">
                <i class="fas fa-chart-line text-emerald-400"></i> Meta OTIF
            </h2>
            <p class="text-gray-500 text-sm mb-4">
                Define os patamares percentuais de OTIF para colorir o dashboard.
                Quanto maior, melhor. Meta ideal: ≥95%.
            </p>

            <!-- Preview visual dos patamares -->
            <div class="grid grid-cols-3 gap-3 mb-5">
                <div class="bg-emerald-900/30 border border-emerald-700 rounded-xl p-3 text-center">
                    <i class="fas fa-circle-check text-emerald-400 text-xl mb-1 block"></i>
                    <p class="text-xs text-emerald-400 font-bold">BOM</p>
                    <p class="text-xs text-gray-500 mt-0.5">Acima da meta</p>
                </div>
                <div class="bg-yellow-900/30 border border-yellow-700 rounded-xl p-3 text-center">
                    <i class="fas fa-triangle-exclamation text-yellow-400 text-xl mb-1 block"></i>
                    <p class="text-xs text-yellow-400 font-bold">ALERTA</p>
                    <p class="text-xs text-gray-500 mt-0.5">Entre alerta e meta</p>
                </div>
                <div class="bg-red-900/30 border border-red-700 rounded-xl p-3 text-center">
                    <i class="fas fa-circle-xmark text-red-400 text-xl mb-1 block"></i>
                    <p class="text-xs text-red-400 font-bold">CRÍTICO</p>
                    <p class="text-xs text-gray-500 mt-0.5">Abaixo do crítico</p>
                </div>
            </div>

            <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <?= csrfField() ?>
                <div>
                    <label class="block text-sm font-semibold text-emerald-400 mb-1.5">
                        <i class="fas fa-circle-check mr-1"></i> Meta (% mínimo ideal)
                    </label>
                    <div class="relative">
                        <input type="number" name="otif_meta" min="0" max="100" step="0.1"
                               value="<?= $otif_meta ?>"
                               class="w-full p-3 bg-gray-700 rounded-xl border border-emerald-700 focus:border-emerald-500 focus:outline-none text-sm pr-10">
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-bold">%</span>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-yellow-400 mb-1.5">
                        <i class="fas fa-triangle-exclamation mr-1"></i> Alerta (amarelo)
                    </label>
                    <div class="relative">
                        <input type="number" name="otif_alerta" min="0" max="100" step="0.1"
                               value="<?= $otif_alerta ?>"
                               class="w-full p-3 bg-gray-700 rounded-xl border border-yellow-700 focus:border-yellow-500 focus:outline-none text-sm pr-10">
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-bold">%</span>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-red-400 mb-1.5">
                        <i class="fas fa-circle-xmark mr-1"></i> Crítico (vermelho)
                    </label>
                    <div class="relative">
                        <input type="number" name="otif_critico" min="0" max="100" step="0.1"
                               value="<?= $otif_critico ?>"
                               class="w-full p-3 bg-gray-700 rounded-xl border border-red-700 focus:border-red-500 focus:outline-none text-sm pr-10">
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-bold">%</span>
                    </div>
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" name="salvar_otif"
                            class="bg-emerald-700 hover:bg-emerald-600 text-white px-5 py-2.5 rounded-xl font-bold text-sm transition">
                        <i class="fas fa-save mr-1"></i> Salvar Meta OTIF
                    </button>
                </div>
            </form>
        </div>

        <!-- ══ META DEVOLUÇÕES (GERAL) ═══════════════════════════ -->
        <div class="bg-gray-800 p-6 rounded-2xl border border-gray-700">
            <h2 class="text-base font-bold mb-1 flex items-center gap-2">
                <i class="fas fa-rotate-left text-blue-400"></i> Meta de Devoluções — Geral
            </h2>
            <p class="text-gray-500 text-sm mb-4">
                Valor máximo aceitável em R$ de devoluções. A meta é <strong>não ultrapassar</strong> o valor definido.
                Quanto menor o valor de devolução, melhor.
            </p>
            <form method="POST" class="space-y-4">
                <?= csrfField() ?>
                <div class="bg-gray-900/50 rounded-xl p-3 mb-2 text-xs text-gray-400 flex items-start gap-2">
                    <i class="fas fa-circle-info text-blue-400 mt-0.5 flex-shrink-0"></i>
                    <span><strong class="text-emerald-400">Alerta</strong> = abaixo disto está ótimo (verde).
                    <strong class="text-yellow-400">Meta</strong> = acima disto já é preocupante (vermelho).
                    <strong class="text-red-400">Crítico</strong> = muito acima da meta (vermelho piscando).
                    Exemplo: Alerta R$2.000 · Meta R$3.000 · Crítico R$5.000</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-emerald-400 mb-1.5">
                            <i class="fas fa-circle-check mr-1"></i> Alerta (R$) — Atenção
                        </label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-bold">R$</span>
                            <input type="text" name="dev_valor"
                                   value="<?= number_format((float)($meta_dev['valor'] ?? 5000), 2, ',', '.') ?>"
                                   class="w-full p-3 pl-9 bg-gray-700 rounded-xl border border-emerald-700 focus:border-emerald-500 focus:outline-none text-sm">
                        </div>
                        <p class="text-gray-600 text-xs mt-1">Acima disto = amarelo (atenção)</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-yellow-400 mb-1.5">
                            <i class="fas fa-check-circle mr-1"></i> Meta máxima (R$) — Acima = Vermelho
                        </label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-bold">R$</span>
                            <input type="text" name="dev_alerta"
                                   value="<?= number_format((float)($meta_dev['valor_alerta'] ?? 3000), 2, ',', '.') ?>"
                                   class="w-full p-3 pl-9 bg-gray-700 rounded-xl border border-yellow-700 focus:border-yellow-500 focus:outline-none text-sm">
                        </div>
                        <p class="text-gray-600 text-xs mt-1">Acima desta = vermelho</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-red-400 mb-1.5">
                            <i class="fas fa-circle-xmark mr-1"></i> Crítico (R$) — Muito acima
                        </label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-bold">R$</span>
                            <input type="text" name="dev_critico"
                                   value="<?= number_format((float)($meta_dev['valor_critico'] ?? 1000), 2, ',', '.') ?>"
                                   class="w-full p-3 pl-9 bg-gray-700 rounded-xl border border-red-700 focus:border-red-500 focus:outline-none text-sm">
                        </div>
                        <p class="text-gray-600 text-xs mt-1">Acima desta = vermelho piscando</p>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-400 mb-1.5">Descrição</label>
                    <input type="text" name="dev_descricao"
                           value="<?= htmlspecialchars($meta_dev['descricao'] ?? 'Meta geral de devoluções') ?>"
                           class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-blue-500 focus:outline-none text-sm">
                </div>
                <button type="submit" name="salvar_dev"
                        class="bg-blue-700 hover:bg-blue-600 text-white px-5 py-2.5 rounded-xl font-bold text-sm transition">
                    <i class="fas fa-save mr-1"></i> Salvar Meta Devoluções
                </button>
            </form>
        </div>

        <!-- ══ META DEVOLUÇÕES INDIVIDUAL ════════════════════════ -->
        <div class="bg-gray-800 p-6 rounded-2xl border border-gray-700">
            <h2 class="text-base font-bold mb-1 flex items-center gap-2">
                <i class="fas fa-user text-purple-400"></i> Metas Individuais — Devoluções por Vendedor
            </h2>
            <p class="text-gray-500 text-sm mb-4">
                Defina metas específicas por vendedor. Se não houver meta individual, usa a meta geral acima.
            </p>

            <!-- Lista de metas individuais existentes -->
            <?php if (!empty($metas_vend)): ?>
            <div class="space-y-2 mb-5">
                <?php foreach ($metas_vend as $mv): ?>
                <div class="flex items-center gap-3 bg-gray-900 rounded-xl p-3 text-sm">
                    <div class="w-7 h-7 rounded-full bg-purple-800 flex items-center justify-center text-xs font-bold text-purple-200 flex-shrink-0">
                        <?= mb_strtoupper(mb_substr($mv['vapelido'] ?: $mv['vnome'], 0, 1)) ?>
                    </div>
                    <span class="font-semibold flex-1"><?= htmlspecialchars($mv['vapelido'] ?: $mv['vnome']) ?></span>
                    <span class="text-emerald-400 text-xs">Meta: R$ <?= number_format($mv['valor'],2,',','.') ?></span>
                    <span class="text-yellow-400 text-xs">Alerta: R$ <?= number_format($mv['valor_alerta'],2,',','.') ?></span>
                    <span class="text-red-400 text-xs">Crítico: R$ <?= number_format($mv['valor_critico'],2,',','.') ?></span>
                    <form method="POST" class="inline" onsubmit="return confirm('Remover meta individual?')">
                        <?= csrfField() ?>
                        <input type="hidden" name="excluir_meta_id" value="<?= $mv['id'] ?>">
                        <button type="submit" class="text-gray-600 hover:text-red-400 transition text-xs">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Adicionar nova meta individual -->
            <form method="POST" class="grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
                <?= csrfField() ?>
                <div class="col-span-2 sm:col-span-1">
                    <label class="block text-xs font-semibold text-gray-400 mb-1">Vendedor</label>
                    <select name="dev_vend_id" required
                            class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 focus:border-purple-500 focus:outline-none text-sm">
                        <option value="">Selecione...</option>
                        <?php foreach ($vendedores as $v): ?>
                        <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['apelido'] ?: $v['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-emerald-400 mb-1">Meta R$</label>
                    <input type="text" name="dev_vend_valor" placeholder="5.000,00"
                           class="w-full p-2.5 bg-gray-700 rounded-xl border border-emerald-700 focus:outline-none text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-yellow-400 mb-1">Alerta R$</label>
                    <input type="text" name="dev_vend_alerta" placeholder="3.000,00"
                           class="w-full p-2.5 bg-gray-700 rounded-xl border border-yellow-700 focus:outline-none text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-red-400 mb-1">Crítico R$</label>
                    <input type="text" name="dev_vend_critico" placeholder="1.000,00"
                           class="w-full p-2.5 bg-gray-700 rounded-xl border border-red-700 focus:outline-none text-sm">
                </div>
                <div class="col-span-2 sm:col-span-4">
                    <button type="submit" name="salvar_dev_vend"
                            class="bg-purple-700 hover:bg-purple-600 text-white px-5 py-2.5 rounded-xl font-bold text-sm transition">
                        <i class="fas fa-plus mr-1"></i> Adicionar Meta Individual
                    </button>
                </div>
            </form>
        </div>

    </div><!-- /space-y-6 -->
</div>

<?php include $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>