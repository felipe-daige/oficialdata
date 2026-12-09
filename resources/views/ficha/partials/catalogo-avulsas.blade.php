@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\MarcaFicha;
    $nivel = $nivel ?? 'h3';
    $icones = ['Matrícula e certidões' => 'documento', 'Pesquisas de imóveis' => 'lupa', 'Registro, monitor e IPTU' => 'relogio'];
@endphp
{{-- As consultas avulsas em 3 grupos, sem preço: cada uma leva à página dela (/documentos/{slug}). --}}
<div class="fi-catalogo">
    @foreach (DocumentosFichaPagina::GRUPOS as $grupo => $slugs)
        <div class="fi-catalogo__grupo">
            <{{ $nivel }} class="fi-catalogo__titulo"><span>@include('ficha.partials.icone', ['nome' => $icones[$grupo]])</span>{{ $grupo }}</{{ $nivel }}>
            <ul>
                @foreach ($slugs as $slug)
                    @php $d = DocumentosFicha::buscar($slug); @endphp
                    @continue($d === null || ! $d['disponivel'])
                    <li><a href="{{ MarcaFicha::url('/documentos/'.$slug) }}"><i class="fi-catalogo__icone">@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ICONES[$slug]])</i><strong>{{ $d['nome'] }}</strong><span>{{ DocumentosFichaPagina::de($slug)['curto'] }}</span>@include('ficha.partials.icone', ['nome' => 'seta', 'classe' => 'fi-catalogo__seta'])</a></li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
