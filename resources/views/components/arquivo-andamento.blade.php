@props(['modo' => 'enviar', 'tamanho' => 48])
{{--
    A folha animada de um arquivo em andamento, para qualquer tela que envia ou processa arquivo (OficialData e Ficha):
    - `enviar`: a folha enche de baixo para cima. O quanto vem de `--aa-progresso` (0 a 1), posto pelo JavaScript da
      tela no próprio elemento ou num pai; sem ele, só a seta se move.
    - `ler`: uma faixa passa pela folha e as linhas acendem. Para servidor conferindo ou lendo o arquivo.
    - `baixar`: a seta desce até a bandeja. A janela de download da OficialData (resources/js/downloads.js).
    Trocar `data-modo` troca a animação. É enfeite: quem conta o andamento é o texto ao lado, num role="status".
    Cores: `color` (traço) e `--aa-cor` (o que acende). A tela precisa do css/arquivo-andamento.css.
--}}
<span class="arquivo-andamento" data-modo="{{ $modo }}" style="--aa-tamanho: {{ (int) $tamanho }}px" aria-hidden="true">
    <svg viewBox="0 0 64 72" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
        <path class="aa-folha" d="M14 6h24l14 14v40a6 6 0 0 1-6 6H14a6 6 0 0 1-6-6V12a6 6 0 0 1 6-6z"/>
        <path d="M38 6v10a4 4 0 0 0 4 4h10"/>
        {{-- O svg de dentro corta o que passa da folha, sem precisar de clipPath com id (vários na mesma tela). --}}
        <svg class="aa-enviar" x="13" y="25" width="34" height="36" viewBox="0 0 34 36">
            <rect class="aa-cheio" width="34" height="36" rx="3" stroke="none"/>
            <g class="aa-seta"><path d="M17 28V10"/><path d="m9 17 8-8 8 8"/></g>
        </svg>
        <g class="aa-baixar">
            <g class="aa-seta-baixo"><path d="M32 28v20"/><path d="m24 40 8 8 8-8"/></g>
            <path class="aa-bandeja" d="M20 57h24"/>
        </g>
        <g class="aa-ler">
            <path class="aa-linha" d="M17 30h26"/><path class="aa-linha" d="M17 39h26"/><path class="aa-linha" d="M17 48h26"/><path class="aa-linha" d="M17 57h14"/>
            <path class="aa-faixa" d="M3 24h54"/>
        </g>
    </svg>
</span>
