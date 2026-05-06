<?php
/**
 * ajuda.php — Central de Ajuda do GasOPS v2.2
 * 
 * Sistema de help com conteúdo filtrado por role.
 * Roles: admin, gestor, expedicao, vendedor
 * 
 * ATUALIZADO: Maio 2026
 * - Removed Roteirização
 * - Links diretos para PDFs de treinamento
 * - Conteúdo essencial e prático
 * - Fluxos e boas práticas por role
 */

require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php'); exit;
}

$role     = $_SESSION['role'] ?? '';
$cp       = basename($_SERVER['PHP_SELF']);
$tab_ini  = $_GET['tab'] ?? 'inicio';

// Definir nome do PDF conforme role
$pdf_files = [
    'admin'     => 'GasOPS_Manual_Administrador.pdf',
    'gestor'    => 'GasOPS_Manual_Gestor.pdf',
    'expedicao' => 'GasOPS_Manual_Expedicao.pdf',
    'vendedor'  => 'GasOPS_Manual_Vendedor.pdf'
];
$pdf_file = $pdf_files[$role] ?? 'GasOPS_Manual_Geral.pdf';
$pdf_path = '/downloads/' . $pdf_file;

include 'includes/header.php';
?>

<style>
.help-tab-btn {
    display: flex; align-items: center; gap: 8px;
    padding: 10px 14px; border-radius: 12px;
    font-size: 13px; font-weight: 600;
    color: #64748b; cursor: pointer; transition: all .2s;
    background: none; border: none; width: 100%; text-align: left;
}
.help-tab-btn:hover { background: rgba(255,255,255,.05); color: #cbd5e1; }
.help-tab-btn.active { background: rgba(249,115,22,.15); color: #fb923c; }
.help-tab-btn .icon { 
    width: 28px; height: 28px; border-radius: 8px; display: flex;
    align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; 
}

.help-section { display: none; }
.help-section.active { display: block; }

.help-card {
    background: rgba(30,41,59,.7);
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 16px; padding: 20px 24px; margin-bottom: 16px;
}
.help-card h3 {
    font-size: 15px; font-weight: 800; margin-bottom: 12px;
    display: flex; align-items: center; gap: 8px;
}
.help-card h4 {
    font-size: 12px; font-weight: 700; color: #94a3b8;
    text-transform: uppercase; letter-spacing: .06em; margin: 14px 0 6px;
}
.help-step {
    display: flex; gap: 12px; align-items: flex-start;
    padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,.05);
}
.help-step:last-child { border-bottom: none; }
.step-num {
    width: 24px; height: 24px; border-radius: 50%;
    background: rgba(249,115,22,.2); color: #fb923c;
    font-size: 11px; font-weight: 800; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
}
.help-tip {
    background: rgba(249,115,22,.08); border: 1px solid rgba(249,115,22,.2);
    border-radius: 10px; padding: 10px 14px;
    font-size: 13px; color: #fed7aa;
    display: flex; gap: 10px; align-items: flex-start;
    margin: 8px 0;
}
.help-warn {
    background: rgba(239,68,68,.08); border: 1px solid rgba(239,68,68,.2);
    border-radius: 10px; padding: 10px 14px;
    font-size: 13px; color: #fca5a5;
    display: flex; gap: 10px; align-items: flex-start;
    margin: 8px 0;
}
.help-ok {
    background: rgba(52,211,153,.08); border: 1px solid rgba(52,211,153,.2);
    border-radius: 10px; padding: 10px 14px;
    font-size: 13px; color: #6ee7b7;
    display: flex; gap: 10px; align-items: flex-start;
    margin: 8px 0;
}
.shortcut {
    display: inline-flex; align-items: center; gap: 4px;
    background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.15);
    border-radius: 6px; padding: 2px 8px; font-size: 12px;
    font-family: monospace; color: #e2e8f0;
}
.pdf-download-btn {
    display: inline-flex; align-items: center; gap: 8px;
    background: rgba(249,115,22,.2); border: 1px solid rgba(249,115,22,.4);
    border-radius: 8px; padding: 10px 16px; font-size: 13px; font-weight: 700;
    color: #fb923c; text-decoration: none; transition: all .15s;
    margin: 10px 0;
}
.pdf-download-btn:hover { background: rgba(249,115,22,.3); }
.role-badge {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 700;
}
</style>

