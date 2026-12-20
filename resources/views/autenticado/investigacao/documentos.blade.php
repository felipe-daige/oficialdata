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
        <div class="line"><h2>Enviar arquivos</h2><button data-close aria-label="Fechar"></button></div>
        <form method="post" enctype="multipart/form-data" action="{{ route('app.arquivos.store',['estudio'=>1]) }}">
            @csrf
            <label>Até {{ $uploadMaximoPorLote }} arquivos de {{ $uploadMaximoMb }} MB cada
                <input required type="file" name="arquivos[]" multiple accept=".{{ implode(',.',$extensoesArquivos) }}">
            </label>
            <small>{{ strtoupper(implode(', ',$extensoesArquivos)) }}</small>
            <button class="primary">Enviar arquivos</button>
        </form>
    </dialog>
    <form id="bar" class="flex" method="get">
        <input type="hidden" name="estudio" value="1">
        <input type="hidden" name="origem" value="{{ $origemArquivos }}">
        <div class="search">
            <button aria-label="Buscar"><span data-icon="busca"></span></button>
            <input type="search" id="q" name="q" aria-label="Arquivo, nome, CPF ou CNPJ" placeholder="Arquivo, nome, CPF ou CNPJ" value="{{ $buscaArquivos }}">
        </div>
        <div class="flex" id="chips">
            @foreach(['todos'=>'Todos','comprovante'=>'Comprovantes','relatorio'=>'Relatórios','upload'=>'Enviados'] as $key=>$label)
                <button type="button" data-origin="{{ $key }}" aria-pressed="{{ $origemArquivos===$key?'true':'false' }}">{{ $label }} <span>{{ $key==='todos'?$totalAgrupados:$contagens->get($key,0) }}</span></button>
            @endforeach
        </div>
    </form>
    <div id="list" class="panel">
        @forelse($arquivos as $a)
            @php
                [$icon,$color] = match($a['origem']) {
                    'upload'=>['doc','violet'], 'relatorio'=>['list','blue'], default=>['certificate','green']
                };
            @endphp
            <div class="entry">
                <button class="open" data-open="doc-{{ $loop->index }}">
                    <span class="ico" style="--c:var(--{{ $color }})" data-icon="{{ $icon }}"></span>
                    <span><b>{{ $a['nome'] }}</b><small>{{ $a['dono_nome'] ?: $a['dono_documento'] ?: '' }}</small></span>
                </button>
                <div class="context">{{ $a['origem_ref'] ?? $a['origem_label'] }}<small>{{ strtoupper($a['extensao']) }} · {{ $a['tamanho_formatado'] }}</small></div>
                <div class="date">{{ $a['modificado_em']->format('d/m/Y') }}</div>
                @if($a['baixavel'])
                    <a class="down" href="{{ route('app.arquivos.download',$a['id']) }}" aria-label="Baixar {{ $a['nome'] }}"><span data-icon="download"></span></a>
                @else
                    <span></span>
                @endif
                <span class="end" data-icon="arrow"></span>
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
            <div class="empty">Nenhum documento encontrado. <a href="?estudio=1">Ver todos</a></div>
        @endforelse
    </div>
    @if($arquivos->hasPages())
        <div class="pagination">
            @if($arquivos->previousPageUrl())<a href="{{ $arquivos->previousPageUrl() }}">Anterior</a>@endif
            <span>Página {{ $arquivos->currentPage() }} de {{ $arquivos->lastPage() }}</span>
            @if($arquivos->nextPageUrl())<a href="{{ $arquivos->nextPageUrl() }}">Próxima</a>@endif
        </div>
    @endif
    <div class="bottom"><a href="{{ route('app.arquivos.index') }}">Gerenciar armazenamento</a></div>
@endsection
