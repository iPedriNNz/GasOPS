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

// ── Carregar mapa para EDIÇÃO (antes de processar POST) ──────────
$mapa_edit = null;
$pedidos_edit = [];
$hid_id   = (int)($_POST['id_edit'] ?? $_GET['editar'] ?? 0);
if ($hid_id > 0) {
    $st = $pdo->prepare("SELECT m.*,mt.placa AS motorista_placa FROM otif_mapas m LEFT JOIN motoristas mt ON m.motorista_id=mt.id WHERE m.id=?");
    $st->execute([$hid_id]);
    $mapa_edit = $st->fetch();
    if ($mapa_edit) {
        $pe = $pdo->prepare("SELECT * FROM otif_mapa_pedidos WHERE mapa_id=? ORDER BY id");
        $pe->execute([$mapa_edit['id']]);
        $pedidos_edit = $pe->fetchAll();
    }
}

// ── Auto-finalização: data_entrega < hoje → finaliza ─────────
// Regra simples: mapa fecha automaticamente no dia seguinte à entrega
try {
    $pdo->prepare("
        UPDATE otif_mapas
        SET status='finalizado', finalizado_em=NOW()
        WHERE status='em_aberto'
          AND data_entrega IS NOT NULL
          AND data_entrega < CURDATE()
    ")->execute();
} catch (Throwable $e) {}

// ── Excluir ──────────────────────────────────────────────────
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

// ── Finalizar ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalizar_mapa']) && $is_edit) {
    $mid = (int)($_POST['mapa_id'] ?? 0);
    if ($mid) {
        $pdo->prepare("UPDATE otif_mapas SET status='finalizado', finalizado_em=NOW() WHERE id=?")->execute([$mid]);
        audit($pdo,'otif_finalizar','otif_mapas',$mid,'Finalizado manualmente');
        $_SESSION['toast'] = ['msg'=>'Mapa finalizado.','type'=>'success'];
    }
    header('Location: otif.php'); exit;
}

