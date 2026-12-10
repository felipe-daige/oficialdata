@php
    // Página por público (09/12/2026): o molde aprovado pelo Felipe em artifact, um só para os quatro
    // públicos. Texto em App\Support\Landing\PaginasPublico; números e logos resolvidos lá, nunca aqui.
    // Mora dentro de .home-live para herdar os tokens de tema, os botões e o JS das perguntas da home.
    $p = $pagina;
    $icone = fn (string $chave) => \App\Support\Landing\PaginasPublico::ICONES[$chave] ?? \App\Support\Landing\PaginasPublico::ICONES['ok'];
    $cadastro = $p['persona'] ? route('signup', ['persona' => $p['persona']]) : route('signup');
    $whats = config('support.comercial_whatsapp_url');
    $cat = $p['catalogo'];
    $grande = $cat['grande'];
    $alertas = collect($p['ficha']['linhas'])->where(4, 'alerta')->count();
    $vitrineCartorio = route('solucoes.ferramenta', ['ferramenta' => 'imoveis']);
@endphp
<div class="home-live publico" data-home-live data-publico="{{ $p['slug'] }}">

<section id="topo" class="pub-topo" aria-labelledby="topo-titulo">
  <div class="wrap pub-topo__in">
    <div class="pub-topo__texto">
      <p class="pub-topo__olho" data-publico-olho><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $p['icone'] }}"/></svg>{{ $p['olho'] }}</p>
      <h1 id="topo-titulo">{{ $p['titulo'] }} <span>{{ $p['destaque'] }}</span></h1>
      <p class="pub-topo__apoio">{{ $p['apoio'] }}</p>
      <div class="pub-topo__acoes">
        <a class="btn btn--primary pub-topo__cta" href="{{ $cadastro }}">Começar grátis</a>
        <a class="btn btn--ghost pub-topo__cta pub-topo__cta--contato" href="{{ $whats }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>Falar com especialista</a>
      </div>
      <p class="pub-topo__nota">Conta grátis, sem cartão. Nos planos, as consultas do dia são de graça.</p>
    </div>

    <figure class="pub-ficha" data-publico-ficha>
      <div class="pub-ficha__cab">
        <span class="pub-ficha__avatar" aria-hidden="true">{{ $p['ficha']['iniciais'] }}</span>
        <div class="pub-ficha__quem"><p class="pub-ficha__nome">{{ $p['ficha']['nome'] }}</p><p class="pub-ficha__papel">{{ $p['ficha']['papel'] }}</p></div>
        <span class="pub-ficha__selo">{{ count($p['ficha']['linhas']) }} achados</span>
      </div>
      <ul class="pub-ficha__linhas">
        @foreach ($p['ficha']['linhas'] as [$ic, $rotulo, $origem, $valor, $tom])
          <li class="pub-linha pub-linha--{{ $tom }}" data-ficha-linha>
            <span class="pub-linha__icone"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone($ic) }}"/></svg></span>
            <span class="pub-linha__txt"><b>{{ $rotulo }}</b><small>{{ $origem }}</small></span>
            <span class="pub-linha__valor">{{ $valor }}</span>
          </li>
        @endforeach
      </ul>
      <figcaption>Exemplo com dados fictícios · certidões e matrículas em PDF</figcaption>
    </figure>
  </div>

  <div class="pub-fontes" data-publico-fontes>
    <div class="wrap pub-fontes__in">
      <span class="pub-fontes__rotulo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone('escudo') }}"/></svg>Fontes oficiais</span>
      <ul>
        @foreach ($p['fontes'] as $fonte)
          <li>{{ $fonte }}</li>
        @endforeach
      </ul>
    </div>
  </div>
</section>

<section class="pub-fases" id="fases" aria-labelledby="fases-titulo">
  <div class="wrap">
    <p class="pub-olho">{{ $p['fases_olho'] }}</p>
    <h2 id="fases-titulo">{{ $p['fases_titulo'] }}</h2>
    <div class="pub-fases__trilho">
      @foreach ($p['fases'] as $i => [$fase, $pergunta, $linhas])
        <article class="pub-fase" data-fase>
          <div class="pub-fase__marco"><span class="pub-fase__n" aria-hidden="true">{{ $i + 1 }}</span><span class="pub-fase__rotulo">{{ $fase }}</span></div>
          <h3>{{ $pergunta }}</h3>
          <div class="pub-fase__resposta">
            <p>A resposta</p>
            <ul>
              @foreach ($linhas as [$ic, $rotulo, $valor, $tom])
                <li class="pub-linha pub-linha--{{ $tom }}" data-fase-linha>
                  <span class="pub-linha__icone"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone($ic) }}"/></svg></span>
                  <span class="pub-linha__txt"><b>{{ $rotulo }}</b></span>
                  <span class="pub-linha__valor">{{ $valor }}</span>
                </li>
              @endforeach
            </ul>
          </div>
        </article>
      @endforeach
    </div>
  </div>
