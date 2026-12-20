@extends('autenticado.investigacao._painel-estudio', ['titulo'=>'Documentos','descricao'=>'Encontre comprovantes, relatórios e arquivos das suas investigações.'])

@section('acao')
    <button class="primary" id="add" data-open="enviar"><span data-icon="upload"></span>Enviar<span class="pc">arquivos</span></button>
@endsection
@section('resumo')
    <div><b>{{ $resumoArquivos['usado_formatado'] }}</b> de {{ $resumoArquivos['quota_formatada'] }}</div>
    @if($resumoArquivos['quota_bytes'] !== null)
        <div class="track"><i style="width:{{ min(100,(float) $resumoArquivos['percentual']) }}%"></i></div>
    @endif
@endsection
@section('painel')
    <dialog id="enviar" aria-label="Enviar arquivos">
        <div class="line drawer-head">
            <span class="ico" data-icon="upload"></span>
            <h2>Enviar arquivos</h2>
            <button data-close aria-label="Fechar"></button>
        </div>
        <form method="post" enctype="multipart/form-data" action="{{ route('app.arquivos.store',['estudio'=>1]) }}">
            @csrf
            <label class="file-picker">
                <span data-icon="upload"></span>
                <b>Selecionar arquivos</b>
                <small>ou arraste e solte aqui</small>
                <input required type="file" name="arquivos[]" multiple accept=".{{ implode(',.',$extensoesArquivos) }}"
                    data-limit="{{ $uploadMaximoPorLote }}" data-mb="{{ $uploadMaximoMb }}" aria-describedby="limits">
            </label>
            <small id="limits">Até {{ $uploadMaximoPorLote }} arquivos de {{ $uploadMaximoMb }} MB cada.<br>{{ strtoupper(implode(', ',$extensoesArquivos)) }}</small>
            <ul id="selection"></ul>
            <p role="alert"></p>
            <button class="primary" disabled><span data-icon="upload"></span><span aria-live="polite">Enviar arquivos</span></button>
        </form>
    </dialog>
    <form id="bar" method="get" role="search">
        <input type="hidden" name="estudio" value="1">
        <input type="hidden" name="origem" value="{{ $origemArquivos }}">
        <div class="search">
            <span data-icon="busca"></span>
            <input type="search" id="q" name="q" aria-label="Arquivo, nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ" value="{{ $buscaArquivos }}">
        </div>
        <button class="secondary">Buscar</button>
        <div class="flex" id="chips" role="group" aria-label="Origem do documento">
            @foreach(['todos'=>['Todos','folder'],'comprovante'=>['Comprovantes','certificate'],'relatorio'=>['Relatórios','list'],'upload'=>['Enviados','upload']] as $key=>[$label,$symbol])
                <button type="button" data-origin="{{ $key }}" aria-pressed="{{ $origemArquivos===$key?'true':'false' }}"><span data-icon="{{ $symbol }}"></span>{{ $label }} <span>{{ $key==='todos'?$totalAgrupados:$contagens->get($key,0) }}</span></button>
            @endforeach
            @if($buscaArquivos !== '' || $origemArquivos !== 'todos')
                <a class="reset" href="?estudio=1"><span data-icon="cross"></span>Limpar filtros</a>
            @endif
        </div>
    </form>
    <div id="list" class="panel">
        @if($arquivos->isNotEmpty())
            <div class="doc-columns" aria-hidden="true"><span>Documento</span><span>Origem e formato</span><span>Modificado em</span></div>
        @endif
        @forelse($arquivos as $a)
            @php
                [$icon,$color] = match($a['origem']) {
                    'upload'=>['doc','violet'], 'relatorio'=>['list','blue'], default=>['certificate','green']
                };
            @endphp
            <div class="entry">
                <button class="open" aria-haspopup="dialog" data-open="doc-{{ $loop->index }}">
                    <span class="ico" style="--c:var(--{{ $color }})" data-icon="{{ $icon }}"></span>
                    <span><b>{{ $a['nome'] }}</b>@if($a['dono_nome'] || $a['dono_documento'])<small>{{ $a['dono_nome'] ?: $a['dono_documento'] }}</small>@endif
                        @if(!empty($a['relatorio']['filhos']))<small class="attachments"><span data-icon="folder"></span>Anexos ({{ count($a['relatorio']['filhos']) }})</small>@endif</span>
                </button>
                <div class="context">{{ $a['origem_ref'] ?? $a['origem_label'] }}<small>{{ strtoupper($a['extensao']) }} · {{ $a['tamanho_formatado'] }}</small></div>
                <div class="date"><span data-icon="calendar"></span>{{ $a['modificado_em']->format('d/m/Y') }}</div>
                @if($a['baixavel'])
                    <a class="down" title="Baixar arquivo" href="{{ route('app.arquivos.download',$a['id']) }}" aria-label="Baixar {{ $a['nome'] }}"><span data-icon="download"></span></a>
                @endif
                <span class="end" data-icon="arrow"></span>
            </div>
            <dialog id="doc-{{ $loop->index }}" aria-label="{{ $a['nome'] }}">
                <div class="line drawer-head">
                    <span class="ico" style="--c:var(--{{ $color }})" data-icon="{{ $icon }}"></span>
                    <h2>{{ $a['nome'] }}</h2>
                    <button data-close aria-label="Fechar"></button>
                </div>
                @foreach([$a,...($a['relatorio']['filhos'] ?? [])] as $item)
                    @if($loop->index === 1)
                        <h3 id="attachments-{{ $loop->parent->index }}" tabindex="-1">Anexos ({{ $loop->count - 1 }})</h3>
                    @endif
                    <section>
                        @if($loop->first)
                            <div class="line muted"><span data-icon="calendar"></span>Modificado em {{ $a['modificado_em']->format('d/m/Y') }}</div>
                            @if($a['dono_nome'] || $a['dono_documento'])
                                <div class="line"><span data-icon="pessoa"></span>{{ $a['dono_nome'] }} {{ $a['dono_documento'] }}</div>
                            @endif
                        @else
                            <h3 class="line"><span data-icon="doc"></span>{{ $item['nome'] }}</h3>
                        @endif
                        <div class="line muted"><span data-icon="folder"></span>{{ $item['origem_ref'] ?? $item['origem_label'] }} · {{ strtoupper($item['extensao'] ?? '') }} · {{ $item['tamanho_formatado'] }}</div>
                        <div class="doc-actions">
                            @if($item['baixavel'])<a class="primary" href="{{ route('app.arquivos.download',$item['id']) }}"><span data-icon="download"></span>Baixar</a>@endif
                            @if($item['previewavel'])<a class="secondary" href="{{ route('app.arquivos.preview',$item['id']) }}" target="_blank" rel="noopener"><span data-icon="expandir"></span>Abrir em outra aba</a>@endif
                            @if($item['historico_url'] ?? null)<a class="link" href="{{ $item['historico_url'] }}"><span data-icon="link"></span>Ver origem</a>@endif
                            @if($loop->first && $loop->count > 1)
                                <a class="link" href="#attachments-{{ $loop->parent->index }}"><span data-icon="folder"></span>Ver anexos ({{ $loop->count - 1 }})</a>
                            @endif
                        </div>
                        @if($loop->first && $a['previewavel'])
                            <iframe title="Prévia de {{ $a['nome'] }}" data-src="{{ route('app.arquivos.preview',$a['id']) }}"></iframe>
                        @endif
                        @if($item['pode_excluir'])
                            <details>
                                <summary><span data-icon="trash"></span>Excluir arquivo<span data-icon="arrow"></span></summary>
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
                @if($totalAgrupados)
                    <h3>Nenhum documento encontrado</h3>
                    <a class="link" href="?estudio=1">Ver todos os documentos</a>
                @else
                    <h3>Você ainda não tem documentos</h3>
                    <button class="secondary" data-open="enviar"><span data-icon="upload"></span>Enviar arquivos</button>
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
    <div class="bottom"><a href="{{ route('app.arquivos.index') }}"><span data-icon="filter"></span>Gerenciar armazenamento</a></div>
@endsection
