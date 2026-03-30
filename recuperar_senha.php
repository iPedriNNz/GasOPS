<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/mailer.php';

if (isset($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }

$name_file = __DIR__ . '/app_name.txt';
$app_name  = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Agendamentos Gasômetro';

$sucesso = $erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (!$email) {
        $erro = "Informe seu email.";
    } else {
        $stmt = $pdo->prepare("SELECT id, nome FROM usuarios WHERE email = ? AND aprovado = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $token  = bin2hex(random_bytes(32));
            $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
            $pdo->prepare("UPDATE usuarios SET reset_token = ?, reset_expiry = ? WHERE id = ?")
                ->execute([$token, $expiry, $user['id']]);

            $protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
            $link = $protocolo . '://' . $_SERVER['HTTP_HOST'] . '/redefinir_senha.php?token=' . $token;

            $conteudo = "
                <p style='margin:0 0 16px;color:#d1d5db'>Olá, <strong style='color:white'>{$user['nome']}</strong>!</p>
                <p style='margin:0 0 24px;color:#d1d5db'>Recebemos uma solicitação para redefinir sua senha. Clique no botão abaixo (válido por <strong>1 hora</strong>):</p>
                <div style='text-align:center;margin:24px 0'>
                    <a href='{$link}' style='background:#f97316;color:white;text-decoration:none;padding:14px 32px;border-radius:12px;font-weight:700;font-size:16px;display:inline-block'>
                        Redefinir Minha Senha
                    </a>
                </div>
                <p style='margin:24px 0 0;color:#6b7280;font-size:13px'>Se não foi você quem solicitou, ignore este email. Sua senha permanece a mesma.</p>
                <p style='margin:8px 0 0;color:#6b7280;font-size:12px;word-break:break-all'>Link: {$link}</p>
            ";

            $html = emailTemplate('Redefinição de Senha', $conteudo, $app_name);
            $enviado = enviarEmail($email, "Redefinição de senha — {$app_name}", $html);

            if (!$enviado) {
                error_log("[Recuperar Senha] Falha ao enviar para: $email");
            }
        }
        // Mensagem genérica — não revela se o email existe
        $sucesso = "Se este email estiver cadastrado e aprovado, você receberá um link em breve. Verifique também sua caixa de spam.";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Recuperar Senha — <?= htmlspecialchars($app_name) ?></title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>:root{--primary:#f97316}body{background:#111827;color:white;font-family:system-ui,sans-serif}.btn-primary{background:var(--primary)}</style>
</head>
<body class="min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <?php $logo = $_SERVER['DOCUMENT_ROOT'] . '/uploads/logo.png'; ?>
            <?php if (file_exists($logo)): ?>
                <img src="/uploads/logo.png" class="h-14 mx-auto mb-4 object-contain">
            <?php else: ?>
                <div class="w-14 h-14 bg-orange-500 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-truck text-2xl text-white"></i>
                </div>
            <?php endif; ?>
            <h1 class="text-2xl font-bold text-[var(--primary)]"><?= htmlspecialchars($app_name) ?></h1>
        </div>

        <div class="bg-gray-800 p-8 rounded-2xl border border-gray-700 shadow-2xl">
            <div class="text-center mb-6">
                <div class="w-14 h-14 bg-orange-500/20 border border-orange-500/50 rounded-2xl flex items-center justify-center mx-auto mb-3">
                    <i class="fas fa-key text-2xl text-orange-400"></i>
                </div>
                <h2 class="text-xl font-bold">Recuperar Senha</h2>
                <p class="text-gray-400 text-sm mt-1">Informe seu email para receber o link</p>
            </div>

            <?php if ($sucesso): ?>
                <div class="bg-green-900/40 border border-green-600 p-5 rounded-xl text-center">
                    <i class="fas fa-envelope text-green-400 text-3xl mb-3"></i>
                    <p class="text-green-300 font-medium"><?= htmlspecialchars($sucesso) ?></p>
                    <a href="/index.php" class="mt-4 inline-block text-[var(--primary)] hover:underline text-sm">← Voltar ao login</a>
                </div>
            <?php else: ?>
                <?php if ($erro): ?>
                    <div class="bg-red-900/40 border border-red-600 p-4 rounded-xl mb-5 flex gap-3 items-center text-sm">
                        <i class="fas fa-circle-xmark text-red-400"></i><?= htmlspecialchars($erro) ?>
                    </div>
                <?php endif; ?>
                <form method="POST" class="space-y-5">
                    <div>
                        <label class="block mb-2 text-gray-300 text-sm font-medium">Email cadastrado</label>
                        <div class="relative">
                            <i class="fas fa-envelope absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="email" name="email" required autofocus
                                   class="w-full pl-10 pr-4 py-3 bg-gray-700 rounded-xl border border-gray-600 text-white focus:border-orange-500 focus:outline-none">
                        </div>
                    </div>
                    <button type="submit" class="w-full btn-primary text-white py-3 rounded-xl font-bold hover:opacity-90 transition">
                        <i class="fas fa-paper-plane mr-2"></i>Enviar link de recuperação
                    </button>
                </form>
                <p class="text-center mt-5 text-gray-400 text-sm">
                    <a href="/index.php" class="text-[var(--primary)] hover:underline">← Voltar ao login</a>
                </p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
