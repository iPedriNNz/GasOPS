<?php
/**
 * otif.php — Gestão de Mapas OTIF
 * Roles: admin, expedicao, gestor (somente leitura)
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin','expedicao','gestor'])) {
    header('Location: index.php'); exit;
}
$role     = $_SESSION['role'];
$is_admin = $role === 'admin';
$is_edit  = in_array($role, ['admin','expedicao']);
$uid      = $_SESSION['user_id'];

// ── Helper: data de finalização considerando fim de semana ────
function calcFinalizacao(string $data_entrega): string {
    $dow = (int)date('N', strtotime($data_entrega));
    if ($dow === 5) return date('Y-m-d', strtotime($data_entrega . ' +3 days'));
    if ($dow === 6) return date('Y-m-d', strtotime($data_entrega . ' +2 days'));
    return date('Y-m-d', strtotime($data_entrega . ' +1 day'));
}

// ── Automação: finalizar mapas vencidos ───────────────────────
try {
    $mapas_vencer = $pdo->query("SELECT id, data_entrega FROM otif_mapas WHERE status='em_aberto' AND data_entrega IS NOT NULL")->fetchAll();
    foreach ($mapas_vencer as $mv) {
        if (date('Y-m-d') >= calcFinalizacao($mv['data_entrega'])) {
            $pdo->prepare("UPDATE otif_mapas SET status='finalizado', finalizado_em=NOW() WHERE id=? AND status='em_aberto'")->execute([$mv['id']]);
        }
    }
} catch (Throwable $e) {}

// ── Excluir mapa ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['excluir_mapa']) && $is_admin) {
    $mid = (int)($_POST['mapa_id'] ?? 0);
    if ($mid) {
        $pdo->prepare("DELETE FROM otif_mapa_pedidos      WHERE mapa_id=?")->execute([$mid]);
        $pdo->prepare("DELETE FROM otif_mapa_divergencias WHERE mapa_id=?")->execute([$mid]);
        $pdo->prepare("DELETE FROM otif_mapas             WHERE id=?")->execute([$mid]);
        audit($pdo,'otif_excluir','otif_mapas',$mid,'Mapa excluído');
        $_SESSION['toast'] = ['msg'=>'Mapa excluído.','type'=>'info'];
    }
    header('Location: otif.php'); exit;
}

// ── Finalizar mapa manualmente ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalizar_mapa']) && $is_edit) {
    $mid = (int)($_POST['mapa_id'] ?? 0);
    if ($mid) {
        $pdo->prepare("UPDATE otif_mapas SET status='finalizado', finalizado_em=NOW() WHERE id=?")->execute([$mid]);
        audit($pdo,'otif_finalizar','otif_mapas',$mid,'Finalizado manualmente');
        $_SESSION['toast'] = ['msg'=>'Mapa finalizado.','type'=>'success'];
    }
    header('Location: otif.php'); exit;
}

// ── Salvar/Editar mapa ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_mapa']) && $is_edit) {
    $id_edit      = (int)($_POST['id_edit']      ?? 0);
    $numero       = trim($_POST['numero_mapa']   ?? '');
    $rota_id      = (int)($_POST['rota_id']      ?? 0) ?: null;
    $motorista_id = (int)($_POST['motorista_id'] ?? 0) ?: null;
    $data_e       = $_POST['data_entrega']       ?? date('Y-m-d');
    $peso         = (float)str_replace(',','.',($_POST['peso_total_kg'] ?? 0));
    $valor        = (float)str_replace(',','.',($_POST['valor_total']   ?? 0));
    $frete        = (float)str_replace(',','.',($_POST['valor_frete']   ?? 0));
    $obs          = trim($_POST['observacoes']   ?? '');

    // Pedidos: qualquer separador, remove pontos de formatação
    $pedidos_raw = trim($_POST['pedidos_lista'] ?? '');
    $pedidos_arr = array_unique(array_filter(array_map(
        fn($p) => cleanPedido($p),
        preg_split('/[\s,;:\n\r]+/', $pedidos_raw)
    )));

    if ($numero && $data_e) {
        if ($id_edit > 0) {
            $pdo->prepare("UPDATE otif_mapas SET numero_mapa=?,rota_id=?,motorista_id=?,data_entrega=?,
                peso_total_kg=?,valor_total=?,valor_frete=?,observacoes=? WHERE id=?")
                ->execute([$numero,$rota_id,$motorista_id,$data_e,$peso?:null,$valor?:null,$frete?:null,$obs,$id_edit]);
            $pdo->prepare("DELETE FROM otif_mapa_pedidos WHERE mapa_id=?")->execute([$id_edit]);
            $mapa_id = $id_edit;
            audit($pdo,'otif_editar','otif_mapas',$id_edit,"Mapa #{$numero} editado");
            $_SESSION['toast'] = ['msg'=>"Mapa #{$numero} atualizado!",'type'=>'success'];
        } else {
            $pdo->prepare("INSERT INTO otif_mapas
                (numero_mapa,rota_id,motorista_id,data_entrega,peso_total_kg,valor_total,valor_frete,observacoes,usuario_id,status,total_entregas,total_divergencias)
                VALUES (?,?,?,?,?,?,?,?,?,'em_aberto',0,0)")
                ->execute([$numero,$rota_id,$motorista_id,$data_e,$peso?:null,$valor?:null,$frete?:null,$obs,$uid]);
            $mapa_id = (int)$pdo->lastInsertId();
            audit($pdo,'otif_mapa','otif_mapas',$mapa_id,"Mapa #{$numero}");
            $_SESSION['toast'] = ['msg'=>"Mapa #{$numero} cadastrado!",'type'=>'success'];
        }
        foreach ($pedidos_arr as $np) {
            if ($np !== '') $pdo->prepare("INSERT INTO otif_mapa_pedidos (mapa_id,numero_pedido) VALUES (?,?)")->execute([$mapa_id,$np]);
        }
        $cnt = count($pedidos_arr);
        if ($cnt > 0) $pdo->prepare("UPDATE otif_mapas SET total_entregas=? WHERE id=?")->execute([$cnt,$mapa_id]);
        header('Location: otif.php'); exit;
    }
}

// ── Salvar divergências ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_diverg']) && $is_edit) {
    $mid = (int)($_POST['mapa_id'] ?? 0);
    if ($mid) {
        $pedido_ids  = $_POST['pedido_id']  ?? [];
        $tem_div     = $_POST['tem_div']    ?? [];
        $motivo_ids  = $_POST['motivo_id']  ?? [];
        $obs_div     = $_POST['obs_div']    ?? [];
        
        // Deletar divergências antigas nas DUAS tabelas
        $pdo->prepare("DELETE FROM otif_mapa_divergencias WHERE mapa_id=?")->execute([$mid]);
        
        $ndiv = 0;
        $div_insert = $pdo->prepare("INSERT INTO otif_mapa_divergencias (mapa_id, motivo_id, motivo_outro, quantidade) VALUES (?, ?, ?, 1)");
        
        // Atualizar pedidos e registrar divergências
        foreach ($pedido_ids as $k => $pid) {
            $pid = (int)$pid;
            $td  = isset($tem_div[$k]) ? 1 : 0;
            $mid_mot = (int)($motivo_ids[$k] ?? 0) ?: null;
            $ob  = trim($obs_div[$k] ?? '');
            
            // Atualizar status de divergência no pedido
            $pdo->prepare("UPDATE otif_mapa_pedidos SET tem_divergencia=?, obs_divergencia=?, motivo_id=? WHERE id=? AND mapa_id=?")
                ->execute([$td, $td ? ($ob ?: null) : null, $td ? $mid_mot : null, $pid, $mid]);
            
            // Se tem divergência, registrar em otif_mapa_divergencias
            if ($td) {
                if ($mid_mot && $mid_mot > 0) {
                    $div_insert->execute([$mid, $mid_mot, null]);
                } elseif ($ob) {
                    $div_insert->execute([$mid, null, $ob]);
                }
                $ndiv++;
            }
        }
        
        $ntot = (int)$pdo->query("SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id={$mid}")->fetchColumn();
        $pdo->prepare("UPDATE otif_mapas SET total_divergencias=?, total_entregas=? WHERE id=?")->execute([$ndiv,$ntot,$mid]);
        audit($pdo,'otif_diverg','otif_mapas',$mid,"Divergências atualizadas");
        $_SESSION['toast'] = ['msg'=>'Divergências salvas.','type'=>'success'];
    }
    header('Location: otif.php'); exit;
}

// ── Filtro de range (padrão = hoje) ──────────────────────────
// Pesquisa geral se: explicitamente marcado OU ao visualizar detalhes de um mapa
$pesquisa_geral = (isset($_GET['pesquisa_geral']) && $_GET['pesquisa_geral'] === '1') || isset($_GET['modal_detalhes']);
$range = $_GET['range'] ?? ($pesquisa_geral ? 'pesquisa_geral' : 'hoje');

switch ($range) {
    case 'hoje': $data_ini = $data_fim = date('Y-m-d'); break;
    case '7d':   $data_ini = date('Y-m-d', strtotime('-6 days')); $data_fim = date('Y-m-d'); break;
    case '15d':  $data_ini = date('Y-m-d', strtotime('-14 days')); $data_fim = date('Y-m-d'); break;
    case 'mes':  $data_ini = date('Y-m-01'); $data_fim = date('Y-m-d'); break;
    case 'dad':  $data_ini = date('Y-m-d', strtotime('-29 days')); $data_fim = date('Y-m-d'); break;
    default:     $data_ini = $_GET['ini'] ?? date('Y-m-d'); $data_fim = $_GET['fim'] ?? date('Y-m-d'); $range='custom';
}

$rota_f    = (int)($_GET['rota']   ?? 0);
$status_f  = $_GET['status']       ?? 'todos';
$busca     = trim($_GET['q']       ?? '');
$pag       = max(1,(int)($_GET['p'] ?? 1));
$por_pag   = 20;
$offset    = ($pag-1)*$por_pag;

$where  = $pesquisa_geral ? [] : ['m.data_entrega BETWEEN ? AND ?'];
$params = $pesquisa_geral ? [] : [$data_ini, $data_fim];
if ($rota_f)              { $where[] = "m.rota_id=?";   $params[] = $rota_f; }
if ($status_f !== 'todos'){ $where[] = "m.status=?";    $params[] = $status_f; }
if ($busca)               { $where[] = "(m.numero_mapa LIKE ? OR rt.nome LIKE ?)"; $params[] = "%$busca%"; $params[] = "%$busca%"; }
$ws = implode(' AND ', $where);

// KPIs
$res_stmt = $pdo->prepare("SELECT COUNT(*) AS total_mapas, SUM(total_entregas) AS total_entregas,
    SUM(total_divergencias) AS total_diverg, SUM(total_entregas-total_divergencias) AS total_ok,
    SUM(CASE WHEN status='em_aberto' THEN 1 ELSE 0 END) AS em_aberto
    FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id WHERE $ws");
$res_stmt->execute($params); $res = $res_stmt->fetch();
$otif_pct = ($res['total_entregas']??0) > 0
    ? round((($res['total_ok']??0)/($res['total_entregas']))*100,1) : 0;

// Total para paginação
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id WHERE $ws");
$cnt_stmt->execute($params); $total_reg = (int)$cnt_stmt->fetchColumn();
$total_pag = max(1,ceil($total_reg/$por_pag));

// Mapas paginados
$mapas_stmt = $pdo->prepare("
    SELECT m.*, rt.nome AS rota_nome, mt.nome AS motorista_nome, mt.placa AS motorista_placa,
           mt.peso_max_kg,
           u.nome AS criador_nome,
           (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id=m.id) AS qtd_pedidos,
           (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id=m.id AND tem_divergencia=1) AS qtd_div_pedidos
    FROM otif_mapas m
    LEFT JOIN rotas rt ON m.rota_id=rt.id
    LEFT JOIN motoristas mt ON m.motorista_id=mt.id
    LEFT JOIN usuarios u ON m.usuario_id=u.id
    WHERE $ws
    ORDER BY m.data_entrega DESC, m.id DESC
    LIMIT $por_pag OFFSET $offset
");
$mapas_stmt->execute($params); $mapas = $mapas_stmt->fetchAll();

// Dados auxiliares
try { $rotas_f    = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll(); } catch(Exception $e){$rotas_f=[];}
try { $motores_f  = $pdo->query("SELECT id, nome, placa FROM motoristas WHERE ativo=1 ORDER BY nome")->fetchAll(); } catch(Exception $e){$motores_f=[];}
try { $motivos_f  = $pdo->query("SELECT id, nome FROM otif_motivos_divergencia WHERE ativo=1 ORDER BY nome")->fetchAll(); } catch(Exception $e){$motivos_f=[];}

// Mapa editando
$mapa_edit = null; $pedidos_edit = [];
if (isset($_GET['editar']) && is_numeric($_GET['editar'])) {
    $st = $pdo->prepare("SELECT m.*,mt.placa AS motorista_placa FROM otif_mapas m LEFT JOIN motoristas mt ON m.motorista_id=mt.id WHERE m.id=?");
    $st->execute([(int)$_GET['editar']]); $mapa_edit = $st->fetch();
    if ($mapa_edit) {
        $pe = $pdo->prepare("SELECT * FROM otif_mapa_pedidos WHERE mapa_id=? ORDER BY id");
        $pe->execute([$mapa_edit['id']]); $pedidos_edit = $pe->fetchAll();
    }
}

// Mapa divergências
$mapa_div = null; $pedidos_div = [];
if (isset($_GET['divergencias']) && is_numeric($_GET['divergencias'])) {
    $st = $pdo->prepare("SELECT m.*,rt.nome AS rota_nome,mt.nome AS motorista_nome,mt.placa FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id LEFT JOIN motoristas mt ON m.motorista_id=mt.id WHERE m.id=?");
    $st->execute([(int)$_GET['divergencias']]); $mapa_div = $st->fetch();
    if ($mapa_div) {
        $pd = $pdo->prepare("SELECT mp.*, om.nome AS motivo_nome FROM otif_mapa_pedidos mp LEFT JOIN otif_motivos_divergencia om ON mp.motivo_id=om.id WHERE mp.mapa_id=? ORDER BY mp.id");
        $pd->execute([$mapa_div['id']]); $pedidos_div = $pd->fetchAll();
    }
}

// Modal: Detalhes do Mapa
$mapa_detalhes = null; $pedidos_detalhes = []; $divergencias_detalhes = []; $historico_detalhes = [];
if (isset($_GET['modal_detalhes']) && is_numeric($_GET['modal_detalhes'])) {
    $mid = (int)$_GET['modal_detalhes'];
    $st = $pdo->prepare("SELECT m.*,rt.nome AS rota_nome,mt.nome AS motorista_nome,mt.placa,u.nome AS criador_nome
        FROM otif_mapas m
        LEFT JOIN rotas rt ON m.rota_id=rt.id
        LEFT JOIN motoristas mt ON m.motorista_id=mt.id
        LEFT JOIN usuarios u ON m.usuario_id=u.id
        WHERE m.id=?");
    $st->execute([$mid]); $mapa_detalhes = $st->fetch();

    if ($mapa_detalhes) {
        // Pedidos do mapa
        $pe = $pdo->prepare("SELECT * FROM otif_mapa_pedidos WHERE mapa_id=? ORDER BY id");
        $pe->execute([$mid]); $pedidos_detalhes = $pe->fetchAll();

        // Divergências
        $pd = $pdo->prepare("SELECT od.*, om.nome AS motivo_nome FROM otif_mapa_divergencias od
            LEFT JOIN otif_motivos_divergencia om ON od.motivo_id=om.id
            WHERE od.mapa_id=?");
        $pd->execute([$mid]); $divergencias_detalhes = $pd->fetchAll();

        // Histórico do mapa
        $ph = $pdo->prepare("SELECT * FROM audit_log WHERE tabela='otif_mapas' AND registro_id=? ORDER BY data DESC LIMIT 50");
        $ph->execute([$mid]); $historico_detalhes = $ph->fetchAll();
    }
}

// Query string base para paginação
$qs_base = http_build_query(array_filter(['range'=>$range,'ini'=>($_GET['ini']??''),'fim'=>($_GET['fim']??''),'rota'=>$rota_f?:null,'status'=>$status_f!=='todos'?$status_f:null,'q'=>$busca?:null,'pesquisa_geral'=>$pesquisa_geral?'1':null]));

include 'includes/header.php';
?>

<!-- Cabeçalho -->
<div class="flex flex-wrap justify-between items-center gap-3 mb-5">
    <h1 class="text-2xl font-bold text-[var(--primary)] flex items-center gap-2">
        <i class="fas fa-chart-line"></i> OTIF — Mapas de Entrega
    </h1>
    <div class="flex gap-2 flex-wrap">
        <?php if ($is_admin): ?>
        <a href="/dashboard_otif.php?range=<?= $range ?>&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>"
           class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-chart-bar text-emerald-400"></i> Dashboard
        </a>
        <a href="/exportar_otif.php?formato=pdf&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>&rota=<?= $rota_f ?>"
           target="_blank"
           class="bg-red-800 hover:bg-red-700 text-white px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
        <?php endif; ?>
        <?php if ($is_edit): ?>
        <button onclick="document.getElementById('modal-novo-mapa').classList.remove('hidden')"
                class="btn-primary px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2">
            <i class="fas fa-plus"></i> Novo Mapa
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- KPIs -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
    <?php
    $otif_cor_cls = $otif_pct >= 95 ? 'text-emerald-400' : ($otif_pct >= 85 ? 'text-yellow-400' : 'text-red-400');
    foreach ([
        ['Mapas',       $res['total_mapas']??0,   'text-orange-400','fa-map'],
        ['Entregas',    $res['total_entregas']??0, 'text-blue-400',  'fa-box'],
        ['Divergências',$res['total_diverg']??0,   'text-red-400',   'fa-triangle-exclamation'],
        ['OTIF',        $otif_pct.'%',             $otif_cor_cls,    'fa-chart-line'],
    ] as [$lbl,$val,$cor,$ico]):
    ?>
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 text-center">
        <i class="fas <?= $ico ?> text-xl <?= $cor ?> mb-1 block"></i>
        <p class="text-2xl font-black <?= $cor ?>"><?= $val ?></p>
        <p class="text-xs text-gray-500 mt-0.5"><?= $lbl ?></p>
    </div>
    <?php endforeach; ?>
</div>

<!-- Filtros de range + busca -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 mb-5 space-y-3">
    <!-- Pills de range + General Search button -->
    <div class="flex flex-wrap gap-2 items-center">
        <?php foreach (['hoje'=>'Hoje','7d'=>'7 dias','15d'=>'15 dias','mes'=>'Mês','dad'=>'30 dias'] as $r=>$rl):
            $active = $range === $r;
        ?>
        <a href="?range=<?= $r ?>&rota=<?= $rota_f ?>&status=<?= $status_f ?>&q=<?= urlencode($busca) ?>"
           class="px-3 py-1.5 rounded-full text-sm font-medium transition
                  <?= $active ? 'bg-[var(--primary)] text-black' : 'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <?= $rl ?>
        </a>
        <?php endforeach; ?>

        <!-- Pesquisa Geral Button -->
        <?php
            $qs_pesquisa = http_build_query(array_filter(['q'=>$busca?:null,'pesquisa_geral'=>'1','rota'=>$rota_f?:null,'status'=>$status_f!=='todos'?$status_f:null]));
            $qs_normal = http_build_query(array_filter(['range'=>'hoje','q'=>$busca?:null,'rota'=>$rota_f?:null,'status'=>$status_f!=='todos'?$status_f:null]));
        ?>
        <a href="?<?= $pesquisa_geral ? $qs_normal : $qs_pesquisa ?>"
           class="px-3 py-1.5 rounded-full text-sm font-medium transition flex items-center gap-1
                  <?= $pesquisa_geral ? 'bg-red-600 hover:bg-red-700 text-white' : 'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <i class="fas <?= $pesquisa_geral ? 'fa-xmark' : 'fa-magnifying-glass' ?>"></i>
            <?= $pesquisa_geral ? 'Sem Filtro' : 'Pesquisa Geral' ?>
        </a>
    </div>
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <?php if ($pesquisa_geral): ?>
        <input type="hidden" name="pesquisa_geral" value="1">
        <?php else: ?>
        <input type="hidden" name="range" value="custom">
        <?php endif; ?>
        <input type="date" name="ini" value="<?= $data_ini ?>"
               class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none <?= $pesquisa_geral ? 'hidden' : '' ?>">
        <input type="date" name="fim" value="<?= $data_fim ?>"
               class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none <?= $pesquisa_geral ? 'hidden' : '' ?>">
        <select name="rota" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todas as rotas</option>
            <?php foreach ($rotas_f as $r): ?>
            <option value="<?= $r['id'] ?>" <?= $rota_f==$r['id']?'selected':'' ?>><?= htmlspecialchars($r['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="todos">Todos</option>
            <option value="em_aberto"  <?= $status_f==='em_aberto' ?'selected':'' ?>>Em Aberto</option>
            <option value="finalizado" <?= $status_f==='finalizado'?'selected':'' ?>>Finalizados</option>
        </select>
        <div class="relative flex-1 min-w-[150px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
            <input type="text" name="q" value="<?= htmlspecialchars($busca) ?>"
                   placeholder="<?= $pesquisa_geral ? 'Buscar em todos os mapas...' : 'Nº mapa ou rota' ?>"
                   class="w-full pl-9 pr-4 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <button type="submit" class="btn-primary px-4 py-2 rounded-xl text-sm font-bold"><i class="fas fa-filter mr-1"></i>Filtrar</button>
        <a href="otif.php" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded-xl text-sm font-bold transition"><i class="fas fa-xmark mr-1"></i>Limpar</a>
    </form>
</div>

<!-- Listagem de mapas — cards clicáveis -->
<?php if (empty($mapas)): ?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-16 text-center text-gray-500">
    <i class="fas fa-map text-5xl mb-3 block"></i>
    Nenhum mapa encontrado<?= $range==='hoje' ? ' para hoje' : ' no período' ?>.
</div>
<?php else: ?>
<div class="space-y-3" id="lista-mapas">
<?php foreach ($mapas as $m):
    $otif_m   = ($m['total_entregas']??0) > 0 ? round((($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas'])*100,1) : null;
    $pct_f    = ($m['valor_total']>0 && $m['valor_frete']>0) ? round(($m['valor_frete']/$m['valor_total'])*100,2) : null;
    $frete_cor= $pct_f===null ? 'text-gray-500' : ($pct_f>4?'text-red-400':($pct_f>3?'text-yellow-400':'text-emerald-400'));
    $status_cls = $m['status']==='finalizado'
        ? 'bg-green-900/50 text-green-400 border-green-700'
        : 'bg-blue-900/50 text-blue-400 border-blue-700';
    $peso_pct = ($m['peso_max_kg']>0 && $m['peso_total_kg']>0) ? round(($m['peso_total_kg']/$m['peso_max_kg'])*100) : null;
    // JSON para modal de detalhes
    $modal_data = json_encode([
        'id'             => $m['id'],
        'numero_mapa'    => $m['numero_mapa'],
        'status'         => $m['status'],
        'rota'           => $m['rota_nome'] ?? '—',
        'data_entrega'   => date('d/m/Y', strtotime($m['data_entrega'])),
        'motorista'      => $m['motorista_nome'] ?? '—',
        'placa'          => $m['motorista_placa'] ?? '—',
        'peso'           => $m['peso_total_kg'] ? number_format($m['peso_total_kg'],0,',','.') . ' kg' : null,
        'valor'          => $m['valor_total'] ? 'R$ '.number_format($m['valor_total'],2,',','.') : null,
        'frete'          => $m['valor_frete'] ? 'R$ '.number_format($m['valor_frete'],2,',','.') : null,
        'pct_frete'      => $pct_f,
        'entregas'       => (int)$m['total_entregas'],
        'divergencias'   => (int)$m['total_divergencias'],
        'otif'           => $otif_m,
        'obs'            => $m['observacoes'] ?? null,
        'qtd_pedidos'    => (int)$m['qtd_pedidos'],
        'qtd_div'        => (int)$m['qtd_div_pedidos'],
        'criador'        => $m['criador_nome'] ?? '—',
    ], JSON_HEX_APOS|JSON_HEX_QUOT);
?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 hover:border-gray-500 transition cursor-pointer"
     onclick='abrirDetalhe(<?= $modal_data ?>)'>
    <div class="flex flex-wrap justify-between items-start gap-3">
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-1 flex-wrap">
                <span class="font-black text-white text-base">#<?= htmlspecialchars($m['numero_mapa']) ?></span>
                <span class="px-2 py-0.5 rounded-full text-xs font-bold border <?= $status_cls ?>">
                    <?= $m['status']==='finalizado' ? '✅ Finalizado' : '🔵 Em Aberto' ?>
                </span>
                <?php if ($otif_m !== null): ?>
                <span class="px-2 py-0.5 rounded-full text-xs font-black
                    <?= $otif_m>=95?'bg-emerald-900/50 text-emerald-400':($otif_m>=85?'bg-yellow-900/50 text-yellow-400':'bg-red-900/50 text-red-400') ?>">
                    OTIF <?= $otif_m ?>%
                </span>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-gray-400">
                <?php if ($m['rota_nome']): ?>
                <span><i class="fas fa-route w-4 text-gray-600"></i><?= htmlspecialchars($m['rota_nome']) ?></span>
                <?php endif; ?>
                <span><i class="fas fa-calendar w-4 text-gray-600"></i><?= date('d/m/Y', strtotime($m['data_entrega'])) ?></span>
                <?php if ($m['motorista_nome']): ?>
                <span><i class="fas fa-id-card w-4 text-gray-600"></i><?= htmlspecialchars($m['motorista_nome']) ?> · <span class="font-mono text-xs"><?= htmlspecialchars($m['motorista_placa']??'') ?></span></span>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-gray-500 mt-1">
                <?php if ($m['qtd_pedidos']>0): ?>
                <span><i class="fas fa-boxes-stacked mr-1"></i><?= $m['qtd_pedidos'] ?> ped. · <span class="text-red-400 font-bold"><?= $m['qtd_div_pedidos'] ?> div.</span></span>
                <?php endif; ?>
                <?php if ($m['peso_total_kg']): ?>
                <span class="<?= $peso_pct!==null&&$peso_pct>100?'text-red-400':'' ?>"><i class="fas fa-weight-hanging mr-1"></i><?= number_format($m['peso_total_kg'],0,',','.') ?> kg<?= $peso_pct!==null?' ('.$peso_pct.'%)':'' ?></span>
                <?php endif; ?>
                <?php if ($m['valor_total']): ?>
                <span><i class="fas fa-dollar-sign mr-1"></i>R$ <?= number_format($m['valor_total'],2,',','.') ?></span>
                <?php endif; ?>
                <?php if ($pct_f !== null): ?>
                <span class="font-semibold <?= $frete_cor ?>"><i class="fas fa-truck mr-1"></i><?= $pct_f ?>% frete<?= $pct_f>4?' ⚠️':'' ?></span>
                <?php endif; ?>
            </div>
        </div>
        <!-- Ações — stopPropagation para não abrir modal -->
        <?php if ($is_edit): ?>
        <div class="flex gap-2 shrink-0 flex-wrap" onclick="event.stopPropagation()">
            <?php if ($m['qtd_pedidos']>0): ?>
            <a href="?divergencias=<?= $m['id'] ?>&range=<?= $range ?>&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>"
               class="bg-orange-700 hover:bg-orange-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition">
                <i class="fas fa-triangle-exclamation"></i> Diverg.
            </a>
            <?php endif; ?>
            <?php if ($m['status']==='em_aberto'): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Finalizar?')">
                <input type="hidden" name="finalizar_mapa" value="1">
                <input type="hidden" name="mapa_id" value="<?= $m['id'] ?>">
                <button class="bg-green-700 hover:bg-green-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold transition"><i class="fas fa-check"></i></button>
            </form>
            <?php endif; ?>
            <a href="?editar=<?= $m['id'] ?>&range=<?= $range ?>&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>"
               class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-1.5 rounded-lg text-xs font-bold transition">
                <i class="fas fa-pen-to-square"></i>
            </a>
            <?php if ($is_admin): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Excluir permanentemente?')">
                <input type="hidden" name="excluir_mapa" value="1">
                <input type="hidden" name="mapa_id" value="<?= $m['id'] ?>">
                <button class="bg-red-900/60 hover:bg-red-800 text-red-400 px-3 py-1.5 rounded-lg text-xs font-bold transition"><i class="fas fa-trash"></i></button>
            </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>

<?php if ($total_pag > 1): ?>
<div class="flex justify-center items-center gap-2 mt-6">
    <?php if ($pag > 1): ?><a href="?<?= $qs_base ?>&p=<?= $pag-1 ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
    <span class="text-sm text-gray-400">Página <?= $pag ?> de <?= $total_pag ?></span>
    <?php if ($pag < $total_pag): ?><a href="?<?= $qs_base ?>&p=<?= $pag+1 ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($is_edit): ?>
<!-- ═══ MODAL: Novo/Editar Mapa ═══ -->
<div id="modal-novo-mapa" class="fixed inset-0 z-50 <?= $mapa_edit?'':'hidden' ?> flex items-center justify-center p-4" style="background:rgba(0,0,0,.75)">
    <div class="bg-gray-900 border border-gray-700 rounded-2xl w-full max-w-2xl shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="sticky top-0 bg-gray-900 flex justify-between items-center p-5 border-b border-gray-700 z-10">
            <h2 class="text-lg font-bold text-[var(--primary)]"><i class="fas fa-<?= $mapa_edit?'pen-to-square':'plus' ?> mr-2"></i><?= $mapa_edit?'Editar Mapa #'.htmlspecialchars($mapa_edit['numero_mapa']):'Novo Mapa' ?></h2>
            <button onclick="document.getElementById('modal-novo-mapa').classList.add('hidden')" class="text-gray-500 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="salvar_mapa" value="1">
            <input type="hidden" name="id_edit" value="<?= $mapa_edit['id']??0 ?>">
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-xs text-gray-400 mb-1">Nº do Mapa *</label>
                    <input type="text" name="numero_mapa" required value="<?= htmlspecialchars($mapa_edit['numero_mapa']??'') ?>"
                           class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
                <div><label class="block text-xs text-gray-400 mb-1">Data de Entrega *</label>
                    <input type="date" name="data_entrega" required value="<?= $mapa_edit['data_entrega']??date('Y-m-d') ?>"
                           class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
                <div><label class="block text-xs text-gray-400 mb-1">Rota</label>
                    <select name="rota_id" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                        <option value="">— Selecione —</option>
                        <?php foreach ($rotas_f as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= ($mapa_edit['rota_id']??0)==$r['id']?'selected':'' ?>><?= htmlspecialchars($r['nome']) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div><label class="block text-xs text-gray-400 mb-1">Motorista</label>
                    <select name="motorista_id" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                        <option value="">— Selecione —</option>
                        <?php foreach ($motores_f as $mt): ?>
                        <option value="<?= $mt['id'] ?>" <?= ($mapa_edit['motorista_id']??0)==$mt['id']?'selected':'' ?>>
                            <?= htmlspecialchars($mt['nome']) ?> · <?= htmlspecialchars($mt['placa']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select></div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div><label class="block text-xs text-gray-400 mb-1">Peso Total (kg)</label>
                    <input type="number" name="peso_total_kg" step="0.01" min="0" value="<?= $mapa_edit['peso_total_kg']??'' ?>"
                           class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none" oninput="calcFrete()"></div>
                <div><label class="block text-xs text-gray-400 mb-1">Valor Total (R$)</label>
                    <input type="number" name="valor_total" id="campo-valor-total" step="0.01" min="0" value="<?= $mapa_edit['valor_total']??'' ?>"
                           class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none" oninput="calcFrete()"></div>
                <div><label class="block text-xs text-gray-400 mb-1">Valor Frete (R$)</label>
                    <input type="number" name="valor_frete" id="campo-valor-frete" step="0.01" min="0" value="<?= $mapa_edit['valor_frete']??'' ?>"
                           class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none" oninput="calcFrete()"></div>
            </div>
            <div id="pct-frete-line" class="text-xs hidden">Frete: <strong id="pct-frete-val"></strong> <span id="pct-frete-label"></span></div>
            <div><label class="block text-xs text-gray-400 mb-1">Números de Pedidos <span class="text-gray-600">(qualquer separador — sem pontos)</span></label>
                <textarea name="pedidos_lista" rows="4" placeholder="436261&#10;436262, 436263"
                          class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm font-mono focus:border-[var(--primary)] focus:outline-none resize-y"><?php
                if ($pedidos_edit) echo htmlspecialchars(implode("\n", array_column($pedidos_edit,'numero_pedido')));
                ?></textarea></div>
            <div><label class="block text-xs text-gray-400 mb-1">Observações</label>
                <textarea name="observacoes" rows="2"
                          class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"><?= htmlspecialchars($mapa_edit['observacoes']??'') ?></textarea></div>
            <div class="flex gap-3 pt-1">
                <button type="submit" class="flex-1 btn-primary py-2.5 rounded-xl font-bold text-sm"><i class="fas fa-check mr-1"></i><?= $mapa_edit?'Salvar':'Cadastrar Mapa' ?></button>
                <button type="button" onclick="document.getElementById('modal-novo-mapa').classList.add('hidden')"
                        class="flex-1 bg-gray-700 hover:bg-gray-600 py-2.5 rounded-xl font-bold text-sm transition">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<!-- ═══ MODAL: Divergências ═══ -->
<?php if ($mapa_div): ?>
<div id="modal-diverg" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.75)">
    <div class="bg-gray-900 border border-orange-800 rounded-2xl w-full max-w-2xl shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="sticky top-0 bg-gray-900 flex justify-between items-center p-5 border-b border-gray-700 z-10">
            <h2 class="text-lg font-bold text-orange-400"><i class="fas fa-triangle-exclamation mr-2"></i>Divergências — Mapa #<?= htmlspecialchars($mapa_div['numero_mapa']) ?></h2>
            <a href="otif.php?range=<?= $range ?>&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>" class="text-gray-500 hover:text-white text-xl"><i class="fas fa-xmark"></i></a>
        </div>
        <?php if (empty($pedidos_div)): ?>
        <div class="p-8 text-center text-gray-500">Este mapa não tem pedidos cadastrados.</div>
        <?php else: ?>
        <form method="POST" class="p-5">
            <input type="hidden" name="salvar_diverg" value="1">
            <input type="hidden" name="mapa_id" value="<?= $mapa_div['id'] ?>">
            <p class="text-xs text-gray-500 mb-4">Marque pedidos com divergência, selecione o motivo e descreva.</p>
            <div class="space-y-2">
            <?php foreach ($pedidos_div as $i => $pd): ?>
            <div class="bg-gray-800 border border-gray-700 rounded-xl p-3">
                <input type="hidden" name="pedido_id[<?= $i ?>]" value="<?= $pd['id'] ?>">
                <div class="flex flex-wrap gap-3 items-start">
                    <div class="flex items-center gap-2 pt-1 shrink-0">
                        <input type="checkbox" name="tem_div[<?= $i ?>]" id="div<?= $i ?>"
                               <?= $pd['tem_divergencia']?'checked':'' ?>
                               onchange="toggleDiv(this,<?= $i ?>)"
                               class="w-4 h-4 rounded accent-orange-500">
                        <label for="div<?= $i ?>" class="font-mono font-bold text-white cursor-pointer">#<?= htmlspecialchars($pd['numero_pedido']) ?></label>
                    </div>
                    <div class="flex-1 space-y-2" id="divwrap<?= $i ?>" <?= !$pd['tem_divergencia']?'style="display:none"':'' ?>>
                        <select name="motivo_id[<?= $i ?>]" class="w-full px-3 py-1.5 bg-gray-700 rounded-lg border border-gray-600 text-sm focus:border-orange-500 focus:outline-none">
                            <option value="">— Selecione o motivo —</option>
                            <?php foreach ($motivos_f as $mot): ?>
                            <option value="<?= $mot['id'] ?>" <?= ($pd['motivo_id']??0)==$mot['id']?'selected':'' ?>><?= htmlspecialchars($mot['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="obs_div[<?= $i ?>]" value="<?= htmlspecialchars($pd['obs_divergencia']??'') ?>"
                               placeholder="Observação adicional (opcional)..."
                               class="w-full px-3 py-1.5 bg-gray-700 rounded-lg border border-gray-600 text-sm focus:border-orange-500 focus:outline-none">
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
            <div class="flex gap-3 mt-4">
                <button type="submit" class="flex-1 bg-orange-700 hover:bg-orange-600 text-white py-2.5 rounded-xl font-bold text-sm"><i class="fas fa-check mr-1"></i>Salvar</button>
                <a href="otif.php?range=<?= $range ?>&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>"
                   class="flex-1 text-center bg-gray-700 hover:bg-gray-600 py-2.5 rounded-xl font-bold text-sm transition">Cancelar</a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- ═══ MODAL: Detalhes do Mapa (JS) ═══ -->
<div id="modal-detalhe" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" style="background:rgba(0,0,0,.75)">
    <div class="bg-gray-900 border border-gray-700 rounded-2xl w-full max-w-lg shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="sticky top-0 bg-gray-900 flex justify-between items-center p-5 border-b border-gray-700 z-10">
            <h2 class="text-lg font-bold text-[var(--primary)]" id="det-titulo">Mapa #—</h2>
            <button onclick="document.getElementById('modal-detalhe').classList.add('hidden')" class="text-gray-500 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
        </div>
        <div class="p-5 space-y-4" id="det-body"><!-- preenchido via JS --></div>
        <div class="p-4 border-t border-gray-700 flex gap-2 flex-wrap" id="det-actions"></div>
    </div>
</div>

<script>
// % frete ao vivo
function calcFrete() {
    const vt  = parseFloat(document.getElementById('campo-valor-total')?.value||0);
    const vf  = parseFloat(document.getElementById('campo-valor-frete')?.value||0);
    const line = document.getElementById('pct-frete-line');
    const val  = document.getElementById('pct-frete-val');
    const lbl  = document.getElementById('pct-frete-label');
    if (!line) return;
    if (vt > 0 && vf > 0) {
        const pct = (vf/vt*100).toFixed(2);
        val.textContent = pct + '%';
        val.className = pct > 4 ? 'text-red-400' : (pct > 3 ? 'text-yellow-400' : 'text-emerald-400');
        lbl.textContent = pct > 4 ? '⚠️ Acima do limite (4%)' : (pct > 3 ? '— Próximo do limite' : '✅ Dentro do ideal');
        line.classList.remove('hidden');
    } else { line.classList.add('hidden'); }
}
calcFrete();

function toggleDiv(cb, i) {
    const w = document.getElementById('divwrap'+i);
    if (w) w.style.display = cb.checked ? '' : 'none';
}

// Modal de detalhes
function abrirDetalhe(d) {
    document.getElementById('modal-detalhe').classList.remove('hidden');
    document.getElementById('det-titulo').textContent = 'Mapa #' + d.numero_mapa;

    const statusBadge = d.status === 'finalizado'
        ? '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-green-900/50 text-green-400 border-green-700">✅ Finalizado</span>'
        : '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-blue-900/50 text-blue-400 border-blue-700">🔵 Em Aberto</span>';

    const otifBadge = d.otif !== null
        ? `<span class="px-2 py-0.5 rounded-full text-xs font-black ${d.otif>=95?'bg-emerald-900/50 text-emerald-400':d.otif>=85?'bg-yellow-900/50 text-yellow-400':'bg-red-900/50 text-red-400'}">OTIF ${d.otif}%</span>`
        : '';

    const freteLine = d.pct_frete !== null
        ? `<div class="flex justify-between"><span class="text-gray-500">Frete</span><span class="font-semibold ${d.pct_frete>4?'text-red-400':d.pct_frete>3?'text-yellow-400':'text-emerald-400'}">${d.frete} (${d.pct_frete}%)${d.pct_frete>4?' ⚠️':''}</span></div>`
        : '';

    const historicoHtml = d.historico && d.historico.length > 0
        ? `<div class="bg-gray-800/50 rounded-xl p-3">
            <p class="text-xs text-gray-500 font-bold uppercase tracking-wide mb-2">Histórico</p>
            <div class="space-y-1.5 text-xs">
                ${d.historico.map(h => `
                    <div class="flex justify-between items-start">
                        <span class="text-gray-400">${h.acao}</span>
                        <span class="text-gray-600 text-right">${h.data}</span>
                    </div>
                `).join('')}
            </div>
        </div>`
        : '';

    document.getElementById('det-body').innerHTML = `
        <div class="flex gap-2 flex-wrap">${statusBadge}${otifBadge}</div>
        <div class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            <div class="flex justify-between col-span-2"><span class="text-gray-500">Data Entrega</span><span class="font-semibold text-white">${d.data_entrega}</span></div>
            ${d.rota!=='—'?`<div class="flex justify-between col-span-2"><span class="text-gray-500">Rota</span><span class="font-semibold text-white">${d.rota}</span></div>`:''}
            ${d.motorista!=='—'?`<div class="flex justify-between col-span-2"><span class="text-gray-500">Motorista</span><span class="font-semibold text-white">${d.motorista} · <span class="font-mono">${d.placa}</span></span></div>`:''}
            ${d.peso?`<div class="flex justify-between"><span class="text-gray-500">Peso</span><span class="font-semibold">${d.peso}</span></div>`:''}
            ${d.valor?`<div class="flex justify-between"><span class="text-gray-500">Valor</span><span class="font-semibold">${d.valor}</span></div>`:''}
            ${freteLine}
        </div>
        <div class="bg-gray-800 rounded-xl p-3">
            <p class="text-xs text-gray-500 mb-2 font-bold uppercase tracking-wide">Resumo de Pedidos</p>
            <div class="flex gap-4">
                <div class="text-center"><p class="text-2xl font-black text-blue-400">${d.qtd_pedidos}</p><p class="text-xs text-gray-600">Total</p></div>
                <div class="text-center"><p class="text-2xl font-black text-red-400">${d.qtd_div}</p><p class="text-xs text-gray-600">Divergências</p></div>
                <div class="text-center"><p class="text-2xl font-black text-emerald-400">${d.qtd_pedidos - d.qtd_div}</p><p class="text-xs text-gray-600">OK</p></div>
            </div>
        </div>
        ${d.obs?`<div class="bg-gray-800/50 rounded-xl p-3 text-sm text-gray-400"><i class="fas fa-note-sticky mr-1 text-gray-600"></i>${d.obs}</div>`:''}
        ${historicoHtml}
        <div id="lista-pedidos-det" class="space-y-1.5">
            <p class="text-xs text-gray-500 italic">Carregando pedidos...</p>
        </div>
        <p class="text-xs text-gray-600 text-right">Cadastrado por ${d.criador}</p>
    `;

    // Ações
    let acts = `<a href="/otif.php?divergencias=${d.id}" class="bg-orange-700 hover:bg-orange-600 text-white px-3 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1"><i class="fas fa-triangle-exclamation"></i> Divergências</a>`;
    acts += `<a href="/otif.php?editar=${d.id}" class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1"><i class="fas fa-pen-to-square"></i> Editar</a>`;
    document.getElementById('det-actions').innerHTML = acts;

    // Buscar pedidos via fetch
    fetch(`/api/otif_pedidos.php?mapa_id=${d.id}`)
        .then(r => r.json())
        .then(data => {
            const el = document.getElementById('lista-pedidos-det');
            if (!data.length) { el.innerHTML = '<p class="text-xs text-gray-600 italic">Nenhum pedido cadastrado.</p>'; return; }
            el.innerHTML = '<p class="text-xs text-gray-500 font-bold uppercase tracking-wide mb-1">Pedidos</p>' +
                data.map(p => `
                    <div class="flex justify-between items-center bg-gray-800 rounded-lg px-3 py-1.5 text-sm">
                        <span class="font-mono font-bold text-white">#${p.numero_pedido}</span>
                        ${p.tem_divergencia
                            ? `<span class="text-xs text-red-400 font-bold"><i class="fas fa-triangle-exclamation mr-1"></i>${p.motivo_nome||p.obs_divergencia||'Divergência'}</span>`
                            : `<span class="text-xs text-emerald-400"><i class="fas fa-check mr-1"></i>OK</span>`}
                    </div>`
                ).join('');
        })
        .catch(() => {
            const el = document.getElementById('lista-pedidos-det');
            el.innerHTML = '<p class="text-xs text-red-400 italic">Erro ao carregar pedidos.</p>';
        });
}
</script>

<?php
// Se foi aberto via modal_detalhes, abrir automaticamente
if ($mapa_detalhes):
    $otif_pct_det = ($mapa_detalhes['total_entregas']??0) > 0
        ? round((($mapa_detalhes['total_entregas'] - ($mapa_detalhes['total_divergencias']??0)) / $mapa_detalhes['total_entregas']) * 100, 1)
        : null;

    $peso_pct_det = null;
    if ($mapa_detalhes['peso_total_kg'] && $mapa_detalhes['peso_max_kg']) {
        $peso_pct_det = round(($mapa_detalhes['peso_total_kg'] / $mapa_detalhes['peso_max_kg']) * 100);
    }

    $pct_frete_det = null;
    if ($mapa_detalhes['valor_total'] && $mapa_detalhes['valor_frete']) {
        $pct_frete_det = round(($mapa_detalhes['valor_frete'] / $mapa_detalhes['valor_total']) * 100, 2);
    }

    $historico_js = array_map(function($h) {
        $tempo = isset($h['data']) && $h['data'] ? strtotime($h['data']) : time();
        return [
            'acao' => htmlspecialchars($h['acao'] ?? 'Alteração'),
            'data' => $tempo ? date('d/m H:i', $tempo) : '—'
        ];
    }, $historico_detalhes);
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    abrirDetalhe({
        id: <?= (int)$mapa_detalhes['id'] ?>,
        numero_mapa: <?= json_encode($mapa_detalhes['numero_mapa']) ?>,
        status: <?= json_encode($mapa_detalhes['status']) ?>,
        data_entrega: <?= json_encode(date('d/m/Y', strtotime($mapa_detalhes['data_entrega']))) ?>,
        rota: <?= json_encode($mapa_detalhes['rota_nome'] ?? '—') ?>,
        motorista: <?= json_encode($mapa_detalhes['motorista_nome'] ?? '—') ?>,
        placa: <?= json_encode($mapa_detalhes['placa'] ?? '') ?>,
        peso: <?= json_encode($mapa_detalhes['peso_total_kg'] ? number_format($mapa_detalhes['peso_total_kg'], 0, ',', '.') . ' kg' : null) ?>,
        valor: <?= json_encode($mapa_detalhes['valor_total'] ? 'R$ ' . number_format($mapa_detalhes['valor_total'], 2, ',', '.') : null) ?>,
        frete: <?= json_encode($mapa_detalhes['valor_frete'] ? 'R$ ' . number_format($mapa_detalhes['valor_frete'], 2, ',', '.') : null) ?>,
        pct_frete: <?= json_encode($pct_frete_det) ?>,
        obs: <?= json_encode($mapa_detalhes['observacoes'] ?? null) ?>,
        qtd_pedidos: <?= count($pedidos_detalhes) ?>,
        qtd_div: <?= array_sum(array_map(function($p) { return $p['tem_divergencia'] ? 1 : 0; }, $pedidos_detalhes)) ?>,
        otif: <?= json_encode($otif_pct_det) ?>,
        criador: <?= json_encode($mapa_detalhes['criador_nome'] ?? '—') ?>,
        historico: <?= json_encode($historico_js) ?>
    });
});
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
