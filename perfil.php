<?php
require_once 'includes/config.php';

if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT nome, apelido, telefone, email, aceitar_whatsapp, notificacoes, envia_whatsapp FROM usuarios WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) die("Usuário não encontrado.");

$sucesso = $erro = '';

// ── Atualizar perfil ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_perfil'])) {
    $nome             = trim($_POST['nome']    ?? $user['nome']);
    $apelido          = trim($_POST['apelido'] ?? '');
    $telefone         = trim($_POST['telefone'] ?? '');
    $aceitar_whatsapp = isset($_POST['aceitar_whatsapp']) ? 1 : 0;
    $notificacoes     = isset($_POST['notificacoes'])     ? 1 : 0;
    $envia_whatsapp   = isset($_POST['envia_whatsapp'])   ? 1 : 0;

    $pdo->prepare("UPDATE usuarios SET nome=?, apelido=?, telefone=?, aceitar_whatsapp=?, notificacoes=?, envia_whatsapp=? WHERE id=?")
        ->execute([$nome, $apelido, $telefone, $aceitar_whatsapp, $notificacoes, $envia_whatsapp, $user_id]);

    $_SESSION['nome']   = $nome;
    $_SESSION['apelido'] = $apelido;
    audit($pdo, 'perfil_edit', 'usuarios', $user_id, "Dados pessoais atualizados");
    $_SESSION['toast'] = ['msg' => 'Perfil atualizado com sucesso!', 'type' => 'success'];
    header('Location: perfil.php'); exit;
}

// ── Alterar senha ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['alterar_senha'])) {
    $senha_atual = $_POST['senha_atual']  ?? '';
    $nova_senha  = $_POST['nova_senha']   ?? '';
    $confirma    = $_POST['confirma_senha'] ?? '';

    // Busca hash atual
    $stmt2 = $pdo->prepare("SELECT senha FROM usuarios WHERE id = ?");
    $stmt2->execute([$user_id]);
    $hash_atual = $stmt2->fetchColumn();

    if (!password_verify($senha_atual, $hash_atual)) {
        $erro = "Senha atual incorreta.";
    } elseif (strlen($nova_senha) < 6) {
        $erro = "A nova senha deve ter pelo menos 6 caracteres.";
    } elseif ($nova_senha !== $confirma) {
        $erro = "As novas senhas não coincidem.";
    } else {
        $pdo->prepare("UPDATE usuarios SET senha = ? WHERE id = ?")
            ->execute([password_hash($nova_senha, PASSWORD_BCRYPT), $user_id]);
        $_SESSION['toast'] = ['msg' => 'Senha alterada com sucesso!', 'type' => 'success'];
        header('Location: perfil.php'); exit;
    }
}

