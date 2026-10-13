@php
    $ehTarefa = $assunto->tipo === 'tarefa';
    $rotulosAcao = ['em_andamento' => $assunto->status === 'em_revisao' ? 'Devolver para ajustes' : 'Iniciar tarefa', 'em_revisao' => 'Entregar para revisão', 'concluida' => 'Aprovar e concluir', 'cancelada' => 'Cancelar tarefa', 'pendente' => 'Reabrir tarefa'];
    $produtividade = array_replace(['etapas' => [], 'estimativa_minutos' => null, 'segundos' => 0, 'iniciado_em' => null, 'iniciado_por' => null, 'sessoes' => 0], $produtividade ?? []);
    $podeExecutar = $podeExecutar ?? (!$accountContext->isReadOnly() && ($podeGerir || $assunto->responsavel_id === $accountContext->actor()->id));
    $campos = ['titulo' => 'Título', 'descricao' => 'Descrição', 'responsavel_id' => 'Responsável', 'prazo' => 'Data de entrega', 'prioridade' => 'Prioridade'];
    $valorHistorico = fn ($chave, $valor) => $chave === 'responsavel_id' ? ($membros->firstWhere('user_id', (int) $valor)?->user?->name ?? 'Pessoa #'.$valor) : ($valor ?: 'Não definido');

    $fases = ['pendente' => ['Preparar', 'Confira a entrega'], 'em_andamento' => ['Executar', 'Siga as etapas'], 'em_revisao' => ['Revisar', 'Confira o resultado'], 'concluida' => ['Concluir', 'Entrega aprovada']];
    $faseAtual = array_search($assunto->status, array_keys($fases), true);
    $etapas = $produtividade['etapas'];
    $feitas = collect($etapas)->where('concluida', true)->count();
    $total = count($etapas);
    $tempo = (int) $produtividade['segundos'];
    $rodando = $produtividade['iniciado_em'] !== null;
    if ($rodando) $tempo += max(0, (int) \Carbon\CarbonImmutable::parse($produtividade['iniciado_em'])->diffInSeconds(now(), false));
    $formatarTempo = fn ($segundos) => sprintf('%02d:%02d:%02d', intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60);
    $executor = $membros->firstWhere('user_id', $produtividade['iniciado_por'])?->user?->name;
    $editavel = $podeGerir && in_array($assunto->status, ['pendente', 'em_andamento'], true);
