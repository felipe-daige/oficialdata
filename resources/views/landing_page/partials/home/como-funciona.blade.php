@php
    $casoMaria = $casoMaria ?? false;
    // "Como funciona" em três telas do sistema (Felipe, 09/12/2026): a mesma peça na home e nas páginas
    // por público. As telas são desenho em HTML com dado fictício (documento zerado), não captura; cada
    // uma leva a descrição no aria-label para o leitor de tela não perder o que ela mostra.
    $check = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>';
    $marcadas = [['Imóveis', true], ['Processos', true], ['Veículos', true], ['Protestos', false]];
@endphp
<section @class(['como-funciona', 'passos-caso' => $casoMaria]) id="como-funciona" data-como-funciona aria-labelledby="como-funciona-titulo">
  <div class="wrap">
    <p class="como-funciona__olho">Como funciona</p>
    <h2 id="como-funciona-titulo">Do documento ao comprovante.</h2>
    <div class="como-funciona__passos" role="tablist" aria-label="Passos">
      @foreach (($casoMaria ? ['Informe', 'Escolha', 'Confira'] : ['Digite', 'Marque', 'Receba']) as $passo)
        <button type="button" id="como-aba-{{ $loop->iteration }}" role="tab" aria-controls="como-tela-{{ $loop->iteration }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $loop->iteration }} {{ $passo }}</button>
      @endforeach
    </div>
    <ol class="como-funciona__telas">
      @if ($casoMaria)
        @include('landing_page.partials.home.passos-caso')
      @else
        <li class="como-funciona__tela" id="como-tela-1" data-tela>
          <div class="como-funciona__cab"><span class="como-funciona__n" aria-hidden="true">1</span><h3>Digite o documento</h3></div>
          <div class="cf-mock" role="img" aria-label="Campo com um CPF digitado e o botão Consultar. Também vale a matrícula do imóvel.">
            <x-brand-lockup size="xs" class="cf-marca" aria-hidden="true" />
            <span class="cf-rotulo">CPF ou CNPJ</span>
            <span class="cf-campo"><span class="cf-campo__valor">000.000.000-00</span><span class="cf-campo__cursor"></span><span class="cf-campo__botao">Consultar</span></span>
            <span class="cf-nota">Também por matrícula do imóvel.</span>
          </div>
        </li>
        <li class="como-funciona__tela" id="como-tela-2" data-tela>
          <div class="como-funciona__cab"><span class="como-funciona__n" aria-hidden="true">2</span><h3>Marque o que quer saber</h3></div>
          <div class="cf-mock" role="img" aria-label="Imóveis, processos e veículos selecionados. Você vê o preço antes de confirmar.">
            <x-brand-lockup size="xs" class="cf-marca" aria-hidden="true" />
            @foreach ($marcadas as [$rotulo, $marcada])
              <span class="cf-item {{ $marcada ? 'cf-item--marcado' : '' }}">
                <span class="cf-caixa">{!! $marcada ? $check : '' !!}</span>
                <span class="cf-item__rotulo">{{ $rotulo }}</span>
                @if ($marcada)<span class="cf-estado">Na seleção</span>@endif
              </span>
            @endforeach
            <span class="cf-total">{!! $check !!} Veja o preço antes de confirmar</span>
          </div>
        </li>
        <li class="como-funciona__tela" id="como-tela-3" data-tela>
          <div class="como-funciona__cab"><span class="como-funciona__n" aria-hidden="true">3</span><h3>Receba com a origem</h3></div>
          <div class="cf-mock" role="img" aria-label="Processo encontrado com a origem no TJSP e o comprovante em PDF para baixar.">
            <x-brand-lockup size="xs" class="cf-marca" aria-hidden="true" />
            <span class="cf-res"><strong>Processos</strong><span>3 encontrados</span></span>
            <span class="cf-proc">
              <strong>Execução de título</strong>
              <small>1ª Vara Cível de Campinas</small>
              <span class="cf-origem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6Z"/></svg>Origem: TJSP</span>
            </span>
            <span class="cf-pdf"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l4 4v14H6ZM14 3v5h5M9 12h7M9 16h5"/></svg><strong>Comprovante.pdf</strong><span>Baixar</span></span>
          </div>
        </li>
      @endif
    </ol>
    <button type="button" class="como-funciona__proximo">Próximo passo <span aria-hidden="true">→</span></button>
    @if ($casoMaria)
      <div class="passo-ficha">
        <span>Dados fictícios</span>
        <a href="#fechamento">Explorar a ficha de Maria <span aria-hidden="true">↓</span></a>
      </div>
    @endif
  </div>
</section>
