{{-- Logo do tribunal no PDF. Parâmetros: sigla, lado (px), reservar (padrão sim: sem logo, guarda o espaço
     para a sigla alinhar com as vizinhas). Descer metade do lado centraliza o logo nas maiúsculas com a
     entrelinha 1,5 do relatório; medido em 18 e 28 px (25/11/2026). --}}
@php($logoTribunal = \App\Support\LogoPdf::dataUri($sigla))
@php($vaoLogo = max(5, (int) round($lado * 0.35)))
@if($logoTribunal)<img src="{{ $logoTribunal }}" alt="" style="width:{{ $lado }}px; height:{{ $lado }}px; vertical-align:-{{ (int) round($lado * 0.5) }}px; margin-right:{{ $vaoLogo }}px;">@elseif($reservar ?? true)<span style="display:inline-block; width:{{ $lado + $vaoLogo }}px;"></span>@endif
