<section class="como-funciona" id="como-funciona" aria-labelledby="como-funciona-titulo">
  <div class="wrap">
    <h2 id="como-funciona-titulo">Como funciona</h2>
    <ol class="como-funciona__passos">
      @foreach ([
          ['Digite o documento', 'CPF, CNPJ ou matrícula do imóvel.'],
          ['Escolha o que consultar', 'Pessoas, empresas, imóveis, veículos, processos e dívidas.'],
          ['Receba com a origem', 'Cada resultado mostra de onde veio e traz o comprovante.'],
      ] as $i => [$titulo, $texto])
        <li>
          <span class="como-funciona__n" aria-hidden="true">{{ $i + 1 }}</span>
          <div><h3>{{ $titulo }}</h3><p>{{ $texto }}</p></div>
        </li>
      @endforeach
    </ol>
  </div>
</section>
