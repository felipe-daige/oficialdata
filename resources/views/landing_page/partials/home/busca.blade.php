{{-- Campo de busca da home: sem uso desde 09/12/2026 (a faixa "Faça uma consulta agora" saiu); pronto para voltar. Os ids vêm de
     fora para o campo poder voltar a aparecer duas vezes sem repetir id. O JS liga por
     `form[data-busca]` (todas), nunca por id. --}}
@php($buscaId = $buscaId ?? 'busca-final')
<form action="{{ route('consulta') }}" method="GET" data-signup="{{ route('signup') }}" data-consultar="{{ route('consultar.registrar') }}" class="search" role="search" aria-label="Consultar um documento" data-busca>
  <label class="search__field" for="{{ $buscaId }}">
    <svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
    <span class="sr-only">CNPJ, CPF, matrícula do imóvel, número do processo ou OAB</span>
    <input id="{{ $buscaId }}" name="cnpj" data-mascara="documento-livre" required aria-describedby="{{ $buscaId }}-hint" autocomplete="off" inputmode="text" placeholder="CPF, CNPJ ou matrícula">
    <span class="search__badge"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg> <span>CNPJ válido</span></span>
  </label>
  <div class="search__foot">
    <p id="{{ $buscaId }}-hint" class="search__hint" aria-live="polite">Consulta CNPJ grátis, sem cadastro. CPF, matrícula, processo e OAB com a sua conta.</p>
    <button class="btn btn--primary" type="submit">Consultar grátis</button>
  </div>
</form>
