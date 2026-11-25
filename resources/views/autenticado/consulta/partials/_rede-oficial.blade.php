<link rel="stylesheet" href="/css/rede-oficial.css?v={{ @filemtime(public_path('css/rede-oficial.css')) }}">
<section id="consulta-lote-card" class="rede-oficial {{ ($redeOculta ?? false) ? 'hidden' : '' }}" aria-label="Acompanhamento da consulta">
    <div class="rede-identidade">
        <div><strong data-rede-identidade>Alvos da consulta</strong><p data-rede-documento></p></div>
        <a href="{{ route('app.consulta.historico') }}" data-link class="rede-btn">Continuar trabalhando · Histórico</a>
    </div>
    <div class="rede-stage">
        <header class="rede-head">
            <div><p class="rede-status" data-rede-status role="status">Aguardando execução</p><h2>Fontes conectadas.<br> Seu dossiê toma forma.</h2><p>As respostas aparecem abaixo conforme chegam. Selecione uma fonte para rever seus dados.</p></div>
            <div class="rede-tempo"><strong data-rede-tempo>-</strong><span>tempo decorrido</span></div>
        </header>
        <div class="rede-map">
            <span class="rede-caption">Rede OficialData</span><span class="rede-caption-right" data-rede-ordem></span>
            <svg class="rede-conexoes" aria-hidden="true"></svg>
            <div class="rede-centro"><div class="rede-selo" aria-hidden="true"><svg class="rede-borda" viewBox="0 0 86 86"><rect x="3" y="3" width="80" height="80" rx="24" pathLength="100" data-rede-borda stroke-dasharray="0 100"/></svg><img src="{{ asset('binary_files/logo/oficialdata-symbol-white.png') }}" alt="" width="58" height="58"></div><h3>Dossiê OficialData</h3><button class="rede-alvo" type="button" data-rede-abrir-alvos aria-expanded="false" aria-controls="rede-lista-alvos"><span>Alvo em consulta</span><strong data-rede-alvo-nome>Aguardando identificação</strong><span data-rede-alvo-documento></span><span data-rede-alvos-total>Explorar alvos ↓</span></button></div>
            <div class="rede-nodes"></div>
        </div>
        <footer class="rede-caption-bottom"><span data-rede-contagem>Respostas preservadas</span><span data-rede-mensagem>O andamento das fontes aparece nesta rede.</span></footer>
    </div>
    <div class="rede-map-nav" hidden><button type="button" class="rede-btn" data-rede-anterior>Fontes anteriores</button><span data-rede-pagina></span><button type="button" class="rede-btn" data-rede-proxima>Próximas fontes</button></div>
    <div id="rede-lista-alvos" class="rede-lista" hidden><label for="rede-alvo-select">Explorar os alvos deste lote</label><select id="rede-alvo-select"></select><p>Alvos podem ser processados em paralelo. A ordem abaixo pertence ao alvo selecionado.</p></div>
    <section class="rede-inspect" aria-label="Detalhes da fonte selecionada"><div><p>Fonte selecionada</p><h3 data-rede-fonte-nome>Selecione uma fonte</h3><span data-rede-fonte-estado></span></div><p data-rede-explicacao>O andamento será atualizado com dados reais.</p><button type="button" class="rede-btn" data-rede-resposta hidden>Tentar abrir resposta novamente</button></section>
    <div class="rede-resposta" data-rede-resposta-html role="region" aria-label="Resposta e comprovantes da fonte selecionada" hidden></div>
    <section class="rede-tray" aria-label="Acompanhamento horizontal das fontes"><h3>De fonte em fonte.</h3><p>Explore respostas já preservadas, sem interromper o acompanhamento.</p><div class="rede-tray-items"></div></section>
    <section class="rede-atividade"><h3>O que já aconteceu</h3><ul data-rede-atividade></ul></section>
    <p class="rede-nota">Você pode continuar seu trabalho e retornar pelo histórico. A consulta continua em segundo plano.</p>
</section>
