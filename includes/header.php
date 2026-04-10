<?php
/**
 * includes/header.php — Cabeçalho global da aplicação
 *
 * CORREÇÃO MOBILE: Estado do menu hambúrguer (openMenu) agora está no
 * x-data do próprio <nav>, eliminando o problema de eventos Alpine
 * disparados em contextos desconectados que causava falha no mobile
 * e flash de dropdown→inline no desktop.
 *
 * Inclui suporte à nova aba "Pedidos de Corte" (pedidos_corte.php).
 */

$name_file      = $_SERVER['DOCUMENT_ROOT'] . '/app_name.txt';
$app_name       = file_exists($name_file) ? trim(file_get_contents($name_file)) : 'Gasômetro Ops';
$logo_path      = '/uploads/logo.png';
$full_logo_path = $_SERVER['DOCUMENT_ROOT'] . '/uploads/logo.png';

// ── Notificações ─────────────────────────────────────────────────
$notif_count = 0;
$notifs      = [];
if (isset($_SESSION['user_id'])) {
    try {
        $sn = $pdo->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id=? AND lida=0");
        $sn->execute([$_SESSION['user_id']]);
        $notif_count = (int)$sn->fetchColumn();

        $sn2 = $pdo->prepare("SELECT * FROM notificacoes WHERE usuario_id=? ORDER BY lida ASC, created_at DESC LIMIT 10");
        $sn2->execute([$_SESSION['user_id']]);
        $notifs = $sn2->fetchAll();
    } catch(Exception $e) { /* silencioso */ }
}

$toast = $_SESSION['toast'] ?? null;
unset($_SESSION['toast']);

$role = $_SESSION['role'] ?? '';
$cp   = basename($_SERVER['PHP_SELF']);

// ── Detecção de aba ativa ────────────────────────────────────────
$dash_pages   = ['dashboard.php','dashboard_geral.php','dashboard_agendamentos.php',
                 'dashboard_cancelamentos.php','dashboard_devolucoes.php','dashboard_otif.php','dashboard_cortes.php'];
$agenda_pages = ['meus_agendamentos.php','todos_pedidos.php','cadastro_pedido.php',
                 'detalhes_pedido.php','editar_pedido.php','cargas_do_dia.php'];
$mapas_pages  = ['meus_mapas.php','mapas_vendedor.php'];
$canc_pages   = ['cancelamentos.php','cadastro_cancelamento.php','detalhes_cancelamento.php'];
$dev_pages    = ['devolucoes.php','folha_devolucao.php','detalhes_devolucao.php'];
$otif_pages   = ['otif.php','cadastro_otif.php'];
$rota_pages   = ['roteirizacao.php'];
$corte_pages  = ['pedidos_corte.php','cadastro_pedido_corte.php','detalhes_pedido_corte.php'];
$relatorio_pages = ['relatorio_expedicao_diario.php'];
// dashboard pages registered above in $dash_pages
$admin_pages  = ['index.php','auditoria.php','configuracoes.php','usuarios.php','rotas.php',
                 'motivos_cancelamento.php','editar_usuario.php','motivos_otif.php'];

$dash_active   = in_array($cp, $dash_pages);
$agenda_active = in_array($cp, $agenda_pages);
$mapas_active  = in_array($cp, $mapas_pages);
$canc_active   = in_array($cp, $canc_pages);
$dev_active    = in_array($cp, $dev_pages);
$otif_active   = in_array($cp, $otif_pages);
$rota_active   = in_array($cp, $rota_pages);
$corte_active  = in_array($cp, $corte_pages);
$relatorio_active = in_array($cp, $relatorio_pages);
$admin_active  = in_array($cp, $admin_pages) || str_contains($_SERVER['PHP_SELF'] ?? '', '/admin/');