</section>

<section class="pub-cat" id="catalogo" aria-labelledby="catalogo-titulo">
  <div class="wrap">
    <div class="pub-cat__cab">
      <div>
        <p class="pub-cat__olho">{{ $cat['olho'] }}</p>
        <h2 id="catalogo-titulo">{{ $cat['titulo'] }} <br>Num lugar só.</h2>
      </div>
      <button type="button" class="pub-cat__todas" data-abrir="modal-catalogo" data-catalogo-todas>Ver as {{ $cat['total'] }} consultas →</button>
    </div>

    <div class="pub-cat__grade">
      <button type="button" class="pub-bloco pub-bloco--grande" data-bloco-grande data-abrir="modal-catalogo" data-cat-abrir-assunto="{{ $grande['assunto'] }}" aria-label="{{ $grande['nome'] }}: ver as consultas no catálogo">
        <span class="pub-bloco__topo">
          <span class="pub-bloco__titulo"><span class="pub-bloco__nome">{{ $grande['nome'] }}</span><span class="pub-bloco__sub">{{ $grande['sub'] }}</span></span>
          @if ($grande['numero'])
            <span class="pub-bloco__num"><span data-contagem="{{ $grande['contagem'] }}">{{ $grande['numero'] }}</span><small>consultas</small></span>
          @endif
        </span>
        @if (! empty($grande['parede']))
          <span class="pub-parede" style="--parede-colunas: {{ $grande['colunas'] }}">
            @foreach ($grande['parede'] as $logo)
              <span class="pub-placa" @if ($logo['fundo']) style="--placa-fundo: {{ $logo['fundo'] }}" @endif>
                @if ($logo['simbolo'])
                  <span class="pub-placa__janela" style="aspect-ratio: {{ $logo['simbolo'] }} / 32"><img src="{{ $logo['url'] }}" alt="" loading="lazy" decoding="async"></span>
                @else
                  <img src="{{ $logo['url'] }}" alt="" loading="lazy" decoding="async">
                @endif
              </span>
            @endforeach
            @if (($grande['mais'] ?? 0) > 0)
              <span class="pub-placa pub-placa--mais">+{{ $grande['mais'] }}</span>
            @endif
          </span>
        @else
          @if ($grande['logos'] !== [])
            <span class="pub-pilha">
              @foreach ($grande['logos'] as $logo)
                <span><img src="{{ $logo['url'] }}" alt="" loading="lazy" decoding="async"></span>
              @endforeach
            </span>
          @endif
          <span class="pub-itens">
            @foreach ($grande['itens'] ?? [] as $item)
              <span>{{ $item }}</span>
            @endforeach
          </span>
        @endif
        <span class="pub-bloco__rodape"><span>{{ $grande['rodape'] ?? '' }}</span><span class="pub-bloco__ver">Ver consultas →</span></span>
      </button>

      @foreach ($cat['blocos'] as $bloco)
        <button type="button" class="pub-bloco" data-abrir="modal-catalogo" data-cat-abrir-assunto="{{ $bloco['assunto'] }}" aria-label="{{ $bloco['nome'] }}: ver as consultas no catálogo">
          <span class="pub-bloco__topo">
            @if ($bloco['logos'] !== [])
              <span class="pub-pilha">
                @foreach ($bloco['logos'] as $logo)
                  <span><img src="{{ $logo['url'] }}" alt="" loading="lazy" decoding="async"></span>
                @endforeach
              </span>
            @else
              <span class="pub-bloco__icone"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone($bloco['icone'] ?? 'ok') }}"/></svg></span>
            @endif
            @if ($bloco['numero'])
              <span class="pub-bloco__num"><span data-contagem="{{ $bloco['contagem'] }}">{{ $bloco['numero'] }}</span><small>consultas</small></span>
            @endif
          </span>
          <span class="pub-bloco__nome">{{ $bloco['nome'] }}</span>
          <span class="pub-bloco__sub">{{ $bloco['sub'] }}</span>
          <span class="pub-bloco__orgaos">{{ $bloco['orgaos'] }}</span>
        </button>
      @endforeach
    </div>

    <div class="pub-rolo" data-pub-rolo>
      <span class="pub-rolo__rotulo">E mais</span>
      <div class="pub-rolo__janela">
        <div class="pub-rolo__trilho">
          @foreach ([false, true] as $copia)
            <ul @if ($copia) aria-hidden="true" @endif>
              @foreach ($cat['rolo'] as $orgao)
                <li><span class="pub-rolo__logo"><img src="{{ $orgao['url'] }}" alt="" loading="lazy" decoding="async"></span>{{ $orgao['nome'] }}</li>
              @endforeach
            </ul>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</section>

