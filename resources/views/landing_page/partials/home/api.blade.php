<section class="home-api" id="api" aria-labelledby="home-api-titulo">
  <div class="wrap home-api__in">
    <div class="home-api__texto">
      <span class="home-api__selo">API</span>
      <h2 id="home-api-titulo">Leve as consultas para o seu sistema.</h2>
      <p>As mesmas consultas da tela, chamadas pelo seu sistema, com o comprovante em PDF. Paga por chamada, com desconto por volume no mês.</p>
      <ul class="home-api__etiquetas" role="list">
        @foreach (['Matrícula', 'Imóveis por CPF', 'Certidões', 'Processos', 'CNDs'] as $etiqueta)
          <li>{{ $etiqueta }}</li>
        @endforeach
      </ul>
    </div>
    <div class="home-api__codigo" data-api-codigo aria-labelledby="home-api-exemplo" role="group">
      <div class="home-api__codigo-cab">
        <h3 id="home-api-exemplo"><img src="{{ asset('binary_files/logo/oficialdata-symbol-white.png') }}" width="24" height="24" alt="" loading="lazy" decoding="async">Exemplo: CND estadual de SP</h3>
        <span class="home-api__selo">PDF</span>
      </div>
      <div class="home-api__passo">
        <h4>1. Você pede</h4>
        <code><span>POST /v1/consultas/cnd-estadual-sp</span><span>Authorization: Bearer ••••••••</span><span>{ "cpf_cnpj": "000.000.000-00" }</span></code>
      </div>
      <div class="home-api__passo">
        <h4>2. Recebe o protocolo na hora</h4>
        <code aria-label="Trecho da resposta HTTP 202"><span>202  { "protocolo": "48213" }</span></code>
      </div>
      <div class="home-api__passo">
        <h4>3. Consulta o protocolo e baixa o PDF</h4>
        <code aria-label="Acompanhamento e trecho da resposta HTTP 200"><span>GET  /v1/consultas/48213</span><span>200  { "documento_url": "…" }</span></code>
      </div>
      <p class="home-api__codigo-rodape">Ou receba um aviso no seu sistema quando terminar.</p>
    </div>
    <div class="home-api__saida">
      <ul class="home-api__pontos" role="list">
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg><a href="{{ route('apis') }}">{{ $apisAbertas }} consultas prontas por API</a></li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>Aviso no seu sistema quando termina</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>PDF guardado, sem link que expira</li>
      </ul>
      <div class="home-api__acoes">
        <a class="btn home-cta home-cta--branco" href="{{ \App\Support\Marca::urlApi('/docs') }}" target="_blank" rel="noopener">Ver a documentação</a>
        <x-landing-contato />
      </div>
    </div>
  </div>
</section>
