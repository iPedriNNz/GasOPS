<?php
/**
 * ajuda.php — Central de Ajuda do GasOPS
 * Conteúdo filtrado por role do usuário logado.
 * Roles: admin, gestor, expedicao, vendedor
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php'); exit;
}

$role     = $_SESSION['role'] ?? '';
$cp       = basename($_SERVER['PHP_SELF']);

// Tab ativa (permite link direto para uma seção)
$tab_ini  = $_GET['tab'] ?? 'inicio';

include 'includes/header.php';
?>

<style>
/* ── Ajuda: estilos locais ───────────────────────────── */
.help-tab-btn {
    display: flex; align-items: center; gap: 8px;
    padding: 10px 14px; border-radius: 12px;
    font-size: 13px; font-weight: 600;
    color: #64748b; cursor: pointer; transition: all .2s;
    background: none; border: none; width: 100%; text-align: left;
}
.help-tab-btn:hover { background: rgba(255,255,255,.05); color: #cbd5e1; }
.help-tab-btn.active { background: rgba(249,115,22,.15); color: #fb923c; }
.help-tab-btn .icon { width: 28px; height: 28px; border-radius: 8px; display: flex;
    align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; }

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
.help-link {
    display: inline-flex; align-items: center; gap: 6px;
    background: rgba(249,115,22,.15); border: 1px solid rgba(249,115,22,.3);
    border-radius: 8px; padding: 6px 12px; font-size: 12px; font-weight: 700;
    color: #fb923c; text-decoration: none; transition: all .15s;
    margin: 4px 4px 4px 0;
}
.help-link:hover { background: rgba(249,115,22,.25); }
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
            Guia do sistema para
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
</div>

<div class="flex gap-5 items-start flex-col lg:flex-row">

    <!-- ══ Sidebar de navegação ═══════════════════════════ -->
    <aside class="w-full lg:w-56 flex-shrink-0">
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-3 lg:sticky lg:top-20">

            <p class="text-xs text-gray-600 font-bold uppercase tracking-widest px-2 mb-2">Navegação</p>

            <button class="help-tab-btn active" onclick="helpTab('inicio', this)">
                <span class="icon bg-orange-900/40 text-orange-400"><i class="fas fa-house"></i></span>
                Visão Geral
            </button>

            <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
            <button class="help-tab-btn" onclick="helpTab('agendamentos', this)">
                <span class="icon bg-blue-900/40 text-blue-400"><i class="fas fa-boxes-stacked"></i></span>
                Agendamentos
            </button>
            <button class="help-tab-btn" onclick="helpTab('busca_adm', this)">
                <span class="icon bg-cyan-900/40 text-cyan-400"><i class="fas fa-search"></i></span>
                Busca Inteligente
            </button>
            <?php endif; ?>

            <?php if ($role === 'vendedor'): ?>
            <button class="help-tab-btn" onclick="helpTab('vendedor_ag', this)">
                <span class="icon bg-emerald-900/40 text-emerald-400"><i class="fas fa-list"></i></span>
                Meus Agendamentos
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_mapas', this)">
                <span class="icon bg-green-900/40 text-green-400"><i class="fas fa-truck"></i></span>
                Mapas de Entrega
            </button>
            <button class="help-tab-btn" onclick="helpTab('vendedor_busca', this)">
                <span class="icon bg-blue-900/40 text-blue-400"><i class="fas fa-search"></i></span>
                Buscar Pedido
            </button>
            <?php endif; ?>

            <button class="help-tab-btn" onclick="helpTab('devolucoes', this)">
                <span class="icon bg-sky-900/40 text-sky-400"><i class="fas fa-rotate-left"></i></span>
                Devoluções
            </button>

            <button class="help-tab-btn" onclick="helpTab('cortes', this)">
                <span class="icon bg-yellow-900/40 text-yellow-400"><i class="fas fa-scissors"></i></span>
                Pedidos de Corte
            </button>

            <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
            <button class="help-tab-btn" onclick="helpTab('otif', this)">
                <span class="icon bg-emerald-900/40 text-emerald-400"><i class="fas fa-chart-line"></i></span>
                OTIF
            </button>

            <button class="help-tab-btn" onclick="helpTab('roteirizacao', this)">
                <span class="icon bg-teal-900/40 text-teal-400"><i class="fas fa-route"></i></span>
                Roteirização
            </button>

            <button class="help-tab-btn" onclick="helpTab('relatorio', this)">
                <span class="icon bg-red-900/40 text-red-400"><i class="fas fa-file-pdf"></i></span>
                Relatório Expedição
            </button>
            <?php endif; ?>

            <?php if (in_array($role, ['admin','gestor'])): ?>
            <button class="help-tab-btn" onclick="helpTab('dashboard', this)">
                <span class="icon bg-purple-900/40 text-purple-400"><i class="fas fa-gauge-high"></i></span>
                Dashboard
            </button>
            <?php endif; ?>

            <?php if ($role === 'admin'): ?>
            <div class="h-px bg-gray-700 my-2"></div>
            <button class="help-tab-btn" onclick="helpTab('admin', this)">
                <span class="icon bg-gray-700 text-gray-400"><i class="fas fa-gear"></i></span>
                Administração
            </button>
            <?php endif; ?>

            <div class="h-px bg-gray-700 my-2"></div>
            <button class="help-tab-btn" onclick="helpTab('boas_praticas', this)">
                <span class="icon bg-pink-900/40 text-pink-400"><i class="fas fa-star"></i></span>
                Boas Práticas
            </button>
        </div>
    </aside>

    <!-- ══ Conteúdo ════════════════════════════════════════ -->
    <div class="flex-1 min-w-0">

        <!-- ── INÍCIO / VISÃO GERAL ──────────────────────── -->
        <div id="help-inicio" class="help-section active">
            <div class="help-card">
                <h3><i class="fas fa-rocket text-orange-400"></i> Bem-vindo ao GasOPS</h3>
                <p class="text-sm text-gray-400 leading-relaxed">
                    O GasOPS é o sistema de gestão de expedição e logística da Gasômetro Madeiras.
                    Aqui você gerencia agendamentos, devoluções, cortes e acompanha os indicadores de entrega em tempo real.
                </p>
                <h4>Seu acesso</h4>
                <?php if ($role === 'admin'): ?>
                <div class="help-ok"><i class="fas fa-shield-halved mt-0.5 flex-shrink-0"></i>
                    <div><strong>Administrador</strong> — acesso total. Você pode criar, editar e excluir qualquer registro, gerenciar usuários, rotas, motivos e configurações do sistema.</div>
                </div>
                <?php elseif ($role === 'gestor'): ?>
                <div class="help-tip"><i class="fas fa-eye mt-0.5 flex-shrink-0"></i>
                    <div><strong>Gestor — somente leitura.</strong> Você visualiza todos os dados mas não pode criar ou alterar registros. Use os dashboards e relatórios para acompanhar os indicadores.</div>
                </div>
                <?php elseif ($role === 'expedicao'): ?>
                <div class="help-ok"><i class="fas fa-truck mt-0.5 flex-shrink-0"></i>
                    <div><strong>Expedição</strong> — você gerencia os agendamentos, cadastra e finaliza mapas OTIF, registra divergências e acompanha o fluxo diário de entregas.</div>
                </div>
                <?php else: ?>
                <div class="help-ok"><i class="fas fa-user mt-0.5 flex-shrink-0"></i>
                    <div><strong>Vendedor</strong> — você cadastra e acompanha seus próprios pedidos. Pode registrar devoluções e pedidos de corte para seus clientes.</div>
                </div>
                <?php endif; ?>

                <h4>Módulos disponíveis para você</h4>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 mt-1">
                    <?php
                    $modulos = [];
                    if ($role === 'vendedor') {
                        $modulos = [
                            ['/meus_agendamentos.php','fa-list','text-orange-400','Meus Pedidos'],
                            ['/meus_mapas.php','fa-truck','text-green-400','Mapas de Entrega'],
                            ['/devolucoes.php','fa-rotate-left','text-sky-400','Devoluções'],
                            ['/pedidos_corte.php','fa-scissors','text-yellow-400','Cortes'],
                        ];
                    } else {
                        $modulos = [
                            ['/todos_pedidos.php','fa-boxes-stacked','text-orange-400','Agendamentos'],
                            ['/devolucoes.php','fa-rotate-left','text-sky-400','Devoluções'],
                            ['/pedidos_corte.php','fa-scissors','text-yellow-400','Cortes'],
                        ];
                        if (in_array($role, ['admin','expedicao','gestor'])) {
                            $modulos[] = ['/otif.php','fa-chart-line','text-emerald-400','OTIF'];
                            $modulos[] = ['/roteirizacao.php','fa-route','text-teal-400','Roteirização'];
                            $modulos[] = ['/relatorio_expedicao_diario.php','fa-file-pdf','text-red-400','Expedição'];
                        }
                        if (in_array($role, ['admin','gestor'])) {
                            $modulos[] = ['/dashboard_geral.php','fa-gauge-high','text-purple-400','Dashboard'];
                        }
                        if ($role === 'admin') {
                            $modulos[] = ['/admin/','fa-gear','text-gray-400','Admin'];
                        }
                    }
                    foreach ($modulos as [$url,$ico,$cor,$lbl]):
                    ?>
                    <a href="<?= $url ?>" class="flex items-center gap-2 bg-gray-900/60 rounded-xl px-3 py-2.5 hover:bg-gray-900 transition text-sm text-gray-300 hover:text-white">
                        <i class="fas <?= $ico ?> <?= $cor ?> text-sm w-4"></i>
                        <?= $lbl ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="help-card">
                <h3><i class="fas fa-keyboard text-blue-400"></i> Atalhos e Dicas Rápidas</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm text-gray-300">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-search text-gray-600 mt-0.5 w-4 flex-shrink-0"></i>
                        <span>Use a <strong class="text-white">busca global</strong> (ícone 🔍 no topo) para encontrar pedidos por número ou nome de cliente.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-bell text-gray-600 mt-0.5 w-4 flex-shrink-0"></i>
                        <span>O <strong class="text-white">sino</strong> no topo mostra notificações não lidas sobre pedidos que te envolvem.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-rotate text-gray-600 mt-0.5 w-4 flex-shrink-0"></i>
                        <span>Páginas como Dashboard e OTIF <strong class="text-white">atualizam automaticamente</strong> em intervalos configuráveis.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <i class="fas fa-mobile text-gray-600 mt-0.5 w-4 flex-shrink-0"></i>
                        <span>O sistema funciona no celular. Adicione à tela inicial para acesso rápido.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── AGENDAMENTOS (expedicao, admin, gestor) ────── -->
        <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
        <div id="help-agendamentos" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-boxes-stacked text-orange-400"></i> Agendamentos
                    <a href="/todos_pedidos.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Central de todos os pedidos cadastrados. Aqui você acompanha o status de cada entrega, agenda pela expedição e registra movimentações.
                </p>

                <h4>Status do pedido — fluxo</h4>
                <div class="flex flex-wrap gap-2 my-2 text-xs font-bold">
                    <span class="px-2 py-1 rounded-full bg-yellow-900/50 text-yellow-300 border border-yellow-700">Ag. Vendedor</span>
                    <i class="fas fa-arrow-right text-gray-600 self-center"></i>
                    <span class="px-2 py-1 rounded-full bg-blue-900/50 text-blue-300 border border-blue-700">Ag. Expedição</span>
                    <i class="fas fa-arrow-right text-gray-600 self-center"></i>
                    <span class="px-2 py-1 rounded-full bg-purple-900/50 text-purple-300 border border-purple-700">Em Rota</span>
                    <i class="fas fa-arrow-right text-gray-600 self-center"></i>
                    <span class="px-2 py-1 rounded-full bg-green-900/50 text-green-300 border border-green-700">Entregue</span>
                </div>

                <h4>Como agendar pela expedição</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Acesse <strong>Agendamentos</strong> e filtre por status <em>Ag. Vendedor</em> para ver pedidos aguardando sua confirmação.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Clique no card do pedido para abrir os detalhes. Confira data, rota e observações do vendedor.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Clique em <strong class="text-white">Agendar pela Expedição</strong>. O status muda para <em>Ag. Expedição</em>.</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">No dia da saída, mude para <strong>Em Rota</strong>. O sistema registra a data de saída automaticamente.</div></div>
                <div class="help-step"><span class="step-num">5</span><div class="text-sm text-gray-300">Ao confirmar entrega, marque como <strong>Entregue</strong>.</div></div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Use o filtro <strong>Cargas do Dia</strong> para ver apenas o que sai hoje, agrupado por rota.</span>
                </div>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Pedidos com <strong>data de fechamento no passado</strong> e status em aberto ficam marcados como atrasados em vermelho.</span>
                </div>
            </div>

            <div class="help-card">
                <h3><i class="fas fa-filter text-blue-400"></i> Filtros e Busca</h3>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">O campo de busca aceita <strong>número do pedido</strong> ou <strong>nome do cliente</strong> — não precisa digitar completo.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Use o filtro de <strong>rota</strong> para ver só os pedidos de uma linha de entrega.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">O filtro de <strong>data de fechamento</strong> mostra pedidos com entrega prevista no período.</div></div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Digitar apenas o número do mapa na busca ignora o filtro de datas e encontra o pedido em qualquer período.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── AGENDAMENTOS (vendedor) ───────────────────── -->
        <?php if ($role === 'vendedor'): ?>
        <div id="help-vendedor_ag" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-list text-orange-400"></i> Meus Agendamentos
                    <a href="/meus_agendamentos.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Aqui ficam todos os pedidos que você cadastrou. Você pode acompanhar o status, adicionar observações e ver quando a expedição agendou a entrega.
                </p>

                <h4>Como cadastrar um novo pedido</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Clique em <strong class="text-white">+ Novo Pedido</strong> no topo da tela.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Preencha o <strong>número do pedido</strong> (sem pontos), nome do cliente, rota e data de fechamento desejada.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Adicione observações relevantes para a expedição (ex: "pagar na entrega", "ligar antes").</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Salve. O pedido entra com status <em>Ag. Vendedor</em> e a expedição será notificada.</div></div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Você pode <strong>editar observações</strong> enquanto o pedido ainda estiver em <em>Ag. Vendedor</em> ou <em>Ag. Expedição</em>.</span>
                </div>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Após o pedido entrar em <strong>Em Rota</strong>, não é mais possível editá-lo. Se houver problema, registre uma devolução.</span>
                </div>
            </div>

            <div class="help-card">
                <h3><i class="fas fa-circle-info text-blue-400"></i> O que cada status significa</h3>
                <div class="space-y-2 text-sm">
                    <div class="flex items-center gap-3 py-2 border-b border-gray-700/50">
                        <span class="px-2 py-0.5 rounded-full bg-yellow-900/50 text-yellow-300 text-xs font-bold border border-yellow-700 flex-shrink-0">Ag. Vendedor</span>
                        <span class="text-gray-400">Pedido cadastrado por você, aguardando confirmação da expedição.</span>
                    </div>
                    <div class="flex items-center gap-3 py-2 border-b border-gray-700/50">
                        <span class="px-2 py-0.5 rounded-full bg-blue-900/50 text-blue-300 text-xs font-bold border border-blue-700 flex-shrink-0">Ag. Expedição</span>
                        <span class="text-gray-400">Expedição confirmou e agendou a entrega.</span>
                    </div>
                    <div class="flex items-center gap-3 py-2 border-b border-gray-700/50">
                        <span class="px-2 py-0.5 rounded-full bg-purple-900/50 text-purple-300 text-xs font-bold border border-purple-700 flex-shrink-0">Em Rota</span>
                        <span class="text-gray-400">Pedido saiu para entrega hoje.</span>
                    </div>
                    <div class="flex items-center gap-3 py-2">
                        <span class="px-2 py-0.5 rounded-full bg-green-900/50 text-green-300 text-xs font-bold border border-green-700 flex-shrink-0">Entregue</span>
                        <span class="text-gray-400">Entrega confirmada.</span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── DEVOLUÇÕES ─────────────────────────────────── -->
        <div id="help-devolucoes" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-rotate-left text-sky-400"></i> Devoluções
                    <a href="/devolucoes.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Registro de mercadorias devolvidas por clientes, sejam totais ou parciais.
                    <?php if ($role === 'vendedor'): ?>
                    Você pode registrar devoluções dos seus pedidos. A expedição aprova e finaliza o processo.
                    <?php else: ?>
                    Você visualiza, aprova e finaliza devoluções de todos os vendedores.
                    <?php endif; ?>
                </p>

                <h4>Como registrar uma devolução</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Acesse <strong>Devoluções</strong> e clique em <strong class="text-white">+ Nova Devolução</strong>.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Informe o número do pedido, tipo (total ou parcial), motivo e valor da mercadoria.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Adicione observações detalhando o motivo da devolução (avaria, produto errado etc.).</div></div>
                <?php if (in_array($role, ['admin','expedicao'])): ?>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Após registrada, vá nos detalhes e clique em <strong>Aprovar</strong> ou <strong>Rejeitar</strong>.</div></div>
                <div class="help-step"><span class="step-num">5</span><div class="text-sm text-gray-300">Quando a mercadoria retornar ao estoque, marque como <strong>Devolvido</strong>.</div></div>
                <?php endif; ?>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Sempre informe o <strong>valor correto</strong> da mercadoria. Ele é usado nos relatórios financeiros e indicadores do dashboard.</span>
                </div>
                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Use a <strong>Folha de Devolução</strong> nos detalhes para imprimir o comprovante com assinatura do motorista/cliente.</span>
                </div>
            </div>
        </div>

        <!-- ── PEDIDOS DE CORTE ───────────────────────────── -->
        <div id="help-cortes" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-scissors text-yellow-400"></i> Pedidos de Corte
                    <a href="/pedidos_corte.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Pedidos que precisam de corte especial na fábrica (PF) ou na própria loja (PJ) antes de serem entregues ao cliente.
                </p>

                <h4>Tipos de corte</h4>
                <div class="flex gap-3 mb-3">
                    <div class="flex-1 bg-purple-900/30 border border-purple-700/50 rounded-xl p-3 text-sm">
                        <p class="font-bold text-purple-300 mb-1"><span class="text-xs">PF</span> — Fábrica</p>
                        <p class="text-gray-400 text-xs">Material vai para a fábrica e volta cortado. Fluxo: envio → retorno → agendamento → entrega.</p>
                    </div>
                    <div class="flex-1 bg-blue-900/30 border border-blue-700/50 rounded-xl p-3 text-sm">
                        <p class="font-bold text-blue-300 mb-1"><span class="text-xs">PJ</span> — Loja</p>
                        <p class="text-gray-400 text-xs">Corte feito na própria loja. Chega, é cortado e agendado para entrega.</p>
                    </div>
                </div>

                <h4>Fluxo PF (Fábrica)</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Cadastre o corte com dados do pedido e cliente.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Quando enviar para a fábrica, registre a <strong>data de envio</strong>.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Ao retornar da fábrica, registre a <strong>data de retorno</strong>. Status muda para "Chegou".</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Agende a entrega normalmente e carregue no caminhão.</div></div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Cortes que chegaram há mais de <strong>2 dias</strong> sem agendamento aparecem como alerta no Dashboard e ticker de avisos.</span>
                </div>
            </div>
        </div>

        <!-- ── OTIF (expedicao, admin, gestor) ───────────── -->
        <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
        <div id="help-otif" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-chart-line text-emerald-400"></i> OTIF — Mapas de Entrega
                    <a href="/otif.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                    <a href="/dashboard_otif.php" class="help-link"><i class="fas fa-chart-bar"></i> Dashboard</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    OTIF (On Time In Full) mede a taxa de entregas sem divergências. Cada mapa representa um caminhão saindo com vários pedidos.
                    A meta padrão é <strong class="text-emerald-400">≥ 95%</strong>.
                </p>

                <h4>Como importar um mapa via CSV (recomendado)</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">No NL Gestão, exporte o mapa de entrega como <strong>CSV</strong> (arquivo <code class="shortcut">pe_rel_mapa</code>).</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">No OTIF, clique em <strong class="text-white">Importar Mapa</strong> e arraste ou selecione o arquivo CSV.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">O sistema preenche automaticamente: número do mapa, rota, motorista, peso, valor e todos os pedidos com clientes e valores.</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Confira o motorista (match automático por nome) e a rota (match pelo código, ex: 2001).</div></div>
                <div class="help-step"><span class="step-num">5</span><div class="text-sm text-gray-300">Ajuste a data de entrega se necessário e clique em <strong>Cadastrar Mapa</strong>.</div></div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>PDF também é aceito, mas não traz valores individuais por pedido. Prefira sempre o CSV para ter dados completos.</span>
                </div>

                <h4>Como registrar divergências</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">No card do mapa, clique em <strong class="text-white">Divergências</strong>.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Na aba <em>Divergências</em> do modal, marque os pedidos que tiveram problema com o checkbox.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Selecione o <strong>motivo</strong> (recusa, ausente, endereço errado etc.) e adicione observação se necessário.</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Clique em <strong>Salvar Divergências</strong>. O % OTIF do mapa é recalculado automaticamente.</div></div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>Registre divergências <strong>no mesmo dia</strong> ou até D+1 para o Dashboard D-1 ficar preciso.</span>
                </div>

                <h4>Finalização automática</h4>
                <div class="help-ok"><i class="fas fa-robot mt-0.5 flex-shrink-0"></i>
                    <span>Mapas criados são <strong>finalizados automaticamente</strong> no dia seguinte (D+1) ao da entrega. Finais de semana são considerados — mapas de sexta fecham na segunda.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── ROTEIRIZAÇÃO (expedicao, admin, gestor) ────── -->
        <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
        <div id="help-roteirizacao" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-route text-teal-400"></i> Roteirização Inteligente
                    <a href="/roteirizacao.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Sistema inteligente que otimiza a sequência de entrega de pedidos em cada rota, aprendendo padrões de frequência de clientes ao longo do tempo.
                    A roteirização usa um algoritmo tournament-style para determinar a melhor ordem de visitas.
                </p>

                <h4>Como funciona</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Cada vez que um mapa OTIF é importado e finalizado, o sistema registra a sequência de clientes.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">O algoritmo calcula precedências: <strong>quantas vezes cliente A apareceu imediatamente antes/depois de cliente B</strong>.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Ao planejar uma nova rota, o sistema sugere sequências que maximizam a frequência de pares conhecidos.</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Quanto mais mapas são importados, melhor fica o aprendizado de sequências eficientes.</div></div>

                <h4>Visualizar rotas otimizadas</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Abra <strong>Roteirização</strong> e selecione uma <strong>rota</strong> e <strong>data</strong>.</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">O sistema mostra a sequência sugerida com base no aprendizado histórico de entradas anteriores.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Você pode ajustar manualmente se necessário (rua com manutenção, cliente com horário específico, etc).</div></div>
                <div class="help-step"><span class="step-num">4</span><div class="text-sm text-gray-300">Use a sequência sugerida ao planejar o carregamento e saída do caminhão.</div></div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>A roteirização é <strong>independente do OTIF</strong> — não afeta a métrica de entrega, apenas sugere a melhor sequência.</span>
                </div>

                <h4>Métricas de Precedência</h4>
                <div class="space-y-2 text-sm">
                    <div class="flex items-start gap-2 py-2 border-b border-gray-700/50">
                        <i class="fas fa-arrow-right text-emerald-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">Aparições Diretas</strong> — quantas vezes cliente B apareceu logo após cliente A</div>
                    </div>
                    <div class="flex items-start gap-2 py-2 border-b border-gray-700/50">
                        <i class="fas fa-arrow-left text-sky-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">Aparições Anteriores</strong> — quantas vezes cliente B apareceu logo antes de cliente A</div>
                    </div>
                    <div class="flex items-start gap-2 py-2">
                        <i class="fas fa-chart-pie text-purple-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">Taxa de Precedência</strong> — percentual de vezes que um par apareceu consecutivamente vs o total de oportunidades</div>
                    </div>
                </div>

                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
                    <span>Roteirização com <strong>menos de 10 históricos</strong> pode não ter dados suficientes — a sugestão melhora conforme mais mapas são processados.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── RELATÓRIO EXPEDIÇÃO ────────────────────────── -->
        <?php if (in_array($role, ['admin','expedicao','gestor'])): ?>
        <div id="help-relatorio" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-file-pdf text-red-400"></i> Relatório de Expedição
                    <a href="/relatorio_expedicao_diario.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Relatório operacional diário consolidando cortes, movimentações de pedidos, mapas OTIF, meta de toneladas semanais e devoluções.
                </p>

                <h4>Seções do relatório</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-3">
                    <?php foreach ([
                        ['fa-scissors','text-yellow-400','Cortes','Enviados à fábrica, recebidos e carregados do dia.'],
                        ['fa-boxes-stacked','text-blue-400','Agendamentos','Histórico de mudanças de status e pedidos em rota.'],
                        ['fa-map','text-emerald-400','Mapas OTIF','Resumo dos mapas + meta de toneladas semanais.'],
                        ['fa-rotate-left','text-sky-400','Devoluções','Todas as devoluções registradas no dia.'],
                    ] as [$ico,$cor,$titulo,$desc]): ?>
                    <div class="bg-gray-900/60 rounded-xl p-3 text-sm">
                        <p class="font-bold text-gray-200 flex items-center gap-1.5 mb-1"><i class="fas <?= $ico ?> <?= $cor ?> text-xs"></i><?= $titulo ?></p>
                        <p class="text-gray-500 text-xs"><?= $desc ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h4>Como exportar para PDF</h4>
                <div class="help-step"><span class="step-num">1</span><div class="text-sm text-gray-300">Selecione a data desejada no filtro (padrão = hoje).</div></div>
                <div class="help-step"><span class="step-num">2</span><div class="text-sm text-gray-300">Clique em <strong class="text-white">📄 Todos</strong> para exportar o relatório completo, ou escolha uma seção específica.</div></div>
                <div class="help-step"><span class="step-num">3</span><div class="text-sm text-gray-300">Na nova aba, clique em <strong>🖨️ Imprimir / Salvar PDF</strong> e escolha "Salvar como PDF" na impressora.</div></div>

                <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i>
                    <span>A meta de toneladas semanais é recalculada dinamicamente: os dias restantes absorvem o deficit ou superávit dos dias anteriores.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── DASHBOARD (admin, gestor) ─────────────────── -->
        <?php if (in_array($role, ['admin','gestor'])): ?>
        <div id="help-dashboard" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-gauge-high text-purple-400"></i> Dashboard Geral
                    <a href="/dashboard_geral.php" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Visão consolidada dos principais indicadores da operação: OTIF, devoluções, status de pedidos e alertas em tempo real.
                </p>

                <h4>Gráficos disponíveis</h4>
                <div class="space-y-2 text-sm">
                    <div class="flex items-start gap-2 py-2 border-b border-gray-700/50">
                        <i class="fas fa-chart-bar text-emerald-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">OTIF Diário (período)</strong> — barras de entregas × linha de divergências no período filtrado.</div>
                    </div>
                    <div class="flex items-start gap-2 py-2 border-b border-gray-700/50">
                        <i class="fas fa-chart-column text-blue-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">Entregas por Mapa D-1</strong> — sempre mostra o dia anterior. Cada barra é um mapa com linha de divergências. Inclui rota e motorista.</div>
                    </div>
                    <div class="flex items-start gap-2 py-2 border-b border-gray-700/50">
                        <i class="fas fa-rotate-left text-sky-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">Devoluções</strong> — evolução diária do valor devolvido com linha de meta máxima.</div>
                    </div>
                    <div class="flex items-start gap-2 py-2">
                        <i class="fas fa-circle-nodes text-purple-400 mt-0.5 w-4 flex-shrink-0"></i>
                        <div><strong class="text-gray-200">Status de Pedidos</strong> — donut com distribuição atual por status. Clicável para navegar.</div>
                    </div>
                </div>

                <h4>Modo TV</h4>
                <div class="help-tip"><i class="fas fa-tv mt-0.5 flex-shrink-0"></i>
                    <span>Clique em <strong>TV</strong> no canto superior direito para modo fullscreen sem navegação. Pressione <code class="shortcut">ESC</code> para sair. Ideal para monitores na expedição.</span>
                </div>
                <div class="help-tip"><i class="fas fa-rotate mt-0.5 flex-shrink-0"></i>
                    <span>O dashboard atualiza automaticamente. O intervalo é configurável em <strong>Admin → Configurações → dashboard_refresh_segundos</strong>.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── ADMIN ──────────────────────────────────────── -->
        <?php if ($role === 'admin'): ?>
        <div id="help-admin" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-gear text-gray-400"></i> Administração
                    <a href="/admin/" class="help-link ml-2"><i class="fas fa-arrow-right"></i> Abrir</a>
                </h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Área restrita ao administrador. Configure o sistema, gerencie usuários e acompanhe todas as ações via auditoria.
                </p>

                <h4>Usuários e Permissões</h4>
                <div class="overflow-x-auto">
                <table class="w-full text-xs mt-1 mb-3">
                    <thead><tr class="text-gray-500 border-b border-gray-700">
                        <th class="py-2 text-left">Role</th>
                        <th class="py-2 text-left">Pode fazer</th>
                        <th class="py-2 text-left">Não pode</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-700/50">
                    <?php foreach ([
                        ['admin','Tudo','—'],
                        ['gestor','Visualizar tudo, dashboards, relatórios','Criar/editar/excluir registros'],
                        ['expedicao','Agendar, finalizar mapas, divergências, devoluções','Dashboard geral'],
                        ['vendedor','Cadastrar pedidos, devoluções e cortes próprios','Ver pedidos de outros vendedores'],
                    ] as [$r,$pode,$naopode]):
                        $badge_cls = $r==='admin'?'bg-purple-900/50 text-purple-300':($r==='gestor'?'bg-amber-900/50 text-amber-300':($r==='expedicao'?'bg-blue-900/50 text-blue-300':'bg-emerald-900/50 text-emerald-300'));
                    ?>
                    <tr>
                        <td class="py-2"><span class="px-2 py-0.5 rounded-full text-xs font-bold <?= $badge_cls ?>"><?= $r ?></span></td>
                        <td class="py-2 text-gray-300"><?= $pode ?></td>
                        <td class="py-2 text-gray-600"><?= $naopode ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <h4>Configurações importantes</h4>
                <div class="space-y-2 text-sm">
                    <?php foreach ([
                        ['otif_meta_pct','Meta OTIF (%)','Porcentagem mínima para considerar OTIF verde. Padrão: 95%'],
                        ['otif_alerta_pct','Alerta OTIF (%)','Limite para amarelo. Padrão: 85%'],
                        ['dashboard_refresh_segundos','Refresh do dashboard','Segundos entre atualizações automáticas. Mínimo: 30s'],
                    ] as [$chave,$nome,$desc]): ?>
                    <div class="flex items-start gap-2 bg-gray-900/60 rounded-xl p-2.5">
                        <code class="shortcut flex-shrink-0"><?= $chave ?></code>
                        <div><strong class="text-gray-200"><?= $nome ?></strong> — <span class="text-gray-500"><?= $desc ?></span></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h4>Auditoria</h4>
                <div class="help-ok"><i class="fas fa-shield-halved mt-0.5 flex-shrink-0"></i>
                    <span>Toda ação relevante (criar, editar, excluir, finalizar) é registrada com usuário, IP e timestamp. Acesse em <a href="/admin/auditoria.php" class="text-orange-400 hover:underline">Admin → Auditoria</a>.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── BUSCA INTELIGENTE (Admin/Expedição) ──────────── -->
        <div id="help-busca_adm" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-search text-cyan-400"></i> Busca Inteligente</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    A busca permite encontrar pedidos e mapas <strong>relacionados</strong>. Quando você busca um número de pedido, o sistema mostra não apenas o agendamento, mas também <strong>quais mapas de entrega contêm esse pedido</strong>.
                </p>
                <h4>Como funciona</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Agendamentos</strong> aparecem em <strong>azul</strong> — mostra vendedor, rota, data, status</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Mapas relacionados</strong> aparecem em <strong>verde</strong>, indentados — motorista, placa, rota, data</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Clique no <strong>mapa</strong> para ver detalhes completos e divergências</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Seção separada de Mapas</strong> em verde — busque por número do mapa, motorista ou rota</span></div>
            </div>
        </div>

        <!-- ── MAPAS DE ENTREGA (Vendedores) ──────────---- -->
        <div id="help-vendedor_mapas" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-truck text-green-400"></i> Mapas de Entrega</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    A página <strong>"Mapas de Entrega"</strong> mostra todos os mapas em circulação, filtrados por data. Acompanhe em tempo real onde seus pedidos agendados foram colocados.
                </p>
                <h4>Como usar</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Abra <strong>"Mapas de Entrega"</strong> no menu lateral</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Selecione <strong>data de entrega</strong> no filtro</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Veja <strong>número do mapa, motorista, placa, rota</strong> para aquela data</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Clique em qualquer mapa para ver <strong>detalhes + seus pedidos</strong> nele</span></div>
            </div>
        </div>

        <!-- ── BUSCA DE PEDIDO (Vendedores) ──────────---- -->
        <div id="help-vendedor_busca" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-search text-blue-400"></i> Buscar Meu Pedido</h3>
                <p class="text-sm text-gray-400 leading-relaxed mb-3">
                    Encontre seus pedidos agendados e descubra <strong>em qual mapa de entrega ele foi incluído</strong>, junto com motorista e data.
                </p>
                <h4>Passo a passo</h4>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Digite seu número de pedido na <strong>barra de busca</strong> do header</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Resultado mostra seu <strong>agendamento (azul)</strong> e <strong>mapa (verde)</strong> se incluído</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Clique no <strong>mapa</strong> para ver localização na rota</span></div>
                <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Ou clique no <strong>pedido</strong> para editar se ainda estiver agendado</span></div>
                <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span>Use apenas <strong>números</strong> (ex: <code class="shortcut">439660</code>, não <code class="shortcut">439.660</code>)</span></div>
            </div>
        </div>

        <!-- ── BOAS PRÁTICAS ──────────────────────────────── -->
        <div id="help-boas_praticas" class="help-section">
            <div class="help-card">
                <h3><i class="fas fa-star text-yellow-400"></i> Boas Práticas</h3>

                <?php if ($role === 'vendedor'): ?>
                <h4>Para Vendedores</h4>
                <div class="space-y-2">
                    <div class="help-warn" style="background: rgba(239,68,68,.12); border-color: rgba(239,68,68,.3);"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span><strong>⏳ Em Testes:</strong> Devoluções e Pedidos de Corte ainda estão sendo desenvolvidos. <strong>Não use esses módulos por enquanto</strong>. Use apenas Meus Agendamentos, Mapas de Entrega e Busca.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Cadastre o pedido no mesmo dia</strong> que receber a confirmação do cliente.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Informe observações específicas</strong>: forma de pagamento, horário de atendimento, restrições de acesso.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Confira a rota</strong> ao cadastrar — pedido na rota errada pode atrasar a entrega.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Edite data e observações</strong> quando o pedido ainda estiver agendado — útil para ajustes de última hora.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Busque seus pedidos</strong> por número para descobrir em qual mapa de entrega estão — veja motorista, rota e data.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Acompanhe Mapas de Entrega</strong> diariamente para saber quando/como seus pedidos saem.</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span>Não use pontos no número do pedido. Use <code class="shortcut">436261</code>, não <code class="shortcut">436.261</code>.</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span><strong>Fase de Testes:</strong> Se algo não funcionar, envie print + descrição no WhatsApp. Sua ajuda é fundamental!</span></div>
                </div>
                <?php endif; ?>

                <?php if (in_array($role, ['admin','expedicao'])): ?>
                <h4>Para Expedição</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Importe os mapas via CSV</strong> — mais rápido e traz cliente + valor por pedido automaticamente.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Registre divergências no mesmo dia</strong> ou no dia seguinte, antes das 10h.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Confira o motorista</strong> no preview de importação — o match é automático mas pode falhar se o nome estiver diferente.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span><strong>Use a Roteirização</strong> para planejar a sequência de paradas — ela aprende padrões eficientes ao longo do tempo.</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span>Mapas sem divergências finalizados automaticamente às D+1 — se houver divergência, registre antes da finalização automática.</span></div>
                    <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span>Use o <strong>Relatório de Expedição</strong> no início do dia para ver o que saiu ontem e o que sai hoje.</span></div>
                </div>
                <?php endif; ?>

                <?php if (in_array($role, ['admin','gestor'])): ?>
                <h4>Para Gestão</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Acompanhe o <strong>Dashboard Geral</strong> diariamente — o gráfico D-1 mostra o desempenho do dia anterior.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Use o <strong>Dashboard OTIF</strong> para identificar rotas e motoristas com OTIF abaixo da meta.</span></div>
                    <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span>O ticker de alertas no dashboard mostra em tempo real OTIF abaixo da meta, devoluções acima do limite e cortes parados.</span></div>
                </div>
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                <h4>Para Administradores</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Revise a auditoria periodicamente para detectar ações incorretas.</span></div>
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Mantenha os <strong>motoristas cadastrados</strong> com o nome exatamente como aparece no NL Gestão para o match automático funcionar.</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span>Nunca exclua rotas ou motivos usados em registros ativos — use a opção de <strong>desativar</strong> ao invés de excluir.</span></div>
                    <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span>Configure as metas OTIF e de devoluções em <strong>Admin → Configurações</strong> para os semáforos do dashboard ficarem precisos.</span></div>
                </div>
                <?php endif; ?>

                <h4>Geral — Todos os usuários</h4>
                <div class="space-y-2">
                    <div class="help-ok"><i class="fas fa-check mt-0.5 flex-shrink-0"></i><span>Mantenha seu <strong>perfil atualizado</strong> — apelido e contato facilitam identificação nos logs.</span></div>
                    <div class="help-warn"><i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i><span>Não compartilhe seu login. Cada ação fica registrada com seu usuário.</span></div>
                    <div class="help-tip"><i class="fas fa-lightbulb mt-0.5 flex-shrink-0"></i><span>Em caso de dúvida ou erro inesperado, anote o que estava fazendo e comunique ao administrador.</span></div>
                </div>
            </div>
        </div>

    </div><!-- fim conteúdo -->
</div><!-- fim flex -->

<script>
function helpTab(id, btn) {
    // Desativa todos
    document.querySelectorAll('.help-section').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.help-tab-btn').forEach(b => b.classList.remove('active'));
    // Ativa o selecionado
    const sec = document.getElementById('help-' + id);
    if (sec) sec.classList.add('active');
    if (btn) btn.classList.add('active');
    // Atualiza URL sem recarregar
    history.replaceState(null, '', '?tab=' + id);
}

// Abre a tab inicial definida via URL
document.addEventListener('DOMContentLoaded', () => {
    const tab = '<?= htmlspecialchars($tab_ini) ?>';
    const sec = document.getElementById('help-' + tab);
    if (sec && tab !== 'inicio') {
        // Encontra o botão correspondente
        const btns = document.querySelectorAll('.help-tab-btn');
        btns.forEach(b => {
            if (b.getAttribute('onclick') && b.getAttribute('onclick').includes("'" + tab + "'")) {
                helpTab(tab, b);
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
