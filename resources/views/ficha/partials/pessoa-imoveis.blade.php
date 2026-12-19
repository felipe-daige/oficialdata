{{--
    Imóveis ligados ao documento, na ficha da pessoa (18/12/2026): um cartão por imóvel, com a maquete do tipo dele. `$im` vem de
    App\Support\Ficha\ImoveisDaPessoa. Os filtros e o "Ver mais" são do js/ficha-pessoa.js: sem ele, tudo aparece.
--}}
@php use App\Support\Ficha\ImoveisDaPessoa; @endphp
<section class="pp-secao pp-imoveis" id="tema-imoveis" aria-labelledby="pp-t-imoveis" data-imoveis>
    <header class="pp-secao__cab">
        <h2 id="pp-t-imoveis">
            @include('ficha.partials.icone', ['nome' => 'casa'])
            Imóveis ligados a este {{ $p['pj'] ? 'CNPJ' : 'CPF' }}
        </h2>
    </header>
    @if ($im['filtros'])
        <div class="pp-im-filtros" role="group" aria-label="Filtrar os imóveis" data-im-filtros hidden>
            @foreach ($im['filtros'] as $f)
                <button type="button" data-im-filtro="{{ $f['chave'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $f['nome'] }} {{ $f['n'] }}</button>
            @endforeach
        </div>
    @endif
    @if ($im['itens'])
        <ul class="pp-im-grade" data-im-grade>
            @foreach ($im['itens'] as $i)
                <li class="pp-im" data-im="{{ $i['ligacao'] }}">
                    <div class="pp-im__palco">
                        <span class="pp-im__selo" style="background-color: {{ $i['cor'] }}">{{ $i['selo'] }}</span>
                        @include('ficha.partials.maquete-imovel', ['maquete' => $i['maquete']])
                    </div>
                    <div class="pp-im__corpo">
                        <div>
                            <h3>{{ $i['nome'] }}</h3>
                            @if ($i['lugar'])<p class="pp-im__lugar">{{ $i['lugar'] }}</p>@endif
                        </div>
                        <dl>
                            @foreach ($i['dados'] as $d)
                                <div><dt>{{ $d['rotulo'] }}</dt><dd>{{ $d['valor'] }}</dd></div>
                            @endforeach
                        </dl>
                        <div class="pp-im__pe">
                            <span>{{ $i['origem'] }}</span>
                            <a @class(['pp-acao', 'pp-acao--pedir' => $i['acao']['gaveta']]) href="{{ $i['acao']['url'] }}" @if ($i['acao']['gaveta']) data-relatorio data-titulo="Matrícula do imóvel" @endif aria-label="{{ $i['acao']['rotulo'] }}: {{ $i['nome'] }}">{{ $i['acao']['rotulo'] }}</a>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
        <button class="pp-im-mais" type="button" data-im-mais hidden></button>
        @if ($im['total'] > count($im['itens']))<p class="a-fina">Mostramos {{ count($im['itens']) }} de {{ $im['total'] }}. Os outros estão nos pedidos.</p>@endif
    @endif
    <div class="pp-im-busca">
        <p><strong>{{ $im['agora'] ? 'Procurando nos cartórios agora.' : $im['cobertura']['texto'] }}</strong>@if (! $im['agora'] && $im['cobertura']['falta']) {{ $im['cobertura']['falta'] }}@endif</p>
        @if ($im['agora'])
            <a class="pp-acao" href="{{ $im['agora'] }}">Acompanhar @include('ficha.partials.icone', ['nome' => 'seta'])</a>
        @elseif ($im['procurar'])
            <a class="a-btn" href="{{ $im['procurar']['url'] }}" data-relatorio data-titulo="{{ $im['procurar']['nome'] }}">{{ $im['procurar']['rotulo'] }}</a>
        @endif
    </div>
</section>
