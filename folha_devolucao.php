<?php
/**
 * folha_devolucao.php — Folha FQ de Logística Reversa (Impressão A4 Landscape)
 *
 * Gera a Folha FQ 19.01 — Formulário de Devolução — para impressão física.
 * Reune dados da devolução (tabela `cancelamentos`) com os itens detalhados
 * (tabela `devolucao_itens_folha`) e monta layout tabular A4 landscape.
 *
 * Layout:
 *   Cabeçalho: logo + título "FQ - LOGISTICA REVERSA" + info FQ.19.01/data
 *   Corpo:     dados do pedido, cliente, endereço, NF
 *   Itens:     tabela com código, qtd, descrição e motivo FQ por linha
 *   Motivos:   grid lateral com todos os motivos D01–T2 (ativo destacado)
 *   Assinaturas: motorista, vendedor, cliente, expedicao, admin/cobrança
 *
 * Escala de impressão: zoom 88% (@media print) para caber em uma página A4.
 * Margens: 1.5cm em todos os lados.
 *
 * Acesso:
 *   Vendedor: visível apenas quando status = aprovado | devolvido
 *   Admin/Expedicao: sempre visível
 */
require_once 'includes/config.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

$id   = (int)($_GET['id'] ?? 0);
$role = $_SESSION['role'] ?? '';
if (!$id) { header('Location: devolucoes.php'); exit; }

