{{--
    Guia de integração da cadeia do registro de imóveis — `/guia` no host da API, fora do login.

    🔴 **Prosa, não referência.** `/docs` e `/docs/{slug}` são gerados da `EspecificacaoApi` e por
    isso nunca divergem do código; esta página explica a ORDEM de uso — orçar antes de pedir, não
    parar de acompanhar em `em_emissao`, guardar `documento_url` e não a URL da origem. Isso é
    contexto que spec nenhuma deveria carregar, e é o que se manda para um parceiro que ainda não
    escreveu uma linha.

    🔴 **Nenhum número é digitado aqui.** Preço vem do mesmo `precoPara()` que debita, limites de
    `EspecificacaoApi::limites()`, trial e política de token de config. Valor escrito à mão viraria
    mentira na primeira mudança de emolumento estadual — a doc contradizendo a fatura, que é o
    defeito que o endpoint de orçamento existe para impedir. Ver `DocsController::guia()`.

    O `.guia` da raiz não é decoração: a prosa é estilizada por seletor de ELEMENTO
    (`h2`, `p`, `table`), e sem o escopo essas regras pintariam também a view compartilhada de
    cada fonte, que resolve heading e tabela por conta própria.
--}}
@php
    $exemplosGuia = app(\App\Services\Api\ExemplosConsultaApi::class)->para(
        app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('pesquisa-previa-bens'), $base,
    );
@endphp
<div class="guia">
<div class="page">

  <header class="masthead">
    <p class="eyebrow">OficialData · API v1 · Guia de integração</p>
    <h1>A cadeia do registro de imóveis, por API</h1>
    <p class="lede">
      Três chamadas que respondem, em sequência, as três perguntas de uma diligência
      imobiliária: <strong>onde essa pessoa tem imóvel</strong>, <strong>o que está escrito
      na matrícula</strong> e <strong>como provar isso com fé pública</strong>.
    </p>
    <dl class="facts">
      <div class="fact"><dt>Base URL</dt><dd class="mono">{{ $host }}</dd></div>
      <div class="fact"><dt>Autenticação</dt><dd>Bearer, escopo por fonte</dd></div>
      <div class="fact"><dt>Cobertura</dt><dd>{{ number_format($cartorios, 0, ',', '.') }} cartórios · {{ $ufsVendaveis }} UFs</dd></div>
      <div class="fact"><dt>Preço</dt><dd>Emolumento + taxa desde R$ {{ number_format(min($taxasOnr), 2, ',', '.') }}</dd></div>
    </dl>
  </header>

  <nav class="rail" aria-label="Índice">
    <ol>
      <li><a href="#cadeia">A cadeia</a></li>
      <li><a href="#antes">Antes de começar</a></li>
      <li><a href="#auth">Autenticação</a></li>
      <li><a href="#fluxo">O fluxo, passo a passo</a></li>
      <li><a href="#idempotencia">Idempotência</a></li>
      <li><a href="#precos">Preços</a></li>
      <li><a href="#erros">Códigos e dinheiro</a></li>
      <li><a href="#webhook">Webhook</a></li>
      <li><a href="#limites">Limites</a></li>
      <li><a href="#armadilhas">Armadilhas</a></li>
      <li><a href="#checklist">Checklist</a></li>
    </ol>
  </nav>

  <div class="corpo">

    <section id="cadeia">
      <h2>A cadeia</h2>
      <p>
        As três APIs funcionam isoladas, mas foram desenhadas para encadear. A Pesquisa Prévia
        devolve exatamente os quatro campos que as outras duas exigem como entrada, matrícula,
        cartório, município e UF.
      </p>

      <div class="chain">
        <article class="link-card">
          <span class="slug">pesquisa-previa-bens</span>
          <h4>Pesquisa Prévia de Bens</h4>
          <p>Busca reversa: em quais matrículas este CPF/CNPJ aparece, numa UF. Encontra o imóvel a partir da pessoa.</p>
          <dl class="link-meta">
            <div><dt>Retorno</dt><dd>Automático</dd></div>
            <div><dt>Preço</dt><dd>R$ {{ number_format(min($ufs), 2, ',', '.') }} a R$ {{ number_format(max($ufs), 2, ',', '.') }}</dd></div>
            <div><dt>Entrega</dt><dd>Dados + comprovante</dd></div>
          </dl>
        </article>
        <article class="link-card">
          <span class="slug">visualizacao-matricula</span>
          <h4>Visualização de Matrícula</h4>
          <p>O conteúdo da matrícula: titular, ônus, penhoras, cadeia de atos. Sem fé pública.</p>
          <dl class="link-meta">
            <div><dt>Retorno</dt><dd>Conforme a disponibilidade da imagem</dd></div>
            <div><dt>Preço</dt><dd>~R$ {{ number_format($precoMatricula, 2, ',', '.') }}</dd></div>
            <div><dt>Entrega</dt><dd>PDF</dd></div>
          </dl>
        </article>
        <article class="link-card">
          <span class="slug">certidao-inteiro-teor</span>
          <h4>Certidão de Inteiro Teor</h4>
          <p>O mesmo conteúdo, assinado pelo oficial do registro. Oponível a terceiros.</p>
          <dl class="link-meta">
            <div><dt>Prazo</dt><dd>Expediente da serventia</dd></div>
            <div><dt>Preço</dt><dd>~R$ {{ number_format($precoCertidao, 2, ',', '.') }}</dd></div>
            <div><dt>Entrega</dt><dd>PDF com fé pública</dd></div>
          </dl>
        </article>
      </div>

      <h3>Prazos dos serviços de registro de imóveis</h3>
      <ul>
        <li><strong>Pesquisa Prévia por UF e Nacional.</strong> {{ \App\Support\RegistroImoveisApresentacao::PRAZO_PREVIA }} No pedido nacional, os estados podem concluir em momentos diferentes.</li>
        <li><strong>Visualização de Matrícula.</strong> {{ \App\Support\RegistroImoveisApresentacao::PRAZO_VISUALIZACAO }}</li>
        <li><strong>Pesquisa Qualificada.</strong> Sem ocorrência, o resultado é automático na origem. Com ocorrência, cada cartório tem até {{ \App\Services\Consultas\Cartorio\PesquisaQualificada::PRAZO_DIAS_UTEIS }} dias úteis para responder.</li>
        <li><strong>Inteiro teor e outras certidões.</strong> {{ \App\Support\RegistroImoveisApresentacao::PRAZO_CERTIDAO }} O orçamento e a previsão do pedido orientam o acompanhamento. Na cadeia dominial, o cartório primeiro prepara o orçamento e o prazo de emissão começa após o pagamento.</li>
        <li><strong>Monitor Registral.</strong> Acompanha a matrícula por 30 dias corridos, incluindo fins de semana e feriados, ou até a primeira ocorrência.</li>
        <li><strong>Protocolo eletrônico.</strong> {{ \App\Support\RegistroImoveisApresentacao::PRAZO_PROTOCOLO }}</li>
      </ul>

      <div class="note note--accent">
        <span class="note-label">Qual das duas últimas pedir</span>
        <p>
          O conteúdo é <em>o mesmo</em>. A diferença é jurídica: a visualização serve para decidir
          (due diligence, triagem, análise interna); a certidão serve para <em>provar</em>: instruir
          processo, registrar ato, fechar financiamento. Se o seu caso não vai a juízo nem a cartório,
          compare o preço e o prazo cotados para cada serviço antes de confirmar.
        </p>
      </div>

      <p>
        A prévia responde <strong>indício, não titularidade</strong>. Ela diz que o documento aparece
        na matrícula, pode ser proprietário atual, ex-proprietário, cônjuge que deu anuência,
        credor hipotecário ou herdeiro. Quem confirma quem é dono hoje é a matrícula ou a certidão.
      </p>
    </section>

    <section id="antes">
      <h2>Antes de começar</h2>

      <div class="step">
        <div class="step-head"><span class="step-num">01</span><h3>Criar a conta</h3></div>
        <p>
          Cadastro público em <code>{{ $siteHost }}/cadastro</code>. Não precisa de convite. A conta
          é grátis. O formulário no painel permite solicitar <strong>{{ $trialDias }} dias de trial do plano {{ \App\Support\TrialOferta::plano() }}</strong>,
          concedidos após aprovação administrativa, sem bônus de saldo.
        </p>
        <div class="note note--money">
          <span class="note-label">Acesso e saldo para integrar</span>
          <p>
            O acesso à API depende só da liberação da conta pela nossa equipe, <strong>sem plano obrigatório e
            sem depósito mínimo</strong>. O saldo é pré-pago, consumido nas próprias consultas, a partir de
            R$ 0,30 cada; quem assina usa primeiro as consultas do plano, sem pagar.
            O trial não concede saldo para consultas: adicione saldo antes de executar pedidos pagos.
            Pesquisa prévia, visualização e inteiro teor têm taxas fixas, mais emolumentos e execução aplicável; dentro da cota do plano, a taxa é reduzida.
          </p>
        </div>
      </div>

      <div class="step">
        <div class="step-head"><span class="step-num">02</span><h3>Pôr saldo</h3></div>
        <p>
          O saldo é pré-pago, em reais, e cada consulta debita dele na aceitação. Recarga em
          <code>/app/saldo</code>, por Pix ou cartão. Sem saldo, o endpoint responde
          <code>402</code> dizendo quanto falta, e não cria pedido nem cobra nada.
        </p>
      </div>

      <div class="step">
        <div class="step-head"><span class="step-num">03</span><h3>Emitir o token</h3></div>
        <p>
          Em <code>/app/apis/tokens</code>, com a conta do titular. Escolha os escopos das APIs que
          vai usar; o segredo aparece <strong>uma única vez</strong>. Até 20 tokens por conta,
          validade máxima de 365 dias.
        </p>
        <div class="tw">
          <table>
            <thead><tr><th>API</th><th>Escopo</th></tr></thead>
            <tbody>
              <tr><td>Pesquisa Prévia de Bens</td><td class="mono">consultas:pesquisa-previa-bens</td></tr>
              <tr><td>Visualização de Matrícula</td><td class="mono">consultas:visualizacao-matricula</td></tr>
              <tr><td>Certidão de Inteiro Teor</td><td class="mono">consultas:certidao-inteiro-teor</td></tr>
            </tbody>
          </table>
        </div>
        <p>
          Um token só abre as fontes cujos escopos ele carrega. Token sem o escopo da rota recebe
          <code>403</code>: inclusive ao consultar o resultado ou baixar o documento daquela consulta.
        </p>
      </div>
    </section>

    <section id="auth">
      <h2>Autenticação</h2>
      <p>Todo endpoint pede o token no cabeçalho padrão:</p>
