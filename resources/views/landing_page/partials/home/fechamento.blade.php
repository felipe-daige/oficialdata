@php
    $fechoIcones = \App\Support\Landing\PaginasPublico::ICONES;
    $fechoPdf = $ficha['pdf'] ?? null;
@endphp
<section class="fecho" id="fechamento" aria-labelledby="fecho-titulo" data-fechamento tabindex="-1">
  <div class="wrap fecho__in">
    <div class="fecho__texto">
      <h2 id="fecho-titulo">{{ $ficha['titulo'] }} <span>{{ $ficha['destaque'] }}</span></h2>
      <p>{{ $ficha['apoio'] }}</p>
    </div>

    <figure class="fecho__exemplo">
      <figcaption><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v15m-6-6 6 6 6-6"/></svg>{{ $ficha['historia'] }}</figcaption>
      <div class="fecho-ficha" data-fecho-ficha>
        <div class="fecho-ficha__cab">
          <span @class(['fecho-ficha__avatar', 'fecho-ficha__avatar--empresa' => $ficha['empresa']]) aria-hidden="true">{{ $ficha['iniciais'] }}</span>
          <div class="fecho-ficha__quem">
            <strong>{{ $ficha['nome'] }}</strong>
            <span>{{ $ficha['documento'] }}</span>
          </div>
          <span class="fecho-ficha__exemplo">Exemplo</span>
          <span class="fecho-ficha__data">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
            <span>Consultado em</span> {{ $ficha['consultado_em'] }}
          </span>
        </div>
        <h3>{{ $ficha['secao'] }}</h3>
        <ul class="fecho-ficha__linhas" role="list">
          @foreach ($ficha['linhas'] as $linha)
            <li class="fecho-linha" data-fecho-linha data-motion-reveal style="--motion-indice: {{ $loop->index }}">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fechoIcones[$linha['icone']] }}"/></svg>
              <span class="fecho-linha__rotulo">{{ $linha['rotulo'] }}</span>
              <strong>{{ $linha['valor'] }}</strong>
              <span class="fecho-linha__origem">Origem: {{ $linha['origem'] }}</span>
            </li>
          @endforeach
        </ul>
        <h3>Pontos de atenção</h3>
        <ul class="fecho-ficha__atencoes" role="list">
          @foreach ($ficha['atencao'] as $atencao)
            <li class="fecho-atencao" data-fecho-atencao>
              <span class="fecho-atencao__ponto" aria-hidden="true"></span>
              <div><strong>{{ $atencao['rotulo'] }}</strong><span>{{ $atencao['origem'] }}</span></div>
              <strong>{{ $atencao['valor'] }}</strong>
            </li>
          @endforeach
        </ul>
        <div class="fecho-ficha__rodape">
          <p><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fechoIcones['ok'] }}"/></svg>{{ $ficha['nada'] }}</p>
          @if ($fechoPdf)
            <a href="{{ $fechoPdf }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fechoIcones['doc'] }}"/></svg>Ver exemplo do PDF</a>
          @endif
        </div>
      </div>
    </figure>

    <div class="fecho__saida">
      <div class="fecho__acoes">
        <a class="btn fecho__cta" href="{{ $fechoCadastro ?? route('signup') }}">Iniciar investigação <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6"/></svg></a>
        <a class="btn fecho__cta fecho__cta--contorno" href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12ZM10 8.5l-1 1c0 2.5 3 5.5 5.5 5.5l1-1-2-1-1 1a6 6 0 0 1-2.5-2.5l1-1Z"/></svg>Falar com especialista</a>
      </div>
      <ul class="fecho__garantias" role="list">
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fechoIcones['cartao'] }}"/></svg>Sem cartão</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fechoIcones['dinheiro'] }}"/></svg>Conta grátis</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fechoIcones['escudo'] }}"/></svg><span>Fonte indicada<span class="fecho__garantia-longa"> em cada resultado</span></span></li>
      </ul>
    </div>
  </div>
</section>
