@extends('admin.layout')

{{--
    Ofertas do admin novo (docs/produtos/admin/README.md): planos, kits, perguntas e pautas,
    parâmetros comerciais e materiais. Editores em gaveta larga pelas URLs `?plano=`, `?kit=`,
    `?pergunta=` e `?pauta=`; listas de kits, perguntas e o comparativo por `?gaveta=`. Todo
    formulário posta na rota de sempre com `_gaveta`, e o controller antigo volta para cá.
--}}

@use('App\Support\Dinheiro')

@section('titulo', 'Ofertas')
@section('subtitulo', 'Planos, kits, perguntas e materiais')

@php
    $valorParametro = fn (array $p, $valor) => match (true) {
        $valor === null => '-',
        ! empty($p['opcoes']) => $p['opcoes'][(string) (int) $valor] ?? (string) $valor,
        $p['tipo'] === 'float' => Dinheiro::brl((float) $valor),
        default => number_format((int) $valor, 0, ',', '.'),
    };
    $parametros = $comercial['parametros'] + $comercial['parametrosCartorio'];
    $totalKits = $kits->count();
    $comArquivo = collect($materiais)->filter(fn ($m) => $m['arquivo'] !== null);
    // O valor digitado volta só no formulário que voltou com erro (old('_gaveta')), nunca nos outros.
    $velho = fn (string $gaveta, string $campo, $padrao = null) => old('_gaveta') === $gaveta ? old($campo, $padrao) : $padrao;
@endphp

@section('conteudo')
    <div class="grade">
        <div class="col">
            <section class="bloco" aria-labelledby="ofertas-planos">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                    <h2 id="ofertas-planos">Planos</h2>
                    <a class="odBotao" href="{{ route('app.admin.ofertas', ['gaveta' => 'comparativo']) }}">Comparar Planos</a>
                </div>
                @foreach ($planos as $linha)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $linha['plano']->nome }}</span>
                            <span class="rt">{{ $linha['detalhe'] }}</span>
                        </div>
                        <span class="adm-selo">
                            @unless ($linha['plano']->is_active)
                                <span class="chip ci">Inativo</span>
                            @endunless
                        </span>
                        <span class="adm-valor">{{ $linha['preco'] }}</span>
                        <a class="odBotao" href="{{ route('app.admin.ofertas', ['plano' => $linha['plano']->id]) }}" aria-label="Editar o plano {{ $linha['plano']->nome }}">Editar</a>
                    </div>
                @endforeach
                @if ($planosInternos->isNotEmpty())
                    <button type="button" class="ln ln-botao" data-abrir="planos-internos">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'cadeado', 'tamanho' => 20])</span>
                        <span class="tx">
                            <span class="dd">{{ $planosInternos->count() === 1 ? '1 registro fora da oferta' : $planosInternos->count().' registros fora da oferta' }}</span>
                            <span class="rt">Trial, acordos e histórico de assinaturas</span>
                        </span>
                        @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                    </button>
                @endif
            </section>

            <section class="bloco" aria-labelledby="ofertas-kits">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                    <h2 id="ofertas-kits">Kits</h2>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                    <div class="tx">
                        <span class="dd">{{ $totalKits === 1 ? '1 kit' : $totalKits.' kits' }}</span>
                        <span class="rt">Pacotes de consultas prontos na tela de consultar</span>
                    </div>
                    <a class="odBotao" data-abrir="kits" href="{{ route('app.admin.ofertas', ['gaveta' => 'kits']) }}">Abrir</a>
                    <a class="odBotao principal" href="{{ route('app.admin.ofertas', ['kit' => 'novo']) }}">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Criar</a>
                </div>
            </section>

            <section class="bloco" aria-labelledby="ofertas-perguntas">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
                    <h2 id="ofertas-perguntas">Perguntas e Pautas</h2>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
                    <div class="tx">
                        <span class="dd">{{ $totalPerguntas === 1 ? '1 pergunta' : $totalPerguntas.' perguntas' }} e {{ $totalPautas === 1 ? '1 pauta' : $totalPautas.' pautas' }}</span>
                        <span class="rt">Roteiros de pergunta para a Clara e relatórios</span>
                    </div>
                    <a class="odBotao" data-abrir="perguntas" href="{{ route('app.admin.ofertas', ['gaveta' => 'perguntas']) }}">Abrir</a>
                    <a class="odBotao principal" href="{{ route('app.admin.ofertas', ['pergunta' => 'novo']) }}">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Criar</a>
                </div>
            </section>
        </div>

        <aside class="lado">
            <section class="bloco" aria-labelledby="ofertas-parametros">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'carteira', 'tamanho' => 20])</span>
                    <h2 id="ofertas-parametros">Parâmetros</h2>
                </div>
                @foreach ($parametros as $chave => $p)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'carteira', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $valorParametro($p, $p['efetivo']) }}</span>
                            <span class="rt">{{ $p['rotulo'] }}</span>
                        </div>
                        <span class="adm-selo">
                            @if ($p['override'] !== null)
                                <span class="chip at">Customizado</span>
                            @endif
                        </span>
                        <button type="button" class="odBotao" data-abrir="parametro-{{ $chave }}" aria-label="Editar {{ $p['rotulo'] }}">Editar</button>
                    </div>
                @endforeach
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                    <div class="tx">
                        <span class="dd">{{ $trial['dias'] }} {{ $trial['dias'] === 1 ? 'dia' : 'dias' }} do {{ $trial['plano'] }}</span>
                        <span class="rt">Trial aprovado à mão, em Hoje. Prazo e plano vêm da configuração.</span>
                    </div>
                </div>
                @if ($comercial['orfaos'] !== [])
                    <button type="button" class="ln ln-botao" data-abrir="parametros-orfaos">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'alerta', 'tamanho' => 20])</span>
                        <span class="tx">
                            <span class="dd">{{ count($comercial['orfaos']) === 1 ? '1 valor órfão' : count($comercial['orfaos']).' valores órfãos' }}</span>
                            <span class="rt">Gravados no banco para chaves que não existem mais</span>
                        </span>
                        @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                    </button>
                @endif
            </section>

            <section class="bloco" aria-labelledby="ofertas-materiais">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'doc', 'tamanho' => 20])</span>
                    <h2 id="ofertas-materiais">Materiais Comerciais</h2>
                </div>
                @forelse ($comArquivo as $material)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'doc', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $material['rotulo'] }}</span>
                            <span class="rt">{{ ($material['arquivo']['tipo'] ?? 'pdf') === 'video' ? 'MP4' : 'PDF' }}, de {{ $material['arquivo']['modificado_em']->timezone('America/Sao_Paulo')->format('d/m/Y') }}</span>
                        </div>
                        <a class="odBotao" href="{{ route('app.marketing.materiais.baixar', ['arquivo' => $material['arquivo']['caminho']]) }}" aria-label="Baixar {{ $material['rotulo'] }}">Baixar</a>
                    </div>
                @empty
                    <p class="vazio">Nenhum material gerado ainda.</p>
                @endforelse
                <div class="ln">
                    <a class="odBotao" href="{{ route('app.marketing.materiais') }}">Gerar e Ver Versões Anteriores</a>
                </div>
            </section>
        </aside>
    </div>
