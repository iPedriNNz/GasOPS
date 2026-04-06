<?php
require_once __DIR__ . '/includes/config.php';

$token = trim($_GET['token'] ?? '');
$erro = $sucesso = '';

if (!$token) { header('Location: index.php'); exit; }

$stmt = $pdo->prepare("SELECT id, nome FROM usuarios WHERE reset_token = ? AND reset_expiry > NOW()");
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    $erro = "Link inválido ou expirado. Solicite um novo.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    // Verificar CSRF token
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido. Recarregue a página e tente novamente.";
    } else {
        $senha  = $_POST['senha'] ?? '';
        $senha2 = $_POST['senha2'] ?? '';
        if (strlen($senha) < 6) {
            $erro = "A senha deve ter pelo menos 6 caracteres.";
        } elseif ($senha !== $senha2) {
            $erro = "As senhas não coincidem.";
        } else {
            $hash = password_hash($senha, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE usuarios SET senha = ?, reset_token = NULL, reset_expiry = NULL WHERE id = ?")
                ->execute([$hash, $user['id']]);
            $sucesso = "Senha redefinida com sucesso!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redefinir Senha</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>:root{--primary:#f97316}body{background:#111827;color:white;font-family:system-ui,sans-serif}.btn-primary{background:var(--primary)}</style>
</head>
<body class="min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-md bg-gray-800 p-8 rounded-2xl border border-gray-700 shadow-2xl">
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-orange-500/20 border border-orange-500 rounded-2xl flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-lock text-3xl text-orange-400"></i>
            </div>
            <h1 class="text-2xl font-bold text-[var(--primary)]">Nova Senha</h1>
        </div>

        <?php if ($sucesso): ?>
            <div class="bg-green-900/50 border border-green-500 p-5 rounded-xl text-center">
                <i class="fas fa-circle-check text-green-400 text-3xl mb-3"></i>
                <p class="font-medium"><?= htmlspecialchars($sucesso) ?></p>
                <a href="/index.php" class="mt-4 inline-block text-[var(--primary)] hover:underline">← Ir para o login</a>
            </div>
        <?php elseif ($erro && !$user): ?>
            <div class="bg-red-900/50 border border-red-500 p-5 rounded-xl text-center">
                <i class="fas fa-circle-xmark text-red-400 text-3xl mb-3"></i>
                <p><?= htmlspecialchars($erro) ?></p>
                <a href="/recuperar_senha.php" class="mt-4 inline-block text-[var(--primary)] hover:underline">Solicitar novo link</a>
            </div>
        <?php else: ?>
            <?php if ($erro): ?>
                <div class="bg-red-900/50 border border-red-500 p-4 rounded-xl mb-6 text-sm"><?= htmlspecialchars($erro) ?></div>
            <?php endif; ?>
            <form method="POST" class="space-y-5">
                <?= csrfField() ?>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Nova Senha</label>
                    <input type="password" name="senha" required minlength="6"
                           class="w-full px-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white focus:border-orange-500 focus:outline-none">
                </div>
                <div>
                    <label class="block mb-2 text-gray-300 text-sm font-medium">Confirmar Nova Senha</label>
                    <input type="password" name="senha2" required
                           class="w-full px-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white focus:border-orange-500 focus:outline-none">
                </div>
                <button type="submit" class="w-full btn-primary text-white py-3 rounded-xl font-bold hover:opacity-90 transition">
                    <i class="fas fa-check mr-2"></i>Salvar nova senha
                </button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
