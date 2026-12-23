@php
    // A mesma investigação fictícia da abertura. Nenhum exemplo dispara uma consulta.
    $processuais = [
        'busca' => [
            'aba' => 'Busca', 'titulo' => 'Busca processual',
            'descricao' => 'Encontre ações por CPF ou CNPJ nos tribunais que escolher.',
            'alvo' => $ficha['nome'], 'contexto' => 'Busca por CPF · TJSP e TRF3',
            'resultado' => $ficha['atencao']['processos']['valor'],
            'itens' => [
                ['tjsp', 'Execução de título', 'TJSP · 1ª Vara Cível de Campinas', 'Intimação'],
                ['tjsp', 'Ação de cobrança', 'TJSP · 3ª Vara Cível de Campinas', 'Audiência'],
                ['federal', 'Procedimento comum', 'TRF3 · Justiça Federal', 'Decisão'],
            ],
            'nota' => '2 ações na Justiça Estadual e 1 na Justiça Federal.',
        ],
        'acompanhamento' => [
            'aba' => 'Seguir', 'titulo' => 'Acompanhamento',
            'descricao' => 'Informe o número do processo e receba avisos de movimentações.',
            'alvo' => 'Execução de título', 'contexto' => 'TJSP · 1ª Vara Cível de Campinas',
            'resultado' => '1 novo ato',
            'itens' => [
                ['10 dez', 'Intimação publicada', 'Vista à parte exequente', 'Novo'],
                ['08 dez', 'Petição juntada', 'Manifestação da parte executada', ''],
                ['03 dez', 'Despacho', 'Juntada de documentos solicitada', ''],
            ],
            'nota' => 'Avisos de intimações e decisões ativados neste exemplo.',
        ],
        'vigilancia' => [
            'aba' => 'Vigiar', 'titulo' => 'Vigilância de partes',
            'descricao' => 'Saiba quando surgir uma nova ação contra o CPF ou CNPJ monitorado.',
            'alvo' => $ficha['linhas']['empresa']['valor'], 'contexto' => 'Verificação semanal · TJSP · 1º grau',
            'resultado' => '1 nova ação',
            'itens' => [
                ['tjsp', 'Ação de cobrança', '2ª Vara Cível de Campinas', 'Distribuída'],
                ['09 dez', 'Parte ré', 'Alfa Logística Ltda.', ''],
                ['10 dez', 'Ação localizada', 'Valor da causa', 'R$ 28.400,00'],
            ],
            'nota' => 'A busca verifica os tribunais e graus selecionados.',
        ],
        'oab' => [
            'aba' => 'OAB', 'titulo' => 'Publicações por OAB',
            'descricao' => 'Reúna as publicações do DJEN ligadas à sua inscrição na OAB.',
            'alvo' => 'OAB/SP •••.321', 'contexto' => 'Diário de Justiça Eletrônico Nacional',
            'resultado' => '2 não lidas',
            'itens' => [
                ['tjsp', 'Intimação', 'TJSP · Execução de título', '10 dez'],
                ['federal', 'Decisão', 'TRF3 · Procedimento comum', '09 dez'],
                ['tjsp', 'Aviso de audiência', 'TJSP · Ação de cobrança', '08 dez'],
            ],
            'nota' => '3 publicações encontradas para esta inscrição.',
        ],
        'agenda' => [
            'aba' => 'Agenda', 'titulo' => 'Agenda de prazos',
            'descricao' => 'Veja audiências e datas de início de prazo informadas pelo tribunal.',
            'alvo' => 'Dezembro de 2026', 'contexto' => 'Agenda da carteira de processos',
            'resultado' => '3 eventos',
            'itens' => [
                ['11 dez', 'Início de prazo', 'TJSP · Execução de título', 'Intimação'],
                ['14 dez', 'Audiência de conciliação', 'TJSP · Ação de cobrança', '14h30'],
                ['16 dez', 'Audiência de instrução', 'TRF3 · Procedimento comum', '10h00'],
            ],
            'nota' => 'A data de início não indica o vencimento do prazo.',
        ],
    ];
    $marcasJudiciais = ['tjsp' => 'tjsp.png', 'federal' => 'justica-federal.svg'];
@endphp

