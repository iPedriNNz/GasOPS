<?php
require_once 'includes/config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . ($_SESSION['role'] === 'vendedor' ? 'meus_agendamentos.php' : 'dashboard.php'));
    exit;
}

$name_file = __DIR__ . '/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Agendamentos Gasômetro';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido. Recarregue a página e tente novamente.";
    } elseif (isLockedOut()) {
        $erro = "Muitas tentativas falhadas. Tente novamente em 15 minutos.";
    } else {
        $email = sanitizeEmail($_POST['email'] ?? '');
        $senha = $_POST['senha'] ?? '';

        if (!empty($email) && !empty($senha)) {
            $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = ? AND aprovado = 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($senha, $user['senha'])) {
                recordSuccessfulLogin();
                $_SESSION['user_id']       = $user['id'];
                $_SESSION['role']          = $user['role'];
                $_SESSION['nome']          = $user['nome'];
                $_SESSION['apelido']       = $user['apelido'] ?? null;
                $_SESSION['last_activity'] = time();
                audit($pdo, 'login', 'usuarios', $user['id'], "Login: {$user['email']}");
                // TV mode — redireciona para dashboard fullscreen
                if (!empty($user['tv_mode'])) {
                    header('Location: dashboard_geral.php?tv=1'); exit;
                }
                // Gestor vai para dashboard
                $dest = match($user['role']) {
                    'vendedor' => 'meus_agendamentos.php',
                    'gestor'   => 'dashboard_geral.php',
                    default    => 'dashboard.php',
                };
                header('Location: ' . $dest);
                exit;
            } else {
                recordFailedLogin($email);
                $erro = "Email ou senha inválidos, ou conta ainda não aprovada.";
            }
        } else {
            $erro = "Preencha email e senha.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($app_name) ?></title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#f97316">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root { --primary: #f97316; }
        body { background: #111827; color: white; font-family: system-ui, sans-serif; }
        .btn-primary { background: var(--primary); }
        input:focus { outline: none; border-color: var(--primary) !important; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center bg-gray-900 px-4">
    <div class="w-full max-w-md">
        <!-- Logo / identidade -->
        <div class="text-center mb-8">
            <?php
            $logo_path = $_SERVER['DOCUMENT_ROOT'] . '/uploads/logo.png';
            if (file_exists($logo_path)): ?>
                <img src="/uploads/logo.png" alt="Logo" class="h-16 mx-auto mb-4 object-contain">
            <?php else: ?>
                <div class="w-16 h-16 bg-orange-500 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-truck text-3xl text-white"></i>
                </div>
            <?php endif; ?>
            <h1 class="text-3xl font-bold text-[var(--primary)]"><?= htmlspecialchars($app_name) ?></h1>
            <p class="text-gray-400 mt-1">Gestão de pedidos e expedição</p>
        </div>

        <div class="bg-gray-800 p-8 rounded-2xl shadow-2xl border border-gray-700">
            <h2 class="text-xl font-bold mb-6 text-center">Entrar no sistema</h2>

            <?php if ($erro): ?>
                <div class="bg-red-900/50 border border-red-500 p-4 rounded-xl mb-6 flex items-center gap-3 text-sm">
                    <i class="fas fa-circle-xmark text-red-400 text-lg"></i>
                    <span><?= htmlspecialchars($erro) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-5">
                <?= csrfField() ?>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Email</label>
                    <div class="relative">
                        <i class="fas fa-envelope absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input type="email" name="email" required autofocus
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                               class="w-full pl-10 pr-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white">
                    </div>
                </div>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Senha</label>
                    <div class="relative">
                        <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input type="password" name="senha" required id="senhaInput"
                               class="w-full pl-10 pr-12 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white">
                        <button type="button" onclick="toggleSenha()"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white">
                            <i class="fas fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>
                <div class="text-right">
                    <a href="/recuperar_senha.php" class="text-sm text-[var(--primary)] hover:underline">Esqueci minha senha</a>
                </div>
                <button type="submit"
                        class="w-full btn-primary text-white py-3 rounded-xl font-bold text-lg hover:opacity-90 transition">
                    <i class="fas fa-right-to-bracket mr-2"></i>Entrar
                </button>
            </form>

            <p class="text-center mt-6 text-gray-400 text-sm">
                Ainda não tem conta?
                <a href="/registrar.php" class="text-[var(--primary)] hover:underline font-medium">Cadastre-se aqui</a>
            </p>
        </div>
    </div>
    <script>
    function toggleSenha() {
        const input = document.getElementById('senhaInput');
        const icon  = document.getElementById('eyeIcon');
        input.type = input.type === 'password' ? 'text' : 'password';
        icon.classList.toggle('fa-eye');
        icon.classList.toggle('fa-eye-slash');
    }
    </script>
</body>
</html>
