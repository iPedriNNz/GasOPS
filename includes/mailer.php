<?php
/**
 * Mailer via SMTP com STARTTLS — compatível com MailerSend (porta 587)
 *
 * Configuração em includes/config.php:
 *   define('SMTP_HOST', 'smtp.mailersend.net');
 *   define('SMTP_PORT', 587);
 *   define('SMTP_USER', 'usuario@dominio.mlsender.net');
 *   define('SMTP_PASS', 'sua_senha');
 *   define('SMTP_FROM', 'usuario@dominio.mlsender.net');
 *   define('SMTP_NAME', 'Nome do Remetente');
 */

function enviarEmail(string $para, string $assunto, string $corpo_html): bool {
    $host = defined('SMTP_HOST') ? SMTP_HOST : '';
    $port = defined('SMTP_PORT') ? (int)SMTP_PORT : 587;
    $user = defined('SMTP_USER') ? SMTP_USER : '';
    $pass = defined('SMTP_PASS') ? SMTP_PASS : '';
    $from = defined('SMTP_FROM') ? SMTP_FROM : $user;
    $name = defined('SMTP_NAME') ? SMTP_NAME : 'Sistema';

    if (!$host || !$user || !$pass) {
        error_log("[Mailer] SMTP não configurado.");
        return false;
    }

    try {
        // Conecta em texto plano (STARTTLS — porta 587)
        $socket = fsockopen($host, $port, $errno, $errstr, 15);
        if (!$socket) {
            throw new Exception("Conexão falhou em {$host}:{$port} — {$errstr} ({$errno})");
        }

        stream_set_timeout($socket, 15);

        $read = function() use ($socket): string {
            $buf = '';
            while ($line = fgets($socket, 512)) {
                $buf .= $line;
                // Linha de resposta final: código + espaço (ex: "250 OK")
                if (strlen($line) >= 4 && $line[3] === ' ') break;
            }
            return $buf;
        };

        $cmd = function(string $c) use ($socket, $read): string {
            fputs($socket, $c . "\r\n");
            return $read();
        };

        $read(); // banner de boas-vindas do servidor

        // EHLO para negociar capacidades
        $ehlo = $cmd("EHLO " . gethostname());

        // STARTTLS — promove a conexão para TLS
        $r = $cmd("STARTTLS");
        if (strpos($r, '220') === false) {
            throw new Exception("STARTTLS recusado: {$r}");
        }

        // Ativa criptografia na stream existente
        $crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if (!$crypto) {
            throw new Exception("Falha ao ativar TLS/STARTTLS");
        }

        // Novo EHLO após TLS
        $cmd("EHLO " . gethostname());

        // Autenticação LOGIN
        $cmd("AUTH LOGIN");
        $cmd(base64_encode($user));
        $r = $cmd(base64_encode($pass));
        if (strpos($r, '235') === false) {
            throw new Exception("Autenticação falhou: {$r}");
        }

        // Envelope
        $r = $cmd("MAIL FROM:<{$from}>");
        if (strpos($r, '250') === false) {
            throw new Exception("MAIL FROM rejeitado: {$r}");
        }

        $r = $cmd("RCPT TO:<{$para}>");
        if (strpos($r, '250') === false && strpos($r, '251') === false) {
            throw new Exception("RCPT TO rejeitado: {$r}");
        }

        $cmd("DATA");

        // Montar mensagem multipart
        $boundary = md5(uniqid('', true));
        $corpo_txt = strip_tags(str_replace(
            ['<br>', '<br/>', '<br />', '</p>', '</h1>', '</h2>', '</h3>'],
            "\n", $corpo_html
        ));

        $msg  = "From: =?UTF-8?B?" . base64_encode($name) . "?= <{$from}>\r\n";
        $msg .= "To: {$para}\r\n";
        $msg .= "Subject: =?UTF-8?B?" . base64_encode($assunto) . "?=\r\n";
        $msg .= "MIME-Version: 1.0\r\n";
        $msg .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
        $msg .= "Date: " . date('r') . "\r\n";
        $msg .= "X-Mailer: GasometroMailer/1.0\r\n";
        $msg .= "\r\n";

        // Parte texto puro
        $msg .= "--{$boundary}\r\n";
        $msg .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $msg .= chunk_split(base64_encode($corpo_txt)) . "\r\n";

        // Parte HTML
        $msg .= "--{$boundary}\r\n";
        $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
        $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $msg .= chunk_split(base64_encode($corpo_html)) . "\r\n";

        $msg .= "--{$boundary}--\r\n";

        fputs($socket, $msg . "\r\n.\r\n");
        $r = $read();

        $cmd("QUIT");
        fclose($socket);

        $ok = strpos($r, '250') !== false;
        if (!$ok) {
            error_log("[Mailer] Servidor recusou a mensagem: {$r}");
        }
        return $ok;

    } catch (Exception $e) {
        error_log("[Mailer] " . $e->getMessage());
        if (isset($socket) && is_resource($socket)) {
            fclose($socket);
        }
        return false;
    }
}

/**
 * Template HTML padrão para emails do sistema
 */
function emailTemplate(
    string $titulo,
    string $conteudo,
    string $app_name = 'Gasômetro Madeiras'
): string {
    return <<<HTML
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background:#111827;font-family:system-ui,-apple-system,sans-serif">
  <div style="max-width:520px;margin:40px auto;background:#1f2937;border-radius:16px;
              overflow:hidden;border:1px solid #374151;box-shadow:0 20px 60px rgba(0,0,0,.5)">

    <!-- Cabeçalho -->
    <div style="background:linear-gradient(135deg,#f97316,#ea580c);padding:28px 32px">
      <h1 style="margin:0;color:white;font-size:20px;font-weight:700;letter-spacing:-.3px">
        🪵 {$app_name}
      </h1>
      <p style="margin:4px 0 0;color:rgba(255,255,255,.7);font-size:13px">
        Sistema de Agendamentos e Operações
      </p>
    </div>

    <!-- Corpo -->
    <div style="padding:32px;color:#f3f4f6">
      <h2 style="margin:0 0 20px;font-size:20px;color:#f97316;font-weight:700">{$titulo}</h2>
      {$conteudo}
    </div>

    <!-- Rodapé -->
    <div style="padding:16px 32px;background:#111827;border-top:1px solid #374151;
                text-align:center;color:#6b7280;font-size:12px">
      © {$app_name} — Email automático, não responda a esta mensagem.
    </div>
  </div>
</body>
</html>
HTML;
}