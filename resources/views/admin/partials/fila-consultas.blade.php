@use('App\Support\Dinheiro')
@use('App\Support\Documento')
@use('App\Support\HoraBr')
@use('App\Support\NomeFonte')

@if ($tipoFila === 'pendencias-fontes')
    @component('admin.partials.gaveta', ['id' => 'fila-pendencias-fontes', 'parametros' => ['fila'], 'titulo' => 'Consultas Penduradas', 'icone' => 'alerta', 'larga' => true])
        @forelse ($penduradas as $pendencia)
            <article class="bloco adm-item">
                <h3>{{ NomeFonte::de($pendencia->fonte) }}</h3>
                <p class="rt">{{ implode(', ', array_filter([$pendencia->user?->name ?? 'Sem Titular', $pendencia->alvo_documento ? Documento::formatar($pendencia->alvo_documento) : null])) }}</p>
                <p class="rt">{{ Dinheiro::brl((float) $pendencia->valor_retido) }} retidos. Próximo reteste em {{ HoraBr::de($pendencia->proximo_reteste_em) ?? 'horário a definir' }}.</p>
                <p class="rt">{{ $pendencia->tentativas }} tentativas. {{ $pendencia->ultima_mensagem }}</p>
                <div class="adm-acoes">
                    @foreach ([
                        'retestar' => ['Tentar de Novo', null],
                        'estornar' => ['Estornar', 'Devolver o valor retido ao saldo do cliente?'],
                        'liberar' => ['Encerrar com Cobrança', 'Encerrar esta pendência mantendo a cobrança?'],
                    ] as $acao => [$rotulo, $pergunta])
                        <form method="POST" action="{{ route('app.admin.pendencias-fontes.'.$acao, $pendencia) }}"
                            @if ($pergunta) data-confirmar="{{ $pergunta }}" @endif>
                            @csrf
                            <input type="hidden" name="_gaveta" value="fila-pendencias-fontes">
                            <button type="submit" class="{{ $acao === 'retestar' ? 'odBotao principal' : 'odBotao' }}">{{ $rotulo }}</button>
                        </form>
                    @endforeach
                    @if ($pendencia->user_id)
                        <a class="odBotao" href="{{ route('app.admin.cliente', $pendencia->user_id) }}">Abrir Ficha</a>
                    @endif
                </div>
            </article>
        @empty
            <p class="vazio">Nenhuma consulta pendurada.</p>
        @endforelse
        @slot('rodape')
            <a class="odBotao" href="{{ route('app.admin.index', ['fila' => 'pendencias-fontes', 'detalhes' => 1]) }}">Resolver em Lote e Ver Histórico</a>
        @endslot
    @endcomponent
@else
    @component('admin.partials.gaveta', ['id' => 'fila-certidoes-quarentena', 'parametros' => ['fila'], 'titulo' => 'Certidões por E-mail', 'icone' => 'doc', 'larga' => true])
        @forelse ($quarentena['pendentes'] as $item)
            @php($identidade = $quarentena['identidades'][$item->id])
            <article class="bloco adm-item">
                <h3>{{ $identidade['titular'] ?: ($item->assunto_legivel ?: 'Certidão sem assunto') }}</h3>
                <p class="rt">{{ $quarentena['motivos'][$item->motivo] ?? 'Aguardando Revisão' }}, {{ HoraBr::de($item->recebido_em) }}</p>
                <p class="rt">Código de validação {{ $identidade['codigo'] ?: 'ilegível' }}, {{ $item->remetente }}</p>
                <a class="odBotao" href="{{ route('app.admin.certidoes-quarentena.anexo', $item) }}">Baixar PDF para Conferir</a>
                @if ($quarentena['pedidosPorItem'][$item->id]->isNotEmpty())
                    <form method="POST" class="adm-form adm-editor" action="{{ route('app.admin.certidoes-quarentena.casar', $item) }}" data-confirmar="Conferiu o titular e o resultado no PDF para este pedido?">
                        @csrf
                        <input type="hidden" name="_gaveta" value="fila-certidoes-quarentena">
                        <input type="hidden" name="_admin_tela" value="{{ $aba }}">
                        <label>Pedido
                            <select name="pedido_id" required>
                                <option value="">Selecione um Pedido do Mesmo Órgão</option>
                                @foreach ($quarentena['pedidosPorItem'][$item->id] as $pedido)
                                    <option value="{{ $pedido->id }}">#{{ $pedido->id }}, {{ Documento::formatar($pedido->alvo_documento) }}, {{ HoraBr::de($pedido->solicitado_em) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Resultado
                            <select name="status" required>
                                <option value="">Selecione o Resultado</option>
                                <option value="Negativa">Negativa</option>
                                <option value="Positiva">Positiva</option>
                            </select>
                        </label>
                        <button class="odBotao principal" type="submit">Ligar ao Pedido</button>
                    </form>
                @else
                    <p class="rt">Nenhum pedido aberto do mesmo órgão.</p>
                @endif
                <form method="POST" action="{{ route('app.admin.certidoes-quarentena.descartar', $item) }}" data-confirmar="Descartar este e-mail?">
                    @csrf
                    <input type="hidden" name="_admin_tela" value="{{ $aba }}">
                    <input type="hidden" name="_gaveta" value="fila-certidoes-quarentena">
                    <button class="odBotao perigo" type="submit">Descartar</button>
                </form>
            </article>
        @empty
            <p class="vazio">Nenhuma certidão para ligar ao pedido.</p>
        @endforelse
        @slot('rodape')
            <a class="odBotao" href="{{ route('app.admin.index', ['fila' => 'certidoes-quarentena', 'detalhes' => 1]) }}">Resolver na Quarentena e Ver Histórico</a>
        @endslot
    @endcomponent
@endif
