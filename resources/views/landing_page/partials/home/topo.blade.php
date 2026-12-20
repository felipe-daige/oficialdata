@php
    // A prévia e a ficha completa usam os mesmos dados fictícios.
    $icones = \App\Support\Landing\PaginasPublico::ICONES;
    $itens = $ficha['linhas'];
    $achados = [
        'empresas' => ['rotulo' => $itens['vinculo']['valor'].' da'] + $itens['empresa'],
        'imoveis' => $itens['imoveis'],
        'juridico' => $ficha['atencao']['processos'],
        'dividas' => $ficha['atencao']['protestos'],
    ];
@endphp
<section id="topo" class="home-topo" data-home-topo aria-labelledby="topo-titulo">
  <div class="wrap home-topo__in">
    <div class="home-topo__texto">
      <p class="home-topo__olho">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="6" cy="12" r="3"/><circle cx="18" cy="5" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.5 10.5 7-4m-7 7 7 4"/></svg>
        Pessoas, empresas e patrimônio
      </p>
      <h1 id="topo-titulo">Quem você quer <span>investigar?</span></h1>
      <p class="home-topo__apoio">Comece com um nome, CPF ou CNPJ. Siga os vínculos entre sócios e empresas, localize bens e consulte processos.</p>
      <div class="home-topo__acoes">
        <a class="btn home-cta" href="{{ route('signup') }}" aria-describedby="topo-nota">
          Iniciar investigação
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </a>
        <a class="btn home-cta home-cta--claro" href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12ZM10 8.5l-1 1c0 2.5 3 5.5 5.5 5.5l1-1-2-1-1 1a6 6 0 0 1-2.5-2.5l1-1Z"/></svg>
          Falar com especialista
        </a>
      </div>
      <p id="topo-nota" class="home-topo__nota">Conta grátis, sem cartão. Você vê o preço antes de confirmar cada consulta.</p>
      <a class="home-topo__cnpj" href="{{ route('consulta') }}">CNPJ grátis, sem cadastro <span aria-hidden="true">→</span></a>
    </div>

    <figure class="rede" data-rede aria-labelledby="rede-legenda">
      <div class="rede__mapa">
        <svg class="rede__linhas" viewBox="0 0 600 360" preserveAspectRatio="none" aria-hidden="true">
          <path d="M300 162H198Q180 162 180 144V87Q180 69 162 69H135M300 162H394Q412 162 412 144V117Q412 99 430 99H470"/>
          <path d="M300 198H190Q172 198 172 216V243Q172 261 154 261H115M300 198H400Q418 198 418 216V273Q418 291 436 291H480"/>
          <circle cx="180" cy="118" r="5"/><circle cx="172" cy="221" r="5"/>
          <circle cx="412" cy="132" r="5"/><circle cx="418" cy="229" r="5"/>
        </svg>
        <img class="rede__pasta" src="{{ asset('images/landing/home/caso.webp') }}" width="760" height="760" alt="" fetchpriority="high">
        <ul class="rede__achados" role="list">
          @foreach ($achados as $assunto => $achado)
            <li class="rede__card">
              <a href="#cat-{{ $assunto }}" data-rede-card>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icones[$achado['icone']] }}"/></svg>
                <span data-rede-categoria>{{ $achado['rotulo'] }}</span>
                <strong>{{ $achado['valor'] }}</strong>
                <span class="rede__fonte">{{ $achado['origem'] }}</span>
              </a>
            </li>
          @endforeach
        </ul>
      </div>
      <figcaption class="rede__legenda" id="rede-legenda">
        <span class="rede__avatar" aria-hidden="true">{{ $ficha['iniciais'] }}</span>
        <span><strong>{{ $ficha['nome'] }}</strong>Dados fictícios</span>
        <a href="#fechamento">Ver ficha de exemplo <span aria-hidden="true">↓</span></a>
      </figcaption>
    </figure>
  </div>
</section>
