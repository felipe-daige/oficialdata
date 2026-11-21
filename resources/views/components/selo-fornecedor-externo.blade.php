{{--
    Selo de procedência: esta consulta é executada por TERCEIRO, não por caminho nosso.

    🔴 **Uma peça, dois sistemas visuais.** O catálogo público (`/apis`, `public-site.css`) e o
    catálogo do portal (`api.oficialdata.com.br/docs`, `api-documentacao.css`) têm paletas e
    tokens próprios, e os dois mostram este selo. A classe é a mesma nos dois; cada folha pinta
    com os seus tokens. Duplicar o MARKUP é que criaria a divergência — o texto do selo e a
    frase do tooltip saem de `ProcedenciaFonte`, nunca digitados na view.

    ⚠️ **O tooltip é hover (e leitor de tela), não toque.** No celular ninguém passa o mouse: o
    `aria-label` carrega a frase inteira para a tecnologia assistiva, e a página da fonte repete
    a procedência em TEXTO, fora do tooltip. O selo nunca é o único lugar onde a informação está.
--}}
@props(['aviso' => null, 'classe' => ''])

@php
    $texto = $aviso ?: \App\Support\ProcedenciaFonte::aviso();
    $rotulo = \App\Support\ProcedenciaFonte::SELO;
@endphp

<span class="od-selo-externo {{ $classe }}"
      data-od-tip="{{ $texto }}"
      role="note"
      aria-label="{{ $rotulo }}: {{ $texto }}">{{ $rotulo }}</span>