$stmt = $pdo->prepare("
    SELECT c.*,
           COALESCE(u.nome, c.vendedor_nome_manual, '—') AS vendedor_nome_display
    FROM cancelamentos c
    LEFT JOIN usuarios u ON c.vendedor_id = u.id
    WHERE c.id = ? AND c.tipo IN ('devolucao_total','devolucao_parcial')
");
$stmt->execute([$id]);
$d = $stmt->fetch();
if (!$d) { header('Location: devolucoes.php'); exit; }

// Todos podem imprimir — registrar impressão
$log_entry = date('d/m/Y H:i').' — '.($_SESSION['nome'] ?? $_SESSION['user_id']).' ('.$role.')';
$logs = $d['impresso_log'] ? $d['impresso_log']."
".$log_entry : $log_entry;
try {
    $pdo->prepare("UPDATE cancelamentos SET impresso_count=COALESCE(impresso_count,0)+1, impresso_log=? WHERE id=?")
        ->execute([$logs, $id]);
} catch (Throwable $e) { /* columns may not exist yet — ignore */ }
audit($pdo,'dev_impressao','cancelamentos',$id,"Folha impressa por {$_SESSION['nome']}");

$stmt_it = $pdo->prepare("SELECT * FROM devolucao_itens_folha WHERE cancelamento_id = ? ORDER BY id");
$stmt_it->execute([$id]);
$itens = $stmt_it->fetchAll();

if (empty($itens)) {
    $stmt_ci = $pdo->prepare("SELECT * FROM cancelamentos_itens WHERE cancelamento_id = ?");
    $stmt_ci->execute([$id]);
    foreach ($stmt_ci->fetchAll() as $ci) {
        $itens[] = ['codigo_item'=>$ci['codigo_item']??'','descricao'=>'','quantidade'=>$ci['quantidade']??'','motivo_codigo'=>'','motivo_descricao'=>''];
    }
}

while (count($itens) < 8) $itens[] = ['codigo_item'=>'','descricao'=>'','quantidade'=>'','motivo_codigo'=>'','motivo_descricao'=>''];
$itens = array_slice($itens, 0, 8);

$motivos = ['D01'=>'D01 - PRODUTO C/ DEFEITO DE FABRICAÇÃO - TROCA','D02'=>'D02 - PRODUTO DANIFICADO - TROCA','D03'=>'D03 - FALTA DE PAGAMENTO','D04'=>'D04 - PEDIDO NÃO CONFORME','D05'=>'D05 - ATRASO NA ENTREGA','D06'=>'D06 - PRODUTO CHEGOU DANIFICADO DO CD','D07'=>'D07 - ACERTO FINANCEIRO','D08'=>'D08 - EMISSÃO DO PEDIDO DE FORMA ERRADA','D09'=>'D09 - LOGÍSTICA CARREGOU ERRADO O PRODUTO','D10'=>'D10 - PRODUTOS COMPRADOS A MAIOR','D11'=>'D11 - SISTEMA COM SALDO - FÍSICO INSUFICIENTE LOJA','D12'=>'D12 - SISTEMA COM SALDO - FÍSICO INSUFICIENTE NO CD','D13'=>'D13 - PRODUTO RESERVA 40 NÃO ATENDIDO','D14'=>'D14 - ATRASO DA ENTREGA DO PEDIDO DO CD','T2'=>'T2 - TROCA DE PRODUTOS'];

$motivos_usados = [];
foreach ($itens as $it) if (!empty($it['motivo_codigo'])) $motivos_usados[] = $it['motivo_codigo'];

function fmtQty($qty) {
    if ($qty===''||$qty===null) return '';
    $f=(float)$qty;
    if ($f==floor($f)) return (string)(int)$f;
    return rtrim(rtrim(number_format($f,3,',',''),'0'),',');
}

$data_fmt = date('d/m/Y', strtotime($d['data_cadastro']));
$data_nf_fmt = !empty($d['data_nf']) ? date('d/m/Y', strtotime($d['data_nf'])) : '';
$logo_path = $_SERVER['DOCUMENT_ROOT'].'/uploads/logo.png';
$logo_exists = file_exists($logo_path);
$motivos_linhas = array_keys($motivos);
$mi = 0;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<title>Folha de Devolução — #<?= htmlspecialchars($d['numero_pedido']) ?></title>
<style>
*{margin:0;padding:0;box-sizing:border-box;}
body{background:#e5e7eb;font-family:Arial,Helvetica,sans-serif;}
.action-bar{background:#1f2937;color:#f3f4f6;padding:10px 20px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;position:sticky;top:0;z-index:100;border-bottom:2px solid #3b82f6;}
.action-bar h2{font-size:14px;font-weight:700;flex:1;color:#60a5fa;}
.btn-print{background:#3b82f6;color:#fff;border:none;padding:8px 18px;border-radius:7px;font-weight:700;cursor:pointer;font-size:12px;}
.btn-back{background:#374151;color:#d1d5db;padding:8px 14px;border-radius:7px;font-weight:700;font-size:12px;text-decoration:none;display:inline-flex;align-items:center;gap:4px;}
.print-area{padding:20px;display:flex;justify-content:center;}
.folha{background:#fff;width:277mm;border:1.5px solid #000;font-family:Arial,Helvetica,sans-serif;font-size:7pt;}
td,th{border:1px solid #000;padding:2px 4px;vertical-align:middle;font-size:7pt;line-height:1.3;}
.sec-logo{width:95px;border:1.5px solid #000;text-align:center;vertical-align:middle;padding:4px;border-right:none;}
.sec-logo img{max-width:84px;max-height:62px;object-fit:contain;}
.sec-titulo{font-weight:700;font-size:10pt;text-align:center;vertical-align:middle;letter-spacing:1px;padding:6px;border-left:none;}
.sec-form{font-size:9pt;font-weight:700;text-align:center;background:#f3f4f6;padding:5px;letter-spacing:.5px;border-top:none;}
.lbl{font-size:7pt;color:#333;font-weight:400;white-space:nowrap;text-align:center;}
.val{font-weight:700;font-size:8.5pt;}
.val-lg{font-weight:700;font-size:9pt;}
.th{background:#d1d5db;font-weight:700;font-size:7pt;text-align:center;padding:3px 4px;}
.sep{height:5px;background:#e5e7eb;border-top:1px solid #000;border-bottom:1px solid #000;padding:0;}
.td-cod{font-weight:700;text-align:center;font-size:7pt;}
.td-qty{text-align:center;font-weight:700;font-size:8.5pt;}
.td-desc{font-size:7pt;}
.td-mcod{text-align:center;font-weight:700;font-size:8.5pt;background:#fefce8;}
.td-mdesc{font-size:7pt;}
.mr{font-size:7pt;padding:2px 4px;}
.ma{font-weight:700;background:#fef3c7;}
.assin-bloco{text-align:center;vertical-align:middle;padding:4px 8px;font-size:7pt;}
@media print{
    .action-bar{display:none!important;}
    body{background:#fff;}
    .print-area{padding:0;}
    .folha{width:100%;border:1.5px solid #000;}
    @page{size:A4 landscape;margin:1.5cm 1.5cm;}
    .folha{zoom:0.88;}
    html,body{height:auto!important;overflow:visible!important;}
}
</style>
</head>
<body>
<div class="action-bar">
    <h2>📄 Folha de Devolução — Pedido #<?= htmlspecialchars($d['numero_pedido']) ?> | <?= htmlspecialchars($d['cliente_nome']) ?></h2>
    <a href="devolucoes.php" class="btn-back">← Devoluções</a>
    <a href="detalhes_cancelamento.php?id=<?=$id?>" class="btn-back">📋 Solicitação</a>
    <button onclick="window.print()" class="btn-print">🖨️ Imprimir / Salvar PDF</button>
</div>
<div class="print-area">
<div class="folha">
<table style="width:100%;border-collapse:collapse;border:none">

<!-- CABEÇALHO -->
<tr>
    <td rowspan="2" class="sec-logo">
        <?php if($logo_exists):?><img src="/uploads/logo.png" alt="Logo"><?php else:?><div style="font-size:7pt;color:#888;font-weight:700">GASÔMETRO</div><?php endif;?>
    </td>
    <td colspan="12" class="sec-titulo" style="border-bottom:none">FQ - LOGISTICA REVERSA</td>
    <td colspan="2" style="border-bottom:none;text-align:right;vertical-align:bottom;padding-right:6px;font-size:6.5pt;color:#6b7280;white-space:nowrap">
        FQ.19.01 · Pedido #<?=htmlspecialchars($d['numero_pedido'])?> · Gerado em <?=date('d/m/Y H:i')?>
    </td>
</tr>
<tr><td colspan="14" class="sec-form" style="border-top:none">FORMULÁRIO DE DEVOLUÇÃO</td></tr>

<!-- LINHA DADOS -->
<tr style="height:14px">
    <td class="lbl" style="width:55px">DATA</td>
    <td class="val" style="width:75px;text-align:center"><?=htmlspecialchars($data_fmt)?></td>
    <td class="lbl" style="width:58px">PEDIDO Nº</td>
    <td colspan="2" class="val"><?=htmlspecialchars($d['numero_pedido'])?></td>
    <td colspan="2" class="lbl">N° NF ORIGEM</td>
    <td colspan="3" class="val"><?=htmlspecialchars($d['nf_origem']??'')?></td>
    <td class="lbl" style="width:50px">DATA NF</td>
    <td colspan="3" class="val"><?=$data_nf_fmt?></td>
</tr>
<tr style="height:14px">
    <td class="lbl">CÓDIGO</td>
    <td colspan="2" class="val" style="text-align:center"><?=htmlspecialchars($d['codigo_cliente']??'')?></td>
    <td class="lbl">CLIENTE</td>
    <td colspan="11" class="val-lg"><?=htmlspecialchars($d['cliente_nome'])?></td>
</tr>
<tr style="height:20px">
    <td class="lbl">ENDEREÇO</td>
    <td colspan="5" class="val" style="font-size:7pt"><?=htmlspecialchars($d['endereco_cliente']??'')?></td>
    <td class="lbl">BAIRRO</td>
    <td colspan="3" class="val" style="font-size:7pt"><?=htmlspecialchars($d['bairro_cliente']??'')?></td>
    <td class="lbl">CIDADE</td>
    <td colspan="3" class="val" style="font-size:7pt"><?=htmlspecialchars($d['cidade_cliente']??'')?></td>
</tr>
<tr><td colspan="15" class="sep"></td></tr>

<!-- CABEÇALHO ITENS -->
<tr>
    <td colspan="2" class="th" style="width:90px">CÓDIGO</td>
    <td class="th" style="width:48px">QTDE</td>
    <td colspan="6" class="th">DESCRIÇÃO</td>
    <td colspan="2" class="th">CÓD. MOTIVO</td>
    <td colspan="4" class="th">MOTIVO / OBSERVAÇÃO</td>
</tr>

<!-- ITENS -->
<?php foreach ($itens as $it): ?>
<tr style="height:20px">
    <td colspan="2" class="td-cod"><?=htmlspecialchars($it['codigo_item']??'')?></td>
    <td class="td-qty"><?=fmtQty($it['quantidade']??'')?></td>
    <td colspan="6" class="td-desc"><?=htmlspecialchars($it['descricao']??'')?></td>
    <td colspan="2" class="td-mcod"><?=htmlspecialchars($it['motivo_codigo']??'')?></td>
    <?php
        // Derivar descrição do mapa quando banco não tem (registros antigos)
        $mdesc_exib = $it['motivo_descricao'] ?? '';
        if ($mdesc_exib === '' && !empty($it['motivo_codigo'])) {
            $mdesc_exib = $motivos[$it['motivo_codigo']] ?? '';
            // Remove o prefixo "D0X - " para exibir só a descrição
            $mdesc_exib = preg_replace('/^[A-Z0-9]+ - /', '', $mdesc_exib);
        }
    ?>
    <td colspan="4" class="td-mdesc"><?=htmlspecialchars($mdesc_exib)?></td>
</tr>
<?php endforeach; ?>

<tr><td colspan="15" class="sep"></td></tr>

<?php
// Helper
function mr($mcod,$mdesc,$ativo,$colspan=5){
    $cls=$ativo?'mr ma':'mr';
    return "<td colspan=\"$colspan\" class=\"$cls\">".htmlspecialchars($mdesc)."</td>";
}
function gap(){return '<td style="width:8px;border:none;border-bottom:1px solid transparent"></td>';}
?>

<!-- D01 + GESTOR -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="4" class="assin-bloco" style="border-bottom:none">
        <b>GESTOR</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
        <div style="font-size:7pt;color:#555">Data: ___/___/___</div>
    </td>
    <td colspan="5" class="assin-bloco" style="border-bottom:none">
        <b>Visto</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
    </td>
</tr>

<!-- D02 + CONFERENTE -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="4" class="assin-bloco" style="border-top:none;border-bottom:none">
        <b>CONFERENTE</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
        <div style="font-size:7pt;color:#555">Data: ___/___/___</div>
    </td>
    <td colspan="5" class="assin-bloco" style="border-top:none;border-bottom:none">
        <b>Visto</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
    </td>
</tr>

<!-- D03 + VENDEDOR -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="4" class="assin-bloco" style="border-top:none;border-bottom:none">
        <b>VENDEDOR</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
        <div style="font-size:7pt;color:#555"><?=htmlspecialchars($d['vendedor_nome_display'])?></div>
    </td>
    <td colspan="5" class="assin-bloco" style="border-top:none;border-bottom:none">
        <b>Visto</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
    </td>
</tr>

<!-- D04 + FATURISTA -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="4" class="assin-bloco" style="border-top:none">
        <b>FATURISTA</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
        <div style="font-size:7pt;color:#555">Data: ___/___/___</div>
    </td>
    <td colspan="5" class="assin-bloco" style="border-top:none">
        <b>Visto</b><br>
        <div style="border-bottom:1.5px solid #000;margin:5px 8px 2px;min-height:10px">&nbsp;</div>
    </td>
</tr>

<!-- D05 + ASSINATURA CLIENTE (2 linhas) -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:20px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="9" rowspan="2" style="text-align:center;vertical-align:middle;font-size:7pt;border-bottom:1px solid #000">
        <b>ASSINATURA DO CLIENTE</b><br>
        <div style="border-bottom:1.5px solid #000;margin:6px 16px 2px;min-height:10px">&nbsp;</div>
        <div style="font-size:7pt;color:#555">_____/_____/_____</div>
    </td>
</tr>
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:20px"><?=mr($mcod,$mdesc,$ativo)?><?=gap()?></tr>

<!-- D07 + ASSINATURA MOTORISTA (2 linhas) -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:20px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="9" rowspan="2" style="text-align:center;vertical-align:middle;font-size:7pt;border-bottom:1px solid #000">
        <b>ASSINATURA DO MOTORISTA</b><br>
        <div style="border-bottom:1.5px solid #000;margin:6px 16px 2px;min-height:10px">&nbsp;</div>
        <div style="font-size:7pt;color:#555">_____/_____/_____</div>
    </td>
</tr>
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:20px"><?=mr($mcod,$mdesc,$ativo)?><?=gap()?></tr>

<!-- D09 + Título crédito -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados); ?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="9" style="font-size:7pt;font-weight:700;text-align:center;border-top:1px solid #000">FQ. 19.01 - SOLICITAÇÃO DE CRÉDITO/BAIXA TITULO</td>
</tr>

<!-- D10–D13 + Bloco crédito (rowspan 4) -->
<?php for($li=0;$li<4;$li++):
    $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados);?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <?php if($li===0):?>
    <td colspan="9" rowspan="4" style="font-size:7pt;vertical-align:middle;padding:4px 8px;border-bottom:1px solid #000;line-height:1.9">
        Valor do Crédito R$ _________________________<br>
        Emissão do crédito _____/_____/_____<br>
        Pagamento / Antecipação _____/_____/_____<br>
        Baixa Automática _____/_____/_____
    </td>
    <?php endif;?>
</tr>
<?php endfor;?>

<!-- D14 + Admin/Cobrança -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados);?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
    <?=gap()?>
    <td colspan="9" rowspan="2" style="font-size:7pt;vertical-align:top;padding:3px 8px;border-bottom:1px solid #000">
        _____/_____/_____ &nbsp; Administrativo / Cobrança
    </td>
</tr>
<!-- T2 -->
<?php $mcod=$motivos_linhas[$mi++];$mdesc=$motivos[$mcod];$ativo=in_array($mcod,$motivos_usados);?>
<tr style="height:14px">
    <?=mr($mcod,$mdesc,$ativo)?>
</tr>

</table>
</div>
</div>
</body></html>
