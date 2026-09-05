@props([
    'chave' => '',        // chave da fonte (`orgaos.siglas`)
    'nome' => '',         // nome da fonte, para derivar a sigla quando não há curadoria
    'sigla' => null,      // atalho: passa a sigla pronta e pula a resolução
    'cor' => '#1e4679',   // base da placa — a cor da categoria do card
    'px' => 44,           // lado da placa
    'raio' => null,       // border-radius; padrão = 18% do lado, como o `rounded-lg` do slot
])

{{-- Placa com a sigla da fonte: a marca de quem não tem brasão (CND multi-origem, fontes
     derivadas). Substitui o monograma chapado — e a marca da casa, que repetia a MESMA arte em
     todos esses cards. Aqui cada fonte tem placa própria, e a cor sai da categoria: o slot
     continua dizendo "isto é fiscal" antes de o usuário ler o rótulo.

     🔴 É CSS, não imagem. Um PNG por fonte seriam 14 assets para regerar a cada sigla nova, e
     nenhum deles nítido nos quatro tamanhos em que o slot aparece (28px na vitrine pública,
     38px em /apis, 44px no catálogo, 58px na página da fonte). O material — bisel, grão,
     luz no canto superior esquerdo — é o mesmo da marca que ela substituiu. --}}

@php
    $texto = $sigla !== null && $sigla !== ''
        ? mb_substr($sigla, 0, \App\Support\SiglaFonte::MAX)
        : \App\Support\SiglaFonte::de($chave, $nome);

    // A fonte encolhe com o nº de letras, não com o tamanho da placa só: "AF" e "PLACA" no mesmo
    // slot de 44px pedem corpos bem diferentes para ocuparem a mesma largura óptica.
    $fator = [1 => 0.46, 2 => 0.40, 3 => 0.30, 4 => 0.245, 5 => 0.205][mb_strlen($texto)] ?? 0.205;
    $corpo = round($px * $fator, 1);
    $raio = $raio ?? round($px * 0.18, 1);
@endphp

@once
<style>
/* Sem `position` aqui: este <style> entra no corpo da página e venceria o `.absolute` do
   Tailwind (mesma especificidade, regra mais tarde) em quem posiciona a placa por classe. A
   posição vai no style inline do elemento, onde quem chama consegue trocá-la. */
.od-marca{display:inline-flex;align-items:center;justify-content:center;
    flex-shrink:0;overflow:hidden;isolation:isolate;
    background:
        radial-gradient(105% 85% at 26% 6%, rgba(255,255,255,.16) 0%, rgba(255,255,255,.04) 45%, rgba(0,0,0,0) 72%),
        radial-gradient(160% 150% at 80% 118%, rgba(0,0,0,.55) 0%, rgba(0,0,0,0) 62%),
        linear-gradient(160deg,
            color-mix(in srgb, var(--od-marca-base) 76%, #ffffff) 0%,
            var(--od-marca-base) 42%,
            color-mix(in srgb, var(--od-marca-base) 60%, #000000) 80%,
            color-mix(in srgb, var(--od-marca-base) 38%, #000000) 100%);
    box-shadow:inset 0 1px 1px rgba(255,255,255,.28), inset 0 -2px 5px rgba(0,0,0,.45),
               inset 0 0 0 1px rgba(255,255,255,.10);}
/* Grão por cima de tudo: é o que tira a placa do "gradiente de CSS" e aproxima de peça
   fotografada. `overlay` para escurecer e clarear ao mesmo tempo, sem lavar a cor da base. */
.od-marca::after{content:"";position:absolute;inset:-20%;pointer-events:none;opacity:.22;
    mix-blend-mode:overlay;background-size:90px 90px;
    background-image:url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120"><filter id="n"><feTurbulence type="fractalNoise" baseFrequency="0.9" numOctaves="4" stitchTiles="stitch"/><feColorMatrix type="saturate" values="0"/></filter><rect width="120" height="120" filter="url(%23n)"/></svg>');}
.od-marca b{position:relative;z-index:2;font-weight:800;letter-spacing:.02em;line-height:1;
    background:linear-gradient(155deg,#ffffff 0%,#e3eaf6 28%,#b3c1d8 52%,#93a3bd 62%,#dbe4f2 82%,#ffffff 100%);
    -webkit-background-clip:text;background-clip:text;color:transparent;
    /* Bisel: sombra embaixo e fio de luz em cima, na mesma direção da luz da placa. */
    filter:drop-shadow(0 1px 0 rgba(0,0,0,.55)) drop-shadow(0 -0.5px 0 rgba(255,255,255,.28));}
@supports not (background-clip: text){ .od-marca b{color:#eef2f9;background:none} }
</style>
@endonce

<span {{ $attributes->except('style')->merge(['class' => 'od-marca']) }}
      style="position:relative;--od-marca-base:{{ $cor }};width:{{ $px }}px;height:{{ $px }}px;border-radius:{{ $raio }}px;{{ $attributes->get('style') }}"
      @if(! $attributes->has('aria-label')) aria-hidden="true" @endif>
    <b style="font-size:{{ $corpo }}px">{{ $texto }}</b>
</span>
