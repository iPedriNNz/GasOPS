<?php
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }
if (!in_array($_SESSION['role'], ['admin', 'expedicao', 'gestor'])) {
    header('Location: index.php'); exit;
}
$uid = $_SESSION['user_id'];

// Ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['marcar_todas_lidas'])) {
        $pdo->prepare("UPDATE notificacoes SET lida=1, lida_em=NOW() WHERE usuario_id=?")->execute([$uid]);
        $_SESSION['toast'] = ['msg'=>'Todas marcadas como lidas.','type'=>'success'];
    } elseif (isset($_POST['marcar_id'])) {
        $pdo->prepare("UPDATE notificacoes SET lida=1, lida_em=NOW() WHERE id=? AND usuario_id=?")->execute([(int)$_POST['marcar_id'], $uid]);
    } elseif (isset($_POST['excluir_lidas'])) {
        $pdo->prepare("DELETE FROM notificacoes WHERE usuario_id=? AND lida=1")->execute([$uid]);
        $_SESSION['toast'] = ['msg'=>'Notificações lidas removidas.','type'=>'info'];
    } elseif (isset($_POST['excluir_todas'])) {
        $pdo->prepare("DELETE FROM notificacoes WHERE usuario_id=?")->execute([$uid]);
        $_SESSION['toast'] = ['msg'=>'Todas as notificações removidas.','type'=>'info'];
    }
    header('Location: notificacoes.php'); exit;
}

// Marcar individual via GET e redirecionar
if (isset($_GET['marcar'])) {
    $pdo->prepare("UPDATE notificacoes SET lida=1, lida_em=NOW() WHERE id=? AND usuario_id=?")->execute([(int)$_GET['marcar'], $uid]);
    $dest = $_GET['voltar'] ?? 'notificacoes.php';
    // Segurança: só redirecionar para URLs relativas
    if (str_starts_with($dest, '/') || !str_contains($dest, '://')) {
        header('Location: ' . $dest); exit;
    }
    header('Location: notificacoes.php'); exit;
}

// Filtro
$filtro = $_GET['f'] ?? 'todas';
$where  = "usuario_id = $uid";
if ($filtro === 'nao_lidas') $where .= " AND lida = 0";
elseif ($filtro === 'lidas')  $where .= " AND lida = 1";

$notifs = $pdo->query("SELECT * FROM notificacoes WHERE $where ORDER BY lida ASC, created_at DESC LIMIT 200")->fetchAll();
$total_nao_lidas = (int)$pdo->query("SELECT COUNT(*) FROM notificacoes WHERE usuario_id=$uid AND lida=0")->fetchColumn();

// Função para extrair link da notificação
function getNotifLink(array $n): string {
    $msg = $n['mensagem'];
    if (!empty($n['pedido_corte_id'])) return "/detalhes_pedido_corte.php?id={$n['pedido_corte_id']}";
    if ($n['pedido_id']) return "/detalhes_pedido.php?id={$n['pedido_id']}";
    if (preg_match('/cancelamento_id=(\d+)/i', $msg, $m)) return "/detalhes_cancelamento.php?id={$m[1]}";
    if (preg_match('/devoluc/iu', $msg)) return "/devolucoes.php";
    if (preg_match('/cancelamento|solicitaç/iu', $msg)) return "/cancelamentos.php";
    if (preg_match('/agendamento|pedido/iu', $msg)) return "/todos_pedidos.php";
    return '#';
}
?>
<?php include 'includes/header.php'; ?>

