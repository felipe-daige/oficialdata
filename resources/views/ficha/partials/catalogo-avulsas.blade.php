@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\MarcaFicha;
@endphp
{{-- As consultas avulsas em grade de ícones, sem preço nem frase: cada uma leva à página dela (/documentos/{slug}).
     Computador: os 3 grupos à vista, um por linha. Celular: um grupo por vez, pelas abas (rádio + :has() no CSS,
     sem JavaScript; sem :has(), os 3 grupos aparecem). --}}
<div class="fi-catalogo">
    <fieldset class="fi-catalogo__abas">
        <legend class="fi-sr">Grupo de consultas</legend>
        @foreach (DocumentosFichaPagina::ABAS as [$curtoGrupo, $iconeGrupo])
            <label><input type="radio" name="fi-catalogo" value="{{ $loop->index }}" @checked($loop->first)><span>{{ $curtoGrupo }}</span></label>
        @endforeach
    </fieldset>
    @foreach (DocumentosFichaPagina::GRUPOS as $grupo => $slugs)
        <div class="fi-catalogo__grupo" data-grupo="{{ $loop->index }}">
            <h3 class="fi-catalogo__titulo"><span>@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ABAS[$grupo][1]])</span>{{ $grupo }}</h3>
            <ul>
                @foreach ($slugs as $slug)
                    @php $d = DocumentosFicha::buscar($slug); @endphp
                    @continue($d === null || ! $d['disponivel'])
                    <li><a href="{{ MarcaFicha::url('/documentos/'.$slug) }}" title="{{ $d['nome'] }}"><span class="fi-catalogo__icone">@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ICONES[$slug]])</span><strong>{{ DocumentosFichaPagina::ROTULOS[$slug] }}</strong></a></li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