<!-- ══ Cabeçalho ══════════════════════════════════════════════ -->
<div class="flex flex-wrap justify-between items-center gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-black text-[var(--primary)] flex items-center gap-2">
            <i class="fas fa-circle-question"></i> Central de Ajuda
        </h1>
        <p class="text-sm text-gray-500 mt-1">
            Guia prático do GasOPS para
            <span class="role-badge <?=
                $role==='admin'     ? 'bg-purple-900/50 text-purple-300 border border-purple-700' :
                ($role==='gestor'   ? 'bg-amber-900/50 text-amber-300 border border-amber-700' :
                ($role==='expedicao'? 'bg-blue-900/50 text-blue-300 border border-blue-700' :
                                     'bg-emerald-900/50 text-emerald-300 border border-emerald-700')) ?>">
                <i class="fas <?=
                    $role==='admin'      ? 'fa-shield-halved' :
                    ($role==='gestor'    ? 'fa-eye' :
                    ($role==='expedicao' ? 'fa-truck' : 'fa-user')) ?> text-[10px]"></i>
                <?= ucfirst($role) ?>
            </span>
        </p>
    </div>
    <div class="text-right text-xs text-gray-600">
        <p><strong>Sistema:</strong> GasOPS v2.2</p>
        <p><strong>Atualizado:</strong> Maio 2026</p>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- BANNER - DOWNLOAD PDF -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div style="background: linear-gradient(135deg, rgba(249,115,22,.15) 0%, rgba(234,88,12,.1) 100%);
            border: 1px solid rgba(249,115,22,.3); border-radius: 12px; padding: 20px;
            margin-bottom: 20px; display: flex; align-items: center; gap: 16px;">
    <div style="flex-shrink: 0;">
        <i class="fas fa-file-pdf" style="font-size: 32px; color: #fb923c;"></i>
    </div>
    <div style="flex: 1;">
        <h3 style="color: #fb923c; margin: 0 0 6px; font-size: 16px; font-weight: bold;">
            📖 Manual Completo em PDF
        </h3>
        <p style="color: #cbd5e1; margin: 0 0 10px; font-size: 13px;">
            Baixe o manual profissional completo para seu role com fluxos, screenshots e boas práticas.
        </p>
        <a href="<?= htmlspecialchars($pdf_path) ?>" class="pdf-download-btn" target="_blank">
            <i class="fas fa-download"></i> Baixar Manual PDF
        </a>
    </div>
</div>

