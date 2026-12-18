{{-- Consultas da conta (17/12/2026, desenho aprovado pelo Felipe): certidões, matrícula e pesquisas em folhas de papel, em três grupos,
     todas do mesmo tamanho (a área do nome e da frase é fixa, ver VitrineConsultas). No celular viram lista, com atalhos dos grupos.
     A folha abre a gaveta com o resumo e, em "Pedir", o formulário (js/ficha-painel.js). --}}
@extends('ficha.layout', ['area' => 'documentos'])
@php
    use App\Support\Ficha\MarcaFicha;
    $cards = collect($grupos)->flatMap(fn (array $g) => $g['cards'])->keyBy('slug');
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    <div class="vt-tela">
        <header class="a-cab vt-cab">
            <div>
                <h1>Consultas</h1>
                <p>Certidões, matrícula e pesquisas, uma de cada vez.</p>
            </div>
            @include('ficha.partials.ja-tenho')
        </header>
        @if ($daPessoa ?? null)
            {{-- Veio da página da pessoa: as consultas dela já levam o nome e o documento ao formulário. --}}
            <p class="a-escolhida a-escolhida--faixa" role="status">
                <span class="pp-ini" aria-hidden="true">{{ \App\Support\Ficha\FichaDaPessoa::iniciais($daPessoa['nome']) }}</span>
                <span class="a-escolhida__quem"><span>Consultas para</span> <strong>{{ $daPessoa['nome'] }}</strong> <span class="a-datilo">{{ $daPessoa['documento'] }}</span></span>
                <a class="a-link" href="{{ MarcaFicha::url('/app/consultas') }}">Outra pessoa</a>
            </p>
        @endif
        @if (count($grupos) > 1)
            <nav class="cs-atalhos" aria-label="Grupos de consultas">
                @foreach ($grupos as $chave => $g)<a href="#{{ $chave }}">{{ $g['nome'] }} <span>{{ count($g['cards']) }}</span></a>@endforeach
            </nav>
        @endif
        @foreach ($grupos as $chave => $g)
            <section class="cs-grupo" id="{{ $chave }}" aria-labelledby="{{ $chave }}-titulo">
                <div class="cs-grupo__cab"><h2 id="{{ $chave }}-titulo">{{ $g['nome'] }}</h2><p>{{ $g['apoio'] }}</p></div>
                <ul class="cs-folhas">
                    @foreach ($g['cards'] as $c)
                        <li>
                            <a class="cs-folha" href="{{ MarcaFicha::url('/app/certidoes/'.$c['slug'].'/pedir') }}{{ ($daPessoa ?? null) && $c['daPessoa'] ? '?pessoa='.$daPessoa['id'] : '' }}"
                               data-relatorio data-resumo="resumo-{{ $c['slug'] }}" data-titulo="{{ $c['titulo'] }}" data-apoio="{{ $c['frase'] }}">
                                <span data-selo hidden>@include('ficha.partials.icone', ['nome' => $c['icone']])</span>
                                <span class="cs-folha__marca">@if ($c['logo'])@include('ficha.partials.orgaos', ['logos' => [$c['logo']], 'tam' => 'g', 'descrever' => true])@else<span class="cs-folha__icone">@include('ficha.partials.icone', ['nome' => $c['icone']])</span>@endif</span>
                                @if ($c['fe'])<span class="cs-folha__fe">Fé pública</span>@endif
                                <span class="cs-folha__texto"><strong>{{ $c['nome'] }}</strong><span>{{ $c['frase'] }}</span></span>
                                <span class="cs-folha__preco">@if ($c['valor'])@if ($c['antes'])<span>{{ $c['antes'] }}</span> @endif<b>{{ $c['valor'] }}</b>@if ($c['depois']) <span>{{ $c['depois'] }}</span>@endif @else<span>O cartório informa o valor</span>@endif</span>
                                <span class="cs-folha__prazo">@include('ficha.partials.icone', ['nome' => 'relogio']){{ $c['prazo'] }}</span>
                                <span class="cs-folha__pedir">Pedir</span>
                                <span class="cs-folha__seta" aria-hidden="true">@include('ficha.partials.icone', ['nome' => 'seta'])</span>
                            </a>
                            <template id="resumo-{{ $c['slug'] }}">
                                @include('ficha.partials.resumo-consulta', ['c' => $c, 'cards' => $cards])
                            </template>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        @if ($relatorio['disponivel'] ?? false)
            <a class="vt-ponte" href="{{ MarcaFicha::url(MarcaFicha::RELATORIOS) }}">
                @include('ficha.partials.icone', ['nome' => 'escudo'])
                <span><strong>Vai comprar um imóvel?</strong><span>Um relatório só confere matrícula, vendedor, processos e IPTU, por {{ $relatorio['preco'] }}.</span></span>
                <b>Ver relatórios</b>
            </a>
        @endif
    </div>
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar às consultas'])
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush
