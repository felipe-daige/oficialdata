@props([
    /* rota que devolve o HTML do miolo (sem layout, respondendo a XHR) */
    'url',
    /* forma do esqueleto enquanto não chega */
    'forma' => 'texto',
    'linhas' => 4,
])
{{--
    Bloco que só busca o próprio conteúdo quando chega perto da dobra.

    Lazy loading de CONTEÚDO, não de imagem: o gráfico do painel, o mapa do endereço e a tabela
    de sócios custam consulta no banco e render de biblioteca pesada. Adiando os que nascem
    abaixo da dobra, a primeira tela chega antes e o resto entra sem a pessoa esperar por ele.

    A busca dispara 400px ANTES do bloco aparecer (`rootMargin` do observador em `motion.js`),
    então na rolagem normal ele já chega pronto — o esqueleto só é visto em conexão lenta ou
    salto direto para o fim da página.

    O endpoint precisa responder o MIOLO, não a página: o `Accept: text/html` vem com
    `X-Requested-With: XMLHttpRequest`, e devolver o layout completo aninharia header dentro do
    bloco (a mesma armadilha do contrato do spa.js).

    Uso:
        <x-bloco-adiado url="{{ route('app.bi.grafico-faturamento') }}" forma="grafico" />

    Evento ao terminar: `motion:carregado` (borbulha), para a tela ligar o que depender do DOM
    novo — ApexCharts, Leaflet, tudo que mede o próprio container.
--}}
<div {{ $attributes->merge(['class' => 'motion-bloco-adiado']) }}
     data-motion-adiado="{{ $url }}"
     aria-busy="true"
     aria-live="polite">
    <div data-motion-conteudo>
        <x-esqueleto :forma="$forma" :linhas="$linhas" />
    </div>
</div>