<div class="flex gap-5 items-start flex-col lg:flex-row">

    <!-- ══ Sidebar de navegação ═══════════════════════════ -->
    <aside class="w-full lg:w-56 flex-shrink-0">
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-3 lg:sticky lg:top-20 max-h-[calc(100vh-120px)] overflow-y-auto">

            <p class="text-xs text-gray-600 font-bold uppercase tracking-widest px-2 mb-2">Navegação</p>

            <button class="help-tab-btn active" onclick="helpTab('inicio', this)">
                <span class="icon bg-orange-900/40 text-orange-400"><i class="fas fa-house"></i></span>
                Visão Geral
            </button>

            <?php if ($role === 'vendedor'): ?>
            <div class="h-px bg-gray-700 my-2"></div>
            <p class="text-xs text-gray-600 font-bold uppercase tracking-widest px-2 mb-1">Operação</p>
            
            <button class="help-tab-btn" onclick="helpTab('vendedor_fluxo', this)">
                <span class="icon bg-emerald-900/40 text-emerald-400"><i class="fas fa-sitemap"></i></span>
                Fluxo de Pedido
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_agendamentos', this)">
                <span class="icon bg-emerald-900/40 text-emerald-400"><i class="fas fa-calendar-check"></i></span>
                Agendamentos
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_mapas', this)">
                <span class="icon bg-green-900/40 text-green-400"><i class="fas fa-truck"></i></span>
                Mapas de Entrega
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_busca', this)">
                <span class="icon bg-blue-900/40 text-blue-400"><i class="fas fa-search"></i></span>
                Buscar Pedido
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_devolucoes', this)">
                <span class="icon bg-sky-900/40 text-sky-400"><i class="fas fa-undo"></i></span>
                Devoluções
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_cortes', this)">
                <span class="icon bg-yellow-900/40 text-yellow-400"><i class="fas fa-scissors"></i></span>
                Pedidos de Corte
            </button>
            <?php endif; ?>

            <?php if (in_array($role, ['admin', 'expedicao', 'gestor'])): ?>
            <div class="h-px bg-gray-700 my-2"></div>
            <p class="text-xs text-gray-600 font-bold uppercase tracking-widest px-2 mb-1">Dashboards</p>
            
            <button class="help-tab-btn" onclick="helpTab('dashboards_fluxo', this)">
                <span class="icon bg-purple-900/40 text-purple-400"><i class="fas fa-sitemap"></i></span>
                Fluxo Operacional
            </button>
            <?php if ($role !== 'vendedor'): ?>
            <button class="help-tab-btn" onclick="helpTab('dashboard_geral', this)">
                <span class="icon bg-purple-900/40 text-purple-400"><i class="fas fa-chart-line"></i></span>
                Dashboard Geral
            </button>
            <button class="help-tab-btn" onclick="helpTab('dashboard_otif', this)">
                <span class="icon bg-green-900/40 text-green-400"><i class="fas fa-bullseye"></i></span>
                Dashboard OTIF
            </button>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (in_array($role, ['admin', 'expedicao'])): ?>
            <div class="h-px bg-gray-700 my-2"></div>
            <p class="text-xs text-gray-600 font-bold uppercase tracking-widest px-2 mb-1">Expedição</p>
            
            <button class="help-tab-btn" onclick="helpTab('exp_mapas', this)">
                <span class="icon bg-green-900/40 text-green-400"><i class="fas fa-map"></i></span>
                Importar & Gerenciar Mapas
            </button>
            <button class="help-tab-btn" onclick="helpTab('exp_otif', this)">
                <span class="icon bg-emerald-900/40 text-emerald-400"><i class="fas fa-chart-line"></i></span>
                Registrar Divergências OTIF
            </button>
            <button class="help-tab-btn" onclick="helpTab('exp_relatorios', this)">
                <span class="icon bg-red-900/40 text-red-400"><i class="fas fa-file-pdf"></i></span>
                Relatórios
            </button>
            <?php endif; ?>

            <?php if ($role === 'admin'): ?>
            <div class="h-px bg-gray-700 my-2"></div>
            <p class="text-xs text-gray-600 font-bold uppercase tracking-widest px-2 mb-1">Admin</p>
            
            <button class="help-tab-btn" onclick="helpTab('admin_usuarios', this)">
                <span class="icon bg-gray-700 text-gray-400"><i class="fas fa-users"></i></span>
                Usuários & Permissões
            </button>
            <button class="help-tab-btn" onclick="helpTab('admin_motoristas', this)">
                <span class="icon bg-gray-700 text-gray-400"><i class="fas fa-person"></i></span>
                Motoristas & Rotas
            </button>
            <button class="help-tab-btn" onclick="helpTab('admin_config', this)">
                <span class="icon bg-gray-700 text-gray-400"><i class="fas fa-gear"></i></span>
                Configurações
            </button>
            <button class="help-tab-btn" onclick="helpTab('admin_auditoria', this)">
                <span class="icon bg-gray-700 text-gray-400"><i class="fas fa-list-check"></i></span>
                Auditoria
            </button>
            <?php endif; ?>

            <div class="h-px bg-gray-700 my-2"></div>
            <button class="help-tab-btn" onclick="helpTab('boas_praticas', this)">
                <span class="icon bg-pink-900/40 text-pink-400"><i class="fas fa-star"></i></span>
                Boas Práticas
            </button>
            <button class="help-tab-btn" onclick="helpTab('faq', this)">
                <span class="icon bg-cyan-900/40 text-cyan-400"><i class="fas fa-question"></i></span>
                FAQ
            </button>

        </div>
    </aside>

    <!-- ══ Conteúdo ════════════════════════════════════════ -->
    <div class="flex-1 min-w-0">

        <!-- ── INÍCIO ──────────────────────────────────── -->
        <div id="help-inicio" class="help-section active">
            <div class="help-card">
                <h3><i class="fas fa-rocket text-orange-400"></i> Bem-vindo ao GasOPS</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    O <strong>GasOPS</strong> é a plataforma de gestão de expedição e logística da <strong>Gasômetro Madeiras</strong>.
                    Gerencia agendamentos, devoluções, pedidos de corte e acompanha indicadores OTIF em tempo real.
                </p>
                
                <h4>🎯 Seu Acesso</h4>
                <?php if ($role === 'admin'): ?>
                <div class="help-ok"><i class="fas fa-shield-halved mt-0.5 flex-shrink-0"></i>
                    <div><strong>Administrador</strong> — acesso total ao sistema. Gerencia usuários, rotas, motoristas, configurações e auditoria.</div>
                </div>
                <?php elseif ($role === 'gestor'): ?>
                <div class="help-tip"><i class="fas fa-eye mt-0.5 flex-shrink-0"></i>
                    <div><strong>Gestor</strong> — visualização de dashboards e relatórios (somente leitura). Acompanha KPIs e toma decisões.</div>
                </div>
                <?php elseif ($role === 'expedicao'): ?>
                <div class="help-ok"><i class="fas fa-truck mt-0.5 flex-shrink-0"></i>
                    <div><strong>Expedição</strong> — gerencia mapas de entrega, registra divergências OTIF, processa devoluções e acompanha rotina diária.</div>
                </div>
                <?php else: ?>
                <div class="help-ok"><i class="fas fa-user mt-0.5 flex-shrink-0"></i>
                    <div><strong>Vendedor</strong> — cadastra e acompanha seus pedidos, registra devoluções e solicita cortes especiais.</div>
                </div>
                <?php endif; ?>

                <h4>📚 Próximos Passos</h4>
                <div class="help-ok"><i class="fas fa-download mt-0.5 flex-shrink-0"></i>
                    <div><strong>1. Baixe o Manual PDF</strong> no topo dessa página — contém fluxos completos, screenshots e boas práticas</div>
                </div>
                <div class="help-ok"><i class="fas fa-list mt-0.5 flex-shrink-0"></i>
                    <div><strong>2. Navegue as abas</strong> à esquerda para dúvidas rápidas</div>
                </div>
                <div class="help-ok"><i class="fas fa-star mt-0.5 flex-shrink-0"></i>
                    <div><strong>3. Confira Boas Práticas</strong> para evitar erros comuns</div>
                </div>

                <h4>🆘 Precisa de Ajuda?</h4>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Se não encontrar resposta aqui, contate o administrador ou desenvolvedor Pedro Ferreira.</span>
                </div>
            </div>
        </div>

        <!-- ── VENDEDOR: FLUXO ─────────────────────── -->
        <?php if ($role === 'vendedor'): ?>
        <div id="help-vendedor_fluxo" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-sitemap text-orange-400"></i> Fluxo de Pedido (Vendedor)</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Entenda o caminho completo de um pedido desde sua criação até a entrega.
                </p>
                
                <div style="background: rgba(249,115,22,.1); border: 1px solid rgba(249,115,22,.2); border-radius: 8px; padding: 12px; margin: 10px 0; font-size: 12px; line-height: 1.8;">
                    <strong>📍 FLUXO COMPLETO:</strong><br/>
                    1️⃣ <strong>Você cadastra pedido</strong> → "Meus Agendamentos"<br/>
                    2️⃣ <strong>Status: Agendado</strong> → Expedição trata o pedido, agenda ou coloca em rota<br/>
                    3️⃣ <strong>Expedição coloca na carga</strong> → No dia do carregamento, a expedição coloca seu pedido em carga<br/>
                    4️⃣ <strong>Status: Em rota</strong> → Seu pedido entrou na carga / mapa de um motorista<br/>
                    5️⃣ <strong>Motorista entrega</strong> → Normal ou com divergência<br/>
                    6️⃣ <strong>Status: Finalizado</strong> → Entrega concluída
                </div>

                <h4>Pontos Críticos</h4>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>Data de fechamento:</strong> Escolha com cuidado, é a data de fechamento da carga e não de entrega</span>
                </div>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>Rota:</strong> CRÍTICA! Pedido na rota errada atrasa e gera retrabalho</span>
                </div>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>Observações:</strong> CORTE PJ, CORTE PF, ENTREGAR DE AMANHA DE MANHÃ (ROTA DE POUSO ALEGRE)</span>
                </div>
            </div>
        </div>

        <div id="help-vendedor_agendamentos" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-calendar-check text-emerald-400"></i> Meus Agendamentos</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Gerencia todos os seus pedidos cadastrados.
                </p>
                
                <h4>Como cadastrar novo agendamento</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span><strong>Menu lateral</strong> → "Meus Agendamentos"</span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span>Clique <strong>"Novo Agendamento"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span>Preencha: cliente, data, rota, descrição, valor</span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span>Adicione <strong>observações específicas</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">5</div>
                    <span>Clique <strong>"Salvar"</strong></span>
                </div>

                <h4>Estatuses de Pedido</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    🟩 <strong>Agendado Vendedor</strong> = Pedido criado, aguardando inclusão em mapa<br/>
                    🟦 <strong>Agendado Expedição</strong> = Expedição já tratou o pedido (colou nos agendamentos)<br/>
                    🟪 <strong>Em rota</strong> = Já está em um mapa saindo para entrega ou na rota para o próximo carregamento<br/>
                    ✅ <strong>Finalizado</strong> = Entrega concluída
                </div>

                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Você pode <strong>editar</strong> DATA e OBSEVAÇÃO DE pedidos que ainda estão <strong>Agendados</strong></span>
                </div>
            </div>
        </div>

        <div id="help-vendedor_mapas" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-truck text-green-400"></i> Mapas de Entrega</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Acompanhe em tempo real em qual mapa de entrega seus pedidos foram incluídos.
                </p>
                
                <h4>Como funciona</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Menu lateral → <strong>"Mapas de Entrega"</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Escolha <strong>data desejada</strong> no filtro</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Veja <strong>todos os mapas</strong> que saem naquele dia</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Clique em um mapa para ver: motorista, placa, rota, todos os pedidos</span>
                </div>

                <h4>O que significa cada cor</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    🟢 <strong>Verde</strong> = Pedido entregue com SUCESSO<br/>
                    🔴 <strong>Vermelho</strong> = Pedido teve DIVERGÊNCIA (problema)<br/>
                    ⚪ <strong>Cinza</strong> = Pedido pendente (ainda em rota)
                </div>
            </div>
        </div>

        <div id="help-vendedor_busca" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-search text-blue-400"></i> Buscar Meu Pedido</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Encontre rapidamente seu pedido e veja em qual mapa foi incluído.
                </p>
                
                <h4>Passo a Passo</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Use a <strong>barra de busca</strong> no topo da página</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Digite apenas <strong>NÚMEROS</strong> do pedido</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Exemplo: <code class="shortcut">439660</code> (NÃO 439.660)</span>
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>⚠️ IMPORTANTE:</strong> Sistema rejeita números com pontos ou traços</span>
                </div>
            </div>
        </div>

        <div id="help-vendedor_devolucoes" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-undo text-sky-400"></i> Devoluções</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Registre quando cliente quer devolver um pedido já entregue.
                </p>
                
                <h4>Fluxo de Devolução</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span>Menu lateral → <strong>"Devoluções"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span>Clique <strong>"Nova Devolução"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span><strong>Selecione o pedido original</strong> a ser devolvido</span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span><strong>Escolha o motivo:</strong> dano, erro, recusa, etc.</span>
                </div>
                <div class="help-step">
                    <div class="step-num">5</div>
                    <span>Adicione <strong>observações</strong> (opcional)</span>
                </div>
                <div class="help-step">
                    <div class="step-num">6</div>
                    <span>Clique <strong>"Registrar"</strong></span>
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>⏰ PRAZO:</strong> registre MESMO DIA da devolução para não atrasar reembarque</span>
                </div>
            </div>
        </div>

        <div id="help-vendedor_cortes" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-scissors text-yellow-400"></i> Pedidos de Corte</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Acompanhamento de pedidos de corte PJ e PF
                </p>
                
                <h4>Quando usar</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Cortes <strong>Pessoa Física</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Cortes <strong>Pessoa Jurídica</strong></span>
                </div>

                <h4>FLUXO</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span>Menu lateral → <strong>"Pedidos de Corte"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span>Clique <strong>"Novo Pedido de Corte"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span>Preencha: cliente, material, especificações, data desejada e TIPO DE CORTE</span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span>Clique <strong>"Salvar"</strong></span>
                </div>

                <h4>Fluxos dos Cortes</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    <strong>Corte PJ:</strong><br/>
                    1. Vendedor solicita corte PJ<br/>
                    2. Corte é executado na fabrica e retorna para loja<br/>
                    3. Vendedor agenda e a o pedido é colocado em rota no dia solicitado<br/><br/>
                </div>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    <strong>Corte PF:</strong><br/>
                    1. Vendedor solicita corte PF<br/>
                    2. Expedição separa material e envia para fábrica<br/>
                    3. Corte é executado na fabrica e retorna para loja<br/>
                    4. Vendedor agenda e a o pedido é colocado em rota no dia solicitado<br/><br/>
                </div>
                <h4>CADA CORTE É UM PEDIDO SEPARADO, COM UM NÚMERO DE PEDIDO PRÓPRIO. ACOMPANHE CADA CORTE COMO UM PEDIDO NORMAL PARA VER STATUS DIARIAMENTE.</h4>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── DASHBOARDS FLUXO ──────────────────── -->
        <?php if (in_array($role, ['admin', 'expedicao', 'gestor'])): ?>
        <div id="help-dashboards_fluxo" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-sitemap text-purple-400"></i> Fluxo Operacional</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Entenda o fluxo completo de uma operação de expedição do início ao fim.
                </p>
                
                <div style="background: rgba(249,115,22,.1); border: 1px solid rgba(249,115,22,.2); border-radius: 8px; padding: 12px; margin: 10px 0; font-size: 12px; line-height: 1.8;">
                    <strong>📍 FLUXO OPERACIONAL:</strong><br/><br/>
                    <strong>MANHÃ - PLANEJAMENTO:</strong><br/>
                    1. Vendedores cadastram pedidos → "Agendados"<br/>
                    2. Expedição vê cargas do dia<br/>
                    3. Planejam quais mapas sairão<br/><br/>
                    
                    <strong>MEIO DO DIA - IMPORTAÇÃO:</strong><br/>
                    4. NL Gestão exporta mapas em PDF<br/>
                    5. Expedição importa no GasOPS<br/>
                    6. Sistema faz match automático (motorista, pedidos, cliente)<br/>
                    7. Validam e confirmam importação<br/><br/>
                    
                    <strong>TARDE - EXECUÇÃO:</strong><br/>
                    8. Motoristas recebem rotas e saem para entrega<br/>
                    9. Entregam pedidos um a um<br/>
                    10. Alguns têm problema? (atraso, dano, recusa)<br/><br/>
                    
                    <strong>NOITE - REGISTRO:</strong><br/>
                    11. Expedição registra divergências OTIF<br/>
                    12. Se tudo OK ou registrou divergência<br/>
                    13. Mapa se finaliza automaticamente no dia seguinte (D+1)<br/><br/>
                    
                    <strong>D+1 MANHÃ - ANÁLISE:</strong><br/>
                    14. Gestor revisa Dashboard OTIF<br/>
                    15. Vê quais rotas/motoristas tiveram problema<br/>
                    16. Toma ações: feedback, treinamento, processo
                </div>
            </div>
        </div>

        <div id="help-dashboard_geral" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-chart-line text-purple-400"></i> Dashboard Geral</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Visão executiva de KPIs. <strong>Abra TODA MANHÃ para ver saúde do sistema.</strong>
                </p>
                
                <h4>Métricas Principais</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Pedidos do dia:</strong> agendados, com mapa, finalizados</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>OTIF (%):</strong> entregas no prazo E completas vs. meta</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Taxa devolução:</strong> % devoluções vs. entregues</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Pedidos corte:</strong> solicitados, em produção, prontos</span>
                </div>

                <h4>Semáforos (Cores)</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    🟢 <strong>Verde</strong> = Dentro da meta — tudo OK<br/>
                    🟡 <strong>Amarelo</strong> = Próximo ao limite — atenção<br/>
                    🔴 <strong>Vermelho</strong> = Abaixo da meta — ação imediata
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>Se algo está vermelho:</strong> clique no Dashboard OTIF/Devoluções/Cortes para investigar</span>
                </div>
            </div>
        </div>

        <div id="help-dashboard_otif" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-bullseye text-green-400"></i> Dashboard OTIF</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    <strong>On-Time-In-Full</strong>: análise de entregas no prazo E completas.
                </p>
                
                <h4>Métricas</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>OTIF Geral:</strong> % total vs. meta configurada</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>OTIF por Rota:</strong> identifique rotas críticas</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>OTIF por Motorista:</strong> desempenho individual</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Tipos divergência:</strong> atraso, falta, dano, recusa, etc.</span>
                </div>

                <h4>Como Usar</h4>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>OTIF baixo em rota X = problema de planejamento ou motorista</span>
                </div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>OTIF baixo por "Falta de Item" = problema na conferência antes da saída</span>
                </div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>OTIF baixo por "Dano" = problema de embalagem ou motorista</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── EXPEDIÇÃO ──────────────────────────── -->
        <?php if (in_array($role, ['admin', 'expedicao'])): ?>
        <div id="help-exp_mapas" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-map text-green-400"></i> Importar & Gerenciar Mapas</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Mapas vêm do NL Gestão em PDF. GasOPS importa e extrai dados automaticamente.
                </p>
                
                <h4>Passo a Passo de Importação</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span><strong>NL Gestão:</strong> exporte mapa como PDF (com dados de pedidos e valores)</span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span><strong>GasOPS:</strong> Menu → "Meus Mapas" ou "Gerenciar Mapas"</span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span>Clique <strong>"Importar Mapa"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span>Selecione arquivo PDF</span>
                </div>
                <div class="help-step">
                    <div class="step-num">5</div>
                    <span><strong>REVISE dados:</strong> número mapa, motorista, rota, pedidos (muito importante!)</span>
                </div>
                <div class="help-step">
                    <div class="step-num">6</div>
                    <span>Se OK, clique <strong>"Confirmar Importação"</strong></span>
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>CRÍTICO:</strong> motorista matching é automático por nome. Se falhar, ajuste manualmente!</span>
                </div>

                <h4>Ciclo de Vida do Mapa</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    🟦 <strong>Ativo</strong> = Importado, saindo para entrega<br/>
                    🔴 <strong>Com Divergência</strong> = Algum pedido teve problema<br/>
                    ✅ <strong>Finalizado</strong> = Tudo resolvido ou timeout automático (D+1)
                </div>
            </div>
        </div>

        <div id="help-exp_otif" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-chart-line text-emerald-400"></i> Registrar Divergências OTIF</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Quando entrega atrasa ou fica incompleta, registre a divergência.
                </p>
                
                <h4>Tipos de Divergência</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Atraso:</strong> pedido não saiu na data marcada</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Falta de Item:</strong> entrega parcial, faltou produto</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Dano:</strong> produto chegou danificado</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Recusa:</strong> cliente recusou a entrega</span>
                </div>

                <h4>Como Registrar</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span>Abra o <strong>mapa que teve problema</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span>Localize o <strong>pedido afetado</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span>Clique <strong>"Registrar Divergência"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span><strong>Selecione tipo</strong> na lista</span>
                </div>
                <div class="help-step">
                    <div class="step-num">5</div>
                    <span><strong>Descreva com detalhes</strong> (ajuda na análise)</span>
                </div>
                <div class="help-step">
                    <div class="step-num">6</div>
                    <span>Clique <strong>"Salvar"</strong></span>
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>⏰ PRAZO CRÍTICO:</strong> registre no MESMO DIA ou até 10h do dia seguinte. Após isso, mapa se finaliza automaticamente!</span>
                </div>
            </div>
        </div>

        <div id="help-exp_relatorios" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-file-pdf text-red-400"></i> Relatórios</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Gere relatórios consolidados por dia com todos os KPIs.
                </p>
                
                <h4>Relatório Expedição Diário</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Menu → <strong>"Relatório Expedição"</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Escolha <strong>data no calendário</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Sistema monta <strong>resumo consolidado</strong></span>
                </div>

                <h4>O que Contém</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    📊 Mapas saídos<br/>
                    📦 Total de pedidos<br/>
                    ✅ Entregas completadas<br/>
                    ❌ Divergências por tipo<br/>
                    📈 % OTIF do dia<br/>
                    📉 % Devolução
                </div>

                <h4>Exportar para PDF</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>PDF Consolidado:</strong> resumo inteiro em uma página</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>PDF Individual:</strong> cada mapa em detalhe separado</span>
                </div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Revise relatório do dia anterior TODA MANHÃ para entender o que aconteceu</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── ADMIN ────────────────────────────── -->
        <?php if ($role === 'admin'): ?>
        <div id="help-admin_usuarios" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-users text-gray-400"></i> Usuários & Permissões</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Gerencia quem pode acessar o sistema e o que cada pessoa pode fazer.
                </p>
                
                <h4>Criar Novo Usuário</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span><strong>Admin → Usuários</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span>Clique <strong>"Novo Usuário"</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span>Preencha: nome, email, telefone, role</span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span>Sistema envia <strong>link de criar senha</strong> para email</span>
                </div>
                <div class="help-step">
                    <div class="step-num">5</div>
                    <span>Usuário clica link e <strong>define sua senha</strong></span>
                </div>

                <h4>Roles Disponíveis</h4>
                <div style="background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.1); border-radius: 8px; padding: 10px; margin: 10px 0; font-size: 12px;">
                    🔐 <strong>Admin:</strong> acesso total, gerenciamento do sistema<br/>
                    👁️ <strong>Gestor:</strong> visualização de dashboards (somente leitura)<br/>
                    🛒 <strong>Vendedor:</strong> gerenciamento de seus próprios pedidos<br/>
                    🚚 <strong>Expedição:</strong> processamento de mapas e divergências
                </div>

                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Você pode <strong>editar role a qualquer momento</strong> — mudança é imediata no próximo login</span>
                </div>
            </div>
        </div>

        <div id="help-admin_motoristas" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-person text-gray-400"></i> Motoristas & Rotas</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Cadastro de motoristas e rotas — essencial para automação de matching de mapas.
                </p>
                
                <h4>Cadastrar Motorista</h4>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>🔴 CRÍTICO:</strong> nome deve ser exatamente como aparece no NL Gestão para matching automático funcionar</span>
                </div>

                <h4>Dados Obrigatórios</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Nome completo</strong> (exato como NL Gestão)</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>CPF</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>CNH</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Rotas</strong> que normalmente dirige</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Status</strong> (ativo/inativo)</span>
                </div>

                <h4>Configurar Rotas</h4>
                <div class="help-step">
                    <div class="step-num">1</div>
                    <span><strong>Admin → Rotas → Novo</strong></span>
                </div>
                <div class="help-step">
                    <div class="step-num">2</div>
                    <span>Nome: código/identificação (ex: "Rota 01 Pouso Alegre")</span>
                </div>
                <div class="help-step">
                    <div class="step-num">3</div>
                    <span>Cidades atendidas</span>
                </div>
                <div class="help-step">
                    <div class="step-num">4</div>
                    <span>Motoristas disponíveis</span>
                </div>
                <div class="help-step">
                    <div class="step-num">5</div>
                    <span>Salve</span>
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Nunca delete rotas em uso — use desativar para preservar histórico</span>
                </div>
            </div>
        </div>

        <div id="help-admin_config" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-gear text-gray-400"></i> Configurações</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Parâmetros globais que afetam todo o sistema.
                </p>
                
                <h4>Parâmetros Críticos</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Meta OTIF (%):</strong> define "verde" no dashboard</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Limite devolução (%):</strong> quando dispara alerta</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Horário de corte:</strong> até quando agendamentos são aceitos</span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Email para alertas:</strong> recebe notificações críticas</span>
                </div>

                <h4>Integração SMTP</h4>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span><strong>Necessário para emails automáticos.</strong> Configure corretamente e teste depois!</span>
                </div>
            </div>
        </div>

        <div id="help-admin_auditoria" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-list-check text-gray-400"></i> Log de Auditoria</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Rastreamento completo de todas as ações: quem fez, o quê, quando, de qual IP.
                </p>
                
                <h4>Como Usar</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span><strong>Admin → Auditoria</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Filtre por <strong>usuário, ação, período</strong></span>
                </div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Clique em registro para <strong>detalhes completos</strong></span>
                </div>

                <h4>Use Para</h4>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Investigar problemas de dados — rastreia quem mudou o quê</span>
                </div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Identificar ações suspeitas ou erros</span>
                </div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Compliance e rastreabilidade legal</span>
                </div>

                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i>
                    <span>Auditoria é <strong>imutável</strong> — não pode ser deletada ou alterada</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── BOAS PRÁTICAS ──────────────────────────── -->
        <div id="help-boas_praticas" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-star text-yellow-400"></i> Boas Práticas</h3>

                <?php if ($role === 'vendedor'): ?>
                <h4>Para Vendedores</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Cadastre pedidos no MESMO DIA</strong> que confirmar com cliente</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Escolha rota CORRETAMENTE</strong> — pedido na rota errada atrasa</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Informe observações específicas:</strong> horário, pagamento, restrições</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Edite cedo</strong> — mudança depois de incluir em mapa é complicada</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Busque pedidos regularmente</strong> para acompanhar</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Registre devoluções RÁPIDO</strong> — atraso complica reembarque</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span>Use números sem pontos ao buscar (439660, não 439.660)</span></div>
                </div>
                <?php endif; ?>

                <?php if (in_array($role, ['admin', 'expedicao'])): ?>
                <h4>Para Expedição</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Importe mapas assim que tiver PDFs</strong> do NL Gestão</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Valide motorista</strong> no matching automático — ajuste se necessário</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Registre divergências NO MESMO DIA</strong> ou até 10h do próximo</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Descreva divergência com detalhes</strong> — ajuda análise</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Processe devoluções RÁPIDO</strong> para evitar atrasos</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Mantenha nomes motoristas atualizados</strong> (match automático)</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Revise relatório do dia anterior</strong> TODA MANHÃ</span></div>
                </div>
                <?php endif; ?>

                <?php if (in_array($role, ['admin', 'gestor'])): ?>
                <h4>Para Gestão</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Abra Dashboard Geral TODA MANHÃ</strong> — primeira coisa</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Verifique semáforos:</strong> algo vermelho? Investigue no dashboard específico</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Use Dashboard OTIF</strong> para identificar rotas/motoristas críticos</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Analise tendências:</strong> OTIF está caindo? Por quê?</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Exporte dados para análise</strong> em Excel quando necessário</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Tome ações:</strong> feedback, treinamento, mudança de processo</span></div>
                </div>
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                <h4>Para Administradores</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Revise auditoria SEMANALMENTE</strong> para detectar anomalias</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Mantenha motoristas com nome correto</strong> — essencial para matching</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Configure rotas com precisão</strong> — afeta roteirização e agendamentos</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span><strong>Nunca delete dados</strong> em produção — desative ou archive</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Teste mudanças</strong> antes de colocar em produção</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Comunique mudancas de sistema</strong> via avisos</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Rotacionize credenciais</strong> periodicamente</span></div>
                </div>
                <?php endif; ?>

                <h4>Geral — Todos os Usuários</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Mantenha seu perfil atualizado</strong> — facilita identificação nos logs</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span><strong>Não compartilhe login.</strong> Cada ação fica registrada com seu usuário</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Use Central de Ajuda</strong> — tem respostas para tudo aqui</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Comunique problemas ao admin</strong> — alguns têm solução rápida</span></div>
                </div>
            </div>
        </div>

        <!-- ── FAQ ──────────────────────────────── -->
        <div id="help-faq" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-question text-cyan-400"></i> Perguntas Frequentes</h3>

                <h4>Geral</h4>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Como faço login?</strong> R: Email e senha definida ao criar sua conta</span></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Esqueci minha senha.</strong> R: Use "Recuperar Senha" na tela de login</span></div>

                <?php if ($role === 'vendedor'): ?>
                <h4>Vendedor</h4>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Meu pedido não aparece em nenhum mapa.</strong> R: Ainda está em status "Agendado". Expedição pode incluir nos próximos dias</span></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Posso cancelar pedido depois de agendar?</strong> R: Se ainda "Agendado", edite. Se "Com Mapa", fale com gerência</span></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Cliente quer trocar data.</strong> R: Edite em "Meus Agendamentos" se ainda agendado. Se em mapa, avise expedição</span></div>
                <?php elseif (in_array($role, ['admin', 'expedicao'])): ?>
                <h4>Expedição</h4>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Motorista não foi identificado automaticamente.</strong> R: Ajuste manualmente na importação do mapa</span></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Até que horas registro divergência?</strong> R: Mesmo dia ou até 10h do dia seguinte. Após isso, mapa se finaliza</span></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Como ativo um motorista desativado?</strong> R: Edite o motorista e mude status para "Ativo"</span></div>
                <?php elseif (in_array($role, ['admin', 'gestor'])): ?>
                <h4>Gestor</h4>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Posso editar dados de pedidos?</strong> R: Não. Seu acesso é somente leitura. Fale com expedição se precisar mudar</span></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span><strong>P: Como gero relatório customizado?</strong> R: Exporte para Excel e crie seu próprio relatório lá</span></div>
                <?php endif; ?>
            </div>
        </div>

    </div><!-- fim conteúdo -->
</div><!-- fim flex -->

<script>
function helpTab(id, btn) {
    document.querySelectorAll('.help-section').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.help-tab-btn').forEach(b => b.classList.remove('active'));
    const sec = document.getElementById('help-' + id);
    if (sec) sec.classList.add('active');
    if (btn) btn.classList.add('active');
    history.replaceState(null, '', '?tab=' + id);
    if (window.innerWidth < 1024) {
        document.querySelector('.flex-1').scrollIntoView({ behavior: 'smooth' });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const tab = '<?= htmlspecialchars($tab_ini) ?>';
    if (tab && tab !== 'inicio') {
        const btns = document.querySelectorAll('.help-tab-btn');
        btns.forEach(b => {
            if (b.getAttribute('onclick').includes("helpTab('" + tab + "'")) {
                helpTab(tab, b);
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>