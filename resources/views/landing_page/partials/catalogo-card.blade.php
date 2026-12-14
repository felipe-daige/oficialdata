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
   data-assunto="{{ implode(' ', \App\Support\Landing\AssuntosCatalogo::de($fonte)) }}"
   data-busca="{{ $indice }}">
    {{-- Mesmo desenho do cartão do catálogo logado (09/12/2026): marca do órgão à esquerda, selos
         à direita, categoria, nome e descrição em até duas linhas, rodapé alinhado entre vizinhos. --}}
    <div class="od-cat-card__top">
        <span class="od-cat-card__marca" @if($fonte['orgao_nome']) title="{{ $fonte['orgao_nome'] }}" @endif>
            @if($fonte['orgao_logo'])
                <img src="{{ asset($fonte['orgao_logo']) }}" alt="{{ $fonte['orgao_nome'] }}" loading="lazy" decoding="async" width="48" height="48"
                     style="background-color:{{ $fonte['orgao_logo_fundo'] ?? '#ffffff' }}">
            @else
                <x-marca-fonte :chave="$fonte['chave']" :nome="$fonte['nome']"
                               :cor="\App\Support\CorCategoria::de($fonte['grupo'] ?? null)"
                               :px="48" :raio="0" />
            @endif
        </span>
        <span class="od-cat-card__selos">
            @if($fonte['em_breve'] ?? false)
                <span class="od-cat-card__breve">Em breve</span>
            @endif
            @if($fonte['sensivel'])
                <span class="od-cat-card__tag od-cat-card__tag--alerta" title="Exige finalidade declarada (LGPD)">Dado sensível</span>
            @endif
        </span>
    </div>
    <span class="od-cat-card__categoria">{{ $fonte['grupo'] }}</span>
    <h3 class="od-cat-card__nome">{{ $fonte['nome'] }}</h3>
    @if($fonte['descricao'])
        <p class="od-cat-card__desc">{{ $fonte['descricao'] }}</p>
    @endif
    <footer class="od-cat-card__rodape">
        <span class="od-cat-card__docs">{{ $fonte['documentos'] ?: 'Consulta' }}</span>
        @unless($semPreco ?? false)
            <span class="od-cat-card__preco">{{ $fonte['preco_a_partir_de'] ? 'a partir de ' : '' }}{{ \App\Support\Dinheiro::brl($fonte['preco']) }}</span>
        @endunless
    </footer>
</a>
