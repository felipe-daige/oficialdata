@extends('autenticado.investigacao._painel-estudio', ['titulo'=>'Documentos','descricao'=>'Comprovantes, relatórios e arquivos enviados.'])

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
        <div class="file-tools">
            <div class="search">
                <input type="search" id="q" name="q" aria-label="Consulta, arquivo, nome, CPF ou CNPJ" placeholder="Buscar documentos" value="{{ $buscaArquivos }}">
                <button type="submit" aria-label="Buscar"><span data-icon="busca"></span><span class="pc">Buscar</span></button>
            </div>
            <button type="button" class="primary" id="add" data-open="enviar" aria-label="Enviar arquivos"><span data-icon="upload"></span><span class="pc">Enviar arquivos</span></button>
        </div>
        <div class="flex" id="chips" role="group" aria-label="Filtrar por origem">
            @foreach(['todos'=>'Todos','comprovante'=>'Comprovantes','relatorio'=>'Relatórios','upload'=>'Enviados'] as $key=>$label)
                <button type="button" data-origin="{{ $key }}" aria-pressed="{{ $origemArquivos===$key?'true':'false' }}">
                    <span data-icon="{{ ['todos'=>'folder','comprovante'=>'certificate','relatorio'=>'list','upload'=>'upload'][$key] }}"></span>
                    {{ $label }} <strong>{{ $key==='todos'?$totalAgrupados:$contagens->get($key,0) }}</strong></button>
            @endforeach
        </div>
    </form>
    <div class="line results">
        @if($filtrado)
            <span>{{ $arquivos->total() }} {{ $arquivos->total() === 1 ? 'resultado' : 'resultados' }}@if($buscaArquivos !== '') para “{{ $buscaArquivos }}”@endif</span>
            <a href="?estudio=1">Limpar filtros</a>
        @elseif($arquivos->total())
            <span>{{ $arquivos->firstItem() }}–{{ $arquivos->lastItem() }} de {{ $arquivos->total() }} itens</span>
            <span>Mais recentes primeiro</span>
        @endif
    </div>
    <div id="list" class="panel">
        @if($arquivos->isNotEmpty())
            <div class="columns" aria-hidden="true">
                <span>Documento</span><span>Detalhes</span><span>Modificação</span><span>Ações</span>
            </div>
        @endif
        @forelse($arquivos as $a)
            @php
                $consulta = isset($a['comprovantes']);
                $itens = $a['comprovantes'] ?? [$a, ...($a['relatorio']['filhos'] ?? [])];
                $unico = count($itens) === 1;
                $principal = $itens[0];
                $mesmoServico = $consulta && !$unico && count($a['servicos']) === 1;
                $logoLista = ($mesmoServico || $unico) && $principal['origem'] === 'comprovante'
                    ? ($marcas[$principal['fonte'] ?? ''] ?? null) : null;
                $referencia = $a['origem_ref'] ?? $a['origem_label'];
                $tipo = $a['origem'] === 'relatorio' ? 'Relatório' : 'Arquivo';
                $quantidade = $consulta
                    ? count($itens).' '.($unico ? 'comprovante' : 'comprovantes')
                    : ($unico ? ($a['baixavel'] ? $a['extensao'] : 'Sem PDF') : (count($itens)-1).' '.(count($itens) === 2 ? 'anexo' : 'anexos'));
                $subtitulo = $consulta
                    ? $principal['nome']
                    : ($a['dono_nome'] ?: $a['dono_documento']);
                [$icon,$color] = match($a['origem']) {
                    'upload'=>['doc','violet'], 'relatorio'=>['list','blue'], default=>['certificate','green']
                };
                $dialogId = 'doc-'.$loop->index;
            @endphp
            <div class="entry" style="--c:var(--{{ $color }})">
                <button class="open" data-open="{{ $dialogId }}" aria-haspopup="dialog">
                    @if(!empty($logoLista['logo']))
                        <img class="file-brand" src="{{ $logoLista['logo'] }}" alt="" style="background-color:{{ $logoLista['fundo'] ?: '#fff' }}">
                    @else
                        <span class="ico" data-icon="{{ $icon }}"></span>
                    @endif
                    <span class="file-name">
                        <b>{{ $a['nome'] }}</b>
                        @if($consulta && !$unico)
                            <small class="service-list">{{ implode(' · ', $a['servicos']) }}</small>
                        @elseif(!empty($principal['tipo_comprovante']))
                            <small>{{ $principal['tipo_comprovante'] }}</small>
                        @elseif($subtitulo && $subtitulo !== $a['nome'])
                            <small>{{ $subtitulo }}</small>
                        @endif
                    </span>
                </button>
                <div class="context">
                    <strong>{{ $consulta && !$unico ? $quantidade : $referencia }}</strong>
                    <small>@if(!$consulta || $unico){{ $consulta ? $principal['extensao'] : $quantidade }} · @endif{{ $a['tamanho_formatado'] }}</small>
                </div>
                <time class="date" datetime="{{ $a['modificado_em']->toDateString() }}">{{ $a['modificado_em']->format('d/m/Y') }}</time>
                @if($principal['baixavel'] && (!$consulta || $unico))
                    <a class="down" href="{{ route('app.arquivos.download',$principal['id']) }}" aria-label="Baixar {{ $principal['nome'] }}"><span data-icon="download"></span><span class="pc">Baixar</span></a>
                @else
                    <button class="down" data-open="{{ $dialogId }}" aria-label="Ver arquivos de {{ $referencia }}"><span data-icon="folder"></span><span class="pc">Abrir</span></button>
                @endif
            </div>
            <dialog class="documents" id="{{ $dialogId }}" aria-labelledby="{{ $dialogId }}-title" style="--c:var(--{{ $color }})">
                <div class="line">
                    <span class="ico" data-icon="{{ $icon }}"></span>
                    <div class="grow">
                        <h2 id="{{ $dialogId }}-title">{{ $consulta ? $referencia : $tipo }}</h2>
                        <small>{{ $quantidade }} · {{ $a['modificado_em']->format('d/m/Y') }}</small>
                    </div>
                    <button data-close aria-label="Fechar"></button>
                </div>
                @if($mesmoServico)
                    <h3 class="service-title">{{ $a['servicos'][0] }}</h3>
                @endif
                @foreach($itens as $item)
                    @php
                        $marca = $item['origem'] === 'comprovante' ? ($marcas[$item['fonte'] ?? ''] ?? null) : null;
                        $categoria = $item['tipo_comprovante'] ?? null;
                        $rotulo = $mesmoServico ? ($categoria ?? 'Comprovante') : ($item['servico'] ?? $item['nome']);
                        $documento = \App\Support\Documento::formatar($item['dono_documento']);
                        $origem = $marca['nome'] ?? $item['origem_label'];
                    @endphp
                    <details class="file-card" @if($unico || (!$consulta && $loop->first)) open @endif>
                        <summary>
                            @if(!empty($marca['logo']))
                                <img class="file-brand" src="{{ $marca['logo'] }}" alt="" loading="lazy" style="background-color:{{ $marca['fundo'] ?: '#fff' }}">
                            @elseif(!empty($marca['sigla']))
                                <span class="file-brand" aria-hidden="true">{{ $marca['sigla'] }}</span>
                            @else
                                <span class="file-brand" aria-hidden="true" data-icon="{{ $item['origem'] === 'comprovante' ? 'certificate' : 'doc' }}"></span>
                            @endif
                            <span class="file-heading">
                                <strong>{{ $rotulo }}</strong>
                                <small>{{ $origem }}</small>
                                @if($mesmoServico)
                                    @if($item['dono_nome'] || $documento)
                                        <small>{{ $item['dono_nome'] ?: $documento }}</small>
                                    @elseif(!$categoria)
                                        <small>{{ $item['nome'] }}</small>
                                    @endif
                                    <small>{{ $item['extensao'] }} · {{ $item['tamanho_formatado'] }} · {{ $item['modificado_em']->format('d/m/Y') }}</small>
                                @elseif($categoria)
                                    <small>{{ $categoria }}</small>
                                @elseif($item['nome'] !== $rotulo)
                                    <small>{{ $item['nome'] }}</small>
                                @endif
                            </span>
                            <span data-icon="arrow"></span>
                        </summary>
                        <div class="file-body">
                            <dl class="file-info">
                                @if($item['dono_nome'])
                                    <div class="file-owner"><dt>Titular</dt><dd>{{ $item['dono_nome'] }}</dd></div>
                                @endif
                                @if($documento)
                                    <div class="file-owner"><dt>{{ \App\Support\Documento::ehCpf($documento) ? 'CPF' : (\App\Support\Documento::ehCnpj($documento) ? 'CNPJ' : 'Documento') }}</dt><dd>{{ $documento }}</dd></div>
                                @endif
                                @if($item['baixavel'])
                                    <div><dt>Formato</dt><dd>{{ $item['extensao'] }}</dd></div>
                                @endif
                                <div><dt>Tamanho</dt><dd>{{ $item['tamanho_formatado'] }}</dd></div>
                                <div><dt>Modificado em</dt><dd>{{ $item['modificado_em']->format('d/m/Y') }}</dd></div>
                            </dl>
                            <div class="file-actions">
                                @if($item['baixavel'])
                                    <a class="primary" href="{{ route('app.arquivos.download',$item['id']) }}"><span data-icon="download"></span>Baixar arquivo</a>
                                @endif
                                @if($item['historico_url'] ?? null)
                                    <a class="secondary" href="{{ $item['historico_url'] }}">{{ $consulta ? 'Ver consulta' : ($item['origem_ref'] ?? 'Ver origem') }}<span data-icon="arrow"></span></a>
                                @endif
                            </div>
                            @if($item['previewavel'])
                                <div class="line preview-title">
                                    <h3>Prévia</h3>
                                    <a class="link" href="{{ route('app.arquivos.preview',$item['id']) }}" target="_blank" rel="noopener">Abrir em outra aba</a>
                                </div>
                                <div class="file-preview">
                                    @if($item['extensao'] === 'PDF')
                                        <div class="pdf-loading" role="status">Carregando PDF…</div>
                                    @endif
                                    <template>
                                        <iframe title="Visualizar {{ $item['nome'] }}" src="{{ route('app.arquivos.preview',$item['id']) }}"></iframe>
                                    </template>
                                </div>
                            @endif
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
                        </div>
                    </details>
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
                @endif
            </div>
        @endforelse
    </div>
    @if($arquivos->hasPages())
        @php
            $atual = $arquivos->currentPage();
            $ultima = $arquivos->lastPage();
            $paginas = collect([1, $atual-1, $atual, $atual+1, $ultima])->filter(fn ($n) => $n > 0 && $n <= $ultima)->unique()->values();
        @endphp
        <nav class="pagination" aria-label="Páginas de documentos">
            <div class="page-links">
                @if($atual > 1)<a href="{{ $arquivos->previousPageUrl() }}" aria-label="Página anterior" rel="prev"><span data-icon="arrow"></span></a>@endif
                @foreach($paginas as $n)
                    @if($loop->index && $n > $paginas[$loop->index-1]+1)<span aria-hidden="true">…</span>@endif
                    @if($n === $atual)
                        <strong aria-current="page">{{ $n }}</strong>
                    @else
                        <a href="{{ $arquivos->url($n) }}" aria-label="Página {{ $n }}">{{ $n }}</a>
                    @endif
                @endforeach
                @if($atual < $ultima)<a href="{{ $arquivos->nextPageUrl() }}" aria-label="Próxima página" rel="next"><span data-icon="arrow"></span></a>@endif
            </div>
            <form class="page-jump" method="get">
                <input type="hidden" name="estudio" value="1">
                <input type="hidden" name="origem" value="{{ $origemArquivos }}">
                <input type="hidden" name="q" value="{{ $buscaArquivos }}">
                <label for="page">Página</label>
                <input type="number" inputmode="numeric" id="page" name="page" min="1" max="{{ $ultima }}" value="{{ $atual }}" required>
                <span>de {{ $ultima }}</span>
                <button class="secondary">Ir</button>
            </form>
        </nav>
    @endif
@endsection
