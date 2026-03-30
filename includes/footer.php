</main>
<footer class="bg-gray-800 border-t border-gray-700 text-center p-6 mt-10 text-gray-500 text-sm">
    <div class="flex flex-col md:flex-row justify-center items-center gap-2">
        <span>© <?= date('Y') ?> Agendamentos Gasômetro — Powered by Pedro Ferreira</span>
        <!-- Botão instalar PWA (aparece só quando disponível) -->
        <button id="pwa-install-btn" 
                class="hidden ml-4 bg-[var(--primary)] text-white text-xs px-4 py-2 rounded-full font-medium hover:opacity-90 transition"
                onclick="deferredPrompt && deferredPrompt.prompt()">
            <i class="fas fa-download mr-1"></i> Instalar App
        </button>
    </div>
</footer>

<!--
    ============================================================
    POLLING LEVE — Atualização em tempo real sem SSE/WebSocket
    ============================================================
    Estratégia: fetch a cada POLL_INTERVAL ms para a api/poll.php.
    A resposta é pequena (JSON ~120 bytes). Se "changed" for true,
    recarrega a página para atualizar os dados. O intervalo aumenta
    automaticamente quando a aba fica em segundo plano (Page Visibility API)
    para economizar requisições.
    Consumo estimado: ~1 req/30s por aba ativa = baixíssimo.
-->
<script>
(function() {
    // Intervalo base configurável via admin/configuracoes
    // O dashboard_geral usa seu próprio timer (mais longo)
    const POLL_ACTIVE   = 20;
    const POLL_INACTIVE = 60;

    // Detecta o contexto da página atual para filtrar mudanças relevantes
    const path = window.location.pathname;
    let ctx = 'geral';
    if (path.includes('cancelamentos'))    ctx = 'cancelamentos';
    else if (path.includes('devolucoes'))  ctx = 'devolucoes';
    else if (path.includes('corte'))       ctx = 'cortes';

    let lastSince = Math.floor(Date.now() / 1000);
    let timerId   = null;

    function scheduleNext(active) {
        clearTimeout(timerId);
        timerId = setTimeout(doPoll, (active ? POLL_ACTIVE : POLL_INACTIVE) * 1000);
    }

    function doPoll() {
        fetch('/api/poll.php?since=' + lastSince + '&ctx=' + ctx)
            .then(r => r.ok ? r.json() : null)
            .then(data => {
                if (!data || !data.ok) return;

                // Atualiza timestamp para próximo ciclo
                lastSince = data.server_time;

                // Atualiza badge de notificações no sino
                const bellBadge = document.getElementById('bell-badge');
                if (bellBadge) {
                    if (data.notif_count > 0) {
                        bellBadge.textContent = data.notif_count;
                        bellBadge.classList.remove('hidden');
                    } else {
                        bellBadge.classList.add('hidden');
                    }
                }

                // Recarrega a página se houve mudança relevante no contexto
                if (data.changed) {
                    // Pequeno delay para não interromper ação do usuário
                    setTimeout(() => location.reload(), 800);
                    return; // não agenda próximo poll
                }
            })
            .catch(() => { /* silencioso — servidor offline temporariamente */ })
            .finally(() => {
                scheduleNext(!document.hidden);
            });
    }

    // Ajusta velocidade do polling quando visibilidade da aba muda
    document.addEventListener('visibilitychange', () => {
        scheduleNext(!document.hidden);
    });

    // Inicia o polling na primeira vez
    scheduleNext(true);
})();
</script>
</body>
</html>
