{{--
    Clientes (docs/produtos/admin/README.md): busca própria (o cabeçalho esconde a dele no celular),
    chips de recorte com a contagem de cada um, uma linha por conta com o link para a ficha do dono,
    pessoas sem conta quando a busca acha alguma, e na lateral o funil e a origem dos últimos 7 dias.
    Paginação de página inteira (25 por página), mantendo busca e recorte.
--}}
@extends('admin.layout')

@section('titulo', 'Clientes')
@section('subtitulo', number_format($total, 0, ',', '.').' '.($total === 1 ? 'conta' : 'contas'))

@if ($analista)
    @push('estilos')
        @vite('resources/css/app.css')
    @endpush
@endif

@section('conteudo')
    <form class="adm-busca-tela" role="search" method="get" action="{{ route('app.admin.clientes') }}">
        @include('admin.partials.icone', ['nome' => 'lupa', 'tamanho' => 18])
        <input type="search" name="q" value="{{ $busca }}" placeholder="Buscar conta, CPF, CNPJ ou e-mail" aria-label="Buscar conta, CPF, CNPJ ou e-mail" autocomplete="off" enterkeyhint="search">
    </form>

    <nav class="adm-filtros odPilulas" id="clientes-filtros" aria-label="Recortes de contas">
        @foreach ($filtros as $filtro)
            <a class="odPilula" href="{{ $filtro['href'] }}" @if ($filtro['atual']) aria-current="true" @endif>{{ $filtro['rotulo'] }} <b>{{ number_format($filtro['contagem'], 0, ',', '.') }}</b></a>
        @endforeach
    </nav>

    <div class="grade">
        <div class="col">
            <section class="bloco" aria-labelledby="clientes-contas">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'equipe', 'tamanho' => 20])</span>
                    <h2 id="clientes-contas">Contas</h2>
                    <a class="odBotao principal" href="{{ route('app.admin.clientes', ['gaveta' => 'criar-conta']) }}">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Criar Conta</a>
                    <a class="odBotao" href="{{ route('app.admin.clientes', ['gaveta' => 'analista']) }}">Analista de Uso</a>
                </div>
                @if ($busca !== '')
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'lupa', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="rt">Busca</span>
                            <span class="dd">{{ $busca }}</span>
                        </div>
                        <a class="odBotao" href="{{ route('app.admin.clientes', $segmento === 'todas' ? [] : ['segmento' => $segmento]) }}">Limpar Busca</a>
                    </div>
                @endif
                @forelse ($linhas as $conta)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'predio', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $conta['nome'] }}</span>
                            <span class="rt">{{ $conta['plano'] }}, {{ $conta['saldo'] === null ? 'conta interna' : 'saldo '.\App\Support\Dinheiro::brl($conta['saldo']) }}, {{ $conta['atividade'] }}</span>
                        </div>
                        <span class="adm-selo">
                            @if ($conta['chip_plano'])
                                <span class="chip az">{{ $conta['plano'] }}</span>
                            @endif
                            @if ($conta['trial'])
                                <span class="chip at">Trial</span>
                            @endif
                            @if ($conta['api'])
                                <span class="chip ok">API</span>
                            @endif
                            @if ($conta['bloqueada'])
                                <span class="chip rs">Bloqueada</span>
                            @endif
                        </span>
                        <a class="odBotao" href="{{ $conta['ficha'] }}">Abrir Ficha</a>
                    </div>
                @empty
                    <p class="vazio">{{ $busca !== '' ? 'Nenhuma conta encontrada para esta busca.' : 'Nenhuma conta neste recorte.' }}</p>
                @endforelse
                @if ($pagina->lastPage() > 1)
                    <nav class="ln adm-paginas" aria-label="Páginas">
                        @if ($pagina->onFirstPage())
                            <span class="odBotao" aria-disabled="true">Anterior</span>
                        @else
                            <a class="odBotao" href="{{ $pagina->previousPageUrl() }}" rel="prev">Anterior</a>
                        @endif
                        <span class="rt">Página {{ $pagina->currentPage() }} de {{ $pagina->lastPage() }}</span>
                        @if ($pagina->hasMorePages())
                            <a class="odBotao" href="{{ $pagina->nextPageUrl() }}" rel="next">Próxima</a>
                        @else
                            <span class="odBotao" aria-disabled="true">Próxima</span>
                        @endif
                    </nav>
                @endif
            </section>

            @if ($semConta->isNotEmpty())
                <section class="bloco" aria-labelledby="clientes-sem-conta">
                    <div class="bt">
                        <span class="ib">@include('admin.partials.icone', ['nome' => 'equipe', 'tamanho' => 20])</span>
                        <h2 id="clientes-sem-conta">Pessoas sem Conta</h2>
                    </div>
                    @foreach ($semConta as $pessoa)
                        <div class="ln">
                            <span class="ic">@include('admin.partials.icone', ['nome' => 'equipe', 'tamanho' => 20])</span>
                            <div class="tx">
                                <span class="dd">{{ $pessoa['nome'] !== '' ? $pessoa['nome'] : $pessoa['email'] }}</span>
                                <span class="rt">{{ $pessoa['email'] }}, cadastro em {{ $pessoa['cadastro'] }}, ainda sem conta</span>
                            </div>
                            <a class="odBotao" href="{{ $pessoa['ficha'] }}">Abrir Ficha</a>
                        </div>
                    @endforeach
                </section>
            @endif
        </div>

        <div class="lado">
            <section class="bloco" id="clientes-funil" aria-labelledby="clientes-funil-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                    <h2 id="clientes-funil-titulo">Últimos 7 Dias</h2>
                </div>
                @foreach ($funil as [$rotulo, $quantidade])
                    <div class="ln">
                        <div class="tx"><span class="rt">{{ $rotulo }}</span></div>
                        <span class="big adm-big-m">{{ number_format($quantidade, 0, ',', '.') }}</span>
                    </div>
                @endforeach
            </section>

            <section class="bloco" id="clientes-origem" aria-labelledby="clientes-origem-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'relogio', 'tamanho' => 20])</span>
                    <h2 id="clientes-origem-titulo">De Onde Vieram</h2>
                </div>
                @forelse ($origens as $origem)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $origem['rotulo'] }}</span>
                            <span class="rt">{{ number_format($origem['total'], 0, ',', '.') }} {{ $origem['total'] === 1 ? 'conta' : 'contas' }}</span>
                        </div>
                    </div>
                @empty
                    <p class="vazio">Ninguém se cadastrou nos últimos 7 dias.</p>
                @endforelse
            </section>
        </div>
    </div>
@endsection

@push('gavetas')
    @if ($analista)
        @include('admin.cliente.analista', $analista)
    @endif
    @if ($formCadastro)
        @include('admin.cliente.cadastro', $formCadastro + ['gavetaCadastro' => 'criar-conta'])
    @endif
@endpush