// ── Salvar/Editar Mapa ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_mapa']) && $is_edit) {
    $id_edit      = (int)($_POST['id_edit']      ?? 0);
    $numero       = trim($_POST['numero_mapa']   ?? '');
    $rota_id      = (int)($_POST['rota_id']      ?? 0) ?: null;
    $motorista_id = (int)($_POST['motorista_id'] ?? 0) ?: null;

    // ── Data de entrega: sempre o que o usuário informou ─────────
    // Sem incrementos automáticos. O cadastro define a data de entrega.
    $data_e = $_POST['data_entrega'] ?? date('Y-m-d');
    $entrega_mesmo_dia = 0; // mantido para compatibilidade de coluna

    $peso         = (float)str_replace(',','.',($_POST['peso_total_kg'] ?? 0));
    $valor        = (float)str_replace(',','.',($_POST['valor_total']   ?? 0));
    $frete        = (float)str_replace(',','.',($_POST['valor_frete']   ?? 0));
    $obs          = trim($_POST['observacoes']   ?? '');

    $pedidos_raw  = trim($_POST['pedidos_lista'] ?? '');
    $pedidos_json = trim($_POST['pedidos_json']  ?? '');
    $pedidos_enrich = [];
    if ($pedidos_json) {
        $dec = json_decode($pedidos_json, true);
        if (is_array($dec)) {
            foreach ($dec as $item) {
                $n = cleanPedido($item['num'] ?? '');
                if ($n) $pedidos_enrich[$n] = $item;
            }
        }
    }

    $pedidos_arr = array_unique(array_filter(array_map(
        fn($p) => cleanPedido($p),
        preg_split('/[\s,;:\n\r]+/', $pedidos_raw)
    )));

    if ($numero && $data_e) {
        // Antes de recriar pedidos na edição, guardar divergências por nº do pedido para reaplicar depois
        $preserve_div = [];
        if ($id_edit > 0) {
            $pv = $pdo->prepare("SELECT numero_pedido, tem_divergencia, motivo_id, obs_divergencia FROM otif_mapa_pedidos WHERE mapa_id=?");
            $pv->execute([$id_edit]);
            foreach ($pv->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $k = cleanPedido($row['numero_pedido'] ?? '');
                if ($k !== '') {
                    $preserve_div[$k] = $row;
                }
            }
        }
        try {
            if ($id_edit > 0) {
                $pdo->prepare("UPDATE otif_mapas SET numero_mapa=?,rota_id=?,motorista_id=?,data_entrega=?,entrega_mesmo_dia=?,peso_total_kg=?,valor_total=?,valor_frete=?,observacoes=? WHERE id=?")
                    ->execute([$numero,$rota_id,$motorista_id,$data_e,$entrega_mesmo_dia,$peso?:null,$valor?:null,$frete?:null,$obs,$id_edit]);
                $pdo->prepare("DELETE FROM otif_mapa_pedidos WHERE mapa_id=?")->execute([$id_edit]);
                $mapa_id = $id_edit;
                audit($pdo,'otif_editar','otif_mapas',$id_edit,"Mapa #{$numero} editado");
                $_SESSION['toast'] = ['msg'=>"Mapa #{$numero} atualizado!",'type'=>'success'];
            } else {
                $pdo->prepare("INSERT INTO otif_mapas (numero_mapa,rota_id,motorista_id,data_entrega,entrega_mesmo_dia,peso_total_kg,valor_total,valor_frete,observacoes,usuario_id,status,total_entregas,total_divergencias) VALUES (?,?,?,?,?,?,?,?,?,?,'em_aberto',0,0)")
                    ->execute([$numero,$rota_id,$motorista_id,$data_e,$entrega_mesmo_dia,$peso?:null,$valor?:null,$frete?:null,$obs,$uid]);
                $mapa_id = (int)$pdo->lastInsertId();
                audit($pdo,'otif_mapa','otif_mapas',$mapa_id,"Mapa #{$numero}");
                $_SESSION['toast'] = ['msg'=>"Mapa #{$numero} cadastrado!",'type'=>'success'];
            }
        } catch (PDOException $e) {
            // Erro de duplicidade ou outro erro de banco
            if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), 'UNIQUE') !== false) {
                $_SESSION['toast'] = ['msg'=>"❌ Erro: Mapa #{$numero} já existe no sistema!",'type'=>'error'];
            } else {
                $_SESSION['toast'] = ['msg'=>"❌ Erro ao salvar mapa: " . $e->getMessage(),'type'=>'error'];
            }
            header('Location: otif.php'); exit;
        }

        // ── REORDENAR PEDIDOS SEGUINDO ROTEIRIZAÇÃO HISTÓRICA ────
        // Antes de inserir, aplica a sequência de clientes da rota
        if ($rota_id) {
            try {
                // 1. Buscar sequência histórica de clientes para esta rota
                $seq_stmt = $pdo->prepare("
                    SELECT cliente_nome,
                           ROUND(SUM(posicao * frequencia) / SUM(frequencia), 2) AS posicao_media,
                           SUM(frequencia) AS total_aparicoes
                    FROM otif_cliente_posicao
                    WHERE rota_id = ?
                    GROUP BY cliente_nome
                    ORDER BY posicao_media ASC
                ");
                $seq_stmt->execute([$rota_id]);
                $sequencia_historica = $seq_stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($sequencia_historica)) {
                    // 2. Montar mapa de posição dos clientes
                    $pos_map = [];
                    foreach ($sequencia_historica as $idx => $item) {
                        $pos_map[$item['cliente_nome']] = $idx;
                    }

                    // 3. Reordenar pedidos conforme sequência histórica
                    $pedidos_arr_novo = [];
                    $pedidos_sem_historico = [];

                    foreach ($pedidos_arr as $np) {
                        $cli = $pedidos_enrich[$np]['cliente'] ?? null;
                        if ($cli && isset($pos_map[$cli])) {
                            // Cliente tem histórico, ordena pela posição
                            $pedidos_arr_novo[$pos_map[$cli]][] = $np;
                        } else {
                            // Cliente novo (sem histórico), vai no final
                            $pedidos_sem_historico[] = $np;
                        }
                    }

                    // 4. Flatten: combina clientes com histórico + novos clientes
                    $pedidos_arr_reordenado = [];
                    ksort($pedidos_arr_novo);
                    foreach ($pedidos_arr_novo as $pedidos_do_cliente) {
                        foreach ($pedidos_do_cliente as $np) {
                            $pedidos_arr_reordenado[] = $np;
                        }
                    }
                    // Adicionar clientes novos no final
                    foreach ($pedidos_sem_historico as $np) {
                        $pedidos_arr_reordenado[] = $np;
                    }

                    $pedidos_arr = $pedidos_arr_reordenado;
                }
            } catch (Throwable $e) {
                error_log("[reordenacao] Erro ao aplicar roteirização: " . $e->getMessage());
                // Se falhar, mantém a ordem original
            }
        }

        foreach ($pedidos_arr as $np) {
            if ($np === '') continue;
            $cli = $pedidos_enrich[$np]['cliente'] ?? null;
            $val = isset($pedidos_enrich[$np]['valor']) && $pedidos_enrich[$np]['valor'] !== null ? (float)$pedidos_enrich[$np]['valor'] : null;
            try {
                $pdo->prepare("INSERT INTO otif_mapa_pedidos (mapa_id,numero_pedido,cliente_nome,valor_pedido) VALUES (?,?,?,?)")->execute([$mapa_id,$np,$cli,$val]);
            } catch (Throwable $e) {
                $pdo->prepare("INSERT INTO otif_mapa_pedidos (mapa_id,numero_pedido) VALUES (?,?)")->execute([$mapa_id,$np]);
            }
        }

        // Reaplica divergências nos pedidos que ainda existem no mapa (mesmo nº de pedido)
        $upd_div = $pdo->prepare("UPDATE otif_mapa_pedidos SET tem_divergencia=1, motivo_id=?, obs_divergencia=? WHERE mapa_id=? AND numero_pedido=?");
        foreach ($pedidos_arr as $np) {
            if ($np === '' || !isset($preserve_div[$np])) {
                continue;
            }
            $div = $preserve_div[$np];
            $td = (int)($div['tem_divergencia'] ?? 0);
            $mid_mot = isset($div['motivo_id']) && $div['motivo_id'] !== null && $div['motivo_id'] !== '' ? (int)$div['motivo_id'] : null;
            $ob = trim((string)($div['obs_divergencia'] ?? ''));
            if (!$td && !$mid_mot && $ob === '') {
                continue;
            }
            $upd_div->execute([
                $mid_mot ?: null,
                $ob !== '' ? $ob : null,
                $mapa_id,
                $np,
            ]);
        }

        $cnt = count($pedidos_arr);
        // Resincroniza tabela agregada de divergências e totais (igual à lógica de salvar divergência por pedido)
        $pdo->prepare("DELETE FROM otif_mapa_divergencias WHERE mapa_id=?")->execute([$mapa_id]);
        $div_ins = $pdo->prepare("INSERT INTO otif_mapa_divergencias (mapa_id,motivo_id,motivo_outro,quantidade) VALUES (?,?,?,1)");
        $st_ped_div = $pdo->prepare("SELECT tem_divergencia, motivo_id, obs_divergencia FROM otif_mapa_pedidos WHERE mapa_id=?");
        $st_ped_div->execute([$mapa_id]);
        $ndiv = 0;
        foreach ($st_ped_div->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $td = (int)($row['tem_divergencia'] ?? 0);
            $mid_mot = isset($row['motivo_id']) && $row['motivo_id'] !== null && $row['motivo_id'] !== '' ? (int)$row['motivo_id'] : null;
            $ob = trim((string)($row['obs_divergencia'] ?? ''));
            if (!$td && !$mid_mot && $ob === '') {
                continue;
            }
            $ndiv++;
            if ($mid_mot) {
                $div_ins->execute([$mapa_id, $mid_mot, null]);
            } elseif ($ob !== '') {
                $div_ins->execute([$mapa_id, null, $ob]);
            }
        }
        $pdo->prepare("UPDATE otif_mapas SET total_entregas=?, total_divergencias=? WHERE id=?")->execute([$cnt, $ndiv, $mapa_id]);

        // ── Notificar vendedores que pedidos entraram no mapa ────
        try {
            // Buscar nome do motorista
            $motorista_name = '—';
            if ($motorista_id) {
                $mt_stmt = $pdo->prepare("SELECT nome FROM motoristas WHERE id=?");
                $mt_stmt->execute([$motorista_id]);
                $mt_row = $mt_stmt->fetch(PDO::FETCH_ASSOC);
                $motorista_name = $mt_row['nome'] ?? '—';
            }

            // Para cada pedido inserido, buscar vendedor e enviar notificação
            if (!empty($pedidos_arr)) {
                $placeholders = implode(',', array_fill(0, count($pedidos_arr), '?'));
                $vendor_stmt = $pdo->prepare("
                    SELECT DISTINCT numero_pedido, vendedor_id, status
                    FROM pedidos
                    WHERE numero_pedido IN ($placeholders)
                ");
                $vendor_stmt->execute($pedidos_arr);
                $vendors_data = $vendor_stmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($vendors_data as $vd) {
                    // Só notifica se o pedido está em agendamento
                    if (in_array($vd['status'], ['agendado_vendedor', 'agendado_expedicao']) && $vd['vendedor_id']) {
                        $msg = "Seu pedido #{$vd['numero_pedido']} entrou no mapa #{$numero} com motorista {$motorista_name}";
                        $pdo->prepare("INSERT INTO notificacoes (usuario_id, mensagem, pedido_id) VALUES (?, ?, (SELECT id FROM pedidos WHERE numero_pedido=? LIMIT 1))")
                            ->execute([$vd['vendedor_id'], $msg, $vd['numero_pedido']]);
                    }
                }
            }
        } catch (Throwable $e) {
            // Silenciosamente falha se não conseguir enviar notificação
            error_log("[otif_notificacao] " . $e->getMessage());
        }

        // ── Atualizar precedência de roteirização ─────────────────
        // Só processa se a rota foi informada e há pedidos com cliente
        if ($rota_id && !empty($pedidos_enrich)) {
            try {
                // Montar lista de clientes em ordem, deduplicated (primeira ocorrência)
                $clientes_seq = [];
                $seen_cli = [];
                foreach ($pedidos_arr as $np) {
                    $cli = trim($pedidos_enrich[$np]['cliente'] ?? '');
                    if ($cli === '' || in_array($cli, $seen_cli)) continue;
                    $seen_cli[]    = $cli;
                    $clientes_seq[] = $cli;
                }

                // Registrar frequência por rota
                $upsert_cr = $pdo->prepare("
                    INSERT INTO otif_cliente_rota (rota_id, cliente_nome, total_mapas, ultimo_mapa)
                    VALUES (?, ?, 1, ?)
                    ON DUPLICATE KEY UPDATE
                        total_mapas = total_mapas + 1,
                        ultimo_mapa = VALUES(ultimo_mapa)
                ");
                foreach ($clientes_seq as $cli) {
                    $upsert_cr->execute([$rota_id, $cli, $mapa_id]);
                }

                // ── Registrar POSIÇÃO de cada cliente na sequência ──
                // Nova lógica: rastrear em qual posição cada cliente aparece
                $upsert_pos = $pdo->prepare("
                    INSERT INTO otif_cliente_posicao (rota_id, cliente_nome, posicao, frequencia)
                    VALUES (?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE frequencia = frequencia + 1
                ");
                foreach ($clientes_seq as $pos => $cli) {
                    // Posição começa em 1, não em 0
                    $upsert_pos->execute([$rota_id, $cli, $pos + 1]);
                }

                // Registrar pares de precedência: para cada par (i, j) onde i < j,
                // cliente_a (posição i) precede cliente_b (posição j)
                $upsert_prec = $pdo->prepare("
                    INSERT INTO otif_precedencia (rota_id, cliente_a, cliente_b, contagem)
                    VALUES (?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE contagem = contagem + 1
                ");
                $n = count($clientes_seq);
                for ($i = 0; $i < $n; $i++) {
                    for ($j = $i + 1; $j < $n; $j++) {
                        $upsert_prec->execute([$rota_id, $clientes_seq[$i], $clientes_seq[$j]]);
                    }
                }
            } catch (Throwable $e) {
                error_log("[roteirizacao] " . $e->getMessage());
            }
        }

        header('Location: otif.php'); exit;
    }
}

// ── Salvar Divergências ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_diverg']) && $is_edit) {
    $mid = (int)($_POST['mapa_id'] ?? 0);
    if ($mid) {
        $pedido_ids = $_POST['pedido_id'] ?? [];
        $tem_div    = $_POST['tem_div']   ?? [];
        $motivo_ids = $_POST['motivo_id'] ?? [];
        $obs_div    = $_POST['obs_div']   ?? [];
        $pdo->prepare("DELETE FROM otif_mapa_divergencias WHERE mapa_id=?")->execute([$mid]);
        $ndiv = 0;
        $div_insert = $pdo->prepare("INSERT INTO otif_mapa_divergencias (mapa_id,motivo_id,motivo_outro,quantidade) VALUES (?,?,?,1)");
        foreach ($pedido_ids as $k => $pid) {
            $pid = (int)$pid; $td = isset($tem_div[$k]) ? 1 : 0;
            $mid_mot = (int)($motivo_ids[$k] ?? 0) ?: null; $ob = trim($obs_div[$k] ?? '');
            $pdo->prepare("UPDATE otif_mapa_pedidos SET tem_divergencia=?,obs_divergencia=?,motivo_id=? WHERE id=? AND mapa_id=?")
                ->execute([$td,$td?($ob?:null):null,$td?$mid_mot:null,$pid,$mid]);
            if ($td) { if ($mid_mot) $div_insert->execute([$mid,$mid_mot,null]); elseif ($ob) $div_insert->execute([$mid,null,$ob]); $ndiv++; }
        }
        $ntot_result = $pdo->prepare("SELECT COUNT(*) as cnt FROM otif_mapa_pedidos WHERE mapa_id=?");
        $ntot_result->execute([$mid]);
        $ntot = (int)$ntot_result->fetchColumn();
        $pdo->prepare("UPDATE otif_mapas SET total_divergencias=?,total_entregas=? WHERE id=?")->execute([$ndiv,$ntot,$mid]);
        audit($pdo,'otif_diverg','otif_mapas',$mid,"Divergências atualizadas");
        $_SESSION['toast'] = ['msg'=>'Divergências salvas.','type'=>'success'];
    }
    header('Location: otif.php'); exit;
}

// ── Filtros ──────────────────────────────────────────────────
// Se vem de um link direto com modal_detalhes, usar range de 30 dias
$modal_detalhes = (int)($_GET['modal_detalhes'] ?? 0);
$range = $_GET['range'] ?? ($modal_detalhes ? 'dad' : 'hoje');
$pesquisa_geral = isset($_GET['pesquisa_geral']) && $_GET['pesquisa_geral'] === '1';
switch ($range) {
    case 'hoje': $data_ini = $data_fim = date('Y-m-d'); break;
    case '7d':   $data_ini = date('Y-m-d', strtotime('-6 days')); $data_fim = date('Y-m-d'); break;
    case '15d':  $data_ini = date('Y-m-d', strtotime('-14 days')); $data_fim = date('Y-m-d'); break;
    case 'mes':  $data_ini = date('Y-m-01'); $data_fim = date('Y-m-d'); break;
    case 'dad':  $data_ini = date('Y-m-d', strtotime('-29 days')); $data_fim = date('Y-m-d'); break;
    default:     $data_ini = $_GET['ini'] ?? date('Y-m-d'); $data_fim = $_GET['fim'] ?? date('Y-m-d'); $range='custom';
}
$rota_f        = (int)($_GET['rota']   ?? 0);
$status_f      = $_GET['status']       ?? 'todos';
$busca         = trim($_GET['q']       ?? '');
$filtro_frete  = $_GET['filtro_frete'] ?? ''; // 'pago', 'nao_pago', ou vazio para todos
$filtro_motorista = (int)($_GET['filtro_motorista'] ?? 0);
$pag      = max(1,(int)($_GET['p'] ?? 1));
$por_pag  = 20; $offset = ($pag-1)*$por_pag;

// Ignora filtro de datas se a busca for por número de mapa (só dígitos)
$busca_ignora_data = $busca && preg_match('/^\d+$/', $busca);

$where  = ($pesquisa_geral && $busca) || $busca_ignora_data ? [] : ['m.data_entrega BETWEEN ? AND ?'];
$params = ($pesquisa_geral && $busca) || $busca_ignora_data ? [] : [$data_ini, $data_fim];
if ($rota_f)               { $where[] = "m.rota_id=?";   $params[] = $rota_f; }
if ($status_f !== 'todos') { $where[] = "m.status=?";    $params[] = $status_f; }
if ($busca)                { $where[] = "(m.numero_mapa LIKE ? OR rt.nome LIKE ?)"; $params[] = "%$busca%"; $params[] = "%$busca%"; }
// Filtro de frete pago/não pago
if ($filtro_frete === 'pago') {
    $where[] = "m.valor_frete IS NOT NULL AND m.valor_frete > 0";
} elseif ($filtro_frete === 'nao_pago') {
    $where[] = "(m.valor_frete IS NULL OR m.valor_frete = 0)";
}
// Filtro de motorista
if ($filtro_motorista > 0) {
    $where[] = "m.motorista_id=?";
    $params[] = $filtro_motorista;
}
$ws = implode(' AND ', $where);

$res_stmt = $pdo->prepare("SELECT COUNT(*) AS total_mapas, SUM(total_entregas) AS total_entregas, SUM(total_divergencias) AS total_diverg, SUM(total_entregas-total_divergencias) AS total_ok, SUM(CASE WHEN status='em_aberto' THEN 1 ELSE 0 END) AS em_aberto FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id WHERE $ws");
$res_stmt->execute($params); $res = $res_stmt->fetch();
$otif_pct = ($res['total_entregas']??0) > 0 ? round((($res['total_ok']??0)/($res['total_entregas']))*100,1) : 0;

$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id WHERE $ws");
$cnt_stmt->execute($params); $total_reg = (int)$cnt_stmt->fetchColumn();
$total_pag = max(1,ceil($total_reg/$por_pag));

$mapas_stmt = $pdo->prepare("SELECT m.*, rt.nome AS rota_nome, mt.nome AS motorista_nome, mt.placa AS motorista_placa, mt.peso_max_kg, u.nome AS criador_nome, (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id=m.id) AS qtd_pedidos, (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id=m.id AND (tem_divergencia=1 OR motivo_id IS NOT NULL OR NULLIF(TRIM(obs_divergencia),'') IS NOT NULL)) AS qtd_div_pedidos FROM otif_mapas m LEFT JOIN rotas rt ON m.rota_id=rt.id LEFT JOIN motoristas mt ON m.motorista_id=mt.id LEFT JOIN usuarios u ON m.usuario_id=u.id WHERE $ws ORDER BY m.data_entrega DESC, m.id DESC LIMIT $por_pag OFFSET $offset");
$mapas_stmt->execute($params); $mapas = $mapas_stmt->fetchAll();

try { $rotas_f   = $pdo->query("SELECT id, nome FROM rotas ORDER BY nome")->fetchAll(); } catch(Exception $e){$rotas_f=[];}
try { $motores_f = $pdo->query("SELECT id, nome, placa FROM motoristas WHERE ativo=1 ORDER BY nome")->fetchAll(); } catch(Exception $e){$motores_f=[];}
try { $motivos_f = $pdo->query("SELECT id, nome FROM otif_motivos_divergencia WHERE ativo=1 ORDER BY nome")->fetchAll(); } catch(Exception $e){$motivos_f=[];}

$mapa_div_id = (isset($_GET['divergencias']) && is_numeric($_GET['divergencias'])) ? (int)$_GET['divergencias'] : 0;
$qs_base = http_build_query(array_filter(['range'=>$range,'ini'=>($_GET['ini']??''),'fim'=>($_GET['fim']??''),'rota'=>$rota_f?:null,'status'=>$status_f!=='todos'?$status_f:null,'q'=>$busca?:null,'pesquisa_geral'=>$pesquisa_geral?'1':null,'filtro_frete'=>$filtro_frete?:null,'filtro_motorista'=>$filtro_motorista?:null]));
$modal_detalhes_payload = null;
if ($modal_detalhes > 0) {
    try {
        $mds = $pdo->prepare("
            SELECT
                m.*,
                rt.nome AS rota_nome,
                mt.nome AS motorista_nome,
                mt.placa AS motorista_placa,
                mt.peso_max_kg,
                u.nome AS criador_nome,
                (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id=m.id) AS qtd_pedidos,
                (SELECT COUNT(*) FROM otif_mapa_pedidos WHERE mapa_id=m.id AND (
                    tem_divergencia=1
                    OR motivo_id IS NOT NULL
                    OR NULLIF(TRIM(obs_divergencia),'') IS NOT NULL
                )) AS qtd_div_pedidos
            FROM otif_mapas m
            LEFT JOIN rotas rt ON m.rota_id=rt.id
            LEFT JOIN motoristas mt ON m.motorista_id=mt.id
            LEFT JOIN usuarios u ON m.usuario_id=u.id
            WHERE m.id=?
            LIMIT 1
        ");
        $mds->execute([$modal_detalhes]);
        $m = $mds->fetch(PDO::FETCH_ASSOC);
        if ($m) {
            $otif_m = ($m['total_entregas'] ?? 0) > 0
                ? round((($m['total_entregas'] - $m['total_divergencias']) / $m['total_entregas']) * 100, 1)
                : null;
            $pct_f = ($m['valor_total'] > 0 && $m['valor_frete'] > 0)
                ? round(($m['valor_frete'] / $m['valor_total']) * 100, 2)
                : null;
            $peso_pct = ($m['peso_max_kg'] > 0 && $m['peso_total_kg'] > 0)
                ? round(($m['peso_total_kg'] / $m['peso_max_kg']) * 100)
                : null;
            $modal_detalhes_payload = [
                'id' => (int)$m['id'],
                'numero_mapa' => $m['numero_mapa'],
                'status' => $m['status'],
                'rota' => $m['rota_nome'] ?? '—',
                'data_entrega' => date('d/m/Y', strtotime($m['data_entrega'])),
                'motorista' => $m['motorista_nome'] ?? '—',
                'placa' => $m['motorista_placa'] ?? '—',
                'peso' => $m['peso_total_kg'] ? number_format($m['peso_total_kg'], 0, ',', '.') . ' kg' : null,
                'peso_pct' => $peso_pct,
                'valor' => $m['valor_total'] ? 'R$ ' . number_format($m['valor_total'], 2, ',', '.') : null,
                'frete' => $m['valor_frete'] ? 'R$ ' . number_format($m['valor_frete'], 2, ',', '.') : null,
                'pct_frete' => $pct_f,
                'otif' => $otif_m,
                'obs' => $m['observacoes'] ?? null,
                'qtd_pedidos' => (int)($m['qtd_pedidos'] ?? 0),
                'qtd_div' => (int)($m['qtd_div_pedidos'] ?? 0),
                'criador' => $m['criador_nome'] ?? '—',
                'is_edit' => $is_edit,
                'is_admin' => $is_admin,
                'range' => $range,
                'data_ini' => $data_ini,
                'data_fim' => $data_fim,
            ];
        }
    } catch (Throwable $e) {
        $modal_detalhes_payload = null;
    }
}

include 'includes/header.php';
?>

<!-- ══ Cabeçalho ══════════════════════════════════════════════ -->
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
           target="_blank" class="bg-red-800 hover:bg-red-700 text-white px-3 py-2 rounded-xl text-sm font-bold transition flex items-center gap-2">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
        <?php endif; ?>
        <?php if ($is_edit): ?>
        <button onclick="document.getElementById('modal-import-pdf').classList.remove('hidden')"
                class="bg-blue-700 hover:bg-blue-600 text-white px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2 transition">
            <i class="fas fa-file-arrow-up"></i> Importar Mapa
        </button>
        <button onclick="document.getElementById('modal-novo-mapa').classList.remove('hidden')"
                class="btn-primary px-4 py-2 rounded-xl text-sm font-bold flex items-center gap-2">
            <i class="fas fa-plus"></i> Novo Mapa
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- ══ KPIs ══════════════════════════════════════════════════ -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
    <?php
    $otif_cor_cls = $otif_pct >= 95 ? 'text-emerald-400' : ($otif_pct >= 85 ? 'text-yellow-400' : 'text-red-400');
    foreach ([
        ['Mapas',$res['total_mapas']??0,'text-orange-400','fa-map'],
        ['Entregas',$res['total_entregas']??0,'text-blue-400','fa-box'],
        ['Divergências',$res['total_diverg']??0,'text-red-400','fa-triangle-exclamation'],
        ['OTIF',$otif_pct.'%',$otif_cor_cls,'fa-chart-line'],
    ] as [$lbl,$val,$cor,$ico]):
    ?>
    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 text-center">
        <i class="fas <?= $ico ?> text-xl <?= $cor ?> mb-1 block"></i>
        <p class="text-2xl font-black <?= $cor ?>"><?= $val ?></p>
        <p class="text-xs text-gray-500 mt-0.5"><?= $lbl ?></p>
    </div>
    <?php endforeach; ?>
</div>

<!-- ══ Filtros ════════════════════════════════════════════════ -->
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-4 mb-5 space-y-3">
    <div class="flex flex-wrap gap-2 items-center">
        <?php foreach (['hoje'=>'Hoje','7d'=>'7 dias','15d'=>'15 dias','mes'=>'Mês','dad'=>'30 dias'] as $r=>$rl): ?>
        <a href="?range=<?= $r ?>&rota=<?= $rota_f ?>&status=<?= $status_f ?>&q=<?= urlencode($busca) ?>&filtro_frete=<?= urlencode($filtro_frete) ?>&filtro_motorista=<?= $filtro_motorista ?>"
           class="px-3 py-1.5 rounded-full text-sm font-medium transition <?= $range===$r?'bg-[var(--primary)] text-black':'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <?= $rl ?>
        </a>
        <?php endforeach; ?>
        <?php
        $qs_pg = http_build_query(array_filter(['q'=>$busca?:null,'pesquisa_geral'=>'1','rota'=>$rota_f?:null,'status'=>$status_f!=='todos'?$status_f:null,'filtro_frete'=>$filtro_frete?:null,'filtro_motorista'=>$filtro_motorista?:null]));
        $qs_nm = http_build_query(array_filter(['range'=>'hoje','q'=>$busca?:null,'rota'=>$rota_f?:null,'status'=>$status_f!=='todos'?$status_f:null,'filtro_frete'=>$filtro_frete?:null,'filtro_motorista'=>$filtro_motorista?:null]));
        ?>
        <a href="?<?= $pesquisa_geral ? $qs_nm : $qs_pg ?>"
           class="px-3 py-1.5 rounded-full text-sm font-medium transition flex items-center gap-1 <?= $pesquisa_geral?'bg-red-600 hover:bg-red-700 text-white':'bg-gray-700 hover:bg-gray-600 text-gray-300' ?>">
            <i class="fas <?= $pesquisa_geral?'fa-xmark':'fa-magnifying-glass' ?>"></i> <?= $pesquisa_geral?'Sem Filtro':'Pesquisa Geral' ?>
        </a>
    </div>
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <?php if ($pesquisa_geral): ?><input type="hidden" name="pesquisa_geral" value="1">
        <?php else: ?><input type="hidden" name="range" value="custom"><?php endif; ?>
        <input type="date" name="ini" value="<?= $data_ini ?>" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none <?= $pesquisa_geral?'hidden':'' ?>">
        <input type="date" name="fim" value="<?= $data_fim ?>" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none <?= $pesquisa_geral?'hidden':'' ?>">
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
        <select name="filtro_motorista" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todos os motoristas</option>
            <?php foreach ($motores_f as $m): ?>
            <option value="<?= $m['id'] ?>" <?= $filtro_motorista==$m['id']?'selected':'' ?>><?= htmlspecialchars($m['nome']) ?> (<?= htmlspecialchars($m['placa']) ?>)</option>
            <?php endforeach; ?>
        </select>
        <select name="filtro_frete" class="px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
            <option value="">Todos os fretes</option>
            <option value="pago" <?= $filtro_frete==='pago'?'selected':'' ?>>Frete Pago</option>
            <option value="nao_pago" <?= $filtro_frete==='nao_pago'?'selected':'' ?>>Sem Frete</option>
        </select>
        <div class="relative flex-1 min-w-[150px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
            <input type="text" name="q" value="<?= htmlspecialchars($busca) ?>"
                   placeholder="<?= $pesquisa_geral?'Buscar em todos os mapas...':'Nº mapa ou rota' ?>"
                   class="w-full pl-9 pr-4 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
        </div>
        <button type="submit" class="btn-primary px-4 py-2 rounded-xl text-sm font-bold"><i class="fas fa-filter mr-1"></i>Filtrar</button>
        <a href="otif.php" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded-xl text-sm font-bold transition"><i class="fas fa-xmark mr-1"></i>Limpar</a>
    </form>
</div>

<!-- ══ Grid de Cards ══════════════════════════════════════════ -->
<?php if (empty($mapas)): ?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl p-16 text-center text-gray-500">
    <i class="fas fa-map text-5xl mb-3 block"></i>
    Nenhum mapa encontrado<?= $range==='hoje'?' para hoje':' no período' ?>.
</div>
<?php else: ?>
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
<?php foreach ($mapas as $m):
    $otif_m   = ($m['total_entregas']??0)>0 ? round((($m['total_entregas']-$m['total_divergencias'])/$m['total_entregas'])*100,1) : null;
    $pct_f    = ($m['valor_total']>0&&$m['valor_frete']>0) ? round(($m['valor_frete']/$m['valor_total'])*100,2) : null;
    $frete_cor= $pct_f===null?'text-gray-600':($pct_f>4?'text-red-400':($pct_f>3?'text-yellow-400':'text-emerald-400'));
    $otif_cor = $otif_m===null?'text-gray-500':($otif_m>=95?'text-emerald-400':($otif_m>=85?'text-yellow-400':'text-red-400'));
    $peso_pct = ($m['peso_max_kg']>0&&$m['peso_total_kg']>0) ? round(($m['peso_total_kg']/$m['peso_max_kg'])*100) : null;
    $qtd_div_real = max((int)($m['qtd_div_pedidos'] ?? 0), (int)($m['total_divergencias'] ?? 0));
    $has_div  = $qtd_div_real > 0;
    $md = json_encode([
        'id'=>$m['id'],'numero_mapa'=>$m['numero_mapa'],'status'=>$m['status'],
        'rota'=>$m['rota_nome']??'—','data_entrega'=>date('d/m/Y',strtotime($m['data_entrega'])),
        'motorista'=>$m['motorista_nome']??'—','placa'=>$m['motorista_placa']??'—',
        'peso'=>$m['peso_total_kg']?number_format($m['peso_total_kg'],0,',','.') . ' kg':null,
        'peso_pct'=>$peso_pct,
        'valor'=>$m['valor_total']?'R$ '.number_format($m['valor_total'],2,',','.'):null,
        'frete'=>$m['valor_frete']?'R$ '.number_format($m['valor_frete'],2,',','.'):null,
        'pct_frete'=>$pct_f,'otif'=>$otif_m,'obs'=>$m['observacoes']??null,
        'qtd_pedidos'=>(int)($m['qtd_pedidos']??0),'qtd_div'=>$qtd_div_real,
        'criador'=>$m['criador_nome']??'—','is_edit'=>$is_edit,'is_admin'=>$is_admin,
        'range'=>$range,'data_ini'=>$data_ini,'data_fim'=>$data_fim,
    ], JSON_HEX_APOS|JSON_HEX_QUOT);
?>
<div class="bg-gray-800 border border-gray-700 rounded-2xl overflow-hidden hover:border-[var(--primary)]/60 transition-all cursor-pointer group flex flex-col"
     onclick='abrirDetalhe(<?= $md ?>)'>

    <!-- Topo: número + badges + OTIF -->
    <div class="p-4 pb-3 flex items-start justify-between gap-2">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-lg font-black text-white group-hover:text-[var(--primary)] transition">#<?= htmlspecialchars($m['numero_mapa']) ?></span>
            <?php if ($m['status']==='finalizado'): ?>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border bg-green-900/50 text-green-400 border-green-700">✅ Finalizado</span>
            <?php else: ?>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border bg-blue-900/50 text-blue-400 border-blue-700">🔵 Em Aberto</span>
            <?php endif; ?>
            <?php if ($has_div): ?>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border bg-red-900/40 text-red-400 border-red-800">
                <i class="fas fa-triangle-exclamation mr-0.5"></i><?= $qtd_div_real ?> div.
            </span>
            <?php endif; ?>
        </div>
        <?php if ($otif_m!==null): ?>
        <div class="text-right flex-shrink-0">
            <p class="text-xl font-black <?= $otif_cor ?>"><?= $otif_m ?>%</p>
            <p class="text-[10px] text-gray-600 -mt-0.5">OTIF</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Infos: data, rota, motorista -->
    <div class="px-4 space-y-1.5 text-sm flex-1">
        <div class="flex items-center gap-2 text-gray-400">
            <i class="fas fa-calendar-day w-4 text-gray-600 text-xs"></i>
            <span><?= date('d/m/Y',strtotime($m['data_entrega'])) ?></span>
        </div>
        <?php if ($m['rota_nome']): ?>
        <div class="flex items-center gap-2 text-gray-400">
            <i class="fas fa-route w-4 text-gray-600 text-xs"></i>
            <span class="truncate"><?= htmlspecialchars($m['rota_nome']) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($m['motorista_nome']): ?>
        <div class="flex items-center gap-2 text-gray-400">
            <i class="fas fa-user w-4 text-gray-600 text-xs"></i>
            <span class="truncate flex-1"><?= htmlspecialchars($m['motorista_nome']) ?></span>
            <span class="font-mono text-xs text-gray-600"><?= htmlspecialchars($m['motorista_placa']??'') ?></span>
        </div>
        <?php endif; ?>
    </div>

    <!-- Métricas -->
    <div class="px-4 py-3 mt-3 grid grid-cols-2 gap-x-3 gap-y-1 text-xs border-t border-gray-700/60">
        <?php if (($m['qtd_pedidos']??0)>0): ?>
        <div class="flex items-center gap-1.5 text-gray-500"><i class="fas fa-boxes-stacked text-gray-700"></i><span><?= $m['qtd_pedidos'] ?> pedidos</span></div>
        <?php endif; ?>
        <?php if ($m['peso_total_kg']): ?>
        <div class="flex items-center gap-1.5 <?= $peso_pct!==null&&$peso_pct>100?'text-red-400':'text-gray-500' ?>"><i class="fas fa-weight-hanging text-gray-700"></i><span><?= number_format($m['peso_total_kg'],0,',','.') ?> kg<?= $peso_pct!==null?' ('.$peso_pct.'%)':'' ?></span></div>
        <?php endif; ?>
        <?php if ($m['valor_total']): ?>
        <div class="flex items-center gap-1.5 text-gray-500"><i class="fas fa-dollar-sign text-gray-700"></i><span>R$ <?= number_format($m['valor_total'],0,',','.') ?></span></div>
        <?php endif; ?>
        <?php if ($pct_f!==null): ?>
        <div class="flex items-center gap-1.5 font-semibold <?= $frete_cor ?>"><i class="fas fa-truck text-gray-700"></i><span><?= $pct_f ?>% frete<?= $pct_f>4?' ⚠️':'' ?></span></div>
        <?php endif; ?>
    </div>

    <!-- Barra OTIF -->
    <?php if ($otif_m!==null): ?>
    <div class="h-1 w-full bg-gray-700/50">
        <div class="h-1 <?= $otif_m>=95?'bg-emerald-500':($otif_m>=85?'bg-yellow-500':'bg-red-500') ?>" style="width:<?= $otif_m ?>%"></div>
    </div>
    <?php endif; ?>

    <!-- Ações -->
    <?php if ($is_edit): ?>
    <div class="px-4 py-2.5 border-t border-gray-700/60 flex gap-2" onclick="event.stopPropagation()">
        <button onclick="abrirDivModal(<?= $m['id'] ?>)"
                class="flex-1 bg-orange-900/50 hover:bg-orange-700 text-orange-400 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1">
            <i class="fas fa-triangle-exclamation"></i> Divergências
        </button>
        <?php if ($m['status']==='em_aberto'): ?>
        <form method="POST" class="inline" onsubmit="return confirm('Finalizar este mapa?')">
            <input type="hidden" name="finalizar_mapa" value="1"><input type="hidden" name="mapa_id" value="<?= $m['id'] ?>">
            <button class="bg-green-900/50 hover:bg-green-700 text-green-400 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold transition" title="Finalizar"><i class="fas fa-check"></i></button>
        </form>
        <?php endif; ?>
        <a href="?editar=<?= $m['id'] ?>&range=<?= $range ?>&ini=<?= $data_ini ?>&fim=<?= $data_fim ?>"
           class="bg-gray-700/60 hover:bg-gray-600 text-gray-400 px-3 py-1.5 rounded-lg text-xs font-bold transition" title="Editar">
            <i class="fas fa-pen-to-square"></i>
        </a>
        <?php if ($is_admin): ?>
        <form method="POST" class="inline" onsubmit="return confirm('Excluir permanentemente?')">
            <input type="hidden" name="excluir_mapa" value="1"><input type="hidden" name="mapa_id" value="<?= $m['id'] ?>">
            <button class="bg-red-900/40 hover:bg-red-800 text-red-500 px-3 py-1.5 rounded-lg text-xs font-bold transition" title="Excluir"><i class="fas fa-trash"></i></button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
</div>

<?php if ($total_pag>1): ?>
<div class="flex justify-center items-center gap-2 mt-6">
    <?php if ($pag>1): ?><a href="?<?= $qs_base ?>&p=<?= $pag-1 ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
    <span class="text-sm text-gray-400">Página <?= $pag ?> de <?= $total_pag ?></span>
    <?php if ($pag<$total_pag): ?><a href="?<?= $qs_base ?>&p=<?= $pag+1 ?>" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-xl text-sm"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- ══ MODAL: Detalhes + 3 Tabs ══════════════════════════════ -->
<div id="modal-detalhe" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" style="background:rgba(0,0,0,.82)">
<div class="bg-gray-900 border border-gray-700 rounded-2xl w-full max-w-2xl shadow-2xl flex flex-col" style="max-height:90vh">

    <!-- Header -->
    <div class="flex items-center gap-3 px-5 py-4 border-b border-gray-700 flex-shrink-0">
        <h2 class="text-xl font-black text-[var(--primary)]" id="det-titulo">Mapa #—</h2>
        <span id="det-status-badge"></span><span id="det-otif-badge"></span>
        <button onclick="fecharDetalhe()" class="ml-auto text-gray-500 hover:text-white text-xl transition"><i class="fas fa-xmark"></i></button>
    </div>

    <!-- Tabs -->
    <div class="flex border-b border-gray-700 flex-shrink-0 text-xs font-bold">
        <button id="tab-btn-info"    onclick="detTab('info')"    class="flex-1 py-3 transition border-b-2 border-[var(--primary)] text-[var(--primary)]"><i class="fas fa-info-circle mr-1"></i>Detalhes</button>
        <button id="tab-btn-pedidos" onclick="detTab('pedidos')" class="flex-1 py-3 transition border-b-2 border-transparent text-gray-500 hover:text-gray-300"><i class="fas fa-boxes-stacked mr-1"></i>Pedidos <span id="tab-ped-count" class="text-gray-600 ml-0.5"></span></button>
        <button id="tab-btn-diverg"  onclick="detTab('diverg')"  class="flex-1 py-3 transition border-b-2 border-transparent text-gray-500 hover:text-gray-300"><i class="fas fa-triangle-exclamation mr-1"></i>Divergências <span id="tab-div-count" class="text-gray-600 ml-0.5"></span></button>
    </div>

    <!-- Tab: Detalhes -->
    <div id="tab-info" class="p-5 space-y-4 overflow-y-auto flex-1">
        <div class="grid grid-cols-3 gap-3 text-center">
            <div class="bg-gray-800 rounded-xl p-3"><p class="text-2xl font-black text-blue-400" id="det-kpi-total">—</p><p class="text-xs text-gray-600 mt-0.5">Pedidos</p></div>
            <div class="bg-gray-800 rounded-xl p-3"><p class="text-2xl font-black text-red-400"  id="det-kpi-div">—</p><p class="text-xs text-gray-600 mt-0.5">Divergências</p></div>
            <div class="bg-gray-800 rounded-xl p-3"><p class="text-2xl font-black text-emerald-400" id="det-kpi-ok">—</p><p class="text-xs text-gray-600 mt-0.5">OK</p></div>
        </div>
        <div id="det-otif-bar-wrap" class="hidden">
            <div class="flex justify-between text-xs text-gray-500 mb-1.5"><span>OTIF</span><span id="det-otif-pct-txt" class="font-bold"></span></div>
            <div class="w-full h-2.5 bg-gray-700 rounded-full overflow-hidden"><div id="det-otif-bar" class="h-2.5 rounded-full transition-all duration-700" style="width:0%"></div></div>
        </div>
        <div class="space-y-2 text-sm">
            <div class="bg-gray-800/60 rounded-xl px-4 py-2.5 flex justify-between"><span class="text-gray-500 flex items-center gap-1.5"><i class="fas fa-calendar-day text-xs w-4"></i>Data Entrega</span><span class="font-semibold text-white" id="det-data"></span></div>
            <div id="det-rota-row"  class="bg-gray-800/60 rounded-xl px-4 py-2.5 flex justify-between hidden"><span class="text-gray-500 flex items-center gap-1.5"><i class="fas fa-route text-xs w-4"></i>Rota</span><span class="font-semibold text-white" id="det-rota"></span></div>
            <div id="det-motor-row" class="bg-gray-800/60 rounded-xl px-4 py-2.5 flex justify-between hidden"><span class="text-gray-500 flex items-center gap-1.5"><i class="fas fa-user text-xs w-4"></i>Motorista</span><span class="font-semibold text-white text-right" id="det-motorista"></span></div>
            <div class="grid grid-cols-2 gap-2">
                <div id="det-peso-row"  class="bg-gray-800/60 rounded-xl px-4 py-2.5 hidden"><p class="text-gray-500 text-xs flex items-center gap-1"><i class="fas fa-weight-hanging text-xs"></i>Peso</p><p class="font-semibold mt-0.5" id="det-peso"></p></div>
                <div id="det-valor-row" class="bg-gray-800/60 rounded-xl px-4 py-2.5 hidden"><p class="text-gray-500 text-xs flex items-center gap-1"><i class="fas fa-dollar-sign text-xs"></i>Valor Total</p><p class="font-semibold text-white mt-0.5" id="det-valor"></p></div>
            </div>
            <div id="det-frete-row" class="bg-gray-800/60 rounded-xl px-4 py-2.5 flex justify-between hidden"><span class="text-gray-500 flex items-center gap-1.5"><i class="fas fa-truck text-xs w-4"></i>Frete</span><span class="font-semibold" id="det-frete"></span></div>
        </div>
        <div id="det-obs-row" class="hidden bg-yellow-900/20 border border-yellow-800/50 rounded-xl px-4 py-2.5 text-sm text-yellow-300"><i class="fas fa-note-sticky mr-1.5 text-yellow-600 text-xs"></i><span id="det-obs"></span></div>
        <p class="text-xs text-gray-700 text-right" id="det-criador"></p>
    </div>

    <!-- Tab: Pedidos -->
    <div id="tab-pedidos" class="hidden overflow-y-auto flex-1">
        <div id="det-ped-lista" class="space-y-0">
            <div class="flex items-center gap-2 text-gray-500 text-sm p-4"><div class="w-4 h-4 border-2 border-gray-600 border-t-[var(--primary)] rounded-full animate-spin"></div> Carregando...</div>
        </div>
    </div>

    <!-- Tab: Divergências -->
    <div id="tab-diverg" class="hidden flex-1 flex flex-col" style="min-height:0">
        <div id="det-div-lista" class="overflow-y-auto flex-1 p-4 space-y-2"></div>
        <div id="det-div-footer" class="hidden px-4 py-3 border-t border-gray-700 flex gap-3 flex-shrink-0">
            <button onclick="salvarDiverg()" class="flex-1 bg-orange-700 hover:bg-orange-600 text-white py-2.5 rounded-xl font-bold text-sm transition"><i class="fas fa-check mr-1"></i>Salvar Divergências</button>
            <button onclick="detTab('info')" class="bg-gray-700 hover:bg-gray-600 px-5 py-2.5 rounded-xl text-sm transition">Cancelar</button>
        </div>
    </div>

    <!-- Footer ações -->
    <div class="px-5 py-3 border-t border-gray-700 flex gap-2 flex-wrap flex-shrink-0" id="det-actions"></div>
</div>
</div>

<!-- Form hidden para divergências -->
<form id="form-div-submit" method="POST" class="hidden">
    <input type="hidden" name="salvar_diverg" value="1">
    <input type="hidden" name="mapa_id" id="fds-mapa-id">
    <div id="fds-campos"></div>
</form>

<?php if ($is_edit): ?>
<!-- ══ MODAL: Novo/Editar Mapa ════════════════════════════════ -->
<div id="modal-novo-mapa" class="fixed inset-0 z-50 <?= $mapa_edit?'':'hidden' ?> flex items-center justify-center p-4" style="background:rgba(0,0,0,.75)">
<div class="bg-gray-900 border border-gray-700 rounded-2xl w-full max-w-2xl shadow-2xl max-h-[92vh] overflow-y-auto">
    <div class="sticky top-0 bg-gray-900 flex justify-between items-center p-5 border-b border-gray-700 z-10">
        <h2 class="text-lg font-bold text-[var(--primary)]"><i class="fas fa-<?= $mapa_edit?'pen-to-square':'plus' ?> mr-2"></i><?= $mapa_edit?'Editar Mapa #'.htmlspecialchars($mapa_edit['numero_mapa']):'Novo Mapa' ?></h2>
        <button onclick="document.getElementById('modal-novo-mapa').classList.add('hidden')" class="text-gray-500 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
    </div>
    <form method="POST" class="p-5 space-y-4">
        <input type="hidden" name="salvar_mapa" value="1"><input type="hidden" name="id_edit" value="<?= $mapa_edit['id']??0 ?>">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-xs text-gray-400 mb-1">Nº do Mapa *</label><input type="text" name="numero_mapa" required value="<?= htmlspecialchars($mapa_edit['numero_mapa']??'') ?>" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
            <div><label class="block text-xs text-gray-400 mb-1">Data de Entrega *</label><input type="date" name="data_entrega" required value="<?= $mapa_edit['data_entrega']??date('Y-m-d') ?>" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
            <div><label class="block text-xs text-gray-400 mb-1">Rota</label>
                <select name="rota_id" id="campo-rota" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                    <option value="">— Selecione —</option>
                    <?php foreach ($rotas_f as $r): ?><option value="<?= $r['id'] ?>" <?= ($mapa_edit['rota_id']??0)==$r['id']?'selected':'' ?>><?= htmlspecialchars($r['nome']) ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="block text-xs text-gray-400 mb-1">Motorista</label>
                <select name="motorista_id" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                    <option value="">— Selecione —</option>
                    <?php foreach ($motores_f as $mt): ?><option value="<?= $mt['id'] ?>" <?= ($mapa_edit['motorista_id']??0)==$mt['id']?'selected':'' ?>><?= htmlspecialchars($mt['nome']) ?> · <?= htmlspecialchars($mt['placa']) ?></option><?php endforeach; ?>
                </select></div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div><label class="block text-xs text-gray-400 mb-1">Peso Total (kg)</label><input type="number" name="peso_total_kg" step="0.01" min="0" value="<?= $mapa_edit['peso_total_kg']??'' ?>" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none" oninput="calcFrete()"></div>
            <div><label class="block text-xs text-gray-400 mb-1">Valor Total (R$)</label><input type="number" name="valor_total" id="campo-valor-total" step="0.01" min="0" value="<?= $mapa_edit['valor_total']??'' ?>" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none" oninput="calcFrete()"></div>
            <div><label class="block text-xs text-gray-400 mb-1">Valor Frete (R$)</label><input type="number" name="valor_frete" id="campo-valor-frete" step="0.01" min="0" value="<?= $mapa_edit['valor_frete']??'' ?>" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none" oninput="calcFrete()"></div>
        </div>
        <div id="pct-frete-line" class="text-xs hidden">Frete: <strong id="pct-frete-val"></strong> <span id="pct-frete-label"></span></div>
        <!-- Tabela de pedidos com cliente e valor -->
        <div>
            <div class="flex justify-between items-center mb-2">
                <label class="text-xs text-gray-400 font-semibold">Pedidos
                    <span class="text-gray-600 font-normal ml-1">(nº do pedido · cliente · valor)</span>
                </label>
                <button type="button" onclick="pedAddRow()"
                        class="bg-blue-700 hover:bg-blue-600 text-white px-2.5 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1">
                    <i class="fas fa-plus"></i> Linha
                </button>
            </div>
            <div class="bg-gray-800 rounded-xl border border-gray-700 overflow-hidden">
                <div class="grid gap-0 text-xs text-gray-500 px-3 py-1.5 border-b border-gray-700 bg-gray-900"
                     style="grid-template-columns:6rem 1fr 7.5rem 1.75rem">
                    <span>Nº Pedido</span><span>Cliente</span><span class="text-right">Valor (R$)</span><span></span>
                </div>
                <div id="ped-rows" class="divide-y divide-gray-700/40 max-h-56 overflow-y-auto">
                    <?php if ($pedidos_edit): foreach ($pedidos_edit as $pe_row): ?>
                    <div class="grid items-center gap-1 px-2 py-1.5 ped-row"
                         style="grid-template-columns:6rem 1fr 7.5rem 1.75rem">
                        <input type="text" placeholder="439329"
                               value="<?= htmlspecialchars($pe_row['numero_pedido']) ?>"
                               class="ped-num bg-gray-700 rounded-lg px-2 py-1 text-sm font-mono border border-gray-600 focus:border-[var(--primary)] focus:outline-none w-full">
                        <input type="text" placeholder="Nome do cliente"
                               value="<?= htmlspecialchars($pe_row['cliente_nome'] ?? '') ?>"
                               class="ped-cli bg-gray-700 rounded-lg px-2 py-1 text-xs border border-gray-600 focus:border-blue-500 focus:outline-none w-full">
                        <input type="number" placeholder="0,00" step="0.01" min="0"
                               value="<?= $pe_row['valor_pedido'] ?? '' ?>"
                               class="ped-val bg-gray-700 rounded-lg px-2 py-1 text-sm border border-gray-600 focus:border-emerald-500 focus:outline-none w-full text-right"
                               oninput="pedSomaAtualizar()">
                        <button type="button" onclick="pedRemRow(this)"
                                class="text-gray-600 hover:text-red-400 transition flex items-center justify-center h-7 w-7">
                            <i class="fas fa-xmark text-xs"></i>
                        </button>
                    </div>
                    <?php endforeach; else: ?>
                    <div class="grid items-center gap-1 px-2 py-1.5 ped-row"
                         style="grid-template-columns:6rem 1fr 7.5rem 1.75rem">
                        <input type="text" placeholder="439329"
                               class="ped-num bg-gray-700 rounded-lg px-2 py-1 text-sm font-mono border border-gray-600 focus:border-[var(--primary)] focus:outline-none w-full">
                        <input type="text" placeholder="Nome do cliente"
                               class="ped-cli bg-gray-700 rounded-lg px-2 py-1 text-xs border border-gray-600 focus:border-blue-500 focus:outline-none w-full">
                        <input type="number" placeholder="0,00" step="0.01" min="0"
                               class="ped-val bg-gray-700 rounded-lg px-2 py-1 text-sm border border-gray-600 focus:border-emerald-500 focus:outline-none w-full text-right"
                               oninput="pedSomaAtualizar()">
                        <button type="button" onclick="pedRemRow(this)"
                                class="text-gray-600 hover:text-red-400 transition flex items-center justify-center h-7 w-7">
                            <i class="fas fa-xmark text-xs"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="px-3 py-2 border-t border-gray-700 flex justify-between items-center bg-gray-900/50 text-xs">
                    <span class="text-gray-600"><span id="ped-count">0</span> pedido(s)</span>
                    <span class="text-emerald-400 font-bold">Total: R$ <span id="ped-soma">0,00</span></span>
                </div>
            </div>
            <!-- Campos ocultos enviados ao PHP -->
            <input type="hidden" name="pedidos_lista" id="ped-hidden-lista">
            <input type="hidden" name="pedidos_json"  id="ped-hidden-json">
        </div>
        <div><label class="block text-xs text-gray-400 mb-1">Observações</label><textarea name="observacoes" rows="2" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"><?= htmlspecialchars($mapa_edit['observacoes']??'') ?></textarea></div>
        <div class="flex gap-3 pt-1">
            <button type="submit" class="flex-1 btn-primary py-2.5 rounded-xl font-bold text-sm"><i class="fas fa-check mr-1"></i><?= $mapa_edit?'Salvar':'Cadastrar Mapa' ?></button>
            <button type="button" onclick="document.getElementById('modal-novo-mapa').classList.add('hidden')" class="flex-1 bg-gray-700 hover:bg-gray-600 py-2.5 rounded-xl font-bold text-sm transition">Cancelar</button>
        </div>
    </form>
</div>
</div>

<!-- ══ MODAL: Importar Mapa (CSV ou PDF) ════════════════════ -->
<div id="modal-import-pdf" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" style="background:rgba(0,0,0,.82)">
<div class="bg-gray-900 border border-blue-800 rounded-2xl w-full max-w-2xl shadow-2xl max-h-[92vh] overflow-y-auto">
    <div class="sticky top-0 bg-gray-900 flex justify-between items-center p-5 border-b border-gray-700 z-10 rounded-t-2xl">
        <h2 class="text-lg font-bold text-blue-400 flex items-center gap-2"><i class="fas fa-file-arrow-up"></i> Importar Mapa</h2>
        <button onclick="impFechar()" class="text-gray-500 hover:text-white text-xl"><i class="fas fa-xmark"></i></button>
    </div>
    <!-- Step 1: Upload -->
    <div id="imp-step-upload" class="p-5 space-y-4">
        <div class="grid grid-cols-2 gap-3 text-xs text-center">
            <div class="bg-emerald-950/40 border border-emerald-800 rounded-xl p-3">
                <i class="fas fa-table text-emerald-400 text-xl mb-1 block"></i>
                <p class="text-emerald-300 font-bold">CSV recomendado</p>
                <p class="text-gray-500 mt-0.5">Exportar do NL Gestão como CSV. Extração 100% precisa.</p>
            </div>
            <div class="bg-blue-950/30 border border-blue-900 rounded-xl p-3">
                <i class="fas fa-file-pdf text-blue-400 text-xl mb-1 block"></i>
                <p class="text-blue-300 font-bold">PDF também aceito</p>
                <p class="text-gray-500 mt-0.5">Relatório pe_rel_mapa. Valores por pedido não disponíveis.</p>
            </div>
        </div>
        <label id="imp-dropzone" class="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-blue-800 rounded-2xl cursor-pointer bg-blue-950/20 hover:bg-blue-950/40 transition group">
            <i class="fas fa-cloud-arrow-up text-3xl text-blue-600 group-hover:text-blue-400 mb-2 transition"></i>
            <span class="text-sm text-gray-400 group-hover:text-gray-200 transition">Clique ou arraste o arquivo aqui</span>
            <span class="text-xs text-gray-600 mt-1" id="imp-file-name">CSV ou PDF</span>
            <input type="file" id="imp-file-input" accept=".csv,.pdf,application/pdf,text/csv" class="hidden">
        </label>
        <div id="imp-erro" class="hidden bg-red-900/40 border border-red-700 rounded-xl px-4 py-3 text-sm text-red-300"></div>
        <button id="imp-btn-extrair" onclick="impExtrair()" disabled class="w-full btn-primary py-2.5 rounded-xl font-bold text-sm opacity-40 cursor-not-allowed transition">
            <i class="fas fa-magnifying-glass mr-2"></i> Extrair Dados
        </button>
    </div>
    <!-- Step 2: Loading -->
    <div id="imp-step-loading" class="hidden p-12 flex flex-col items-center gap-4">
        <div class="w-12 h-12 border-4 border-blue-600 border-t-transparent rounded-full animate-spin"></div>
        <p class="text-gray-400 text-sm" id="imp-loading-msg">Lendo arquivo...</p>
    </div>
    <!-- Step 3: Preview -->
    <div id="imp-step-preview" class="hidden p-5 space-y-4">
        <div id="imp-aviso-pdf" class="hidden bg-yellow-950/40 border border-yellow-800 rounded-xl px-4 py-2 text-xs text-yellow-400 flex items-center gap-2">
            <i class="fas fa-triangle-exclamation text-base flex-shrink-0"></i>
            <span>Arquivo PDF: valores individuais dos pedidos não disponíveis. Use o CSV para importação completa.</span>
        </div>
        <div class="bg-blue-950/30 border border-blue-900 rounded-xl px-4 py-2 text-xs text-blue-400 flex items-center gap-2">
            <i class="fas fa-circle-check text-base"></i><span>Dados extraídos. Confira e ajuste antes de cadastrar.</span>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-xs text-gray-400 mb-1">Nº do Mapa *</label><input type="text" id="imp-f-numero" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm font-mono focus:border-[var(--primary)] focus:outline-none"></div>
            <div><label class="block text-xs text-gray-400 mb-1">Data de Entrega *</label><input type="date" id="imp-f-data-mapa" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs text-gray-400 mb-1">Rota <span id="imp-rota-hint" class="text-gray-600 font-normal ml-1"></span></label>
                <select id="imp-f-rota" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                    <option value="">— Selecione a rota cadastrada —</option>
                    <?php foreach ($rotas_f as $r): ?>
                    <option value="<?= $r['id'] ?>" data-nome="<?= htmlspecialchars(strtoupper($r['nome'])) ?>" data-cod="<?= htmlspecialchars(preg_match('/^(\d+)/',$r['nome'],$mm)?$mm[1]:'') ?>"><?= htmlspecialchars($r['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div>
            <label class="block text-xs text-gray-400 mb-1">Motorista <span id="imp-motor-hint" class="text-gray-600 font-normal ml-1"></span></label>
            <select id="imp-f-motorista" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none">
                <option value="">— Selecione o motorista —</option>
                <?php foreach ($motores_f as $mt): ?>
                <option value="<?= $mt['id'] ?>" data-nome="<?= htmlspecialchars(strtoupper($mt['nome'])) ?>"><?= htmlspecialchars($mt['nome']) ?> · <?= htmlspecialchars($mt['placa']) ?></option>
                <?php endforeach; ?>
            </select>
            <p id="imp-motor-match" class="text-xs mt-1 hidden"></p>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-xs text-gray-400 mb-1">Peso Total (kg)</label><input type="number" id="imp-f-peso" step="0.01" min="0" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
            <div><label class="block text-xs text-gray-400 mb-1">Valor Total (R$)</label><input type="number" id="imp-f-valor" step="0.01" min="0" class="w-full px-3 py-2 bg-gray-700 rounded-xl border border-gray-600 text-sm focus:border-[var(--primary)] focus:outline-none"></div>
        </div>
        <div>
            <label class="block text-xs text-gray-400 mb-1">Pedidos extraídos <span id="imp-ped-count" class="text-blue-400 font-bold ml-1"></span></label>
            <div id="imp-ped-preview" class="bg-gray-800 rounded-xl divide-y divide-gray-700/50 max-h-48 overflow-y-auto text-xs"></div>
            <p class="text-xs text-gray-600 mt-1">Pedidos com cliente e valor serão vinculados automaticamente.</p>
        </div>
        <div id="imp-cli-wrap">
            <label class="block text-xs text-gray-400 mb-1">Clientes identificados</label>
            <div id="imp-cli-preview" class="bg-gray-800/50 rounded-xl p-3 max-h-36 overflow-y-auto text-xs text-gray-400 space-y-1"></div>
        </div>
        <div class="flex gap-3 pt-2 border-t border-gray-700">
            <button onclick="impConfirmar()" class="flex-1 btn-primary py-2.5 rounded-xl font-bold text-sm flex items-center justify-center gap-2"><i class="fas fa-check"></i> Cadastrar Mapa</button>
            <button onclick="impVoltar()" class="bg-gray-700 hover:bg-gray-600 px-4 py-2.5 rounded-xl font-bold text-sm transition" title="Voltar"><i class="fas fa-arrow-left"></i></button>
            <button onclick="impFechar()" class="bg-gray-700 hover:bg-gray-600 px-4 py-2.5 rounded-xl text-sm transition">Cancelar</button>
        </div>
    </div>
</div>
</div>

<!-- Form hidden para importação -->
<form id="imp-form-submit" method="POST" class="hidden">
    <input type="hidden" name="salvar_mapa"   value="1"><input type="hidden" name="id_edit" value="0">
    <input type="hidden" name="numero_mapa"   id="ifs-numero"><input type="hidden" name="rota_id"      id="ifs-rota">
    <input type="hidden" name="motorista_id"  id="ifs-motorista"><input type="hidden" name="data_entrega" id="ifs-data">
    <input type="hidden" name="peso_total_kg" id="ifs-peso"><input type="hidden" name="valor_total"  id="ifs-valor">
    <input type="hidden" name="pedidos_lista" id="ifs-pedidos"><input type="hidden" name="pedidos_json" id="ifs-pedidos-json">
    <input type="hidden" name="observacoes"   value="">
</form>
<?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
if (typeof pdfjsLib !== 'undefined')
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

// ── Frete ao vivo ──────────────────────────────────────────
function calcFrete() {
    const vt = parseFloat(document.getElementById('campo-valor-total')?.value||0);
    const vf = parseFloat(document.getElementById('campo-valor-frete')?.value||0);
    const ln = document.getElementById('pct-frete-line'); if (!ln) return;
    if (vt>0&&vf>0) {
        const p = (vf/vt*100).toFixed(2);
        document.getElementById('pct-frete-val').textContent   = p+'%';
        document.getElementById('pct-frete-val').className     = p>4?'text-red-400':p>3?'text-yellow-400':'text-emerald-400';
        document.getElementById('pct-frete-label').textContent = p>4?'⚠️ Acima do limite (4%)':p>3?'— Próximo do limite':'✅ Dentro do ideal';
        ln.classList.remove('hidden');
    } else ln.classList.add('hidden');
}
calcFrete();

// ── Tabela dinâmica de pedidos (modal cadastro/edição) ─────────
function pedAddRow(num, cli, val) {
    const container = document.getElementById('ped-rows');
    if (!container) return;
    const div = document.createElement('div');
    div.className = 'grid items-center gap-1 px-2 py-1.5 ped-row';
    div.style.gridTemplateColumns = '6rem 1fr 7.5rem 1.75rem';
    div.innerHTML = `
        <input type="text" placeholder="439329" value="${num||''}"
               class="ped-num bg-gray-700 rounded-lg px-2 py-1 text-sm font-mono border border-gray-600 focus:border-[var(--primary)] focus:outline-none w-full">
        <input type="text" placeholder="Nome do cliente" value="${cli||''}"
               class="ped-cli bg-gray-700 rounded-lg px-2 py-1 text-xs border border-gray-600 focus:border-blue-500 focus:outline-none w-full">
        <input type="number" placeholder="0,00" step="0.01" min="0" value="${val||''}"
               class="ped-val bg-gray-700 rounded-lg px-2 py-1 text-sm border border-gray-600 focus:border-emerald-500 focus:outline-none w-full text-right"
               oninput="pedSomaAtualizar()">
        <button type="button" onclick="pedRemRow(this)"
                class="text-gray-600 hover:text-red-400 transition flex items-center justify-center h-7 w-7">
            <i class="fas fa-xmark text-xs"></i>
        </button>`;
    container.appendChild(div);
    pedSomaAtualizar();
    div.querySelector('.ped-num').focus();
}
function pedRemRow(btn) {
    const container = document.getElementById('ped-rows');
    const rows = container ? container.querySelectorAll('.ped-row') : [];
    if (rows.length > 1) { btn.closest('.ped-row').remove(); }
    else { btn.closest('.ped-row').querySelectorAll('input').forEach(i=>i.value=''); }
    pedSomaAtualizar();
}
function pedSomaAtualizar() {
    const rows = document.querySelectorAll('#ped-rows .ped-row');
    let soma = 0, cnt = 0;
    rows.forEach(r => {
        if (r.querySelector('.ped-num').value.trim()) {
            cnt++;
            soma += parseFloat(r.querySelector('.ped-val').value || 0);
        }
    });
    const somaEl  = document.getElementById('ped-soma');
    const countEl = document.getElementById('ped-count');
    if (somaEl)  somaEl.textContent  = soma.toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
    if (countEl) countEl.textContent = cnt;
    // Atualizar valor total do mapa automaticamente se não editado manualmente
    const cvt = document.getElementById('campo-valor-total');
    if (cvt && soma > 0 && !cvt.dataset.manual) { cvt.value = soma.toFixed(2); calcFrete(); }
}
// Marcar edição manual no campo valor total
document.addEventListener('DOMContentLoaded', () => {
    const cvt = document.getElementById('campo-valor-total');
    if (cvt) cvt.addEventListener('input', () => { cvt.dataset.manual = '1'; calcFrete(); });
    // Interceptar submit do form de mapa para serializar pedidos
    const fm = document.querySelector('#modal-novo-mapa form');
    if (fm) fm.addEventListener('submit', () => {
        const rows = document.querySelectorAll('#ped-rows .ped-row');
        const lista = [], json = [];
        const seen = new Set();
        rows.forEach(r => {
            const n = r.querySelector('.ped-num').value.trim().replace(/\./g,'');
            if (!n || seen.has(n)) return;
            seen.add(n);
            lista.push(n);
            json.push({
                num: n,
                cliente: r.querySelector('.ped-cli').value.trim() || null,
                valor: parseFloat(r.querySelector('.ped-val').value || 0) || null
            });
        });
        const hl = document.getElementById('ped-hidden-lista');
        const hj = document.getElementById('ped-hidden-json');
        if (hl) hl.value = lista.join('\n');
        if (hj) hj.value = JSON.stringify(json);
    });
    pedSomaAtualizar();
});

// ── Modal detalhes — tabs ──────────────────────────────────
let _detMapa = null;
function detTab(n) {
    ['info','pedidos','diverg'].forEach(t => {
        document.getElementById('tab-'+t).classList.add('hidden');
        const b = document.getElementById('tab-btn-'+t);
        b.classList.remove('border-[var(--primary)]','text-[var(--primary)]');
        b.classList.add('border-transparent','text-gray-500');
    });
    document.getElementById('tab-'+n).classList.remove('hidden');
    const ab = document.getElementById('tab-btn-'+n);
    ab.classList.add('border-[var(--primary)]','text-[var(--primary)]');
    ab.classList.remove('border-transparent','text-gray-500');
}
function fecharDetalhe() { document.getElementById('modal-detalhe').classList.add('hidden'); _detMapa=null; }

function abrirDetalhe(d) {
    _detMapa = d;
    document.getElementById('modal-detalhe').classList.remove('hidden');
    detTab('info');
    document.getElementById('det-titulo').textContent = 'Mapa #'+d.numero_mapa;
    document.getElementById('det-status-badge').innerHTML = d.status==='finalizado'
        ? '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-green-900/50 text-green-400 border-green-700">✅ Finalizado</span>'
        : '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-blue-900/50 text-blue-400 border-blue-700">🔵 Em Aberto</span>';
    document.getElementById('det-otif-badge').innerHTML = d.otif!==null
        ? `<span class="px-2 py-0.5 rounded-full text-xs font-black ${d.otif>=95?'bg-emerald-900/50 text-emerald-400':d.otif>=85?'bg-yellow-900/50 text-yellow-400':'bg-red-900/50 text-red-400'}">OTIF ${d.otif}%</span>`:'';
    document.getElementById('det-kpi-total').textContent  = d.qtd_pedidos;
    document.getElementById('det-kpi-div').textContent    = d.qtd_div;
    document.getElementById('det-kpi-ok').textContent     = d.qtd_pedidos-d.qtd_div;
    document.getElementById('tab-ped-count').textContent  = d.qtd_pedidos>0?`(${d.qtd_pedidos})`:'';
    document.getElementById('tab-div-count').textContent  = d.qtd_div>0?`(${d.qtd_div})`:'';
    if (d.otif!==null) {
        document.getElementById('det-otif-bar-wrap').classList.remove('hidden');
        document.getElementById('det-otif-pct-txt').textContent = d.otif+'%';
        const bar = document.getElementById('det-otif-bar');
        bar.style.width = d.otif+'%';
        bar.className = 'h-2.5 rounded-full transition-all duration-700 '+(d.otif>=95?'bg-emerald-500':d.otif>=85?'bg-yellow-500':'bg-red-500');
    } else document.getElementById('det-otif-bar-wrap').classList.add('hidden');

    document.getElementById('det-data').textContent = d.data_entrega;
    _dr('det-rota-row','det-rota',    d.rota!=='—'?d.rota:null);
    _dr('det-motor-row','det-motorista', d.motorista!=='—'?`${d.motorista} <span class="font-mono text-gray-400 text-xs">· ${d.placa}</span>`:null,true);
    if (d.peso) { document.getElementById('det-peso-row').classList.remove('hidden'); document.getElementById('det-peso').innerHTML = d.peso_pct>100?`<span class="text-red-400">${d.peso} (${d.peso_pct}%)</span>`:d.peso; }
    else document.getElementById('det-peso-row').classList.add('hidden');
    _dr('det-valor-row','det-valor', d.valor||null);
    if (d.pct_frete!==null) {
        document.getElementById('det-frete-row').classList.remove('hidden');
        const cls = d.pct_frete>4?'text-red-400':d.pct_frete>3?'text-yellow-400':'text-emerald-400';
        document.getElementById('det-frete').innerHTML = `<span class="${cls}">${d.frete} (${d.pct_frete}%)${d.pct_frete>4?' ⚠️':''}</span>`;
    } else document.getElementById('det-frete-row').classList.add('hidden');
    if (d.obs) { document.getElementById('det-obs-row').classList.remove('hidden'); document.getElementById('det-obs').textContent=d.obs; }
    else document.getElementById('det-obs-row').classList.add('hidden');
    document.getElementById('det-criador').textContent = 'Cadastrado por '+d.criador;

    let acts = '';
    if (d.is_edit) {
        acts += `<button onclick="abrirDivModal(${d.id})" class="bg-orange-700 hover:bg-orange-600 text-white px-3 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1.5"><i class="fas fa-triangle-exclamation"></i> Divergências</button>`;
        acts += `<a href="/otif.php?editar=${d.id}&range=${d.range}&ini=${d.data_ini}&fim=${d.data_fim}" class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-3 py-2 rounded-lg text-xs font-bold transition flex items-center gap-1.5"><i class="fas fa-pen-to-square"></i> Editar</a>`;
    }
    acts += `<button onclick="fecharDetalhe()" class="ml-auto bg-gray-800 hover:bg-gray-700 text-gray-400 px-3 py-2 rounded-lg text-xs transition">Fechar</button>`;
    document.getElementById('det-actions').innerHTML = acts;
    _carregarPedidos(d.id);
}

function _dr(rowId, fieldId, val, isHtml=false) {
    const row=document.getElementById(rowId);
    if (!val){row.classList.add('hidden');return;}
    row.classList.remove('hidden');
    const el=document.getElementById(fieldId);
    if (isHtml) el.innerHTML=val; else el.textContent=val;
}

function _normOtifPedidosApi(raw) {
    if (Array.isArray(raw)) return { pedidos: raw, divergencias_mapa: [] };
    return { pedidos: raw.pedidos || [], divergencias_mapa: raw.divergencias_mapa || [] };
}

function _carregarPedidos(mapaId) {
    const el = document.getElementById('det-ped-lista');
    el.innerHTML = '<div class="flex items-center gap-2 text-gray-500 text-sm p-4"><div class="w-4 h-4 border-2 border-gray-600 border-t-[var(--primary)] rounded-full animate-spin"></div> Carregando...</div>';
    fetch(`/api/otif_pedidos.php?mapa_id=${mapaId}`).then(r=>r.json()).then(raw=>{
        const { pedidos, divergencias_mapa } = _normOtifPedidosApi(raw);
        if (!pedidos.length) {
            if (divergencias_mapa.length) {
                el.innerHTML = `<p class="text-xs text-amber-300 italic p-4">Este mapa tem divergência registrada no histórico, mas sem pedidos na lista. Veja a aba <strong>Divergências</strong> para o detalhe.</p>`;
                document.getElementById('tab-ped-count').textContent = '';
                document.getElementById('tab-div-count').textContent = `(${divergencias_mapa.length})`;
            } else {
                el.innerHTML = '<p class="text-xs text-gray-600 italic p-4">Nenhum pedido cadastrado.</p>';
                document.getElementById('tab-ped-count').textContent = '';
                document.getElementById('tab-div-count').textContent = '';
            }
            return;
        }
        const nd = pedidos.filter(p=>parseInt(p.tem_divergencia)===1).length;
        const ndBadge = Math.max(nd, divergencias_mapa.length);
        document.getElementById('tab-ped-count').textContent=`(${pedidos.length})`;
        document.getElementById('tab-div-count').textContent=ndBadge>0?`(${ndBadge})`:'';
        el.innerHTML = pedidos.map(p=>{
            const hd = parseInt(p.tem_divergencia)===1;
            const cli = p.nome_cliente?`<span class="text-gray-500 text-xs truncate flex-1" title="${p.nome_cliente}">${p.nome_cliente}</span>`:'<span class="flex-1"></span>';
            const val = p.valor_pedido?`<span class="text-gray-400 text-xs font-semibold flex-shrink-0">R$ ${parseFloat(p.valor_pedido).toLocaleString('pt-BR',{minimumFractionDigits:2})}</span>`:'';
            const div = hd?`<span class="flex-shrink-0 text-xs text-red-400 font-bold flex items-center gap-1"><i class="fas fa-triangle-exclamation"></i>${p.motivo_nome||p.obs_divergencia||'Divergência'}</span>`:`<span class="flex-shrink-0 text-xs text-emerald-500 flex items-center gap-1"><i class="fas fa-check"></i>OK</span>`;
            const entrega = p.numero_entrega ? `<span class="flex-shrink-0 text-xs text-gray-600 ml-2">${p.numero_entrega}ª entrega</span>` : '';
            return `<div class="flex items-center gap-2 px-3 py-2.5 border-b border-gray-700/50 last:border-0 ${hd?'bg-red-950/20':''}"><span class="font-mono font-bold text-white text-sm w-20 flex-shrink-0">#${p.numero_pedido}</span>${cli}${val}${entrega}${div}</div>`;
        }).join('');
    }).catch(()=>{el.innerHTML='<p class="text-xs text-red-400 italic p-4">Erro ao carregar pedidos.</p>';});
}

// ── Divergências ───────────────────────────────────────────
function abrirDivModal(mapaId) {
    if (document.getElementById('modal-detalhe').classList.contains('hidden')) {
        // Tenta abrir pelo card
        let found=false;
        document.querySelectorAll('[onclick^="abrirDetalhe"]').forEach(card=>{
            if (found) return;
            if ((card.getAttribute('onclick')||'').includes('"id":'+mapaId+',')) { card.click(); found=true; setTimeout(()=>{detTab('diverg');_carregarDiverg(mapaId);},60); }
        });
        if (!found) {
            document.getElementById('modal-detalhe').classList.remove('hidden');
            document.getElementById('det-titulo').textContent='Divergências';
            ['det-status-badge','det-otif-badge'].forEach(id=>document.getElementById(id).innerHTML='');
            document.getElementById('det-actions').innerHTML=`<button onclick="fecharDetalhe()" class="ml-auto bg-gray-800 hover:bg-gray-700 text-gray-400 px-3 py-2 rounded-lg text-xs transition">Fechar</button>`;
            detTab('diverg'); _carregarDiverg(mapaId);
        }
    } else { detTab('diverg'); _carregarDiverg(mapaId); }
}

function _carregarDiverg(mapaId) {
    document.getElementById('fds-mapa-id').value = mapaId;
    const cont = document.getElementById('det-div-lista');
    const foot = document.getElementById('det-div-footer');
    cont.innerHTML='<div class="flex items-center gap-2 text-gray-500 text-sm p-4"><div class="w-4 h-4 border-2 border-gray-600 border-t-orange-500 rounded-full animate-spin"></div> Carregando pedidos...</div>';
    foot.classList.add('hidden');

    fetch(`/api/otif_pedidos.php?mapa_id=${mapaId}`).then(r=>r.json()).then(raw=>{
        const { pedidos, divergencias_mapa } = _normOtifPedidosApi(raw);
        if (!pedidos.length && !divergencias_mapa.length) {
            cont.innerHTML = '<p class="text-sm text-gray-600 italic p-4">Este mapa não tem pedidos cadastrados.</p>';
            <?php if ($is_edit): ?>foot.classList.add('hidden');<?php endif; ?>
            window._divData = [];
            return;
        }
        <?php if ($is_edit): ?>
        if (pedidos.length) foot.classList.remove('hidden'); else foot.classList.add('hidden');
        <?php endif; ?>
        const motivos = <?= json_encode(array_map(fn($m)=>['id'=>$m['id'],'nome'=>$m['nome']],$motivos_f),JSON_HEX_TAG) ?>;
        const _esc = (s) => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        let extraHtml = '';
        if (divergencias_mapa.length) {
            extraHtml = divergencias_mapa.map(d => {
                const label = d.motivo_nome || d.motivo_outro || d.obs || 'Divergência registrada';
                return `<div class="bg-amber-950/40 border border-amber-700/50 rounded-xl p-3 mb-2 text-sm text-amber-100">
                    <p class="font-bold text-amber-300"><i class="fas fa-map mr-1"></i>Divergência no mapa</p>
                    <p class="text-gray-300 mt-1 text-xs">${_esc(label)}</p>
                </div>`;
            }).join('');
            const algumPed = pedidos.some(p => parseInt(p.tem_divergencia) === 1);
            if (pedidos.length && !algumPed) {
                extraHtml += `<div class="bg-gray-800/90 border border-amber-600/40 rounded-xl p-3 mb-3 text-xs text-amber-200/95 leading-snug">
                    Existe divergência registrada para este mapa, mas nenhum pedido está marcado. Isso costuma ocorrer após <strong>editar o mapa</strong> (pedidos foram recadastrados). A partir de agora, ao salvar o mapa, divergências órfãs são removidas. Marque o pedido correto abaixo e salve.
                </div>`;
            }
        }
        if (!pedidos.length) {
            cont.innerHTML = extraHtml + '<p class="text-sm text-gray-500 italic p-4">Não há pedidos neste mapa para vincular divergências.</p>';
            window._divData = [];
            return;
        }
        cont.innerHTML = extraHtml + `<div class="bg-orange-950/30 border border-orange-900/50 rounded-xl px-3 py-2 text-xs text-orange-400 mb-3 flex items-center gap-2"><i class="fas fa-triangle-exclamation"></i> Marque os pedidos com divergência e selecione o motivo.</div>`
        + pedidos.map((p,i)=>{
            const hd  = parseInt(p.tem_divergencia)===1;
            const cli = p.nome_cliente?`<span class="text-gray-500 text-xs truncate max-w-[140px]">${p.nome_cliente}</span>`:'';
            const val = p.valor_pedido?`<span class="text-gray-500 text-xs flex-shrink-0">R$ ${parseFloat(p.valor_pedido).toLocaleString('pt-BR',{minimumFractionDigits:2})}</span>`:'';
            const selO= motivos.map(m=>`<option value="${m.id}"${p.motivo_id==m.id?' selected':''}>${m.nome}</option>`).join('');
            return `<div class="bg-gray-800 border ${hd?'border-red-800/60':'border-gray-700/60'} rounded-xl p-3 space-y-2" id="dc${i}">
                <div class="flex items-center gap-2 flex-wrap">
                    <?php if ($is_edit): ?><input type="checkbox" id="dchk${i}" ${hd?'checked':''} onchange="dcTog(${i})" class="w-4 h-4 rounded accent-orange-500 flex-shrink-0"><?php endif; ?>
                    <label for="dchk${i}" class="font-mono font-bold text-white cursor-pointer">#${p.numero_pedido}</label>
                    ${cli}<span class="flex-1"></span>${val}
                </div>
                <?php if ($is_edit): ?>
                <div id="dd${i}" ${hd?'':'style="display:none"'} class="space-y-2 pl-6">
                    <select id="dm${i}" class="w-full px-3 py-1.5 bg-gray-700 rounded-lg border border-gray-600 text-sm focus:border-orange-500 focus:outline-none"><option value="">— Motivo —</option>${selO}</select>
                    <input type="text" id="do${i}" value="${p.obs_divergencia||''}" placeholder="Observação adicional (opcional)..." class="w-full px-3 py-1.5 bg-gray-700 rounded-lg border border-gray-600 text-sm focus:border-orange-500 focus:outline-none">
                </div>
                <?php else: ?>${hd?`<div class="pl-6 text-xs text-red-400">${p.motivo_nome||p.obs_divergencia||'Divergência registrada'}</div>`:''}<?php endif; ?>
            </div>`;
        }).join('');
        window._divData = pedidos.map(p=>({id:p.id,num:p.numero_pedido}));
    }).catch(()=>{cont.innerHTML='<p class="text-xs text-red-400 italic p-4">Erro ao carregar pedidos.</p>';});
}

function dcTog(i) {
    const chk=document.getElementById('dchk'+i), det=document.getElementById('dd'+i), card=document.getElementById('dc'+i);
    if (det) det.style.display=chk.checked?'':'none';
    if (card) chk.checked ? card.classList.replace('border-gray-700/60','border-red-800/60') : card.classList.replace('border-red-800/60','border-gray-700/60');
}

function salvarDiverg() {
    if (!window._divData) return;
    const campos=document.getElementById('fds-campos'); campos.innerHTML='';
    window._divData.forEach((p,i)=>{
        const chk=document.getElementById('dchk'+i), mot=document.getElementById('dm'+i), obs=document.getElementById('do'+i);
        if (!chk) return;
        const add=(n,v)=>{const inp=document.createElement('input');inp.type='hidden';inp.name=n;inp.value=v;campos.appendChild(inp);};
        add(`pedido_id[${i}]`,p.id);
        if (chk.checked) add(`tem_div[${i}]`,'1');
        add(`motivo_id[${i}]`,mot?mot.value:'');
        add(`obs_div[${i}]`,obs?obs.value:'');
    });
    document.getElementById('form-div-submit').submit();
}

<?php if ($mapa_div_id>0): ?>
document.addEventListener('DOMContentLoaded',()=>abrirDivModal(<?= $mapa_div_id ?>));
<?php endif; ?>

// ══════════════════════════════════════════════════════════════
// Importação CSV / PDF
// ══════════════════════════════════════════════════════════════
let _impPedidos=[], _impIsPdf=false;
function impMostrarStep(s){['imp-step-upload','imp-step-loading','imp-step-preview'].forEach(id=>document.getElementById(id).classList.add('hidden'));document.getElementById('imp-step-'+s).classList.remove('hidden');}
function impFechar(){document.getElementById('modal-import-pdf').classList.add('hidden');impVoltar();}
function impVoltar(){
    impMostrarStep('upload');
    const fi=document.getElementById('imp-file-input'); if(fi)fi.value='';
    document.getElementById('imp-file-name').textContent='CSV ou PDF';
    const btn=document.getElementById('imp-btn-extrair'); btn.disabled=true; btn.classList.add('opacity-40','cursor-not-allowed');
    document.getElementById('imp-erro').classList.add('hidden'); _impPedidos=[]; _impIsPdf=false;
}
document.addEventListener('DOMContentLoaded',()=>{
    const fi=document.getElementById('imp-file-input'); if(!fi)return;
    fi.addEventListener('change',()=>{if(fi.files.length)_impSetFile(fi.files[0]);});
    const dz=document.getElementById('imp-dropzone');
    dz.addEventListener('dragover',e=>{e.preventDefault();dz.classList.add('border-blue-400');});
    dz.addEventListener('dragleave',()=>dz.classList.remove('border-blue-400'));
    dz.addEventListener('drop',e=>{e.preventDefault();dz.classList.remove('border-blue-400');const f=e.dataTransfer.files[0];if(f){const dt=new DataTransfer();dt.items.add(f);fi.files=dt.files;_impSetFile(f);}});
});
function _impSetFile(f){
    document.getElementById('imp-file-name').textContent=f.name;
    const btn=document.getElementById('imp-btn-extrair'); btn.disabled=false; btn.classList.remove('opacity-40','cursor-not-allowed');
    document.getElementById('imp-erro').classList.add('hidden');
}
async function impExtrair(){
    const fi=document.getElementById('imp-file-input'); if(!fi||!fi.files.length)return;
    const file=fi.files[0]; impMostrarStep('loading');
    try {
        let dados;
        if (file.name.toLowerCase().endsWith('.csv')||file.type.includes('csv')) { document.getElementById('imp-loading-msg').textContent='Lendo CSV...'; _impIsPdf=false; dados=await impParsearCSV(file); }
        else { document.getElementById('imp-loading-msg').textContent='Lendo PDF...'; _impIsPdf=true; dados=await impParsearPDF(file); }
        impPreencherPreview(dados); impMostrarStep('preview');
    } catch(err) {
        impMostrarStep('upload');
        const el=document.getElementById('imp-erro'); el.textContent='Erro: '+(err.message||err); el.classList.remove('hidden'); console.error(err);
    }
}
async function impParsearCSV(file){
    const text=await file.text();
    function pL(line){const r=[];let c='',q=false;for(const ch of line){if(ch==='"'){q=!q;}else if(ch===','&&!q){r.push(c.trim());c='';}else c+=ch;}r.push(c.trim());return r;}
    function pBR(s){if(!s)return null;s=s.replace(/"/g,'').trim();if(!s||s==='0,00')return null;const n=parseFloat(s.replace(/\./g,'').replace(',','.'));return isNaN(n)?null:n;}

    const rows=text.split(/\r?\n/).map(pL);
    const nroRaw=(rows[0][3]||'').replace(/"/g,'').trim();
    const dataRaw=(rows[0][6]||'').replace(/"/g,'').trim();
    const nroMapa=nroRaw?String(parseInt(nroRaw,10)):'';
    let dataMapa=new Date().toISOString().slice(0,10);
    if(dataRaw.match(/\d{2}\/\d{2}\/\d{4}/)){const p=dataRaw.split('/');dataMapa=`${p[2]}-${p[1]}-${p[0]}`;}
    const rotaNome=(rows[1][1]||'').replace(/"/g,'').trim();
    const motoristaNome=(rows[4][1]||'').replace(/"/g,'').trim();
    const rcm=rotaNome.match(/^(\d+)/); const rotaCod=rcm?rcm[1]:null;

    let pesoKg=null,valorTotal=null;
    for(const row of rows){
        if((row[0]||'').startsWith('Peso bruto'))pesoKg=pBR(row[1]);
        if((row[4]||'').replace(/"/g,'').trim()==='Total:')valorTotal=pBR(row[6]);
    }

    // ── Encontrar índices das colunas no header ──────────────────
    let headerRowIdx=-1, colCliente=-1, colPedido=-1, colValor=-1;
    for(let i=0;i<rows.length;i++){
        const row=rows[i];
        const rowUpper=(row.join('|')).toUpperCase();
        if(rowUpper.includes('CLIENTE')&&rowUpper.includes('PEDIDO')&&rowUpper.includes('VALOR')){
            headerRowIdx=i;
            // Encontrar índices por busca de padrão
            for(let j=0;j<row.length;j++){
                const cell=(row[j]||'').toUpperCase();
                if(cell.includes('CLIENTE')&&colCliente<0)colCliente=j;
                if(cell.includes('PEDIDO')&&colPedido<0)colPedido=j;
                if(cell.includes('VALOR')&&colValor<0)colValor=j;
            }
            break;
        }
    }

    // Fallback para estrutura conhecida
    if(headerRowIdx<0){headerRowIdx=10;colCliente=0;colPedido=2;colValor=8;}

    const pedidos=[]; const sp=new Set();
    // Processa apenas linhas de dados (depois do header)
    for(let i=headerRowIdx+1;i<rows.length;i++){
        const row=rows[i];
        if(!row||row.length<3)continue;

        // Procurar pedido (formato: NNNNNN/N, NNNNNN/NN, NNNNNN/NNN, etc.)
        // Nota: /2 indica corte de fábrica (PF), /302 indica pedido normal
        let np=null;
        for(const cell of row){
            const m=(cell||'').replace(/"/g,'').trim().match(/^(\d{6,7})\/(\d+)$/);
            if(m){np=m[1];break;}
        }
        if(!np||sp.has(np))continue;
        sp.add(np);

        // Procurar cliente (formato: NNNNN - NOME)
        let nomeCli=null,codCli=null;
        for(const cell of row){
            const cr=(cell||'').replace(/"/g,'').trim();
            const cm=cr.match(/^(\d{5,6})\s*-\s*(.+)$/);
            if(cm){codCli=cm[1];nomeCli=cm[2].trim().replace(/\s*\*?\s*$/,'').trim();break;}
        }
        if(!nomeCli)continue;

        // Procurar valor (formato: N.NNN,NN ou N,NN - com ou sem separador de milhares)
        let valor=null;
        for(const cell of row){
            const v=(cell||'').replace(/"/g,'').trim();
            // Padrão de valor: pode ter separador de milhares (ponto) e termina com vírgula.NN
            if(v.match(/^\d{1,3}(?:\.\d{3})*,\d{2}$/)&&v!=='0,00'){
                valor=pBR(v);
                if(valor!==null)break;
            }
        }

        pedidos.push({num:np,valor,cliente:nomeCli,cod_cli:codCli});
    }

    return {numero_mapa:nroMapa,data_mapa:dataMapa,rota_nome:rotaNome,rota_cod:rotaCod,motorista_nome:motoristaNome,peso_kg:pesoKg,valor_total:valorTotal,pedidos};
}
async function impParsearPDF(file){
    const buf=await file.arrayBuffer();
    const pdf=await pdfjsLib.getDocument({data:buf}).promise;
    let txt='';
    for(let i=1;i<=pdf.numPages;i++){
        const page=await pdf.getPage(i),tc=await page.getTextContent(),lm={};
        tc.items.forEach(it=>{const y=Math.round(it.transform[5]);if(!lm[y])lm[y]=[];lm[y].push({x:it.transform[4],s:it.str});});
        Object.keys(lm).sort((a,b)=>b-a).forEach(y=>{txt+=lm[y].sort((a,b)=>a.x-b.x).map(i=>i.s).join(' ')+'\n';});
    }
    const mN=txt.match(/\b(0{3,}\d{3,8})\b/);
    const nroMapa=mN?String(parseInt(mN[1],10)):'';
    let dataMapa=new Date().toISOString().slice(0,10);
    const mD=txt.match(/Data[:\s]+(\d{2})\/(\d{2})\/(\d{4})/);
    if(mD)dataMapa=`${mD[3]}-${mD[2]}-${mD[1]}`;
    const mR=txt.match(/Localidade[:\s]+(\d+\s*-\s*[^\n]+)/);
    const rotaNome=mR?mR[1].trim():null;
    const rcm=rotaNome&&rotaNome.match(/^(\d+)/);const rotaCod=rcm?rcm[1]:null;
    const mM=txt.match(/Motorista[:\s]+([A-ZÁÉÍÓÚÀÂÃÕÇÊ][^\n]+)/);
    const motoristaNome=mM?mM[1].trim():null;
    const mP=txt.match(/Peso\s+bruto[:\s]+([\d.,]+)/i);
    const pesoKg=mP?parseFloat(mP[1].replace(/\./g,'').replace(',','.')):null;
    const mT=txt.match(/Total[:\s]+([\d.]+,\d{2})/i);
    const valorTotal=mT?parseFloat(mT[1].replace(/\./g,'').replace(',','.')):null;
    const pedidos=[]; const sp=new Set(); const pr=/\b(\d{6,7})\/(\d{3,})\b/g; let m;
    while((m=pr.exec(txt))!==null){if(!sp.has(m[1])){sp.add(m[1]);pedidos.push({num:m[1],valor:null,cliente:null,cod_cli:null});}}
    return {numero_mapa:nroMapa,data_mapa:dataMapa,rota_nome:rotaNome,rota_cod:rotaCod,motorista_nome:motoristaNome,peso_kg:pesoKg,valor_total:valorTotal,pedidos};
}
function impPreencherPreview(d){
    _impPedidos=d.pedidos||[];
    document.getElementById('imp-aviso-pdf').classList.toggle('hidden',!_impIsPdf);
    document.getElementById('imp-f-numero').value=d.numero_mapa||'';
    document.getElementById('imp-f-data-mapa').value=d.data_mapa||new Date().toISOString().split('T')[0];
    document.getElementById('imp-f-peso').value=d.peso_kg!=null?d.peso_kg:'';
    document.getElementById('imp-f-valor').value=d.valor_total!=null?d.valor_total:'';
    document.getElementById('imp-rota-hint').textContent=d.rota_nome?`· "${d.rota_nome}"` :'';

    const rs=document.getElementById('imp-f-rota');
    if(!rs) return;  // Se elemento não existe, sair
    rs.value='';
    let rotaEncontrada=false;

    // 1. Tentar by código (ex: "2005")
    if(d.rota_cod){
        rs.querySelectorAll('option[data-cod]').forEach(o=>{
            if(!rotaEncontrada&&o.getAttribute('data-cod')===d.rota_cod){
                rs.value=o.value;
                rotaEncontrada=true;
            }
        });
    }

    // 2. Tentar by nome (contém substring)
    if(!rotaEncontrada&&d.rota_nome){
        const np=d.rota_nome.toUpperCase();
        rs.querySelectorAll('option[data-nome]').forEach(o=>{
            if(!rotaEncontrada){
                const on=o.getAttribute('data-nome')||'';
                if(on.includes(np)||np.includes(on)){
                    rs.value=o.value;
                    rotaEncontrada=true;
                }
            }
        });
    }

    // 3. Avisar se não encontrou
    if(!rotaEncontrada&&d.rota_nome){
        const hint=document.getElementById('imp-rota-hint');
        hint.innerHTML=`<span class="text-yellow-400">⚠️ Rota "${d.rota_nome}" não encontrada - selecione manualmente</span>`;
    }

    document.getElementById('imp-ped-count').textContent=`(${_impPedidos.length} pedidos)`;
    const pd=document.getElementById('imp-ped-preview');
    pd.innerHTML=_impPedidos.length?_impPedidos.map(p=>{
        const vs=p.valor!=null?`<span class="text-emerald-400 font-bold">R$ ${p.valor.toLocaleString('pt-BR',{minimumFractionDigits:2})}</span>`:`<span class="text-gray-600 italic">sem valor</span>`;
        const cs=p.cliente?`<span class="text-gray-400 truncate max-w-[200px]" title="${p.cliente}">${p.cliente}</span>`:'<span class="flex-1"></span>';
        return `<div class="flex items-center gap-3 px-3 py-1.5"><span class="font-mono font-bold text-white w-20 flex-shrink-0">${p.num}</span>${cs}<span class="ml-auto flex-shrink-0">${vs}</span></div>`;
    }).join(''):'<p class="text-gray-600 p-3 italic">Nenhum pedido encontrado.</p>';

    // ── Calcular valor total automaticamente se não foi fornecido ────
    if (!d.valor_total && _impPedidos.length > 0) {
        const somaValores = _impPedidos.reduce((acc, p) => acc + (p.valor || 0), 0);
        if (somaValores > 0) {
            document.getElementById('imp-f-valor').value = somaValores.toFixed(2);
        }
    }

    const uniq=[],sc=new Set();
    _impPedidos.forEach(p=>{if(p.cod_cli&&!sc.has(p.cod_cli)){sc.add(p.cod_cli);uniq.push(p);}});
    const cd=document.getElementById('imp-cli-preview'),cw=document.getElementById('imp-cli-wrap');
    if(uniq.length){cd.innerHTML=uniq.map(p=>`<div class="flex gap-2"><span class="text-gray-600 font-mono w-14 flex-shrink-0">${p.cod_cli}</span><span>${p.cliente||'—'}</span></div>`).join('');cw.classList.remove('hidden');}
    else cw.classList.add('hidden');

    // Debug: log rota encontrado
    console.log('Rota CSV:', d.rota_nome, 'Código:', d.rota_cod, 'Selecionado:', rs.value, 'Encontrada:', rotaEncontrada);

}
function impConfirmar(){
    const num=document.getElementById('imp-f-numero').value.trim();
    const dataMapa=document.getElementById('imp-f-data-mapa').value||new Date().toISOString().split('T')[0];
    const rotaId=document.getElementById('imp-f-rota').value;

    if(!num){alert('Informe o número do mapa.');document.getElementById('imp-f-numero').focus();return;}
    if(!dataMapa){alert('Informe a data de entrega.');document.getElementById('imp-f-data-mapa').focus();return;}
    if(!rotaId){alert('Selecione a rota.');document.getElementById('imp-f-rota').focus();return;}

    // Data de entrega = exatamente o que o usuário informou (sem incremento)
    const dt = dataMapa;

    const form = document.getElementById('imp-form-submit');
    if(!form) { alert('Formulário não encontrado'); return; }

    const setVal = (id, val) => { const el = document.getElementById(id); if(el) el.value = val; };
    setVal('ifs-numero', num);
    setVal('ifs-data', dt);
    setVal('ifs-rota', rotaId);
    setVal('ifs-motorista', document.getElementById('imp-f-motorista').value);
    setVal('ifs-peso', document.getElementById('imp-f-peso').value);
    setVal('ifs-valor', document.getElementById('imp-f-valor').value);
    setVal('ifs-pedidos', _impPedidos.map(p=>p.num).join('\n'));
    setVal('ifs-pedidos-json', JSON.stringify(_impPedidos.map(p=>({num:p.num,cliente:p.cliente||null,valor:p.valor!==undefined?p.valor:null}))));
    form.submit();
}
// Atualizar na carga da página
document.addEventListener('DOMContentLoaded', function() {

    // Se veio de link direto com modal_detalhes=ID, abrir o modal automaticamente
    const modalDetalhesData = <?= json_encode($modal_detalhes_payload, JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (modalDetalhesData && modalDetalhesData.id) {
        setTimeout(() => abrirDetalhe(modalDetalhesData), 300);
    }
});
</script>

<?php include 'includes/footer.php'; ?>