<div class="flex flex-wrap justify-between items-center gap-4 mb-6">
    <h1 class="text-3xl font-bold text-[var(--primary)]">
        Notificações
        <?php if ($total_nao_lidas): ?>
            <span class="ml-2 text-lg bg-red-500 text-white px-3 py-0.5 rounded-full font-bold">
                <?= $total_nao_lidas ?>
            </span>
        <?php endif; ?>
    </h1>
    <div class="flex gap-2 flex-wrap">
        <form method="POST" class="inline">
            <button name="marcar_todas_lidas" class="bg-blue-700 hover:bg-blue-600 px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-check-double"></i> Marcar todas lidas
            </button>
        </form>
        <form method="POST" class="inline">
            <button name="excluir_lidas" onclick="return confirm('Excluir notificações lidas?')"
                    class="bg-gray-700 hover:bg-gray-600 px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-trash-can"></i> Excluir lidas
            </button>
        </form>
        <form method="POST" class="inline">
            <button name="excluir_todas" onclick="return confirm('Excluir TODAS as notificações?')"
                    class="bg-red-800 hover:bg-red-700 px-4 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
                <i class="fas fa-trash"></i> Excluir todas
            </button>
        </form>
    </div>
</div>

<!-- Filtros -->
<div class="flex gap-2 mb-5">
    <?php foreach (['todas'=>'Todas','nao_lidas'=>'Não lidas','lidas'=>'Lidas'] as $val=>$label): ?>
        <a href="?f=<?= $val ?>"
           class="px-4 py-2 rounded-xl text-sm font-bold transition
                  <?= $filtro===$val ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <?= $label ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if (empty($notifs)): ?>
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-16 text-center">
        <i class="fas fa-bell-slash text-5xl text-gray-600 mb-4"></i>
        <p class="text-gray-400">Nenhuma notificação.</p>
    </div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($notifs as $n):
            $link = getNotifLink($n);
            $href_final = "/notificacoes.php?marcar={$n['id']}&voltar=" . urlencode($link);
        ?>
        <div class="bg-gray-800 border-2 <?= !$n['lida'] ? 'border-blue-600' : 'border-gray-700' ?> rounded-xl p-4 flex items-start gap-4 hover:border-[var(--primary)] transition group">
            <!-- Ícone -->
            <div class="shrink-0 mt-0.5">
                <?php if (!$n['lida']): ?>
                    <span class="w-3 h-3 bg-blue-400 rounded-full block mt-1"></span>
                <?php else: ?>
                    <span class="w-3 h-3 bg-gray-600 rounded-full block mt-1"></span>
                <?php endif; ?>
            </div>
            <!-- Conteúdo -->
            <div class="flex-1 min-w-0">
                <?php if ($link !== '#'): ?>
                    <a href="<?= htmlspecialchars($href_final) ?>"
                       class="<?= !$n['lida'] ? 'text-white font-medium' : 'text-gray-400' ?> text-sm hover:text-[var(--primary)] transition leading-snug block">
                        <?= htmlspecialchars($n['mensagem']) ?>
                    </a>
                <?php else: ?>
                    <p class="<?= !$n['lida'] ? 'text-white font-medium' : 'text-gray-400' ?> text-sm leading-snug">
                        <?= htmlspecialchars($n['mensagem']) ?>
                    </p>
                <?php endif; ?>
                <p class="text-xs text-gray-500 mt-1.5">
                    <?= date('d/m/Y \à\s H:i', strtotime($n['created_at'])) ?>
                    <?php if ($n['lida'] && $n['lida_em']): ?>
                        · <span class="text-green-600">Lida em <?= date('d/m H:i', strtotime($n['lida_em'])) ?></span>
                    <?php endif; ?>
                </p>
            </div>
            <!-- Ações -->
            <div class="flex items-center gap-2 shrink-0">
                <?php if ($link !== '#'): ?>
                    <a href="<?= htmlspecialchars($href_final) ?>"
                       class="bg-gray-700 hover:bg-gray-600 text-xs px-3 py-1.5 rounded-lg transition font-medium flex items-center gap-1">
                        <i class="fas fa-arrow-right"></i> Ver
                    </a>
                <?php endif; ?>
                <?php if (!$n['lida']): ?>
                    <form method="POST" class="inline">
                        <input type="hidden" name="marcar_id" value="<?= $n['id'] ?>">
                        <button class="bg-blue-700 hover:bg-blue-600 text-xs px-3 py-1.5 rounded-lg transition font-medium">
                            <i class="fas fa-check"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
