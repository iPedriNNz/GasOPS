<?php
/**
 * includes/relatorio_helpers.php — Funções para Relatório de Expedição
 *
 * - Formatação de status com tags bonitas
 * - Formatação de datas em PT-BR
 * - Helpers de cálculo (OTIF, aproveitamento, etc)
 */

// ─── Mapeamento de Status → Labels PT-BR ───────────────────────
$STATUS_LABELS = [
    'agendado_vendedor'   => ['Ag Vendedor', 'bg-yellow-600 text-white', 'fa-file-pen'],
    'agendado_expedicao'  => ['Ag Expedição', 'bg-blue-600 text-white', 'fa-box'],
    'em_rota'             => ['Em Rota', 'bg-purple-600 text-white', 'fa-truck'],
    'entregue'            => ['Entregue', 'bg-green-600 text-white', 'fa-circle-check'],
    'pendente'            => ['Pendente', 'bg-gray-600 text-white', 'fa-circle'],
    'carregado'           => ['Carregado', 'bg-green-600 text-white', 'fa-check'],
    'cancelado'           => ['Cancelado', 'bg-red-600 text-white', 'fa-ban'],
];

$STATUS_DEVOLUCOES = [
    'registrada'  => ['Registrada', 'bg-blue-600 text-white', 'fa-inbox'],
    'em_transito' => ['Em Trânsito', 'bg-purple-600 text-white', 'fa-truck'],
    'recebida'    => ['Recebida', 'bg-yellow-600 text-white', 'fa-check-circle'],
    'processada'  => ['Processada', 'bg-green-600 text-white', 'fa-circle-check'],
];

// ─── Mapa de Dias da Semana PT-BR ─────────────────────────────
$DIAS_SEMANA_ABREV = [
    'Monday'    => 'Seg',
    'Tuesday'   => 'Ter',
    'Wednesday' => 'Qua',
    'Thursday'  => 'Qui',
    'Friday'    => 'Sex',
    'Saturday'  => 'Sab',
    'Sunday'    => 'Dom',
];

// ─── 1. Retorna tag HTML formatada para status ──────────────────
function getStatusTag(string $status, string $tipo = 'pedido'): string {
    global $STATUS_LABELS, $STATUS_DEVOLUCOES;

    $labels = ($tipo === 'devolucao') ? $STATUS_DEVOLUCOES : $STATUS_LABELS;

    if (!isset($labels[$status])) {
        return htmlspecialchars(ucfirst(str_replace('_', ' ', $status)));
    }

    [$label, $classes, $icon] = $labels[$status];

    return sprintf(
        '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold %s">
            <i class="fas %s" style="font-size:11px;"></i>%s
        </span>',
        $classes,
        $icon,
        htmlspecialchars($label)
    );
}

// ─── 2. Formata data para PT-BR (dd/mm Dia) ────────────────────
function formatDatePTBR(string $date_str): string {
    if (empty($date_str)) return '—';

    try {
        $timestamp = strtotime($date_str);
        if ($timestamp === false) return '—';

        global $DIAS_SEMANA_ABREV;
        $dia = date('d/m', $timestamp);
        $dia_semana = $DIAS_SEMANA_ABREV[date('l', $timestamp)] ?? date('D', $timestamp);

        return $dia . ' ' . $dia_semana;
    } catch (Throwable $e) {
        return '—';
    }
}

// ─── 3. Formata data para PT-BR com hora (dd/mm HH:mm) ─────────
function formatDateTimePTBR(string $datetime_str): string {
    if (empty($datetime_str)) return '—';

    try {
        $timestamp = strtotime($datetime_str);
        if ($timestamp === false) return '—';

        return date('d/m H:i', $timestamp);
    } catch (Throwable $e) {
        return '—';
    }
}

// ─── 4. Calcula percentual de aproveitamento (peso/capacidade) ──
function calcularAproveitamento(?float $peso, ?float $capacidade): float {
    if (empty($peso) || empty($capacidade) || $capacidade == 0) return 0;
    return round(($peso / $capacidade) * 100, 1);
}