@if (! empty($p['cartorio']['frentes']))
<section class="pub-cartorio" id="cartorio" aria-labelledby="cartorio-titulo">
  <div class="wrap">
    <div class="pub-cartorio__cab">
      <div>
        <p class="pub-olho">{{ $p['cartorio']['olho'] }}</p>
        <h2 id="cartorio-titulo">{{ $p['cartorio']['titulo'] }}</h2>
        <p class="pub-cartorio__apoio">{{ $p['cartorio']['apoio'] }}</p>
      </div>
      <a class="btn btn--ghost pub-cartorio__todos" href="{{ $vitrineCartorio }}">{{ $p['cartorio']['acao'] }} →</a>
    </div>
    <div class="pub-cartorio__grade">
      @foreach ($p['cartorio']['frentes'] as $frente)
        <a class="pub-frente" href="{{ $vitrineCartorio }}#{{ $frente['ancora'] }}" data-frente>
          <span class="pub-frente__topo">
            <span class="pub-frente__icone"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone($frente['icone']) }}"/></svg></span>
            <span class="pub-frente__rotulo">{{ $frente['rotulo'] }}</span>
          </span>
          <h3>{{ $frente['titulo'] }}</h3>
          <ul>
            @foreach ($frente['itens'] as $item)
              <li data-frente-item><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone('ok') }}"/></svg><span>{{ $item['nome'] }}</span>@if ($item['em_breve'])<em>Em breve</em>@endif</li>
            @endforeach
          </ul>
          <span class="pub-frente__mais">{{ $frente['total'] > count($frente['itens']) ? '+'.($frente['total'] - count($frente['itens'])).' '.($frente['total'] - count($frente['itens']) === 1 ? 'pedido' : 'pedidos') : 'Ver o pedido' }} →</span>
        </a>
      @endforeach
    </div>
  </div>
</section>
@endif

<section class="pub-dossie" id="dossie" aria-labelledby="dossie-titulo">
  <div class="wrap pub-dossie__in">
    <div class="pub-dossie__texto">
      <p class="pub-olho">Relatório pronto</p>
      <h2 id="dossie-titulo">Tudo num dossiê em PDF.</h2>
      <p class="pub-dossie__apoio">Junte as consultas num relatório com a origem de cada dado, {{ $p['dossie'] }}</p>
      <ul>
        <li>Bens, processos e dívidas num lugar só</li>
        <li>Pontos de atenção destacados</li>
        <li>Conferível por código, com a origem de cada dado</li>
      </ul>
    </div>
    <div class="pub-pdf" role="img" aria-label="Exemplo de dossiê em PDF com dados fictícios">
      <div class="pub-pdf__folha">
        <div class="pub-pdf__cab"><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone('doc') }}"/></svg>Dossiê</span><small>PDF</small></div>
        <p class="pub-pdf__nome">{{ $p['ficha']['nome'] }}</p>
        <p class="pub-pdf__doc">{{ $p['ficha']['papel'] }}</p>
        @if ($alertas > 0)
          <span class="pub-pdf__atencao">Atenção: {{ $alertas }} {{ $alertas === 1 ? 'ponto' : 'pontos' }}</span>
        @endif
        @foreach (array_slice($p['ficha']['linhas'], 0, 4) as [$ic, $rotulo, $origem, $valor, $tom])
          <div class="pub-pdf__linha"><span>{{ $rotulo }}</span><span class="pub-linha__valor pub-linha--{{ $tom }}">{{ $valor }}</span></div>
        @endforeach
        <div class="pub-pdf__barras"><i></i><i></i><i></i></div>
        <p class="pub-pdf__rodape">Cada dado com a origem. Conferível pelo código do documento.</p>
      </div>
    </div>
  </div>
</section>

@include('landing_page.partials.home.como-funciona')
@include('landing_page.partials.home.planos')

<section class="sec sec--faq" id="duvidas" aria-labelledby="duvidas-titulo"><div class="wrap">
  <div class="sec__head"><h2 id="duvidas-titulo">Perguntas frequentes</h2></div>
  <div class="faq">
    @foreach ($p['faq'] as [$pergunta, $resposta])
      <details><summary>{{ $pergunta }}</summary><p>{{ $resposta }}</p></details>
    @endforeach
  </div>
</div></section>

@include('landing_page.partials.home.fechamento', ['fechoTitulo' => $p['fecho'], 'fechoCadastro' => $cadastro])

@include('landing_page.partials.modal-catalogo', ['id' => 'modal-catalogo', 'fontes' => $catalogoFontes, 'totalPj' => $catalogoFontesPj, 'totalPf' => $catalogoFontesPf, 'semPreco' => true])
</div>
