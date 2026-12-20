@php
    $etapas = [
        ['Informe o documento', 'Documento', 'Comece pelo CPF de Maria. Também é possível usar um CNPJ.'],
        ['Escolha as consultas', 'Consultas', 'Selecione as fontes que fazem sentido para o caso e confira o preço antes de confirmar.'],
        ['Confira os achados', 'Resultados', 'Veja a origem de cada registro e baixe os comprovantes disponíveis.'],
    ];
    $consultas = [
        ['empresas', 'Empresas', 'Sócia da '.$ficha['linhas']['empresa']['valor'], $ficha['linhas']['empresa']['origem'], 'mini/receita-federal.webp'],
        ['imoveis', 'Imóveis', '2 imóveis', $ficha['linhas']['imoveis']['origem'], 'onr.svg'],
        ['juridico', 'Processos', $ficha['atencao']['processos']['valor'], $ficha['atencao']['processos']['origem'], 'tjsp.png'],
    ];
@endphp
@foreach ($etapas as [$titulo, $tela, $descricao])
  <li class="como-funciona__tela passo-caso" id="como-tela-{{ $loop->iteration }}" data-tela>
    <div class="como-funciona__cab">
      <span class="como-funciona__n" aria-hidden="true">{{ $loop->iteration }}</span>
      <h3>{{ $titulo }}</h3>
    </div>
    <p>{{ $descricao }}</p>
    <div class="passo-papel" role="group" aria-label="Exemplo de {{ $tela }}">
      <div class="passo-barra">
        <x-brand-lockup size="xs" class="cf-marca" tone="inverse" />
        <span>{{ $tela }}</span>
      </div>
      @if ($loop->first)
        <div class="passo-corpo passo-pessoa">
          <div>
            <svg aria-hidden="true"><use href="#od-cat-pessoas"/></svg>
            <span><strong>{{ $ficha['nome'] }}</strong><small>Pessoa física</small></span>
          </div>
          <div class="passo-cpf">
            <small>CPF</small>
            <strong>{{ str_replace('CPF ', '', $ficha['documento']) }}</strong>
            <i aria-hidden="true">✓</i>
          </div>
        </div>
      @else
        @php($resultado = $loop->last)
        <div class="passo-corpo">
          @foreach ($consultas as [$icone, $rotulo, $achado, $origem, $marca])
            <div>
              @if ($resultado)
                <span><strong>{{ $achado }}</strong><small>{{ $origem }}</small></span>
                <img src="{{ asset('images/orgaos/'.$marca) }}" width="30" height="30" alt="" loading="lazy">
              @else
                <svg aria-hidden="true"><use href="#od-cat-{{ $icone }}"/></svg>
                {{ $rotulo }}
                <i aria-hidden="true">✓</i>
              @endif
            </div>
          @endforeach
        </div>
      @endif
    </div>
  </li>
@endforeach