<pre><code>Authorization: Bearer od_SEU_TOKEN_AQUI</code></pre>

      <p>Confira as credenciais antes de escrever qualquer integração, essa chamada é grátis e não toca em nenhuma origem:</p>
<pre><code><span class="c-com"># Quem sou eu, o que posso, até quando</span>
curl {{ $base }}/v1/token \
  -H <span class="c-str">"Authorization: Bearer od_SEU_TOKEN"</span></code></pre>

      <p>Resposta:</p>
<pre><code>{
  <span class="c-key">"code"</span>: 200,
  <span class="c-key">"header"</span>: { <span class="c-key">"billable"</span>: false, <span class="c-key">"price"</span>: 0.0, <span class="c-key">"api_version"</span>: <span class="c-str">"v1"</span>,
               <span class="c-key">"request_id"</span>: <span class="c-str">"9f2c…"</span> },
  <span class="c-key">"data"</span>: [{
    <span class="c-key">"conta"</span>: <span class="c-str">"Parceiro Exemplo LTDA"</span>,
    <span class="c-key">"escopos"</span>: [<span class="c-str">"consultas:pesquisa-previa-bens"</span>, …],
    <span class="c-key">"expira_em"</span>: <span class="c-str">"2027-09-01T00:00:00-03:00"</span>
  }]
}</code></pre>

      <div class="note">
        <span class="note-label">request_id</span>
        <p>
          Toda resposta traz <code>header.request_id</code>, e ele também vem no cabeçalho HTTP
          <code>Request-Id</code>. Guarde-o no seu log: é o número que resolve um chamado em minutos
          em vez de horas.
        </p>
      </div>

      <h3>Localizar a serventia antes de pedir documento de imóvel</h3>
      <p>
        A outra rota que não cobra. As consultas do registro de imóveis são endereçadas à serventia,
        e errar o cartório não é retrabalho: o emolumento é do cartório e <strong>não
        estorna</strong>. Use <code>GET /v1/cartorios</code> para achar a serventia e copiar os
        campos do pedido, ela lê só o nosso catálogo medido, sem falar com o cartório.
      </p>
