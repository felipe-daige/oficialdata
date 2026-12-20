@extends('autenticado.investigacao._painel-estudio', ['titulo'=>'Documentos','descricao'=>'Comprovantes, relatórios e arquivos enviados.'])

@section('acao')
    <button class="primary" id="add" data-open="enviar"><span data-icon="upload"></span>Enviar<span class="pc">arquivos</span></button>
@endsection
@section('resumo')
    <div class="line"><span>Armazenamento</span><a href="{{ route('app.arquivos.index') }}" aria-label="Gerenciar armazenamento">Gerenciar</a></div>
    <div><b>{{ $resumoArquivos['usado_formatado'] }}</b> usados @if($resumoArquivos['quota_bytes'] !== null) de {{ $resumoArquivos['quota_formatada'] }} @else · Ilimitado @endif</div>
    @if($resumoArquivos['quota_bytes'] !== null)
        <div class="track"><i style="width:{{ min(100,(float) $resumoArquivos['percentual']) }}%"></i></div>
    @endif
@endsection
@section('painel')
    <dialog id="enviar" aria-label="Enviar arquivos">
        <div class="line"><h2>Enviar arquivos</h2><button data-close aria-label="Fechar"></button></div>
        <form method="post" enctype="multipart/form-data" action="{{ route('app.arquivos.store',['estudio'=>1]) }}">
            @csrf
            <label>Até {{ $uploadMaximoPorLote }} arquivos de {{ $uploadMaximoMb }} MB cada
                <input required type="file" name="arquivos[]" multiple accept=".{{ implode(',.',$extensoesArquivos) }}">
            </label>
            <small>{{ strtoupper(implode(', ',$extensoesArquivos)) }}</small>
            <button class="primary" type="submit">Enviar arquivos</button>
        </form>
    </dialog>
    @php $filtrado = $buscaArquivos !== '' || $origemArquivos !== 'todos'; @endphp
    <form id="bar" class="flex" method="get">
        <input type="hidden" name="estudio" value="1">
        <input type="hidden" name="origem" value="{{ $origemArquivos }}">
        <div class="search">
            <input type="search" id="q" name="q" aria-label="Arquivo, nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ" value="{{ $buscaArquivos }}">
            <button type="submit" aria-label="Buscar"><span data-icon="busca"></span><span class="pc">Buscar</span></button>
        </div>
        <div class="flex" id="chips" role="group" aria-label="Filtrar por origem">
            @foreach(['todos'=>'Todos','comprovante'=>'Comprovantes','relatorio'=>'Relatórios','upload'=>'Enviados'] as $key=>$label)
                <button type="button" data-origin="{{ $key }}" aria-pressed="{{ $origemArquivos===$key?'true':'false' }}">{{ $label }} <span>{{ $key==='todos'?$totalAgrupados:$contagens->get($key,0) }}</span></button>
            @endforeach
        </div>
    </form>
    @if($filtrado)
        <div class="line results">
            <span>{{ $arquivos->total() }} {{ $arquivos->total() === 1 ? 'resultado' : 'resultados' }}@if($buscaArquivos !== '') para “{{ $buscaArquivos }}”@endif</span>
            <a href="?estudio=1">Limpar filtros</a>
        </div>
    @endif
    <div id="list" class="panel">
        @if($arquivos->isNotEmpty())
            <div class="columns" aria-hidden="true">
                <span>Documento</span><span>Origem</span><span>Modificado em</span><span>Ações</span>
            </div>
        @endif
        @forelse($arquivos as $a)
            @php
                $anexos = count($a['relatorio']['filhos'] ?? []);
                $titular = $a['dono_nome'] ?: $a['dono_documento'];
                [$icon,$color] = match($a['origem']) {
                    'upload'=>['doc','violet'], 'relatorio'=>['list','blue'], default=>['certificate','green']
                };
            @endphp
            <div class="entry">
                <button class="open" data-open="doc-{{ $loop->index }}">
                    <span class="ico" style="--c:var(--{{ $color }})" data-icon="{{ $icon }}"></span>
                    <span>
                        <b>{{ $a['nome'] }}</b>
                        @if($titular)<small>{{ $titular }}</small>@endif
                    </span>
                </button>
                <div class="context">
                    {{ $a['origem_ref'] ?? $a['origem_label'] }}
                    <small>
                        @if($a['baixavel']){{ strtoupper($a['extensao']) }} · @endif{{ $a['tamanho_formatado'] }}
                        @if($anexos) · {{ $anexos }} {{ $anexos === 1 ? 'anexo' : 'anexos' }} @endif
                    </small>
                </div>
                <time class="date" datetime="{{ $a['modificado_em']->toDateString() }}">{{ $a['modificado_em']->format('d/m/Y') }}</time>
                @if($a['baixavel'])
                    <a class="down" href="{{ route('app.arquivos.download',$a['id']) }}" aria-label="Baixar {{ $a['nome'] }}"><span data-icon="download"></span><span class="pc">Baixar</span></a>
                @endif

            </div>
            <dialog id="doc-{{ $loop->index }}" aria-label="{{ $a['nome'] }}">
                <div class="line"><h2>{{ $a['nome'] }}</h2><button data-close aria-label="Fechar"></button></div>
                <p>{{ $a['dono_nome'] }} {{ $a['dono_documento'] }}</p>
                @if($a['previewavel'])
                    <iframe title="Visualizar arquivo" data-src="{{ route('app.arquivos.preview',$a['id']) }}"></iframe>
                @endif
                @foreach([$a,...($a['relatorio']['filhos'] ?? [])] as $item)
                    <section>
                        @unless($loop->first)<h3>{{ $item['nome'] }}</h3>@endunless
                        <div class="line pair"><span>{{ $item['origem_ref'] ?? $item['origem_label'] }}</span><b>{{ $item['tamanho_formatado'] }}</b></div>
                        @if($item['historico_url'] ?? null)<a class="link" href="{{ $item['historico_url'] }}">Ver origem</a>@endif
                        @if($item['previewavel'])<a class="link" href="{{ route('app.arquivos.preview',$item['id']) }}" target="_blank" rel="noopener">Abrir em outra aba</a>@endif
                        @if($item['baixavel'])<a class="primary" href="{{ route('app.arquivos.download',$item['id']) }}">Baixar arquivo</a>@endif
                        @if($item['pode_excluir'])
                            <details>
                                <summary>Excluir arquivo</summary>
                                <p>Exclusão permanente de {{ $item['nome'] }}.</p>
                                @if(!empty($item['entrega']))
                                    <p>Esta é a única cópia do documento comprado. O cartório cobra novamente pela reemissão e não há estorno.</p>
                                @elseif($item['origem']==='comprovante')
                                    <p>Para gerar outro comprovante, será necessário pagar por uma nova consulta.</p>
                                @else
                                    <p>A OficialData não guarda outra cópia.</p>
                                @endif
                                <form method="post" action="{{ route('app.arquivos.destroy',['arquivo'=>$item['id'],'estudio'=>1]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="warn">Excluir definitivamente</button>
                                </form>
                            </details>
                        @endif
                    </section>
                @endforeach
            </dialog>
        @empty
            <div class="empty">
                <span data-icon="folder"></span>
                @if($filtrado)
                    <h2>Nenhum documento encontrado</h2>
                    <p>Tente outro nome, CPF ou CNPJ ou mude a origem.</p>
                @elseif($totalAgrupados)
                    <a href="?estudio=1">Voltar à primeira página</a>
                @else
                    <h2>Você ainda não tem documentos</h2>
                    <p>Os comprovantes e relatórios das suas consultas aparecerão aqui.</p>
                    <button class="primary" data-open="enviar">Enviar arquivos</button>
                @endif
            </div>
        @endforelse
    </div>
    @if($arquivos->hasPages())
        <div class="pagination">
            @if($arquivos->previousPageUrl())<a href="{{ $arquivos->previousPageUrl() }}">Anterior</a>@endif
            <span>Página {{ $arquivos->currentPage() }} de {{ $arquivos->lastPage() }}</span>
            @if($arquivos->nextPageUrl())<a href="{{ $arquivos->nextPageUrl() }}">Próxima</a>@endif
        </div>
    @endif
@endsection
