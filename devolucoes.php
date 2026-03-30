<?php
/**
 * devolucoes.php — Gestão de Devoluções
 *
 * Fluxo sub_status (is_devolucao=1, status=aprovado):
 *   NULL            → expedição inicia (Conferir direto se material na loja, Recolher se retirada)
 *   em_recolhimento → expedição saiu buscar o material
 *   ag_conferencia  → material chegou/disponível, aguardando conferência
 *   liberado_exped  → expedição conferiu OK, gestor precisa liberar
 *   liberado_gestor → gestor liberou, expedição finaliza com NFe
 *   (status=devolvido, sub_status=NULL) = concluído
 *
 * Permissões:
 *   vendedor  — vê próprias, cria (link para cadastro_devolucao.php)
 *   expedicao — vê aprovado/devolvido/rejeitado, executa etapas
 *   admin     — vê tudo, aprova/rejeita/libera/exclui
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SESSION['role'] === 'gestor') {
    $_SESSION['toast'] = ['msg' => 'Gestor não pode fazer alterações.', 'type' => 'warning'];
    header('Location: ' . $_SERVER['REQUEST_URI']); exit;
}



$role     = $_SESSION['role'];
$user_id  = $_SESSION['user_id'];
$is_admin = $role === 'admin';
$is_exped = $role === 'expedicao';
$is_vend  = $role === 'vendedor';

function notifDev(PDO $pdo, string $msg, array $roles, ?int $skip_uid = null): void {
    if (empty($roles)) return;
    $ph = implode(',', array_fill(0, count($roles), '?'));
    $s  = $pdo->prepare("SELECT id FROM usuarios WHERE role IN ($ph)");
    $s->execute($roles);
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        if ($uid == $skip_uid) continue;
        $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem) VALUES (?,?)")->execute([$uid, $msg]);
    }
}

// ── POST handlers ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cid  = (int)($_POST['canc_id'] ?? 0);
    $acao = $_POST['acao'] ?? '';

    if ($cid && $acao) {
        try {
            $d = $pdo->prepare("SELECT * FROM cancelamentos WHERE id=? AND is_devolucao=1");
            $d->execute([$cid]); $dev = $d->fetch();
        } catch(Throwable $e) { $dev = null; }

        if (!$dev) { header('Location: devolucoes.php'); exit; }

        $tlbl = ['devolucao_total'=>'Devolução Total','devolucao_parcial'=>'Devolução Parcial'][$dev['tipo']] ?? 'Devolução';
        $ref  = "#{$dev['numero_pedido']} ({$dev['cliente_nome']})";
        $sub  = $dev['sub_status'] ?? '';

        try {
            // EXCLUIR — admin only
            if ($acao === 'excluir' && $is_admin) {
                $pdo->prepare("DELETE FROM devolucao_itens_folha WHERE cancelamento_id=?")->execute([$cid]);
                $pdo->prepare("DELETE FROM cancelamentos_itens WHERE cancelamento_id=?")->execute([$cid]);
                $pdo->prepare("DELETE FROM cancelamentos WHERE id=?")->execute([$cid]);
                audit($pdo,'devolucao_excluida','cancelamentos',$cid,"Excluída: {$tlbl} {$ref}");
                $_SESSION['toast'] = ['msg'=>'Devolução excluída.','type'=>'info'];
                header('Location: devolucoes.php'); exit;
            }

            // APROVAR — admin
            elseif ($acao === 'aprovar' && $is_admin && $dev['status'] === 'aguardando_liberacao') {
                $pdo->prepare("UPDATE cancelamentos SET status='aprovado', sub_status=NULL, liberado_por=?, liberado_em=NOW() WHERE id=?")
                    ->execute([$user_id, $cid]);
                if ($dev['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$dev['vendedor_id'], "{$tlbl} {$ref} aprovada pelo gestor"]);
                notifDev($pdo, "{$tlbl} {$ref} aprovada — inicie o processo de devolução", ['expedicao']);
                audit($pdo,'dev_aprovada','cancelamentos',$cid,"Aprovada: {$ref}");
                $_SESSION['toast'] = ['msg'=>'Devolução aprovada!','type'=>'success'];
            }

            // REJEITAR — admin
            elseif ($acao === 'rejeitar' && $is_admin && $dev['status'] === 'aguardando_liberacao') {
                $motivo_rej = trim($_POST['motivo_rejeicao'] ?? '');
                $pdo->prepare("UPDATE cancelamentos SET status='rejeitado', liberado_por=?, liberado_em=NOW(), motivo_rejeicao=? WHERE id=?")
                    ->execute([$user_id, $motivo_rej ?: null, $cid]);
                $msg_rej = "{$tlbl} {$ref} rejeitada pelo gestor" . ($motivo_rej ? ": {$motivo_rej}" : '');
                if ($dev['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$dev['vendedor_id'], $msg_rej]);
                audit($pdo,'dev_rejeitada','cancelamentos',$cid,"Rejeitada: {$ref}" . ($motivo_rej ? " — {$motivo_rej}" : ''));
                $_SESSION['toast'] = ['msg'=>'Devolução rejeitada.','type'=>'info'];
            }

            // CONFERIR DIRETO — expedição/admin, material já está disponível (sub_status NULL ou ag_conferencia)
            elseif ($acao === 'conferir' && ($is_exped||$is_admin) && $dev['status']==='aprovado'
                    && in_array($sub, ['', null, 'ag_conferencia'])) {
                $res = ($_POST['conf_status'] ?? '') === 'divergente' ? 'divergente' : 'ok';
                $obs = trim($_POST['conf_obs'] ?? '');
                if ($res === 'divergente' && !$obs) {
                    $_SESSION['toast'] = ['msg'=>'Descreva a divergência.','type'=>'error'];
                } else {
                    if ($res === 'ok') {
                        $pdo->prepare("UPDATE cancelamentos SET sub_status='liberado_exped', conferido_por=?, conferido_em=NOW(), conferencia_status='ok', conferencia_obs=? WHERE id=?")
                            ->execute([$user_id, $obs, $cid]);
                        notifDev($pdo, "Conferência OK: {$ref} — aguardando sua liberação para finalizar", ['admin']);
                        audit($pdo,'dev_conferencia_ok','cancelamentos',$cid,"Conferência OK: {$ref}");
                        $_SESSION['toast'] = ['msg'=>'Conferência OK! Aguardando gestor liberar.','type'=>'success'];
                    } else {
                        $pdo->prepare("UPDATE cancelamentos SET sub_status='ag_conferencia', conferido_por=?, conferido_em=NOW(), conferencia_status='divergente', conferencia_obs=? WHERE id=?")
                            ->execute([$user_id, $obs, $cid]);
                        notifDev($pdo, "⚠️ Divergência na conferência: {$ref} — {$obs}", ['admin']);
                        if ($dev['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$dev['vendedor_id'], "Divergência em {$tlbl} {$ref}: {$obs}"]);
                        audit($pdo,'dev_divergencia','cancelamentos',$cid,"Divergência: {$ref} — {$obs}");
                        $_SESSION['toast'] = ['msg'=>'Divergência registrada. Gestor e vendedor notificados.','type'=>'error'];
                    }
                }
            }

            // RECOLHER — expedição/admin, quando material precisa ser buscado no cliente
            elseif ($acao === 'recolher' && ($is_exped||$is_admin) && $dev['status']==='aprovado' && $sub === '') {
                $pdo->prepare("UPDATE cancelamentos SET sub_status='em_recolhimento', recolhimento_por=?, recolhimento_em=NOW() WHERE id=?")
                    ->execute([$user_id, $cid]);
                notifDev($pdo, "🚛 Recolhimento iniciado: {$ref}", ['admin']);
                audit($pdo,'dev_recolhimento','cancelamentos',$cid,"Saiu para recolhimento: {$ref}");
                $_SESSION['toast'] = ['msg'=>'Recolhimento iniciado!','type'=>'success'];
            }

            // MATERIAL CHEGOU — expedição/admin, após recolhimento
            elseif ($acao === 'chegou' && ($is_exped||$is_admin) && $dev['status']==='aprovado' && $sub==='em_recolhimento') {
                $pdo->prepare("UPDATE cancelamentos SET sub_status='ag_conferencia' WHERE id=?")
                    ->execute([$cid]);
                notifDev($pdo, "📦 Material chegou para conferência: {$ref}", ['admin']);
                audit($pdo,'dev_chegou','cancelamentos',$cid,"Material chegou: {$ref}");
                $_SESSION['toast'] = ['msg'=>'Material registrado! Realize a conferência.','type'=>'info'];
            }

            // LIBERAR — admin, após conferência OK
            elseif ($acao === 'liberar' && $is_admin && $dev['status']==='aprovado' && $sub==='liberado_exped') {
                $pdo->prepare("UPDATE cancelamentos SET sub_status='liberado_gestor', finalizado_por=?, finalizado_em=NOW() WHERE id=?")
                    ->execute([$user_id, $cid]);
                if ($dev['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$dev['vendedor_id'], "{$tlbl} {$ref} liberada pelo gestor"]);
                notifDev($pdo, "✅ {$ref} liberada pelo gestor — execute a devolução com NFe", ['expedicao']);
                audit($pdo,'dev_liberada','cancelamentos',$cid,"Liberada pelo gestor: {$ref}");
                $_SESSION['toast'] = ['msg'=>'Devolução liberada para expedição finalizar!','type'=>'success'];
            }

            // FINALIZAR — expedição/admin, após liberação do gestor
            elseif ($acao === 'finalizar' && ($is_exped||$is_admin) && $dev['status']==='aprovado' && $sub==='liberado_gestor') {
                $nf  = trim($_POST['nf_origem'] ?? '');
                $dnf = trim($_POST['data_nf']   ?? '') ?: null;
                $pdo->prepare("UPDATE cancelamentos SET status='devolvido', sub_status=NULL, nf_origem=?, data_nf=? WHERE id=?")
                    ->execute([$nf, $dnf, $cid]);
                if ($dev['vendedor_id']) $pdo->prepare("INSERT INTO notificacoes (usuario_id,mensagem) VALUES (?,?)")->execute([$dev['vendedor_id'], "{$tlbl} {$ref} finalizada ✅"]);
                notifDev($pdo, "{$tlbl} {$ref} finalizada pela expedição", ['admin']);
                audit($pdo,'dev_finalizada','cancelamentos',$cid,"Finalizada: {$ref}" . ($nf ? " NF:{$nf}" : ''));
                $_SESSION['toast'] = ['msg'=>'Devolução finalizada!','type'=>'success'];
            }

            // SALVAR NFe — expedição/admin (a qualquer momento antes de finalizar)
            elseif ($acao === 'salvar_nf' && ($is_exped||$is_admin)) {
                $nf  = trim($_POST['nf_origem'] ?? '');
                $dnf = trim($_POST['data_nf']   ?? '') ?: null;
                $pdo->prepare("UPDATE cancelamentos SET nf_origem=?, data_nf=? WHERE id=?")->execute([$nf, $dnf, $cid]);
                audit($pdo,'dev_nf','cancelamentos',$cid,"NFe salva: {$nf}");
                $_SESSION['toast'] = ['msg'=>'NFe atualizada.','type'=>'success'];
            }

        } catch(Throwable $e) {
            $_SESSION['toast'] = ['msg'=>'Erro: '.$e->getMessage(),'type'=>'error'];
        }
    }

    header('Location: devolucoes.php?' . http_build_query(array_intersect_key($_GET, array_flip(['status','busca','pagina']))));
    exit;
}

// ── Filtros ──────────────────────────────────────────────────
$status_filtro = $_GET['status'] ?? 'all';
$busca         = trim($_GET['busca'] ?? '');
$pagina        = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina    = 20;
$offset        = ($pagina - 1) * $por_pagina;

$where  = ["c.arquivado=0", "c.is_devolucao=1"];
$params = [];

if ($is_vend)       { $where[] = "c.vendedor_id=?"; $params[] = $user_id; }
elseif ($is_exped)  { $where[] = "c.status IN('aprovado','devolvido','rejeitado')"; }

if ($status_filtro !== 'all') {
    if (in_array($status_filtro, ['devolvido','rejeitado','aguardando_liberacao'])) {
        $where[] = "c.status=?"; $params[] = $status_filtro;
    } elseif ($status_filtro === 'aprovado') {
        $where[] = "c.status='aprovado' AND (c.sub_status IS NULL OR c.sub_status='')";
    } else {
        $where[] = "c.sub_status=?"; $params[] = $status_filtro;
    }
}
if ($busca) {
    $where[] = "(c.numero_pedido LIKE ? OR c.cliente_nome LIKE ? OR COALESCE(u.nome,c.vendedor_nome_manual) LIKE ?)";
    $params  = array_merge($params, ["%$busca%", "%$busca%", "%$busca%"]);
}
$where_sql = 'WHERE ' . implode(' AND ', $where);

try {
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM cancelamentos c LEFT JOIN usuarios u ON c.vendedor_id=u.id $where_sql");
    $cnt->execute($params); $total = (int)$cnt->fetchColumn();
} catch(Throwable $e) { $total = 0; }

$total_pags = max(1, ceil($total / $por_pagina));

try {
    $stmt = $pdo->prepare("
        SELECT c.*,
               COALESCE(u.nome, c.vendedor_nome_manual, '—') AS vendedor_nome,
               UNIX_TIMESTAMP(c.data_cadastro) AS ts_unix
        FROM cancelamentos c
        LEFT JOIN usuarios u ON c.vendedor_id = u.id
        $where_sql
        ORDER BY
          CASE WHEN c.status='aguardando_liberacao' THEN 0 ELSE 1 END,
          CASE c.sub_status
            WHEN 'liberado_gestor'  THEN 1
            WHEN 'liberado_exped'   THEN 2
            WHEN 'ag_conferencia'   THEN 3
            WHEN 'em_recolhimento'  THEN 4
            ELSE 9 END,
          c.data_cadastro DESC
        LIMIT $por_pagina OFFSET $offset");
    $stmt->execute($params); $devs = $stmt->fetchAll();
} catch(Throwable $e) { $devs = []; }

// Badges
try {
    $bw = $is_vend ? "WHERE is_devolucao=1 AND arquivado=0 AND vendedor_id=$user_id"
       : ($is_exped ? "WHERE is_devolucao=1 AND arquivado=0 AND status IN('aprovado','devolvido','rejeitado')"
       : "WHERE is_devolucao=1 AND arquivado=0");
    $br = $pdo->query("SELECT status, sub_status, COUNT(*) AS n FROM cancelamentos $bw GROUP BY status, sub_status")->fetchAll();
    $badges = [];
    foreach ($br as $b) {
        $key = ($b['sub_status'] && $b['sub_status'] !== '') ? $b['sub_status'] : $b['status'];
        $badges[$key] = ($badges[$key] ?? 0) + $b['n'];
    }
} catch(Throwable $e) { $badges = []; }

// Status display map
function devStatus(string $status, ?string $sub): array {
    $map = [
        'aguardando_liberacao' => ['Aguardando',        'bg-yellow-600', 'fa-clock'],
        'aprovado'             => ['Aprovado',           'bg-blue-600',   'fa-thumbs-up'],
        'em_recolhimento'      => ['Em Recolhimento',   'bg-purple-700', 'fa-truck'],
        'ag_conferencia'       => ['Ag. Conferência',   'bg-orange-500', 'fa-clipboard-check'],
        'liberado_exped'       => ['Lib. Expedição',    'bg-blue-500',   'fa-thumbs-up'],
        'liberado_gestor'      => ['Lib. Gestor',       'bg-purple-600', 'fa-unlock'],
        'devolvido'            => ['Finalizada',        'bg-green-600',  'fa-check-circle'],
        'rejeitado'            => ['Rejeitado',         'bg-gray-600',   'fa-xmark'],
    ];
    $key = ($sub && $sub !== '' && isset($map[$sub])) ? $sub : $status;
    return $map[$key] ?? ['?', 'bg-gray-500', 'fa-circle'];
}

$base_url = '?' . http_build_query(array_diff_key($_GET, ['pagina'=>''])) . '&pagina=';
?>
<?php include 'includes/header.php'; ?>

<!-- Modal Conferência -->
<?php if ($is_exped || $is_admin): ?>
<div id="modal-conf" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="document.getElementById('modal-conf').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-md shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-xl font-bold text-orange-400"><i class="fas fa-clipboard-check mr-2"></i>Conferência do Material</h2>
                <button onclick="document.getElementById('modal-conf').classList.add('hidden')" class="text-gray-400 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
            </div>
            <form method="POST" id="form-conf" class="p-5 space-y-4">
                <input type="hidden" name="canc_id" id="conf-cid">
                <input type="hidden" name="acao" value="conferir">
                <input type="hidden" name="conf_status" id="conf-status-val" value="">
                <p class="text-gray-300 text-sm">Pedido <strong id="conf-ref" class="text-white"></strong></p>
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" id="btn-ok" onclick="selConf('ok')"
                            class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500">
                        <i class="fas fa-check-circle text-3xl text-gray-500 block mb-2" id="ico-ok"></i>
                        <span class="text-sm font-bold text-gray-300 block">Material OK</span>
                        <span class="text-xs text-gray-500">Liberar para gestor</span>
                    </button>
                    <button type="button" id="btn-div" onclick="selConf('divergente')"
                            class="border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500">
                        <i class="fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2" id="ico-div"></i>
                        <span class="text-sm font-bold text-gray-300 block">Divergente</span>
                        <span class="text-xs text-gray-500">Registrar problema</span>
                    </button>
                </div>
                <div>
                    <label class="block mb-1.5 text-gray-300 text-sm font-medium">
                        Observações <span id="obs-req" class="text-red-400 text-xs hidden">* obrigatório para divergência</span>
                    </label>
                    <textarea name="conf_obs" id="conf-obs" rows="3"
                              class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-orange-400 focus:outline-none text-sm"
                              placeholder="Descreva o estado do material, itens verificados..."></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="submit" class="flex-1 bg-orange-600 hover:bg-orange-500 text-white py-3 rounded-xl font-bold transition">
                        <i class="fas fa-save mr-2"></i>Registrar
                    </button>
                    <button type="button" onclick="document.getElementById('modal-conf').classList.add('hidden')"
                            class="flex-1 bg-gray-700 hover:bg-gray-600 py-3 rounded-xl font-bold transition">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal Finalizar -->
<?php if ($is_exped || $is_admin): ?>
<div id="modal-finalizar" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/70" onclick="document.getElementById('modal-finalizar').classList.add('hidden')"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-gray-900 rounded-2xl border border-gray-700 w-full max-w-sm shadow-2xl">
            <div class="flex justify-between items-center p-5 border-b border-gray-700">
                <h2 class="text-lg font-bold text-green-400"><i class="fas fa-check-double mr-2"></i>Finalizar Devolução</h2>
                <button onclick="document.getElementById('modal-finalizar').classList.add('hidden')" class="text-gray-400 hover:text-white"><i class="fas fa-xmark text-xl"></i></button>
            </div>
            <form method="POST" class="p-5 space-y-4">
                <input type="hidden" name="canc_id" id="fin-cid">
                <input type="hidden" name="acao" value="finalizar">
                <p class="text-gray-300 text-sm">Pedido <strong id="fin-ref" class="text-white"></strong></p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Nº NF Devolução</label>
                        <input type="text" name="nf_origem" id="fin-nf" placeholder="Ex: 4324"
                               class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-green-400 focus:outline-none">
                    </div>
                    <div>
                        <label class="block mb-1.5 text-gray-300 text-xs font-medium">Data da NF</label>
                        <input type="date" name="data_nf" id="fin-dnf"
                               class="w-full p-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-green-400 focus:outline-none">
                    </div>
                </div>
                <button type="submit" class="w-full bg-green-700 hover:bg-green-600 text-white py-3 rounded-xl font-bold transition"
                        onclick="return confirm('Confirmar finalização da devolução?')">
                    <i class="fas fa-check-double mr-2"></i>Finalizar
                </button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Header -->
<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <h1 class="text-xl font-black text-blue-400 flex items-center gap-2">
        <i class="fas fa-rotate-left"></i>
        <?= $is_vend ? 'Minhas Devoluções' : 'Devoluções' ?>
    </h1>
    <div class="flex gap-2 flex-wrap">
        <?php if (!$is_exped): ?>
        <a href="cadastro_devolucao.php" class="btn-primary px-4 py-2 rounded-xl text-sm font-bold hover:opacity-90 transition flex items-center gap-2">
            <i class="fas fa-plus"></i> Nova
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- Pills -->
<div class="bg-gray-800 p-4 rounded-2xl border border-gray-700 mb-5 space-y-4">
    <div class="flex flex-wrap gap-2">
        <?php
        $pills = ['all' => ['Todas', 'fa-list']];
        if (!$is_exped) $pills['aguardando_liberacao'] = ['Aguardando', 'fa-clock'];
        $pills['aprovado']         = ['Aprovadas',      'fa-thumbs-up'];
        $pills['em_recolhimento']  = ['Recolhimento',   'fa-truck'];
        $pills['ag_conferencia']   = ['Ag. Conf.',      'fa-clipboard-check'];
        $pills['liberado_exped']   = ['Lib. Exped.',    'fa-thumbs-up'];
        if ($is_admin) $pills['liberado_gestor'] = ['Lib. Gestor', 'fa-unlock'];
        $pills['devolvido']  = ['Finalizadas', 'fa-check-circle'];
        $pills['rejeitado']  = ['Rejeitadas',  'fa-xmark'];
        foreach ($pills as $val => [$label, $icon]):
            $active = $status_filtro === $val;
            $cnt    = $val !== 'all' ? ($badges[$val] ?? 0) : null;
        ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['status'=>$val,'pagina'=>1])) ?>"
           class="px-3 py-1.5 rounded-full text-xs font-medium flex items-center gap-1.5 transition <?= $active ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <i class="fas <?= $icon ?>"></i> <?= $label ?>
            <?php if ($cnt): ?><span class="<?= $active ? 'bg-black/30' : 'bg-gray-600' ?> rounded-full px-1.5 text-xs"><?= $cnt ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
    <form method="GET" class="flex gap-3">
        <input type="hidden" name="status" value="<?= htmlspecialchars($_GET['status'] ?? 'all') ?>">
        <div class="relative flex-1">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
            <input type="text" name="busca" value="<?= htmlspecialchars($busca) ?>" placeholder="Nº pedido, cliente ou vendedor..."
                   class="w-full pl-9 pr-4 py-2.5 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <button type="submit" class="btn-primary px-5 py-2.5 rounded-xl text-sm font-bold"><i class="fas fa-filter mr-1"></i>Filtrar</button>
        <a href="devolucoes.php" class="bg-gray-600 hover:bg-gray-500 px-4 py-2.5 rounded-xl text-sm font-bold transition"><i class="fas fa-xmark"></i></a>
    </form>
</div>

<p class="text-gray-400 text-sm mb-4">Mostrando <strong class="text-white"><?= count($devs) ?></strong> de <strong class="text-white"><?= $total ?></strong> registros</p>

<?php if (empty($devs)): ?>
<div class="glass-card p-16 rounded-2xl text-center">
    <i class="fas fa-rotate-left text-5xl text-gray-600 mb-4"></i>
    <p class="text-gray-400">Nenhuma devolução encontrada.</p>
    <?php if (!$is_exped): ?><a href="cadastro_devolucao.php" class="mt-4 inline-block text-blue-400 hover:underline text-sm">+ Nova Devolução</a><?php endif; ?>
</div>
<?php else: ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
<?php foreach ($devs as $d):
    $sub  = $d['sub_status'] ?? '';
    $eff  = ($sub !== '') ? $sub : $d['status'];
    [$st_lbl, $st_cls, $st_ico] = devStatus($d['status'], $sub);
    $urgente  = $d['status'] === 'aguardando_liberacao' && (time() - (int)$d['ts_unix']) > 86400;
    $border   = match($eff) {
        'aguardando_liberacao' => $urgente ? 'border-red-500 blink-urgent' : 'border-yellow-600',
        'em_recolhimento'      => 'border-purple-700',
        'ag_conferencia'       => 'border-orange-500 blink-urgent',
        'liberado_exped'       => 'border-blue-500',
        'liberado_gestor'      => 'border-purple-600 blink-urgent',
        'devolvido'            => 'border-green-700',
        'rejeitado'            => 'border-gray-600',
        default                => 'border-gray-700',
    };
    $tipo_lbl = ['devolucao_total'=>'Total','devolucao_parcial'=>'Parcial'][$d['tipo']] ?? '?';
?>
<div class="bg-gray-800 rounded-2xl border-2 <?= $border ?> hover:border-[var(--primary)] transition flex flex-col">

    <a href="detalhes_devolucao.php?id=<?= $d['id'] ?>" class="block p-5 flex-1">
        <div class="flex flex-wrap items-center gap-2 mb-2">
            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-blue-800 text-white"><?= $tipo_lbl ?></span>
            <span class="px-2 py-0.5 rounded-full text-xs font-bold <?= $st_cls ?> text-white flex items-center gap-1">
                <i class="fas <?= $st_ico ?>"></i><?= $st_lbl ?>
            </span>
        </div>
        <p class="font-bold text-base hover:text-blue-400 transition">#<?= htmlspecialchars($d['numero_pedido']) ?> — <?= htmlspecialchars($d['cliente_nome']) ?></p>
        <div class="mt-2 space-y-1 text-sm text-gray-400">
            <div class="flex items-center gap-2"><i class="fas fa-user w-4 text-gray-600"></i><span><?= htmlspecialchars($d['vendedor_nome']) ?></span></div>
            <div class="flex items-center gap-2"><i class="fas fa-tag w-4 text-gray-600"></i><span class="truncate"><?= htmlspecialchars($d['motivo_outro'] ?? '—') ?></span></div>
            <?php if ($d['valor_pedido'] > 0): ?>
            <div class="flex items-center gap-2 text-green-400"><i class="fas fa-dollar-sign w-4 text-green-600"></i><span>R$ <?= number_format($d['valor_pedido'],2,',','.') ?></span></div>
            <?php endif; ?>
            <?php if ($d['nf_origem']): ?>
            <div class="flex items-center gap-2 text-blue-300 text-xs"><i class="fas fa-file-invoice w-4 text-blue-600"></i><span>NF <?= htmlspecialchars($d['nf_origem']) ?><?= $d['data_nf'] ? ' · '.date('d/m/Y',strtotime($d['data_nf'])) : '' ?></span></div>
            <?php endif; ?>
            <?php if (!empty($d['conferencia_obs']) && in_array($eff, ['ag_conferencia','liberado_exped'])): ?>
            <div class="flex items-center gap-2 text-orange-400 text-xs"><i class="fas fa-message w-4 text-orange-600"></i><span class="truncate"><?= htmlspecialchars(mb_substr($d['conferencia_obs'],0,40)) ?></span></div>
            <?php endif; ?>
            <?php if ($d['status']==='rejeitado' && !empty($d['motivo_rejeicao'])): ?>
            <div class="flex items-center gap-2 text-red-400 text-xs mt-0.5"><i class="fas fa-circle-info w-4 text-red-600"></i><span class="truncate"><?= htmlspecialchars(mb_substr($d['motivo_rejeicao'],0,50)) ?></span></div>
            <?php endif; ?>
            <div class="text-xs text-gray-600 pt-1"><?= date('d/m/Y H:i', strtotime($d['data_cadastro'])) ?></div>
        </div>
    </a>

    <!-- Botões de ação -->
    <div class="px-4 pb-4 flex gap-1.5 flex-wrap items-center border-t border-gray-700 pt-3">

        <?php if ($is_admin && $d['status'] === 'aguardando_liberacao'): ?>
        <form method="POST" class="inline"><input type="hidden" name="canc_id" value="<?= $d['id'] ?>">
            <button name="acao" value="aprovar" class="bg-green-700 hover:bg-green-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-check mr-1"></i>Aprovar</button>
        </form>
        <button type="button"
                onclick="abrirRejeitar(<?= $d['id'] ?>,'<?= htmlspecialchars(addslashes('#'.$d['numero_pedido'].' — '.$d['cliente_nome'])) ?>')"
                class="bg-red-800 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition">
            <i class="fas fa-xmark mr-1"></i>Rejeitar
        </button>

        <?php elseif (($is_exped||$is_admin) && $d['status']==='aprovado' && $sub===''): ?>
        <!-- Aprovado sem sub_status: dois botões — Recolher (vai buscar) ou Conferir (já está aqui) -->
        <form method="POST" class="inline" onsubmit="return confirm('Sair para recolhimento no cliente?')"><input type="hidden" name="canc_id" value="<?= $d['id'] ?>">
            <button name="acao" value="recolher" class="bg-purple-700 hover:bg-purple-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-truck mr-1"></i>Recolher</button>
        </form>
        <button onclick="abrirConf(<?= $d['id'] ?>,'<?= htmlspecialchars(addslashes('#'.$d['numero_pedido'].' — '.$d['cliente_nome'])) ?>')"
                class="bg-orange-600 hover:bg-orange-500 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition">
            <i class="fas fa-clipboard-check mr-1"></i>Conferir
        </button>

        <?php elseif (($is_exped||$is_admin) && $d['status']==='aprovado' && $sub==='em_recolhimento'): ?>
        <form method="POST" class="inline" onsubmit="return confirm('Material chegou?')"><input type="hidden" name="canc_id" value="<?= $d['id'] ?>">
            <button name="acao" value="chegou" class="bg-orange-600 hover:bg-orange-500 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-box-open mr-1"></i>Chegou</button>
        </form>

        <?php elseif (($is_exped||$is_admin) && $d['status']==='aprovado' && $sub==='ag_conferencia'): ?>
        <button onclick="abrirConf(<?= $d['id'] ?>,'<?= htmlspecialchars(addslashes('#'.$d['numero_pedido'].' — '.$d['cliente_nome'])) ?>')"
                class="bg-orange-600 hover:bg-orange-500 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition">
            <i class="fas fa-clipboard-check mr-1"></i><?= !empty($d['conferencia_obs']) ? 'Reconferir' : 'Conferir' ?>
        </button>

        <?php elseif ($is_admin && $d['status']==='aprovado' && $sub==='liberado_exped'): ?>
        <form method="POST" class="inline" onsubmit="return confirm('Liberar para expedição finalizar?')"><input type="hidden" name="canc_id" value="<?= $d['id'] ?>">
            <button name="acao" value="liberar" class="bg-purple-700 hover:bg-purple-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-unlock mr-1"></i>Liberar</button>
        </form>

        <?php elseif (($is_exped||$is_admin) && $d['status']==='aprovado' && $sub==='liberado_gestor'): ?>
        <button onclick="abrirFinalizar(<?= $d['id'] ?>,'<?= htmlspecialchars(addslashes('#'.$d['numero_pedido'].' — '.$d['cliente_nome'])) ?>','<?= htmlspecialchars($d['nf_origem']??'') ?>','<?= $d['data_nf']??'' ?>')"
                class="bg-green-700 hover:bg-green-600 text-white text-xs px-3 py-1.5 rounded-lg font-bold transition">
            <i class="fas fa-check-double mr-1"></i>Finalizar
        </button>
        <?php endif; ?>

        <a href="folha_devolucao.php?id=<?= $d['id'] ?>" class="bg-blue-900 hover:bg-blue-800 text-blue-300 text-xs px-3 py-1.5 rounded-lg font-bold transition"><i class="fas fa-print mr-1"></i>Folha</a>

        <?php if ($is_admin): ?>
        <form method="POST" class="inline" onsubmit="return confirm('Excluir permanentemente?')"><input type="hidden" name="canc_id" value="<?= $d['id'] ?>">
            <button name="acao" value="excluir" class="bg-gray-700 hover:bg-red-800 text-white text-xs px-2.5 py-1.5 rounded-lg font-bold transition"><i class="fas fa-trash-alt"></i></button>
        </form>
        <?php endif; ?>

        <a href="detalhes_devolucao.php?id=<?= $d['id'] ?>" class="ml-auto text-gray-400 hover:text-white text-xs px-2 py-1.5 rounded-lg hover:bg-gray-700 transition"><i class="fas fa-eye"></i></a>
    </div>
</div>
<?php endforeach; ?>
</div>

<?php if ($total_pags > 1): ?>
<div class="flex justify-center items-center gap-2 mt-8">
    <?php if ($pagina > 1): ?><a href="<?= $base_url.($pagina-1) ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm transition"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
    <?php for ($i = max(1,$pagina-2); $i <= min($total_pags,$pagina+2); $i++): ?>
    <a href="<?= $base_url.$i ?>" class="px-4 py-2 rounded-xl text-sm font-medium transition <?= $i===$pagina ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($pagina < $total_pags): ?><a href="<?= $base_url.($pagina+1) ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm transition"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<script>
function selConf(val) {
    document.getElementById('conf-status-val').value = val;
    const btnOk = document.getElementById('btn-ok'), btnDiv = document.getElementById('btn-div');
    const icoOk = document.getElementById('ico-ok'), icoDiv = document.getElementById('ico-div');
    if (val === 'ok') {
        btnOk.className  = 'border-2 border-green-500 bg-green-900/30 rounded-xl p-4 text-center transition';
        btnDiv.className = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
        icoOk.className  = 'fas fa-check-circle text-3xl text-green-400 block mb-2';
        icoDiv.className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
        document.getElementById('obs-req').classList.add('hidden');
    } else {
        btnDiv.className = 'border-2 border-red-500 bg-red-900/30 rounded-xl p-4 text-center transition';
        btnOk.className  = 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500';
        icoDiv.className = 'fas fa-triangle-exclamation text-3xl text-red-400 block mb-2';
        icoOk.className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
        document.getElementById('obs-req').classList.remove('hidden');
        document.getElementById('conf-obs').focus();
    }
}
function abrirConf(id, ref) {
    document.getElementById('conf-cid').value = id;
    document.getElementById('conf-ref').textContent = ref;
    document.getElementById('conf-status-val').value = '';
    document.getElementById('conf-obs').value = '';
    document.getElementById('obs-req').classList.add('hidden');
    ['btn-ok','btn-div'].forEach(bid => {
        document.getElementById(bid).className = bid === 'btn-ok'
            ? 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-green-500'
            : 'border-2 border-gray-600 rounded-xl p-4 text-center transition hover:border-red-500';
    });
    document.getElementById('ico-ok').className  = 'fas fa-check-circle text-3xl text-gray-500 block mb-2';
    document.getElementById('ico-div').className = 'fas fa-triangle-exclamation text-3xl text-gray-500 block mb-2';
    document.getElementById('modal-conf').classList.remove('hidden');
}
function abrirFinalizar(id, ref, nf, dnf) {
    document.getElementById('fin-cid').value = id;
    document.getElementById('fin-ref').textContent = ref;
    document.getElementById('fin-nf').value  = nf  || '';
    document.getElementById('fin-dnf').value = dnf || '';
    document.getElementById('modal-finalizar').classList.remove('hidden');
}
document.getElementById('form-conf')?.addEventListener('submit', function(e) {
    const s = document.getElementById('conf-status-val').value;
    if (!s) { e.preventDefault(); alert('Selecione OK ou Divergente.'); return; }
    if (s === 'divergente' && !document.getElementById('conf-obs').value.trim()) {
        e.preventDefault(); alert('Descreva a divergência.'); document.getElementById('conf-obs').focus();
    }
});

// Modal rejeitar
function abrirRejeitar(id, titulo) {
    document.getElementById('rej-canc-id').value = id;
    document.getElementById('rej-titulo').textContent = titulo;
    document.getElementById('rej-motivo').value = '';
    document.getElementById('modal-rejeitar').classList.remove('hidden');
}
</script>

<!-- Modal Rejeitar com Motivo -->
<div id="modal-rejeitar" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" style="background:rgba(0,0,0,.7)">
    <div class="bg-gray-900 border border-red-800 rounded-2xl w-full max-w-md shadow-2xl">
        <div class="flex justify-between items-center p-5 border-b border-gray-700">
            <h2 class="font-bold text-red-400 flex items-center gap-2"><i class="fas fa-xmark-circle"></i> Rejeitar Devolução</h2>
            <button onclick="document.getElementById('modal-rejeitar').classList.add('hidden')" class="text-gray-500 hover:text-white"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="canc_id" id="rej-canc-id">
            <input type="hidden" name="acao" value="rejeitar">
            <p class="text-gray-300 text-sm">Rejeitando: <strong id="rej-titulo" class="text-white"></strong></p>
            <div>
                <label class="block text-sm text-gray-400 mb-1">Motivo da rejeição <span class="text-gray-600">(opcional, mas recomendado)</span></label>
                <textarea id="rej-motivo" name="motivo_rejeicao" rows="3" placeholder="Ex: Produto não apresenta defeito, prazo expirado..."
                          class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-red-500 focus:outline-none resize-none"></textarea>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="flex-1 bg-red-700 hover:bg-red-600 text-white py-2.5 rounded-xl font-bold text-sm transition">
                    <i class="fas fa-xmark mr-1"></i>Confirmar Rejeição
                </button>
                <button type="button" onclick="document.getElementById('modal-rejeitar').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 py-2.5 rounded-xl font-bold text-sm transition">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
