@php($logos = \App\Support\Landing\PaginasPublico::logos(['receita_federal', 'cnj', 'tjsp', 'onr', 'pgfn', 'banco_central', 'cenprot', 'caixa']))
@if ($logos !== [])
  <section class="fontes-oficiais" aria-labelledby="fontes-titulo" data-fontes-oficiais>
    <div class="wrap fontes-oficiais__in">
      <h2 id="fontes-titulo">Direto da fonte oficial</h2>
      <ul class="fontes-oficiais__logos" role="list">
        @foreach ($logos as $logo)
          <li class="fontes-oficiais__placa" @if ($logo['fundo']) style="--placa-fundo: {{ $logo['fundo'] }}" @endif>
            @if ($logo['simbolo'])
              <span class="fontes-oficiais__janela" style="aspect-ratio: {{ $logo['simbolo'] }} / 32">
                <img src="{{ $logo['url'] }}" alt="{{ $logo['nome'] }}" loading="lazy" decoding="async">
              </span>
            @else
              <img src="{{ $logo['url'] }}" alt="{{ $logo['nome'] }}" loading="lazy" decoding="async">
            @endif
          </li>
        @endforeach
      </ul>
    </div>
  </section>
@endif
