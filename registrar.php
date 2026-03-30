<?php
require_once 'includes/config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . ($_SESSION['role'] === 'vendedor' ? 'meus_agendamentos.php' : 'dashboard.php'));
    exit;
}

$name_file = __DIR__ . '/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Agendamentos Gasômetro';

$sucesso = $erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome     = trim($_POST['nome'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');
    $senha    = $_POST['senha'] ?? '';
    $senha2   = $_POST['senha2'] ?? '';

    if (!$nome || !$email || !$senha) {
        $erro = "Preencha todos os campos obrigatórios.";
    } elseif ($senha !== $senha2) {
        $erro = "As senhas não coincidem.";
    } elseif (strlen($senha) < 6) {
        $erro = "A senha deve ter pelo menos 6 caracteres.";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $erro = "Este email já está cadastrado.";
        } else {
            $senha_hash = password_hash($senha, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("INSERT INTO usuarios (nome, telefone, email, senha, role, aprovado) VALUES (?, ?, ?, ?, 'vendedor', 0)");
            $stmt->execute([$nome, $telefone, $email, $senha_hash]);

            // Notifica admins sobre novo cadastro pendente
            $novo_id = $pdo->lastInsertId();
            $mensagem = "Novo usuário aguardando aprovação: " . htmlspecialchars($nome) . " (" . htmlspecialchars($email) . ")";
            $stmt_adm = $pdo->prepare("SELECT id FROM usuarios WHERE role = 'admin'");
            $stmt_adm->execute();
            foreach ($stmt_adm->fetchAll(PDO::FETCH_COLUMN) as $adm_id) {
                $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?, ?, NULL)")
                    ->execute([$adm_id, $mensagem]);
            }

            $sucesso = "Cadastro realizado! Aguarde aprovação do administrador.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro — <?= htmlspecialchars($app_name) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root { --primary: #f97316; }
        body { background: #111827; color: white; font-family: system-ui, sans-serif; }
        .btn-primary { background: var(--primary); }
        input:focus { outline: none; border-color: var(--primary) !important; }
        .req-item { transition: color 0.2s; }
        .req-item.ok { color: #22c55e; }
        .req-item.fail { color: #6b7280; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center bg-gray-900 px-4 py-10">
    <div class="w-full max-w-lg">
        <div class="text-center mb-8">
            <?php $logo_path = $_SERVER['DOCUMENT_ROOT'] . '/uploads/logo.png'; ?>
            <?php if (file_exists($logo_path)): ?>
                <img src="/uploads/logo.png" alt="Logo" class="h-16 mx-auto mb-4 object-contain">
            <?php else: ?>
                <div class="w-16 h-16 bg-orange-500 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-truck text-3xl text-white"></i>
                </div>
            <?php endif; ?>
            <h1 class="text-3xl font-bold text-[var(--primary)]"><?= htmlspecialchars($app_name) ?></h1>
        </div>

        <div class="bg-gray-800 p-8 rounded-2xl shadow-2xl border border-gray-700">
            <h2 class="text-xl font-bold mb-6 text-center">Criar nova conta</h2>
            <h2 class="text-xl font-bold mb-6 text-center">Após o cadastro avise um Gestor ou Administrador para fazer a liberação!!!</h2>

            <?php if ($sucesso): ?>
                <div class="bg-green-900/50 border border-green-500 p-6 rounded-xl text-center">
                    <i class="fas fa-circle-check text-green-400 text-4xl mb-3"></i>
                    <p class="text-lg font-medium"><?= htmlspecialchars($sucesso) ?></p>
                    <a href="/index.php" class="mt-4 inline-block text-[var(--primary)] hover:underline">← Voltar para o login</a>
                </div>
            <?php else: ?>
                <?php if ($erro): ?>
                    <div class="bg-red-900/50 border border-red-500 p-4 rounded-xl mb-6 flex items-center gap-3 text-sm">
                        <i class="fas fa-circle-xmark text-red-400 text-lg"></i>
                        <span><?= htmlspecialchars($erro) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-5" id="formRegistro">
                    <div>
                        <label class="block mb-2 text-gray-300 text-sm font-medium">Nome Completo *</label>
                        <div class="relative">
                            <i class="fas fa-user absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="text" name="nome" required value="<?= htmlspecialchars($_POST['nome'] ?? '') ?>"
                                   class="w-full pl-10 pr-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block mb-2 text-gray-300 text-sm font-medium">Email *</label>
                        <div class="relative">
                            <i class="fas fa-envelope absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                   class="w-full pl-10 pr-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block mb-2 text-gray-300 text-sm font-medium">Telefone (WhatsApp)</label>
                        <div class="relative">
                            <i class="fas fa-phone absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="tel" name="telefone" value="<?= htmlspecialchars($_POST['telefone'] ?? '') ?>"
                                   class="w-full pl-10 pr-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block mb-2 text-gray-300 text-sm font-medium">Senha *</label>
                        <div class="relative">
                            <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="password" name="senha" id="senhaInput" required
                                   class="w-full pl-10 pr-12 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white"
                                   oninput="checkSenha()">
                            <button type="button" onclick="toggleSenha('senhaInput','eye1')"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white">
                                <i class="fas fa-eye" id="eye1"></i>
                            </button>
                        </div>
                        <!-- Requisitos visuais -->
                        <div class="mt-3 space-y-1 text-xs">
                            <div class="req-item fail flex items-center gap-2" id="req-len">
                                <i class="fas fa-circle w-3"></i> Mínimo 6 caracteres
                            </div>
                            <div class="req-item fail flex items-center gap-2" id="req-upper">
                                <i class="fas fa-circle w-3"></i> Uma letra maiúscula
                            </div>
                            <div class="req-item fail flex items-center gap-2" id="req-num">
                                <i class="fas fa-circle w-3"></i> Um número
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block mb-2 text-gray-300 text-sm font-medium">Confirmar Senha *</label>
                        <div class="relative">
                            <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="password" name="senha2" id="senha2Input" required
                                   class="w-full pl-10 pr-12 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white"
                                   oninput="checkSenha()">
                            <button type="button" onclick="toggleSenha('senha2Input','eye2')"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white">
                                <i class="fas fa-eye" id="eye2"></i>
                            </button>
                        </div>
                        <p id="match-msg" class="text-xs mt-2 hidden"></p>
                    </div>
                    <button type="submit"
                            class="w-full btn-primary text-white py-3 rounded-xl font-bold text-lg hover:opacity-90 transition">
                        <i class="fas fa-user-plus mr-2"></i>Cadastrar
                    </button>
                </form>
            <?php endif; ?>

            <p class="text-center mt-6 text-gray-400 text-sm">
                Já tem conta? <a href="/index.php" class="text-[var(--primary)] hover:underline font-medium">Faça login</a>
            </p>
        </div>
    </div>
    <script>
    function toggleSenha(id, iconId) {
        const input = document.getElementById(id);
        const icon  = document.getElementById(iconId);
        input.type = input.type === 'password' ? 'text' : 'password';
        icon.classList.toggle('fa-eye');
        icon.classList.toggle('fa-eye-slash');
    }
    function checkSenha() {
        const val  = document.getElementById('senhaInput').value;
        const val2 = document.getElementById('senha2Input').value;
        setReq('req-len',   val.length >= 6);
        setReq('req-upper', /[A-Z]/.test(val));
        setReq('req-num',   /[0-9]/.test(val));
        const msg = document.getElementById('match-msg');
        if (val2.length > 0) {
            msg.classList.remove('hidden');
            if (val === val2) {
                msg.textContent = '✓ Senhas coincidem';
                msg.className = 'text-xs mt-2 text-green-400';
            } else {
                msg.textContent = '✗ Senhas não coincidem';
                msg.className = 'text-xs mt-2 text-red-400';
            }
        } else {
            msg.classList.add('hidden');
        }
    }
    function setReq(id, ok) {
        const el = document.getElementById(id);
        el.classList.toggle('ok', ok);
        el.classList.toggle('fail', !ok);
        el.querySelector('i').className = ok ? 'fas fa-circle-check w-3' : 'fas fa-circle w-3';
    }
    </script>
</body>
</html>