<section class="produtos-judiciais" id="processos" aria-labelledby="processos-titulo">
  <div class="wrap">
    <div class="pj-cab">
      <div>
        <p class="pj-eyebrow">Produtos processuais</p>
        <h2 id="processos-titulo">Encontre processos. <span>Acompanhe o que muda.</span></h2>
      </div>
      <a href="{{ route('publico', ['publico' => 'advocacia']) }}">Soluções para advocacia <span aria-hidden="true">→</span></a>
    </div>
    <div class="pj-painel" role="group" aria-label="Escolha um produto para ver o exemplo">
      @foreach ($processuais as $id => $produto)
        <label class="pj-escolha">
          <input type="radio" name="produto-processual" value="{{ $id }}" aria-label="{{ $produto['titulo'] }}"
                 aria-controls="produto-{{ $id }}" aria-describedby="descricao-{{ $id }}" @checked($loop->first)>
          <svg class="pj-icone" viewBox="0 0 48 48" aria-hidden="true">
            @switch($id)
              @case('busca')
                <use href="#od-cat-juridico"/>
                @break
              @case('acompanhamento')
                <path d="M6 35V22a17 17 0 0 1 34 0v13l4 4H2Z" fill="#3378f3"/>
                <path d="M23 5a17 17 0 0 0-17 17v13l-4 4h21Z" fill="#2355c5"/>
                <path d="M17 40a6 6 0 0 0 12 0Z" fill="#173873"/>
                <circle cx="36" cy="12" r="9" fill="#f8a337" stroke="#fff" stroke-width="2"/>
                @break
              @case('vigilancia')
                <circle cx="24" cy="24" r="20" fill="#2864ec"/>
                <circle cx="24" cy="24" r="13" fill="#184897" stroke="#91c3ff" stroke-width="2"/>
                <path d="M24 24V4a20 20 0 0 1 20 20Z" fill="#94c8ff"/>
                <path d="m24 24 14-14" stroke="white" stroke-width="2.5"/>
                <circle cx="24" cy="24" r="4" fill="white"/><circle cx="14" cy="30" r="3" fill="#83e7e5"/>
                @break
              @case('oab')
                <path d="M7 5h26v37H7Z" fill="#2864ec"/><path d="M33 15h9v23a4 4 0 0 1-4 4h-5Z" fill="#173873"/>
                <path d="M12 11h16v9H12Z" fill="#a2d5ff"/><path d="M12 26h16m-16 6h11" stroke="white" stroke-width="2.5"/>
                @break
              @case('agenda')
                <rect x="4" y="8" width="40" height="35" rx="6" fill="#2864ec"/>
                <path d="M4 17h40v-4q0-5-6-5H10q-6 0-6 5Z" fill="#173873"/>
                <path d="M14 5v7M34 5v7" stroke="#76adff" stroke-width="5" stroke-linecap="round"/>
                <path d="m15 29 6 6 12-12" fill="none" stroke="white" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                @break
            @endswitch
          </svg>
          <span class="pj-produto">
            <strong>{{ $produto['titulo'] }}</strong>
            <span id="descricao-{{ $id }}">{{ $produto['descricao'] }}</span>
          </span>
          <span class="pj-abrev" aria-hidden="true">{{ $produto['aba'] }}</span>
          <svg class="pj-seta" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
        </label>

        <div class="pj-exemplo" id="produto-{{ $id }}" role="region" aria-label="Exemplo de {{ $produto['titulo'] }}">
          <div class="pj-apresentacao">
            <h3>{{ $produto['titulo'] }}</h3>
            <p>{{ $produto['descricao'] }}</p>
          </div>
          <div class="pj-folha">
            <div class="pj-barra">
              <x-brand-lockup size="xs" tone="inverse" />
              <span>Dados fictícios</span>
            </div>
            <div class="pj-resumo">
              @if ($id === 'oab')
                <img src="{{ asset('images/orgaos/oab-nacional.png') }}" width="62" height="30" loading="lazy" alt="">
              @endif
              <div>
                <strong>{{ $produto['alvo'] }}</strong>
                <span>{{ $produto['contexto'] }}</span>
              </div>
              <b>{{ $produto['resultado'] }}</b>
            </div>
            <ol class="pj-lista">
              @foreach ($produto['itens'] as [$sinal, $titulo, $contexto, $detalhe])
                <li>
                  <span class="pj-sinal">
                    @if (isset($marcasJudiciais[$sinal]))
                      <img src="{{ asset('images/orgaos/'.$marcasJudiciais[$sinal]) }}" alt="" width="31" height="31" loading="lazy" decoding="async">
                    @else
                      @php([$dia, $mes] = explode(' ', $sinal))
                      <strong>{{ $dia }}</strong>{{ $mes }}
                    @endif
                  </span>
                  <div><strong>{{ $titulo }}</strong><span>{{ $contexto }}</span></div>
                  @if ($detalhe !== '')
                    <span class="pj-detalhe">{{ $detalhe }}</span>
                  @endif
                </li>
              @endforeach
            </ol>
            <p class="pj-nota">
              <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v2"/></svg>
              {{ $produto['nota'] }}
            </p>
          </div>
        </div>
      @endforeach
    </div>
  </div>
</section>