<pre><code><span class="c-com"># Por cidade (uf obrigatório), por CNS, por CNM ou por parte do nome</span>
curl <span class="c-str">"{{ $base }}/v1/cartorios?uf=RJ&amp;municipio=niteroi"</span> \
  -H <span class="c-str">"Authorization: Bearer od_SEU_TOKEN"</span></code></pre>

      <p>Resposta:</p>
<pre><code>{
  <span class="c-key">"code"</span>: 200,
  <span class="c-key">"header"</span>: { <span class="c-key">"billable"</span>: false, <span class="c-key">"price"</span>: 0.0, <span class="c-key">"api_version"</span>: <span class="c-str">"v1"</span> },
  <span class="c-key">"data"</span>: [{
    <span class="c-key">"medido_em"</span>: <span class="c-str">"2026-10-29"</span>,
    <span class="c-key">"cartorios"</span>: [{
      <span class="c-key">"nome"</span>: <span class="c-str">"2º Registro de Imóveis de Niterói"</span>,
      <span class="c-key">"cns"</span>: <span class="c-str">"062661"</span>,
      <span class="c-key">"params_pedido"</span>: {
        <span class="c-key">"imovel_cartorio"</span>: <span class="c-str">"2"</span>,
        <span class="c-key">"imovel_municipio"</span>: <span class="c-str">"NITERÓI - 2º REGISTRO DE IMÓVEIS DA 1º CIRCUNSCRIÇÃO"</span>,
        <span class="c-key">"imovel_uf"</span>: <span class="c-str">"RJ"</span>
      }
    }, …]
  }]
}</code></pre>

      <div class="note">
        <span class="note-label">params_pedido</span>
        <p>
          Copie o bloco inteiro no POST da consulta. O <code>imovel_municipio</code> é a grafia
          <strong>exata</strong> da opção do portal, e é ela que separa serventias de mesmo número, 
          em Niterói existem dois “2º RI”. Serventia sem número de ordem publicado vem com
          <code>motivo</code> e sem <code>params_pedido</code>: não há pedido a montar para ela, e
          nós não inventamos um <code>1</code>.
        </p>
        <p>
          Filtros: <code>uf</code> + <code>municipio</code>, <code>uf</code> + <code>termo</code>
          (parte do nome), <code>cns</code> (busca nacional, ignora <code>uf</code>) ou
          <code>matricula</code> com um CNM completo, o CNM carrega o CNS do cartório, e um número
          de matrícula solto não identifica serventia nenhuma. <code>servico</code> aceita
          <code>matricula</code> ou <code>certidao</code>; a cobertura das duas difere.
        </p>
      </div>
    </section>

    <section id="fluxo">
      <h2>O fluxo, passo a passo</h2>
      <p>
        Toda consulta paga segue o mesmo desenho: orçar, pedir, acompanhar, baixar. Os passos 1 e 4
        não cobram.
      </p>

      <div class="step">
        <div class="step-head"><span class="step-num">01</span><h3>Orçar, quanto custa, e sai mesmo?</h3></div>
        <p>
          Envie os mesmos dados que pretende consultar. O orçamento informa o preço previsto
          para a conta e o alvo, explica a cobrança e mostra a situação da cota.
          <strong>Não executa, não cobra e não reserva cota.</strong>
        </p>
<pre><code>curl -X POST {{ $base }}/v1/orcamento/pesquisa-previa-bens \
  -H <span class="c-str">"Authorization: Bearer od_SEU_TOKEN"</span> \
  -H <span class="c-str">"Content-Type: application/json"</span> \
  -d <span class="c-str">'{ "cpf_cnpj": "19131243000197", "uf": "SP" }'</span></code></pre>
<pre><code>{
  <span class="c-key">"code"</span>: 200,
  <span class="c-key">"header"</span>: { <span class="c-key">"billable"</span>: false, <span class="c-key">"price"</span>: 0.0 },
  <span class="c-key">"data"</span>: [{
    <span class="c-key">"disponivel"</span>: true,
    <span class="c-key">"motivo"</span>: null,
    <span class="c-key">"campos_faltando"</span>: [],
    <span class="c-key">"preco"</span>: {
      <span class="c-key">"total"</span>: {{ number_format($ufs['SP'], 2, '.', '') }},
      <span class="c-key">"moeda"</span>: <span class="c-str">"BRL"</span>,
      <span class="c-key">"estimado"</span>: true,
      <span class="c-key">"desconto_plano_percentual"</span>: 0,
      <span class="c-key">"motivo"</span>: <span class="c-str">"emolumentos_e_servico"</span>,
      <span class="c-key">"justificativa"</span>: <span class="c-str">"O valor inclui os emolumentos do cartório e a cobrança pelo serviço. O plano não possui cota para esta consulta. O orçamento não reserva cota; preço e disponibilidade serão revalidados na execução."</span>,
      <span class="c-key">"piso_minimo_aplicado"</span>: false
    },
    <span class="c-key">"cota"</span>: {
      <span class="c-key">"status"</span>: <span class="c-str">"plano_sem_cota"</span>,
      <span class="c-key">"eixo"</span>: <span class="c-str">"consultas"</span>,
      <span class="c-key">"limite"</span>: 0,
      <span class="c-key">"restante"</span>: 0,
      <span class="c-key">"unidades_necessarias"</span>: 1,
      <span class="c-key">"unidades_previstas"</span>: 0,
      <span class="c-key">"origem"</span>: <span class="c-str">"plano"</span>,
      <span class="c-key">"reservada"</span>: false
    },
    <span class="c-key">"limites"</span>: { <span class="c-key">"latencia_p50_s"</span>: 72, <span class="c-key">"teto_hora"</span>: 50 }
  }]
}</code></pre>
        <p>
          Quando não dá para vender, a resposta continua <code>200</code> -
          <code>disponivel: false</code>, com <code>motivo</code> em português e
          <code>campos_faltando</code> nomeando o que faltou. O status HTTP fala de transporte;
          o desfecho do negócio vive no corpo. O exemplo acima ilustra uma conta sem cota
          e mostra um recorte da resposta.
        </p>
      </div>

      <div class="step" id="orcamento">
        <h3>Como interpretar o preço e a cota</h3>
        @include('api_docs.partials.orcamento')
      </div>

      <div class="step">
        <div class="step-head"><span class="step-num">02</span><h3>Pedir: aqui o dinheiro sai</h3></div>
        <p>
          Envie seu token e os dados para iniciar uma nova consulta;
          você não precisa criar nem enviar outra chave. A resposta é <code>202</code>
          com um protocolo: a consulta roda na fila, e segurar a conexão até a origem responder é o
          que cria pedido órfão pago quando o seu HTTP desiste.
        </p>
        <p>Use os <a href="#idempotencia">exemplos de backend abaixo</a>: envie os dados, guarde o
          protocolo recebido e acompanhe por GET.</p>
