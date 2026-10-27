{{-- Mapa da revisão da vigilância. Reaproveita os contornos IBGE de relatorios/_mapa-ufs SEM mexer
     naquele arquivo (mesmo jeito do _radar-mapa): só classes, atributos e a hachura da Justiça
     Federal mudam aqui. A categoria de cada UF é pintada no cliente a partir da revisão do servidor
     (public/js/vigilancia.js); até lá nenhuma UF é interativa e todas ficam fora do leitor de tela —
     a lista ao lado é a alternativa textual. --}}
@php
    use App\Support\Uf;

    $mapa = view('autenticado.relatorios._mapa-ufs')->render();
    $mapa = str_replace(
        ['class="rel-mapa"', 'role="group" aria-label="Selecione os estados do Brasil" xmlns="http://www.w3.org/2000/svg">'],
        [
            'class="vig-mapa" data-vig-mapa focusable="false"',
            'role="group" aria-label="Mapa da cobertura desta contratação" xmlns="http://www.w3.org/2000/svg">'
                .'<defs><pattern id="vig-hachura" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">'
                .'<rect class="vig-hachura-fundo" width="7" height="7"/><rect class="vig-hachura-linha" width="3" height="7"/>'
                .'</pattern></defs>',
        ],
        $mapa,
    );
    $mapa = preg_replace_callback(
        '/<g class="rel-mapa__estado" data-mapa-uf="([A-Z]{2})"[^>]*>/',
        fn ($m) => '<g class="vig-mapa-uf" data-vig-uf="'.$m[1].'" data-vig-uf-nome="'.e(Uf::nome($m[1])).'" aria-hidden="true">',
        $mapa,
    );
    $mapa = preg_replace('/<g class="rel-mapa__rotulo" data-mapa-rotulo="([A-Z]{2})"/', '<g class="vig-mapa-rotulo" data-vig-uf-rotulo="$1"', $mapa);
    $mapa = str_replace(['rel-mapa__contorno', 'rel-mapa__linha'], ['vig-mapa-contorno', 'vig-mapa-linha'], $mapa);
@endphp
{!! $mapa !!}
