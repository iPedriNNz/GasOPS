<?php
/**
 * includes/security.php — Funções de segurança da aplicação
 *
 * Implementa CSRF protection, brute force prevention, rate limiting,
 * e outras medidas de segurança.
 */

// ─── CSRF Protection ───────────────────────────────────────────
function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCsrfToken(string $token): bool {
    return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
}

// ─── Brute Force Protection ────────────────────────────────────
function recordFailedLogin(string $email): void {
    $key = 'failed_logins_' . md5($email);
    $attempts = $_SESSION[$key] ?? 0;
    $_SESSION[$key] = $attempts + 1;
    $_SESSION[$key . '_last'] = time();
}

function recordSuccessfulLogin(): void {
    // Limpar tentativas falhadas após login bem-sucedido
    foreach ($_SESSION as $k => $v) {
        if (str_starts_with($k, 'failed_logins_')) {
            unset($_SESSION[$k]);
        }
    }
}

function isLockedOut(): bool {
    $max_attempts = 5;
    $lockout_time = 15 * 60; // 15 minutos

    foreach ($_SESSION as $k => $v) {
        if (str_starts_with($k, 'failed_logins_') && !str_ends_with($k, '_last')) {
            $last_key = $k . '_last';
            if (($v >= $max_attempts) && isset($_SESSION[$last_key]) && (time() - $_SESSION[$last_key]) < $lockout_time) {
                return true;
            }
        }
    }
    return false;
}

// ─── Safe Pagination ───────────────────────────────────────────
function safeLimitOffset(int $limit, int $offset): array {
    $limit = max(1, min(100, $limit)); // 1-100
    $offset = max(0, $offset);
    return [$limit, $offset];
}

// ─── Input Sanitization Helpers ────────────────────────────────
function sanitizeString(string $str): string {
    return trim(htmlspecialchars(strip_tags($str), ENT_QUOTES, 'UTF-8'));
}

function sanitizeEmail(string $email): string {
    return filter_var(trim($email), FILTER_SANITIZE_EMAIL);
}

// ─── Security Headers (adicionar em header.php se necessário) ──
// Nota: Alguns headers já estão em .htaccess ou server config
?>