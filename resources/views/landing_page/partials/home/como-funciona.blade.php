@php
    $passos = [
        ['Busque', 'identidade', 'Defina quem investigar', 'Comece pelo nome, CPF ou CNPJ. Confira os dados cadastrais para distinguir pessoas com o mesmo nome.'],
        ['Explore', 'vinculos', 'Siga os vínculos', 'Descobriu uma empresa ligada ao CPF? Use o CNPJ para consultar outros sócios, imóveis e processos.'],
        ['Confira', 'documento', 'Confira as fontes', 'Veja de onde veio cada resultado e baixe os comprovantes disponíveis para documentar o caso.'],
    ];
@endphp
<section class="como-funciona" id="como-funciona" data-como-funciona aria-labelledby="como-funciona-titulo">
  <div class="wrap">
    <p class="como-funciona__olho">Como funciona</p>
    <h2 id="como-funciona-titulo">Do CPF à rede de vínculos</h2>
    <div class="como-funciona__passos" role="tablist" aria-label="Passos">
      @foreach ($passos as [$aba])
        <button type="button" id="como-aba-{{ $loop->iteration }}" role="tab" aria-controls="como-tela-{{ $loop->iteration }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $loop->iteration }} {{ $aba }}</button>
      @endforeach
    </div>
    <ol class="como-funciona__telas">
      @foreach ($passos as [$aba, $imagem, $titulo, $texto])
        <li class="como-funciona__tela" id="como-tela-{{ $loop->iteration }}" data-tela>
          <img src="{{ asset('images/landing/home/'.$imagem.'.webp') }}" width="352" height="352" loading="lazy" decoding="async" alt="">
          <div class="como-funciona__cab">
            <span class="como-funciona__n" aria-hidden="true">{{ $loop->iteration }}</span>
            <h3>{{ $titulo }}</h3>
          </div>
          <p>{{ $texto }}</p>
        </li>
      @endforeach
    </ol>
    <button type="button" class="como-funciona__proximo">Próximo passo <span aria-hidden="true">→</span></button>
  </div>
</section>