$canc_label = $role === 'vendedor' ? 'Meus Cancelamentos' : 'Cancelamentos';
$dev_label  = $role === 'vendedor' ? 'Minhas Devoluções'  : 'Devoluções';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($app_name) ?></title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#f97316">
    <link rel="apple-touch-icon" href="/icons/icon-192x192.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --primary:#f97316; --primary-dark:#ea580c; }
        body  { background:#0f172a; color:#f1f5f9; font-family:'Segoe UI',Arial,sans-serif; }

        /* ══════════════════════════════════════════════════════
           GLASSMORPHISM + ANIMAÇÕES MODERNAS
           ══════════════════════════════════════════════════════ */

        /* ── Transições de Página ──────────────────────────────── */
        body { opacity: 1; animation: fadeIn 0.6s ease-out; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        .page-body > * { animation: slideUp 0.5s ease-out forwards; }
        .page-body > *:nth-child(1) { animation-delay: 0.1s; }
        .page-body > *:nth-child(2) { animation-delay: 0.15s; }
        .page-body > *:nth-child(3) { animation-delay: 0.2s; }
        .page-body > *:nth-child(4) { animation-delay: 0.25s; }
        .page-body > *:nth-child(5) { animation-delay: 0.3s; }

        /* ── Loading de Página ─────────────────────────────────── */
        #page-loader {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: linear-gradient(135deg, rgba(15,23,42,0.95) 0%, rgba(24,32,49,0.95) 100%);
            display: flex; align-items: center; justify-content: center;
            z-index: 10000; opacity: 0; pointer-events: none;
            transition: opacity 0.4s ease-out;
        }
        #page-loader.show { opacity: 1; pointer-events: all; }

        .loader-spinner {
            width: 50px; height: 50px; position: relative;
        }
        .loader-spinner::before, .loader-spinner::after {
            content: ''; position: absolute; width: 100%; height: 100%;
            border-radius: 50%;
            border: 3px solid transparent;
            border-top-color: #f97316;
            border-right-color: #fb923c;
            animation: spin 2s linear infinite;
        }
        .loader-spinner::after {
            border-top-color: #ea580c;
            border-left-color: #f97316;
            animation: spin 2s linear infinite reverse;
            width: 70%; height: 70%;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
        }
        @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

        .loader-text {
            position: absolute; bottom: 80px;
            color: #fb923c; font-size: 12px; font-weight: 600;
            letter-spacing: 2px; animation: pulse 1.5s ease-in-out infinite;
        }
        @keyframes pulse { 0%, 100% { opacity: 0.6; } 50% { opacity: 1; } }

        /* ── GLASSMORPHISM CARDS ───────────────────────────────── */
        .glass-card {
            background: rgba(255, 255, 255, 0.05) !important;
            backdrop-filter: blur(10px) saturate(180%);
            border: 1px solid rgba(255, 255, 255, 0.1) !important;
            border-radius: 16px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
            transition: all 0.3s cubic-bezier(0.4, 0.0, 0.2, 1);
        }
        .glass-card:hover {
            background: rgba(255, 255, 255, 0.08) !important;
            border-color: rgba(249, 115, 22, 0.3) !important;
            transform: translateY(-8px);
            box-shadow: 0 16px 48px rgba(249, 115, 22, 0.2);
        }

        /* Aplicar glassmorphism aos cards existentes */
        .bg-gray-800 {
            background: rgba(30, 41, 59, 0.7) !important;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1) !important;
        }

        /* ── TOPNAV COM GLASSMORPHISM ──────────────────────────── */
        .topnav {
            background: linear-gradient(135deg, rgba(30, 41, 59, 0.85) 0%, rgba(24, 32, 49, 0.85) 100%);
            backdrop-filter: blur(12px) saturate(200%);
            border-bottom: 1px solid rgba(249, 115, 22, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), 0 0 40px rgba(249, 115, 22, 0.05);
        }

        /* ── NAV ITEMS COM ANIMAÇÕES ───────────────────────────── */
        .nav-item {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 11px; border-radius: 9px; font-size: 13px; font-weight: 500;
            color: #94a3b8; text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0.0, 0.2, 1);
            white-space: nowrap; cursor: pointer; background: none; border: none; line-height: 1;
            position: relative;
        }
        .nav-item::before {
            content: ''; position: absolute; inset: 0;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 9px; opacity: 0;
            transition: opacity 0.2s ease;
            z-index: -1;
        }
        .nav-item:hover::before { opacity: 1; }
        .nav-item:hover {
            color: #f1f5f9;
            transform: translateX(2px);
        }
        .nav-item.active {
            background: rgba(249, 115, 22, 0.15);
            color: #fb923c;
            font-weight: 700;
            box-shadow: inset 0 0 0 1px rgba(249, 115, 22, 0.35);
            text-shadow: 0 0 8px rgba(249, 115, 22, 0.3);
        }

        /* ── STATUS BADGES ANIMADAS ────────────────────────────── */
        .status-badge {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600;
            transition: all 0.3s ease;
        }
        .status-badge::before {
            content: ''; width: 6px; height: 6px; border-radius: 50%;
            background: currentColor; animation: pulse-dot 2s ease-in-out infinite;
        }
        @keyframes pulse-dot {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(1.2); }
        }
        .status-badge.success { color: #34d399; }
        .status-badge.warning { color: #fb923c; animation: float 3s ease-in-out infinite; }
        .status-badge.error { color: #f87171; animation: shake 0.5s infinite; }
        .status-badge.info { color: #60a5fa; }

        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-3px); }
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-2px); }
            75% { transform: translateX(2px); }
        }

        .nav-sep { width:1px; height:22px; background:rgba(255,255,255,.1); margin:0 3px; flex-shrink:0; }

        /* ── BOTÕES COM BRILHO ─────────────────────────────────── */
        .btn-primary {
            background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
            color:#111827; font-weight:700;
            position: relative; overflow: hidden;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(249, 115, 22, 0.3);
        }
        .btn-primary::after {
            content: ''; position: absolute; top: -50%; right: -50%; width: 200%; height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.3), transparent);
            animation: none;
            transition: animation 0.3s ease;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(249, 115, 22, 0.4);
        }
        .btn-primary:active {
            transform: translateY(0);
            box-shadow: 0 2px 10px rgba(249, 115, 22, 0.3);
        }

        .ic-dash  { color:#a78bfa; }
        .ic-ag    { color:#fb923c; }
        .ic-canc  { color:#f87171; }
        .ic-dev   { color:#60a5fa; }
        .ic-otif  { color:#34d399; }
        .ic-corte { color:#fbbf24; }
        .ic-admin { color:#94a3b8; }

        /* ── AVATAR COM BRILHO ─────────────────────────────────── */
        .avatar {
            width:30px; height:30px; border-radius:50%;
            background: linear-gradient(135deg,#f97316,#ea580c);
            display:flex; align-items:center; justify-content:center;
            font-size:12px; font-weight:700; color:#fff; flex-shrink:0;
            box-shadow: 0 4px 12px rgba(249, 115, 22, 0.3);
            transition: all 0.3s ease;
        }
        .avatar:hover {
            transform: scale(1.05);
            box-shadow: 0 6px 16px rgba(249, 115, 22, 0.4);
        }

        /* ── DROPDOWN COM VIDRO ────────────────────────────────── */
        .dropdown-panel {
            position:absolute; right:0; top:calc(100% + 8px);
            background: rgba(30, 41, 59, 0.8);
            backdrop-filter: blur(10px);
            border:1px solid rgba(255,255,255,.15);
            border-radius:14px;
            box-shadow: 0 16px 48px rgba(0,0,0,.5);
            z-index:300; overflow:hidden;
            animation: slideDown 0.3s cubic-bezier(0.4, 0.0, 0.2, 1);
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .mobile-menu-body {
            border-top:1px solid rgba(255,255,255,.07);
            padding:10px 14px 14px;
            background: rgba(24, 32, 49, 0.8);
            backdrop-filter: blur(10px);
            display:flex; flex-direction:column; gap:2px;
        }
        .mobile-menu-body .nav-item { display:flex !important; }

        @keyframes pulse-red { 0%,100%{opacity:1} 50%{opacity:.35} }
        .blink-urgent { animation:pulse-red 1.5s ease-in-out infinite; }
        .page-body { max-width:1400px; margin:0 auto; padding:24px 20px; }

        /* ── NÚMEROS ANIMADOS (CONTADORES) ─────────────────────── */
        .counter {
            font-variant-numeric: tabular-nums;
            font-feature-settings: "tnum" 1;
        }

        /* ── PADRÃO BACKGROUND SUTIL ───────────────────────────── */
        body::before {
            content: '';
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background:
                radial-gradient(circle at 20% 50%, rgba(249, 115, 22, 0.05) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(249, 115, 22, 0.03) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
        }

        /* ── SKELETON LOADING (para dados) ─────────────────────── */
        .skeleton {
            animation: skeleton-loading 1s linear infinite alternate;
            background: linear-gradient(90deg, rgba(255,255,255,0.1), rgba(255,255,255,0.2), rgba(255,255,255,0.1));
            background-size: 200% 100%;
        }
        @keyframes skeleton-loading {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
    </style>
</head>
<body>

<!-- ════════════════════════════════════════════════════
     PAGE LOADER CUSTOMIZADO — Glassmorphism
     ════════════════════════════════════════════════════ -->
<div id="page-loader">
    <div class="flex flex-col items-center gap-4">
        <div class="loader-spinner"></div>
        <div class="loader-text">CARREGANDO</div>
    </div>
</div>

<script>
    // Mostrar loader ao navegar para um link
    document.addEventListener('click', function(e) {
        const link = e.target.closest('a');
        if (link && !link.hasAttribute('target') && !link.classList.contains('no-load')) {
            const href = link.getAttribute('href');
            // Se é um link interno (não começa com http e não é #), mostra loader
            if (href && !href.startsWith('http') && !href.startsWith('#')) {
                document.getElementById('page-loader').classList.add('show');
            }
        }
    });

    // Esconder loader quando página carregar
    window.addEventListener('load', function() {
        setTimeout(() => {
            document.getElementById('page-loader').classList.remove('show');
        }, 500);
    });

    // Se página recarrega (form submit), mostra loader
    document.addEventListener('submit', function(e) {
        const form = e.target;
        // Se não é um form AJAX (sem data-ajax), mostra loader
        if (!form.hasAttribute('data-ajax')) {
            document.getElementById('page-loader').classList.add('show');
        }
    });
</script>

<?php if ($toast): ?>
<div x-data="{ show:true }" x-show="show" x-transition x-init="setTimeout(()=>show=false,4000)"
     style="position:fixed;top:20px;right:20px;z-index:9999;display:flex;align-items:center;gap:10px;
            padding:12px 18px;border-radius:14px;font-size:13px;font-weight:600;
            box-shadow:0 8px 32px rgba(0,0,0,.5);
            background:<?= $toast['type']==='success'?'#16a34a':($toast['type']==='error'?'#dc2626':'#2563eb') ?>;color:#fff">
    <i class="fas <?= $toast['type']==='success'?'fa-check-circle':($toast['type']==='error'?'fa-circle-xmark':'fa-circle-info') ?>"></i>
    <?= htmlspecialchars($toast['msg']) ?>
    <button @click="show=false" style="margin-left:8px;opacity:.6;cursor:pointer;background:none;border:none;color:inherit">
        <i class="fas fa-xmark"></i>
    </button>
</div>
<?php endif; ?>

<?php if (isset($_SESSION['user_id'])): ?>
<!--
    NAVBAR — x-data centralizado no <nav>.
    openMenu controla o hambúrguer mobile diretamente via @click no botão,
    sem dispatch de eventos. Isso garante funcionamento em todos os navegadores
    mobile e elimina o flash desktop (era causado por Alpine detectar largura
    tardiamente quando o estado vivia num componente filho separado).
-->
<?php
// ── Avisos ativos não vistos nesta sessão ─────────────────────
$avisos_modal = [];
try {
    $av_stmt = $pdo->prepare("
        SELECT * FROM avisos
        WHERE ativo=1 AND data_inicio<=CURDATE() AND data_fim>=CURDATE()
        ORDER BY FIELD(prioridade,'urgente','alerta','info'), id DESC
    ");
    $av_stmt->execute();
    $todos_avisos = $av_stmt->fetchAll();
    $vistos = $_SESSION['avisos_vistos'] ?? [];
    foreach ($todos_avisos as $av) {
        if (!in_array($av['id'], $vistos)) $avisos_modal[] = $av;
    }
} catch (Throwable $e) { $avisos_modal = []; }
?>
<nav class="topnav sticky top-0 z-50" x-data="{ openMenu: false }">

    <!-- Linha principal -->
    <div style="max-width:1400px;margin:0 auto;padding:0 16px;height:56px;display:flex;align-items:center;gap:6px;">

        <!-- Logo -->
        <a href="/dashboard_geral.php" style="display:flex;align-items:center;gap:10px;text-decoration:none;flex-shrink:0;margin-right:6px;">
            <?php if (file_exists($full_logo_path)): ?>
                <img src="<?= $logo_path ?>?v=<?= filemtime($full_logo_path) ?>" alt="Logo"
                     style="height:34px;width:auto;object-fit:contain;border-radius:8px;">
            <?php else: ?>
                <div style="width:34px;height:34px;background:linear-gradient(135deg,#f97316,#c2410c);border-radius:10px;
                            display:flex;align-items:center;justify-content:center;">
                    <i class="fas fa-truck" style="color:#fff;font-size:15px;"></i>
                </div>
            <?php endif; ?>
            <span class="hidden lg:inline" style="font-size:15px;font-weight:800;color:#fb923c;letter-spacing:-.3px;">
                <?= htmlspecialchars($app_name) ?>
            </span>
        </a>

        <div class="nav-sep hidden lg:block"></div>

        <!-- Links desktop — ocultos em mobile via Tailwind hidden/lg:flex -->
        <div class="hidden lg:flex items-center gap-1 flex-1">
            <?php if (in_array($role, ['admin','gestor'])): ?>
            <a href="/dashboard_geral.php" class="nav-item <?= $dash_active?'active':'' ?>">
                <i class="fas fa-gauge-high ic-dash"></i><span>Dashboard</span>
            </a>
            <?php endif; ?>

            <?php if ($role === 'vendedor'): ?>
            <a href="/meus_agendamentos.php" class="nav-item <?= $agenda_active?'active':'' ?>">
                <i class="fas fa-list ic-ag"></i><span>Meus Agendamentos</span>
            </a>
            <a href="/meus_mapas.php" class="nav-item <?= $mapas_active?'active':'' ?>">
                <i class="fas fa-truck ic-mapas"></i><span>Mapas de Entrega</span>
            </a>
            <?php else: ?>
            <a href="/todos_pedidos.php" class="nav-item <?= $agenda_active?'active':'' ?>">
                <i class="fas fa-boxes-stacked ic-ag"></i><span>Agendamentos</span>
            </a>
            <?php endif; ?>

            <div class="nav-sep"></div>
            <a href="/devolucoes.php" class="nav-item <?= $dev_active?'active':'' ?>">
                <i class="fas fa-rotate-left ic-dev"></i><span><?= $dev_label ?></span>
            </a>

            <div class="nav-sep"></div>
            <a href="/pedidos_corte.php" class="nav-item <?= $corte_active?'active':'' ?>">
                <i class="fas fa-scissors ic-corte"></i><span>Cortes</span>
            </a>

            <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
            <div class="nav-sep"></div>
            <a href="/otif.php" class="nav-item <?= $otif_active?'active':'' ?>">
                <i class="fas fa-chart-line ic-otif"></i><span>OTIF</span>
            </a>

            <?php if (in_array($role, ['admin','expedicao'])): ?>
            <div class="nav-sep"></div>
            <a href="/roteirizacao.php" class="nav-item <?= basename($_SERVER['PHP_SELF'])==='roteirizacao.php'?'active':'' ?>">
                <i class="fas fa-route" style="color:#34d399"></i><span>Roteirização</span>
            </a>
            <?php endif; ?>

            <div class="nav-sep"></div>
            <a href="/relatorio_expedicao_diario.php" class="nav-item <?= $relatorio_active?'active':'' ?>">
                <i class="fas fa-file-pdf ic-relatorio"></i><span>Expedição</span>
            </a>
            <?php endif; ?>

            <?php if ($role === 'admin'): ?>
            <div class="nav-sep"></div>
            <a href="/admin/" class="nav-item <?= $admin_active?'active':'' ?>">
                <i class="fas fa-gear ic-admin"></i><span>Admin</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- Área direita: busca + sino + user + hambúrguer -->
        <div style="display:flex;align-items:center;gap:3px;flex-shrink:0;margin-left:auto;">

            <!-- Busca global -->
            <div class="relative" x-data="{ open:false }">
                <button @click="open=!open; $nextTick(()=>{ if(open){ let el=document.getElementById('gs-input'); if(el) el.focus(); } })"
                        class="nav-item" style="padding:7px 10px;" title="Busca global">
                    <i class="fas fa-search" style="font-size:14px;color:#94a3b8;"></i>
                </button>
                <div x-show="open" x-transition @click.away="open=false"
                     class="dropdown-panel" style="width:300px;padding:14px;">
                    <form method="GET" action="<?= $role === 'vendedor' ? '/busca_vendedor.php' : '/busca.php' ?>" style="display:flex;gap:8px;">
                        <div style="position:relative;flex:1;">
                            <i class="fas fa-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#64748b;font-size:12px;"></i>
                            <input type="text" name="q" id="gs-input" placeholder="Pedido, cliente..."
                                   style="width:100%;padding:9px 10px 9px 30px;background:#0f172a;border:1px solid rgba(255,255,255,.12);
                                          border-radius:9px;color:#f1f5f9;font-size:13px;outline:none;">
                        </div>
                        <button type="submit" class="btn-primary" style="padding:9px 14px;border-radius:9px;border:none;cursor:pointer;">
                            <i class="fas fa-arrow-right" style="font-size:13px;"></i>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Sino de notificações -->
            <div class="relative" x-data="{ open:false }">
                <button @click="open=!open" class="nav-item" style="padding:7px 10px;position:relative;" title="Notificações">
                    <i class="fas fa-bell" style="font-size:15px;color:#94a3b8;"></i>
                    <span id="bell-badge"
                          style="position:absolute;top:3px;right:3px;background:#ef4444;color:#fff;
                                 font-size:9px;font-weight:700;border-radius:999px;
                                 min-width:16px;height:16px;display:<?= $notif_count>0?'flex':'none' ?>;
                                 align-items:center;justify-content:center;
                                 padding:0 3px;line-height:1;box-shadow:0 0 0 2px #1e293b;">
                        <?= $notif_count > 9 ? '9+' : $notif_count ?>
                    </span>
                </button>
                <div x-show="open" x-transition @click.away="open=false"
                     class="dropdown-panel" style="width:320px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;
                                padding:12px 16px;border-bottom:1px solid rgba(255,255,255,.07);">
                        <span style="font-size:13px;font-weight:700;">
                            Notificações
                            <?php if ($notif_count > 0): ?>
                            <span style="background:#ef4444;color:#fff;font-size:10px;padding:1px 6px;border-radius:999px;margin-left:4px;">
                                <?= $notif_count ?>
                            </span>
                            <?php endif; ?>
                        </span>
                        <div style="display:flex;gap:12px;align-items:center;">
                            <?php if ($notif_count > 0): ?>
                            <form method="POST" action="/notificacoes.php">
                                <input type="hidden" name="marcar_todas_lidas" value="1">
                                <button style="font-size:11px;color:#60a5fa;background:none;border:none;cursor:pointer;">
                                    <i class="fas fa-check-double"></i> Marcar lidas
                                </button>
                            </form>
                            <?php endif; ?>
                            <a href="/notificacoes.php" style="font-size:11px;color:#fb923c;text-decoration:none;">Ver todas</a>
                        </div>
                    </div>
                    <div style="max-height:320px;overflow-y:auto;">
                        <?php if (empty($notifs)): ?>
                            <p style="text-align:center;color:#64748b;font-size:13px;padding:24px 0;">
                                <i class="fas fa-bell-slash" style="margin-right:6px;"></i>Sem notificações
                            </p>
                        <?php else: ?>
                            <?php foreach ($notifs as $n):
                                // Resolver link da notificação
                                $lnk = '/notificacoes.php';
                                if (!empty($n['pedido_id']))         $lnk = "/detalhes_pedido.php?id={$n['pedido_id']}";
                                elseif (!empty($n['pedido_corte_id'])) $lnk = "/detalhes_pedido_corte.php?id={$n['pedido_corte_id']}";
                                elseif (preg_match('/cancelamento_id=(\d+)/i',$n['mensagem'],$m2)) $lnk = "/detalhes_cancelamento.php?id={$m2[1]}";
                                elseif (preg_match('/corte/iu', $n['mensagem']))       $lnk = '/pedidos_corte.php';
                                elseif (preg_match('/devoluc/iu', $n['mensagem']))    $lnk = '/devolucoes.php';
                                elseif (preg_match('/cancelamento/iu',$n['mensagem']))$lnk = '/cancelamentos.php';
                                $href = "/notificacoes.php?marcar={$n['id']}&voltar=".urlencode($lnk);
                            ?>
                            <a href="<?= $href ?>"
                               style="display:flex;align-items:flex-start;gap:10px;padding:11px 16px;
                                      border-bottom:1px solid rgba(255,255,255,.05);text-decoration:none;transition:background .1s;"
                               onmouseover="this.style.background='rgba(255,255,255,.04)'"
                               onmouseout="this.style.background=''">
                                <span style="width:7px;height:7px;border-radius:50%;flex-shrink:0;margin-top:5px;
                                             background:<?= !$n['lida']?'#60a5fa':'#334155' ?>;"></span>
                                <div style="flex:1;min-width:0;">
                                    <p style="font-size:12px;color:<?= !$n['lida']?'#f1f5f9':'#64748b' ?>;
                                              font-weight:<?= !$n['lida']?'500':'400' ?>;line-height:1.4;
                                              overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                        <?= htmlspecialchars(mb_substr($n['mensagem'],0,70)) ?>
                                    </p>
                                    <p style="font-size:10px;color:#475569;margin-top:2px;">
                                        <?= date('d/m H:i', strtotime($n['created_at'])) ?>
                                    </p>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="nav-sep" style="height:26px;"></div>

            <!-- Usuário -->
            <div class="relative" x-data="{ open:false }">
                <button @click="open=!open"
                        style="display:flex;align-items:center;gap:8px;padding:5px 10px 5px 6px;
                               border-radius:10px;background:none;border:none;cursor:pointer;transition:background .15s;"
                        onmouseover="this.style.background='rgba(255,255,255,.06)'"
                        onmouseout="this.style.background=''">
                    <div class="avatar">
                        <?= mb_strtoupper(mb_substr($_SESSION['apelido'] ?? $_SESSION['nome'] ?? '?',0,1)) ?>
                    </div>
                    <span class="hidden lg:block"
                          style="font-size:13px;font-weight:600;color:#cbd5e1;max-width:90px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                        <?= htmlspecialchars($_SESSION['apelido'] ?? $_SESSION['nome'] ?? '') ?>
                    </span>
                    <i class="fas fa-chevron-down hidden lg:block" style="font-size:9px;color:#475569;"></i>
                </button>
                <div x-show="open" x-transition @click.away="open=false"
                     class="dropdown-panel" style="width:192px;padding:6px 0;">
                    <div style="padding:10px 14px 8px;border-bottom:1px solid rgba(255,255,255,.07);margin-bottom:4px;">
                        <p style="font-size:12px;font-weight:700;color:#f1f5f9;"><?= htmlspecialchars($_SESSION['nome'] ?? '') ?></p>
                        <p style="font-size:11px;color:#64748b;margin-top:1px;"><?= ucfirst($role) ?></p>
                    </div>
                    <a href="/perfil.php"
                       style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:#cbd5e1;text-decoration:none;transition:background .1s;"
                       onmouseover="this.style.background='rgba(255,255,255,.06)'" onmouseout="this.style.background=''">
                        <i class="fas fa-user" style="width:14px;color:#64748b;"></i>Meu Perfil
                    </a>
                    <?php if ($role === 'admin'): ?>
                    <a href="/admin/"
                       style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:#cbd5e1;text-decoration:none;transition:background .1s;"
                       onmouseover="this.style.background='rgba(255,255,255,.06)'" onmouseout="this.style.background=''">
                        <i class="fas fa-gear" style="width:14px;color:#64748b;"></i>Administração
                    </a>
                    <a href="/admin/auditoria.php"
                       style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:#cbd5e1;text-decoration:none;transition:background .1s;"
                       onmouseover="this.style.background='rgba(255,255,255,.06)'" onmouseout="this.style.background=''">
                        <i class="fas fa-shield-halved" style="width:14px;color:#64748b;"></i>Auditoria
                    </a>
                    <?php endif; ?>
                    <a href="/ajuda.php"
                       style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:#cbd5e1;text-decoration:none;transition:background .1s;"
                       onmouseover="this.style.background='rgba(255,255,255,.06)'" onmouseout="this.style.background=''">
                        <i class="fas fa-circle-question" style="width:14px;color:#64748b;"></i>Ajuda
                    </a>
                    <div style="border-top:1px solid rgba(255,255,255,.07);margin-top:4px;padding-top:4px;">
                        <a href="/logout.php"
                           style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:#f87171;text-decoration:none;transition:background .1s;"
                           onmouseover="this.style.background='rgba(255,255,255,.06)'" onmouseout="this.style.background=''">
                            <i class="fas fa-right-from-bracket" style="width:14px;"></i>Sair
                        </a>
                    </div>
                </div>
            </div>

            <!-- Hambúrguer — usa openMenu do x-data do <nav> pai, SEM dispatch -->
            <button @click="openMenu = !openMenu"
                    class="nav-item lg:hidden" style="padding:7px 10px;" aria-label="Menu">
                <i class="fas" :class="openMenu ? 'fa-xmark' : 'fa-bars'" style="font-size:16px;color:#94a3b8;"></i>
            </button>
        </div>
    </div>

    <!-- Menu mobile — controlado por openMenu do <nav> -->
    <div x-show="openMenu"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 -translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-1"
         class="mobile-menu-body lg:hidden">

        <?php if (in_array($role, ['admin','gestor'])): ?>
        <a href="/dashboard_geral.php" class="nav-item <?= $dash_active?'active':'' ?>">
            <i class="fas fa-gauge-high ic-dash"></i>Dashboard
        </a>
        <?php endif; ?>

        <?php if ($role === 'vendedor'): ?>
        <a href="/meus_agendamentos.php" class="nav-item <?= $agenda_active?'active':'' ?>">
            <i class="fas fa-list ic-ag"></i>Meus Agendamentos
        </a>
        <a href="/meus_mapas.php" class="nav-item <?= $mapas_active?'active':'' ?>">
            <i class="fas fa-truck ic-mapas"></i>Meus Mapas
        </a>
        <?php else: ?>
        <a href="/todos_pedidos.php" class="nav-item <?= $agenda_active?'active':'' ?>">
            <i class="fas fa-boxes-stacked ic-ag"></i>Agendamentos
        </a>
        <?php endif; ?>

        <a href="/devolucoes.php" class="nav-item <?= $dev_active?'active':'' ?>">
            <i class="fas fa-rotate-left ic-dev"></i><?= $dev_label ?>
        </a>
        <a href="/pedidos_corte.php" class="nav-item <?= $corte_active?'active':'' ?>">
            <i class="fas fa-scissors ic-corte"></i>Pedidos de Corte
        </a>

        <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
        <a href="/otif.php" class="nav-item <?= $otif_active?'active':'' ?>">
            <i class="fas fa-chart-line ic-otif"></i>OTIF
        </a>
        <?php if (in_array($role, ['admin','expedicao'])): ?>
        <a href="/roteirizacao.php" class="nav-item <?= basename($_SERVER['PHP_SELF'])==='roteirizacao.php'?'active':'' ?>">
            <i class="fas fa-route" style="color:#34d399"></i>Roteirização
        </a>
        <?php endif; ?>
        <a href="/relatorio_expedicao_diario.php" class="nav-item <?= $relatorio_active?'active':'' ?>">
            <i class="fas fa-file-pdf ic-relatorio"></i>Expedição
        </a>
        <?php endif; ?>

        <?php if ($role === 'admin'): ?>
        <a href="/admin/" class="nav-item <?= $admin_active?'active':'' ?>">
            <i class="fas fa-gear ic-admin"></i>Admin
        </a>
        <?php endif; ?>

        <div style="height:1px;background:rgba(255,255,255,.07);margin:6px 0;"></div>

        <a href="/notificacoes.php" class="nav-item">
            <i class="fas fa-bell" style="color:#94a3b8;"></i>Notificações
            <?php if ($notif_count > 0): ?>
            <span style="background:#ef4444;color:#fff;font-size:10px;padding:1px 7px;border-radius:999px;font-weight:700;">
                <?= $notif_count ?>
            </span>
            <?php endif; ?>
        </a>
        <a href="/perfil.php" class="nav-item">
            <i class="fas fa-user" style="color:#64748b;"></i>Perfil
        </a>
        <a href="/logout.php" class="nav-item" style="color:#f87171;">
            <i class="fas fa-right-from-bracket"></i>Sair
        </a>
    </div>
</nav>
<?php endif; ?>

<div class="page-body">

<?php
// ── Gestor: badge somente leitura ────────────────────────────
if (($role??'') === 'gestor'): ?>
<div class="mb-4 flex items-center gap-2 bg-amber-900/30 border border-amber-700/50 text-amber-300 text-sm px-4 py-2 rounded-xl">
    <i class="fas fa-eye"></i>
    <span>Você está no modo <strong>Gestor — somente leitura</strong>. Nenhuma ação pode ser executada.</span>
</div>
<?php endif; ?>

<?php if (!empty($avisos_modal)): ?>
<!-- Modal de avisos -->
<div id="modal-avisos" class="fixed inset-0 z-[200] flex items-center justify-center p-4" style="background:rgba(0,0,0,0.75)">
    <div class="bg-gray-900 border border-gray-700 rounded-2xl w-full max-w-md shadow-2xl">
        <div class="p-5 border-b border-gray-700 flex items-center gap-2">
            <i class="fas fa-bullhorn text-[var(--primary)]"></i>
            <h2 class="font-bold text-white">Avisos do Sistema</h2>
            <span class="ml-auto text-xs text-gray-500"><?= count($avisos_modal) ?> aviso(s)</span>
        </div>
        <div class="p-5 space-y-3 max-h-72 overflow-y-auto" id="avisos-lista">
            <?php
            $prio_style = [
                'info'    => ['bg-blue-900/40 border-blue-700',   'text-blue-300',   'ℹ️'],
                'alerta'  => ['bg-yellow-900/40 border-yellow-700','text-yellow-300', '⚠️'],
                'urgente' => ['bg-red-900/40 border-red-700',      'text-red-300',    '🚨'],
            ];
            foreach ($avisos_modal as $av):
                [$bg, $tc, $em] = $prio_style[$av['prioridade']] ?? $prio_style['info'];
            ?>
            <div class="border rounded-xl p-3 <?= $bg ?>">
                <p class="font-bold text-sm <?= $tc ?>"><?= $em ?> <?= htmlspecialchars($av['titulo']) ?></p>
                <p class="text-gray-300 text-sm mt-1 leading-snug"><?= nl2br(htmlspecialchars($av['mensagem'])) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="p-4 border-t border-gray-700 flex justify-end">
            <button onclick="fecharAvisos()"
                    class="btn-primary px-6 py-2 rounded-xl font-bold text-sm">
                ✅ OK, entendi
            </button>
        </div>
    </div>
</div>
<script>
const _avisosIds = <?= json_encode(array_column($avisos_modal, 'id')) ?>;
function fecharAvisos() {
    document.getElementById('modal-avisos').remove();
    // Registra como visto via fetch para atualizar sessão
    fetch('/api/avisos_visto.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ids: _avisosIds})
    });
}
</script>
<?php endif; ?>