@endsection

@push('gavetas')
    @if ($planosInternos->isNotEmpty())
        @component('admin.partials.gaveta', ['id' => 'planos-internos', 'titulo' => 'Registros Fora da Oferta', 'icone' => 'cadeado'])
            <p class="adm-nota">Mantidos para trial, acordos e histórico de assinaturas. Não são planos para vender nem editar.</p>
            <section class="bloco">
                @foreach ($planosInternos as $interno)
                    <div class="ln">
                        <div class="tx">
                            <span class="dd">{{ $interno->nome }}</span>
                            <span class="rt">{{ $interno->codigo }}</span>
                        </div>
                        <span class="adm-selo"><span class="chip {{ $interno->is_active ? 'at' : 'ci' }}">{{ $interno->is_active ? 'Ativo no Banco, Revisar' : 'Inativo' }}</span></span>
                    </div>
                @endforeach
            </section>
        @endcomponent
    @endif

    @if ($editorPlano)
        @include('admin.ofertas.plano', ['plano' => $editorPlano])
    @endif

    @include('admin.ofertas.kits')
    @if ($editorKit)
        @include('admin.ofertas.kit', $editorKit)
    @endif

    @if ($listaPerguntas)
        @include('admin.ofertas.perguntas', $listaPerguntas)
    @endif
    @if ($editorPergunta)
        @include('admin.ofertas.pergunta', $editorPergunta)
    @endif
    @if ($editorPauta)
        @include('admin.ofertas.pauta', $editorPauta)
    @endif

    @include('admin.ofertas.parametros')

    @if ($comparativo)
        @include('admin.ofertas.comparativo', $comparativo)
    @endif
@endpush
