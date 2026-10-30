<noscript><style>.od-orbita{opacity:1;visibility:visible}.od-orbita .palco,.od-orbita .legenda{display:none}</style></noscript>
<section class="od-orbita" data-home-orbita aria-labelledby="orbita-titulo">
  <div class="hero">
    <div class="texto">
      <h1 id="orbita-titulo">Sua análise<br><em>no centro</em><br class="so-movel"> de tudo.</h1>
      <p class="frase">Reúna consultas, certidões e processos em um só lugar.</p>
      {{-- Opção A de docs/comercial/landing/busca-no-hero.md: a busca é a ação principal do hero e
           o cadastro desce para link discreto. A seção de baixo mantém a própria cópia do campo;
           esta aqui recebe ids próprios (`busca-hero`) para não repetir id no documento. --}}
      <div class="busca-hero">
        @include('landing_page.partials.home.busca', ['buscaId' => 'busca-hero'])
      </div>
      <a class="cta-leve" id="cta" href="{{ route('signup') }}">ou crie sua conta grátis
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
      </a>
    </div>

    <div class="palco" id="palco" role="group" aria-label="Órbita de recursos: cada cartão entrega informações à pasta no centro">
      <canvas aria-hidden="true" class="luz luz--fundo" data-luz="fundo"></canvas>
      <div class="aura" aria-hidden="true"></div>
      <div class="piso" aria-hidden="true"></div>
      <div class="pasta" aria-hidden="true">
        <div class="pasta__fundo"></div>
        <div class="pasta__brilho"></div>
        <div class="pasta__papel p1"></div>
        <div class="pasta__papel p2"></div>
        <div class="pasta__papel p3"><b></b><i></i><i></i><i></i><i></i><i></i><i></i><i></i><span class="varredura"></span></div>
        <div class="pasta__frente"></div>
      </div>
      <canvas aria-hidden="true" class="luz luz--frente" data-luz="frente"></canvas>

      <button class="cartao" type="button" data-nome="Certidões" data-ordem-movel="0"><span class="folha" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5"/><path d="M14 3l5 5h-5z"/><path d="M8 10h6M8 13h4"/><circle cx="17" cy="15.5" r="2.6"/><path d="M15.6 17.8 15 21l2-1 2 1-.6-3.2"/></svg><i></i><i></i><i></i></span><span class="rotulo">Certidões<small>Federal, estadual e trabalhista</small></span></button>
      <button class="cartao" type="button" data-nome="Imóveis" data-so-largo><span class="folha" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10"/><path d="M10 20v-5.5h4V20"/></svg><i></i><i></i><i></i></span><span class="rotulo">Imóveis<small>Matrículas e pesquisa de bens</small></span></button>
      <button class="cartao" type="button" data-nome="Investigação" data-ordem-movel="1"><span class="folha" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10.5" cy="10.5" r="6.3"/><path d="m15.2 15.2 5.3 5.3"/><circle cx="10.5" cy="9" r="1.7"/><path d="M7.7 13.3c.6-1.3 1.6-2 2.8-2s2.2.7 2.8 2"/></svg><i></i><i></i><i></i></span><span class="rotulo">Investigação<small>Localização, vínculos e crédito</small></span></button>
      <button class="cartao" type="button" data-nome="Processos" data-ordem-movel="2"><span class="folha" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5V20M7.5 20h9M4.5 7h15"/><path d="M7 7 4 13.5h6z"/><path d="M17 7l-3 6.5h6z"/></svg><i></i><i></i><i></i></span><span class="rotulo">Processos<small>Ações em que a parte aparece</small></span></button>
      <button class="cartao" type="button" data-nome="Monitoramento" data-so-largo><span class="folha" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><path d="M12 12 17.6 6.4"/><circle cx="12" cy="12" r="1" fill="currentColor"/></svg><i></i><i></i><i></i></span><span class="rotulo">Monitoramento<small>Avisa quando algo muda</small></span></button>
      <button class="cartao" type="button" data-nome="Diligência" data-ordem-movel="3"><span class="folha" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5.5" y="4.5" width="13" height="16" rx="2"/><path d="M9.5 4.5v-1h5v1"/><path d="m8.4 10 1.3 1.3 2.4-2.6M14.2 10.2h1.9M8.4 15.4l1.3 1.3 2.4-2.6M14.2 15.6h1.9"/></svg><i></i><i></i><i></i></span><span class="rotulo">Diligência<small>Riscos da parte antes do negócio</small></span></button>

      <div class="recebido" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg><span></span></div>
      <div class="recebido" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg><span></span></div>
      <div class="recebido" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg><span></span></div>
    </div>
    <p class="legenda" id="legenda" aria-live="polite"><b></b><span></span></p>
  </div>

</section>
