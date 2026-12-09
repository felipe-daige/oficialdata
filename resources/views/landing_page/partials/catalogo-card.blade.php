{{-- Cartão de UMA fonte do catálogo público.

     Existe como parcial porque o mesmo cartão aparece em dois lugares com regras diferentes de
     exibição: dentro do modal (`partials/modal-catalogo`, filtrável) e como amostra na seção
     "Catálogo aberto" da home. Duplicar a marcação faria as duas divergirem no primeiro campo
     novo do catálogo — foi o que já aconteceu entre a `/precos` e a `/consulta` antes de as duas
     passarem a ler `ResumoFontesPublicas::catalogoPublico()`.

     O CSS (`.od-cat-card*`) mora no `<style>` do `modal-catalogo` e não é escopado ao `<dialog>`:
     quem usa este cartão fora do modal precisa incluir o modal na mesma página.

     Parâmetros:
       $fonte      item de `ResumoFontesPublicas::catalogoPublico()`
       $semPreco   (opcional, default false) esconde o preço avulso; o selo "Em breve" continua.
       $filtravel  (opcional, default true) marca o cartão para a busca/filtro do modal.
                   Fora do modal fica `false`: sem isso, o `aplicar()` do filtro esconderia
                   cartões da home ao filtrar por CPF/CNPJ dentro do modal. --}}
@php
    $filtravel = $filtravel ?? true;
    // Índice de busca no servidor: o filtro do cliente compara uma string só, em vez de varrer o
    // DOM de cada cartão a cada tecla.
    $indice = mb_strtolower(implode(' ', array_filter([
        $fonte['nome'], $fonte['descricao'], $fonte['orgao_nome'],
        $fonte['grupo'], $fonte['documentos'],
    ])));
@endphp
<a class="od-cat-card"
   href="{{ route('signup') }}?origem={{ $origem ?? 'catalogo' }}&fonte={{ urlencode($fonte['chave']) }}"
   @if($filtravel) data-cat-item @endif
   data-pessoa="{{ implode(' ', $fonte['tipos_pessoa']) }}"
   data-busca="{{ $indice }}">
    <div class="od-cat-card__top">
        @if($fonte['orgao_logo'])
            <img src="{{ asset($fonte['orgao_logo']) }}" alt="{{ $fonte['orgao_nome'] }}" loading="lazy" decoding="async" width="28" height="28"
                 style="background-color:{{ $fonte['orgao_logo_fundo'] ?? '#ffffff' }};padding:2px;border-radius:4px">
        @else
            <x-marca-fonte :chave="$fonte['chave']" :nome="$fonte['nome']"
                           :cor="\App\Support\CorCategoria::de($fonte['grupo'] ?? null)"
                           :px="28" />
        @endif
        <span class="od-cat-card__preco">
            @if($fonte['em_breve'] ?? false)
                <span class="od-cat-card__breve">Em breve</span>
            @endif
            @unless($semPreco ?? false)
                {{ $fonte['preco_a_partir_de'] ? 'a partir de ' : '' }}{{ \App\Support\Dinheiro::brl($fonte['preco']) }}
            @endunless
        </span>
    </div>
    <h3>{{ $fonte['nome'] }}</h3>
    <p>{{ $fonte['descricao'] }}</p>
    <footer>
        <span class="od-cat-card__tag">{{ $fonte['grupo'] }}</span>
        @if($fonte['documentos'])
            <span class="od-cat-card__tag">{{ $fonte['documentos'] }}</span>
        @endif
        @if($fonte['sensivel'])
            <span class="od-cat-card__tag od-cat-card__tag--alerta" title="Exige finalidade declarada (LGPD)">Dado sensível</span>
        @endif
    </footer>
</a>