<pre><code>{
  <span class="c-key">"code"</span>: 202,
  <span class="c-key">"header"</span>: { <span class="c-key">"billable"</span>: true, <span class="c-key">"price"</span>: {{ number_format($ufs['SP'], 2, '.', '') }} },
  <span class="c-key">"data"</span>: [{
    <span class="c-key">"protocolo"</span>: <span class="c-str">"4713"</span>,
    <span class="c-key">"estado"</span>: <span class="c-str">"processando"</span>,
    <span class="c-key">"consultar_em"</span>: <span class="c-str">"/v1/consultas/4713"</span>,
    <span class="c-key">"intervalo_consulta_segundos"</span>: 72,
    <span class="c-key">"escada_polling_s"</span>: [72, 30, 60, 120]
  }]
}</code></pre>
        <p>
          <code>header.billable</code> já vem <code>true</code>: o saldo caiu na aceitação. Não some o
          preço de novo quando o resultado chegar.
        </p>

        <h4>Parâmetros por API</h4>
        <div class="tw">
          <table>
            <thead>
              <tr><th>Campo</th><th>Tipo</th><th>Prévia</th><th>Matrícula</th><th>Certidão</th><th>Observação</th></tr>
            </thead>
            <tbody>
              <tr><td class="mono">cpf_cnpj</td><td>string</td><td>obrig.</td><td>obrig.</td><td>obrig.</td><td>Com ou sem máscara</td></tr>
              <tr><td class="mono">uf</td><td>string(2)</td><td>obrig.</td><td>-</td><td>-</td><td>Uma UF por chamada</td></tr>
              <tr><td class="mono">nome</td><td>string</td><td>opcional</td><td>-</td><td>-</td><td>Ajuda a desambiguar</td></tr>
              <tr><td class="mono">imovel_finalidade</td><td>integer</td><td>opcional</td><td>-</td><td>-</td><td>Padrão <code>2</code></td></tr>
              <tr><td class="mono">imovel_matricula</td><td>string</td><td>-</td><td>obrig.</td><td>obrig.</td><td>Número da matrícula ou CNM</td></tr>
              <tr><td class="mono">imovel_cartorio</td><td>integer</td><td>-</td><td>obrig.</td><td>obrig.</td><td><code>1</code> = 1º RI</td></tr>
              <tr><td class="mono">imovel_municipio</td><td>string</td><td>-</td><td>obrig.</td><td>obrig.</td><td>Do <strong>cartório</strong>, não do imóvel</td></tr>
              <tr><td class="mono">imovel_uf</td><td>string(2)</td><td>-</td><td>obrig.</td><td>obrig.</td><td>Do cartório</td></tr>
              <tr><td class="mono">imovel_finalidade</td><td>integer</td><td>-</td><td>opcional</td><td>-</td><td>Padrão <code>2</code></td></tr>
            </tbody>
          </table>
        </div>

        <div class="note note--danger">
          <span class="note-label">imovel_finalidade é declaração legal</span>
          <p>
            O campo é declarado <em>ao cartório</em>, em nome de quem pede, não é filtro nem
            preferência técnica. <code>1</code> = avaliação de crédito · <code>2</code> = investigação
            jurídica sobre o imóvel e sua titularidade (padrão) · <code>3</code> = o solicitante
            <strong>é titular de direito real</strong> sobre o imóvel.
          </p>
          <p>
            Diligência sobre imóvel de terceiro não é titularidade. Mandar <code>3</code> ali é
            declaração falsa feita em nome do seu cliente. Na dúvida, omita: o padrão é <code>2</code>.
          </p>
        </div>
      </div>

      <div class="step">
        <div class="step-head"><span class="step-num">03</span><h3>Acompanhar</h3></div>
        <p>
          <strong>Não cobra e não fala com a origem</strong>: lê o que o motor já escreveu. Pode
          consultar à vontade, respeitando o limite de requisições.
        </p>
<pre><code>curl {{ $base }}/v1/consultas/4713 \
  -H <span class="c-str">"Authorization: Bearer od_SEU_TOKEN"</span></code></pre>

        <p>Três desfechos possíveis, distinguidos pelo <code>code</code>:</p>
        <div class="tw">
          <table>
            <thead><tr><th>code</th><th>Significa</th><th>O que fazer</th></tr></thead>
            <tbody>
              <tr><td class="mono">202</td><td><code>estado: "processando"</code>: ainda rodando</td><td>Aguardar <code>intervalo_consulta_segundos</code> segundos e repetir o GET no mesmo protocolo, sem nova cobrança</td></tr>
              <tr><td class="mono">202</td><td><code>estado: "em_emissao"</code>: protocolado no cartório, documento a caminho</td><td>Idem. Vem com <code>numero_pedido</code> e <code>previsao_entrega_em</code></td></tr>
              <tr><td class="mono">200</td><td>Terminou, com o resultado</td><td>Ler os dados; baixar o documento, se houver</td></tr>
              <tr><td class="mono">6xx</td><td>Terminou sem entregar</td><td>Ver a tabela de códigos</td></tr>
            </tbody>
          </table>
        </div>

        <div class="note note--danger">
          <span class="note-label">Não pare no primeiro 202 com estado em_emissao</span>
          <p>
            O estado <code>em_emissao</code> indica que o PDF está pendente. Na certidão de inteiro
            teor, use <code>previsao_entrega_em</code> como estimativa e acompanhe o mesmo protocolo.
            O <code>200</code> com <code>documento_url</code> sinaliza que o PDF está disponível.
          </p>
          <p>
            Guarde <code>numero_pedido</code> do seu lado assim que ele aparecer. É o protocolo no
            cartório, e para a certidão <strong>não existe rota de recuperação</strong>: perder o
            número é perder o documento e o emolumento.
          </p>
        </div>

        <p>Exemplo de <code>200</code> concluído: os campos vêm na raiz de <code>data[0]</code>:</p>
