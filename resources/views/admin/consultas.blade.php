@extends('admin.layout')

@use('App\Models\ConsultaLote')
@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
@use('Illuminate\Support\Arr')

@section('titulo', 'Consultas')
@section('subtitulo', 'Tudo que rodou, da tela e da API')

@if ($trilhaCompleta)
    @push('estilos')
        @vite('resources/css/app.css')
    @endpush
@endif

@section('conteudo')
    <nav class="adm-filtros" aria-label="Recortes das consultas">
        @foreach ($chips as $chip)
            <a class="adm-filtro" href="{{ $chip['href'] }}" @if ($chip['atual']) aria-current="true" @endif>{{ $chip['rotulo'] }}@if ($chip['contagem'] !== null) <b>{{ number_format($chip['contagem'], 0, ',', '.') }}</b>@endif</a>
        @endforeach
        <a class="adm-filtro" href="{{ route('app.admin.consultas', ['gaveta' => 'trilha']) }}">Trilha completa</a>
        <a class="adm-filtro" href="{{ route('app.admin.consultas', ['fila' => 'pendencias-fontes']) }}" data-abrir="fila-pendencias-fontes">Penduradas <b>{{ number_format($quantidades['pendencias-fontes'], 0, ',', '.') }}</b></a>
    </nav>

    <div class="grade">
        <div class="col">
            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                    <h2>{{ $tituloLista }}</h2>
                    <a class="ac" href="{{ request()->fullUrlWithQuery(['exportar' => 'csv']) }}">Baixar planilha</a>
                </div>
                <details class="adm-item" @if ($recorte === 'filtro') open @endif>
                    <summary>Filtrar por conta, fonte, resultado ou período</summary>
                    <form class="adm-form adm-editor" method="GET" action="{{ route('app.admin.consultas') }}">
                        @if ($filtros['user'])
                            <span class="rt">Filtro ativo para {{ $filtros['escopo'] === 'conta' ? 'a conta' : 'a pessoa' }} #{{ $filtros['user'] }}</span>
                            <input type="hidden" name="user" value="{{ $filtros['user'] }}">
                            <input type="hidden" name="escopo" value="{{ $filtros['escopo'] }}">
                        @endif
                        <div class="adm-campos">
                            <label>Conta ou alvo
                                <input name="q" type="search" value="{{ $filtros['q'] }}" placeholder="Nome, documento ou e-mail">
                            </label>
                            <label>Fonte
                                <select name="fonte">
                                    <option value="">Todas</option>
                                    @foreach ($fontes as $chave => $nome)
                                        <option value="{{ $chave }}" @selected($filtros['fonte'] === $chave)>{{ $nome }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Resultado
                                <select name="status">
                                    <option value="">Todos</option>
                                    @foreach (['sucesso' => 'Entregue', 'nao_encontrado' => 'Nada consta', 'parcial' => 'Parcial', 'indeterminado' => 'Indeterminado', 'em_orcamento' => 'Em orçamento', 'em_emissao' => 'Aguardando emissão', 'sem_emissao' => 'Sem emissão', 'cancelado' => 'Cancelado', 'erro_participante' => 'Recusado', 'retry' => 'Falha temporária', 'fatal' => 'Falha permanente'] as $chave => $rotulo)
                                        <option value="{{ $chave }}" @selected($filtros['status'] === $chave)>{{ $rotulo }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Canal
                                <select name="origem">
                                    <option value="">Todos</option>
                                    <option value="api" @selected($filtros['origem'] === 'api')>API</option>
                                </select>
                            </label>
                            <label>Código da fonte <input name="codigo" type="number" min="0" value="{{ $filtros['codigo'] }}"></label>
                            <label>De <input type="date" name="de" value="{{ $filtros['de'] }}"></label>
                            <label>Até <input type="date" name="ate" value="{{ $filtros['ate'] }}"></label>
                            <button class="bp" type="submit">Filtrar</button>
                            <a class="ac" href="{{ route('app.admin.consultas') }}">Limpar</a>
                        </div>
                    </form>
                </details>
                @foreach ($emAndamento as $andamento)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'relogio', 'tamanho' => 20])</span>
                        <div class="tx"><span class="dd">{{ $andamento->produto ?? 'Consulta #'.$andamento->id }}</span><span class="rt">{{ $andamento->user_nome }}</span></div>
                        <span class="chip at">Em andamento</span>
                        <a class="ac" href="{{ route('app.admin.consultas.trilha', ['lote' => $andamento->id]) }}" aria-label="Abrir o pedido #{{ $andamento->id }}">Abrir</a>
                    </div>
                @endforeach
                @forelse ($lotes as $lote)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $lote->produto ?? 'Consulta #'.$lote->id }}</span>
                            <span class="rt">{{ implode(', ', array_filter([
                                HoraBr::de($lote->criado_em),
                                $lote->user_nome,
                                $lote->origem === ConsultaLote::ORIGEM_API ? 'pela API' : $lote->tela,
                                $lote->alvo_documento ? Documento::formatar($lote->alvo_documento) : ($lote->alvos > 1 ? $lote->alvos.' alvos' : null),
                            ])) }}</span>
                        </div>
                        <span class="chip {{ $lote->tom }}">{{ $lote->situacao }}</span>
                        <span class="adm-valor">{{ $lote->cobrado > 0 ? Dinheiro::brl($lote->cobrado) : 'Sem cobrança' }}</span>
                        <a class="ac" href="{{ route('app.admin.consultas.trilha', ['lote' => $lote->id]) }}" aria-label="Detalhes do pedido #{{ $lote->id }}">Detalhes</a>
                    </div>
                @empty
                    @if ($emAndamento->isEmpty())
                        <p class="vazio">Nenhuma consulta neste recorte.</p>
                    @endif
                @endforelse
                @include('admin.partials.paginacao', ['lista' => $lotes])
                <div class="ln">
                    <a class="ac" href="{{ route('app.admin.consultas.trilha', array_filter($filtros)) }}">Trilha detalhada e monitoramentos</a>
                </div>
            </section>
        </div>

        <aside class="lado">
            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'alerta', 'tamanho' => 20])</span>
                    <h2>Penduradas</h2>
                    <span class="chip {{ $quantidades['pendencias-fontes'] ? 'at' : 'ci' }}">{{ $quantidades['pendencias-fontes'] }}</span>
                </div>
                @forelse ($penduradas->take(3) as $pendencia)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'relogio', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ \App\Support\NomeFonte::de($pendencia->fonte) }}</span>
                            <span class="rt">{{ implode(', ', array_filter([$pendencia->user?->name ?? 'Sem titular', Dinheiro::brl((float) $pendencia->valor_retido).' retidos'])) }}</span>
                        </div>
                        <form method="POST" action="{{ route('app.admin.pendencias-fontes.retestar', $pendencia) }}">
                            @csrf
                            <button type="submit" class="ac">Retentar</button>
                        </form>
                    </div>
                @empty
                    <p class="vazio">Nenhuma consulta pendurada.</p>
                @endforelse
                @if ($quantidades['pendencias-fontes'] > 0)
                    <div class="ln">
                        <a class="ac" href="{{ route('app.admin.consultas', ['fila' => 'pendencias-fontes']) }}" data-abrir="fila-pendencias-fontes">Ver todas e estornar</a>
                    </div>
                @endif
            </section>

            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'doc', 'tamanho' => 20])</span>
                    <h2>Certidões por e-mail</h2>
                    @if ($quantidades['certidoes-quarentena'])
                        <span class="chip at">{{ $quantidades['certidoes-quarentena'] }}</span>
                    @endif
                </div>
                @if ($quantidades['certidoes-quarentena'] > 0)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'doc', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $quantidades['certidoes-quarentena'] === 1 ? '1 certidão' : $quantidades['certidoes-quarentena'].' certidões' }}</span>
                            <span class="rt">Chegou no e-mail da casa, falta ligar ao pedido</span>
                        </div>
                        <a class="ac" href="{{ route('app.admin.consultas', ['fila' => 'certidoes-quarentena']) }}" data-abrir="fila-certidoes-quarentena">Ligar</a>
                    </div>
                @else
                    <p class="vazio">Nenhuma certidão esperando o pedido.</p>
                @endif
            </section>
        </aside>
    </div>
@endsection

@push('gavetas')
    @if ($trilhaCompleta)
        {{ view('admin.consultas-trilha.index', $trilhaCompleta) }}
    @endif
    @include('admin.partials.fila-consultas', ['tipoFila' => 'pendencias-fontes'])
    @include('admin.partials.fila-consultas', ['tipoFila' => 'certidoes-quarentena'])
@endpush
