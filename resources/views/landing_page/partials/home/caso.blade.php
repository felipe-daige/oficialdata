@php
    $linhas = $ficha['linhas'];
    $grupos = [
        'Dados pessoais' => ['cpf', 'renda', 'telefone', 'endereco'],
        $ficha['secao'] => ['imoveis', 'veiculo', 'empresa', 'vinculo'],
    ];
    $vinculos = [
        'imoveis' => [
            'assunto' => 'imoveis',
            'rotulo' => '2 imóveis',
            'detalhe' => 'Casa e apartamento',
            'resultado' => 'Casa e apartamento',
            'origem' => $linhas['imoveis']['origem'],
            'registro' => 'Matrículas 12.345 e 18.072',
        ],
        'empresa' => [
            'assunto' => 'empresas',
            'rotulo' => $linhas['empresa']['valor'],
            'detalhe' => 'Maria é sócia',
            'resultado' => $linhas['vinculo']['valor'].' da '.$linhas['empresa']['valor'],
            'origem' => $linhas['empresa']['origem'],
            'registro' => 'Quadro societário',
        ],
        'processos' => [
            'assunto' => 'juridico',
            'rotulo' => $ficha['atencao']['processos']['valor'],
            'detalhe' => $ficha['atencao']['processos']['origem'],
            'resultado' => '2 ações no TJSP e 1 no TRF3',
            'origem' => 'Tribunais',
            'registro' => 'Pesquisa por CPF',
        ],
    ];
@endphp

<div class="fecho__texto">
  <div class="caso-chamada">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
      <circle cx="5" cy="12" r="3"/><circle cx="18" cy="5" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8 10.5 7-4m-7 7 7 4"/>
    </svg>
    Exemplo interativo
  </div>
  <h2 id="fecho-titulo">{{ $ficha['titulo'] }} <span>{{ $ficha['destaque'] }}</span></h2>
  <p>{{ $ficha['apoio'] }}</p>

  <fieldset class="caso-mapa">
    <legend class="sr-only">Escolha um vínculo para destacar na ficha</legend>
    <div class="caso-mapa__cena">
      <img src="{{ asset('images/landing/home/vinculos-maria.svg') }}" alt="" width="660" height="240" loading="lazy" decoding="async">
      @foreach ($vinculos as $id => $vinculo)
        <label class="caso-pino caso-pino--{{ $id }}">
          <input type="radio" name="vinculo-exemplo" value="{{ $id }}" aria-controls="caso-destaque" @checked($id === 'empresa')>
          <span><strong>{{ $vinculo['rotulo'] }}</strong><small>{{ $vinculo['detalhe'] }}</small></span>
        </label>
      @endforeach
    </div>
    <span class="caso-mapa__instrucao">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" aria-hidden="true">
        <path d="M9 4V2M5 6 3 4m1 6H2m12-4 2-2M9 8l11 5-5 2-2 5Z"/>
      </svg>
      Escolha um resultado para ver a fonte.
    </span>
  </fieldset>
</div>

<figure class="caso-pasta">
  <figcaption>
    <span class="caso-pasta__marca">
      <span class="caso-pasta__titulo">{{ $ficha['historia'] }}</span>
      <span class="caso-pasta__curto" aria-hidden="true">Ficha</span>
    </span>
    <label class="caso-fontes">
      <input type="checkbox" role="switch" aria-controls="caso-linhas">
      <span>Ver fontes</span>
    </label>
    @if ($fechoPdf)
      <a href="{{ $fechoPdf }}" target="_blank" rel="noopener">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
          <path d="M12 3v12m-5-5 5 5 5-5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/>
        </svg>
        <span>Ver <span class="caso-pdf__longo">exemplo do </span>PDF</span>
      </a>
    @endif
  </figcaption>

  <div class="caso-ficha" data-fecho-ficha>
    <div class="caso-cab">
      <span class="caso-cab__selo" aria-hidden="true">{{ $ficha['iniciais'] }}</span>
      <div class="caso-cab__nome">
        <strong>{{ $ficha['nome'] }}</strong>
        <span>{{ $ficha['documento'] }}</span>
      </div>
      <div class="caso-cab__meta">
        <strong>Dados fictícios</strong>
        <span><span class="sr-only">Consultado em </span>{{ $ficha['consultado_em'] }}</span>
      </div>
    </div>

    <div class="caso-destaque" id="caso-destaque" aria-live="polite" aria-atomic="true">
      @foreach ($vinculos as $id => $vinculo)
        <div class="caso-destaque__item caso-destaque__item--{{ $id }}">
          <svg aria-hidden="true"><use href="#od-cat-{{ $vinculo['assunto'] }}"/></svg>
          <div>
            <strong>{{ $vinculo['resultado'] }}</strong>
            <span>{{ $vinculo['origem'] }} · {{ $vinculo['registro'] }}</span>
          </div>
        </div>
      @endforeach
    </div>

    <x-convite-ficha origem="caso" />

    <div class="caso-grupos" id="caso-linhas">
      @foreach ($grupos as $titulo => $chaves)
        <div>
          <h3>{{ $titulo }}</h3>
          <ul class="caso-linhas" role="list">
            @foreach ($chaves as $chave)
              @php($linha = $linhas[$chave])
              <li data-fecho-linha="{{ $chave }}">
                <span class="fecho-linha__rotulo">{{ $linha['rotulo'] }}</span>
                <strong @class(['caso-regular' => $chave === 'cpf' && $linha['valor'] === 'Regular'])>{{ $linha['valor'] }}</strong>
                <span class="caso-linhas__origem"><span class="sr-only">Fonte </span>{{ $linha['origem'] }}</span>
              </li>
            @endforeach
          </ul>
        </div>
      @endforeach
    </div>

    <div class="caso-atencao">
      <h3>Pontos de atenção</h3>
      <ul class="caso-alertas" role="list">
        @foreach ($ficha['atencao'] as $chave => $item)
          <li data-fecho-atencao="{{ $chave }}">
            <svg aria-hidden="true"><use href="#od-cat-{{ $chave === 'processos' ? 'juridico' : 'dividas' }}"/></svg>
            <div>
              <span>{{ $item['rotulo'] }}</span>
              <strong>{{ $item['valor'] }}</strong>
              <span>{{ $item['origem'] }}</span>
            </div>
          </li>
        @endforeach
      </ul>
    </div>
    <div class="caso-nada">
      <h3>Nada consta</h3>
      <ul role="list">
        @foreach ($ficha['sem_ocorrencias'] as $consulta)
          <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
            {{ $consulta }}
          </li>
        @endforeach
      </ul>
    </div>
  </div>
</figure>