<pre><code>{
  <span class="c-key">"code"</span>: 200,
  <span class="c-key">"header"</span>: { <span class="c-key">"billable"</span>: true, <span class="c-key">"price"</span>: {{ number_format($precoCertidao, 2, '.', '') }} },
  <span class="c-key">"data"</span>: [{
    <span class="c-key">"status_consulta"</span>: <span class="c-str">"SUCESSO"</span>,
    <span class="c-key">"status"</span>: <span class="c-str">"Emitida"</span>,
    <span class="c-key">"identificadores"</span>: { <span class="c-key">"numero_pedido"</span>: <span class="c-str">"CT030158741"</span> },
    <span class="c-key">"certidao_codigo"</span>: <span class="c-str">"1234-5678-9012"</span>,
    <span class="c-key">"documento_url"</span>: <span class="c-str">"{{ $base }}/v1/consultas/4713/documento"</span>,
    <span class="c-key">"mensagem"</span>: <span class="c-str">"Certidão emitida com fé pública…"</span>
  }],
  <span class="c-key">"site_receipts"</span>: [<span class="c-str">"https://origem/…"</span>]
}</code></pre>
      </div>

      <div class="step">
        <div class="step-head"><span class="step-num">04</span><h3>Baixar o documento</h3></div>
        <p><strong>Não cobra.</strong> Baixar de novo o que já foi pago não é uma segunda consulta.</p>
<pre><code>curl -L {{ $base }}/v1/consultas/4713/documento \
  -H <span class="c-str">"Authorization: Bearer od_SEU_TOKEN"</span> \
  -o certidao.pdf</code></pre>
        <div class="note note--money">
          <span class="note-label">Use documento_url, nunca site_receipts</span>
          <p>
            <code>site_receipts[]</code> é a URL <em>na origem</em>, e ela <strong>expira em cerca de
            7 dias</strong>: está ali para auditoria. <code>documento_url</code> aponta para o nosso
            arquivo, autentica com o mesmo Bearer e não expira. Guardar o link errado transforma todo
            documento pago em link morto na semana seguinte.
          </p>
        </div>
      </div>

      <div class="step" id="leitura">
        <div class="step-head"><span class="step-num">05</span><h3>Ler a matrícula com IA (opcional)</h3></div>
        <p>
          O PDF do cartório é imagem escaneada, sem texto. A leitura devolve os dados em JSON:
          imóvel, dono atual, cadeia de donos, ônus vigentes e cancelados, e alertas. Vale para
          Visualização de Matrícula e Certidão de Inteiro Teor <strong>já entregues</strong>. Não
          fala com o cartório de novo.
        </p>
        <p>
          <strong>Cobra à parte:</strong> R$ {{ number_format((float) config('api.leitura_matricula.preco_avulso', 2.90), 2, ',', '.') }}
          por documento, preço fixo. Pedir de novo o mesmo documento não cobra outra vez.
        </p>
<pre><code>curl -X POST {{ $base }}/v1/consultas/4713/leitura \
  -H <span class="c-str">"Authorization: Bearer od_SEU_TOKEN"</span></code></pre>
        <p>
          Responde <strong>202</strong> e leva de 15 a 75 segundos. Acompanhe sem custo com
          <code>GET /v1/consultas/4713/leitura</code> até <code>estado</code> virar <code>concluida</code>:
        </p>
