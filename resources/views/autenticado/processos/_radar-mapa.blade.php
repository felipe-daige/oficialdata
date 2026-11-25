{{-- Mapa da cobertura, servido sob demanda pela rota `app.processos.radar.mapa` na primeira
     abertura do modal (_radar-cobertura). Reaproveita os contornos de relatorios/_mapa-ufs SEM
     mexer naquele arquivo: o SVG é renderizado e só as classes e a semântica são trocadas aqui.
     Fora a UF disponível, os estados saem do leitor de tela — a lista do modal é a alternativa. --}}
@php
    use App\Services\Monitoramento\RadarDistribuicaoService as Radar;
    use App\Support\Uf;

    $mapa = view('autenticado.relatorios._mapa-ufs')->render();
    $mapa = str_replace(
        ['class="rel-mapa"', 'role="group" aria-label="Selecione os estados do Brasil"'],
        ['class="rd-mapa" focusable="false"', 'role="group" aria-label="Mapa do Brasil: só São Paulo tem cobertura"'],
        $mapa,
    );
    $mapa = preg_replace_callback(
        '/<g class="rel-mapa__estado" data-mapa-uf="([A-Z]{2})"[^>]*>/',
        fn ($m) => isset(Radar::COBERTURAS[$m[1]])
            ? '<g class="rd-mapa-uf rd-mapa-uf--disponivel" data-rd-mapa-uf="'.$m[1].'" role="checkbox" tabindex="0" aria-checked="false" aria-label="'.e($m[1].' - '.Uf::nome($m[1])).'">'
            : '<g class="rd-mapa-uf" data-rd-mapa-uf="'.$m[1].'" aria-hidden="true">',
        $mapa,
    );
    $mapa = preg_replace('/<g class="rel-mapa__rotulo" data-mapa-rotulo="([A-Z]{2})"/', '<g class="rd-mapa-rotulo" data-rd-mapa-rotulo="$1"', $mapa);
    $mapa = str_replace(['rel-mapa__contorno', 'rel-mapa__linha'], ['rd-mapa-contorno', 'rd-mapa-linha'], $mapa);

@endphp
{!! $mapa !!}
