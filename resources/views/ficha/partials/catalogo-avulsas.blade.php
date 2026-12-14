@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\MarcaFicha;
@endphp
{{-- As consultas avulsas em grade de ícones, sem preço nem frase: cada uma leva à página dela (/documentos/{slug}).
     Computador: os grupos à vista, um por linha. Celular: um grupo por vez, pelas abas (rádio + :has() no CSS,
     sem JavaScript; sem :has(), todos aparecem). --}}
@php
    // Só o que está à venda agora; grupo vazio (as consultas de pessoa sem preço) não ganha aba.
    $gruposCatalogo = array_filter(array_map(fn (array $slugs) => array_values(array_filter($slugs, fn (string $s) => DocumentosFicha::vende(DocumentosFicha::buscar($s)))),
        DocumentosFichaPagina::GRUPOS));
@endphp
<div class="fi-catalogo">
    <fieldset class="fi-catalogo__abas">
        <legend class="fi-sr">Grupo de consultas</legend>
        @foreach (array_keys($gruposCatalogo) as $grupo)
            <label><input type="radio" name="fi-catalogo" value="{{ $loop->index }}" @checked($loop->first)><span>{{ DocumentosFichaPagina::ABAS[$grupo][0] }}</span></label>
        @endforeach
    </fieldset>
    @foreach ($gruposCatalogo as $grupo => $slugs)
        <div class="fi-catalogo__grupo" data-grupo="{{ $loop->index }}">
            <h3 class="fi-catalogo__titulo"><span>@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ABAS[$grupo][1]])</span>{{ $grupo }}</h3>
            <ul>
                @foreach ($slugs as $slug)
                    @php $d = DocumentosFicha::buscar($slug); @endphp
                    <li><a href="{{ MarcaFicha::url('/documentos/'.$slug) }}" title="{{ $d['nome'] }}">@if (($logosDoc = \App\Support\Ficha\OrgaosFicha::doDocumento($slug)) !== [])@include('ficha.partials.orgaos', ['logos' => $logosDoc, 'tam' => 'm'])@else<span class="fi-catalogo__icone">@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ICONES[$slug]])</span>@endif<strong>{{ DocumentosFichaPagina::ROTULOS[$slug] }}</strong></a></li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