// Recarrega dados após possível update
$stmt = $pdo->prepare("SELECT nome, apelido, telefone, email, aceitar_whatsapp, notificacoes, envia_whatsapp FROM usuarios WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<?php include 'includes/header.php'; ?>

<div class="max-w-lg mx-auto">
    <h1 class="text-3xl font-bold mb-8 text-[var(--primary)]">Meu Perfil</h1>

    <?php if ($erro): ?>
        <div class="bg-red-900/40 border border-red-600 p-4 rounded-xl mb-6 flex gap-3 items-center text-sm">
            <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
        </div>
    <?php endif; ?>

    <!-- ── Dados do perfil ── -->
    <form method="POST" class="bg-gray-800 p-8 rounded-2xl border border-gray-700 space-y-5 mb-6">
        <h2 class="text-lg font-bold mb-2"><i class="fas fa-user mr-2 text-[var(--primary)]"></i>Dados Pessoais</h2>

        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Nome Completo</label>
            <input type="text" name="nome" value="<?= htmlspecialchars($user['nome']) ?>" required
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Apelido (opcional)</label>
            <input type="text" name="apelido" value="<?= htmlspecialchars($user['apelido'] ?? '') ?>"
                   class="w-full p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Telefone (WhatsApp)</label>
            <div class="relative">
                <i class="fas fa-phone absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="tel" name="telefone" value="<?= htmlspecialchars($user['telefone'] ?? '') ?>"
                       class="w-full pl-10 pr-4 p-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
            </div>
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Email (não editável)</label>
            <input type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled
                   class="w-full p-3 bg-gray-600 rounded-xl border border-gray-700 cursor-not-allowed text-gray-400">
        </div>

        <div class="space-y-3 pt-2">
            <?php if ($_SESSION['role'] === 'vendedor'): ?>
                <!-- Vendedor: pode receber WhatsApp e notificações -->
                <p class="text-xs text-gray-500 uppercase tracking-wider font-semibold mb-1">Como vendedor</p>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="aceitar_whatsapp" <?= $user['aceitar_whatsapp'] ? 'checked' : '' ?>
                           class="w-5 h-5 rounded accent-orange-500">
                    <span class="text-gray-300 text-sm flex items-center gap-2">
                        <i class="fab fa-whatsapp text-green-400"></i>
                        Aceitar notificações de status por WhatsApp
                    </span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="notificacoes" <?= $user['notificacoes'] ? 'checked' : '' ?>
                           class="w-5 h-5 rounded accent-orange-500">
                    <span class="text-gray-300 text-sm flex items-center gap-2">
                        <i class="fas fa-bell text-orange-400"></i>
                        Ativar notificações no app
                    </span>
                </label>
            <?php else: ?>
                <!-- Admin / Expedição: pode enviar WhatsApp aos vendedores -->
                <p class="text-xs text-gray-500 uppercase tracking-wider font-semibold mb-1">Notificações</p>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="envia_whatsapp" <?= ($user['envia_whatsapp'] ?? 1) ? 'checked' : '' ?>
                           class="w-5 h-5 rounded accent-orange-500">
                    <span class="text-gray-300 text-sm flex items-center gap-2">
                        <i class="fab fa-whatsapp text-green-400"></i>
                        Abrir WhatsApp ao alterar status de pedidos
                        <span class="text-xs text-gray-500">(para notificar vendedores)</span>
                    </span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="notificacoes" <?= $user['notificacoes'] ? 'checked' : '' ?>
                           class="w-5 h-5 rounded accent-orange-500">
                    <span class="text-gray-300 text-sm flex items-center gap-2">
                        <i class="fas fa-bell text-orange-400"></i>
                        Ativar notificações no app
                    </span>
                </label>
            <?php endif; ?>
        </div>

        <button type="submit" name="salvar_perfil"
                class="w-full btn-primary py-3 rounded-xl font-bold text-lg hover:opacity-90 transition">
            <i class="fas fa-floppy-disk mr-2"></i>Salvar Alterações
        </button>
    </form>

    <!-- ── Alterar senha ── -->
    <form method="POST" class="bg-gray-800 p-8 rounded-2xl border border-gray-700 space-y-5">
        <h2 class="text-lg font-bold mb-2"><i class="fas fa-lock mr-2 text-[var(--primary)]"></i>Alterar Senha</h2>

        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Senha Atual</label>
            <div class="relative">
                <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="password" name="senha_atual" id="senhaAtual" required
                       class="w-full pl-10 pr-12 py-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                <button type="button" onclick="togglePass('senhaAtual','eye0')"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white">
                    <i class="fas fa-eye" id="eye0"></i>
                </button>
            </div>
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Nova Senha</label>
            <div class="relative">
                <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="password" name="nova_senha" id="novaSenha" required minlength="6"
                       oninput="checkNova()"
                       class="w-full pl-10 pr-12 py-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                <button type="button" onclick="togglePass('novaSenha','eye1')"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white">
                    <i class="fas fa-eye" id="eye1"></i>
                </button>
            </div>
            <!-- Barra de força da senha -->
            <div class="mt-2 h-1.5 w-full bg-gray-700 rounded-full overflow-hidden">
                <div id="forca-bar" class="h-full rounded-full transition-all duration-300" style="width:0%"></div>
            </div>
            <p id="forca-label" class="text-xs text-gray-500 mt-1"></p>
        </div>
        <div>
            <label class="block mb-2 text-gray-300 text-sm font-medium">Confirmar Nova Senha</label>
            <div class="relative">
                <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="password" name="confirma_senha" id="confirmaSenha" required
                       oninput="checkMatch()"
                       class="w-full pl-10 pr-12 py-3 bg-gray-700 rounded-xl border border-gray-600 focus:border-[var(--primary)] focus:outline-none">
                <button type="button" onclick="togglePass('confirmaSenha','eye2')"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white">
                    <i class="fas fa-eye" id="eye2"></i>
                </button>
            </div>
            <p id="match-msg" class="text-xs mt-1 hidden"></p>
        </div>

        <button type="submit" name="alterar_senha"
                class="w-full bg-blue-700 hover:bg-blue-600 text-white py-3 rounded-xl font-bold text-lg transition">
            <i class="fas fa-key mr-2"></i>Alterar Senha
        </button>
    </form>
</div>

<script>
function togglePass(id, iconId) {
    const i = document.getElementById(id);
    const e = document.getElementById(iconId);
    i.type = i.type === 'password' ? 'text' : 'password';
    e.classList.toggle('fa-eye'); e.classList.toggle('fa-eye-slash');
}
function checkNova() {
    const v = document.getElementById('novaSenha').value;
    const bar = document.getElementById('forca-bar');
    const lbl = document.getElementById('forca-label');
    let score = 0;
    if (v.length >= 6)  score++;
    if (v.length >= 10) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const configs = [
        ['0%',   'bg-gray-600', ''],
        ['25%',  'bg-red-500',  'Muito fraca'],
        ['50%',  'bg-yellow-500','Fraca'],
        ['75%',  'bg-blue-500', 'Boa'],
        ['90%',  'bg-green-500','Forte'],
        ['100%', 'bg-green-400','Muito forte'],
    ];
    const [w, c, t] = configs[Math.min(score, 5)];
    bar.style.width = w;
    bar.className = 'h-full rounded-full transition-all duration-300 ' + c;
    lbl.textContent = t;
    lbl.className = 'text-xs mt-1 ' + (score < 2 ? 'text-red-400' : score < 4 ? 'text-yellow-400' : 'text-green-400');
    checkMatch();
}
function checkMatch() {
    const a = document.getElementById('novaSenha').value;
    const b = document.getElementById('confirmaSenha').value;
    const m = document.getElementById('match-msg');
    if (!b) { m.classList.add('hidden'); return; }
    m.classList.remove('hidden');
    if (a === b) { m.textContent = '✓ Senhas coincidem'; m.className = 'text-xs mt-1 text-green-400'; }
    else         { m.textContent = '✗ Senhas não coincidem'; m.className = 'text-xs mt-1 text-red-400'; }
}
</script>

<?php include 'includes/footer.php'; ?>