// ─── 5. Calcula OTIF de um mapa ───────────────────────────────
function calcularOTIF(?int $entregas, ?int $divergencias): float {
    if (empty($entregas) || $entregas == 0) return 0;
    if (empty($divergencias)) $divergencias = 0;
    return round((($entregas - $divergencias) / $entregas) * 100, 1);
}

// ─── 6. Extrai status posterior de audit_log (parse "status: X → Y") ──
function extractStatusFromAudit(string $detalhe): ?string {
    // Exemplo: "status: agendado_vendedor → em_rota"
    if (preg_match('/status:\s*\w+\s*→\s*(\w+)/i', $detalhe, $matches)) {
        return $matches[1];
    }
    return null;
}

// ─── 7. Extrai status anterior de audit_log ────────────────────
function extractStatusFromAuditPrevious(string $detalhe): ?string {
    if (preg_match('/status:\s*(\w+)\s*→/i', $detalhe, $matches)) {
        return $matches[1];
    }
    return null;
}

// ─── 8. Retorna classe de cor para status ──────────────────────
function getStatusColorClass(string $status): string {
    global $STATUS_LABELS;
    if (isset($STATUS_LABELS[$status])) {
        return $STATUS_LABELS[$status][1]; // Segunda posição = classes Tailwind
    }
    return 'bg-gray-600 text-white';
}

// ─── 9. Formata peso em kg com separador de milhar ────────────
function formatPeso(?float $kg): string {
    if (empty($kg)) return '0 kg';
    return number_format($kg, 0, ',', '.') . ' kg';
}

// ─── 10. Formata peso em toneladas com 2 casas decimais ──────────
function formatTons(?float $kg): string {
    if (empty($kg)) return '0 t';
    $tons = $kg / 1000;
    return number_format($tons, 2, ',', '.') . ' t';
}

// ─── 11. Monta string de alteração de status para exibição ────
function formatStatusChange(string $anterior, string $novo): string {
    global $STATUS_LABELS;

    $label_ant = $STATUS_LABELS[$anterior][0] ?? ucfirst(str_replace('_', ' ', $anterior));
    $label_novo = $STATUS_LABELS[$novo][0] ?? ucfirst(str_replace('_', ' ', $novo));

    return htmlspecialchars($label_ant) . ' → ' . htmlspecialchars($label_novo);
}

// ─── 12. Define período de datas baseado em seleção ───────────
function getPeriodoDatas(string $tipo = 'dia', ?string $data = null): array {
    if (empty($data)) $data = date('Y-m-d');

    $timestamp = strtotime($data);
    $timestamp_inicio = $timestamp;
    $timestamp_fim = $timestamp;

    switch ($tipo) {
        case 'dia':
            // Apenas o dia selecionado
            $timestamp_inicio = $timestamp;
            $timestamp_fim = $timestamp;
            break;

        case 'semana':
            // Segunda → Domingo desta semana
            $dia_semana = (int)date('N', $timestamp); // 1=Seg, 7=Dom
            $timestamp_inicio = strtotime('-' . ($dia_semana - 1) . ' days', $timestamp);
            $timestamp_fim = strtotime('+' . (7 - $dia_semana) . ' days', $timestamp);
            break;

        case 'mes':
            // Primeiro → Último dia do mês
            $timestamp_inicio = strtotime('first day of this month', $timestamp);
            $timestamp_fim = strtotime('last day of this month', $timestamp);
            break;

        default:
            break;
    }

    return [
        'inicio' => date('Y-m-d', $timestamp_inicio),
        'fim' => date('Y-m-d', $timestamp_fim),
    ];
}

// ─── 13. Formata período para exibição (ex: "23/03 - 29/03") ────
function formatPeriodo(string $data_inicio, string $data_fim): string {
    global $DIAS_SEMANA_ABREV;

    $di = strtotime($data_inicio);
    $df = strtotime($data_fim);

    if ($data_inicio === $data_fim) {
        $dia_semana = $DIAS_SEMANA_ABREV[date('l', $di)] ?? date('D', $di);
        return date('d/m', $di) . ' ' . $dia_semana;
    }

    $dia_s = date('d/m', $di);
    $dia_f = date('d/m', $df);

    return $dia_s . ' - ' . $dia_f;
}

