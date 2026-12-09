@php
    // Topo da home (09/12/2026): produto único, investigação. A rede à direita é um EXEMPLO com dados
    // fictícios (CPF zerado, telefone mascarado): mostra o que uma investigação devolve, nunca dado real.
    // Posições dos cards em % da caixa de referência 600×520, as mesmas do viewBox das linhas, para as
    // curvas acompanharem a escala. Spec: docs/superpowers/specs/2026-12-09-landing-investigacao-design.md (local).
    $icones = [
        'imovel' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
        'empresa' => 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1',
        'veiculo' => 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2',
        'dinheiro' => 'M3 7h18v10H3ZM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5ZM6 10v4M18 10v4',
        'juridico' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
        'divida' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 8h6M9 12h6M9 16h3',
        'ok' => 'm5 12 5 5 9-10',
        'telefone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z',
        'local' => 'M12 21s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12Zm0-9.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
    ];
    $lados = [
        'tem' => ['titulo' => 'O que tem', 'cards' => [
            ['Imóveis', '2 matrículas', 'Registro de Imóveis', 'imovel', 'info'],
            ['Empresas', 'Sócia de 1', 'Receita Federal', 'empresa', 'info'],
            ['Veículos', '1, sem restrição', 'Renajud', 'veiculo', 'info'],
            ['Valores a receber', 'R$ 312,00', 'Banco Central', 'dinheiro', 'info'],
        ]],
        'pesa' => ['titulo' => 'O que pesa', 'cards' => [
            ['Processos', '3 ações cíveis', 'TJSP e TRF3', 'juridico', 'alerta'],
            ['Protestos', 'R$ 4.380,00', 'Cartórios de protesto', 'divida', 'alerta'],
            ['Dívida ativa', 'Nada consta', 'PGFN', 'ok', 'ok'],
            ['Sanções', 'Nada consta', 'CEIS e CNEP', 'ok', 'ok'],
        ]],
    ];
    // Centro vertical de cada card na caixa de referência (520 de altura).
    $meios = [68, 188, 308, 428];
@endphp
<section id="topo" class="home-topo" data-home-topo aria-labelledby="topo-titulo">
  <div class="wrap home-topo__in">
    <div class="home-topo__texto">
      <p class="home-topo__olho">Investigação com dados oficiais</p>
      <h1 id="topo-titulo">Investigue antes <br>de <span>decidir.</span></h1>
      <p class="home-topo__apoio">Pessoas, empresas, imóveis e veículos. Cada resultado com a origem oficial e o comprovante.</p>
      <div class="home-topo__acoes">
        <a class="btn home-cta" href="{{ route('signup') }}">Começar grátis</a>
        <a class="btn home-cta home-cta--claro" href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19.2Z"/></svg>
          Falar com especialista
        </a>
      </div>
      <p class="home-topo__nota">Conta grátis, sem cartão. Nos planos, as consultas do dia são de graça.</p>
    </div>

    <div class="rede" data-rede role="img" aria-label="Exemplo de resultado com dados fictícios: uma pessoa com imóveis, empresa, veículo, valores a receber, processos e protesto">
      <svg class="rede__linhas" viewBox="0 0 600 520" preserveAspectRatio="none" aria-hidden="true">
        @foreach ($meios as $i => $y)
          <path d="M220 260 C210 260 210 {{ $y }} 200 {{ $y }}" class="rede__linha" />
          <path d="M380 260 C390 260 390 {{ $y }} 400 {{ $y }}" class="rede__linha {{ $lados['pesa']['cards'][$i][4] === 'alerta' ? 'rede__linha--alerta' : '' }}" />
        @endforeach
      </svg>

      <div class="rede__pessoa">
        <span class="rede__avatar" aria-hidden="true">MS</span>
        <p class="rede__nome">Maria A. Souza</p>
        <p class="rede__doc">CPF 000.000.000-00</p>
        <span class="rede__selo"><i aria-hidden="true"></i>Viva</span>
        <dl class="rede__local">
          @foreach ([['telefone', 'Telefone', '(11) 9••••-4821'], ['local', 'Endereço', 'São Paulo, SP'], ['dinheiro', 'Renda presumida', 'R$ 4 a 6 mil']] as [$icone, $rotulo, $valor])
            <div>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icones[$icone] }}"/></svg>
              <dt>{{ $rotulo }}</dt><dd>{{ $valor }}</dd>
            </div>
          @endforeach
        </dl>
        <p class="rede__resumo">12 achados · 2 pedem atenção</p>
      </div>

      @foreach ($lados as $lado => $grupo)
        <div class="rede__lado rede__lado--{{ $lado }}" data-rede-lado="{{ $lado }}">
          <p class="rede__titulo">{{ $grupo['titulo'] }}</p>
          @foreach ($grupo['cards'] as $i => [$categoria, $valor, $fonte, $icone, $tom])
            <div class="rede__card rede__card--{{ $tom }}" data-rede-card style="--meio: {{ round($meios[$i] / 5.2, 2) }}%; --atraso: -{{ ($i * 1.7 + ($lado === 'pesa' ? 0.9 : 0)) }}s">
              <span class="rede__icone"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icones[$icone] }}"/></svg></span>
              <span class="rede__texto">
                <span class="rede__categoria" data-rede-categoria>{{ $categoria }}</span>
                <strong>{{ $valor }}</strong>
                <span class="rede__fonte">{{ $fonte }}</span>
              </span>
            </div>
          @endforeach
        </div>
      @endforeach
      <p class="rede__aviso">Exemplo com dados fictícios</p>
    </div>
  </div>
  <a class="home-topo__rolar" href="#descobre">Role para ver o que você descobre <span aria-hidden="true">↓</span></a>
</section>
