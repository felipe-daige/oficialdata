{{-- Campo de busca da home. Aparece DUAS vezes na página (hero e demonstração), então os ids
     vêm de fora: id repetido quebra o `aria-describedby`, que passaria a apontar para o hint da
     outra instância. O JS liga por `form[data-busca]` (todas), nunca por id. --}}
@php($buscaId = $buscaId ?? 'busca-final')
<form action="{{ route('consulta') }}" method="GET" data-signup="{{ route('signup') }}" data-consultar="{{ route('consultar.registrar') }}" class="search" role="search" aria-label="Consultar um documento" data-busca>
  <label class="search__field" for="{{ $buscaId }}">
    <svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
    <span class="sr-only">CNPJ, CPF, matrícula do imóvel, número do processo ou OAB</span>
    <input id="{{ $buscaId }}" name="cnpj" data-mascara="documento-livre" required aria-describedby="{{ $buscaId }}-hint" autocomplete="off" inputmode="text" placeholder="Digite o documento">
    <span class="search__badge"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg> <span>CNPJ válido</span></span>
  </label>
  <div class="search__foot">
    <p id="{{ $buscaId }}-hint" class="search__hint" aria-live="polite">Consulta CNPJ grátis, sem cadastro. CPF, matrícula, processo e OAB com a sua conta.</p>
    <button class="btn btn--primary" type="submit">Consultar grátis</button>
  </div>
</form>
<div class="chips"><span>Experimente:</span><button type="button" class="chip" data-exemplo="11.222.333/0001-81" aria-pressed="false">Empresa</button><button type="button" class="chip" data-exemplo="529.982.247-25" aria-pressed="false">Pessoa</button><button type="button" class="chip" data-exemplo="Matrícula 12345" aria-pressed="false">Imóvel</button><button type="button" class="chip" data-exemplo="1012345-98.2025.8.26.0100" aria-pressed="false">Processo</button><button type="button" class="chip" data-exemplo="SP 123456" aria-pressed="false">OAB</button></div>