// ─── 14. Retorna barra de progresso HTML para percentual ───────
function getProgressBar(float $percentual, float $min = 0, float $max = 100): string {
    $cor = 'bg-gray-600';
    if ($percentual >= 90) $cor = 'bg-green-600';
    elseif ($percentual >= 70) $cor = 'bg-blue-600';
    elseif ($percentual >= 50) $cor = 'bg-yellow-600';
    else $cor = 'bg-red-600';

    $width = ($percentual / $max) * 100;
    $width = max(0, min(100, $width));

    return sprintf(
        '<div class="w-full bg-gray-700 rounded h-2 overflow-hidden">
            <div class="%s h-full" style="width: %.1f%%; transition: width 0.3s ease;"></div>
        </div>
        <span class="text-xs text-gray-300 ml-2">%.1f%%</span>',
        $cor,
        $width,
        $percentual
    );
}

// ═══════════════════════════════════════════════════════════════════
// ─── FUNÇÕES DE VALIDAÇÃO DE DIAS DE FECHAMENTO ───────────────────
// ═══════════════════════════════════════════════════════════════════

// ─── 15. Retorna número do dia da semana (1=seg, 5=sex) ────────────
function getDiaSemanaDe(string $data): int {
    $timestamp = strtotime($data);
    if ($timestamp === false) return 0;
    return (int)date('N', $timestamp); // 1=Mon, 5=Fri
}

// ─── 16. Valida se uma data é válida para fechamento de rota ───────
function isDataValidaParaRota(?int $rota_id, string $data_fechamento, $pdo): bool {
    if (!$rota_id || empty($data_fechamento)) return false;

    try {
        $stmt = $pdo->prepare("SELECT dias_fechamento FROM rotas WHERE id = ?");
        $stmt->execute([$rota_id]);
        $rota = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$rota || !$rota['dias_fechamento']) return false;

        $dias_validos = json_decode($rota['dias_fechamento'], true);
        if (!is_array($dias_validos)) return false;

        $dia_semana = getDiaSemanaDe($data_fechamento);
        return in_array($dia_semana, $dias_validos);
    } catch (Throwable $e) {
        return false;
    }
}

// ─── 17. Retorna próxima data válida de fechamento para rota ───────
function getProximaDataFechamento(?int $rota_id, string $data_atual, $pdo): ?string {
    if (!$rota_id) return null;

    try {
        $stmt = $pdo->prepare("SELECT dias_fechamento FROM rotas WHERE id = ?");
        $stmt->execute([$rota_id]);
        $rota = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$rota || !$rota['dias_fechamento']) return null;

        $dias_validos = json_decode($rota['dias_fechamento'], true);
        if (!is_array($dias_validos)) return null;

        // Começa do dia atual e procura no máximo 7 dias
        $timestamp = strtotime($data_atual);
        for ($i = 0; $i <= 7; $i++) {
            $data_teste = date('Y-m-d', strtotime("+$i days", $timestamp));
            $dia_semana = getDiaSemanaDe($data_teste);

            if (in_array($dia_semana, $dias_validos)) {
                return $data_teste;
            }
        }
        return null;
    } catch (Throwable $e) {
        return null;
    }
}

// ─── 18. Retorna dias válidos formatados em PT-BR para rota ────────
function getDiasFormatadosRota(?int $rota_id, $pdo): string {
    if (!$rota_id) return '—';

    try {
        $stmt = $pdo->prepare("SELECT dias_fechamento FROM rotas WHERE id = ?");
        $stmt->execute([$rota_id]);
        $rota = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$rota || !$rota['dias_fechamento']) return '—';

        $dias_validos = json_decode($rota['dias_fechamento'], true);
        if (!is_array($dias_validos)) return '—';

        $dias_pt = ['—', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex'];
        $labels = array_map(fn($d) => $dias_pt[$d] ?? '?', $dias_validos);

        return implode(', ', $labels);
    } catch (Throwable $e) {
        return '—';
    }
}

// ─── 19. Valida múltiplos dias (array com números 1-5) ────────────
function validarDiasFechamento($dias): bool {
    if (!is_array($dias) || empty($dias)) return false;

    foreach ($dias as $dia) {
        $d = (int)$dia;
        if ($d < 1 || $d > 5) return false;
    }
    return true;
}

?>