<pre><code>{
  <span class="c-key">"code"</span>: 200,
  <span class="c-key">"data"</span>: [{
    <span class="c-key">"estado"</span>: <span class="c-str">"concluida"</span>,
    <span class="c-key">"leitura"</span>: {
      <span class="c-key">"imovel"</span>: { <span class="c-key">"matricula"</span>: <span class="c-str">"28.651"</span>, <span class="c-key">"cartorio"</span>: <span class="c-str">"1º Ofício de Registro de Imóveis de Lages/SC"</span> },
      <span class="c-key">"proprietarios_atuais"</span>: [{ <span class="c-key">"nome"</span>: <span class="c-str">"CAIXA ECONÔMICA FEDERAL"</span>, <span class="c-key">"forma_aquisicao"</span>: <span class="c-str">"Consolidação da propriedade fiduciária"</span> }],
      <span class="c-key">"cadeia"</span>: [ … ],
      <span class="c-key">"onus_vigentes"</span>: [{ <span class="c-key">"tipo"</span>: <span class="c-str">"alienacao_fiduciaria"</span>, <span class="c-key">"valor"</span>: <span class="c-str">"R$ 106.712,32"</span> }],
      <span class="c-key">"onus_cancelados"</span>: [ … ]
    },
    <span class="c-key">"alertas"</span>: [ … ]
  }]
}</code></pre>
        <div class="note note--money">
          <span class="note-label">Quando não cobra</span>
          <p>
            Documento ilegível responde <code>611</code> e falha nossa responde <code>615</code>:
            nos dois o valor volta ao saldo. Certidão ainda em emissão recebe <code>409</code> sem
            cobrança, peça a leitura depois da entrega. A leitura é automatizada e não substitui a
            certidão nem a conferência profissional.
          </p>
        </div>
      </div>
    </section>

    <section id="idempotencia">
      <h2>Nova consulta e acompanhamento</h2>
      <p><strong>Todas as consultas:</strong> basta enviar o token e os dados.
        Cada POST inicia uma nova consulta, mesmo com dados iguais,
        com protocolo e cobrança próprios. Não há reaproveitamento automático por CPF/CNPJ ou imóvel.</p>
      <p>O protocolo identifica o pedido aceito. As travas internas protegem seu processamento.
        Use GET para acompanhar esse pedido sem iniciar outra consulta.</p>
      <div class="note note--danger">
        <span class="note-label">Repetir custa dinheiro de verdade</span>
        <p>
          Um pedido novo de cartório <strong>protocola um ato</strong> e debita o emolumento.
          Não existe estorno do ato já praticado. Outro POST é outro pedido.
        </p>
      </div>

      <p><strong>Exemplo:</strong> o ERP envia um POST, recebe o protocolo e acompanha por GET.
        Se precisar consultar novamente o mesmo alvo, envia outro POST e recebe outro protocolo.</p>
      <p>Guarde o protocolo no seu sistema. O token fica somente no backend; estes exemplos não são
        para rodar no navegador.</p>
      @foreach ($exemplosGuia as $exemplo)
      <details>
        <summary>{{ $exemplo['rotulo'] }}: token, dados e acompanhamento</summary>
        <pre style="max-height: 28rem; overflow: auto;"><code>{{ $exemplo['codigo'] }}</code></pre>
      </details>
      @endforeach

      <ul>
        <li><strong>POST</strong> → nova consulta, mesmo com dados iguais, sujeita a nova cobrança.</li>
        <li><strong>GET com protocolo</strong> → acompanha o pedido existente, sem nova consulta ou cobrança.</li>
        <li>Se a resposta do POST se perder, confira o histórico antes de reenviar.</li>
      </ul>

      <div class="note note--money">
        <span class="note-label">Cuidado com o retry automático da sua biblioteca HTTP</span>
        <p>
          Um timeout de rede <em>do seu lado</em> não significa que o pedido não foi protocolado do
          nosso, significa apenas que você não viu a resposta. Confira o histórico antes de reenviar.
        </p>
      </div>
    </section>

    <section id="precos">
      <h2>Preços</h2>
      <p>
        Sem mensalidade, com <strong>desconto por volume no mês</strong>: a taxa de cada pedido depende da
        posição dele entre os atos de cartório da conta no mês (plataforma e API somadas). Só o que passa
        de cada faixa fica mais barato, e a contagem recomeça no dia 1º, horário de Brasília. A regra
        completa, com as consultas comuns, está em <a href="{{ $urlPrecos }}">Preços e desconto por volume</a>.
      </p>
      <div class="tw">
        <table>
          <thead><tr><th>Taxa por pedido</th><th class="num">Padrão<br><small>1º ao {{ $escadaCartorio['divisas']['padrao'] }}º</small></th><th class="num">Volume<br><small>{{ $escadaCartorio['divisas']['padrao'] + 1 }}º ao {{ $escadaCartorio['divisas']['volume'] }}º</small></th><th class="num">Atacado<br><small>a partir do {{ $escadaCartorio['divisas']['volume'] + 1 }}º</small></th></tr></thead>
          <tbody>
            @foreach ($escadaCartorio['linhas'] as $linha)
              <tr><td>{{ $linha['nome'] }}@if ($linha['resumo'] !== '')<br><small>{{ $linha['resumo'] }}</small>@endif</td><td class="num">R$ {{ number_format($linha['padrao'], 2, ',', '.') }}</td><td class="num">R$ {{ number_format($linha['volume'], 2, ',', '.') }}</td><td class="num">R$ {{ number_format($linha['atacado'], 2, ',', '.') }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p>
        Some o emolumento e o custo de execução aplicável. Pedidos de cartório <strong>não consomem a cota</strong>
        do plano: com assinatura, paga-se o emolumento mais a menor entre a taxa do seu plano e a da faixa,
        sem custo de execução ({{ \App\Support\Consultas\PrecoOnr::textoTaxasNaCota() }}).
        Acordos vigentes podem alterar o orçamento da conta. Orçamento e acompanhamento não cobram novamente,
        e o orçamento devolve <code>volume_mensal</code> com a faixa da conta.
        O emolumento é fixado por lei estadual, e é por isso que a mesma consulta custa 16× mais no
        Rio de Janeiro que em São Paulo.
      </p>

      <h3>Documentos do imóvel</h3>
      <div class="tw">
        <table>
          <thead><tr><th>Consulta</th><th class="num">Referência</th><th>Varia com</th></tr></thead>
          <tbody>
            <tr><td>Visualização de Matrícula</td><td class="num">R$ {{ number_format($precoMatricula, 2, ',', '.') }}</td><td>Tabela do cartório</td></tr>
            <tr><td>Certidão de Inteiro Teor</td><td class="num">R$ {{ number_format($precoCertidao, 2, ',', '.') }}</td><td>Tabela do cartório</td></tr>
            <tr><td>Leitura por IA (opcional, por documento)</td><td class="num">R$ {{ number_format((float) config('api.leitura_matricula.preco_avulso', 2.90), 2, ',', '.') }}</td><td>Preço fixo, fora das faixas</td></tr>
          </tbody>
        </table>
      </div>
      <p>
        Valores medidos no 1º RI de Taquaritinga/SP. Cada serventia tem a sua tabela, sempre orce
        antes.
      </p>

      <h3>Pesquisa Prévia, por estado</h3>
      <div class="ufs">
        @foreach ($ufs as $uf => $valor)
          @php
            $faixa = $valor <= $ufBarato ? ' uf--cheap' : ($valor >= $ufCaro ? ' uf--dear' : '');
          @endphp
          <div class="uf{{ $faixa }}"><b>{{ $uf }}</b><span>{{ number_format($valor, 2, ',', '.') }}</span></div>
        @endforeach
      </div>

      <div class="note note--money">
        <span class="note-label">Uma UF por chamada</span>
        <p>
          A origem busca por estado, não nacionalmente. Varredura Brasil inteiro são 26 chamadas e
          26 cobranças, de R$ {{ number_format(min($ufs), 2, ',', '.') }} a R$ {{ number_format(max($ufs), 2, ',', '.') }} cada. Não existe parâmetro que faça isso numa só.
        </p>
        <p>
          O <strong>Maranhão está fora</strong>: a origem devolve emolumento R$ 0,00, preço
          desconhecido, não gratuito. O orçamento responde <code>disponivel: false</code> nessa UF.
        </p>
      </div>
    </section>

    <section id="erros">
      <h2>Códigos e dinheiro</h2>
      <p>
        O status HTTP fala de <strong>transporte</strong>. O desfecho do negócio vive em
        <code>code</code>, no corpo: inclusive quando a resposta HTTP é <code>200</code>. Assim
        <code>404</code> de rota errada nunca se confunde com "nada consta".
      </p>

      <h3>Transporte</h3>
      <div class="tw">
        <table>
          <thead><tr><th>HTTP</th><th>Quando</th><th>O que fazer</th></tr></thead>
          <tbody>
            <tr><td class="mono">401</td><td>Token ausente, inválido, expirado ou revogado</td><td>Conferir com <code>GET /v1/token</code></td></tr>
            <tr><td class="mono">403</td><td>Token sem o escopo daquela fonte</td><td>Emitir token com o escopo certo</td></tr>
            <tr><td class="mono">402</td><td>Saldo insuficiente</td><td>Recarregar. Nada foi cobrado</td></tr>
            <tr><td class="mono">422</td><td>Payload inválido, ou chave de idempotência reusada com corpo diferente</td><td>Ler <code>errors[]</code>. Nada foi cobrado</td></tr>
            <tr><td class="mono">429</td><td>Limite de requisições</td><td>Esperar o <code>Retry-After</code></td></tr>
          </tbody>
        </table>
      </div>

      <h3>Resultado da consulta</h3>
      <p>Chegam com HTTP <code>200</code>. A coluna que importa para a sua conciliação é a última.</p>
      <div class="tw">
        <table>
          <thead><tr><th>code</th><th>Classe</th><th>Significa</th><th>Cobrado</th></tr></thead>
          <tbody>
            <tr><td class="mono">200</td><td>sucesso</td><td>Consulta concluída</td><td>Sim</td></tr>
            <tr><td class="mono">612</td><td>nada consta</td><td>Procurou e não achou ocorrência</td><td><strong>Sim</strong></td></tr>
            <tr><td class="mono">611</td><td>indeterminado</td><td>A origem não conseguiu concluir por dados insuficientes</td><td>Sim</td></tr>
            <tr><td class="mono">608 · 619 · 620</td><td>erro do alvo</td><td>A origem respondeu recusando o alvo</td><td><strong>Sim</strong></td></tr>
            <tr><td class="mono">600 · 605 · 609 · 610 · 613 · 614 · 615 · 618</td><td>transitório</td><td>Origem instável ou fora do ar</td><td>Não: estornado</td></tr>
            <tr><td class="mono">601 · 602 · 603 · 604 · 606 · 607 · 617 · 621 · 622</td><td>fatal</td><td>Falha conclusiva</td><td>Não: estornado</td></tr>
          </tbody>
        </table>
      </div>

      <div class="note note--accent">
        <span class="note-label">612 é resposta, não falha</span>
        <p>
          "Nada consta" é trabalho feito: o cartório foi consultado e respondeu que não há ocorrência.
          Ele é cobrado, e vem com comprovante, que é justamente a peça que sustenta um laudo de
          ausência de bens. Não trate <code>612</code> como erro na sua integração.
        </p>
      </div>

      <p>
        Todo desfecho declara <code>header.billable</code> e <code>header.price</code>, inclusive as
        falhas. Concilie por esses dois campos, nunca pelo status HTTP.
      </p>
    </section>

    <section id="webhook">
      @if (\App\Services\Api\WebhookApiService::ativo())
      <h2>Webhook</h2>
      <p>
        Opcional, e <strong>não substitui o acompanhamento</strong>: quem não tem endereço público
        precisa conseguir integrar do mesmo jeito. Configure em <code>/app/apis/tokens</code>; o
        endereço precisa ser HTTPS.
      </p>
      <p>
        Ele existe para um caso em particular: a certidão de inteiro teor, que fica horas em emissão.
        Sem webhook, é consultar a tarde inteira.
      </p>

<pre><code>POST https://seu-endereco/webhook
X-OficialData-Assinatura: &lt;HMAC-SHA256 do corpo cru, com o seu segredo&gt;
X-OficialData-Timestamp: 2026-09-01T14:32:07-03:00

{
  <span class="c-key">"evento"</span>: <span class="c-str">"consulta.concluida"</span>,
  <span class="c-key">"protocolo"</span>: <span class="c-str">"4713"</span>,
  <span class="c-key">"consultar_em"</span>: <span class="c-str">"{{ $base }}/v1/consultas/4713"</span>,
  <span class="c-key">"documento_em"</span>: <span class="c-str">"{{ $base }}/v1/consultas/4713/documento"</span>
}</code></pre>

      <ul>
        <li>O corpo diz <strong>onde buscar</strong>, nunca o resultado. Dado de cartório não trafega para endereço não autenticado.</li>
        <li>Confira a assinatura antes de agir: sem ela você não distingue o nosso POST do de quem descobrir a sua URL.</li>
        <li>O timestamp vai fora do corpo e dentro da assinatura, para você recusar entrega antiga.</li>
        <li>Até 5 tentativas, com espera de 10s, 60s, 5min e 10min. Responda <code>2xx</code> rápido e processe depois.</li>
      </ul>
      @else
      <h2>Webhook: Em breve</h2>
      <p>O webhook ainda não está disponível. Acompanhe a conclusão pelo protocolo em
        <code>GET /v1/consultas/{protocolo}</code>, respeitando o intervalo indicado na resposta.</p>
      @endif
    </section>

    <section id="limites">
      <h2>Limites</h2>
      <div class="tw">
        <table>
          <thead><tr><th>Limite</th><th>Valor</th><th>Comportamento</th></tr></thead>
          <tbody>
            <tr><td>Requisições por token</td><td class="num">{{ $rateLimit }} / min</td><td><code>429</code> com <code>Retry-After</code></td></tr>
            <tr><td>Requisições por conta (todos os tokens somados)</td><td class="num">{{ $rateLimitConta }} / min</td><td><code>429</code> com <code>Retry-After</code></td></tr>
            <tr><td>Consultas em execução por conta</td><td class="num">{{ $emVooConta }}</td><td>As seguintes são aceitas e esperam a vez, sem erro</td></tr>
            <tr><td>Consultas em execução, total da API</td><td class="num">{{ $emVooGlobal }}</td><td>As seguintes são aceitas e esperam a vez, sem erro</td></tr>
            <tr><td>Pesquisa Prévia, por conta</td><td class="num">~{{ $tetoHora }} / hora</td><td>Atendidas em ordem, uma por vez</td></tr>
            <tr><td>Tokens vivos por conta</td><td class="num">{{ $maxTokens }}</td><td>Revogue os que não usa</td></tr>
            <tr><td>Validade do token</td><td class="num">{{ $validadeDias }} dias</td><td>Máximo por emissão</td></tr>
          </tbody>
        </table>
      </div>

      <div class="note">
        <span class="note-label">Sobre os ~50 por hora</span>
        <p>
          É limite <strong>físico</strong>, não cota comercial: a sessão do portal do registro é única
          por conta, e dois pedidos simultâneos se atropelariam no meio de um ato pago. Por isso as
          chamadas passam enfileiradas, uma a uma.
        </p>
        <p>
          Por isso cada conta tem até <strong>{{ $emVooConta }} consultas em execução</strong> ao mesmo
          tempo. As seguintes são aceitas normalmente, com protocolo e cobrança, e esperam a vez: o
          acompanhamento responde <code>processando</code> até chegar a vez delas. Nada é recusado por
          volume; envie todas e acompanhe cada protocolo.
          Se o seu volume for maior de forma sustentada, fale conosco
          antes de contratar: ampliar a capacidade é operacional do nosso lado e
          <strong>não muda uma linha da sua integração</strong>.
        </p>
      </div>
    </section>

    <section id="armadilhas">
      <h2>Armadilhas</h2>
      <p>Erros de leitura que custam caro, em ordem de quanto já custaram.</p>

      <h3>Tratar <code>em_emissao</code> como desfecho</h3>
      <p>
        É o mais caro da lista. A certidão fecha o pedido em <code>202 · em_emissao</code> e entrega
        horas depois. Pare de acompanhar aí e você pagou ~R$ 85 por um documento que não buscou.
      </p>

      <h3>Guardar a URL de <code>site_receipts</code></h3>
      <p>
        Expira em ~7 dias. A entrega é <code>documento_url</code>, que não expira.
      </p>

      <h3>Ler <code>matricula: null</code> como "não tem imóvel"</h3>
      <p>
        Na Pesquisa Prévia, um item de <code>imoveis[]</code> com <code>matricula: null</code>
        significa que o cartório devolveu "matrícula não informada". <strong>O imóvel existe</strong> e
        o documento consta nele, o que falta é o número.
      </p>

      <h3>Ler "nada consta" sem olhar a cobertura</h3>
      <p>
        A resposta traz um bloco <code>cobertura</code> com quantos cartórios responderam, quantos
        estavam fora do ar e se a busca fechou. <code>nada_consta</code> só vem <code>true</code>
        quando a busca <em>fechou</em> sem achado. Com <code>cobertura.retries_pendentes: true</code>
        ou <code>cobertura.leitura_parcial: true</code>, um "não achamos" não cobre o estado inteiro, 
        e não sustenta laudo.
      </p>

      <h3>Confiar em <code>nome_digitado_manualmente</code> como prova de identidade</h3>
      <p>
        A origem repete no resultado o nome que foi enviado no pedido, sem conferi-lo contra o
        documento. A única chave da busca é o CPF/CNPJ. Compare <code>pesquisado_documento</code>
        programaticamente antes de arquivar: divergência de um dígito invalida a busca inteira.
      </p>

      <h3>Esperar registros anteriores a 1976</h3>
      <p>
        A busca alcança registros a partir de <strong>{{ $registroMinimo }}</strong>. O que é anterior está em
        livro de transcrição, fora da base indexada, e não aparece por nenhum parâmetro.
      </p>

      <h3>Mandar o município do imóvel</h3>
      <p>
        <code>imovel_municipio</code> é o do <strong>cartório</strong>. Um imóvel em Fernando Prestes
        pode estar registrado em Taquaritinga, e é Taquaritinga que vai no campo. Se você não sabe
        qual é, a Pesquisa Prévia devolve exatamente esse dado.
      </p>
    </section>

    <section id="checklist">
      <h2>Checklist antes de ir para produção</h2>
      <ul class="check">
        <li><code>GET /v1/token</code> responde <code>200</code> com os escopos que você espera.</li>
        <li>Retry automático <strong>desligado</strong> nos <code>POST /v1/consultas/*</code>.</li>
        <li>Em caso de timeout do POST, conferir histórico antes de reenviar; depois do protocolo, acompanhamento por GET.</li>
        <li>Você orça antes de pedir, e mostra o preço a quem decide.</li>
        <li>O acompanhamento continua enquanto <code>code</code> for <code>202</code>: incluindo <code>em_emissao</code>.</li>
        <li><code>numero_pedido</code> gravado do seu lado assim que aparece.</li>
        <li>Você guarda <code>documento_url</code>, não <code>site_receipts</code>.</li>
        <li>Conciliação por <code>header.billable</code> e <code>header.price</code>, não por status HTTP.</li>
        <li><code>612</code> tratado como resposta válida, com comprovante.</li>
        <li><code>request_id</code> no seu log, em toda chamada.</li>
        @if (\App\Services\Api\WebhookApiService::ativo())
        <li>Assinatura do webhook verificada antes de qualquer ação.</li>
        @endif
        <li>Alerta interno para <code>402</code>: saldo acabando interrompe a operação inteira.</li>
      </ul>
    </section>

    <footer>
      <p>
        OficialData · API v1 · Documento de integração para parceiros.
        Preços conferidos em {{ $hoje }} e sujeitos a alteração das tabelas de emolumento estaduais, 
        o orçamento é sempre a fonte da verdade. Dúvidas: cite o <code>request_id</code> da chamada.
      </p>
    </footer>

  </div>
</div>

<script>
  (function () {
    var links = Array.prototype.slice.call(document.querySelectorAll('.rail a'));
    if (!links.length || !('IntersectionObserver' in window)) return;

    var byId = {};
    links.forEach(function (a) { byId[a.getAttribute('href').slice(1)] = a; });

    var seen = {};
    var obs = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { seen[e.target.id] = e.isIntersecting; });

      var current = null;
      document.querySelectorAll('.guia .corpo section').forEach(function (s) {
        if (seen[s.id] && !current) current = s.id;
      });

      links.forEach(function (a) {
        a.classList.toggle('is-current', a.getAttribute('href') === '#' + current);
      });
    }, { rootMargin: '-10% 0px -70% 0px' });

    document.querySelectorAll('.guia .corpo section').forEach(function (s) { obs.observe(s); });
  })();
</script>
</div>
