@php
    $exemplos = [
        ['imobiliarias', 'imoveis', 'Imobiliárias', 'Conferir uma matrícula'],
        ['credito-e-cobranca', 'dividas', 'Crédito e cobrança', 'Localizar bens'],
        ['empresas', 'empresas', 'Empresas', 'Verificar os sócios'],
    ];
    $planoTeste = \App\Support\TrialOferta::plano();
@endphp
<section class="sec sec--faq duvidas-home" id="duvidas" aria-labelledby="duvidas-titulo">
  <div class="wrap">
    <div class="sec__head">
      <svg class="duvidas-home__ilustra" viewBox="0 0 134 98" aria-hidden="true" fill="none">
        <path d="M8 51H30M104 21h18V9M41 75v13h29" stroke="#7daff9" stroke-dasharray="3 4" stroke-linecap="round" stroke-width="2"/>
        <circle cx="8" cy="51" r="4" fill="#82b8ff"/><circle cx="122" cy="9" r="4" fill="#4386f4"/><circle cx="70" cy="88" r="3" fill="#82b8ff"/>
        <path d="M73 35h39a12 12 0 0 1 12 12v17a12 12 0 0 1-12 12h-3v12L93 76H73a12 12 0 0 1-12-12V47a12 12 0 0 1 12-12Z" fill="#4386f4"/>
        <path d="M41 10h38a15 15 0 0 1 15 15v24a15 15 0 0 1-15 15H59L38 78V64a15 15 0 0 1-12-15V25a15 15 0 0 1 15-15Z" fill="#14366e" stroke="#aecfff" stroke-width="2.5" stroke-linejoin="round"/>
        <path d="M51 31a9 9 0 1 1 14 7q-5 3-5 6" stroke="#fff" stroke-width="5" stroke-linecap="round"/>
        <circle cx="60" cy="53" r="2.9" fill="#84baff"/><path d="m99 57 5 5 10-12" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <h2 id="duvidas-titulo">Perguntas frequentes</h2>
    </div>

    <div class="faq">
      <details open>
        <summary>
          <svg class="duvidas-home__icone" viewBox="0 0 48 48" aria-hidden="true"><use href="#od-cat-pessoas"/></svg>
          <span>Preciso ser advogado para usar?</span>
        </summary>
        <div class="duvidas-home__resposta">
          <p>Não. Pessoas físicas e empresas podem criar uma conta. Veja como cada área usa a OficialData.</p>
          <ul class="duvidas-home__exemplos" role="list">
            @foreach ($exemplos as [$pagina, $icone, $publico, $uso])
              <li>
                <a href="{{ route('publico', ['publico' => $pagina]) }}">
                  <svg viewBox="0 0 48 48" aria-hidden="true"><use href="#od-cat-{{ $icone }}"/></svg>
                  <span><strong>{{ $publico }}</strong>{{ $uso }}</span>
                  <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
                </a>
              </li>
            @endforeach
          </ul>
        </div>
      </details>

      <details>
        <summary>
          <svg class="duvidas-home__icone" viewBox="0 0 48 48" aria-hidden="true">
            <rect x="4" y="11" width="36" height="28" rx="5" fill="#173873"/><path d="m8 15 24-9 3 9Z" fill="#85baff"/>
            <rect x="4" y="15" width="38" height="26" rx="5" fill="#377cf0"/><path d="M34 22h11v12H34a6 6 0 0 1 0-12Z" fill="#173873"/><circle cx="35" cy="28" r="2.4" fill="#fff"/>
          </svg>
          <span>Como eu pago?</span>
        </summary>
        <div class="duvidas-home__resposta">
          <p>A conta é grátis. Você vê o valor de cada consulta antes de confirmar.</p>
          <dl class="duvidas-home__precos">
            <div><dt>Avulso</dt><dd>Use seu saldo em reais para pagar só o que consultar.</dd></div>
            <div><dt>Assinatura</dt><dd>Use a cota diária do plano nas consultas e certidões incluídas.</dd></div>
          </dl>
          <a class="duvidas-home__link" href="#planos">Comparar planos <span aria-hidden="true">↑</span></a>
        </div>
      </details>

      <details>
        <summary>
          <svg class="duvidas-home__icone" viewBox="0 0 48 48" aria-hidden="true">
            <path d="M3 15 24 4l21 11v4H3Z" fill="#173873"/><circle cx="24" cy="12" r="3" fill="#85baff"/>
            <path d="M8 21h6v15H8zm13 0h6v15h-6zm13 0h6v15h-6Z" fill="#4386f4"/><path d="M6 37h36v3H6z" fill="#85baff"/><path d="M3 40h42v4H3z" fill="#173873"/>
          </svg>
          <span>De onde vêm os dados?</span>
        </summary>
        <div class="duvidas-home__resposta">
          <p>De órgãos públicos, tribunais, cartórios e bases privadas identificadas no catálogo. Cada resultado indica a fonte e traz o comprovante quando disponível.</p>
          <ul class="duvidas-home__fontes" role="list">
            @foreach (\App\Support\Landing\PaginasPublico::logos(['receita_federal', 'tjsp', 'onr']) as $fonte)
              <li><img src="{{ $fonte['url'] }}" width="34" height="34" loading="lazy" alt="">{{ $fonte['nome'] }}</li>
            @endforeach
          </ul>
        </div>
      </details>

      <details>
        <summary>
          <svg class="duvidas-home__icone" viewBox="0 0 48 48" aria-hidden="true">
            <path d="M24 3 6 10v12c0 11 8 18 18 23 10-5 18-12 18-23V10Z" fill="#173873"/><path d="m24 7 14 6v9c0 8-6 15-14 19Z" fill="#377cf0"/>
            <path d="M19 24v-5a5 5 0 1 1 10 0v5" fill="none" stroke="#fff" stroke-width="3"/><rect x="16" y="22" width="16" height="11" rx="3" fill="#fff"/><circle cx="24" cy="27" r="2" fill="#173873"/>
          </svg>
          <span>Posso consultar qualquer pessoa?</span>
        </summary>
        <div class="duvidas-home__resposta">
          <p>O acesso depende do dado e das regras de cada fonte. Para consultar telefone, endereço ou renda, você precisa informar a finalidade a cada consulta.</p>
          <p class="duvidas-home__nota">A OficialData registra a consulta e a finalidade declarada.</p>
        </div>
      </details>

      <details>
        <summary>
          <svg class="duvidas-home__icone" viewBox="0 0 48 48" aria-hidden="true">
            <rect x="3" y="7" width="42" height="34" rx="6" fill="#173873"/><path d="M3 13q0-6 6-6h30q6 0 6 6v3H3Z" fill="#4386f4"/>
            <circle cx="10" cy="11.5" r="1.8" fill="white"/><circle cx="16" cy="11.5" r="1.8" fill="#bbd9ff"/>
            <path d="m16 23-5 5 5 5m16-10 5 5-5 5" fill="none" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><path d="m26 21-4 14" stroke="#85baff" stroke-width="3" stroke-linecap="round"/>
          </svg>
          <span>Tem API?</span>
        </summary>
        <div class="duvidas-home__resposta">
          <p>Sim. Seu sistema pode consultar matrículas, bens, certidões e processos. A cobrança é por chamada.</p>
          <a class="duvidas-home__link" href="{{ route('apis') }}">Ver o catálogo de APIs <span aria-hidden="true">→</span></a>
        </div>
      </details>

      <details>
        <summary>
          <svg class="duvidas-home__icone" viewBox="0 0 48 48" aria-hidden="true">
            <rect x="5" y="8" width="36" height="34" rx="5" fill="#4386f4"/><path d="M5 13q0-5 5-5h26q5 0 5 5v5H5Z" fill="#173873"/>
            <path d="M15 5v7m16-7v7" stroke="#85baff" stroke-width="4" stroke-linecap="round"/><path d="m15 29 5 5 11-11" fill="none" stroke="white" stroke-width="4" stroke-linejoin="round" stroke-linecap="round"/>
          </svg>
          <span>Posso testar o plano {{ $planoTeste }}?</span>
        </summary>
        <div class="duvidas-home__resposta">
          <p>Sim. Solicite {{ (int) config('trial.validade_dias') }} dias do plano {{ $planoTeste }}. A liberação é manual e não inclui bônus de saldo.</p>
          <ol class="duvidas-home__passos">
            <li>Crie a conta</li>
            <li>Preencha o formulário</li>
            <li>Aguarde a análise</li>
          </ol>
        </div>
      </details>
    </div>
  </div>
</section>
