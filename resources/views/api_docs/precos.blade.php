{{--
    Preços e desconto por volume, `/precos` no host da API (Felipe, 07/12/2026: "deixar bem claro isso
    na documentação"). Usa a prosa escopada do guia (`.guia`). Nenhum número é digitado aqui: tudo vem
    de `DocsController::precos()`, que lê as mesmas tabelas que cobram.
--}}
@php
    $reais = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');
    $int = fn (int $v): string => number_format($v, 0, ',', '.');
    $dc = $cartorio['divisas'];
    $da = $api['divisas'];
@endphp
<div class="guia">
<div class="page">

  <header class="masthead">
    <p class="eyebrow">OficialData · API v1 · Preços</p>
    <h1>Preços e desconto por volume</h1>
    <p class="lede">
      Você paga por uso, <strong>sem mensalidade</strong>. Quanto mais usa no mês, menor o preço do
      que passa de cada faixa.
    </p>
    <dl class="facts">
      <div class="fact"><dt>Mensalidade</dt><dd>Nenhuma</dd></div>
      <div class="fact"><dt>Faixas</dt><dd>Padrão, Volume, Atacado</dd></div>
      <div class="fact"><dt>Contagem</dt><dd>Recomeça no dia 1º</dd></div>
      <div class="fact"><dt>Cartório desde</dt><dd>{{ $reais(min(array_column($cartorio['linhas'], 'atacado'))) }} + emolumento</dd></div>
    </dl>
  </header>

  <nav class="rail" aria-label="Índice">
    <ol>
      <li><a href="#regra">Como a contagem funciona</a></li>
      <li><a href="#cartorio">Cartório</a></li>
      <li><a href="#consultas">Consultas pela API</a></li>
      <li><a href="#exemplos">Exemplos</a></li>
      <li><a href="#fora">Fora das faixas</a></li>
      <li><a href="#orcamento">O orçamento mostra a sua faixa</a></li>
    </ol>
  </nav>

  <div class="corpo">

    <section id="regra">
      <h2>Como a contagem funciona</h2>
      <ul>
        <li><strong>Soma toda a conta:</strong> todos os usuários e todos os tokens da mesma conta entram na mesma contagem.</li>
        <li><strong>Recomeça no dia 1º</strong>, à meia-noite de Brasília. O mês é o do calendário.</li>
        <li><strong>Só o que passa de cada faixa fica mais barato.</strong> O que já foi cobrado não muda de preço quando a conta sobe de faixa.</li>
        <li><strong>Estorno não conta</strong> e libera a posição para o próximo pedido. Orçamento, acompanhamento e download também não contam.</li>
        <li><strong>Dois contadores:</strong> atos de cartório (plataforma e API somadas) e chamadas das demais consultas (só pela API). Um não mexe no outro.</li>
      </ul>
    </section>

    <section id="cartorio">
      <h2>Cartório</h2>
      <p>
        Taxa por pedido, pela posição do ato no mês. O <strong>emolumento do cartório é à parte</strong>,
        pela tabela do estado, e sai no orçamento. Todos os produtos do registro de imóveis contam no mesmo
        contador.
      </p>
      <div class="tw">
        <table>
          <thead><tr>
            <th>Taxa por pedido</th>
            <th class="num">Padrão<br><small>1º ao {{ $dc['padrao'] }}º ato</small></th>
            <th class="num">Volume<br><small>{{ $dc['padrao'] + 1 }}º ao {{ $dc['volume'] }}º</small></th>
            <th class="num">Atacado<br><small>a partir do {{ $dc['volume'] + 1 }}º</small></th>
          </tr></thead>
          <tbody>
            @foreach ($cartorio['linhas'] as $linha)
              <tr>
                <td>{{ $linha['nome'] }}</td>
                <td class="num">{{ $reais($linha['padrao']) }}</td>
                <td class="num">{{ $reais($linha['volume']) }}</td>
                <td class="num">{{ $reais($linha['atacado']) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p>
        Pesquisas (prévia, nacional e qualificada) seguem a linha da Pesquisa Prévia; as certidões por tipo e o
        monitor registral, a do Inteiro Teor; o protocolo eletrônico, a da Cadeia Dominial.
      </p>
    </section>

    <section id="consultas">
      <h2>Consultas pela API</h2>
      <p>
        Preço por chamada, pela posição dela no mês. Cada endpoint diz se é uma das
        <strong>consultas de {{ $reais($api['base_033']['padrao']) }}</strong> ou das
        <strong>consultas de {{ $reais($api['base_066']['padrao']) }}</strong>; as duas contam juntas.
      </p>
      <div class="tw">
        <table>
          <thead><tr>
            <th>Chamadas no mês</th>
            <th class="num">Consultas de {{ $reais($api['base_033']['padrao']) }}</th>
            <th class="num">Consultas de {{ $reais($api['base_066']['padrao']) }}</th>
          </tr></thead>
          <tbody>
            <tr><td>Padrão, 1 a {{ $int($da['padrao']) }}</td><td class="num">{{ $reais($api['base_033']['padrao']) }}</td><td class="num">{{ $reais($api['base_066']['padrao']) }}</td></tr>
            <tr><td>Volume, {{ $int($da['padrao'] + 1) }} a {{ $int($da['volume']) }}</td><td class="num">{{ $reais($api['base_033']['volume']) }}</td><td class="num">{{ $reais($api['base_066']['volume']) }}</td></tr>
            <tr><td>Atacado, a partir de {{ $int($da['volume'] + 1) }}</td><td class="num">{{ $reais($api['base_033']['atacado']) }}</td><td class="num">{{ $reais($api['base_066']['atacado']) }}</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section id="exemplos">
      <h2>Exemplos</h2>
      <div class="tw">
        <table>
          <thead><tr><th>No mês</th><th class="num">Total</th><th class="num">Média por pedido</th></tr></thead>
          <tbody>
            @foreach ($exemplosCartorio as $n => $total)
              <tr><td>{{ $int($n) }} matrículas (taxa, sem o emolumento)</td><td class="num">{{ $reais($total) }}</td><td class="num">{{ $reais($total / $n) }}</td></tr>
            @endforeach
            @foreach ($exemplosApi as $n => $total)
              <tr><td>{{ $int($n) }} consultas de {{ $reais($api['base_033']['padrao']) }}</td><td class="num">{{ $reais($total) }}</td><td class="num">{{ $reais($total / $n) }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p>
        Por exemplo: com 100 matrículas no mês, as {{ $dc['padrao'] }} primeiras saem na faixa Padrão, da
        {{ $dc['padrao'] + 1 }}ª à {{ $dc['volume'] }}ª na Volume, e as demais na Atacado.
      </p>
    </section>

    <section id="fora">
      <h2>Fora das faixas</h2>
      <ul>
        <li>Leitura da matrícula por IA: {{ $reais($leitura) }} por documento.</li>
        <li>Busca processual nacional: {{ $reais($buscaNacional) }} por busca.</li>
        @if ($protestos > 0)
          <li>Protestos: {{ $reais($protestos) }} por consulta, preço próprio.</li>
        @endif
        <li>Consultas cobertas pela cota de um plano da plataforma: não ocupam posição.</li>
        <li>Acordos vigentes prevalecem sobre a tabela.</li>
      </ul>
    </section>

    <section id="orcamento">
      <h2>O orçamento mostra a sua faixa</h2>
      <p>
        <code>POST /{{ $versao }}/orcamento/{fonte}</code> devolve o preço do próximo pedido, já na faixa da
        conta, e o campo <code>volume_mensal</code> diz onde a conta está. Orçar não cobra e não ocupa posição.
      </p>
<pre><code>"volume_mensal": {
  "contador": "cartorio",
  "no_mes": 49,
  "faixa": "volume",
  "proxima_faixa_em": 51
}</code></pre>
      <p>
        Tabela em PDF: <a href="{{ $urlPdf }}">{{ $urlPdf }}</a>. Documentação de cada endpoint:
        <a href="{{ $urlDocs }}">{{ $urlDocs }}</a>.
      </p>
    </section>

  </div>
</div>
</div>
