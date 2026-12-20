@php
    // A prévia e a ficha completa usam os mesmos dados fictícios.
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
        <x-landing-contato />
      </div>
      <p id="topo-nota" class="home-topo__nota">Conta grátis, sem cartão. Você vê o preço antes de confirmar cada consulta.</p>
      <a class="home-topo__cnpj" href="{{ route('consulta') }}">CNPJ grátis, sem cadastro <span aria-hidden="true">→</span></a>
    </div>

    <figure class="rede" data-rede aria-labelledby="rede-titulo rede-nome">
      <figcaption class="rede__cab">
        <strong id="rede-titulo">Ficha de investigação</strong>
        <span>Dados fictícios</span>
      </figcaption>
      <div class="rede__corpo">
        <div class="rede__legenda">
          <div class="rede__retrato">
            <img src="{{ asset('images/landing/home/maria-gravura.webp') }}" width="576" height="576" alt="" fetchpriority="high">
          </div>
          <strong id="rede-nome">{{ $ficha['nome'] }}</strong>
          <span>Pessoa física</span>
          <a href="#fechamento">Ver ficha de exemplo <span aria-hidden="true">↓</span></a>
        </div>
        <ul class="rede__achados" role="list">
          @foreach ($achados as $assunto => $achado)
            <li>
              <a href="#cat-{{ $assunto }}" data-rede-card>
                <svg class="rede__icone" aria-hidden="true"><use href="#od-cat-{{ $assunto }}"/></svg>
                <span class="rede__dado">
                  <span @class(['sr-only' => $assunto !== 'empresas']) data-rede-categoria>{{ $achado['rotulo'] }}</span>
                  <strong>{{ $achado['valor'] }}</strong>
                  <span class="rede__fonte">{{ $achado['origem'] }}</span>
                </span>
              </a>
            </li>
          @endforeach
        </ul>
      </div>
    </figure>
  </div>
</section>