@endphp
<div class="colab" data-colaboracao-assunto="{{ $assunto->id }}" data-colaboracao-versao="{{ $versao }}" @if($ehTarefa) data-tarefa data-tarefa-status="{{ $assunto->status }}" @endif>
    @include('autenticado.colaboracao._estilos')
    <header class="colab-head"><div><p class="colab-muted">{{ $ehTarefa ? 'Tarefa' : 'Conversa' }} #{{ $assunto->id }}</p><h1>{{ $assunto->titulo }}</h1></div><a href="/app/tarefas?aba={{ $ehTarefa ? 'equipe' : 'conversas' }}" data-link class="colab-btn">Voltar à equipe</a></header>
    @if($origem)<div class="colab-notice colab-source"><span>Vinculado a <strong>{{ $origem['titulo'] }}</strong></span><a href="{{ $origem['url'] }}" data-link class="colab-btn">Ver origem</a></div>
    @elseif($assunto->origem_tipo)<div class="colab-notice">O conteúdo de origem foi removido. A conversa e o histórico foram preservados.</div>@endif

    @if($ehTarefa)
        @include('autenticado.colaboracao._fluxo-tarefa')
        <nav class="colab-mobile-shortcuts" aria-label="Atalhos da tarefa">
            <a href="#tarefa-tempo-{{ $assunto->id }}">Tempo</a>
            <a href="#tarefa-etapas-{{ $assunto->id }}">Etapas</a>
            @if($transicoes)<a href="#tarefa-entrega-{{ $assunto->id }}">Entrega</a>@endif
            @unless($accountContext->isReadOnly())<a href="#tarefa-conversa-{{ $assunto->id }}">Conversa</a>@endunless
        </nav>
    @endif
    <div class="colab-grid" data-colaboracao-detalhe>
        <main>
            <section class="colab-card" aria-label="Orientações"><h2>{{ $ehTarefa ? 'Entrega esperada' : 'Mensagem inicial' }}</h2><p class="colab-text">{{ $assunto->descricao ?: ($ehTarefa ? 'Nenhuma orientação adicional.' : 'Use os comentários para conversar com a equipe.') }}</p></section>

            @if($ehTarefa) @include('autenticado.colaboracao._trabalho') @endif
                @if($transicoes)
                    <section class="colab-card colab-next" id="tarefa-entrega-{{ $assunto->id }}"><h2>Próxima ação</h2><p class="colab-muted colab-next-hint">{{ match($assunto->status) { 'pendente' => 'Confira as orientações e inicie o trabalho. O cronômetro começa junto com a tarefa.', 'em_andamento' => 'Conclua as etapas e descreva a entrega para a pessoa que vai revisar.', 'em_revisao' => 'Confira a entrega no histórico. Aprove ou descreva os ajustes necessários.', default => 'Reabra a tarefa se precisar de uma nova execução.' } }}</p><form action="{{ route('app.tarefas.status', $assunto->id) }}" method="POST" data-colaboracao-acao class="mt-6">
                        @csrf<input type="hidden" name="versao" value="{{ $versao }}">
                        <div class="colab-field" @if($assunto->status === 'pendente') hidden @endif><label for="colab-entrega">Entrega ou observação</label><textarea id="colab-entrega" name="texto" maxlength="10000" placeholder="Descreva o que foi entregue ou precisa de ajuste."></textarea><p class="colab-muted">Obrigatória ao entregar para revisão ou devolver para ajustes.</p></div>
                        <div class="colab-actions">@foreach($transicoes as $transicao)<button name="status" value="{{ $transicao }}" class="colab-btn {{ $transicao === 'cancelada' ? 'colab-btn-danger' : ($loop->first ? 'colab-btn-primary' : '') }}" type="submit">{{ $rotulosAcao[$transicao] }}</button>@endforeach</div>
                    </form></section>
                @endif
            @unless($accountContext->isReadOnly())
                <section class="colab-card" id="tarefa-conversa-{{ $assunto->id }}"><h2>Conversar com a equipe</h2>
                    <form action="{{ route('app.tarefas.comentar', $assunto->id) }}" method="POST" data-colaboracao-acao enctype="multipart/form-data">
                        @csrf
                        <div class="colab-field"><label for="colab-comentario">Comentário</label><textarea id="colab-comentario" name="texto" maxlength="10000" required placeholder="Registre uma dúvida, orientação ou evidência.">{{ old('texto') }}</textarea></div>
                        @include('autenticado.colaboracao._mencoes')
                        <div class="colab-field"><label for="colab-anexos">Anexar documentos <span class="colab-muted">(opcional)</span></label><input id="colab-anexos" name="anexos[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.txt,.csv,.doc,.docx,.xls,.xlsx"><p class="colab-muted">Até 3 arquivos de 10 MB. Usam o espaço de Meus Arquivos da conta.</p></div>
                        <button class="colab-btn colab-btn-primary" type="submit">Enviar comentário</button>
                    </form>
                </section>
            @endunless
            <section class="colab-card"><h2>Atividade e entregas</h2>
                @foreach($registros as $registro)
                    <article class="colab-record">
                        <div class="colab-item-top"><strong>{{ $registro->autor?->name ?? 'Pessoa removida' }}</strong><time class="colab-muted" datetime="{{ $registro->created_at->toIso8601String() }}">{{ $registro->created_at->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</time></div>
                        <p class="colab-text mt-2">{{ $registro->texto }}</p>
                        @if(!empty($registro->dados['mencoes']))<p class="colab-muted mt-2">Mencionou: @foreach($registro->dados['mencoes'] as $nome)<span>&#64;{{ $nome }}</span>{{ !$loop->last ? ' · ' : '' }}@endforeach</p>@endif
                        @if($registro->tipo === 'alteracao')<dl class="mt-3">@foreach(($registro->dados['depois'] ?? []) as $chave => $valor)@if(isset($campos[$chave]))<dt>{{ $campos[$chave] }}</dt><dd class="text-sm">{{ $valorHistorico($chave, $registro->dados['antes'][$chave] ?? null) }} → {{ $valorHistorico($chave, $valor) }}</dd>@endif
@endforeach</dl>@endif
                        @if(!empty($registro->dados['anexos']))<div class="colab-actions mt-3">@foreach($registro->dados['anexos'] as $indice => $path)<a class="colab-btn" href="{{ route('app.tarefas.anexo', [$assunto->id, $registro->id, $indice]) }}">Baixar {{ basename($path) }}</a>@endforeach</div>@endif
                    </article>
                @endforeach
                <div class="mt-4">{{ $registros->links() }}</div>
            </section>
        </main>
        <aside>
            @if($ehTarefa) @include('autenticado.colaboracao._cronometro-tarefa') @endif
            <section class="colab-card"><h2>{{ $ehTarefa ? 'Acompanhamento' : 'Sobre a conversa' }}</h2>
                <dl>
                    <dt>Criada por</dt><dd>{{ $assunto->criador?->name ?? 'Pessoa removida' }}</dd>
                    @if($ehTarefa)
                        <dt>Responsável</dt><dd>{{ $assunto->responsavel?->name ?? 'Pessoa removida' }}@unless($membros->contains('user_id', $assunto->responsavel_id))<p class="colab-muted">Esta pessoa não tem mais acesso ao assunto. Reatribua a tarefa.</p>@endunless</dd>
                        <dt>Situação</dt><dd><span class="colab-badge" style="background-color:var(--ui-tint-action-bg);color:var(--ui-action)">{{ \App\Models\ColaboracaoAssunto::STATUS[$assunto->status] }}</span></dd>
                        <dt>Entrega</dt><dd>{{ $assunto->prazo?->format('d/m/Y') ?? 'Sem data definida' }}@if($assunto->atrasada())<p style="color:var(--ui-tint-amber-text)" class="text-sm font-semibold">Entrega atrasada</p>@endif</dd>
                        <dt>Prioridade</dt><dd>{{ \App\Models\ColaboracaoAssunto::PRIORIDADES[$assunto->prioridade] }}</dd>
                        @if($assunto->concluido_em)<dt>Concluída em</dt><dd>{{ $assunto->concluido_em->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</dd>@endif
                    @else<dt>Tipo</dt><dd>Conversa sem tarefa</dd>@endif
                </dl>

            </section>
            @if($podeGerir)
                <details class="colab-card"><summary class="font-semibold cursor-pointer">Editar {{ $ehTarefa ? 'tarefa' : 'conversa' }}</summary>
                    <form action="{{ route('app.tarefas.update', $assunto->id) }}" method="POST" data-colaboracao-acao class="mt-5">
                        @csrf @method('PATCH')<input type="hidden" name="versao" value="{{ $versao }}">
                        <div class="colab-field"><label for="colab-edit-titulo">Título</label><input id="colab-edit-titulo" name="titulo" required maxlength="200" value="{{ old('titulo', $assunto->titulo) }}"></div>
                        <div class="colab-field"><label for="colab-edit-descricao">Descrição</label><textarea id="colab-edit-descricao" name="descricao" maxlength="10000">{{ old('descricao', $assunto->descricao) }}</textarea></div>
                        @if($ehTarefa)
                            <div class="colab-field"><label for="colab-edit-responsavel">Responsável</label><select id="colab-edit-responsavel" name="responsavel_id" required><option value="">Selecione uma pessoa</option>@foreach($membros->reject(fn ($m) => $m->isReadOnly()) as $membro)<option value="{{ $membro->user_id }}" @selected(old('responsavel_id', $assunto->responsavel_id) == $membro->user_id)>{{ $membro->user->name }}</option>@endforeach</select></div>
                            <div class="colab-field"><label for="colab-edit-prazo">Data de entrega</label><input id="colab-edit-prazo" name="prazo" type="date" value="{{ old('prazo', $assunto->prazo?->format('Y-m-d')) }}"></div>
                            <div class="colab-field"><label for="colab-edit-prioridade">Prioridade</label><select id="colab-edit-prioridade" name="prioridade">@foreach(\App\Models\ColaboracaoAssunto::PRIORIDADES as $chave => $rotulo)<option value="{{ $chave }}" @selected(old('prioridade', $assunto->prioridade) === $chave)>{{ $rotulo }}</option>@endforeach</select></div>
                        @else<input type="hidden" name="prioridade" value="normal">@endif
                        <button type="submit" class="colab-btn colab-btn-primary">Salvar alterações</button>
                    </form>
                </details>
            @endif
            @if(!$ehTarefa && !$accountContext->isReadOnly())<div class="colab-card"><h2>Precisa de uma entrega?</h2><p class="colab-muted mb-4">Crie uma tarefa quando quiser atribuir um responsável e acompanhar o trabalho.</p><a href="/app/tarefas/nova?{{ http_build_query($origem ? ['origem_tipo' => $origem['tipo'], 'origem_id' => $origem['id']] : []) }}" data-link class="colab-btn">Criar tarefa</a></div>@endif
        </aside>
    </div>
</div>
